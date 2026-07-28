<?php
// app/partials/navbar.php

if (!function_exists('render_navbar')) {
    function render_navbar(string $active = ''): void
    {
        $appName = defined('APP_NAME') ? (string)APP_NAME : 'SimpleInvoicely';
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';

        // Safe user label (avoid fatal if current_user() isn't available)
        $userName = 'User';
        if (function_exists('current_user')) {
            $u = current_user();
            if (is_array($u) && !empty($u['name'])) {
                $userName = (string)$u['name'];
            }
        }

        // Helper
        $is = fn(string $key) => $active === $key ? 'active' : '';

        // Make URLs robust with/without BASE_URL
        $url = function (string $path) use ($baseUrl): string {
            $path = '/' . ltrim($path, '/');
            return $baseUrl . $path;
        };
        ?>
        <nav class="navbar navbar-expand-lg navbar-dark shadow-sm"
             style="background: radial-gradient(1200px 400px at 10% 0%, rgba(255,255,255,.18), rgba(255,255,255,0)),
                    linear-gradient(90deg,#005bea 0%, #00c6fb 100%);">
          <div class="container">
            <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= e($url('/dashboard.php')) ?>">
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

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                    aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
              <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNav">
              <ul class="navbar-nav ms-auto mb-2 mb-lg-0">
                <li class="nav-item">
                  <a class="nav-link <?= $is('dashboard') ?>" href="<?= e($url('/dashboard.php')) ?>">
                    <i class="bi bi-speedometer2 me-1"></i>Dashboard
                  </a>
                </li>
                <li class="nav-item">
                  <a class="nav-link <?= $is('clients') ?>" href="<?= e($url('/clients/index.php')) ?>">
                    <i class="bi bi-people me-1"></i>Clients
                  </a>
                </li>
                <li class="nav-item">
                  <a class="nav-link <?= $is('invoices') ?>" href="<?= e($url('/invoices/index.php')) ?>">
                    <i class="bi bi-file-earmark-text me-1"></i>Invoices
                  </a>
                </li>
                <li class="nav-item">
                  <a class="nav-link <?= $is('companies') ?>" href="<?= e($url('/companies/index.php')) ?>">
                    <i class="bi bi-building me-1"></i>Companies
                  </a>
                </li>
                <li class="nav-item">
                  <a class="nav-link <?= $is('account') ?>" href="<?= e($url('/account.php')) ?>">
                    <i class="bi bi-person-circle me-1"></i>Account
                  </a>
                </li>
              </ul>

              <div class="ms-lg-3 d-flex align-items-center gap-2">
                <span class="navbar-text small text-white-50 d-none d-lg-inline">
                  Signed in as
                </span>
                <span class="navbar-text small text-white fw-semibold">
                  <?= e($userName) ?>
                </span>
                <a href="<?= e($url('/logout.php')) ?>" class="btn btn-outline-light btn-sm">
                  <i class="bi bi-box-arrow-right me-1"></i>Log out
                </a>
              </div>
            </div>
          </div>
        </nav>
        <?php
    }
}
