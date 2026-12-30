<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$judul = isset($judul_halaman) ? $judul_halaman : 'Sistem Nota Service';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($judul); ?> - Rabbani Computer</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app-shell">
    <?php require __DIR__ . '/navbar.php'; ?>
    <div class="app-main">
        <main class="app-content">
