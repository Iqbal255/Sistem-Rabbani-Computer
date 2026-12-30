<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/etalase.php';
require_once 'includes/ikon.php';

// Laporan gabungan. Pendapatan dihitung SAAT BARANG SUDAH DIAMBIL:
//  - Servis : nota berstatus "Sudah Diambil", tanggal = tanggal bayar/ambil (cadangan: tanggal update terakhir)
//  - Etalase: pesanan berstatus "Terjual / diambil", tanggal = saat ditandai terjual
// Nota yang diarsipkan (Tempat Sampah) tidak dihitung.

$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$rp = function ($v) { return 'Rp ' . number_format((float) $v, 0, ',', '.'); };
$tgl = function ($d) { return $d ? date('d/m/Y', strtotime((string) $d)) : '-'; };
$tanggalValid = function ($d) {
    $x = DateTime::createFromFormat('!Y-m-d', (string) $d);
    return $x !== false && $x->format('Y-m-d') === $d;
};

// ---- Periode ----
$awalBulan = date('Y-m-01');
$akhirBulan = date('Y-m-t');
$dari = isset($_GET['dari']) && is_string($_GET['dari']) ? trim($_GET['dari']) : $awalBulan;
$sampai = isset($_GET['sampai']) && is_string($_GET['sampai']) ? trim($_GET['sampai']) : $akhirBulan;
$galat = '';

if (!$tanggalValid($dari) || !$tanggalValid($sampai)) {
    $galat = 'Tanggal tidak valid. Ditampilkan periode bulan ini.';
    $dari = $awalBulan;
    $sampai = $akhirBulan;
} elseif ($dari > $sampai) {
    $galat = 'Tanggal awal tidak boleh setelah tanggal akhir. Ditampilkan periode bulan ini.';
    $dari = $awalBulan;
    $sampai = $akhirBulan;
} elseif ((strtotime($sampai) - strtotime($dari)) / 86400 > 400) {
    $galat = 'Rentang periode maksimal 400 hari. Ditampilkan periode bulan ini.';
    $dari = $awalBulan;
    $sampai = $akhirBulan;
}

$bulanLalu = strtotime('first day of last month');
$preset = [
    'Hari ini'        => [date('Y-m-d'), date('Y-m-d')],
    '7 hari terakhir' => [date('Y-m-d', strtotime('-6 days')), date('Y-m-d')],
    'Bulan ini'       => [$awalBulan, $akhirBulan],
    'Bulan lalu'      => [date('Y-m-01', $bulanLalu), date('Y-m-t', $bulanLalu)],
    'Tahun ini'       => [date('Y-01-01'), date('Y-12-31')],
];

// ---- Data ----
$servis = [];
$etalase = [];
$info = ['siap_n' => 0, 'siap_rp' => 0.0, 'masuk_n' => 0];
$galatEtalase = '';

try {
    $s = $koneksi->prepare(
        "SELECT id_services, no_nota, nama_pelanggan, jenis_barang, merk_model, biaya, COALESCE(biaya_sparepart, 0) AS biaya_sparepart, keterangan_sparepart,
                (COALESCE(biaya, 0) + COALESCE(biaya_sparepart, 0)) AS total_biaya, COALESCE(tgl_bayar, DATE(updated_at)) AS tgl_ambil
         FROM services
         WHERE deleted_at IS NULL AND status = 'Sudah Diambil' AND COALESCE(tgl_bayar, DATE(updated_at)) BETWEEN ? AND ?
         ORDER BY tgl_ambil ASC, id_services ASC"
    );
    $s->bind_param('ss', $dari, $sampai);
    $s->execute();
    $servis = $s->get_result()->fetch_all(MYSQLI_ASSOC);

    $siap = $koneksi->query("SELECT COUNT(*) AS n, COALESCE(SUM(COALESCE(biaya, 0) + COALESCE(biaya_sparepart, 0)), 0) AS total FROM services WHERE deleted_at IS NULL AND status = 'Selesai'")->fetch_assoc();
    $info['siap_n'] = (int) $siap['n'];
    $info['siap_rp'] = (float) $siap['total'];

    $m = $koneksi->prepare("SELECT COUNT(*) AS n FROM services WHERE deleted_at IS NULL AND tanggal_masuk BETWEEN ? AND ?");
    $m->bind_param('ss', $dari, $sampai);
    $m->execute();
    $info['masuk_n'] = (int) $m->get_result()->fetch_assoc()['n'];
} catch (Throwable $e) {
    error_log('[rabbani] laporan servis gagal: ' . $e->getMessage());
    $galat = $galat !== '' ? $galat : 'Data servis tidak dapat dimuat.';
}

try {
    etalase_pastikan_tabel($koneksi);
    $p = $koneksi->prepare(
        "SELECT id_product_orders, order_code, product_nama, product_harga, nama, DATE(terjual_at) AS tgl
         FROM product_orders
         WHERE status = 'terjual' AND terjual_at IS NOT NULL AND DATE(terjual_at) BETWEEN ? AND ?
         ORDER BY terjual_at ASC, id_product_orders ASC"
    );
    $p->bind_param('ss', $dari, $sampai);
    $p->execute();
    $etalase = $p->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    error_log('[rabbani] laporan etalase gagal: ' . $e->getMessage());
    $galatEtalase = 'Data penjualan etalase tidak dapat dimuat.';
}

$totalServis = 0.0;
foreach ($servis as $r) { $totalServis += (float) $r['total_biaya']; }
$totalEtalase = 0.0;
foreach ($etalase as $r) { $totalEtalase += (float) $r['product_harga']; }
$totalSemua = $totalServis + $totalEtalase;

// Rekap per hari (gabungan)
$harian = [];
$baris = function () { return ['sn' => 0, 'srp' => 0.0, 'en' => 0, 'erp' => 0.0]; };
foreach ($servis as $r) {
    $k = (string) $r['tgl_ambil'];
    $harian[$k] = $harian[$k] ?? $baris();
    $harian[$k]['sn']++;
    $harian[$k]['srp'] += (float) $r['total_biaya'];
}
foreach ($etalase as $r) {
    $k = (string) $r['tgl'];
    $harian[$k] = $harian[$k] ?? $baris();
    $harian[$k]['en']++;
    $harian[$k]['erp'] += (float) $r['product_harga'];
}
ksort($harian);

// ---- Unduh CSV (Excel) ----
if (($_GET['format'] ?? '') === 'csv') {
    $aman = function ($v) {
        $v = (string) $v;
        return ($v !== '' && strpos('=+-@', $v[0]) !== false) ? "'" . $v : $v; // cegah rumus berbahaya di Excel
    };
    $angka = function ($v) { return number_format((float) $v, 2, ',', ''); };

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="laporan_' . $dari . '_sd_' . $sampai . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Jenis', 'Tanggal diambil', 'Kode', 'Pelanggan', 'Keterangan', 'Jumlah (Rp)'], ';');
    foreach ($servis as $r) {
        fputcsv($out, ['Servis', $r['tgl_ambil'], $aman($r['no_nota']), $aman($r['nama_pelanggan']), $aman(trim($r['jenis_barang'] . ' ' . ($r['merk_model'] ?? ''))), $angka($r['total_biaya'])], ';');
    }
    foreach ($etalase as $r) {
        fputcsv($out, ['Etalase', $r['tgl'], $aman($r['order_code']), $aman($r['nama']), $aman($r['product_nama']), $angka($r['product_harga'])], ';');
    }
    fputcsv($out, ['', '', '', '', 'TOTAL SERVIS', $angka($totalServis)], ';');
    fputcsv($out, ['', '', '', '', 'TOTAL ETALASE', $angka($totalEtalase)], ';');
    fputcsv($out, ['', '', '', '', 'TOTAL PENDAPATAN', $angka($totalSemua)], ';');
    fclose($out);
    exit;
}

$pencetak = $_SESSION['user_nama'] ?? $_SESSION['username'] ?? 'Admin';
$queryCsv = http_build_query(['dari' => $dari, 'sampai' => $sampai, 'format' => 'csv']);
$judul_halaman = 'Laporan';
require 'includes/header.php';
?>
<style>
    .lap-kop, .lap-ttd { display: none; }
    .lap-wrap .lap-filter { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 18px; padding: 12px 16px; margin-bottom: 18px; }
    .lap-wrap .lap-filter form { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 0; }
    .lap-wrap .lap-field { display: flex; align-items: center; gap: 6px; font-size: .8rem; font-weight: 600; }
    .lap-wrap .lap-field input { padding: 7px 10px; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); font: inherit; font-weight: 400; }
    .lap-wrap .lap-preset { display: flex; flex-wrap: wrap; gap: 6px; padding-left: 18px; border-left: 1px solid var(--border); }
    .lap-wrap .lap-sum { display: grid; grid-template-columns: 1.35fr repeat(3, minmax(0, 1fr)); gap: 14px; margin-bottom: 16px; }
    .lap-wrap .lap-kpi { padding: 18px 20px; background: var(--surface); border: 1px solid var(--border); border-top: 3px solid var(--lap-aksen, #94a3b8); border-radius: 12px; box-shadow: 0 1px 3px rgba(15, 23, 42, .07); }
    .lap-wrap .lap-kpi small { display: block; font-size: .8rem; font-weight: 600; color: var(--text-secondary); }
    .lap-wrap .lap-kpi strong { display: block; margin: 6px 0 2px; font-size: 1.35rem; line-height: 1.25; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
    .lap-wrap .lap-kpi span { font-size: .78rem; color: var(--text-secondary); }
    .lap-wrap .lap-kpi-total { --lap-aksen: var(--brand, #2563eb); border-left: 5px solid var(--lap-aksen); background: var(--brand-soft, #eff6ff); box-shadow: 0 6px 18px rgba(15, 23, 42, .10); }
    .lap-wrap .lap-kpi-total strong { font-size: 1.8rem; }
    .lap-wrap .lap-kpi-servis { --lap-aksen: #0d9488; }
    .lap-wrap .lap-kpi-etalase { --lap-aksen: #d97706; }
    .lap-wrap .lap-info { margin: 0 0 22px; padding: 11px 16px; border-left: 3px solid #3b82f6; border-radius: 0 8px 8px 0; background: rgba(59, 130, 246, .08); font-size: .84rem; line-height: 1.6; color: var(--text-secondary); }
    .lap-wrap .lap-card { margin-bottom: 20px; background: var(--surface); border: 1px solid var(--border); border-radius: 12px; box-shadow: 0 1px 3px rgba(15, 23, 42, .07); overflow: hidden; }
    .lap-wrap .lap-card-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; padding: 14px 18px; border-bottom: 1px solid var(--border); }
    .lap-wrap .lap-card-head h2 { margin: 0; font-size: 1.02rem; }
    .lap-wrap .lap-badge { padding: 3px 10px; border: 1px solid var(--border); border-radius: 999px; font-size: .75rem; font-weight: 600; color: var(--text-secondary); }
    .lap-wrap .lap-scroll { overflow-x: auto; }
    .lap-wrap .lap-table { width: 100%; min-width: 640px; margin: 0; border-collapse: collapse; }
    .lap-wrap .lap-table th, .lap-wrap .lap-table td { padding: 11px 18px; border-bottom: 1px solid var(--border); }
    .lap-wrap .lap-table thead th { background: var(--surface-muted, #f8fafc); text-align: left; }
    .lap-wrap .lap-table tbody tr:hover td { background: rgba(100, 116, 139, .07); }
    .lap-wrap .lap-table tfoot td { background: var(--surface-muted, #f1f5f9); border-top: 2px solid #64748b; border-bottom: 0; font-weight: 800; }
    .lap-wrap .lap-table .lap-num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .lap-wrap .lap-table .lap-kosong { text-align: center; padding: 30px; }
    @media (max-width: 1000px) {
        .lap-wrap .lap-sum { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .lap-wrap .lap-preset { padding-left: 0; border-left: 0; }
    }
    @media (max-width: 520px) {
        .lap-wrap .lap-sum { grid-template-columns: 1fr; }
        .lap-wrap .lap-field { width: 100%; justify-content: space-between; }
    }
    @media print {
        @page { size: A4; margin: 14mm; }
        body { background: #fff !important; }
        .sidebar, footer, .footer, .lap-noprint, .lap-wrap .lap-filter { display: none !important; }
        .app-shell { display: block !important; }
        .app-content { padding: 0 !important; }
        .lap-kop { display: block; text-align: center; border-bottom: 2px solid #000; padding-bottom: 8px; margin-bottom: 14px; }
        .lap-kop strong { font-size: 15pt; display: block; }
        .lap-kop span { display: block; font-size: 9.5pt; }
        .lap-wrap .lap-sum { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
        .lap-wrap .lap-kpi { padding: 8px 10px; box-shadow: none; }
        .lap-wrap .lap-kpi strong { font-size: 11.5pt; }
        .lap-wrap .lap-card { box-shadow: none; border-color: #999; overflow: visible; }
        .lap-wrap .lap-scroll { overflow: visible; }
        .lap-wrap .lap-table { min-width: 0; font-size: 9pt; }
        .lap-wrap .lap-table th, .lap-wrap .lap-table td { padding: 5px 7px; }
        .lap-wrap .lap-table .lap-num { white-space: normal; }
        .lap-wrap .lap-table tbody tr, .lap-wrap .lap-table tfoot { break-inside: avoid; }
        .lap-wrap .lap-table tfoot { display: table-row-group; }
        .lap-wrap .lap-card-head { break-after: avoid; }
        .lap-wrap .lap-kpi, .lap-wrap .lap-table th, .lap-wrap .lap-table tfoot td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .lap-ttd { display: flex; justify-content: space-between; margin-top: 46px; padding: 0 30px; font-size: 10.5pt; }
        .lap-ttd div { text-align: center; min-width: 190px; }
        .lap-ttd .lap-garis { margin-top: 62px; border-top: 1px solid #000; padding-top: 4px; }
    }
</style>
<div class="lap-wrap">
    <div class="lap-kop">
        <strong><?php echo $h(NAMA_TOKO); ?></strong>
        <span><?php echo $h(ALAMAT_TOKO); ?></span>
        <strong style="margin-top:8px;">LAPORAN PENJUALAN &amp; SERVIS</strong>
        <span>Periode: <?php echo $h($tgl($dari)); ?> s.d. <?php echo $h($tgl($sampai)); ?> &bull; Dicetak: <?php echo $h(date('d/m/Y H:i')); ?> oleh <?php echo $h($pencetak); ?></span>
    </div>

    <div class="topbar lap-noprint">
        <div>
            <h1>Laporan Penjualan &amp; Servis</h1>
            <p>Pendapatan dihitung saat barang sudah diambil. Periode <?php echo $h($tgl($dari)); ?> s.d. <?php echo $h($tgl($sampai)); ?>.</p>
        </div>
        <div class="topbar-actions">
            <a class="btn btn-secondary" href="laporan.php?<?php echo $h($queryCsv); ?>">Unduh Excel (CSV)</a>
            <button type="button" class="btn btn-primary" onclick="window.print()"><?php echo ikon('printer', 16); ?> Cetak Laporan</button>
        </div>
    </div>

    <?php if ($galat !== ''): ?><div class="alert alert-error lap-noprint" role="alert"><?php echo $h($galat); ?></div><?php endif; ?>
    <?php if ($galatEtalase !== ''): ?><div class="alert alert-warn lap-noprint" role="alert"><?php echo $h($galatEtalase); ?> Bagian penjualan etalase dikosongkan.</div><?php endif; ?>

    <div class="dashboard-card lap-filter lap-noprint">
        <form method="GET" action="laporan.php">
            <label class="lap-field" for="dari">Dari <input type="date" id="dari" name="dari" value="<?php echo $h($dari); ?>" required></label>
            <label class="lap-field" for="sampai">Sampai <input type="date" id="sampai" name="sampai" value="<?php echo $h($sampai); ?>" required></label>
            <button type="submit" class="btn btn-primary">Tampilkan</button>
        </form>
        <div class="lap-preset">
            <?php foreach ($preset as $label => $rentang): ?>
                <a class="chip<?php echo ($dari === $rentang[0] && $sampai === $rentang[1]) ? ' active' : ''; ?>" href="laporan.php?<?php echo $h(http_build_query(['dari' => $rentang[0], 'sampai' => $rentang[1]])); ?>"><?php echo $h($label); ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="lap-sum">
        <div class="lap-kpi lap-kpi-total"><small>Total pendapatan</small><strong><?php echo $h($rp($totalSemua)); ?></strong><span>Servis + etalase</span></div>
        <div class="lap-kpi lap-kpi-servis"><small>Pendapatan servis</small><strong><?php echo $h($rp($totalServis)); ?></strong><span><?php echo count($servis); ?> nota diambil</span></div>
        <div class="lap-kpi lap-kpi-etalase"><small>Penjualan etalase</small><strong><?php echo $h($rp($totalEtalase)); ?></strong><span><?php echo count($etalase); ?> unit terjual</span></div>
        <div class="lap-kpi"><small>Nota masuk periode ini</small><strong><?php echo (int) $info['masuk_n']; ?></strong><span>unit diterima untuk servis</span></div>
    </div>
    <p class="lap-info">
        Dihitung saat barang <strong>sudah diambil</strong>: servis berstatus <em>Sudah Diambil</em> (menurut tanggal bayar/ambil) dan pesanan etalase berstatus <em>Terjual / diambil</em>. Nota yang diarsipkan tidak dihitung.
        <?php if ($info['siap_n'] > 0): ?>
            Saat ini ada <strong><?php echo (int) $info['siap_n']; ?> nota selesai</strong> senilai <?php echo $h($rp($info['siap_rp'])); ?> yang belum diambil, sehingga belum masuk pendapatan.
        <?php endif; ?>
    </p>

    <section class="lap-card">
        <header class="lap-card-head"><h2>Rekap per Hari</h2><span class="lap-badge"><?php echo count($harian); ?> hari</span></header>
        <div class="lap-scroll">
        <table class="data-table lap-table">
            <thead><tr><th>Tanggal</th><th class="lap-num">Servis (nota)</th><th class="lap-num">Pendapatan servis</th><th class="lap-num">Etalase (unit)</th><th class="lap-num">Penjualan etalase</th><th class="lap-num">Total harian</th></tr></thead>
            <tbody>
            <?php if (empty($harian)): ?>
                <tr><td colspan="6" class="muted lap-kosong">Belum ada pendapatan pada periode ini.</td></tr>
            <?php else: foreach ($harian as $tanggal => $v): ?>
                <tr>
                    <td><?php echo $h($tgl($tanggal)); ?></td>
                    <td class="lap-num"><?php echo (int) $v['sn']; ?></td>
                    <td class="lap-num"><?php echo $h($rp($v['srp'])); ?></td>
                    <td class="lap-num"><?php echo (int) $v['en']; ?></td>
                    <td class="lap-num"><?php echo $h($rp($v['erp'])); ?></td>
                    <td class="lap-num"><strong><?php echo $h($rp($v['srp'] + $v['erp'])); ?></strong></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
            <?php if (!empty($harian)): ?>
            <tfoot><tr>
                <td>Total</td><td class="lap-num"><?php echo count($servis); ?></td><td class="lap-num"><?php echo $h($rp($totalServis)); ?></td>
                <td class="lap-num"><?php echo count($etalase); ?></td><td class="lap-num"><?php echo $h($rp($totalEtalase)); ?></td><td class="lap-num"><?php echo $h($rp($totalSemua)); ?></td>
            </tr></tfoot>
            <?php endif; ?>
        </table>
        </div>
    </section>

    <section class="lap-card">
        <header class="lap-card-head"><h2>Rincian Servis (Sudah Diambil)</h2><span class="lap-badge"><?php echo count($servis); ?> nota</span></header>
        <div class="lap-scroll">
        <table class="data-table lap-table">
            <thead><tr><th>Tgl. Diambil</th><th>No. Nota</th><th>Pelanggan</th><th>Perangkat</th><th class="lap-num">Total Biaya</th></tr></thead>
            <tbody>
            <?php if (empty($servis)): ?>
                <tr><td colspan="5" class="muted lap-kosong">Tidak ada servis yang diambil pada periode ini.</td></tr>
            <?php else: foreach ($servis as $r): ?>
                <tr>
                    <td><?php echo $h($tgl($r['tgl_ambil'])); ?></td>
                    <td><span class="code"><?php echo $h($r['no_nota']); ?></span></td>
                    <td><?php echo $h($r['nama_pelanggan']); ?></td>
                    <td><?php echo $h(trim($r['jenis_barang'] . ' ' . ($r['merk_model'] ?? ''))); ?></td>
                    <td class="lap-num">
                        <?php echo $h($rp($r['total_biaya'])); ?>
                        <?php if ((float) $r['biaya_sparepart'] > 0): ?>
                            <span class="cell-sub">Jasa <?php echo $h($rp($r['biaya'])); ?> + Sparepart <?php echo $h($rp($r['biaya_sparepart'])); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
            <?php if (!empty($servis)): ?>
            <tfoot><tr><td colspan="4">Subtotal servis (<?php echo count($servis); ?> nota)</td><td class="lap-num"><?php echo $h($rp($totalServis)); ?></td></tr></tfoot>
            <?php endif; ?>
        </table>
        </div>
    </section>

    <section class="lap-card">
        <header class="lap-card-head"><h2>Rincian Penjualan Etalase (Terjual / Diambil)</h2><span class="lap-badge"><?php echo count($etalase); ?> unit</span></header>
        <div class="lap-scroll">
        <table class="data-table lap-table">
            <thead><tr><th>Tgl. Terjual</th><th>Kode Pesanan</th><th>Produk</th><th>Pembeli</th><th class="lap-num">Harga</th></tr></thead>
            <tbody>
            <?php if (empty($etalase)): ?>
                <tr><td colspan="5" class="muted lap-kosong">Tidak ada unit etalase yang terjual pada periode ini.</td></tr>
            <?php else: foreach ($etalase as $r): ?>
                <tr>
                    <td><?php echo $h($tgl($r['tgl'])); ?></td>
                    <td><span class="code"><?php echo $h($r['order_code']); ?></span></td>
                    <td><?php echo $h($r['product_nama']); ?></td>
                    <td><?php echo $h($r['nama']); ?></td>
                    <td class="lap-num"><?php echo $h($rp($r['product_harga'])); ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
            <?php if (!empty($etalase)): ?>
            <tfoot><tr><td colspan="4">Subtotal etalase (<?php echo count($etalase); ?> unit)</td><td class="lap-num"><?php echo $h($rp($totalEtalase)); ?></td></tr></tfoot>
            <?php endif; ?>
        </table>
        </div>
    </section>

    <div class="lap-ttd">
        <div>Dibuat oleh,<div class="lap-garis"><?php echo $h($pencetak); ?></div></div>
        <div>Mengetahui,<div class="lap-garis">Pemilik</div></div>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
