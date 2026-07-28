<?php
// public/register.php
require_once __DIR__ . '/../app/Core/bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$errors = [];
$name = $email = $business = $phone = $country = $referral = '';

$pdo = db();

if (is_post()) {
    if (!csrf_verify()) {
        $errors[] = 'Security check failed. Please try again.';
    }

    $name      = trim($_POST['name'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $business  = trim($_POST['business_name'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $country   = trim($_POST['country'] ?? '');
    $referral  = trim($_POST['referral_source'] ?? '');
    $password  = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirmation'] ?? '';

    // Basic validation
    if ($name === '') {
        $errors[] = 'Name is required.';
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email address is required.';
    }

    if ($password === '' || strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    if ($password !== $passwordConfirm) {
        $errors[] = 'Password confirmation does not match.';
    }

    // Country is useful but not strictly required; you can make it required if you like:
    if ($country === '') {
        $errors[] = 'Please select your country.';
    }

    // Phone + referral are optional, so no hard validation (you can tighten later)

    // Check if email is already taken
    if (empty($errors)) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors[] = 'An account with that email already exists.';
        }
    }

    // If no errors, create user
    if (empty($errors)) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $pdo->prepare(
            'INSERT INTO users 
                (name, email, password_hash, business_name, phone, country, referral_source, created_at, updated_at)
             VALUES 
                (:name, :email, :password_hash, :business_name, :phone, :country, :referral_source, NOW(), NOW())'
        );

        $stmt->execute([
            ':name'           => $name,
            ':email'          => $email,
            ':password_hash'  => $passwordHash,
            ':business_name'  => $business !== '' ? $business : null,
            ':phone'          => $phone !== '' ? $phone : null,
            ':country'        => $country !== '' ? $country : null,
            ':referral_source'=> $referral !== '' ? $referral : null,
        ]);

        $userId = (int)$pdo->lastInsertId();
        login_user($userId);

        // Redirect to dashboard
        redirect('dashboard.php');
    }
}

?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Create Account – Invoicing by SimpleInvoicely</title>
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
              <h1 class="h4 mb-3 text-center">Create your account</h1>
              <p class="text-muted small text-center mb-4">
                Set up your account in a few simple steps.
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
                  <label for="name" class="form-label">Your name</label>
                  <input
                    type="text"
                    class="form-control"
                    id="name"
                    name="name"
                    required
                    value="<?= e($name) ?>"
                  >
                </div>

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
                  <label for="business_name" class="form-label">Business / Company name (optional)</label>
                  <input
                    type="text"
                    class="form-control"
                    id="business_name"
                    name="business_name"
                    value="<?= e($business) ?>"
                  >
                </div>

                <div class="mb-3">
                  <label for="phone" class="form-label">Phone number</label>
                  <input
                    type="text"
                    class="form-control"
                    id="phone"
                    name="phone"
                    value="<?= e($phone) ?>"
                    placeholder="+234..."
                  >
                </div>

                <div class="mb-3">
                  <label for="country" class="form-label">Country</label>
                  <input
                    type="text"
                    class="form-control"
                    id="country"
                    name="country"
                    required
                    value="<?= e($country) ?>"
                    placeholder="e.g. Nigeria"
                  >
                  <!--
                    Later we can replace this with a proper country dropdown.
                  -->
                </div>

                <div class="mb-3">
                  <label for="referral_source" class="form-label">How did you hear about us? (optional)</label>
                  <input
                    type="text"
                    class="form-control"
                    id="referral_source"
                    name="referral_source"
                    value="<?= e($referral) ?>"
                    placeholder="Friend, WhatsApp, Google, Social media, etc."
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
                    minlength="8"
                  >
                  <div class="form-text">
                    At least 8 characters. Use a strong password.
                  </div>
                </div>

                <div class="mb-3">
                  <label for="password_confirmation" class="form-label">Confirm password</label>
                  <input
                    type="password"
                    class="form-control"
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                  >
                </div>

                <button type="submit" class="btn btn-primary w-100">
                  Create account
                </button>
              </form>

              <p class="mt-3 mb-0 small text-center">
                Already have an account?
                <a href="<?= e(BASE_URL) ?>/login.php">Log in</a>
              </p>

              <!-- Future: Google Sign-In button can go here -->
            </div>
          </div>
        </div>
      </div>
    </div>

<?php include BASE_PATH . '/partials/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  </body>
</html>
