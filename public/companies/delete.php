<?php
// public/companies/delete.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';
require_login();

if (!is_post()) {
    redirect('companies/index.php');
}

if (!csrf_verify()) {
    set_flash('company_error', 'Security check failed. Please try again.');
    redirect('companies/index.php');
}

$pdo  = db();
$user = current_user();

$companyId = (int)($_POST['company_id'] ?? 0);
if ($companyId <= 0) {
    set_flash('company_error', 'Invalid company.');
    redirect('companies/index.php');
}

// Ensure company belongs to this user
$stmt = $pdo->prepare(
    'SELECT id FROM companies
     WHERE id = :cid AND user_id = :uid
     LIMIT 1'
);
$stmt->execute([
    ':cid' => $companyId,
    ':uid' => $user['id'],
]);
$company = $stmt->fetch();

if (!$company) {
    set_flash('company_error', 'Company not found.');
    redirect('companies/index.php');
}

// Check for linked records (clients, invoices, payments, receipts)
$tables = ['clients', 'invoices', 'payments', 'receipts'];
$hasData = false;

foreach ($tables as $table) {
    $q = "SELECT COUNT(*) AS c FROM {$table} WHERE user_id = :uid AND company_id = :cid";
    $stmt = $pdo->prepare($q);
    $stmt->execute([
        ':uid' => $user['id'],
        ':cid' => $companyId,
    ]);
    $row = $stmt->fetch();
    if (!empty($row['c']) && (int)$row['c'] > 0) {
        $hasData = true;
        break;
    }
}

if ($hasData) {
    set_flash(
        'company_error',
        'You cannot delete this company because it has linked clients, invoices, payments or receipts.'
    );
    redirect('companies/index.php');
}

// Safe to delete
$stmt = $pdo->prepare(
    'DELETE FROM companies
     WHERE id = :cid AND user_id = :uid'
);
$stmt->execute([
    ':cid' => $companyId,
    ':uid' => $user['id'],
]);

// If this was the active company, clear it
if (!empty($_SESSION['active_company_id']) && (int)$_SESSION['active_company_id'] === $companyId) {
    unset($_SESSION['active_company_id']);
}

set_flash('company_success', 'Company deleted successfully.');
redirect('companies/index.php');
