<?php
declare(strict_types=1);

// public/invoices/index.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';
require_login();

require_once BASE_PATH . '/partials/navbar.php';
require_once BASE_PATH . '/partials/footer.php';

$pdo  = db();
$user = current_user();

$activeNav = 'invoices';

// Flash messages
$success      = get_flash('invoice_success');
$error        = get_flash('invoice_error');
$companyError = get_flash('company_error');

// Active company (DO NOT redirect to avoid loops)
$activeCompanyId = $_SESSION['active_company_id'] ?? null;

// Helpers
function si_fmt_money(float $amount): string
{
    return number_format($amount, 2);
}

function ensure_invoice_token(PDO $pdo, int $invoiceId, int $userId, int $companyId, ?string $existingToken): string
{
    $tok = trim((string)$existingToken);
    if ($tok !== '') return $tok;

    $tok = bin2hex(random_bytes(32));

    $upd = $pdo->prepare(
        'UPDATE invoices
         SET public_token = :t, updated_at = NOW()
         WHERE id = :id AND user_id = :uid AND company_id = :cid
         LIMIT 1'
    );
    $upd->execute([
        ':t'   => $tok,
        ':id'  => $invoiceId,
        ':uid' => $userId,
        ':cid' => $companyId,
    ]);

    return $tok;
}

function invoice_view_url(string $token): string
{
    $base = rtrim((string)BASE_URL, '/');
    return $base . '/invoices/view.php?t=' . urlencode($token);
}

function invoice_share_url(string $token): string
{
    $base = rtrim((string)BASE_URL, '/');
    return $base . '/invoices/share.php?t=' . urlencode($token);
}

function payment_record_url(string $token): string
{
    $base = rtrim((string)BASE_URL, '/');
    return $base . '/payments/record.php?t=' . urlencode($token);
}

function invoice_edit_url(string $token): string
{
    $base = rtrim((string)BASE_URL, '/');
    return $base . '/invoices/edit.php?t=' . urlencode($token);
}

/**
 * Normalize legacy statuses.
 * - We are replacing "draft" with "unpaid" (UI + controls)
 * - Keep backward compatibility with existing rows.
 */
function normalize_status(string $status): string
{
    $s = strtolower(trim($status));
    if ($s === '' || $s === 'draft') return 'unpaid';
    return $s;
}

// -----------------------------
// POST: Update invoice status
// -----------------------------
if (is_post() && $activeCompanyId) {
    if (!csrf_verify()) {
        set_flash('invoice_error', 'Security check failed. Please try again.');
        redirect('invoices/index.php');
    }

    $action = (string)($_POST['action'] ?? '');
    if ($action === 'update_status') {
        $token = trim((string)($_POST['t'] ?? ''));
        $new   = normalize_status((string)($_POST['status'] ?? ''));

        // Allowed statuses (draft removed; replaced by unpaid)
        $allowed = ['unpaid', 'sent', 'void', 'paid', 'partial'];

        if ($token === '' || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
            set_flash('invoice_error', 'Invalid invoice reference.');
            redirect('invoices/index.php');
        }
        if (!in_array($new, $allowed, true)) {
            set_flash('invoice_error', 'Invalid status selected.');
            redirect('invoices/index.php');
        }

        // Load invoice (owned by this user + active company)
        $invStmt = $pdo->prepare(
            'SELECT id, base_total, amount_paid, status
             FROM invoices
             WHERE user_id = :uid
               AND company_id = :cid
               AND public_token = :t
             LIMIT 1'
        );
        $invStmt->execute([
            ':uid' => (int)$user['id'],
            ':cid' => (int)$activeCompanyId,
            ':t'   => $token,
        ]);
        $inv = $invStmt->fetch();

        if (!$inv) {
            set_flash('invoice_error', 'Invoice not found.');
            redirect('invoices/index.php');
        }

        $invoiceId = (int)$inv['id'];
        $baseTotal = (float)$inv['base_total'];
        $paid      = (float)$inv['amount_paid'];
        $current   = normalize_status((string)$inv['status']);

        // Guard: disallow switching away from paid/partial manually if payments exist
        if ($paid > 0 && in_array($new, ['unpaid','sent','void'], true)) {
            set_flash('invoice_error', 'This invoice has payments. You cannot set it to Unpaid/Sent/Void.');
            redirect('invoices/index.php');
        }

        // Guard: to mark as sent, ensure it has at least one item and total > 0
        if ($new === 'sent') {
            $itStmt = $pdo->prepare(
                'SELECT COUNT(*) AS c
                 FROM invoice_items
                 WHERE invoice_id = :iid'
            );
            $itStmt->execute([':iid' => $invoiceId]);
            $itemCount = (int)($itStmt->fetch()['c'] ?? 0);

            if ($itemCount <= 0 || $baseTotal <= 0.0001) {
                set_flash('invoice_error', 'Cannot mark as Sent: invoice must have items and a total greater than 0.');
                redirect('invoices/index.php');
            }
        }

        // Auto-protect: if status paid and total not actually paid, block
        if ($new === 'paid' && $paid < ($baseTotal - 0.0001)) {
            set_flash('invoice_error', 'Cannot mark as Paid: amount paid is less than total.');
            redirect('invoices/index.php');
        }

        // If new is partial, require paid > 0 and paid < total
        if ($new === 'partial' && !($paid > 0 && $paid < ($baseTotal - 0.0001))) {
            set_flash('invoice_error', 'Cannot mark as Partial: it must have some payment but not fully paid.');
            redirect('invoices/index.php');
        }

        // If new is void, allow only if no payments exist (already guarded above)
        if ($new === 'void' && $current === 'paid') {
            set_flash('invoice_error', 'Paid invoices cannot be voided.');
            redirect('invoices/index.php');
        }

        // NOTE: Draft is deprecated. Any legacy 'draft' rows should be migrated to 'unpaid' via SQL.
        // (We will update create.php next so new invoices are saved as 'unpaid'.)
        $upd = $pdo->prepare(
            'UPDATE invoices
             SET status = :s, updated_at = NOW()
             WHERE id = :id AND user_id = :uid AND company_id = :cid
             LIMIT 1'
        );
        $upd->execute([
            ':s'   => $new,
            ':id'  => $invoiceId,
            ':uid' => (int)$user['id'],
            ':cid' => (int)$activeCompanyId,
        ]);

        set_flash('invoice_success', 'Invoice status updated.');
        redirect('invoices/index.php');
    }
}

// Fetch invoices only if company is active
$invoices = [];
if ($activeCompanyId) {
    $stmt = $pdo->prepare(
        'SELECT
            i.id,
            i.invoice_number,
            i.invoice_date,
            i.due_date,
            i.base_currency_code,
            i.base_total,
            i.amount_paid,
            i.status,
            i.public_token,
            i.created_at,
            c.name AS client_name,
            cur.symbol AS currency_symbol
         FROM invoices i
         LEFT JOIN clients c ON c.id = i.client_id
         LEFT JOIN currencies cur ON cur.code = i.base_currency_code
         WHERE i.user_id = :uid
           AND i.company_id = :cid
         ORDER BY i.created_at DESC'
    );
    $stmt->execute([
        ':uid' => (int)$user['id'],
        ':cid' => (int)$activeCompanyId,
    ]);
    $invoices = $stmt->fetchAll() ?: [];
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Invoices – <?= e(APP_NAME ?? 'SimpleInvoicely') ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
  </head>

  <body class="bg-light d-flex flex-column min-vh-100">
    <?php render_navbar($activeNav); ?>

    <main class="flex-grow-1">
      <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <div>
            <h1 class="h4 mb-1">Invoices</h1>
            <p class="text-muted small mb-0">
              Company: <?= e($_SESSION['active_company_name'] ?? 'Active company') ?>
            </p>
          </div>
          <div class="text-end">
            <?php if ($activeCompanyId): ?>
              <a href="<?= e(BASE_URL) ?>/invoices/create.php" class="btn btn-primary">
                <i class="bi bi-plus-circle me-1"></i>Create invoice
              </a>
            <?php else: ?>
              <a href="javascript:void(0)" class="btn btn-primary disabled" aria-disabled="true">
                <i class="bi bi-plus-circle me-1"></i>Create invoice
              </a>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($companyError): ?>
          <div class="alert alert-warning"><?= e($companyError) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
          <div class="alert alert-success"><?= e($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
          <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if (!$activeCompanyId): ?>
          <div class="alert alert-warning">
            Please choose an active company before viewing invoices.
            <div class="mt-2">
              <a class="btn btn-sm btn-primary" href="<?= e(BASE_URL) ?>/companies/index.php">
                Go to Companies
              </a>
            </div>
          </div>
        <?php else: ?>
          <div class="card shadow-sm">
            <div class="card-body">
              <?php if (empty($invoices)): ?>
                <p class="text-muted mb-0">You have not created any invoices for this company yet.</p>
              <?php else: ?>
                <div class="row mb-3">
                  <div class="col-md-4 ms-auto">
                    <label class="form-label small mb-1" for="invoice-search">
                      Search (invoice # or client)
                    </label>
                    <input type="text" id="invoice-search" class="form-control form-control-sm" placeholder="Type to filter…">
                  </div>
                </div>

                <div class="table-responsive">
                  <table class="table table-hover align-middle mb-0" id="invoice-table">
                    <thead class="table-light">
                      <tr>
                        <th>Invoice #</th>
                        <th>Client</th>
                        <th>Date</th>
                        <th>Due</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Paid</th>
                        <th class="text-center">Status</th>
                        <th class="text-end" style="width: 290px;">Actions</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($invoices as $inv): ?>
                        <?php
                          $total   = (float)($inv['base_total'] ?? 0);
                          $paid    = (float)($inv['amount_paid'] ?? 0);
                          $balance = $total - $paid;

                          $statusRaw = (string)($inv['status'] ?? 'unpaid');
                          $status    = normalize_status($statusRaw);

                          if ($status === 'paid' || $balance <= 0.0001) {
                              $badgeClass = 'success';
                              $label      = 'Paid';
                          } elseif ($status === 'partial') {
                              $badgeClass = 'warning text-dark';
                              $label      = 'Partially paid';
                          } elseif ($status === 'sent') {
                              $badgeClass = 'info text-dark';
                              $label      = 'Sent';
                          } elseif ($status === 'void') {
                              $badgeClass = 'dark';
                              $label      = 'Void';
                          } else {
                              // unpaid (and any legacy draft -> unpaid)
                              $badgeClass = 'secondary';
                              $label      = 'Unpaid';
                          }

                          // Ensure token exists and use it everywhere (no ?id= links)
                          $token = ensure_invoice_token(
                              $pdo,
                              (int)($inv['id'] ?? 0),
                              (int)$user['id'],
                              (int)$activeCompanyId,
                              $inv['public_token'] ?? null
                          );

                          $viewUrl  = invoice_view_url($token);
                          $editUrl  = invoice_edit_url($token);
                          $shareUrl = invoice_share_url($token);
                          $payUrl   = payment_record_url($token);

                          $currencyPrefix = (string)($inv['currency_symbol'] ?? '');
                          if ($currencyPrefix === '') {
                              $code = (string)($inv['base_currency_code'] ?? '');
                              $currencyPrefix = $code !== '' ? ($code . ' ') : '';
                          }

                          // For edit lock: any payment blocks edit
                          $hasPayments = $paid > 0.0001;
                        ?>
                        <tr>
                          <td><a href="<?= e($viewUrl) ?>"><?= e((string)$inv['invoice_number']) ?></a></td>
                          <td><?= e($inv['client_name'] ?? '—') ?></td>
                          <td><?= e($inv['invoice_date'] ?? '—') ?></td>
                          <td><?= e($inv['due_date'] ?? '—') ?></td>
                          <td class="text-end"><?= e($currencyPrefix) ?><?= si_fmt_money($total) ?></td>
                          <td class="text-end"><?= e($currencyPrefix) ?><?= si_fmt_money($paid) ?></td>
                          <td class="text-center"><span class="badge bg-<?= e($badgeClass) ?>"><?= e($label) ?></span></td>
                          <td class="text-end">

                            <a href="<?= e($viewUrl) ?>" class="btn btn-sm btn-outline-secondary" title="View invoice">
                              <i class="bi bi-eye"></i>
                            </a>

                            <a href="<?= e($payUrl) ?>" class="btn btn-sm btn-outline-success" title="Record payment">
                              <i class="bi bi-credit-card"></i>
                            </a>

                            <a href="<?= e($editUrl) ?>"
                               class="btn btn-sm btn-outline-primary <?= $hasPayments ? 'disabled' : '' ?>"
                               <?= $hasPayments ? 'aria-disabled="true"' : '' ?>
                               title="<?= $hasPayments ? 'Cannot edit: invoice has payments' : 'Edit invoice' ?>">
                              <i class="bi bi-pencil-square"></i>
                            </a>

                            <button type="button" class="btn btn-sm btn-outline-primary js-copy-link" data-link="<?= e($shareUrl) ?>" title="Copy public link">
                              <i class="bi bi-link-45deg"></i>
                            </button>

                            <div class="btn-group">
                              <button type="button" class="btn btn-sm btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Invoice actions">
                                <i class="bi bi-gear"></i>
                              </button>
                              <ul class="dropdown-menu dropdown-menu-end">
                                <li>
                                  <a class="dropdown-item <?= $hasPayments ? 'disabled' : '' ?>" href="<?= e($editUrl) ?>">
                                    <i class="bi bi-pencil-square me-2"></i>Edit invoice
                                    <?php if ($hasPayments): ?>
                                      <span class="small text-muted ms-1">(payments exist)</span>
                                    <?php endif; ?>
                                  </a>
                                </li>

                                <li><hr class="dropdown-divider"></li>
                                <li><h6 class="dropdown-header">Status</h6></li>

                                <!-- Unpaid -->
                                <li>
                                  <form method="post" class="px-3 py-1">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="t" value="<?= e($token) ?>">
                                    <input type="hidden" name="status" value="unpaid">
                                    <button type="submit" class="dropdown-item" <?= $hasPayments ? 'disabled' : '' ?>>
                                      Mark as Unpaid
                                    </button>
                                  </form>
                                </li>

                                <!-- Sent -->
                                <li>
                                  <form method="post" class="px-3 py-1">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="t" value="<?= e($token) ?>">
                                    <input type="hidden" name="status" value="sent">
                                    <button type="submit" class="dropdown-item" <?= $hasPayments ? 'disabled' : '' ?>>
                                      Mark as Sent
                                    </button>
                                  </form>
                                </li>

                                <!-- Void -->
                                <li>
                                  <form method="post" class="px-3 py-1" onsubmit="return confirm('Void this invoice?');">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="t" value="<?= e($token) ?>">
                                    <input type="hidden" name="status" value="void">
                                    <button type="submit" class="dropdown-item text-danger" <?= $hasPayments ? 'disabled' : '' ?>>
                                      Void invoice
                                    </button>
                                  </form>
                                </li>

                                <li><hr class="dropdown-divider"></li>
                                <li><span class="dropdown-item-text small text-muted">
                                  Paid/Partial are controlled by payments.
                                </span></li>
                              </ul>
                            </div>

                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </main>

    <?php render_footer(); ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
      (function () {
        const input = document.getElementById('invoice-search');
        const table = document.getElementById('invoice-table');
        if (!input || !table) return;

        input.addEventListener('input', function () {
          const q = this.value.toLowerCase().trim();
          table.querySelectorAll('tbody tr').forEach(function (row) {
            const text = row.textContent.toLowerCase();
            row.style.display = (!q || text.includes(q)) ? '' : 'none';
          });
        });
      })();

      (function () {
        document.addEventListener('click', function (e) {
          const btn = e.target.closest('.js-copy-link');
          if (!btn) return;

          const link = btn.getAttribute('data-link');
          if (!link) return;

          navigator.clipboard.writeText(link).then(function () {
            btn.classList.remove('btn-outline-primary');
            btn.classList.add('btn-primary');
            btn.innerHTML = '<i class="bi bi-check"></i>';
            setTimeout(function () {
              btn.classList.remove('btn-primary');
              btn.classList.add('btn-outline-primary');
              btn.innerHTML = '<i class="bi bi-link-45deg"></i>';
            }, 1500);
          }).catch(function () {
            alert('Could not copy link. You can copy it manually: ' + link);
          });
        });
      })();
    </script>
  </body>
</html>
