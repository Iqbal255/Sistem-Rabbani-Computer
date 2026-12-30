<?php
require 'config.php';
require_once 'includes/security.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameRaw = $_POST['username'] ?? '';
    $passwordRaw = $_POST['password'] ?? '';
    $username = is_string($usernameRaw) ? trim($usernameRaw) : '';
    $password = is_string($passwordRaw) ? $passwordRaw : '';

    // Hash bcrypt contoh (dari dokumentasi PHP) agar waktu respons sama untuk username yang tidak ada.
    $dummyHash = '$2y$07$BCryptRequires22Chrcte/VlQH0piJtjXl.0t1XkA8pw9dMXTpOq';
    $genericError = 'Username atau password salah.';

    if ($username === '' || $password === '') {
        $error = 'Harap isi username dan password!';
    } elseif (strlen($username) > 50 || strlen($password) > 200) {
        $error = $genericError;
    } else {
        login_throttle_ensure_table($koneksi);

        if (login_is_locked($koneksi, $username)) {
            $error = 'Terlalu banyak percobaan masuk. Coba lagi dalam ' . LOGIN_WINDOW_MINUTES . ' menit.';
        } else {
            $stmt = $koneksi->prepare("SELECT * FROM users WHERE username = ?");
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();

            $passwordOk = password_verify($password, $row['password'] ?? $dummyHash) && $row !== null;

            if (!$passwordOk) {
                login_record_failure($koneksi, $username);
                $error = $genericError;
            } else {
                $role = $row['role'] ?? 'admin';
                if (!in_array($role, ['admin', 'customer'], true)) {
                    $error = 'Akun tidak memiliki akses yang valid.';
                } elseif ($role === 'customer' && !in_array($row['account_status'] ?? 'approved', ['pending', 'approved'], true)) {
                    $error = 'Akun anda tidak ditemukan.';
                } else {
                    login_clear_failures($koneksi, $username);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $row['id_users'];
                    $_SESSION['username'] = $row['username'];
                    $_SESSION['user_nama'] = $row['nama'] ?? $row['username'];
                    $_SESSION['role'] = $role;
                    header('Location: ' . ($role === 'customer' ? 'customer_dashboard.php' : 'index.php'));
                    exit;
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
    <title>Masuk - Rabbani Computer</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-page">
    <main class="auth-card">
        <div class="auth-head">
            <img src="assets/logo.jpeg" alt="Logo Rabbani Computer">
            <h1>Masuk ke Rabbani Computer</h1>
            <p>Nota service &amp; tracking servis</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error" role="alert"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" placeholder="Masukkan username" required autocomplete="off">

            <label for="password">Password</label>
            <input type="password" id="password" name="password" placeholder="Masukkan password" required>
            <div style="text-align:right;margin-top:8px;font-size:.82rem;"><a href="lupa_sandi.php">Lupa kata sandi?</a></div>

            <button type="submit" class="btn btn-primary">Masuk</button>
        </form>

        <div class="auth-foot">Belum punya akun? <a href="register.php">Buat akun pelanggan</a></div>
        <a class="auth-back" href="beranda.php">← Kembali ke beranda</a>
    </main>
</body>
</html>
