<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/ikon.php';

// Ambil data yang sudah diarsipkan (deleted_at TIDAK NULL)
$galat = '';
$daftar = [];
try {
    $daftar = $koneksi->query("SELECT * FROM services WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC")->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    error_log('[rabbani] tempat sampah gagal dimuat: ' . $e->getMessage());
    $galat = 'Data tempat sampah tidak dapat dimuat. Coba lagi beberapa saat lagi.';
}

$pesan = isset($_GET['pesan']) && is_string($_GET['pesan']) ? $_GET['pesan'] : '';
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };

$judul_halaman = 'Tempat Sampah';
require 'includes/header.php';
?>
<div class="topbar">
    <div>
        <h1>Tempat Sampah</h1>
        <p>Nota yang diarsipkan. Data dapat dipulihkan; penghapusan permanen dinonaktifkan untuk menjaga riwayat dan laporan.</p>
    </div>
    <div class="topbar-actions">
        <a href="index.php" class="btn btn-secondary">&larr; Kembali ke Daftar Nota</a>
    </div>
</div>

<?php if ($pesan === 'hapus-permanen-dinonaktifkan'): ?>
    <div class="alert alert-warn" role="status">Penghapusan permanen dinonaktifkan untuk menjaga riwayat dan laporan.</div>
<?php elseif ($pesan === 'restored'): ?>
    <div class="alert alert-ok" role="status">Nota berhasil dipulihkan.</div>
<?php elseif ($pesan === 'archived'): ?>
    <div class="alert alert-ok" role="status">Nota berhasil diarsipkan.</div>
<?php endif; ?>
<?php if ($galat !== ''): ?>
    <div class="alert alert-error" role="alert"><?php echo $h($galat); ?></div>
<?php endif; ?>

<div class="table-card">
    <table class="data-table">
        <thead>
            <tr>
                <th>No. Nota</th>
                <th>Pelanggan</th>
                <th>Perangkat</th>
                <th>Waktu Dihapus</th>
                <th style="text-align:right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($daftar)): ?>
            <tr><td colspan="5" style="text-align:center;padding:40px;" class="muted">Tidak ada data di dalam tempat sampah.</td></tr>
        <?php else: foreach ($daftar as $row): ?>
            <tr>
                <td><span class="code"><?php echo $h($row['no_nota'] ?? '-'); ?></span></td>
                <td>
                    <strong><?php echo $h($row['nama_pelanggan'] ?? $row['nama'] ?? '-'); ?></strong>
                    <?php if (!empty($row['no_wa'])): ?><span class="cell-sub"><?php echo $h($row['no_wa']); ?></span><?php endif; ?>
                </td>
                <td>
                    <?php echo $h($row['jenis_barang'] ?? '-'); ?>
                    <?php if (!empty($row['merk_model'])): ?><span class="cell-sub"><?php echo $h($row['merk_model']); ?></span><?php endif; ?>
                </td>
                <td style="white-space:nowrap;"><?php echo $h(date('d M Y H:i', strtotime((string) $row['deleted_at']))); ?></td>
                <td style="text-align:right;">
                    <a href="restore.php?id=<?php echo (int) $row['id_services']; ?>" class="btn-action primary"><?php echo ikon('restore', 15); ?> Pulihkan</a>
                    <a href="detail.php?id=<?php echo (int) $row['id_services']; ?>" class="btn-action">Detail</a>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
<?php require 'includes/footer.php'; ?>
