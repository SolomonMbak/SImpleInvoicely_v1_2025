<?php
declare(strict_types=1);

// public/invoices/waybill_share.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';

$pdo = db();

function wb_e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }

$token = trim((string)($_GET['t'] ?? ''));

if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
    http_response_code(404);
    $inv = null;
} else {
    $stmt = $pdo->prepare(
        'SELECT i.*,
                c.name  AS client_name,
                c.email AS client_email,
                c.phone AS client_phone,
                c.address AS client_address,
                co.name AS company_name,
                co.country AS company_country,
                co.address AS company_address,
                co.phone AS company_phone,
                co.email AS company_email,
                co.logo_path AS company_logo
         FROM invoices i
         LEFT JOIN companies co ON co.id = i.company_id
         LEFT JOIN clients  c   ON c.id = i.client_id
         WHERE i.public_token = :t
         LIMIT 1'
    );
    $stmt->execute([':t' => $token]);
    $inv = $stmt->fetch() ?: null;

    if (!$inv) http_response_code(404);
}

$items = [];
if ($inv) {
    $itemStmt = $pdo->prepare(
        'SELECT description, waybill, quantity
         FROM invoice_items
         WHERE invoice_id = :iid
         ORDER BY id ASC'
    );
    $itemStmt->execute([':iid' => (int)$inv['id']]);
    $items = $itemStmt->fetchAll() ?: [];
}

$logoPath = $inv ? trim((string)($inv['company_logo'] ?? '')) : '';
$logoUrl = '';
if ($inv && $logoPath !== '' && defined('BASE_URL')) {
    $logoUrl = rtrim((string)BASE_URL, '/') . '/' . ltrim($logoPath, '/');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?= $inv ? ('Waybill – ' . wb_e((string)$inv['invoice_number'])) : 'Waybill not found' ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">

  <style>
    body { background:#f7f7f9; }
    .wb-wrap { max-width: 960px; margin: 2rem auto; }
    @media print {
      .no-print { display:none !important; }
      body { background:#fff !important; }
      .card { box-shadow:none !important; border:0 !important; }
      .wb-wrap { margin:0 !important; max-width:none !important; }
    }
  </style>
</head>

<body>
<?php if (!$inv): ?>
  <div class="container py-5 text-center">
    <h1 class="h4 mb-2">Waybill not found</h1>
    <p class="text-muted mb-0">This link is invalid or the waybill may have been revoked.</p>
  </div>
<?php else: ?>

  <div class="container wb-wrap">
    <div class="card shadow-sm">
      <div class="card-body p-4">

        <div class="d-flex justify-content-between align-items-start mb-4">
          <div class="d-flex align-items-start">
            <?php if ($logoUrl): ?>
              <img src="<?= wb_e($logoUrl) ?>" alt="Company logo"
                   style="max-height:60px;max-width:150px;object-fit:contain;margin-right:1rem;border:1px solid #eee;padding:4px;background:#fff;">
            <?php endif; ?>
            <div>
              <h1 class="h5 mb-1"><?= wb_e((string)($inv['company_name'] ?? 'Company')) ?></h1>
              <div class="small text-muted">
                <?= nl2br(wb_e((string)($inv['company_address'] ?? ''))) ?><br>
                <?= wb_e((string)($inv['company_country'] ?? '')) ?><br>
                <?php if (!empty($inv['company_email'])): ?>Email: <?= wb_e((string)$inv['company_email']) ?><br><?php endif; ?>
                <?php if (!empty($inv['company_phone'])): ?>Phone: <?= wb_e((string)$inv['company_phone']) ?><?php endif; ?>
              </div>
            </div>
          </div>

          <div class="text-end">
            <div class="d-flex align-items-center justify-content-end gap-2 mb-1">
              <h2 class="h4 mb-0">Waybill</h2>
            </div>
            <div class="small text-muted">
              Ref: <strong><?= wb_e((string)$inv['invoice_number']) ?></strong><br>
              Date: <?= wb_e((string)($inv['invoice_date'] ?? '')) ?><br>
              <?php if (!empty($inv['due_date'])): ?>
                Due: <?= wb_e((string)$inv['due_date']) ?><br>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="row mb-4">
          <div class="col-md-6">
            <h6 class="text-uppercase small text-muted">Delivery to</h6>
            <div class="fw-semibold"><?= wb_e((string)($inv['client_name'] ?? 'Client')) ?></div>
            <div class="small text-muted">
              <?php if (!empty($inv['client_address'])): ?>
                <?= nl2br(wb_e((string)$inv['client_address'])) ?><br>
              <?php endif; ?>
              <?php if (!empty($inv['client_email'])): ?>
                Email: <?= wb_e((string)$inv['client_email']) ?><br>
              <?php endif; ?>
              <?php if (!empty($inv['client_phone'])): ?>
                Phone: <?= wb_e((string)$inv['client_phone']) ?>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="table-responsive mb-4">
          <table class="table table-bordered align-middle">
            <thead class="table-light">
              <tr>
                <th style="width:60px;">S/N</th>
                <th>Description of Services</th>
                <th style="width:160px;">Waybill / Item Ref</th>
                <th class="text-end" style="width:140px;">Qty</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($items)): ?>
                <tr><td colspan="4" class="text-center text-muted">No items found.</td></tr>
              <?php else: ?>
                <?php foreach ($items as $i => $it): ?>
                  <tr>
                    <td><?= (int)($i + 1) ?></td>
                    <td><?= nl2br(wb_e((string)($it['description'] ?? ''))) ?></td>
                    <td><?= wb_e((string)($it['waybill'] ?? '')) ?></td>
                    <td class="text-end"><?= number_format((float)($it['quantity'] ?? 0), 2) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <div class="row mt-4">
          <div class="col-md-6">
            <div class="small text-muted">Received by:</div>
            <div style="height:40px;border-bottom:1px solid #ddd;"></div>
          </div>
          <div class="col-md-3 mt-3 mt-md-0">
            <div class="small text-muted">Signature:</div>
            <div style="height:40px;border-bottom:1px solid #ddd;"></div>
          </div>
          <div class="col-md-3 mt-3 mt-md-0">
            <div class="small text-muted">Date:</div>
            <div style="height:40px;border-bottom:1px solid #ddd;"></div>
          </div>
        </div>

      </div>
    </div>

    <div class="no-print text-end mt-3">
      <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
        <i class="bi bi-printer me-1"></i>Print / Save as PDF
      </button>
    </div>
  </div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
