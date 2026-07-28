<?php
// app/Core/bootstrap.php
declare(strict_types=1);

// --- SimpleInvoicely bootstrap guards / paths ---
if (!defined('SIMPLEINVOICELY_APP')) {
    define('SIMPLEINVOICELY_APP', true);
}

// BASE_PATH will point to the /app directory (one level above Core)
if (!defined('BASE_PATH')) {
    $basePath = realpath(__DIR__ . '/..');
    if ($basePath === false) {
        die('Base path not resolvable');
    }
    define('BASE_PATH', $basePath);
}

// ---------------------------
// Start secure session
// ---------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        // When you go live on HTTPS, enable this:
        // 'cookie_secure'   => true,
    ]);
}

// ---------------------------
// Core includes
// ---------------------------
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/util.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';

// ---------------------------
// Shared partials (functions)
// ---------------------------
// These define render_navbar() and render_footer()
require_once __DIR__ . '/../partials/navbar.php';
require_once __DIR__ . '/../partials/footer.php';




