<?php
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: index.php');
    exit;
}

$customerGuard = $koneksi->prepare(
    "SELECT account_status FROM users WHERE id_users = ? AND role = 'customer'"
);
$customerGuard->bind_param('i', $_SESSION['user_id']);
$customerGuard->execute();
$customerGuardRow = $customerGuard->get_result()->fetch_assoc();

if (!$customerGuardRow || !in_array($customerGuardRow['account_status'], ['pending', 'approved'], true)) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}
