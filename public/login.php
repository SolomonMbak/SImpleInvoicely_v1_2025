<?php
// public/login.php
require_once __DIR__ . '/../app/Core/bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$errors = [];
$email = '';

$pdo = db();

if (is_post()) {
    if (!csrf_verify()) {
        $errors[] = 'Security check failed. Please try again.';
    }

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email address is required.';
    }

    if ($password === '') {
        $errors[] = 'Password is required.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        $valid = false;
        if ($user && $user['password_hash']) {
            $valid = password_verify($password, $user['password_hash']);
        }

        if (!$valid) {
            // Generic error: don't reveal whether email exists or not
            $errors[] = 'Invalid email or password.';
        } else {
            login_user((int)$user['id']);

            // Redirect to intended URL if present
            $intended = $_SESSION['intended_url'] ?? '';
            unset($_SESSION['intended_url']);

            if ($intended) {
                header('Location: ' . $intended);
                exit;
            }

            redirect('dashboard.php');
        }
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Log in – Invoicing by SimpleInvoicely</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
</head>
  <body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
      <div class="container">
        <a class="navbar-brand fw-bold" href="<?= e(BASE_URL) ?>">SimpleInvoicely</a>
      </div>
    </nav>

    <div class="container py-5">
      <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
          <div class="card shadow-sm">
            <div class="card-body">
              <h1 class="h4 mb-3 text-center">Log in</h1>
              <p class="text-muted small text-center mb-4">
                Access your invoices, payments, and receipts.
              </p>

              <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                  <ul class="mb-0">
                    <?php foreach ($errors as $error): ?>
                      <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              <?php endif; ?>

              <form method="post" novalidate>
                <?= csrf_input() ?>

                <div class="mb-3">
                  <label for="email" class="form-label">Email address</label>
                  <input
                    type="email"
                    class="form-control"
                    id="email"
                    name="email"
                    required
                    value="<?= e($email) ?>"
                  >
                </div>

                <div class="mb-3">
                  <label for="password" class="form-label">Password</label>
                  <input
                    type="password"
                    class="form-control"
                    id="password"
                    name="password"
                    required
                  >
                </div>

                <button type="submit" class="btn btn-primary w-100 mb-2">
                  Log in
                </button>
              </form>

              <p class="mt-3 mb-0 small text-center">
                Don’t have an account?
                <a href="<?= e(BASE_URL) ?>/register.php">Create one</a>
              </p>

              <!-- Placeholder for future Google Sign-In button -->
              <!-- Later: "Continue with Google" using OAuth -->
            </div>
          </div>
        </div>
      </div>
    </div>

<?php include BASE_PATH . '/partials/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  </body>
</html>
