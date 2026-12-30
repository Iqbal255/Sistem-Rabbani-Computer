<?php
require 'config.php';
require_once 'includes/tracking.php';
require_once 'includes/etalase.php';

function hitung_publik(mysqli $k, string $sql): int
{
    try {
        return (int) $k->query($sql)->fetch_row()[0];
    } catch (Throwable $e) {
        return 0;
    }
}
$totalNota = hitung_publik($koneksi, "SELECT COUNT(*) FROM services WHERE deleted_at IS NULL");
$totalSelesai = hitung_publik($koneksi, "SELECT COUNT(*) FROM services WHERE deleted_at IS NULL AND status IN ('Selesai','Sudah Diambil')");

$login = isset($_SESSION['user_id']);
$role = $_SESSION['role'] ?? '';
$linkAjukan = ($login && $role === 'customer') ? 'pengajuan_servis.php' : ($login ? 'index.php' : 'register.php');

// Etalase: 3 unit terbaru yang masih tampil di etalase (diatur admin di Kelola Etalase)
$produkUnggulan = [];
try {
    etalase_pastikan_tabel($koneksi);
    $produkUnggulan = $koneksi->query("SELECT * FROM products WHERE aktif = 1 ORDER BY (stok > 0) DESC, id_products DESC LIMIT 3")->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    error_log('[rabbani] etalase beranda gagal: ' . $e->getMessage());
}
$waToko = wa_toko_url();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars(NAMA_TOKO); ?> - Service Center &amp; Laptop Store</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="assets/etalase.css">
    <style>html { scroll-behavior: smooth; scroll-padding-top: 80px; }</style>
</head>
<body>
<?php
$navPublik = true;
require 'includes/navbar.php';
?>

<section class="hero">
    <div class="wrap hero-grid">
        <div>
            <span class="eyebrow"><?php echo ikon('check-circle', 16); ?> Nota Digital &amp; Tracking Servis Transparan</span>
            <h1>Solusi Servis Laptop, PC, &amp; Smartphone Terpercaya</h1>
            <p class="lead">Pantau status pengerjaan melalui nota digital, ajukan servis secara online, dan lihat pilihan laptop baru maupun second di satu tempat.</p>
            <div class="hero-actions">
                <a href="<?php echo $linkAjukan; ?>" class="btn btn-primary"><?php echo ikon('clipboard', 16); ?> Ajukan Servis</a>
                <a href="lacak.php" class="btn btn-secondary"><?php echo ikon('search', 16); ?> Lacak Servis</a>
            </div>
            <div class="hero-stats">
                <div><strong><?php echo number_format($totalNota, 0, ',', '.'); ?></strong><span>Unit tercatat</span></div>
                <div><strong><?php echo number_format($totalSelesai, 0, ',', '.'); ?></strong><span>Servis selesai</span></div>
                <div><strong>24/7</strong><span>Lacak status kapan saja</span></div>
            </div>
        </div>
        <div class="hero-visual" style="color:var(--brand);"><?php echo ikon_laptop(); ?></div>
    </div>
</section>

<section class="band alt" id="lacak">
    <div class="wrap">
        <div class="dashboard-card track-box">
            <h2 style="font-size:1.4rem;margin-bottom:4px;">Lacak Status Servis Cepat</h2>
            <p class="muted" style="margin-bottom:0;">Pantau progres perbaikan unit Anda dengan kode nota dan nomor WhatsApp yang tercatat.</p>
            <form method="POST" action="lacak.php" class="track-form">
                <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
                <input type="text" name="kode" placeholder="Kode nota, contoh: RBN001" maxlength="20" required autocomplete="off" aria-label="Kode nota">
                <input type="tel" name="wa" placeholder="Nomor WhatsApp" maxlength="30" required autocomplete="tel" aria-label="Nomor WhatsApp">
                <button type="submit" class="btn btn-accent">Cek Status</button>
            </form>
        </div>
    </div>
</section>

<section class="band" id="pengajuan">
    <div class="wrap two-col">
        <div>
            <h2>Pengajuan Servis Online</h2>
            <p class="sub">Kirim detail perangkat dan keluhan lebih dulu. Admin meninjau pengajuan Anda, lalu membuat nota resmi.</p>
            <div class="feature"><span class="stat-ico"><?php echo ikon('clipboard', 18); ?></span><div><strong>Kelengkapan tercatat di nota</strong><span>Checklist kelengkapan dan kondisi saat diterima tersimpan pada nota digital.</span></div></div>
            <div class="feature"><span class="stat-ico"><?php echo ikon('map-pin', 18); ?></span><div><strong>Tracking transparan</strong><span>Status dan catatan yang aman dibagikan tampil di dashboard Anda.</span></div></div>
            <div class="feature"><span class="stat-ico"><?php echo ikon('lock', 18); ?></span><div><strong>Privasi terjaga</strong><span>Catatan internal teknisi tidak ditampilkan kepada pelanggan.</span></div></div>
        </div>
        <div class="dashboard-card" style="padding:26px;">
            <h3 style="margin-bottom:4px;">Alur pengajuan</h3>
            <ol class="steps-list">
                <li><div><strong>Buat akun pelanggan</strong><div class="muted" style="font-size:.85rem;">Daftar dengan nama, nomor WhatsApp, dan kata sandi.</div></div></li>
                <li><div><strong>Akun disetujui admin</strong><div class="muted" style="font-size:.85rem;">Etalase sudah bisa dilihat selama menunggu persetujuan.</div></div></li>
                <li><div><strong>Isi form pengajuan servis</strong><div class="muted" style="font-size:.85rem;">Jenis barang, merk/model, kelengkapan, dan keluhan.</div></div></li>
                <li><div><strong>Pantau progres</strong><div class="muted" style="font-size:.85rem;">Setelah diterima, nota resmi muncul beserta timeline status.</div></div></li>
            </ol>
            <a href="<?php echo $linkAjukan; ?>" class="btn btn-primary btn-block" style="margin-top:18px;"><?php echo $login ? 'Ajukan Servis' : 'Buat Akun &amp; Ajukan Servis'; ?></a>
        </div>
    </div>
</section>

<section class="band alt" id="etalase">
    <div class="wrap">
        <div class="section-bar">
            <div>
                <h2>Etalase Laptop Pilihan</h2>
                <p class="muted" style="margin:0;">Unit baru &amp; second mulus lulus inspeksi 25 titik teknisi <?php echo htmlspecialchars(NAMA_TOKO); ?>.</p>
            </div>
            <a href="etalase.php" style="font-weight:600;text-decoration:none;">Lihat Semua Stok &rarr;</a>
        </div>
        <?php if (empty($produkUnggulan)): ?>
            <div class="empty-card">Etalase sedang diperbarui. Silakan cek kembali nanti atau hubungi kami langsung.</div>
        <?php else: ?>
            <div class="ep-grid">
                <?php foreach ($produkUnggulan as $p) { echo etalase_kartu($p); } ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php public_footer(); ?>
</body>
</html>
