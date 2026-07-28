<?php
// config.php
declare(strict_types=1);

// === Development error display (LOCAL ONLY) ===
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

// === Database settings ===
define('DB_HOST', 'localhost');
define('DB_NAME', 'u368134710_simpleinvoice');   // same DB you created
define('DB_USER', 'u368134710_simpleinvoice');               // change on live
define('DB_PASS', 'gB||3ER40');                   // change on live

// === App settings ===
// IMPORTANT: match your folder name: GOJEMS-invoicing

// ...keep whatever you already have ABOVE (DB config etc.)

// ─────────────────────────────────────────────
// App identity
// ─────────────────────────────────────────────
if (!defined('APP_NAME')) {
    define('APP_NAME', 'SimpleInvoicely');
}
if (!defined('APP_DOMAIN')) {
    define('APP_DOMAIN', 'simpleinvoicely.com');
}

// ─────────────────────────────────────────────
// Base URL (local vs server)
// ─────────────────────────────────────────────
if (!defined('BASE_URL')) {
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

    // Local dev (XAMPP)
    if ($host === 'localhost' || strpos($host, '127.0.0.1') !== false) {
        // Adjust this path if your local folder name changes
        define('BASE_URL', $scheme . '://' . $host . '/GOJEMS-invoicing/public');
    } else {
        // Cloud / production (simpleinvoicely.com)
        // If your document root is already /public, you can drop "/public" here
        define('BASE_URL', $scheme . '://' . $host . '/public');
    }
}
