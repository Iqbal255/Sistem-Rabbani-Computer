<?php
require 'config.php';
require 'includes/customer_auth.php';
require_once 'includes/tracking.php';

$accountId = (int) $_SESSION['user_id'];
$accountStmt = $koneksi->prepare(
    "SELECT username, nama, no_wa, account_status, password
     FROM users WHERE id_users = ? AND role = 'customer'"
);
$accountStmt->bind_param('i', $accountId);
$accountStmt->execute();
$account = $accountStmt->get_result()->fetch_assoc();

if (!$account) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

$error = '';
$success = '';
$accountStatus = $account['account_status'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !tracking_csrf_is_valid()) {
    $error = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actionRaw = $_POST['action'] ?? '';
    $currentPasswordRaw = $_POST['current_password'] ?? '';
    $newPasswordRaw = $_POST['new_password'] ?? '';
    $confirmPasswordRaw = $_POST['confirm_password'] ?? '';
    $action = is_string($actionRaw) ? $actionRaw : '';
    $currentPassword = is_string($currentPasswordRaw) ? $currentPasswordRaw : '';
    $newPassword = is_string($newPasswordRaw) ? $newPasswordRaw : '';
    $confirmPassword = is_string($confirmPasswordRaw) ? $confirmPasswordRaw : '';

    if ($action !== 'change_password') {
        $error = 'Aksi formulir tidak valid.';
    } elseif (!password_verify($currentPassword, $account['password'])) {
        $error = 'Kata sandi saat ini tidak sesuai.';
    } elseif (strlen($newPassword) < 8) {
        $error = 'Kata sandi baru harus memiliki minimal 8 karakter.';
    } elseif ($newPassword !== $confirmPassword) {
        $error = 'Konfirmasi kata sandi baru tidak cocok.';
    } else {
        $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $passwordUpdate = $koneksi->prepare(
            "UPDATE users SET password = ? WHERE id_users = ? AND role = 'customer'"
        );
        $passwordUpdate->bind_param('si', $newPasswordHash, $accountId);
        $passwordUpdate->execute();
        $success = 'Kata sandi berhasil diperbarui.';
    }
}

$statusLabel = $accountStatus === 'approved' ? 'Disetujui' : 'Menunggu persetujuan';
$statusClass = $accountStatus === 'approved' ? 'approved' : 'pending';
$judul_halaman = 'Profil Akun';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($judul_halaman); ?> - Rabbani Computer</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        .profile-page { max-width:900px; }
        .profile-card { padding:22px; margin-bottom:20px; }
        .profile-section-title { font-size:1.1rem; margin-bottom:16px; }
        .profile-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
        .profile-field { padding:13px 15px; border:1px solid var(--border); border-radius:8px; background:var(--surface-muted); min-width:0; }
        .profile-field dt { color:var(--text-secondary); font-size:.8rem; margin-bottom:4px; }
        .profile-field dd { color:var(--text-primary); font-weight:600; margin:0; overflow-wrap:anywhere; }
        .profile-status { display:inline-block; padding:4px 10px; border-radius:20px; font-size:.8rem; font-weight:600; }
        .profile-status.approved { background:#ecfdf5; color:#047857; }
        .profile-status.pending { background:#fff7ed; color:#9a3412; }
        .profile-alert { padding:12px 14px; border-radius:8px; margin-bottom:16px; }
        .profile-alert.error { background:var(--brand-red-soft); color:var(--brand-red-hover); }
        .profile-alert.success { background:#ecfdf5; color:#047857; }
        .profile-form { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; }
        .profile-form label { display:block; font-size:.8rem; color:var(--text-secondary); font-weight:600; margin-bottom:6px; }
        .profile-form input { width:100%; padding:10px; border:1px solid var(--border); border-radius:7px; background:var(--surface); }
        .profile-form .full { grid-column:1/-1; }
        @media(max-width:650px) {
            .profile-grid,.profile-form { grid-template-columns:1fr; }
            .profile-form .full { grid-column:auto; }
        }
    </style>
</head>
<body class="customer-dashboard">
    <?php require 'includes/navbar.php'; ?>
    <main class="container profile-page">
        <div class="page-head">
            <div>
                <h1 class="brand-title" style="font-size:1.9rem;margin:0;">Profil Akun</h1>
                <p style="color:var(--text-secondary);margin-top:4px;">Lihat informasi akun dan perbarui kata sandi.</p>
            </div>
            <a class="btn btn-secondary" href="customer_dashboard.php">Kembali ke Dashboard</a>
        </div>

        <section class="dashboard-card profile-card" aria-labelledby="account-information-title">
            <h2 id="account-information-title" class="profile-section-title">Informasi Akun</h2>
            <dl class="profile-grid">
                <div class="profile-field">
                    <dt>Nama lengkap</dt>
                    <dd><?php echo htmlspecialchars($account['nama']); ?></dd>
                </div>
                <div class="profile-field">
                    <dt>Username</dt>
                    <dd><?php echo htmlspecialchars($account['username']); ?></dd>
                </div>
                <div class="profile-field">
                    <dt>Nomor WhatsApp</dt>
                    <dd><?php echo htmlspecialchars($account['no_wa'] ?: 'Belum diisi'); ?></dd>
                </div>
                <div class="profile-field">
                    <dt>Status akun</dt>
                    <dd><span class="profile-status <?php echo $statusClass; ?>"><?php echo htmlspecialchars($statusLabel); ?></span></dd>
                </div>
            </dl>
        </section>

        <section class="dashboard-card profile-card" aria-labelledby="change-password-title">
            <h2 id="change-password-title" class="profile-section-title">Ganti Kata Sandi</h2>
            <?php if ($error !== ''): ?>
                <p class="profile-alert error" role="alert"><?php echo htmlspecialchars($error); ?></p>
            <?php elseif ($success !== ''): ?>
                <p class="profile-alert success" role="status"><?php echo htmlspecialchars($success); ?></p>
            <?php endif; ?>
            <form method="POST" class="profile-form">
                <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
                <input type="hidden" name="action" value="change_password">
                <div>
                    <label for="current_password">Kata sandi saat ini</label>
                    <input id="current_password" type="password" name="current_password" autocomplete="current-password" required>
                </div>
                <div>
                    <label for="new_password">Kata sandi baru (minimal 8 karakter)</label>
                    <input id="new_password" type="password" name="new_password" minlength="8" autocomplete="new-password" required>
                </div>
                <div>
                    <label for="confirm_password">Ulangi kata sandi baru</label>
                    <input id="confirm_password" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
                </div>
                <div class="full" style="display:flex;justify-content:flex-end;">
                    <button class="btn btn-primary" type="submit">Perbarui kata sandi</button>
                </div>
            </form>
        </section>
    </main>
    <footer class="footer"><p>&copy; <?php echo date('Y'); ?> Rabbani Computer &mdash; Anda Senang, Kami Senang</p></footer>
</body>
</html>
