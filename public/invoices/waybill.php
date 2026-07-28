<?php
declare(strict_types=1);

// public/invoices/waybill.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';
require_login();

$pdo  = db();
$user = current_user();

require_once BASE_PATH . '/partials/navbar.php';
require_once BASE_PATH . '/partials/footer.php';

$activeNav = 'invoices';

$t = trim((string)($_GET['t'] ?? ''));
if ($t === '') {
    set_flash('invoice_error', 'Waybill not found.');
    redirect('invoices/index.php');
}

// Load invoice (must belong to logged-in user)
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
     JOIN clients c ON c.id = i.client_id
     LEFT JOIN companies co ON co.id = i.company_id
     WHERE i.public_token = :t AND i.user_id = :uid
     LIMIT 1'
);
$stmt->execute([
    ':t'   => $t,
    ':uid' => (int)$user['id'],
]);

$inv = $stmt->fetch();
if (!$inv) {
    set_flash('invoice_error', 'Waybill not found.');
    redirect('invoices/index.php');
}

// Load items (NO PRICES)
$itemStmt = $pdo->prepare(
    'SELECT description, waybill, quantity
     FROM invoice_items
     WHERE invoice_id = :iid
     ORDER BY id ASC'
);
$itemStmt->execute([':iid' => (int)$inv['id']]);
$items = $itemStmt->fetchAll() ?: [];

// Detect if Item Ref column should be shown
$hasItemRef = false;
foreach ($items as $it) {
    if (trim((string)($it['waybill'] ?? '')) !== '') {
        $hasItemRef = true;
        break;
    }
}

$token = trim((string)($inv['public_token'] ?? ''));

$logoPath = trim((string)($inv['company_logo'] ?? ''));
$logoUrl = ($logoPath !== '' && defined('BASE_URL'))
    ? rtrim((string)BASE_URL, '/') . '/' . ltrim($logoPath, '/')
    : '';

$publicWaybillUrl = rtrim((string)BASE_URL, '/') . '/invoices/waybill_share.php?t=' . urlencode($token);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Delivery Note – <?= e((string)$inv['invoice_number']) ?> – GOJEMS</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">

  <style>
    .wb-wrap { max-width: 960px; margin: 0 auto; }
    @media print {
      nav.navbar, footer, .no-print { display:none !important; }
      body { background:#fff !important; }
      .card { border:0 !important; box-shadow:none !important; }
    }
  </style>
</head>

<body class="bg-light d-flex flex-column min-vh-100">
<?php render_navbar($activeNav); ?>

<main class="flex-grow-1">
  <div class="container py-4 wb-wrap">

    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
      <div>
        <h1 class="h4 mb-0">Delivery Note</h1>
        <div class="text-muted small">
          Reference: <strong><?= e((string)$inv['invoice_number']) ?></strong>
        </div>
      </div>

      <div class="d-flex gap-2 flex-wrap justify-content-end">
        <a href="<?= e(BASE_URL) ?>/invoices/view.php?t=<?= e(urlencode($token)) ?>"
           class="btn btn-outline-secondary btn-sm">
          <i class="bi bi-arrow-left"></i> Back to invoice
        </a>

        <button type="button"
                class="btn btn-outline-primary btn-sm js-copy-link"
                data-link="<?= e($publicWaybillUrl) ?>">
          <i class="bi bi-link-45deg"></i> Copy public link
        </button>

        <button onclick="window.print();" class="btn btn-primary btn-sm">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card shadow-sm">
      <div class="card-body p-4">

        <div class="d-flex justify-content-between align-items-start mb-4">
          <div class="d-flex align-items-start">
            <?php if ($logoUrl): ?>
              <img src="<?= e($logoUrl) ?>" alt="Company logo"
                   style="max-height:60px;max-width:150px;object-fit:contain;margin-right:1rem;">
            <?php endif; ?>

            <div>
              <div class="fw-bold">
                <?= e((string)($inv['company_name'] ?? $user['business_name'])) ?>
              </div>
              <div class="text-muted small">
                <?= nl2br(e((string)($inv['company_address'] ?? ''))) ?><br>
                <?= e((string)($inv['company_country'] ?? '')) ?>
              </div>
            </div>
          </div>

          <div class="text-end small">
            <div><strong>Date:</strong> <?= e((string)($inv['invoice_date'] ?? '')) ?></div>
            <div class="mt-2">
              <strong>Delivery Ref:</strong> <?= e((string)$inv['invoice_number']) ?>
            </div>
          </div>
        </div>

        <div class="row mb-4">
          <div class="col-md-6">
            <h6 class="mb-2">Delivery to</h6>
            <div class="fw-bold"><?= e((string)$inv['client_name']) ?></div>
            <div class="text-muted small">
              <?= nl2br(e((string)($inv['client_address'] ?? ''))) ?>
            </div>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-bordered align-middle">
            <thead class="table-light">
              <tr>
                <th style="width:60px;">S/N</th>
                <th>Description of Services</th>
                <?php if ($hasItemRef): ?>
                  <th style="width:160px;">Item Ref (optional)</th>
                <?php endif; ?>
                <th class="text-end" style="width:140px;">Qty</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($items)): ?>
                <tr>
                  <td colspan="<?= $hasItemRef ? 4 : 3 ?>"
                      class="text-center text-muted">
                    No items found.
                  </td>
                </tr>
              <?php else: ?>
                <?php foreach ($items as $i => $it): ?>
                  <tr>
                    <td><?= $i + 1 ?></td>
                    <td><?= nl2br(e((string)$it['description'])) ?></td>
                    <?php if ($hasItemRef): ?>
                      <td><?= e((string)($it['waybill'] ?? '')) ?></td>
                    <?php endif; ?>
                    <td class="text-end">
                      <?= number_format((float)$it['quantity'], 2) ?>
                    </td>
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
    navigator.clipboard.writeText(link).then(() => {
      btn.classList.replace('btn-outline-primary', 'btn-primary');
      btn.innerHTML = '<i class="bi bi-check"></i> Copied';
      setTimeout(() => {
        btn.classList.replace('btn-primary', 'btn-outline-primary');
        btn.innerHTML = '<i class="bi bi-link-45deg"></i> Copy public link';
      }, 1500);
    });
  });
})();
</script>
</body>
</html>
