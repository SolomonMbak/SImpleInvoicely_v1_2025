<?php
declare(strict_types=1);

// public/dashboard.php
require_once __DIR__ . '/../app/Core/bootstrap.php';
require_login();

// Load UI partials
require_once BASE_PATH . '/partials/navbar.php';
require_once BASE_PATH . '/partials/footer.php';

$pdo  = db();
$user = current_user();

// Active nav key for navbar highlighting
$activeNav = 'dashboard';

// Determine active company (if any)
$activeCompanyId  = $_SESSION['active_company_id'] ?? null;
$companyFilterSql = '';
$params           = [':uid' => (int)$user['id']];

$activeCompany = null;

if ($activeCompanyId) {
    $companyFilterSql = ' AND company_id = :cid';
    $params[':cid']   = (int)$activeCompanyId;

    $coStmt = $pdo->prepare(
        'SELECT name, default_currency_code
         FROM companies
         WHERE id = :cid AND user_id = :uid
         LIMIT 1'
    );
    $coStmt->execute([
        ':cid' => (int)$activeCompanyId,
        ':uid' => (int)$user['id'],
    ]);
    $activeCompany = $coStmt->fetch() ?: null;

    // If company id is invalid, ignore filter to avoid breaking dashboard
    if (!$activeCompany) {
        $activeCompanyId  = null;
        $companyFilterSql = '';
        $params           = [':uid' => (int)$user['id']];
    }
}

// Ensure invoice has token (so we can link with ?t= everywhere)
function ensure_invoice_token(PDO $pdo, int $invoiceId, int $userId, ?string $existingToken): string
{
    $tok = trim((string)$existingToken);
    if ($tok !== '') return $tok;

    $tok = bin2hex(random_bytes(32));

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

    return $tok;
}

// ---------- Quick stats ----------

// Total invoices
$statTotal = $pdo->prepare(
    'SELECT COUNT(*) AS c
     FROM invoices
     WHERE user_id = :uid' . $companyFilterSql
);
$statTotal->execute($params);
$totalInvoices = (int)($statTotal->fetch()['c'] ?? 0);

// Unpaid (status = sent or partial, amount_paid < base_total)
$statUnpaid = $pdo->prepare(
    'SELECT COUNT(*) AS c
     FROM invoices
     WHERE user_id = :uid' . $companyFilterSql . '
       AND status IN ("sent","partial")
       AND amount_paid < base_total'
);
$statUnpaid->execute($params);
$unpaidInvoices = (int)($statUnpaid->fetch()['c'] ?? 0);

// Paid (status = paid)
$statPaid = $pdo->prepare(
    'SELECT COUNT(*) AS c
     FROM invoices
     WHERE user_id = :uid' . $companyFilterSql . '
       AND status = "paid"'
);
$statPaid->execute($params);
$paidInvoices = (int)($statPaid->fetch()['c'] ?? 0);

// Total collected (sum of amount_paid)
$statCollected = $pdo->prepare(
    'SELECT COALESCE(SUM(amount_paid),0) AS total
     FROM invoices
     WHERE user_id = :uid' . $companyFilterSql
);
$statCollected->execute($params);
$totalCollected = (float)($statCollected->fetch()['total'] ?? 0);

// Base currency for display
$displayCurrency = $activeCompany['default_currency_code']
    ?? ($user['default_currency_code'] ?? 'USD');

// Recent invoices (10 latest)
$recentFilterSql = $activeCompanyId ? ' AND i.company_id = :cid' : '';

$recentStmt = $pdo->prepare(
    'SELECT i.id,
            i.invoice_number,
            i.base_total,
            i.amount_paid,
            i.status,
            i.invoice_date,
            i.public_token,
            c.name AS client_name
     FROM invoices i
     LEFT JOIN clients c ON c.id = i.client_id
     WHERE i.user_id = :uid' . $recentFilterSql . '
     ORDER BY i.created_at DESC
     LIMIT 10'
);
$recentStmt->execute($params);
$recentInvoices = $recentStmt->fetchAll() ?: [];

?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Dashboard – <?= e(APP_NAME ?? 'SimpleInvoicely') ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
  </head>
  <body class="bg-light d-flex flex-column min-vh-100">

    <?php render_navbar($activeNav); ?>

    <main class="flex-grow-1">
      <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <div>
            <h1 class="h4 mb-1">Dashboard</h1>
            <p class="text-muted small mb-0">
              Welcome back, <?= e($user['name'] ?? 'there') ?>.
              <?php if ($activeCompany): ?>
                Working in <strong><?= e($activeCompany['name']) ?></strong>.
              <?php else: ?>
                No active company selected – choose one under
                <a href="<?= e(BASE_URL) ?>/companies/index.php">Companies</a>.
              <?php endif; ?>
            </p>
          </div>
          <div>
            <a href="<?= e(BASE_URL) ?>/invoices/create.php" class="btn btn-primary">
              <i class="bi bi-file-earmark-plus"></i> New invoice
            </a>
          </div>
        </div>

        <div class="row g-3 mb-4">
          <div class="col-md-3">
            <div class="card shadow-sm border-0 h-100">
              <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <span class="text-muted small">Total invoices</span>
                  <span class="text-primary"><i class="bi bi-files"></i></span>
                </div>
                <div class="h3 mb-0"><?= number_format($totalInvoices) ?></div>
              </div>
            </div>
          </div>

          <div class="col-md-3">
            <div class="card shadow-sm border-0 h-100">
              <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <span class="text-muted small">Unpaid</span>
                  <span class="text-warning"><i class="bi bi-exclamation-circle"></i></span>
                </div>
                <div class="h3 mb-0"><?= number_format($unpaidInvoices) ?></div>
              </div>
            </div>
          </div>

          <div class="col-md-3">
            <div class="card shadow-sm border-0 h-100">
              <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <span class="text-muted small">Paid</span>
                  <span class="text-success"><i class="bi bi-check-circle"></i></span>
                </div>
                <div class="h3 mb-0"><?= number_format($paidInvoices) ?></div>
              </div>
            </div>
          </div>

          <div class="col-md-3">
            <div class="card shadow-sm border-0 h-100">
              <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <span class="text-muted small">Total collected</span>
                  <span class="text-info"><i class="bi bi-cash-stack"></i></span>
                </div>
                <div class="h3 mb-0">
                  <?= e($displayCurrency) ?> <?= number_format($totalCollected, 2) ?>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="card shadow-sm border-0">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h2 class="h6 mb-0">Recent invoices</h2>
              <a href="<?= e(BASE_URL) ?>/invoices/index.php" class="btn btn-sm btn-outline-secondary">View all</a>
            </div>

            <?php if (empty($recentInvoices)): ?>
              <p class="text-muted mb-0">
                You do not have any invoices yet.
                <a href="<?= e(BASE_URL) ?>/invoices/create.php">Create your first invoice.</a>
              </p>
            <?php else: ?>
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                  <thead class="table-light">
                    <tr>
                      <th>Invoice</th>
                      <th>Client</th>
                      <th>Date</th>
                      <th class="text-end">Total</th>
                      <th class="text-end">Paid</th>
                      <th>Status</th>
                      <th class="text-end">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($recentInvoices as $invRow): ?>
                      <?php
                        
                        $status = strtolower(trim((string)($invRow['status'] ?? 'unpaid')));
                        if ($status === '' || $status === 'draft') $status = 'unpaid';

                        $badge  = 'secondary'; // unpaid
                        if ($status === 'sent')    $badge = 'primary';
                        if ($status === 'partial') $badge = 'warning text-dark';
                        if ($status === 'paid')    $badge = 'success';
                        if ($status === 'void')    $badge = 'dark';


                        $token = ensure_invoice_token(
                            $pdo,
                            (int)($invRow['id'] ?? 0),
                            (int)$user['id'],
                            $invRow['public_token'] ?? null
                        );

                        $viewUrl = rtrim((string)BASE_URL, '/') . '/invoices/view.php?t=' . urlencode($token);
                      ?>
                      <tr>
                        <td><?= e($invRow['invoice_number'] ?? '') ?></td>
                        <td><?= e($invRow['client_name'] ?? '—') ?></td>
                        <td><?= e($invRow['invoice_date'] ?? '') ?></td>
                        <td class="text-end"><?= e($displayCurrency) ?> <?= number_format((float)($invRow['base_total'] ?? 0), 2) ?></td>
                        <td class="text-end"><?= e($displayCurrency) ?> <?= number_format((float)($invRow['amount_paid'] ?? 0), 2) ?></td>
                        <td><span class="badge bg-<?= e($badge) ?>"><?= e(ucfirst($status)) ?></span></td>
                        <td class="text-end">
                          <a href="<?= e($viewUrl) ?>" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-box-arrow-up-right"></i>
                          </a>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        </div>

      </div>
    </main>

    <?php render_footer(); ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  </body>
</html>
