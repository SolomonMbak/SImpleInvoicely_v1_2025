<?php
// public/clients/delete.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';
require_login();

if (!is_post()) {
    redirect('clients/index.php');
}

if (!csrf_verify()) {
    set_flash('client_error', 'Security check failed. Please try again.');
    redirect('clients/index.php');
}

$pdo  = db();
$user = current_user();

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if ($id <= 0) {
    set_flash('client_error', 'Client not found.');
    redirect('clients/index.php');
}

// Delete only if it belongs to current user
$stmt = $pdo->prepare('DELETE FROM clients WHERE id = :id AND user_id = :uid');
$stmt->execute([':id' => $id, ':uid' => $user['id']]);

if ($stmt->rowCount() > 0) {
    set_flash('client_success', 'Client deleted.');
} else {
    set_flash('client_error', 'Client not found or could not be deleted.');
}

redirect('clients/index.php');
