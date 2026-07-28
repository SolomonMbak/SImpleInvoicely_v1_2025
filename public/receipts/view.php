<?php
declare(strict_types=1);

// public/receipts/view.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';
require_login();

require_once BASE_PATH . '/partials/navbar.php';
require_once BASE_PATH . '/partials/footer.php';

$pdo  = db();
$user = current_user();

$activeNav = 'invoices';

// Require active company (multi-tenant safe)
$activeCompanyId = $_SESSION['active_company_id'] ?? null;
if (!$activeCompanyId) {
    set_flash('company_error', 'Please choose a company first.');
    redirect('companies/index.php');
}

// Prefer token-based lookup
$t  = trim((string)($_GET['t'] ?? ''));
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($t === '' && $id <= 0) {
    set_flash('invoice_error', 'Receipt not found.');
    redirect('invoices/index.php');
}

function ensure_receipt_token(PDO $pdo, int $receiptId, int $userId, int $companyId, ?string $existingToken): string
{
    $tok = trim((string)$existingToken);
    if ($tok !== '') return $tok;

    $tok = bin2hex(random_bytes(32));

    $upd = $pdo->prepare(
        'UPDATE receipts
         SET public_token = :t, updated_at = NOW()
         WHERE id = :id AND user_id = :uid AND company_id = :cid
         LIMIT 1'
    );
    $upd->execute([
        ':t'   => $tok,
        ':id'  => $receiptId,
        ':uid' => $userId,
        ':cid' => $companyId,
    ]);

    return $tok;
}

/**
 * Canonical redirect:
 * If user hits view.php?id=123, redirect to view.php?t=<token>
 * (and auto-generate token if missing).
 */
if ($t === '' && $id > 0) {
    $legacyStmt = $pdo->prepare(
        'SELECT id, public_token
         FROM receipts
         WHERE id = :id AND user_id = :uid AND company_id = :cid
         LIMIT 1'
    );
    $legacyStmt->execute([
        ':id'  => $id,
        ':uid' => (int)$user['id'],
        ':cid' => (int)$activeCompanyId,
    ]);
    $legacy = $legacyStmt->fetch();

    if (!$legacy) {
        set_flash('invoice_error', 'Receipt not found.');
        redirect('invoices/index.php');
    }

    $tok = ensure_receipt_token(
        $pdo,
        (int)$legacy['id'],
        (int)$user['id'],
        (int)$activeCompanyId,
        $legacy['public_token'] ?? null
    );

    redirect('receipts/view.php?t=' . urlencode($tok));
}

// Load receipt (token path)
$stmt = $pdo->prepare(
    'SELECT
        r.*,
        p.amount, p.currency_code, p.payment_date, p.method, p.reference, p.notes,
        i.id AS invoice_id, i.invoice_number, i.base_total, i.base_currency_code, i.public_token AS invoice_public_token,
        c.name AS client_name, c.email AS client_email, c.phone AS client_phone, c.address AS client_address,
        co.name AS company_name
     FROM receipts r
     JOIN payments p ON p.id = r.payment_id
     JOIN invoices i ON i.id = r.invoice_id
     LEFT JOIN clients c ON c.id = i.client_id
     LEFT JOIN companies co ON co.id = r.company_id
     WHERE r.public_token = :t
       AND r.user_id = :uid
       AND r.company_id = :cid
     LIMIT 1'
);
$stmt->execute([
    ':t'   => $t,
    ':uid' => (int)$user['id'],
    ':cid' => (int)$activeCompanyId,
]);

$receipt = $stmt->fetch();
if (!$receipt) {
    set_flash('invoice_error', 'Receipt not found.');
    redirect('invoices/index.php');
}

// Safety: ensure token exists (older rows)
$receipt['public_token'] = ensure_receipt_token(
    $pdo,
    (int)$receipt['id'],
    (int)$user['id'],
    (int)$activeCompanyId,
    $receipt['public_token'] ?? null
);

// Invoice totals + outstanding balance (source-of-truth: SUM(payments))
$invoiceId  = (int)($receipt['invoice_id'] ?? 0);
$baseTotal  = (float)($receipt['base_total'] ?? 0);

$paidSoFar = 0.0;
try {
    $sumStmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount),0) AS s
         FROM payments
         WHERE invoice_id = :iid AND user_id = :uid AND (company_id = :cid OR company_id IS NULL)'
    );
    $sumStmt->execute([
        ':iid' => $invoiceId,
        ':uid' => (int)$user['id'],
        ':cid' => (int)$activeCompanyId,
    ]);
    $paidSoFar = (float)($sumStmt->fetch()['s'] ?? 0);
} catch (Throwable $e) {
    $paidSoFar = 0.0;
}

$balance = $baseTotal - $paidSoFar;
if ($balance < 0) $balance = 0.0;

// Back to invoice (token-first)
$invoiceToken = trim((string)($receipt['invoice_public_token'] ?? ''));
$backToInvoiceUrl = $invoiceToken !== ''
    ? (rtrim((string)BASE_URL, '/') . '/invoices/view.php?t=' . urlencode($invoiceToken))
    : (rtrim((string)BASE_URL, '/') . '/invoices/view.php?id=' . (int)$invoiceId);

// Receipt issued date (defensive)
$receiptIssued = (string)($receipt['issued_at'] ?? '');
if ($receiptIssued === '') $receiptIssued = (string)($receipt['receipt_date'] ?? '');

// Public share URL for receipt
$receiptToken = trim((string)($receipt['public_token'] ?? ''));
$shareUrl = $receiptToken !== ''
    ? (rtrim((string)BASE_URL, '/') . '/receipts/share.php?t=' . urlencode($receiptToken))
    : '';

?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Receipt <?= e((string)$receipt['receipt_number']) ?> – Invoicing by GOJEMS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">

    <style>
      @media print {
        nav.navbar, footer, .no-print { display: none !important; }
        body { background: #ffffff !important; }
        .card { border: 0 !important; box-shadow: none !important; }
      }
    </style>
  </head>

  <body class="bg-light d-flex flex-column min-vh-100">
    <?php render_navbar($activeNav); ?>

    <main class="flex-grow-1">
      <div class="container py-4" style="max-width: 980px;">

        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
          <div>
            <h1 class="h5 mb-1">Payment Receipt</h1>
            <div class="text-muted small">
              Receipt No: <strong><?= e((string)$receipt['receipt_number']) ?></strong>
              • Invoice: <strong><?= e((string)$receipt['invoice_number']) ?></strong>
            </div>
          </div>

          <div class="d-flex gap-2 flex-wrap justify-content-end">
            <a class="btn btn-outline-secondary btn-sm" href="<?= e($backToInvoiceUrl) ?>">
              <i class="bi bi-arrow-left"></i> Back to invoice
            </a>

            <?php if ($shareUrl): ?>
              <a class="btn btn-outline-primary btn-sm" href="<?= e($shareUrl) ?>" target="_blank" rel="noopener">
                <i class="bi bi-box-arrow-up-right"></i> Open public receipt
              </a>
              <button type="button" class="btn btn-outline-primary btn-sm js-copy-link" data-link="<?= e($shareUrl) ?>">
                <i class="bi bi-link-45deg"></i> Copy public link
              </button>
            <?php endif; ?>

            <button class="btn btn-primary btn-sm" onclick="window.print();">
              <i class="bi bi-printer"></i> Print
            </button>
          </div>
        </div>

        <div class="card shadow-sm">
          <div class="card-body">

            <div class="row mb-3">
              <div class="col-md-6">
                <div class="fw-semibold"><?= e((string)($receipt['company_name'] ?? ($_SESSION['active_company_name'] ?? 'Company'))) ?></div>
                <div class="text-muted small">Received from client and applied to the invoice below.</div>
              </div>
              <div class="col-md-6 text-md-end">
                <div class="small text-muted">
                  Receipt date: <?= e($receiptIssued !== '' ? $receiptIssued : '—') ?><br>
                  Payment date: <?= e((string)($receipt['payment_date'] ?? '')) ?>
                </div>
              </div>
            </div>

            <div class="row mb-4">
              <div class="col-md-6">
                <h2 class="h6">Received from</h2>
                <div class="fw-semibold"><?= e((string)($receipt['client_name'] ?? 'Client')) ?></div>
                <?php if (!empty($receipt['client_email'])): ?><div class="text-muted"><?= e((string)$receipt['client_email']) ?></div><?php endif; ?>
                <?php if (!empty($receipt['client_phone'])): ?><div class="text-muted"><?= e((string)$receipt['client_phone']) ?></div><?php endif; ?>
                <?php if (!empty($receipt['client_address'])): ?><div class="text-muted"><?= nl2br(e((string)$receipt['client_address'])) ?></div><?php endif; ?>
              </div>

              <div class="col-md-6">
                <h2 class="h6">Payment details</h2>
                <div class="d-flex justify-content-between">
                  <span>Amount received</span>
                  <span class="fw-semibold">
                    <?= e((string)($receipt['currency_code'] ?? '')) ?>
                    <?= number_format((float)($receipt['amount'] ?? 0), 2) ?>
                  </span>
                </div>
                <div class="d-flex justify-content-between">
                  <span>Method</span>
                  <span><?= e((string)($receipt['method'] ?? '—')) ?></span>
                </div>
                <div class="d-flex justify-content-between">
                  <span>Reference</span>
                  <span><?= e((string)($receipt['reference'] ?? '—')) ?></span>
                </div>
                <?php if (!empty($receipt['notes'])): ?>
                  <div class="mt-2 text-muted small"><?= nl2br(e((string)$receipt['notes'])) ?></div>
                <?php endif; ?>
              </div>
            </div>

            <hr>

            <h2 class="h6">Invoice summary</h2>
            <div class="row">
              <div class="col-md-6 ms-auto">
                <div class="d-flex justify-content-between mb-1">
                  <span>Invoice total</span>
                  <span class="fw-semibold">
                    <?= e((string)($receipt['base_currency_code'] ?? '')) ?>
                    <?= number_format($baseTotal, 2) ?>
                  </span>
                </div>
                <div class="d-flex justify-content-between mb-1">
                  <span>Total paid so far</span>
                  <span class="fw-semibold">
                    <?= e((string)($receipt['base_currency_code'] ?? '')) ?>
                    <?= number_format($paidSoFar, 2) ?>
                  </span>
                </div>
                <div class="d-flex justify-content-between mb-1">
                  <span>Outstanding balance</span>
                  <span class="fw-semibold">
                    <?= e((string)($receipt['base_currency_code'] ?? '')) ?>
                    <?= number_format($balance, 2) ?>
                  </span>
                </div>
              </div>
            </div>

            <p class="small text-muted mt-3 mb-0">
              This receipt was generated by GOJEMS Invoicing.
            </p>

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

          navigator.clipboard.writeText(link).then(function () {
            btn.classList.remove('btn-outline-primary');
            btn.classList.add('btn-primary');
            btn.innerHTML = '<i class="bi bi-check"></i> Copied';
            setTimeout(function () {
              btn.classList.remove('btn-primary');
              btn.classList.add('btn-outline-primary');
              btn.innerHTML = '<i class="bi bi-link-45deg"></i> Copy public link';
            }, 1500);
          }).catch(function () {
            alert('Could not copy link. You can copy it manually: ' + link);
          });
        });
      })();
    </script>
  </body>
</html>
