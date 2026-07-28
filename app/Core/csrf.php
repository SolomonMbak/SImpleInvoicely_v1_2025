<?php
// app/Core/csrf.php
declare(strict_types=1);

/**
 * Get or create the CSRF token for the current session.
 */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

/**
 * Return a hidden input HTML string with the CSRF token.
 */
function csrf_input(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify CSRF token on POST requests.
 */
function csrf_verify(): bool
{
    if (!is_post()) {
        return true;
    }

    $token        = $_POST['_token'] ?? '';
    $sessionToken = $_SESSION['_csrf_token'] ?? '';

    return $token !== '' && $sessionToken !== '' && hash_equals($sessionToken, $token);
}
