<?php
require 'config.php';
require_once 'includes/tracking.php';

if (isset($_SESSION['user_id'])) {
    header('Location: ' . (($_SESSION['role'] ?? '') === 'admin' ? 'index.php' : 'customer_dashboard.php'));
    exit;
}

$error = '';
$accountStatusColumn = $koneksi->query("SHOW COLUMNS FROM `users` LIKE 'account_status'");
$phoneColumn = $koneksi->query("SHOW COLUMNS FROM `users` LIKE 'no_wa'");
$requestTable = $koneksi->query("SHOW TABLES LIKE 'service_requests'");
$registrationReady = $accountStatusColumn->num_rows > 0
    && $phoneColumn->num_rows > 0
    && $requestTable->num_rows > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$registrationReady) {
    $error = 'Pendaftaran sedang disiapkan admin. Silakan coba kembali nanti.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !tracking_csrf_is_valid()) {
    $error = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $namaRaw = $_POST['nama'] ?? '';
    $usernameRaw = $_POST['username'] ?? '';
    $noWaRaw = $_POST['no_wa'] ?? '';
    $passwordRaw = $_POST['password'] ?? '';
    $nama = is_string($namaRaw) ? trim($namaRaw) : '';
    $username = is_string($usernameRaw) ? trim($usernameRaw) : '';
    $noWa = is_string($noWaRaw) ? trim($noWaRaw) : '';
    $password = is_string($passwordRaw) ? $passwordRaw : '';
    $honeypot = is_string($_POST['website'] ?? '') ? trim($_POST['website'] ?? '') : 'bot';

    $pendingCount = (int) $koneksi->query("SELECT COUNT(*) AS total FROM users WHERE role = 'customer' AND account_status = 'pending'")->fetch_assoc()['total'];

    if ($honeypot !== '') {
        $error = 'Pendaftaran tidak dapat diproses.';
    } elseif ($pendingCount >= 100) {
        $error = 'Antrean pendaftaran sedang penuh. Silakan coba lagi setelah admin memproses akun yang menunggu.';
    } elseif ($nama === '' || strlen($nama) > 100) {
        $error = 'Nama wajib diisi dan maksimal 100 karakter.';
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        $error = 'Username harus 3–50 karakter dan hanya boleh memakai huruf, angka, titik, garis bawah, atau tanda hubung.';
    } elseif (!preg_match('/^\+?[0-9\s()-]{8,30}$/', $noWa)) {
        $error = 'Masukkan nomor WhatsApp yang valid.';
    } elseif (strlen($password) < 8 || strlen($password) > 72) {
        $error = 'Kata sandi harus 8–72 karakter.';
    } else {
        $check = $koneksi->prepare("SELECT id_users FROM users WHERE username = ?");
        $check->bind_param('s', $username);
        $check->execute();

        if ($check->get_result()->num_rows > 0) {
            $error = 'Username sudah digunakan.';
        } else {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            try {
                $create = $koneksi->prepare(
                    "INSERT INTO users (username, password, nama, role, account_status, no_wa)
                     VALUES (?, ?, ?, 'customer', 'pending', ?)"
                );
                $create->bind_param('ssss', $username, $passwordHash, $nama, $noWa);
                $create->execute();

                session_regenerate_id(true);
                $_SESSION['user_id'] = $koneksi->insert_id;
                $_SESSION['username'] = $username;
                $_SESSION['user_nama'] = $nama;
                $_SESSION['role'] = 'customer';
                header('Location: customer_dashboard.php');
                exit;
            } catch (mysqli_sql_exception $e) {
                if ((int) $e->getCode() === 1062) {
                    $error = 'Username sudah digunakan.';
                } else {
                    throw $e;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Akun - Rabbani Computer</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-page">
    <main class="auth-card">
        <div class="auth-head"><img src="assets/logo.jpeg" alt="Logo Rabbani Computer"><h1>Buat Akun Pelanggan</h1><p>Akses etalase dan ajukan servis. Akun baru perlu disetujui admin terlebih dahulu.</p></div>
        <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
        <form method="POST">
            <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
            <div style="position:absolute;left:-9999px;" aria-hidden="true"><label for="website">Jangan diisi</label><input id="website" name="website" type="text" tabindex="-1" autocomplete="off"></div>
            <label for="nama">Nama lengkap</label>
            <input id="nama" name="nama" type="text" maxlength="100" required autocomplete="name" value="<?php echo htmlspecialchars(is_string($_POST['nama'] ?? null) ? $_POST['nama'] : ''); ?>">
            <label for="no_wa">Nomor WhatsApp</label>
            <input id="no_wa" name="no_wa" type="tel" maxlength="30" required autocomplete="tel" value="<?php echo htmlspecialchars(is_string($_POST['no_wa'] ?? null) ? $_POST['no_wa'] : ''); ?>">
            <label for="username">Username</label>
            <input id="username" name="username" type="text" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]{3,50}" required autocomplete="username" value="<?php echo htmlspecialchars(is_string($_POST['username'] ?? null) ? $_POST['username'] : ''); ?>">
            <label for="password">Kata sandi (minimal 8 karakter)</label>
            <input id="password" name="password" type="password" minlength="8" maxlength="72" required autocomplete="new-password">
            <button type="submit" class="btn btn-primary" <?php echo !$registrationReady ? 'disabled' : ''; ?>>Daftar</button>
        </form>
        <div class="auth-foot">Sudah punya akun? <a href="login.php">Masuk</a></div>
        <a class="auth-back" href="beranda.php">← Kembali ke beranda</a>
    </main>
</body>
</html>
