<?php
require 'config.php';
require_once 'includes/tracking.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function finish_customer_status(string $status, bool $hasApprovalNotice = false): void
{
    echo json_encode(['status' => $status, 'showApprovalNotice' => $hasApprovalNotice]);
    exit;
}

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    http_response_code(401);
    finish_customer_status('missing');
}

$stmt = $koneksi->prepare(
    "SELECT account_status, account_approved_at FROM users WHERE id_users = ? AND role = 'customer'"
);
$stmt->bind_param('i', $_SESSION['user_id']);
$stmt->execute();
$account = $stmt->get_result()->fetch_assoc();

if (!$account) {
    $_SESSION = [];
    session_destroy();
    http_response_code(401);
    finish_customer_status('missing');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!tracking_csrf_is_valid()) {
        http_response_code(403);
        finish_customer_status('invalid');
    }

    $action = $_POST['action'] ?? '';
    if ($action !== 'continue' || $account['account_status'] !== 'approved') {
        http_response_code(400);
        finish_customer_status('invalid');
    }

    $acknowledge = $koneksi->prepare(
        "UPDATE users SET account_approved_at = NULL WHERE id_users = ? AND account_status = 'approved'"
    );
    $acknowledge->bind_param('i', $_SESSION['user_id']);
    $acknowledge->execute();
    finish_customer_status('approved');
}

if ($account['account_status'] === 'pending') {
    finish_customer_status('pending');
}

finish_customer_status('approved', $account['account_approved_at'] !== null);
