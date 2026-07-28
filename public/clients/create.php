<?php
declare(strict_types=1);

// public/clients/create.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';
require_login();

$pdo  = db();
$user = current_user();

$activeNav = 'clients';

$errors  = [];
$success = get_flash('client_success');
$error   = get_flash('client_error');

// Require an active company
$activeCompanyId = $_SESSION['active_company_id'] ?? null;
if (!$activeCompanyId) {
    set_flash('company_error', 'Please choose an active company first.');
    redirect('companies/index.php');
}

$name    = '';
$email   = '';
$phone   = '';
$address = '';

if (is_post()) {
    if (!csrf_verify()) {
        $errors[] = 'Security check failed. Please try again.';
    } else {
        $name    = trim($_POST['name'] ?? '');
        $email   = trim($_POST['email'] ?? '');
        $phone   = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if ($name === '') {
            $errors[] = 'Client name is required.';
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare(
                'INSERT INTO clients
                 (user_id, company_id, name, email, phone, address, created_at, updated_at)
                 VALUES
                 (:uid, :cid, :name, :email, :phone, :address, NOW(), NOW())'
            );
            $stmt->execute([
                ':uid'     => $user['id'],
                ':cid'     => $activeCompanyId,
                ':name'    => $name,
                ':email'   => $email !== '' ? $email : null,
                ':phone'   => $phone !== '' ? $phone : null,
                ':address' => $address !== '' ? $address : null,
            ]);

            set_flash('client_success', 'Client created successfully.');
            redirect('clients/index.php');
        }
    }
}

// Load partial renderers (standard)
require_once BASE_PATH . '/partials/navbar.php';
require_once BASE_PATH . '/partials/footer.php';
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Add client – <?= e(APP_NAME ?? 'SimpleInvoicely') ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
  </head>

  <body class="bg-light d-flex flex-column min-vh-100">
    <?php render_navbar($activeNav); ?>

    <main class="flex-shrink-0">
      <div class="container py-4">
        <div class="row justify-content-center">
          <div class="col-lg-7">
            <div class="card shadow-sm">
              <div class="card-body">
                <h1 class="h5 mb-3">Add client</h1>

                <?php if ($error): ?>
                  <div class="alert alert-danger"><?= e($error) ?></div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                  <div class="alert alert-danger">
                    <ul class="mb-0">
                      <?php foreach ($errors as $msg): ?>
                        <li><?= e($msg) ?></li>
                      <?php endforeach; ?>
                    </ul>
                  </div>
                <?php endif; ?>

                <form method="post" novalidate>
                  <?= csrf_input() ?>

                  <div class="mb-3">
                    <label for="name" class="form-label">Client name</label>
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
                    <label for="address" class="form-label">Address (optional)</label>
                    <textarea
                      id="address"
                      name="address"
                      class="form-control"
                      rows="2"
                    ><?= e($address) ?></textarea>
                  </div>

                  <div class="mt-4">
                    <button type="submit" class="btn btn-primary">
                      Save client
                    </button>
                    <a href="<?= e(BASE_URL) ?>/clients/index.php" class="btn btn-link">
                      Cancel
                    </a>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </main>

    <?php render_footer(); ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  </body>
</html>
