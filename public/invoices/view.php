<?php
declare(strict_types=1);

// public/invoices/view.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';
require_login();

require_once BASE_PATH . '/partials/navbar.php';
require_once BASE_PATH . '/partials/footer.php';

$pdo  = db();
$user = current_user();

$activeNav = 'invoices';

// Prefer token-based lookup
$t  = trim((string)($_GET['t'] ?? ''));
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($t === '' && $id <= 0) {
    set_flash('invoice_error', 'Invoice not found.');
    redirect('invoices/index.php');
}

// Active company from session (may be missing if user clicked a deep link)
$activeCompanyId = isset($_SESSION['active_company_id']) ? (int)$_SESSION['active_company_id'] : 0;

/**
 * Ensure invoice has a token (used for canonical URL).
 * IMPORTANT: Must not break if company_id is NULL / 0.
 */
function ensure_invoice_token(PDO $pdo, int $invoiceId, int $userId, int $companyId, ?string $existingToken): string
{
    $tok = trim((string)$existingToken);
    if ($tok !== '') return $tok;

    $tok = bin2hex(random_bytes(32));

    // If companyId is known, restrict by it. Otherwise, just restrict by invoice + user.
    if ($companyId > 0) {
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
    } else {
        $upd = $pdo->prepare(
            'UPDATE invoices
             SET public_token = :t, updated_at = NOW()
             WHERE id = :id AND user_id = :uid
             LIMIT 1'
        );
        $upd->execute([
            ':t'   => $tok,
            ':id'  => $invoiceId,
            ':uid' => $userId,
        ]);
    }

    return $tok;
}

/**
 * Canonical redirect:
 * If user hits view.php?id=123, redirect to view.php?t=<token>
 * (and auto-generate token if missing).
 */
if ($t === '' && $id > 0) {
    // If active company is set, restrict by it (prevents cross-company access by ID)
    if ($activeCompanyId > 0) {
        $legacyStmt = $pdo->prepare(
            'SELECT id, public_token, company_id
             FROM invoices
             WHERE id = :id AND user_id = :uid AND company_id = :cid
             LIMIT 1'
        );
        $legacyStmt->execute([
            ':id'  => $id,
            ':uid' => (int)$user['id'],
            ':cid' => $activeCompanyId,
        ]);
    } else {
        $legacyStmt = $pdo->prepare(
            'SELECT id, public_token, company_id
             FROM invoices
             WHERE id = :id AND user_id = :uid
             LIMIT 1'
        );
        $legacyStmt->execute([
            ':id'  => $id,
            ':uid' => (int)$user['id'],
        ]);
    }

    $legacy = $legacyStmt->fetch();

    if (!$legacy) {
        set_flash('invoice_error', 'Invoice not found.');
        redirect('invoices/index.php');
    }

    $legacyCompanyId = (int)($legacy['company_id'] ?? 0);

    // If session has no active company, set it from invoice (if possible)
    if ($activeCompanyId <= 0 && $legacyCompanyId > 0) {
        $_SESSION['active_company_id'] = $legacyCompanyId;
        $activeCompanyId = $legacyCompanyId;
    }

    // Ensure token exists (company-aware)
    $tok = ensure_invoice_token(
        $pdo,
        (int)$legacy['id'],
        (int)$user['id'],
        (int)$legacyCompanyId,
        $legacy['public_token'] ?? null
    );

    redirect('invoices/view.php?t=' . urlencode($tok));
}

// Load invoice by token (must belong to logged-in user)
// If active company is set, also enforce it.
if ($activeCompanyId > 0) {
    $stmt = $pdo->prepare(
        'SELECT i.*,
                c.name  AS client_name,
                c.email AS client_email,
                c.phone AS client_phone,
                c.address AS client_address,
                cur.symbol AS currency_symbol,
                u.business_name,
                u.country AS user_country,
                u.phone AS user_phone,
                co.name AS company_name
         FROM invoices i
         JOIN clients c ON c.id = i.client_id
         LEFT JOIN currencies cur ON cur.code = i.base_currency_code
         JOIN users u ON u.id = i.user_id
         LEFT JOIN companies co ON co.id = i.company_id
         WHERE i.public_token = :t
           AND i.user_id = :uid
           AND i.company_id = :cid
         LIMIT 1'
    );
    $stmt->execute([
        ':t'   => $t,
        ':uid' => (int)$user['id'],
        ':cid' => $activeCompanyId,
    ]);
} else {
    $stmt = $pdo->prepare(
        'SELECT i.*,
                c.name  AS client_name,
                c.email AS client_email,
                c.phone AS client_phone,
                c.address AS client_address,
                cur.symbol AS currency_symbol,
                u.business_name,
                u.country AS user_country,
                u.phone AS user_phone,
                co.name AS company_name
         FROM invoices i
         JOIN clients c ON c.id = i.client_id
         LEFT JOIN currencies cur ON cur.code = i.base_currency_code
         JOIN users u ON u.id = i.user_id
         LEFT JOIN companies co ON co.id = i.company_id
         WHERE i.public_token = :t
           AND i.user_id = :uid
         LIMIT 1'
    );
    $stmt->execute([
        ':t'   => $t,
        ':uid' => (int)$user['id'],
    ]);
}

$inv = $stmt->fetch();
if (!$inv) {
    set_flash('invoice_error', 'Invoice not found.');
    redirect('invoices/index.php');
}

// Sync active company to invoice company (prevents confusion)
$invCompanyId = (int)($inv['company_id'] ?? 0);
if ($invCompanyId > 0) {
    if (!isset($_SESSION['active_company_id']) || (int)$_SESSION['active_company_id'] !== $invCompanyId) {
        $_SESSION['active_company_id']   = $invCompanyId;
        $_SESSION['active_company_name'] = (string)($inv['company_name'] ?? 'Active company');
    }
    $activeCompanyId = $invCompanyId;
}

// Ensure token exists (older rows)
$inv['public_token'] = ensure_invoice_token(
    $pdo,
    (int)$inv['id'],
    (int)$user['id'],
    (int)$invCompanyId,
    $inv['public_token'] ?? null
);
$token = trim((string)($inv['public_token'] ?? ''));

// Load line items (include per-item optional reference column)
$itemStmt = $pdo->prepare(
    'SELECT description, waybill, quantity, unit_price, line_total
     FROM invoice_items
     WHERE invoice_id = :invoice_id
     ORDER BY id ASC'
);
$itemStmt->execute([':invoice_id' => (int)$inv['id']]);
$items = $itemStmt->fetchAll() ?: [];

// Detect if any item has a "waybill" value (we will display it as "Item Ref")
$hasItemRefColumn = false;
foreach ($items as $it) {
    if (trim((string)($it['waybill'] ?? '')) !== '') {
        $hasItemRefColumn = true;
        break;
    }
}

// ----- Payments (history + totals) + Receipt Links -----
$payments = [];
$paymentsSum = 0.0;
$paymentsOk = true;

try {
    // IMPORTANT: allow company_id NULL (some environments set it NULL)
    $payStmt = $pdo->prepare(
        'SELECT p.id,
                p.amount,
                p.method,
                p.reference,
                p.payment_date,
                p.notes,
                p.created_at,
                r.public_token AS receipt_token,
                r.receipt_number
         FROM payments p
         LEFT JOIN receipts r ON r.payment_id = p.id
         WHERE p.invoice_id = :iid
           AND p.user_id = :uid
           AND (p.company_id = :cid OR p.company_id IS NULL)
         ORDER BY p.payment_date DESC, p.id DESC'
    );
    $payStmt->execute([
        ':iid' => (int)$inv['id'],
        ':uid' => (int)$user['id'],
        ':cid' => (int)$invCompanyId,
    ]);
    $payments = $payStmt->fetchAll() ?: [];

    foreach ($payments as $p) {
        $paymentsSum += (float)($p['amount'] ?? 0);
    }
} catch (Throwable $e) {
    $paymentsOk = false;
}

$hasPayments = $paymentsOk && count($payments) > 0;

// Money prefix
$currencySymbol = (string)($inv['currency_symbol'] ?? '');
$currencyCode   = (string)($inv['base_currency_code'] ?? '');
$prefix         = $currencySymbol !== '' ? $currencySymbol : ($currencyCode !== '' ? ($currencyCode . ' ') : '');

// Totals from invoice row (already saved at create-time)
$subtotal = (float)($inv['base_subtotal'] ?? 0);
$taxTotal = (float)($inv['base_tax_total'] ?? 0);
$discount = (float)($inv['base_discount_total'] ?? 0);
$total    = (float)($inv['base_total'] ?? 0);

// Prefer sum(payments) if available; otherwise fall back to invoices.amount_paid
$paidFromInvoice = (float)($inv['amount_paid'] ?? 0);
$paid            = $hasPayments ? $paymentsSum : $paidFromInvoice;

$balance = $total - $paid;
if ($balance < 0) $balance = 0.0;

// Optional second currency
$displayCurrencyCode = $inv['display_currency_code'] ?? null;
$displayRate         = $inv['display_rate'] ?? null;
$displayTotal        = $inv['display_total'] ?? null;

// Public share URL (invoice)
$shareUrl = $token !== ''
    ? (rtrim((string)BASE_URL, '/') . '/invoices/share.php?t=' . urlencode($token))
    : '';

// Waybill / Delivery Note URLs (private + public)
$waybillUrl = $token !== ''
    ? (rtrim((string)BASE_URL, '/') . '/invoices/waybill.php?t=' . urlencode($token))
    : '';

$waybillShareUrl = $token !== ''
    ? (rtrim((string)BASE_URL, '/') . '/invoices/waybill_share.php?t=' . urlencode($token))
    : '';

$recordPayUrl = $token !== ''
    ? (rtrim((string)BASE_URL, '/') . '/payments/record.php?t=' . urlencode($token))
    : (rtrim((string)BASE_URL, '/') . '/payments/record.php?id=' . (int)$inv['id']);

// Receipts base URL (public share)
$receiptBaseShareUrl = rtrim((string)BASE_URL, '/') . '/receipts/share.php?t=';

// Editing rule: only allow edit if NO payments exist
$canEditInvoice = !$hasPayments;

$editUrl = $token !== ''
    ? (rtrim((string)BASE_URL, '/') . '/invoices/edit.php?t=' . urlencode($token))
    : '';
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Invoice <?= e($inv['invoice_number']) ?> – Invoicing by GOJEMS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">

    <style>
      @media print {
        nav.navbar,
        footer,
        .no-print { display: none !important; }
        body { background: #ffffff !important; }
        .card { border: 0 !important; box-shadow: none !important; }
        .print-muted { color: #555 !important; }
      }
    </style>
  </head>

  <body class="bg-light d-flex flex-column min-vh-100">

    <?php render_navbar($activeNav); ?>

    <main class="flex-grow-1">
      <div class="container py-4">

        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
          <div>
            <h1 class="h4 mb-0">Invoice <?= e($inv['invoice_number']) ?></h1>
            <div class="text-muted small">
              Status: <span class="text-capitalize"><?= e(str_replace('_', ' ', (string)$inv['status'])) ?></span>
            </div>
            <?php if (!$canEditInvoice): ?>
              <div class="small text-muted mt-1">
                <i class="bi bi-lock-fill"></i> Editing is disabled because payments exist on this invoice.
              </div>
            <?php endif; ?>
          </div>

          <div class="d-flex gap-2 flex-wrap justify-content-end">
            <a href="<?= e(BASE_URL) ?>/invoices/index.php" class="btn btn-outline-secondary btn-sm">
              <i class="bi bi-arrow-left"></i> Back to invoices
            </a>

            <?php if ($canEditInvoice && $editUrl): ?>
              <a href="<?= e($editUrl) ?>" class="btn btn-outline-warning btn-sm">
                <i class="bi bi-pencil-square"></i> Edit invoice
              </a>
            <?php else: ?>
              <button type="button" class="btn btn-outline-warning btn-sm" disabled title="Editing is disabled because payments exist.">
                <i class="bi bi-pencil-square"></i> Edit invoice
              </button>
            <?php endif; ?>

            <a href="<?= e($recordPayUrl) ?>" class="btn btn-outline-success btn-sm">
              <i class="bi bi-credit-card"></i> Record payment
            </a>

            <?php if ($waybillUrl): ?>
              <a href="<?= e($waybillUrl) ?>" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-truck"></i> Delivery note
              </a>
            <?php endif; ?>

            <?php if ($waybillShareUrl): ?>
              <button
                type="button"
                class="btn btn-outline-dark btn-sm js-copy-link"
                data-link="<?= e($waybillShareUrl) ?>"
                data-original-html='<i class="bi bi-link-45deg"></i> Copy delivery link'
              >
                <i class="bi bi-link-45deg"></i> Copy delivery link
              </button>
            <?php endif; ?>

            <?php if ($shareUrl): ?>
              <button
                type="button"
                class="btn btn-outline-primary btn-sm js-copy-link"
                data-link="<?= e($shareUrl) ?>"
                data-original-html='<i class="bi bi-link-45deg"></i> Copy invoice link'
              >
                <i class="bi bi-link-45deg"></i> Copy invoice link
              </button>
            <?php endif; ?>

            <button onclick="window.print();" class="btn btn-primary btn-sm">
              <i class="bi bi-printer"></i> Print
            </button>
          </div>
        </div>

        <div class="card shadow-sm mb-3">
          <div class="card-body">

            <div class="row mb-4">
              <div class="col-md-6">
                <div class="fw-bold"><?= e($user['business_name'] ?: 'Invoice') ?></div>
                <div class="text-muted"><?= e($inv['user_country'] ?? '') ?></div>
                <?php if (!empty($inv['user_phone'])): ?>
                  <div class="text-muted">Phone: <?= e($inv['user_phone']) ?></div>
                <?php endif; ?>
              </div>

              <div class="col-md-6 text-md-end mt-3 mt-md-0">
                <div><strong>Date:</strong> <?= e($inv['invoice_date'] ?? '') ?></div>
                <?php if (!empty($inv['due_date'])): ?>
                  <div><strong>Due:</strong> <?= e($inv['due_date']) ?></div>
                <?php endif; ?>
              </div>
            </div>

            <div class="row mb-4">
              <div class="col-md-6">
                <h6 class="mb-2">Bill to</h6>
                <div class="fw-bold"><?= e($inv['client_name'] ?? '') ?></div>
                <?php if (!empty($inv['client_email'])): ?>
                  <div class="text-muted"><?= e($inv['client_email']) ?></div>
                <?php endif; ?>
                <?php if (!empty($inv['client_phone'])): ?>
                  <div class="text-muted">Phone: <?= e($inv['client_phone']) ?></div>
                <?php endif; ?>
                <?php if (!empty($inv['client_address'])): ?>
                  <div class="text-muted"><?= nl2br(e($inv['client_address'])) ?></div>
                <?php endif; ?>
              </div>
            </div>

            <div class="table-responsive mb-3">
              <table class="table table-sm align-middle">
                <thead class="table-light">
                  <tr>
                    <th>Description of Services</th>
                    <?php if ($hasItemRefColumn): ?>
                      <th>Item Ref</th>
                    <?php endif; ?>
                    <th class="text-end">Qty</th>
                    <th class="text-end">Unit price</th>
                    <th class="text-end">Line total</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($items as $item): ?>
                    <tr>
                      <td><?= e((string)$item['description']) ?></td>
                      <?php if ($hasItemRefColumn): ?>
                        <td class="text-muted"><?= e((string)($item['waybill'] ?? '')) ?></td>
                      <?php endif; ?>
                      <td class="text-end"><?= number_format((float)$item['quantity'], 2) ?></td>
                      <td class="text-end"><?= e($prefix) ?><?= number_format((float)$item['unit_price'], 2) ?></td>
                      <td class="text-end"><?= e($prefix) ?><?= number_format((float)$item['line_total'], 2) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>

            <div class="row">
              <div class="col-md-4 ms-auto">
                <div class="d-flex justify-content-between mb-1">
                  <span>Subtotal:</span>
                  <span><?= e($prefix) ?><?= number_format($subtotal, 2) ?></span>
                </div>

                <div class="d-flex justify-content-between mb-1">
                  <span>Discount:</span>
                  <?php if ($discount > 0): ?>
                    <span>-<?= e($prefix) ?><?= number_format($discount, 2) ?></span>
                  <?php else: ?>
                    <span><?= e($prefix) ?><?= number_format(0, 2) ?></span>
                  <?php endif; ?>
                </div>

                <div class="d-flex justify-content-between mb-1">
                  <span>Tax:</span>
                  <?php if ($taxTotal > 0): ?>
                    <span><?= e($prefix) ?><?= number_format($taxTotal, 2) ?></span>
                  <?php else: ?>
                    <span><?= e($prefix) ?><?= number_format(0, 2) ?></span>
                  <?php endif; ?>
                </div>

                <hr class="my-2">

                <div class="d-flex justify-content-between mb-1 fw-bold">
                  <span>Total:</span>
                  <span><?= e($prefix) ?><?= number_format($total, 2) ?></span>
                </div>

                <div class="d-flex justify-content-between mb-1">
                  <span>Paid:</span>
                  <span><?= e($prefix) ?><?= number_format($paid, 2) ?></span>
                </div>

                <div class="d-flex justify-content-between mb-1">
                  <span>Balance:</span>
                  <span><?= e($prefix) ?><?= number_format($balance, 2) ?></span>
                </div>

                <?php if ($displayCurrencyCode && $displayRate && $displayTotal): ?>
                  <hr class="my-2">
                  <div class="small text-muted mb-1">
                    Approx. total in <?= e((string)$displayCurrencyCode) ?> at rate <?= number_format((float)$displayRate, 6) ?>:
                  </div>
                  <div class="fw-bold">
                    <?= e((string)$displayCurrencyCode) ?> <?= number_format((float)$displayTotal, 2) ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <!-- PRINTABLE PAYMENT SUMMARY (amount + date beside it) -->
            <hr class="my-4">
            <h6 class="mb-2">Payment summary</h6>

            <?php if (!$paymentsOk): ?>
              <div class="text-muted print-muted">Payments are temporarily unavailable.</div>
            <?php elseif (empty($payments)): ?>
              <div class="text-muted print-muted">No payments recorded yet.</div>
            <?php else: ?>
              <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                  <thead class="table-light">
                    <tr>
                      <th style="width: 25%;">Date</th>
                      <th>Details</th>
                      <th class="text-end" style="width: 20%;">Amount</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($payments as $p): ?>
                      <tr>
                        <td><?= e((string)($p['payment_date'] ?? '')) ?></td>
                        <td class="text-muted">
                          <?php
                            $m = trim((string)($p['method'] ?? ''));
                            $r = trim((string)($p['reference'] ?? ''));
                            $n = trim((string)($p['notes'] ?? ''));
                          ?>
                          <?php if ($m !== ''): ?><span class="me-2"><strong><?= e($m) ?></strong></span><?php endif; ?>
                          <?php if ($r !== ''): ?><span class="me-2">Ref: <?= e($r) ?></span><?php endif; ?>
                          <?php if ($n !== ''): ?><span><?= e($n) ?></span><?php endif; ?>
                        </td>
                        <td class="text-end"><?= e($prefix) ?><?= number_format((float)($p['amount'] ?? 0), 2) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                  <tfoot class="table-light">
                    <tr>
                      <th colspan="2" class="text-end">Total paid</th>
                      <th class="text-end"><?= e($prefix) ?><?= number_format($paymentsSum, 2) ?></th>
                    </tr>
                  </tfoot>
                </table>
              </div>
            <?php endif; ?>

            <?php if (!empty($inv['notes'])): ?>
              <hr class="my-4">
              <h6>Notes</h6>
              <p class="mb-0"><?= nl2br(e((string)$inv['notes'])) ?></p>
            <?php endif; ?>

            <?php if (!empty($inv['terms'])): ?>
              <hr class="my-4">
              <h6>Terms</h6>
              <p class="mb-0"><?= nl2br(e((string)$inv['terms'])) ?></p>
            <?php endif; ?>

          </div>
        </div>

        <!-- Payments history (screen UX + receipts links) -->
        <div class="card shadow-sm no-print">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <h2 class="h6 mb-0">Payments</h2>
              <a href="<?= e($recordPayUrl) ?>" class="btn btn-sm btn-outline-success">
                <i class="bi bi-plus-circle"></i> Add payment
              </a>
            </div>

            <?php if (!$paymentsOk): ?>
              <div class="alert alert-warning mb-0">
                Payments are temporarily unavailable.
              </div>
            <?php elseif (empty($payments)): ?>
              <p class="text-muted mb-0">No payments recorded yet.</p>
            <?php else: ?>
              <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                  <thead class="table-light">
                    <tr>
                      <th>Date</th>
                      <th>Method</th>
                      <th>Reference</th>
                      <th>Notes</th>
                      <th>Receipt</th>
                      <th class="text-end">Amount</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($payments as $p): ?>
                      <?php
                        $receiptToken = trim((string)($p['receipt_token'] ?? ''));
                        $receiptNum   = trim((string)($p['receipt_number'] ?? ''));
                        $receiptShareUrl = $receiptToken !== '' ? ($receiptBaseShareUrl . urlencode($receiptToken)) : '';
                      ?>
                      <tr>
                        <td><?= e((string)($p['payment_date'] ?? '')) ?></td>
                        <td><?= e((string)($p['method'] ?? '')) ?></td>
                        <td><?= e((string)($p['reference'] ?? '')) ?></td>
                        <td><?= e((string)($p['notes'] ?? '')) ?></td>

                        <td>
                          <?php if ($receiptShareUrl): ?>
                            <div class="d-flex gap-2 flex-wrap align-items-center">
                              <a class="btn btn-sm btn-outline-primary"
                                 href="<?= e($receiptShareUrl) ?>" target="_blank" rel="noopener">
                                View<?= $receiptNum !== '' ? ' (' . e($receiptNum) . ')' : '' ?>
                              </a>
                              <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary js-copy-link"
                                data-link="<?= e($receiptShareUrl) ?>"
                                data-original-html="Copy link"
                              >
                                Copy link
                              </button>
                            </div>
                          <?php else: ?>
                            <span class="text-muted">—</span>
                          <?php endif; ?>
                        </td>

                        <td class="text-end"><?= e($prefix) ?><?= number_format((float)($p['amount'] ?? 0), 2) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                  <tfoot class="table-light">
                    <tr>
                      <th colspan="5" class="text-end">Total paid</th>
                      <th class="text-end"><?= e($prefix) ?><?= number_format($paymentsSum, 2) ?></th>
                    </tr>
                  </tfoot>
                </table>
              </div>
            <?php endif; ?>

          </div>
        </div>

      </div>
    </main>

    <?php render_footer(); ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
      (function () {
        document.addEventListener('click', function (e) {
          const btn = e.target.closest('.js-copy-link');
          if (!btn) return;

          const link = btn.getAttribute('data-link');
          if (!link) return;

          const originalHtml = btn.getAttribute('data-original-html') || btn.innerHTML;

          navigator.clipboard.writeText(link).then(function () {
            btn.classList.remove('btn-outline-secondary','btn-outline-primary','btn-outline-dark');
            btn.classList.add('btn-primary');
            btn.innerHTML = '<i class="bi bi-check"></i> Copied';

            setTimeout(function () {
              btn.classList.remove('btn-primary');

              // restore original outline class based on what it used to be
              if (btn.classList.contains('btn-outline-dark')) {
                // no-op
              }

              // if it was originally invoice link button it should be outline-primary; delivery is outline-dark; receipt copy is outline-secondary
              // easiest: keep current outline if present; otherwise default to outline-secondary
              if (!btn.classList.contains('btn-outline-secondary') &&
                  !btn.classList.contains('btn-outline-primary') &&
                  !btn.classList.contains('btn-outline-dark')) {
                btn.classList.add('btn-outline-secondary');
              }

              btn.innerHTML = originalHtml;
            }, 1500);
          }).catch(function () {
            alert('Could not copy link. You can copy it manually: ' + link);
          });
        });
      })();
    </script>
  </body>
</html>
