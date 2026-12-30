<?php
require 'config.php';
require_once 'includes/security.php';
require_once 'includes/tracking.php';
require 'includes/tampilan.php';

$error = '';
$hasil = null;
$kode = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kode = strtoupper(substr(post_str('kode'), 0, 20));
    $wa = post_str('wa');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'x';
    $kunci = 'lacak:' . $ip;

    if (!tracking_csrf_is_valid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($kode === '' || $wa === '') {
        $error = 'Isi kode nota dan nomor WhatsApp.';
    } else {
        try {
            login_throttle_ensure_table($koneksi);
            if (login_is_locked($koneksi, $kunci)) {
                $error = 'Terlalu banyak percobaan. Coba lagi dalam ' . LOGIN_WINDOW_MINUTES . ' menit.';
            } else {
                $stmt = $koneksi->prepare(
                    "SELECT id_services, no_nota, tanggal_masuk, jenis_barang, merk_model, status, no_wa,
                            biaya, biaya_sparepart, keterangan_sparepart
                     FROM services WHERE no_nota = ? AND deleted_at IS NULL"
                );
                $stmt->bind_param('s', $kode);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();

                $cocok = $row !== null
                    && normalisasi_wa($row['no_wa']) !== ''
                    && hash_equals(normalisasi_wa($row['no_wa']), normalisasi_wa($wa));

                if (!$cocok) {
                    login_record_failure($koneksi, $kunci);
                    // Pesan sama untuk "nota tidak ada" dan "WA salah" agar nota orang lain tidak bisa ditebak.
                    $error = 'Kode nota atau nomor WhatsApp tidak cocok.';
                } else {
                    login_clear_failures($koneksi, $kunci);
                    $timeline = [];
                    try {
                        $h = $koneksi->prepare("SELECT status, public_note, created_at FROM service_status_history WHERE service_id = ? ORDER BY created_at ASC, id_service_status_history ASC");
                        $sid = (int) $row['id_services'];
                        $h->bind_param('i', $sid);
                        $h->execute();
                        $timeline = $h->get_result()->fetch_all(MYSQLI_ASSOC);
                    } catch (Throwable $e) {
                        // tabel riwayat belum ada (migrasi belum dijalankan): tampilkan status saat ini saja
                    }
                    $hasil = ['row' => $row, 'timeline' => $timeline];
                }
            }
        } catch (Throwable $e) {
            error_log('[rabbani] lacak gagal: ' . $e->getMessage());
            $error = 'Layanan pelacakan sedang bermasalah. Coba lagi nanti.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lacak Servis - Rabbani Computer</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php public_nav('lacak'); ?>
<main class="band" style="border-top:0;min-height:60vh;">
    <div class="wrap">
        <section class="dashboard-card track-box">
            <h2 style="font-size:1.4rem;margin-bottom:4px;">Lacak Status Servis</h2>
            <p class="muted" style="margin-bottom:0;">Masukkan kode nota dan nomor WhatsApp yang tercatat pada nota Anda.</p>
            <form method="POST" action="lacak.php" class="track-form">
                <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
                <input type="text" name="kode" value="<?php echo htmlspecialchars($kode); ?>" placeholder="Kode nota, contoh: RBN001" maxlength="20" required autocomplete="off" aria-label="Kode nota">
                <input type="tel" name="wa" placeholder="Nomor WhatsApp, contoh: 0812xxxxxxx" maxlength="30" required autocomplete="tel" aria-label="Nomor WhatsApp">
                <button type="submit" class="btn btn-accent">Cek Status</button>
            </form>

            <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

            <?php if ($hasil !== null): $r = $hasil['row']; ?>
                <div class="result-head">
                    <div>
                        <strong class="code">#<?php echo htmlspecialchars($r['no_nota']); ?></strong>
                        <span class="muted"> &middot; <?php echo htmlspecialchars($r['jenis_barang'] . (!empty($r['merk_model']) ? ' ' . $r['merk_model'] : '')); ?></span>
                        <div class="muted" style="font-size:.82rem;">Diterima <?php echo htmlspecialchars(date('d/m/Y', strtotime($r['tanggal_masuk']))); ?></div>
                    </div>
                    <span class="badge badge-<?php echo strtolower(str_replace(' ', '-', $r['status'])); ?>"><?php echo htmlspecialchars($r['status']); ?></span>
                </div>
                <?php echo render_stepper($r['status'], $hasil['timeline'], $r['tanggal_masuk']); ?>
                <?php
                $jasa = (float) ($r['biaya'] ?? 0);
                $sparepart = (float) ($r['biaya_sparepart'] ?? 0);
                $total = $jasa + $sparepart;
                $rp = function ($v) { return 'Rp ' . number_format($v, 0, ',', '.'); };
                ?>
                <?php if ($r['status'] !== 'Batal'): ?>
                    <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--border);">
                        <div style="display:flex;justify-content:space-between;gap:12px;">
                            <span>Total biaya</span>
                            <strong><?php echo $total > 0 ? $rp($total) : ($r['status'] === 'Selesai' || $r['status'] === 'Sudah Diambil' ? 'Gratis' : 'Menunggu cek'); ?></strong>
                        </div>
                        <?php if ($sparepart > 0): ?>
                            <div class="muted" style="font-size:.82rem;margin-top:4px;">
                                Jasa <?php echo $rp($jasa); ?> + Sparepart <?php echo $rp($sparepart); ?>
                                <?php if (!empty($r['keterangan_sparepart'])): ?> (<?php echo htmlspecialchars($r['keterangan_sparepart']); ?>)<?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php public_footer(); ?>
</body>
</html>
