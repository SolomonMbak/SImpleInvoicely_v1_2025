<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Core/bootstrap.php';

// If already logged in, go straight to dashboard
if (function_exists('is_logged_in') && is_logged_in()) {
    redirect('dashboard.php');
}

// Make sure footer helper is available
if (!function_exists('render_footer')) {
    require_once BASE_PATH . '/partials/footer.php';
}

$appName = defined('APP_NAME') ? (string)APP_NAME : 'SimpleInvoicely';
$baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title><?= e($appName) ?> – Simple invoicing & receipts</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link
      href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css"
      rel="stylesheet"
    >
    <link
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet"
      integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
      crossorigin="anonymous"
    >

    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/app.css">
  </head>
  <body class="bg-light">

    <!-- Public Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark shadow-sm"
         style="background: radial-gradient(1200px 400px at 10% 0%, rgba(255,255,255,.18), rgba(255,255,255,0)),
                linear-gradient(90deg,#005bea 0%, #00c6fb 100%);">
      <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= e($baseUrl) ?>/">
          <span class="d-inline-flex align-items-center justify-content-center rounded-3"
                style="width:34px;height:34px;background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.22);">
            <i class="bi bi-receipt-cutoff"></i>
          </span>
          <span class="lh-1">
            <span class="d-block"><?= e($appName) ?></span>
            <small class="d-block opacity-75" style="font-size:.72rem;margin-top:2px;">
              Invoicing by GOJEMS
            </small>
          </span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNav"
                aria-controls="publicNav" aria-expanded="false" aria-label="Toggle navigation">
          <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="publicNav">
          <ul class="navbar-nav ms-auto mb-2 mb-lg-0">
            <li class="nav-item"><a class="nav-link" href="#features">Features</a></li>
            <li class="nav-item"><a class="nav-link" href="#how-it-works">How it works</a></li>
          </ul>

          <div class="ms-lg-3 d-flex gap-2">
            <a class="btn btn-outline-light btn-sm" href="<?= e($baseUrl) ?>/login.php">
              <i class="bi bi-box-arrow-in-right me-1"></i>Login
            </a>
            <a class="btn btn-light btn-sm text-primary fw-semibold" href="<?= e($baseUrl) ?>/register.php">
              <i class="bi bi-person-plus me-1"></i>Create account
            </a>
          </div>
        </div>
      </div>
    </nav>

    <!-- HERO SECTION -->
    <section class="hero-section">
      <div class="container">
        <div class="row align-items-center">
          <div class="col-md-6 mb-4 mb-md-0">
            <h1 class="display-5 fw-bold mb-3">
              Simple invoicing & receipts for your business.
            </h1>
            <p class="lead mb-4">
              Create professional invoices, track payments, and generate receipts —
              all in one secure place. Designed for freelancers, SMEs, and growing teams.
            </p>
            <div class="d-flex flex-wrap align-items-center gap-2">
              <a href="<?= e($baseUrl) ?>/register.php" class="btn btn-light btn-lg text-primary fw-semibold">
                Create free account
              </a>
              <a href="<?= e($baseUrl) ?>/login.php" class="btn btn-outline-light btn-lg">
                Login
              </a>
              <a href="#how-it-works" class="btn btn-outline-light btn-lg">
                See how it works
              </a>
            </div>
            <p class="mt-3 mb-0 small">
              Multi-tenant by design — every account is private and isolated.
            </p>
          </div>

          <div class="col-md-6">
            <div class="card feature-card bg-white text-dark">
              <div class="card-body">
                <h5 class="card-title mb-3">Why <?= e($appName) ?>?</h5>
                <ul class="list-unstyled mb-0">
                  <li class="mb-2">✅ Generate invoices in <strong>multiple currencies</strong> with symbols.</li>
                  <li class="mb-2">✅ Track invoices as <strong>unpaid, partial, paid</strong>.</li>
                  <li class="mb-2">✅ Record payments and instantly <strong>create receipts</strong>.</li>
                  <li class="mb-2">✅ Share invoices/receipts publicly via <strong>secure tokens</strong>.</li>
                  <li>✅ Simple enough for anyone, powerful enough for business.</li>
                </ul>
              </div>
            </div>
          </div>

        </div>
      </div>
    </section>

    <!-- FEATURES SECTION -->
    <section id="features" class="section-padding">
      <div class="container">
        <div class="text-center mb-5">
          <h2 class="fw-bold">Key Features</h2>
          <p class="text-muted mb-0">
            Everything you need to manage invoices, payments, and receipts in one place.
          </p>
        </div>

        <div class="row g-4">
          <div class="col-md-4">
            <div class="card feature-card h-100">
              <div class="card-body">
                <h5 class="card-title">Multi-currency invoices</h5>
                <p class="card-text">
                  Choose from global currencies and symbols — USD ($), GBP (£), EUR (€), NGN (₦), GHS (GH₵), and more.
                </p>
              </div>
            </div>
          </div>

          <div class="col-md-4">
            <div class="card feature-card h-100">
              <div class="card-body">
                <h5 class="card-title">Payment tracking</h5>
                <p class="card-text">
                  Record payments with method, reference, and date — and keep balances accurate.
                </p>
              </div>
            </div>
          </div>

          <div class="col-md-4">
            <div class="card feature-card h-100">
              <div class="card-body">
                <h5 class="card-title">Instant receipts</h5>
                <p class="card-text">
                  Every payment can generate a receipt automatically — ready to print or share.
                </p>
              </div>
            </div>
          </div>

          <div class="col-md-4">
            <div class="card feature-card h-100">
              <div class="card-body">
                <h5 class="card-title">Secure accounts</h5>
                <p class="card-text">
                  Your invoices and clients are private to your account, protected behind secure login.
                </p>
              </div>
            </div>
          </div>

          <div class="col-md-4">
            <div class="card feature-card h-100">
              <div class="card-body">
                <h5 class="card-title">Public share links</h5>
                <p class="card-text">
                  Send invoices and receipts via token-based links — no exposing internal IDs.
                </p>
              </div>
            </div>
          </div>

          <div class="col-md-4">
            <div class="card feature-card h-100">
              <div class="card-body">
                <h5 class="card-title">Built for SMEs</h5>
                <p class="card-text">
                  Clean, professional documents without complicated setup — ideal for small businesses.
                </p>
              </div>
            </div>
          </div>
        </div>

      </div>
    </section>

    <!-- HOW IT WORKS SECTION -->
    <section id="how-it-works" class="section-padding bg-white">
      <div class="container">
        <div class="text-center mb-5">
          <h2 class="fw-bold">How it works</h2>
          <p class="text-muted mb-0">Get started in minutes — no complicated setup.</p>
        </div>

        <div class="row g-4">
          <div class="col-md-3">
            <div class="text-center">
              <span class="badge bg-primary rounded-pill mb-2">Step 1</span>
              <h5>Create your account</h5>
              <p class="text-muted">Sign up, set your business name, logo, and default currency.</p>
            </div>
          </div>

          <div class="col-md-3">
            <div class="text-center">
              <span class="badge bg-primary rounded-pill mb-2">Step 2</span>
              <h5>Add your clients</h5>
              <p class="text-muted">Save customer details once and reuse them for new invoices.</p>
            </div>
          </div>

          <div class="col-md-3">
            <div class="text-center">
              <span class="badge bg-primary rounded-pill mb-2">Step 3</span>
              <h5>Create invoices</h5>
              <p class="text-muted">Add items, set currency and due date, then share with your client.</p>
            </div>
          </div>

          <div class="col-md-3">
            <div class="text-center">
              <span class="badge bg-primary rounded-pill mb-2">Step 4</span>
              <h5>Record payments</h5>
              <p class="text-muted">Track payments and generate receipts automatically per payment.</p>
            </div>
          </div>
        </div>

        <div class="text-center mt-5 d-flex justify-content-center gap-2 flex-wrap">
          <a href="<?= e($baseUrl) ?>/register.php" class="btn btn-primary btn-lg">
            Create free account
          </a>
          <a href="<?= e($baseUrl) ?>/login.php" class="btn btn-outline-primary btn-lg">
            Login
          </a>
        </div>
      </div>
    </section>

    <?php render_footer(); ?>

    <script
      src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
      integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
      crossorigin="anonymous"
    ></script>
  </body>
</html>
