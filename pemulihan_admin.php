<?php
require 'config.php';
require_once 'includes/sandi.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

// Jalur pemulihan admin: hanya aktif bila RECOVERY_KEY (min. 16 karakter) ada di config.local.php.
// Kunci itu hanya diketahui pemilik server, sehingga orang lain tidak dapat memakainya.
$aktif = defined('RECOVERY_KEY') && is_string(RECOVERY_KEY) && strlen(RECOVERY_KEY) >= 16;

$galat = '';
$selesai = false;
$nilai = ['username' => ''];

if ($aktif && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $nilai['username'] = post_str('username');
    $kunciInput = is_string($_POST['kunci'] ?? null) ? $_POST['kunci'] : '';
    $sandiBaru = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $konfirmasi = is_string($_POST['confirm'] ?? null) ? $_POST['confirm'] : '';
    $kunciLaju = 'pulih:' . ($_SERVER['REMOTE_ADDR'] ?? 'x');
    $pesanUmum = 'Kunci pemulihan atau username salah.';

    if (!tracking_csrf_is_valid()) {
        $galat = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } else {
        try {
            login_throttle_ensure_table($koneksi);
            if (login_is_locked($koneksi, $kunciLaju)) {
                $galat = 'Terlalu banyak percobaan. Coba lagi dalam ' . LOGIN_WINDOW_MINUTES . ' menit.';
            } else {
                login_record_failure($koneksi, $kunciLaju); // setiap percobaan dihitung
                $cek = sandi_cek_kata_sandi($sandiBaru, $nilai['username']);

                if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $nilai['username']) || !hash_equals(RECOVERY_KEY, $kunciInput)) {
                    $galat = $pesanUmum;
                } elseif ($cek !== '') {
                    $galat = $cek;
                } elseif ($sandiBaru !== $konfirmasi) {
                    $galat = 'Konfirmasi kata sandi tidak sama.';
                } else {
                    $cari = $koneksi->prepare("SELECT id_users FROM users WHERE username = ? AND role = 'admin'");
                    $cari->bind_param('s', $nilai['username']);
                    $cari->execute();
                    $admin = $cari->get_result()->fetch_assoc();
                    if (!$admin) {
                        $galat = $pesanUmum;
                    } else {
                        $uid = (int) $admin['id_users'];
                        $hash = password_hash($sandiBaru, PASSWORD_DEFAULT);
                        $ubah = $koneksi->prepare("UPDATE users SET password = ? WHERE id_users = ? AND role = 'admin'");
                        $ubah->bind_param('si', $hash, $uid);
                        $ubah->execute();
                        login_clear_failures($koneksi, $nilai['username']);
                        login_clear_failures($koneksi, $kunciLaju);
                        $selesai = true;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[rabbani] pemulihan admin gagal: ' . $e->getMessage());
            $galat = 'Pemulihan gagal karena kesalahan database. Coba lagi.';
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
    <title>Pemulihan Admin - Rabbani Computer</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-page">
    <main class="auth-card">
        <div class="auth-head">
            <img src="assets/logo.jpeg" alt="Logo Rabbani Computer">
            <h1>Pemulihan Akun Admin</h1>
            <p>Untuk admin yang lupa kata sandi.</p>
        </div>

<?php if (!$aktif): ?>
        <div class="alert alert-error" role="alert">
            <strong>Pemulihan belum diaktifkan.</strong>
            Pemilik server perlu menambahkan baris berikut di <code>config.local.php</code> (isi dengan kalimat acak panjang, minimal 16 karakter), lalu muat ulang halaman ini:
            <pre style="white-space:pre-wrap;margin:10px 0 0;font-size:.8rem;">define('RECOVERY_KEY', 'ganti-dengan-kalimat-acak-yang-panjang');</pre>
        </div>
<?php elseif ($selesai): ?>
        <div class="alert alert-ok" role="status"><strong>Kata sandi admin berhasil diubah.</strong> Silakan masuk dengan kata sandi baru.</div>
        <a class="btn btn-primary" style="display:block;text-align:center;text-decoration:none;margin-top:18px;" href="login.php">Ke halaman masuk</a>
<?php else: ?>
        <?php if ($galat !== ''): ?><div class="alert alert-error" role="alert"><?php echo htmlspecialchars($galat); ?></div><?php endif; ?>
        <form method="POST" action="pemulihan_admin.php">
            <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">

            <label for="kunci">Kunci pemulihan (RECOVERY_KEY di config.local.php)</label>
            <input type="password" id="kunci" name="kunci" required autocomplete="off">

            <label for="username">Username admin</label>
            <input type="text" id="username" name="username" maxlength="50" required autocomplete="off" value="<?php echo htmlspecialchars($nilai['username']); ?>">

            <label for="password">Kata sandi baru</label>
            <input type="password" id="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password">

            <label for="confirm">Ulangi kata sandi baru</label>
            <input type="password" id="confirm" name="confirm" minlength="8" maxlength="72" required autocomplete="new-password">

            <button type="submit" class="btn btn-primary">Ubah Kata Sandi Admin</button>
        </form>
<?php endif; ?>
        <div class="auth-foot"><a href="login.php">&larr; Kembali ke halaman masuk</a></div>
    </main>
</body>
</html>
