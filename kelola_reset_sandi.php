<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/sandi.php';

$galat = '';
$sukses = '';
$flash = $_SESSION['sandi_flash'] ?? null;      // tautan hanya ditampilkan sekali
unset($_SESSION['sandi_flash']);
if (isset($_SESSION['sandi_pesan'])) {
    $sukses = (string) $_SESSION['sandi_pesan'];
    unset($_SESSION['sandi_pesan']);
}

try {
    sandi_pastikan_tabel($koneksi);
} catch (Throwable $e) {
    error_log('[rabbani] tabel reset sandi gagal: ' . $e->getMessage());
    $galat = 'Tabel reset sandi tidak dapat dibuat. Periksa izin database.';
}

if ($galat === '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = post_str('aksi');
    $rid = ctype_digit(post_str('id')) ? (int) post_str('id') : 0;
    $adminId = (int) $_SESSION['user_id'];

    if (!tracking_csrf_is_valid()) {
        $galat = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } elseif (!in_array($aksi, ['buat_tautan', 'tolak', 'manual'], true)) {
        $galat = 'Permintaan tidak valid.';
    } else {
        try {
            if ($aksi === 'manual') {
                $namaUser = post_str('username');
                $cari = $koneksi->prepare("SELECT id_users FROM users WHERE username = ? AND role = 'customer'");
                $cari->bind_param('s', $namaUser);
                $cari->execute();
                $akun = $cari->get_result()->fetch_assoc();
                if (!$akun) {
                    throw new RuntimeException('Username pelanggan tidak ditemukan.');
                }
                $uid = (int) $akun['id_users'];
                $ada = $koneksi->prepare("SELECT id_password_resets FROM password_resets WHERE user_id = ? AND status = 'pending' LIMIT 1");
                $ada->bind_param('i', $uid);
                $ada->execute();
                if (!$ada->get_result()->fetch_assoc()) {
                    $buat = $koneksi->prepare("INSERT INTO password_resets (user_id) VALUES (?)");
                    $buat->bind_param('i', $uid);
                    $buat->execute();
                }
                $_SESSION['sandi_pesan'] = 'Permintaan untuk ' . $namaUser . ' ditambahkan. Klik "Buat tautan" setelah identitasnya terverifikasi.';
            } elseif ($aksi === 'tolak') {
                $tolak = $koneksi->prepare("UPDATE password_resets SET status = 'rejected', token_hash = NULL, handled_by = ?, handled_at = NOW() WHERE id_password_resets = ? AND status IN ('pending', 'issued')");
                $tolak->bind_param('ii', $adminId, $rid);
                $tolak->execute();
                $_SESSION['sandi_pesan'] = 'Permintaan ditolak.';
            } else {
                $koneksi->begin_transaction();
                try {
                    $baca = $koneksi->prepare(
                        "SELECT r.id_password_resets, r.user_id, r.status, u.username, u.nama, u.no_wa
                         FROM password_resets r JOIN users u ON u.id_users = r.user_id
                         WHERE r.id_password_resets = ? AND u.role = 'customer' FOR UPDATE"
                    );
                    $baca->bind_param('i', $rid);
                    $baca->execute();
                    $r = $baca->get_result()->fetch_assoc();
                    if (!$r || !in_array($r['status'], ['pending', 'issued'], true)) {
                        throw new RuntimeException('Permintaan ini sudah dipakai, ditolak, atau tidak ditemukan.');
                    }

                    $uid = (int) $r['user_id'];
                    $lain = $koneksi->prepare("UPDATE password_resets SET status = 'expired', token_hash = NULL WHERE user_id = ? AND id_password_resets <> ? AND status = 'issued'");
                    $lain->bind_param('ii', $uid, $rid);
                    $lain->execute();

                    $token = bin2hex(random_bytes(32));
                    $hash = hash('sha256', $token);
                    $menit = SANDI_MASA_BERLAKU_MENIT;
                    $ubah = $koneksi->prepare(
                        "UPDATE password_resets SET status = 'issued', token_hash = ?, expires_at = DATE_ADD(NOW(), INTERVAL $menit MINUTE), handled_by = ?, handled_at = NOW() WHERE id_password_resets = ?"
                    );
                    $ubah->bind_param('sii', $hash, $adminId, $rid);
                    $ubah->execute();
                    $koneksi->commit();

                    $_SESSION['sandi_flash'] = [
                        'link'     => sandi_url_dasar() . '/reset_sandi.php?token=' . $token,
                        'username' => $r['username'],
                        'nama'     => $r['nama'],
                        'no_wa'    => (string) ($r['no_wa'] ?? ''),
                    ];
                } catch (Throwable $e) {
                    $koneksi->rollback();
                    throw $e;
                }
            }
            header('Location: kelola_reset_sandi.php');
            exit;
        } catch (Throwable $e) {
            $galat = public_error_message($e, 'Aksi gagal karena kesalahan database.');
        }
    }
}

$daftar = [];
if ($galat === '' || $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $daftar = $koneksi->query(
            "SELECT r.id_password_resets, r.status, r.created_at, r.expires_at, r.handled_at, u.username, u.nama, u.no_wa,
                    (r.expires_at IS NOT NULL AND r.expires_at <= NOW()) AS kedaluwarsa
             FROM password_resets r JOIN users u ON u.id_users = r.user_id
             ORDER BY (r.status = 'pending') DESC, r.id_password_resets DESC LIMIT 50"
        )->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) {
        error_log('[rabbani] daftar reset sandi gagal: ' . $e->getMessage());
        $galat = $galat !== '' ? $galat : 'Daftar permintaan tidak dapat dimuat.';
    }
}

$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$csrf = $h(tracking_csrf_token());
$opsiStatus = sandi_opsi_status();
$judul_halaman = 'Reset Kata Sandi';
require 'includes/header.php';
?>
<style>
    .rs-wrap .rs-link { padding: 18px 20px; margin-bottom: 18px; border-color: #bbf7d0; background: var(--ok-soft); }
    .rs-wrap .rs-link input { width: 100%; padding: 10px 12px; border: 1px solid var(--border); border-radius: 8px; font-size: .85rem; background: #fff; margin: 8px 0 10px; }
    .rs-wrap .rs-aksi { display: flex; gap: 8px; flex-wrap: wrap; }
    .rs-wrap .rs-aksi form { margin: 0; display: inline; }
    .rs-wrap .rs-aksi button { cursor: pointer; font: inherit; }
    .rs-wrap .rs-manual { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; padding: 14px 18px; margin-bottom: 18px; }
    .rs-wrap .rs-manual input { padding: 9px 12px; border: 1px solid var(--border); border-radius: 8px; min-width: 220px; }
</style>
<div class="rs-wrap">
    <div class="topbar">
        <div>
            <h1>Reset Kata Sandi Pelanggan</h1>
            <p>Verifikasi dulu lewat WhatsApp (misalnya tanyakan kode nota atau perangkat yang pernah diservis), baru buat tautan reset.</p>
        </div>
    </div>

    <?php if ($sukses !== ''): ?><div class="alert alert-ok" role="status"><?php echo $h($sukses); ?></div><?php endif; ?>
    <?php if ($galat !== ''): ?><div class="alert alert-error" role="alert"><?php echo $h($galat); ?></div><?php endif; ?>

    <?php if (is_array($flash)):
        $pesanWa = 'Halo ' . $flash['nama'] . ', ini tautan untuk membuat kata sandi baru akun Rabbani Computer Anda (berlaku ' . SANDI_MASA_BERLAKU_MENIT . ' menit, jangan dibagikan ke siapa pun): ' . $flash['link'];
        $waLink = sandi_wa_link($flash['no_wa'], $pesanWa);
    ?>
        <div class="dashboard-card rs-link" role="status">
            <strong>Tautan reset untuk <?php echo $h($flash['username']); ?> sudah dibuat</strong>
            <div class="muted" style="font-size:.82rem;">Berlaku <?php echo SANDI_MASA_BERLAKU_MENIT; ?> menit dan hanya sekali pakai. Tautan ini hanya tampil sekarang; bila hilang, buat ulang.</div>
            <input type="text" id="rs-link" readonly value="<?php echo $h($flash['link']); ?>" onclick="this.select()">
            <div class="rs-aksi">
                <button type="button" class="btn btn-primary btn-sm" id="rs-salin">Salin tautan</button>
                <?php if ($waLink !== null): ?><a class="btn btn-ok btn-sm" target="_blank" rel="noopener" href="<?php echo $h($waLink); ?>">Kirim via WhatsApp</a><?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <form method="POST" class="dashboard-card rs-manual">
        <input type="hidden" name="tracking_csrf_token" value="<?php echo $csrf; ?>">
        <input type="hidden" name="aksi" value="manual">
        <label for="rs-user"><strong>Tambah permintaan manual</strong></label>
        <input type="text" id="rs-user" name="username" placeholder="Username pelanggan" maxlength="50" required>
        <button type="submit" class="btn btn-secondary btn-sm">Tambah</button>
    </form>

    <div class="table-card">
        <table class="data-table">
            <thead><tr><th>Waktu</th><th>Pelanggan</th><th>WhatsApp</th><th>Status</th><th style="text-align:right;">Aksi</th></tr></thead>
            <tbody>
            <?php if (empty($daftar)): ?>
                <tr><td colspan="5" style="text-align:center;padding:36px;" class="muted">Belum ada permintaan reset kata sandi.</td></tr>
            <?php else: foreach ($daftar as $r):
                [$labelStatus, $kelasStatus] = $opsiStatus[$r['status']] ?? [$r['status'], 'badge-abu'];
                $kedaluwarsa = $r['status'] === 'issued' && (int) $r['kedaluwarsa'] === 1;
                $aktif = in_array($r['status'], ['pending', 'issued'], true);
                $waCek = sandi_wa_link((string) ($r['no_wa'] ?? ''), 'Halo ' . $r['nama'] . ', kami dari ' . NAMA_TOKO . '. Kami menerima permintaan reset kata sandi akun Anda. Boleh dikonfirmasi kode nota atau perangkat yang pernah diservis di toko kami?');
            ?>
                <tr>
                    <td style="white-space:nowrap;"><?php echo $h(date('d M Y H:i', strtotime((string) $r['created_at']))); ?></td>
                    <td><strong><?php echo $h($r['nama']); ?></strong><span class="cell-sub">@<?php echo $h($r['username']); ?></span></td>
                    <td><?php echo $h($r['no_wa'] ?? '-'); ?>
                        <?php if ($aktif && $waCek !== null): ?><a class="btn-action" style="display:inline-block;margin-top:6px;" target="_blank" rel="noopener" href="<?php echo $h($waCek); ?>">Chat verifikasi</a><?php endif; ?>
                    </td>
                    <td>
                        <span class="badge <?php echo $h($kedaluwarsa ? 'badge-batal' : $kelasStatus); ?>"><?php echo $h($kedaluwarsa ? 'Tautan kedaluwarsa' : $labelStatus); ?></span>
                        <?php if ($r['status'] === 'issued' && !$kedaluwarsa && $r['expires_at']): ?><span class="cell-sub">sampai <?php echo $h(date('H:i', strtotime((string) $r['expires_at']))); ?></span><?php endif; ?>
                    </td>
                    <td>
                        <div class="rs-aksi" style="justify-content:flex-end;">
                            <?php if ($aktif): ?>
                                <form method="POST">
                                    <input type="hidden" name="tracking_csrf_token" value="<?php echo $csrf; ?>">
                                    <input type="hidden" name="aksi" value="buat_tautan">
                                    <input type="hidden" name="id" value="<?php echo (int) $r['id_password_resets']; ?>">
                                    <button type="submit" class="btn-action primary"><?php echo $r['status'] === 'issued' ? 'Buat ulang tautan' : 'Buat tautan'; ?></button>
                                </form>
                                <form method="POST" onsubmit="return confirm('Tolak permintaan ini?');">
                                    <input type="hidden" name="tracking_csrf_token" value="<?php echo $csrf; ?>">
                                    <input type="hidden" name="aksi" value="tolak">
                                    <input type="hidden" name="id" value="<?php echo (int) $r['id_password_resets']; ?>">
                                    <button type="submit" class="btn-action danger">Tolak</button>
                                </form>
                            <?php else: ?><span class="muted">-</span><?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<script>
(function () {
    var tombol = document.getElementById('rs-salin');
    var kolom = document.getElementById('rs-link');
    if (!tombol || !kolom) { return; }
    tombol.addEventListener('click', function () {
        kolom.select();
        var selesai = function () { tombol.textContent = 'Tersalin ✓'; };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(kolom.value).then(selesai, function () { document.execCommand('copy'); selesai(); });
        } else {
            document.execCommand('copy');
            selesai();
        }
    });
}());
</script>
<?php require 'includes/footer.php'; ?>
