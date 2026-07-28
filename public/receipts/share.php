<?php
declare(strict_types=1);

// public/receipts/share.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';

$pdo = db();

function si_fmt_money(float $amount): string
{
    return number_format($amount, 2);
}

$token = trim((string)($_GET['t'] ?? ''));

if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
    http_response_code(404);
    $receipt = null;
} else {
    $stmt = $pdo->prepare(
        'SELECT
            r.*,
            p.amount        AS payment_amount,
            p.currency_code AS payment_currency,
            p.payment_date  AS payment_date,
            p.method        AS payment_method,
            p.reference     AS payment_reference,
            p.notes         AS payment_notes,

            i.invoice_number,
            i.base_currency_code,
            i.base_total,
            i.amount_paid,
            i.public_token  AS invoice_public_token,

            c.name          AS client_name,
            c.email         AS client_email,
            c.phone         AS client_phone,
            c.address       AS client_address,

            co.name         AS company_name,
            co.country      AS company_country,
            co.address      AS company_address,
            co.phone        AS company_phone,
            co.email        AS company_email,
            co.logo_path    AS company_logo
         FROM receipts r
         JOIN payments p  ON p.id = r.payment_id
         JOIN invoices i  ON i.id = r.invoice_id
         LEFT JOIN companies co ON co.id = r.company_id
         LEFT JOIN clients  c   ON c.id = i.client_id
         WHERE r.public_token = :t
         LIMIT 1'
    );
    $stmt->execute([':t' => $token]);
    $receipt = $stmt->fetch() ?: null;

    if (!$receipt) {
        http_response_code(404);
    }
}

function safe_logo_url(string $path): string
{
    $path = trim($path);
    if ($path === '' || !defined('BASE_URL')) return '';
    return rtrim((string)BASE_URL, '/') . '/' . ltrim($path, '/');
}

?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>
      <?php if ($receipt): ?>
        Receipt <?= htmlspecialchars((string)$receipt['receipt_number'], ENT_QUOTES, 'UTF-8') ?> – SimpleInvoicely
      <?php else: ?>
        Receipt not found – SimpleInvoicely
      <?php endif; ?>
    </title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <?php if (defined('BASE_URL')): ?>
      <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
    <?php endif; ?>

    <style>
      body { background-color: #f7f7f9; }
      .si-public-header { background: linear-gradient(90deg,#005bea,#00c6fb); color: #fff; }
      .si-public-brand-main { font-weight: 700; font-size: 1.15rem; }
      .si-public-brand-sub { font-size: 0.75rem; opacity: .9; }
      .si-receipt-card { max-width: 800px; margin: 2rem auto; }
      @media print {
        .si-public-header, .si-public-actions { display: none !important; }
        body { background: #fff; }
        .si-receipt-card { box-shadow: none !important; margin-top: 0; }
      }
    </style>
  </head>
  <body>
    <header class="si-public-header py-2">
      <div class="container d-flex justify-content-between align-items-center">
        <div>
          <div class="si-public-brand-main">SimpleInvoicely</div>
          <div class="si-public-brand-sub">simpleinvoicely.com</div>
        </div>
        <div class="small">Secure receipt link powered by SimpleInvoicely</div>
      </div>
    </header>

    <?php if (!$receipt): ?>
      <div class="container py-5 text-center">
        <h1 class="h4 mb-3">Receipt not found</h1>
        <p class="text-muted mb-0">This receipt link is invalid or may have been revoked.</p>
      </div>
    <?php else: ?>
      <?php
        $companyLogoUrl = safe_logo_url((string)($receipt['company_logo'] ?? ''));

        // Display issued date robustly
        $issuedAt = (string)($receipt['issued_at'] ?? '');
        if ($issuedAt === '') $issuedAt = (string)($receipt['receipt_date'] ?? '');

        // If receipt table has notes, show it; else use payment notes
        $notes = (string)($receipt['notes'] ?? '');
        if ($notes === '') $notes = (string)($receipt['payment_notes'] ?? '');

        $companyName = (string)($receipt['company_name'] ?? '');
        if ($companyName === '') $companyName = 'Receipt';
      ?>

      <div class="container si-receipt-card">
        <div class="card shadow-sm">
          <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-start mb-4">
              <div class="d-flex align-items-start">
                <?php if ($companyLogoUrl): ?>
                  <img
                    src="<?= htmlspecialchars($companyLogoUrl, ENT_QUOTES, 'UTF-8') ?>"
                    alt="Company logo"
                    style="max-height:60px;max-width:120px;object-fit:contain;margin-right:1rem;border:1px solid #eee;padding:4px;background:#fff;"
                  >
                <?php endif; ?>
                <div>
                  <h1 class="h5 mb-1"><?= e($companyName) ?></h1>
                  <div class="small text-muted">
                    <?= e((string)($receipt['company_address'] ?? '')) ?><br>
                    <?= e((string)($receipt['company_country'] ?? '')) ?><br>
                    <?php if (!empty($receipt['company_email'])): ?>
                      Email: <?= e((string)$receipt['company_email']) ?><br>
                    <?php endif; ?>
                    <?php if (!empty($receipt['company_phone'])): ?>
                      Phone: <?= e((string)$receipt['company_phone']) ?>
                    <?php endif; ?>
                  </div>
                </div>
              </div>

              <div class="text-end">
                <h2 class="h4 mb-1">Receipt</h2>
                <div class="small text-muted">
                  Receipt # <strong><?= e((string)$receipt['receipt_number']) ?></strong><br>
                  Issued: <?= e($issuedAt !== '' ? $issuedAt : '—') ?><br>
                  For invoice: <?= e((string)($receipt['invoice_number'] ?? '—')) ?>
                </div>
              </div>
            </div>

            <div class="row mb-4">
              <div class="col-md-6">
                <h6 class="text-uppercase small text-muted">Received from</h6>
                <p class="mb-1 fw-semibold"><?= e((string)($receipt['client_name'] ?? 'Client')) ?></p>
                <div class="small text-muted">
                  <?php if (!empty($receipt['client_address'])): ?>
                    <?= nl2br(e((string)$receipt['client_address'])) ?><br>
                  <?php endif; ?>
                  <?php if (!empty($receipt['client_email'])): ?>
                    Email: <?= e((string)$receipt['client_email']) ?><br>
                  <?php endif; ?>
                  <?php if (!empty($receipt['client_phone'])): ?>
                    Phone: <?= e((string)$receipt['client_phone']) ?>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <div class="mb-4">
              <h6 class="text-uppercase small text-muted">Payment details</h6>
              <table class="table table-sm mb-0">
                <tr>
                  <th style="width: 160px;">Amount received</th>
                  <td class="text-end">
                    <?= e((string)($receipt['payment_currency'] ?? '')) ?>
                    <?= si_fmt_money((float)($receipt['payment_amount'] ?? 0)) ?>
                  </td>
                </tr>
                <tr>
                  <th>Date</th>
                  <td class="text-end"><?= e((string)($receipt['payment_date'] ?? '')) ?></td>
                </tr>
                <tr>
                  <th>Method</th>
                  <td class="text-end"><?= e((string)($receipt['payment_method'] ?? '—')) ?></td>
                </tr>
                <tr>
                  <th>Reference</th>
                  <td class="text-end"><?= e((string)($receipt['payment_reference'] ?? '—')) ?></td>
                </tr>
              </table>
            </div>

            <?php if ($notes !== ''): ?>
              <div class="mb-0">
                <h6 class="text-uppercase small text-muted mb-1">Notes</h6>
                <p class="small mb-0"><?= nl2br(e($notes)) ?></p>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="si-public-actions text-end mt-3 mb-4">
          <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Print / Save as PDF
          </button>
        </div>
      </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  </body>
</html>
