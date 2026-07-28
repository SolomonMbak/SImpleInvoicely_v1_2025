<?php
// public/logout.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Core/bootstrap.php';

// Clear session data
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$_SESSION = [];

// Kill the session cookie
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destroy session
session_destroy();

// Also clear any “remember me” cookie if we add one later
if (isset($_COOKIE['remember_token'])) {
    setcookie('remember_token', '', time() - 3600, '/');
}

// Redirect to login
redirect('login.php');
