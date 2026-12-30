<?php
require_once __DIR__ . '/tracking.php';
require_once __DIR__ . '/ikon.php';
$isAdmin = ($_SESSION['role'] ?? '') === 'admin';
$isGuest = !isset($_SESSION['user_id']);
$isCustomer = !$isGuest && !$isAdmin;
// Halaman publik (mis. beranda) mengisi $navPublik = true agar admin tidak mendapat sidebar.
$pakaiSidebar = $isAdmin && empty($navPublik);
$homeUrl = $isGuest ? 'beranda.php' : ($isAdmin ? 'index.php' : 'customer_dashboard.php');
$displayName = $_SESSION['username'] ?? $_SESSION['user_nama'] ?? 'Pelanggan';
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$csrf = htmlspecialchars(tracking_csrf_token());
$aktif = function (array $halaman) use ($currentPage) {
    return in_array($currentPage, $halaman, true) ? ' active' : '';
};

// Status akun menentukan tampil tidaknya menu "Ajukan Servis"; diambil di sini bila halaman belum menyediakannya.
$statusAkun = $accountStatus ?? '';
if ($isCustomer && $statusAkun === '' && isset($koneksi)) {
    try {
        $statusAkun = (string) get_customer_account_status($koneksi, (int) $_SESSION['user_id']);
    } catch (Throwable $e) {
        error_log('[rabbani] status akun navbar gagal: ' . $e->getMessage());
    }
}

if ($pakaiSidebar):
    // Angka kecil di menu. Dibungkus try agar tidak error bila migrasi tracking belum dijalankan.
    $jmlPengajuan = 0;
    $jmlAkunPending = 0;
    $jmlPesananEtalase = 0;
    $jmlResetSandi = 0;
    if (isset($koneksi)) {
        try {
            $jmlPengajuan = (int) $koneksi->query("SELECT COUNT(*) FROM service_requests WHERE status = 'pending'")->fetch_row()[0];
        } catch (Throwable $e) {
        }
        try {
            $jmlPesananEtalase = (int) $koneksi->query("SELECT COUNT(*) FROM product_orders WHERE status = 'baru'")->fetch_row()[0];
        } catch (Throwable $e) {
        }
        try {
            $jmlResetSandi = (int) $koneksi->query("SELECT COUNT(*) FROM password_resets WHERE status = 'pending'")->fetch_row()[0];
        } catch (Throwable $e) {
        }
        try {
            $jmlAkunPending = (int) $koneksi->query("SELECT COUNT(*) FROM users WHERE role = 'customer' AND account_status = 'pending'")->fetch_row()[0];
        } catch (Throwable $e) {
        }
    }
    $menuAdmin = [
        ['index.php', 'dashboard', 'Dashboard', 0, ['index.php', 'edit.php', 'hapus.php', 'restore.php', 'detail.php']],
        ['kelola_pengajuan.php', 'inbox', 'Pengajuan Servis', $jmlPengajuan, ['kelola_pengajuan.php']],
        ['tambah.php', 'receipt', 'Nota Baru', 0, ['tambah.php']],
        ['kelola_etalase.php', 'laptop', 'Etalase Laptop', 0, ['kelola_etalase.php', 'produk_form.php']],
        ['kelola_pesanan.php', 'clipboard', 'Pesanan Etalase', $jmlPesananEtalase, ['kelola_pesanan.php']],
        ['laporan.php', 'printer', 'Laporan', 0, ['laporan.php']],
        ['kelola_pelanggan.php', 'users', 'Pelanggan', $jmlAkunPending, ['kelola_pelanggan.php']],
        ['kelola_reset_sandi.php', 'lock', 'Reset Sandi', $jmlResetSandi, ['kelola_reset_sandi.php']],
        ['sampah.php', 'trash', 'Tempat Sampah', 0, ['sampah.php']],
        ['about.php', 'info', 'Tentang Aplikasi', 0, ['about.php', 'migrasi_tracking.php']],
    ];
    $inisial = strtoupper(substr($displayName, 0, 2));
?>
<aside class="sidebar">
    <a href="index.php" class="side-brand">
        <img src="assets/logo.jpeg" alt="Logo Rabbani Computer">
        <div><strong>Rabbani Computer</strong><small>Admin &amp; Teknisi</small></div>
    </a>
    <nav class="side-nav">
        <?php foreach ($menuAdmin as $m): ?>
            <a href="<?php echo $m[0]; ?>" class="side-link<?php echo in_array($currentPage, $m[4], true) ? ' active' : ''; ?>">
                <span class="side-label"><?php echo ikon($m[1], 18); ?><?php echo htmlspecialchars($m[2]); ?></span>
                <?php if ($m[3] > 0): ?><span class="side-count"><?php echo (int) $m[3]; ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="side-user">
        <div class="side-avatar"><?php echo htmlspecialchars($inisial); ?></div>
        <div class="side-user-info"><strong><?php echo htmlspecialchars($displayName); ?></strong><small>Admin</small></div>
        <form method="POST" action="logout.php" style="margin:0;" onsubmit="return confirm('Yakin ingin keluar?')">
            <input type="hidden" name="tracking_csrf_token" value="<?php echo $csrf; ?>">
            <button type="submit" class="btn-logout">Keluar</button>
        </form>
    </div>
</aside>
<?php else: ?>
<header class="site-nav">
    <div class="site-nav-inner">
        <a href="<?php echo $homeUrl; ?>" class="site-brand">
            <img src="assets/logo.jpeg" alt="Logo Rabbani Computer">
            <div><strong>Rabbani Computer</strong><small>Service Center &amp; Laptop Store</small></div>
        </a>
        <nav class="site-links">
            <a href="beranda.php" class="site-link<?php echo $aktif(['beranda.php']); ?>">Beranda</a>
            <?php if ($isCustomer): ?>
                <a href="customer_dashboard.php" class="site-link<?php echo $aktif(['customer_dashboard.php']); ?>">Dashboard</a>
            <?php endif; ?>
            <a href="etalase.php" class="site-link<?php echo $aktif(['etalase.php', 'produk.php']); ?>">Etalase Laptop</a>
            <?php if (!$isCustomer): ?>
                <a href="lacak.php" class="site-link<?php echo $aktif(['lacak.php']); ?>">Lacak Servis</a>
            <?php endif; ?>
            <?php if ($isGuest): ?>
                <a href="register.php" class="site-link">Ajukan Servis</a>
            <?php elseif ($isCustomer && $statusAkun === 'approved'): ?>
                <a href="pengajuan_servis.php" class="site-link<?php echo $aktif(['pengajuan_servis.php']); ?>">Ajukan Servis</a>
            <?php endif; ?>
        </nav>
        <div class="site-actions">
            <?php if ($isGuest): ?>
                <a href="login.php" class="btn btn-secondary btn-sm">Masuk</a>
                <a href="register.php" class="btn btn-primary btn-sm">Daftar</a>
            <?php else: ?>
                <?php if ($isAdmin): ?>
                    <a href="index.php" class="btn btn-primary btn-sm">Dashboard Admin</a>
                <?php else: ?>
                    <a href="profil_pelanggan.php" class="user-badge user-badge-link" aria-label="Buka profil akun"><?php echo ikon('user', 16); ?><?php echo htmlspecialchars($displayName); ?></a>
                <?php endif; ?>
                <form method="POST" action="logout.php" style="margin:0;" onsubmit="return confirm('Yakin ingin keluar?')">
                    <input type="hidden" name="tracking_csrf_token" value="<?php echo $csrf; ?>">
                    <button type="submit" class="btn-logout">Keluar</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</header>
<?php endif; ?>
