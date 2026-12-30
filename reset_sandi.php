<?php
require 'config.php';
require_once 'includes/sandi.php';

// Tautan berisi rahasia: jangan di-cache dan jangan bocor lewat header Referer.
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$tokenRaw = $_SERVER['REQUEST_METHOD'] === 'POST' ? post_str('token') : (isset($_GET['token']) && is_string($_GET['token']) ? trim($_GET['token']) : '');
$token = preg_match('/^[a-f0-9]{64}$/', $tokenRaw) === 1 ? $tokenRaw : '';

$permintaan = null;
$galat = '';
$selesai = false;

// Mengambil permintaan yang tautannya masih berlaku. $kunci = true saat dipakai di dalam transaksi.
$ambil = function (bool $kunci) use ($koneksi, $token) {
    $stmt = $koneksi->prepare(
        "SELECT r.id_password_resets, r.user_id, u.username, u.nama
         FROM password_resets r JOIN users u ON u.id_users = r.user_id
         WHERE r.token_hash = ? AND r.status = 'issued' AND r.expires_at > NOW() AND u.role = 'customer'" . ($kunci ? ' FOR UPDATE' : '')
    );
    $hash = hash('sha256', $token);
    $stmt->bind_param('s', $hash);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
};

try {
    sandi_pastikan_tabel($koneksi);
    if ($token !== '') {
        $permintaan = $ambil(false);
    }
} catch (Throwable $e) {
    error_log('[rabbani] reset sandi gagal memuat: ' . $e->getMessage());
    $galat = 'Halaman tidak dapat dimuat. Coba lagi beberapa saat lagi.';
}

if ($permintaan && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sandiBaru = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $konfirmasi = is_string($_POST['confirm'] ?? null) ? $_POST['confirm'] : '';
    $cek = sandi_cek_kata_sandi($sandiBaru, (string) $permintaan['username']);

    if (!tracking_csrf_is_valid()) {
        $galat = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } elseif ($cek !== '') {
        $galat = $cek;
    } elseif ($sandiBaru !== $konfirmasi) {
        $galat = 'Konfirmasi kata sandi tidak sama.';
    } else {
        $koneksi->begin_transaction();
        try {
            $masihBerlaku = $ambil(true);
            if (!$masihBerlaku) {
                throw new RuntimeException('Tautan sudah tidak berlaku. Ajukan permintaan baru.');
            }
            $uid = (int) $masihBerlaku['user_id'];
            $rid = (int) $masihBerlaku['id_password_resets'];
            $hash = password_hash($sandiBaru, PASSWORD_DEFAULT);

            $ubah = $koneksi->prepare("UPDATE users SET password = ? WHERE id_users = ? AND role = 'customer'");
            $ubah->bind_param('si', $hash, $uid);
            $ubah->execute();

            $pakai = $koneksi->prepare("UPDATE password_resets SET status = 'used', used_at = NOW(), token_hash = NULL WHERE id_password_resets = ?");
            $pakai->bind_param('i', $rid);
            $pakai->execute();

            // Tautan/permintaan lain milik akun ini tidak boleh dipakai lagi.
            $lain = $koneksi->prepare("UPDATE password_resets SET status = 'expired', token_hash = NULL WHERE user_id = ? AND id_password_resets <> ? AND status IN ('pending', 'issued')");
            $lain->bind_param('ii', $uid, $rid);
            $lain->execute();

            $koneksi->commit();

            // Buka kunci login bila sebelumnya terkena pembatasan percobaan.
            try {
                login_clear_failures($koneksi, (string) $masihBerlaku['username']);
            } catch (Throwable $e) {
            }
            $selesai = true;
        } catch (Throwable $e) {
            $koneksi->rollback();
            $galat = public_error_message($e, 'Kata sandi gagal diubah. Coba lagi.');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Kata Sandi Baru - Rabbani Computer</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-page">
    <main class="auth-card">
        <div class="auth-head">
            <img src="assets/logo.jpeg" alt="Logo Rabbani Computer">
            <h1>Buat Kata Sandi Baru</h1>
        </div>

<?php if ($selesai): ?>
        <div class="alert alert-ok" role="status"><strong>Kata sandi berhasil diubah.</strong> Silakan masuk dengan kata sandi baru Anda.</div>
        <a class="btn btn-primary" style="display:block;text-align:center;text-decoration:none;margin-top:18px;" href="login.php">Ke halaman masuk</a>
<?php elseif (!$permintaan): ?>
        <div class="alert alert-error" role="alert"><?php echo htmlspecialchars($galat !== '' ? $galat : 'Tautan tidak valid, sudah dipakai, atau sudah kedaluwarsa.'); ?></div>
        <a class="btn btn-primary" style="display:block;text-align:center;text-decoration:none;margin-top:18px;" href="lupa_sandi.php">Ajukan permintaan baru</a>
<?php else: ?>
        <p style="text-align:center;color:var(--text-secondary);font-size:.88rem;margin:0 0 6px;">Akun: <strong><?php echo htmlspecialchars($permintaan['username']); ?></strong></p>
        <?php if ($galat !== ''): ?><div class="alert alert-error" role="alert"><?php echo htmlspecialchars($galat); ?></div><?php endif; ?>
        <form method="POST" action="reset_sandi.php">
            <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
            <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

            <label for="password">Kata sandi baru</label>
            <input type="password" id="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password">

            <label for="confirm">Ulangi kata sandi baru</label>
            <input type="password" id="confirm" name="confirm" minlength="8" maxlength="72" required autocomplete="new-password">

            <button type="submit" class="btn btn-primary">Simpan Kata Sandi</button>
        </form>
<?php endif; ?>
    </main>
</body>
</html>
