<?php
// public/clients/index.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';

require_login(); // if the page requires auth
$activeNav = 'clients'; // set appropriately


$pdo   = db();
$user  = current_user();
$activeNav = 'clients';

// Ensure there is an active company
$activeCompanyId = $_SESSION['active_company_id'] ?? null;
if (!$activeCompanyId) {
    set_flash('company_error', 'Please select a company before managing clients.');
    redirect('companies/index.php');
    exit;
}

$success = get_flash('client_success');
$error   = get_flash('client_error');

// Fetch clients for this user + active company
$stmt = $pdo->prepare(
    'SELECT id, name, email, phone, address, is_active, created_at
     FROM clients
     WHERE user_id = :uid
       AND company_id = :cid
     ORDER BY name'
);
$stmt->execute([
    ':uid' => $user['id'],
    ':cid' => $activeCompanyId,
]);
$clients = $stmt->fetchAll();

?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Clients – <?= e(APP_NAME) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet"
    >
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css"
    >
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
  </head>
  <body class="bg-light">
    <?php render_navbar($activeNav); ?>

    <div class="container py-4">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
          <h1 class="h4 mb-1">Clients</h1>
          <p class="text-muted mb-0 small">
            Managing clients under your active company.
          </p>
        </div>
        <div>
          <a href="<?= e(BASE_URL) ?>/clients/create.php" class="btn btn-primary">
            <i class="bi bi-plus-circle me-1"></i> Add client
          </a>
        </div>
      </div>

      <?php if ($success): ?>
        <div class="alert alert-success"><?= e($success) ?></div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
      <?php endif; ?>

      <?php if (empty($clients)): ?>
        <div class="card shadow-sm">
          <div class="card-body text-center py-5">
            <p class="h6 mb-2">No clients yet for this company.</p>
            <p class="text-muted mb-3 small">
              Add your first client to start creating invoices.
            </p>
            <a href="<?= e(BASE_URL) ?>/clients/create.php" class="btn btn-primary btn-sm">
              <i class="bi bi-plus-circle me-1"></i> Add client
            </a>
          </div>
        </div>
      <?php else: ?>
        <div class="card shadow-sm">
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Address</th>
                    <th>Status</th>
                    <th class="text-end" style="width: 140px;">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($clients as $c): ?>
                    <tr>
                      <td><?= e($c['name']) ?></td>
                      <td><?= e($c['email'] ?? '') ?></td>
                      <td><?= e($c['phone'] ?? '') ?></td>
                      <td class="text-muted small">
                        <?= nl2br(e($c['address'] ?? '')) ?>
                      </td>
                      <td>
                        <?php if (!empty($c['is_active'])): ?>
                          <span class="badge bg-success-subtle text-success border border-success-subtle">
                            Active
                          </span>
                        <?php else: ?>
                          <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                            Inactive
                          </span>
                        <?php endif; ?>
                      </td>
                      <td class="text-end">
                        <a href="<?= e(BASE_URL) ?>/clients/edit.php?id=<?= (int)$c['id'] ?>"
                           class="btn btn-sm btn-outline-secondary"
                           title="Edit client">
                          <i class="bi bi-pencil-square"></i>
                        </a>
                        <form method="post"
                              action="<?= e(BASE_URL) ?>/clients/delete.php"
                              class="d-inline"
                              onsubmit="return confirm('Delete this client? This is only allowed if there are no invoices linked.');">
                          <?= csrf_input() ?>
                          <input type="hidden" name="client_id" value="<?= (int)$c['id'] ?>">
                          <button type="submit"
                                  class="btn btn-sm btn-outline-danger"
                                  title="Delete client">
                            <i class="bi bi-trash"></i>
                          </button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      <?php endif; ?>
    </div>


<?php render_footer(); ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  </body>
</html>
