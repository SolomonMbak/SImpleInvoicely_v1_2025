<?php
// public/companies/index.php
declare(strict_types=1);

require_once __DIR__ . '/../../app/Core/bootstrap.php';
require_login();

require_once BASE_PATH . '/partials/navbar.php';
require_once BASE_PATH . '/partials/footer.php';

$pdo  = db();
$user = current_user();

$activeNav = 'companies';

$errors  = [];
$success = get_flash('company_success');
$error   = get_flash('company_error');

// Fetch currencies
$curStmt = $pdo->query(
    'SELECT code, name, symbol
     FROM currencies
     WHERE is_active = 1
     ORDER BY name'
);
$currencies = $curStmt->fetchAll();

// Handle POST actions
if (is_post()) {
    if (!csrf_verify()) {
        set_flash('company_error', 'Security check failed. Please try again.');
        redirect('companies/index.php');
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $name    = trim((string)($_POST['name'] ?? ''));
        $country = trim((string)($_POST['country'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $phone   = trim((string)($_POST['phone'] ?? ''));
        $email   = trim((string)($_POST['email'] ?? ''));
        $defCur  = strtoupper(trim((string)($_POST['default_currency_code'] ?? 'USD')));

        if ($name === '') {
            $errors[] = 'Company name is required.';
        }

        // Validate currency
        $stmt = $pdo->prepare('SELECT code FROM currencies WHERE code = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$defCur]);
        if (!$stmt->fetch()) {
            $errors[] = 'Invalid default currency selected.';
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare(
                'INSERT INTO companies
                 (user_id, name, country, address, phone, email, default_currency_code)
                 VALUES
                 (:uid, :name, :country, :address, :phone, :email, :cur)'
            );
            $stmt->execute([
                ':uid'     => (int)$user['id'],
                ':name'    => $name,
                ':country' => $country !== '' ? $country : null,
                ':address' => $address !== '' ? $address : null,
                ':phone'   => $phone !== '' ? $phone : null,
                ':email'   => $email !== '' ? $email : null,
                ':cur'     => $defCur,
            ]);

            set_flash('company_success', 'Company created successfully.');
            redirect('companies/index.php');
        }
    }

    if ($action === 'set_active') {
        $companyId = (int)($_POST['company_id'] ?? 0);

        if ($companyId > 0) {
            // IMPORTANT: fetch BOTH id and name for session
            $stmt = $pdo->prepare(
                'SELECT id, name
                 FROM companies
                 WHERE id = :cid AND user_id = :uid
                 LIMIT 1'
            );
            $stmt->execute([
                ':cid' => $companyId,
                ':uid' => (int)$user['id'],
            ]);
            $row = $stmt->fetch();

            if ($row) {
                $_SESSION['active_company_id']   = (int)$row['id'];
                $_SESSION['active_company_name'] = (string)$row['name'];
                set_flash('company_success', 'Active company updated.');
            } else {
                set_flash('company_error', 'Invalid company selection.');
            }
        }

        redirect('companies/index.php');
    }
}

// Current active company id
$activeCompanyId = $_SESSION['active_company_id'] ?? null;

// Fetch companies
$stmt = $pdo->prepare(
    'SELECT id, name, country, address, phone, email, default_currency_code
     FROM companies
     WHERE user_id = :uid
     ORDER BY name'
);
$stmt->execute([':uid' => (int)$user['id']]);
$companies = $stmt->fetchAll();
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Companies – Invoicing by GOJEMS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css">
  </head>
  <body class="bg-light">
    <?php render_navbar($activeNav); ?>

    <div class="container py-4">
      <div class="row g-4">
        <div class="col-lg-7">
          <div class="card shadow-sm h-100">
            <div class="card-body">
              <h2 class="h5 mb-3">Your companies</h2>

              <?php if ($success): ?>
                <div class="alert alert-success"><?= e($success) ?></div>
              <?php endif; ?>

              <?php if ($error): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
              <?php endif; ?>

              <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                  <ul class="mb-0">
                    <?php foreach ($errors as $er): ?>
                      <li><?= e($er) ?></li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              <?php endif; ?>

              <?php if (empty($companies)): ?>
                <p class="text-muted mb-0">You have not added any companies yet.</p>
              <?php else: ?>
                <div class="table-responsive">
                  <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                      <tr>
                        <th>Name</th>
                        <th>Country</th>
                        <th>Default currency</th>
                        <th class="text-end" style="width: 190px;">Actions</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($companies as $co): ?>
                        <tr>
                          <td>
                            <?= e($co['name']) ?>
                            <?php if ($activeCompanyId && (int)$activeCompanyId === (int)$co['id']): ?>
                              <span class="badge bg-success ms-1">Active</span>
                            <?php endif; ?>
                          </td>
                          <td><?= e($co['country'] ?? '') ?></td>
                          <td><?= e($co['default_currency_code']) ?></td>
                          <td class="text-end">
                            <form method="post" class="d-inline">
                              <?= csrf_input() ?>
                              <input type="hidden" name="action" value="set_active">
                              <input type="hidden" name="company_id" value="<?= (int)$co['id'] ?>">
                              <button type="submit" class="btn btn-sm btn-outline-primary" title="Use this company">
                                <i class="bi bi-check2-circle"></i>
                              </button>
                            </form>

                            <a href="<?= e(BASE_URL) ?>/companies/edit.php?id=<?= (int)$co['id'] ?>"
                               class="btn btn-sm btn-outline-secondary"
                               title="Edit company">
                              <i class="bi bi-pencil-square"></i>
                            </a>

                            <form method="post"
                                  action="<?= e(BASE_URL) ?>/companies/delete.php"
                                  class="d-inline"
                                  onsubmit="return confirm('Delete this company?');">
                              <?= csrf_input() ?>
                              <input type="hidden" name="company_id" value="<?= (int)$co['id'] ?>">
                              <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete company">
                                <i class="bi bi-trash"></i>
                              </button>
                            </form>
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

        <div class="col-lg-5">
          <div class="card shadow-sm h-100">
            <div class="card-body">
              <h2 class="h5 mb-3">Add a new company</h2>

              <form method="post" novalidate>
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="create">

                <div class="mb-3">
                  <label for="name" class="form-label">Company name</label>
                  <input type="text" id="name" name="name" class="form-control" required>
                </div>

                <div class="mb-3">
                  <label for="country" class="form-label">Country (optional)</label>
                  <input type="text" id="country" name="country" class="form-control" placeholder="e.g. Nigeria">
                </div>

                <div class="mb-3">
                  <label for="address" class="form-label">Address (optional)</label>
                  <textarea id="address" name="address" class="form-control" rows="2"></textarea>
                </div>

                <div class="mb-3">
                  <label for="phone" class="form-label">Phone (optional)</label>
                  <input type="text" id="phone" name="phone" class="form-control">
                </div>

                <div class="mb-3">
                  <label for="email" class="form-label">Email (optional)</label>
                  <input type="email" id="email" name="email" class="form-control">
                </div>

                <div class="mb-3">
                  <label for="default_currency_code" class="form-label">Default currency</label>
                  <select id="default_currency_code" name="default_currency_code" class="form-select js-choices-currency" required>
                    <?php foreach ($currencies as $cur): ?>
                      <?php
                        $code  = (string)$cur['code'];
                        $label = (string)$cur['name'] . ' (' . (string)$cur['symbol'] . ' - ' . $code . ')';
                      ?>
                      <option value="<?= e($code) ?>" <?= $code === 'USD' ? 'selected' : '' ?>>
                        <?= e($label) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <button type="submit" class="btn btn-primary">Save company</button>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>

    <?php render_footer(); ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js"></script>
    <script>
      document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.js-choices-currency').forEach(function (el) {
          new Choices(el, { searchEnabled: true, shouldSort: false, itemSelectText: '' });
        });
      });
    </script>
  </body>
</html>
