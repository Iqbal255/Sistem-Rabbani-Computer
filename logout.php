<?php
require 'config.php';
require_once 'includes/tracking.php';

// Keluar hanya lewat formulir POST ber-token, agar tidak bisa dipicu dari situs lain.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && tracking_csrf_is_valid()) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    header('Location: login.php');
    exit;
}

$home = ($_SESSION['role'] ?? '') === 'admin' ? 'index.php' : (isset($_SESSION['user_id']) ? 'customer_dashboard.php' : 'login.php');
header('Location: ' . $home);
exit;
