<?php
require 'config.php';
require_once 'includes/sandi.php';
require_once 'includes/tampilan.php';

$galat = '';
$terkirim = false;
$nilai = ['username' => '', 'no_wa' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nilai['username'] = post_str('username');
    $nilai['no_wa'] = post_str('no_wa');
    $kunciIp = 'lupa:' . ($_SERVER['REMOTE_ADDR'] ?? 'x');
    $kunciUser = 'lupau:' . $nilai['username'];

    if (!tracking_csrf_is_valid()) {
        $galat = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } elseif (post_str('website') !== '') {
        $galat = 'Permintaan tidak dapat diproses.';
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $nilai['username'])) {
        $galat = 'Masukkan username yang valid.';
    } elseif (strlen(sandi_normalisasi_wa($nilai['no_wa'])) < 8 || strlen($nilai['no_wa']) > 30) {
        $galat = 'Masukkan nomor WhatsApp yang valid.';
    } else {
        try {
            login_throttle_ensure_table($koneksi);
            if (login_is_locked($koneksi, $kunciIp) || login_is_locked($koneksi, $kunciUser)) {
                $galat = 'Terlalu banyak permintaan. Coba lagi dalam ' . LOGIN_WINDOW_MINUTES . ' menit.';
            } else {
                // Setiap permintaan dihitung untuk pembatasan laju, cocok atau tidak.
                login_record_failure($koneksi, $kunciIp);
                login_record_failure($koneksi, $kunciUser);
                sandi_pastikan_tabel($koneksi);

                $cari = $koneksi->prepare("SELECT id_users, no_wa, role, account_status FROM users WHERE username = ?");
                $cari->bind_param('s', $nilai['username']);
                $cari->execute();
                $akun = $cari->get_result()->fetch_assoc();

                $cocok = $akun
                    && $akun['role'] === 'customer'
                    && in_array($akun['account_status'], ['pending', 'approved'], true)
                    && sandi_normalisasi_wa($akun['no_wa'] ?? '') !== ''
                    && sandi_normalisasi_wa($akun['no_wa']) === sandi_normalisasi_wa($nilai['no_wa']);

                if ($cocok) {
                    $uid = (int) $akun['id_users'];
                    $ada = $koneksi->prepare(
                        "SELECT id_password_resets FROM password_resets WHERE user_id = ? AND status = 'pending' AND created_at > (NOW() - INTERVAL 1 DAY) LIMIT 1"
                    );
                    $ada->bind_param('i', $uid);
                    $ada->execute();
                    if (!$ada->get_result()->fetch_assoc()) {
                        $buat = $koneksi->prepare("INSERT INTO password_resets (user_id) VALUES (?)");
                        $buat->bind_param('i', $uid);
                        $buat->execute();
                    }
                }
                // Pesan yang sama apa pun hasilnya, agar username tidak bisa ditebak.
                $terkirim = true;
            }
        } catch (Throwable $e) {
            error_log('[rabbani] lupa sandi gagal: ' . $e->getMessage());
            $galat = 'Permintaan gagal dikirim. Coba lagi beberapa saat lagi.';
        }
    }
}

$waToko = $terkirim ? wa_toko_url('Halo ' . NAMA_TOKO . ', saya lupa kata sandi akun dengan username ' . $nilai['username'] . '.') : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Kata Sandi - Rabbani Computer</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-page">
    <main class="auth-card">
        <div class="auth-head">
            <img src="assets/logo.jpeg" alt="Logo Rabbani Computer">
            <h1>Lupa Kata Sandi</h1>
            <p>Admin akan memverifikasi Anda lewat WhatsApp, lalu mengirim tautan untuk membuat kata sandi baru.</p>
        </div>

        <?php if ($galat !== ''): ?>
            <div class="alert alert-error" role="alert"><?php echo htmlspecialchars($galat); ?></div>
        <?php endif; ?>

        <?php if ($terkirim): ?>
            <div class="alert alert-ok" role="status">
                <strong>Permintaan diterima.</strong>
                Jika username dan nomor WhatsApp cocok dengan data akun, admin akan menghubungi Anda lewat WhatsApp untuk verifikasi, lalu mengirim tautan reset yang berlaku <?php echo SANDI_MASA_BERLAKU_MENIT; ?> menit.
            </div>
            <?php if ($waToko !== null): ?>
                <a class="btn btn-ok" style="display:block;text-align:center;text-decoration:none;" target="_blank" rel="noopener" href="<?php echo htmlspecialchars($waToko); ?>">Chat admin via WhatsApp</a>
            <?php endif; ?>
        <?php else: ?>
            <form method="POST" action="lupa_sandi.php">
                <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
                <div style="position:absolute;left:-9999px;" aria-hidden="true"><label for="website">Jangan diisi</label><input id="website" name="website" type="text" tabindex="-1" autocomplete="off"></div>

                <label for="username">Username</label>
                <input type="text" id="username" name="username" maxlength="50" required autocomplete="username" value="<?php echo htmlspecialchars($nilai['username']); ?>">

                <label for="no_wa">Nomor WhatsApp yang didaftarkan</label>
                <input type="tel" id="no_wa" name="no_wa" maxlength="30" required autocomplete="tel" placeholder="Contoh: 0812xxxxxxx" value="<?php echo htmlspecialchars($nilai['no_wa']); ?>">

                <button type="submit" class="btn btn-primary">Kirim Permintaan</button>
            </form>
        <?php endif; ?>

        <div class="auth-foot"><a href="login.php">&larr; Kembali ke halaman masuk</a></div>
        <div class="auth-foot" style="margin-top:6px;font-size:.8rem;">Admin lupa sandi? <a href="pemulihan_admin.php">Gunakan kunci pemulihan</a></div>
    </main>
</body>
</html>
