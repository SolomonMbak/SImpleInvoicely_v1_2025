<?php
// public/companies/edit.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';
require_once BASE_PATH . '/partials/navbar.php';
require_once BASE_PATH . '/partials/footer.php';

require_login();

$pdo  = db();
$user = current_user();

$activeNav = 'companies';

$errors  = [];
$success = get_flash('company_success');
$error   = get_flash('company_error');

// Get company id from query
$companyId = (int)($_GET['id'] ?? 0);
if ($companyId <= 0) {
    set_flash('company_error', 'Invalid company.');
    redirect('companies/index.php');
}

// Fetch company (must belong to current user)
$stmt = $pdo->prepare(
    'SELECT id, user_id, name, country, address, phone, email, default_currency_code
     FROM companies
     WHERE id = :id AND user_id = :uid
     LIMIT 1'
);
$stmt->execute([
    ':id'  => $companyId,
    ':uid' => $user['id'],
]);
$company = $stmt->fetch();

if (!$company) {
    set_flash('company_error', 'Company not found.');
    redirect('companies/index.php');
}

// Fetch currencies for dropdown
$curStmt = $pdo->query(
    'SELECT code, name, symbol
     FROM currencies
     WHERE is_active = 1
     ORDER BY name'
);
$currencies = $curStmt->fetchAll();

// Initial form values
$name    = $company['name'];
$country = $company['country'] ?? '';
$address = $company['address'] ?? '';
$phone   = $company['phone'] ?? '';
$email   = $company['email'] ?? '';
$defCur  = $company['default_currency_code'] ?? 'USD';

// Handle POST (update)
if (is_post()) {
    if (!csrf_verify()) {
        $errors[] = 'Security check failed. Please try again.';
    } else {
        $name    = trim($_POST['name'] ?? '');
        $country = trim($_POST['country'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $phone   = trim($_POST['phone'] ?? '');
        $email   = trim($_POST['email'] ?? '');
        $defCur  = strtoupper(trim($_POST['default_currency_code'] ?? 'USD'));

        if ($name === '') {
            $errors[] = 'Company name is required.';
        }

        // Validate currency
        $stmt = $pdo->prepare(
            'SELECT code
             FROM currencies
             WHERE code = ? AND is_active = 1
             LIMIT 1'
        );
        $stmt->execute([$defCur]);
        if (!$stmt->fetch()) {
            $errors[] = 'Invalid default currency selected.';
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare(
                'UPDATE companies
                 SET name = :name,
                     country = :country,
                     address = :address,
                     phone = :phone,
                     email = :email,
                     default_currency_code = :cur
                 WHERE id = :id AND user_id = :uid'
            );
            $stmt->execute([
                ':name'    => $name,
                ':country' => $country !== '' ? $country : null,
                ':address' => $address !== '' ? $address : null,
                ':phone'   => $phone !== '' ? $phone : null,
                ':email'   => $email !== '' ? $email : null,
                ':cur'     => $defCur,
                ':id'      => $companyId,
                ':uid'     => $user['id'],
            ]);

            set_flash('company_success', 'Company updated successfully.');
            redirect('companies/index.php');
        }
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Edit company – Invoicing by GOJEMS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css">
  </head>
  <body class="bg-light">
    <!-- Navbar -->
  <?php include BASE_PATH . '/partials/navbar.php'; ?>


    <div class="container py-4">
      <div class="row justify-content-center">
        <div class="col-lg-7">
          <div class="card shadow-sm">
            <div class="card-body">
              <h1 class="h5 mb-3">Edit company</h1>

              <?php if ($success): ?>
                <div class="alert alert-success"><?= e($success) ?></div>
              <?php endif; ?>

              <?php if ($error): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
              <?php endif; ?>

              <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                  <ul class="mb-0">
                    <?php foreach ($errors as $e): ?>
                      <li><?= e($e) ?></li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              <?php endif; ?>

              <form method="post" novalidate>
                <?= csrf_input() ?>

                <div class="mb-3">
                  <label for="name" class="form-label">Company name</label>
                  <input
                    type="text"
                    id="name"
                    name="name"
                    class="form-control"
                    required
                    value="<?= e($name) ?>"
                  >
                </div>

                <div class="mb-3">
                  <label for="country" class="form-label">Country (optional)</label>
                  <input
                    type="text"
                    id="country"
                    name="country"
                    class="form-control"
                    value="<?= e($country) ?>"
                    placeholder="e.g. Nigeria"
                  >
                </div>

                <div class="mb-3">
                  <label for="address" class="form-label">Address (optional)</label>
                  <textarea
                    id="address"
                    name="address"
                    class="form-control"
                    rows="2"
                  ><?= e($address) ?></textarea>
                </div>

                <div class="mb-3">
                  <label for="phone" class="form-label">Phone (optional)</label>
                  <input
                    type="text"
                    id="phone"
                    name="phone"
                    class="form-control"
                    value="<?= e($phone) ?>"
                  >
                </div>

                <div class="mb-3">
                  <label for="email" class="form-label">Email (optional)</label>
                  <input
                    type="email"
                    id="email"
                    name="email"
                    class="form-control"
                    value="<?= e($email) ?>"
                  >
                </div>

                <div class="mb-3">
                  <label for="default_currency_code" class="form-label">
                    Default currency
                  </label>
                  <select
                    id="default_currency_code"
                    name="default_currency_code"
                    class="form-select js-choices-currency"
                    required
                  >
                    <?php foreach ($currencies as $cur): ?>
                      <?php
                        $code  = $cur['code'];
                        $label = $cur['name'] . ' (' . $cur['symbol'] . ' - ' . $code . ')';
                      ?>
                      <option value="<?= e($code) ?>" <?= $code === $defCur ? 'selected' : '' ?>>
                        <?= e($label) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="mt-4">
                  <button type="submit" class="btn btn-primary">
                    Save changes
                  </button>
                  <a href="<?= e(BASE_URL) ?>/companies/index.php" class="btn btn-link">
                    Cancel
                  </a>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>

<?php include BASE_PATH . '/partials/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js"></script>

    <script>
      document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.js-choices-currency').forEach(function (el) {
          new Choices(el, {
            searchEnabled: true,
            shouldSort: false,
            itemSelectText: '',
            removeItemButton: false
          });
        });
      });
    </script>

  </body>
</html>
