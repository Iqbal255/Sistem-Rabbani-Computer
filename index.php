<?php
require 'config.php';
require 'includes/auth.php';
require 'includes/constants.php';
require_once 'includes/ikon.php';

$keyword       = trim($_GET['q'] ?? '');
$status_filter  = trim($_GET['status'] ?? '');
$bulan_filter   = trim($_GET['bulan'] ?? '');
$tahun_filter   = trim($_GET['tahun'] ?? date('Y'));
$tgl_ambil      = trim($_GET['tgl_ambil'] ?? '');

// Validasi filter: nilai di luar pilihan diabaikan (bukan dikirim mentah ke query).
if ($status_filter !== '' && !in_array($status_filter, $OPSI_STATUS, true)) {
    $status_filter = '';
}
$bulan_filter = preg_match('/^(0?[1-9]|1[0-2])$/', $bulan_filter) ? (string) (int) $bulan_filter : '';
if ($tahun_filter !== '' && !preg_match('/^\d{4}$/', $tahun_filter)) {
    $tahun_filter = date('Y');
}
if ($tgl_ambil !== '') {
    $parsedAmbil = DateTime::createFromFormat('!Y-m-d', $tgl_ambil);
    if ($parsedAmbil === false || $parsedAmbil->format('Y-m-d') !== $tgl_ambil) {
        $tgl_ambil = '';
    }
}

// Filter deleted_at IS NULL agar data yang di sampah tidak muncul
$sql = "SELECT * FROM services WHERE deleted_at IS NULL";
$params = [];
$types = '';

if ($keyword !== '') {
    $sql .= " AND (no_nota LIKE ? OR nama_pelanggan LIKE ? OR no_wa LIKE ? OR jenis_barang LIKE ? OR merk_model LIKE ?)";
    $like = '%' . addcslashes($keyword, '\\%_') . '%';
    array_push($params, $like, $like, $like, $like, $like);
    $types .= 'sssss';
}

if ($status_filter !== '') {
    $sql .= " AND status = ?";
    array_push($params, $status_filter);
    $types .= 's';
}

if ($bulan_filter !== '') {
    $sql .= " AND MONTH(tanggal_masuk) = ?";
    array_push($params, $bulan_filter);
    $types .= 's';
}

if ($tahun_filter !== '') {
    $sql .= " AND YEAR(tanggal_masuk) = ?";
    array_push($params, $tahun_filter);
    $types .= 's';
}

if ($tgl_ambil !== '') {
    $sql .= " AND DATE(tgl_bayar) = ?";
    array_push($params, $tgl_ambil);
    $types .= 's';
}

$sql .= " ORDER BY id_services DESC";

$stmt = $koneksi->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Simpan semua data ke array untuk kalkulasi stat & tabel
$rows = $result->fetch_all(MYSQLI_ASSOC);

// ==========================================
// RINGKASAN
// ==========================================
function hitung_angka(mysqli $k, string $sql): int
{
    try {
        return (int) $k->query($sql)->fetch_row()[0];
    } catch (Throwable $e) {
        return 0; // mis. tabel pengajuan belum dibuat (migrasi belum dijalankan)
    }
}

$total_unit = count($rows);
$total_pendapatan = 0;
foreach ($rows as $r) {
    if (in_array(strtolower(trim($r['status'])), ['selesai', 'sudah diambil'], true)) {
        $total_pendapatan += (float) ($r['biaya'] ?? 0) + (float) ($r['biaya_sparepart'] ?? 0);
    }
}

$pengajuan_baru      = hitung_angka($koneksi, "SELECT COUNT(*) FROM service_requests WHERE status = 'pending'");
$pengajuan_hari_ini  = hitung_angka($koneksi, "SELECT COUNT(*) FROM service_requests WHERE status = 'pending' AND DATE(created_at) = CURDATE()");
$sedang_dikerjakan   = hitung_angka($koneksi, "SELECT COUNT(*) FROM services WHERE deleted_at IS NULL AND status IN ('Proses','Menunggu Sparepart')");
$menunggu_sparepart  = hitung_angka($koneksi, "SELECT COUNT(*) FROM services WHERE deleted_at IS NULL AND status = 'Menunggu Sparepart'");
$selesai_hari_ini    = hitung_angka($koneksi, "SELECT COUNT(*) FROM services WHERE deleted_at IS NULL AND status IN ('Selesai','Sudah Diambil') AND DATE(updated_at) = CURDATE()");
$siap_diambil        = hitung_angka($koneksi, "SELECT COUNT(*) FROM services WHERE deleted_at IS NULL AND status = 'Selesai'");
$total_sampah        = hitung_angka($koneksi, "SELECT COUNT(*) FROM services WHERE deleted_at IS NOT NULL");

require_once 'includes/etalase.php';
$stok_total = 0;
$stok_baru = 0;
$pesanan_etalase_baru = 0;
try {
    etalase_pastikan_tabel($koneksi);
    $stok_total = hitung_angka($koneksi, "SELECT COUNT(*) FROM products WHERE aktif = 1");
    $stok_baru = hitung_angka($koneksi, "SELECT COUNT(*) FROM products WHERE aktif = 1 AND kondisi = 'Baru'");
    $pesanan_etalase_baru = hitung_angka($koneksi, "SELECT COUNT(*) FROM product_orders WHERE status = 'baru'");
} catch (Throwable $e) {
    error_log('[rabbani] stok etalase dashboard gagal: ' . $e->getMessage());
}

$hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$bulan_nama = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$tanggal_hari_ini = $hari[(int) date('w')] . ', ' . date('d') . ' ' . $bulan_nama[(int) date('n')] . ' ' . date('Y');

// Tautan chip status: mempertahankan pencarian & filter lain
$url_filter = function (array $timpa) use ($keyword, $status_filter, $bulan_filter, $tahun_filter, $tgl_ambil) {
    $q = array_merge(['q' => $keyword, 'status' => $status_filter, 'bulan' => $bulan_filter, 'tahun' => $tahun_filter, 'tgl_ambil' => $tgl_ambil], $timpa);
    return 'index.php?' . http_build_query(array_filter($q, function ($v) { return $v !== ''; }));
};
$filter_aktif = $keyword !== '' || $status_filter !== '' || $bulan_filter !== '' || $tahun_filter !== date('Y') || $tgl_ambil !== '';

$judul_halaman = 'Dashboard';
require 'includes/header.php';
?>

<style>
    .idx-page .idx-search { width: 340px; max-width: 100%; }
    .idx-page .idx-search input { width: 100%; min-width: 0; }
    .idx-page .idx-kpi { border-top: 3px solid var(--idx-aksen); border-radius: 12px; box-shadow: 0 1px 3px rgba(15, 23, 42, .07); }
    .idx-page .idx-biru { --idx-aksen: #3b82f6; }
    .idx-page .idx-amber { --idx-aksen: #d97706; }
    .idx-page .idx-hijau { --idx-aksen: #0d9488; }
    .idx-page .idx-ungu { --idx-aksen: #8b5cf6; }
    .idx-page .idx-scroll { overflow-x: auto; }
    .idx-page .idx-table { width: 100%; min-width: 860px; margin: 0; border-collapse: collapse; }
    .idx-page .idx-table thead th { background: var(--surface-muted, #f8fafc); }
    .idx-page .idx-table tbody tr:hover td { background: rgba(100, 116, 139, .07); }
    .idx-page .idx-table td { vertical-align: top; }
    .idx-page .idx-biaya { white-space: nowrap; font-variant-numeric: tabular-nums; }
    .idx-page .idx-aksi { display: flex; justify-content: flex-end; align-items: flex-start; gap: 6px; white-space: nowrap; }
    .idx-page .idx-btn { display: inline-flex; justify-content: center; align-items: center; min-height: 34px; box-sizing: border-box; padding: 6px 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: var(--surface); color: var(--text-primary); font-size: .8rem; font-weight: 600; text-decoration: none; cursor: pointer; }
    .idx-page .idx-btn:hover { background: var(--surface-muted); }
    .idx-page .idx-btn-utama, .idx-page .idx-btn-utama:hover { background: var(--brand-red); border-color: var(--brand-red); color: #fff; }
    .idx-page .idx-btn-utama:hover { filter: brightness(.92); }
    .idx-page .idx-btn:focus-visible, .idx-page .idx-item:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
    .idx-page .idx-menu summary { list-style: none; min-width: 34px; font-size: 1.1rem; }
    .idx-page .idx-menu summary::-webkit-details-marker { display: none; }
    .idx-page .idx-menu-isi { min-width: 140px; margin-top: 4px; padding: 5px; background: var(--surface); border: 1px solid var(--border); border-radius: 10px; box-shadow: 0 8px 24px rgba(15, 23, 42, .16); text-align: left; }
    .idx-page .idx-item { display: block; padding: 8px 12px; border-radius: 6px; color: var(--text-primary); font-size: .84rem; text-decoration: none; }
    .idx-page .idx-item:hover { background: var(--surface-muted); }
    .idx-page .idx-item-bahaya { color: #b91c1c; }
    @media (max-width: 700px) {
        .idx-page .idx-search { width: 100%; }
    }
</style>

<div class="idx-page">
<form method="GET" id="form-filter">
    <input type="hidden" name="status" value="<?php echo htmlspecialchars($status_filter); ?>">

    <div class="topbar">
        <div>
            <h1>Ringkasan Operasional Servis</h1>
            <p><?php echo htmlspecialchars($tanggal_hari_ini); ?></p>
        </div>
        <div class="topbar-actions">
            <div class="search-box idx-search">
                <?php echo ikon('search', 18); ?>
                <input type="text" name="q" value="<?php echo htmlspecialchars($keyword); ?>" placeholder="Cari nota, nama, atau WA..." aria-label="Cari nota">
            </div>
            <a href="tambah.php" class="btn btn-primary">+ Terima Unit Baru</a>
        </div>
    </div>

    <?php if (!empty($_SESSION['flash_ok'])): ?>
        <div class="alert alert-ok" role="status"><?php echo htmlspecialchars($_SESSION['flash_ok']); ?></div>
        <?php unset($_SESSION['flash_ok']); ?>
    <?php endif; ?>

    <div class="stat-grid">
        <div class="dashboard-card stat-tile idx-kpi idx-biru">
            <div class="stat-label">Pengajuan Baru <span class="stat-ico"><?php echo ikon('inbox', 18); ?></span></div>
            <div class="stat-num"><?php echo $pengajuan_baru; ?></div>
            <div class="stat-sub">+<?php echo $pengajuan_hari_ini; ?> pengajuan online hari ini</div>
        </div>
        <div class="dashboard-card stat-tile idx-kpi idx-amber">
            <div class="stat-label">Sedang Dikerjakan <span class="stat-ico"><?php echo ikon('clock', 18); ?></span></div>
            <div class="stat-num"><?php echo $sedang_dikerjakan; ?></div>
            <div class="stat-sub"><?php echo $menunggu_sparepart; ?> unit menunggu sparepart</div>
        </div>
        <div class="dashboard-card stat-tile ok idx-kpi idx-hijau">
            <div class="stat-label">Selesai Hari Ini <span class="stat-ico"><?php echo ikon('check-circle', 18); ?></span></div>
            <div class="stat-num"><?php echo $selesai_hari_ini; ?></div>
            <div class="stat-sub"><?php echo $siap_diambil; ?> siap diambil pelanggan</div>
        </div>
        <div class="dashboard-card stat-tile warn idx-kpi idx-ungu">
            <div class="stat-label">Stok Etalase <span class="stat-ico"><?php echo ikon('laptop', 18); ?></span></div>
            <div class="stat-num"><?php echo $stok_total; ?></div>
            <div class="stat-sub" style="color:var(--warn);"><?php echo $stok_baru; ?> baru &bull; <?php echo $stok_total - $stok_baru; ?> second &bull; <a href="kelola_pesanan.php" style="color:inherit;"><?php echo $pesanan_etalase_baru; ?> pesanan baru</a></div>
        </div>
    </div>

    <div class="section-bar">
        <div>
            <h2>Daftar Nota Service</h2>
            <p>
                <?php echo $total_unit; ?> nota
                &bull; Pendapatan (selesai/diambil) Rp <?php echo number_format($total_pendapatan, 0, ',', '.'); ?>
                <?php if ($total_sampah > 0): ?>&bull; <a href="sampah.php"><?php echo $total_sampah; ?> di tempat sampah</a><?php endif; ?>
            </p>
        </div>
        <div class="chips">
            <a class="chip<?php echo $status_filter === '' ? ' active' : ''; ?>" href="<?php echo htmlspecialchars($url_filter(['status' => ''])); ?>">Semua<?php echo $status_filter === '' ? ' (' . $total_unit . ')' : ''; ?></a>
            <?php foreach ($OPSI_STATUS as $st): ?>
                <a class="chip<?php echo $status_filter === $st ? ' active' : ''; ?>" href="<?php echo htmlspecialchars($url_filter(['status' => $st])); ?>"><?php echo htmlspecialchars($st); ?><?php echo $status_filter === $st ? ' (' . $total_unit . ')' : ''; ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <details class="filter-panel" <?php echo ($bulan_filter !== '' || $tgl_ambil !== '' || $tahun_filter !== date('Y')) ? 'open' : ''; ?>>
        <summary>Filter lanjutan (bulan, tahun, tanggal bayar)</summary>
        <div class="filter-grid dashboard-card">
            <select name="bulan" class="form-control-custom" aria-label="Bulan">
                <option value="">Semua Bulan</option>
                <?php for ($b = 1; $b <= 12; $b++): ?>
                    <option value="<?php echo $b; ?>" <?php echo $bulan_filter === (string) $b ? 'selected' : ''; ?>><?php echo $bulan_nama[$b]; ?></option>
                <?php endfor; ?>
            </select>
            <select name="tahun" class="form-control-custom" aria-label="Tahun">
                <option value="">Semua Tahun</option>
                <?php for ($y = (int) date('Y'); $y >= (int) date('Y') - 4; $y--): ?>
                    <option value="<?php echo $y; ?>" <?php echo $tahun_filter === (string) $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                <?php endfor; ?>
            </select>
            <input type="date" name="tgl_ambil" value="<?php echo htmlspecialchars($tgl_ambil); ?>" class="form-control-custom" aria-label="Tanggal bayar">
            <div style="display:flex;gap:8px;">
                <button type="submit" class="btn btn-primary">Terapkan</button>
                <?php if ($filter_aktif): ?><a href="index.php" class="btn btn-secondary">Reset</a><?php endif; ?>
            </div>
        </div>
    </details>
</form>

<div class="table-card">
    <div class="idx-scroll">
    <table class="data-table idx-table">
        <thead>
            <tr>
                <th>No. Nota</th>
                <th>Pelanggan</th>
                <th>Perangkat &amp; Keluhan</th>
                <th>Status</th>
                <th>Biaya</th>
                <th style="text-align:right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($total_unit > 0): ?>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $jasa = (float) ($row['biaya'] ?? 0);
                    $sparepart = (float) ($row['biaya_sparepart'] ?? 0);
                    $total_biaya = $jasa + $sparepart;
                    $keterangan_tampil = trim(preg_replace('/\s*\|?\s*Catatan:\s*$/i', '', (string) ($row['keterangan'] ?? '')));
                    ?>
                    <tr class="clickable-row" onclick="window.location='detail.php?id=<?php echo (int) $row['id_services']; ?>'">
                        <td>
                            <span class="code"><?php echo htmlspecialchars($row['no_nota']); ?></span>
                            <span class="cell-sub"><?php echo date('d/m/Y', strtotime($row['tanggal_masuk'])); ?></span>
                        </td>
                        <td>
                            <strong><?php echo htmlspecialchars($row['nama_pelanggan']); ?></strong>
                            <span class="cell-sub"><?php echo htmlspecialchars($row['no_wa']); ?></span>
                        </td>
                        <td>
                            <strong><?php echo htmlspecialchars($row['jenis_barang']); ?></strong>
                            <?php if (!empty($row['merk_model'])): ?> &middot; <?php echo htmlspecialchars($row['merk_model']); ?><?php endif; ?>
                            <?php if ($keterangan_tampil !== ''): ?>
                                <span class="cell-sub"><?php echo htmlspecialchars($keterangan_tampil); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-<?php echo strtolower(str_replace(' ', '-', $row['status'])); ?>"><?php echo htmlspecialchars($row['status']); ?></span>
                            <?php if (!empty($row['tgl_bayar'])): ?>
                                <span class="cell-sub">Bayar: <?php echo date('d/m/Y', strtotime($row['tgl_bayar'])); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="idx-biaya">
                            <?php if ($row['status'] === 'Batal'): ?>
                                <span class="muted">&mdash;</span>
                            <?php elseif ($total_biaya == 0): ?>
                                <span class="muted"><?php echo in_array($row['status'], ['Diterima', 'Proses', 'Menunggu Sparepart'], true) ? 'Menunggu cek' : 'Gratis'; ?></span>
                            <?php else: ?>
                                <strong>Rp <?php echo number_format($total_biaya, 0, ',', '.'); ?></strong>
                                <?php if ($sparepart > 0): ?>
                                    <span class="cell-sub">Jasa Rp <?php echo number_format($jasa, 0, ',', '.'); ?> + Sparepart Rp <?php echo number_format($sparepart, 0, ',', '.'); ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td onclick="event.stopPropagation()">
                            <div class="idx-aksi">
                                <a href="detail.php?id=<?php echo (int) $row['id_services']; ?>" class="idx-btn idx-btn-utama">Detail</a>
                                <a href="ubah_status.php?id=<?php echo (int) $row['id_services']; ?>" class="idx-btn" title="Update cepat: status, biaya, catatan pelanggan">Update Status</a>
                                <details class="idx-menu">
                                    <summary class="idx-btn" aria-label="Aksi lain untuk nota <?php echo htmlspecialchars($row['no_nota']); ?>">&#8942;</summary>
                                    <div class="idx-menu-isi">
                                        <a href="cetak.php?id=<?php echo (int) $row['id_services']; ?>" target="_blank" class="idx-item" title="Cetak nota service">Nota</a>
                                        <a href="cetak_faktur.php?id=<?php echo (int) $row['id_services']; ?>" target="_blank" class="idx-item" title="Cetak faktur pembayaran">Faktur</a>
                                        <a href="hapus.php?id=<?php echo (int) $row['id_services']; ?>" class="idx-item idx-item-bahaya" title="Arsipkan ke tempat sampah">Arsip</a>
                                    </div>
                                </details>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="6" style="text-align:center;padding:36px;" class="muted">Tidak ada data service ditemukan.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<script>
(function () {
    // Menu dibuat melayang (fixed) agar tidak terpotong oleh area gulir tabel
    var menus = document.querySelectorAll('.idx-menu');
    function tutup(kecuali) {
        menus.forEach(function (m) { if (m !== kecuali) m.open = false; });
    }
    menus.forEach(function (menu) {
        menu.addEventListener('toggle', function () {
            if (!menu.open) return;
            tutup(menu);
            var isi = menu.querySelector('.idx-menu-isi');
            var tombol = menu.querySelector('summary').getBoundingClientRect();
            isi.style.position = 'fixed';
            isi.style.zIndex = '1000';
            isi.style.marginTop = '0';
            isi.style.left = Math.max(8, tombol.right - isi.offsetWidth) + 'px';
            var bawah = tombol.bottom + 4;
            isi.style.top = (bawah + isi.offsetHeight > window.innerHeight ? tombol.top - isi.offsetHeight - 4 : bawah) + 'px';
        });
    });
    document.addEventListener('click', function (e) {
        tutup(e.target.closest('.idx-menu'));
    }, true);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') tutup(null);
    });
    window.addEventListener('scroll', function () { tutup(null); }, true);
    window.addEventListener('resize', function () { tutup(null); });
}());
</script>

<?php require 'includes/footer.php'; ?>
