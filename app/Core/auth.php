<?php
// app/Core/auth.php
declare(strict_types=1);

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/util.php';

/**
 * Get the currently logged-in user as an associative array,
 * or null if not logged in.
 */
function current_user(): ?array
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    static $user = null;
    if ($user !== null) {
        return $user;
    }

    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT 
             id,
             name,
             email,
             business_name,
             phone,
             country,
             address,
             referral_source,
             default_currency_code,
             logo_path,
             next_invoice_number,
             next_receipt_number
         FROM users
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }

    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function require_login(): void
{
    if (!is_logged_in()) {
        $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('login.php');
    }
}

function login_user(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
}

function logout_user(): void
{
    $_SESSION = [];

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

    session_destroy();
}
