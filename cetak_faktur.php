<?php
require 'config.php';
require 'includes/auth.php';
require 'includes/constants.php';

$id = (int) ($_GET['id'] ?? 0);
$stmt = $koneksi->prepare("SELECT * FROM services WHERE id_services = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();

if (!$data) {
    die("Data nota tidak ditemukan.");
}

$tglRaw = (string) ($data['tgl_bayar'] ?? '');
$tglWaktu = ($tglRaw !== '' && strpos($tglRaw, '0000-00-00') !== 0) ? strtotime($tglRaw) : false;
[$tgl_d, $tgl_m, $tgl_y] = $tglWaktu !== false ? explode('/', date('d/m/Y', $tglWaktu)) : ['--', '--', '----'];

[$kondisi, $catatan] = pisah_keterangan($data['keterangan'] ?? '');
$rincian = [];
if ($kondisi !== '') { $rincian[] = 'Kondisi: ' . $kondisi; }
if ($catatan !== '') { $rincian[] = 'Catatan: ' . $catatan; }
$keterangan_tampil = $rincian ? implode(' | ', $rincian) : '-';

$garansiRaw = strtoupper(trim((string) ($data['garansi'] ?? '')));
$garansi_dipilih = [
    '1 BULAN' => '1 BLN',
    '3 BULAN' => '3 BLN',
    '6 BULAN' => '6 BLN',
    '1 TAHUN' => '1 THN',
    '1 BLN' => '1 BLN',
    '3 BLN' => '3 BLN',
    '6 BLN' => '6 BLN',
    '1 THN' => '1 THN',
][$garansiRaw] ?? ($garansiRaw !== '' ? $garansiRaw : '1 BLN');
$biaya = (float) ($data['biaya'] ?? 0);
$sparepart = (float) ($data['biaya_sparepart'] ?? 0);
$ket_sparepart = trim((string) ($data['keterangan_sparepart'] ?? ''));
$total = $biaya + $sparepart;
$rp = static function ($v) { return 'Rp ' . number_format($v, 0, ',', '.'); };
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Nota Bayar #<?php echo htmlspecialchars($data['no_nota']); ?></title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        /* =========================================================
            DESAIN REPLIKA NOTA FISIK RABBANI COMPUTER
            ========================================================= */
        @import url('https://fonts.googleapis.com/css2?family=Orbitron:wght@700&display=swap');

        body { 
            font-family: 'Arial', sans-serif; 
            background: #e2e8f0; 
            padding: 20px; 
            color: #2c2c2c;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-start;
            min-height: 100vh;
            margin: 0;
        }

        /* --- TOOLBAR / TOMBOL ATAS --- */
        .no-print {
            width: 800px;
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }

        .btn {
            padding: 8px 15px; border-radius: 4px; font-weight: bold; cursor: pointer; border: none; text-decoration: none; display: inline-block;
        }
        .btn-print { background: var(--brand-red); color: #fff; }
        .btn-print:hover { background: var(--brand-red-hover); }
        .btn-back { background: #fff; color: #333; border: 1px solid #333; }

        /* --- KERTAS NOTA --- */
        .kertas-ncr {
            width: 800px;
            background-color: #ffffff !important;
            padding: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
            color: #2b2b2b;
            box-sizing: border-box;
        }

        /* --- HEADER --- */
        .header-ncr {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .col-kiri { width: 40%; }
        .logo-wrap { display: flex; align-items: center; gap: 8px; margin-bottom: 2px; }
        .logo-img {
            height: 42px;
            width: auto;
            object-fit: contain;
            border-radius: 4px;
        }
        .logo-text { font-family: 'Arial Black', sans-serif; font-size: 24px; margin-bottom: -5px; letter-spacing: -1px; }
        .logo-sub { font-family: 'Arial Black', sans-serif; font-size: 13px; letter-spacing: 5px; color: transparent; -webkit-text-stroke: 0.5px #2b2b2b; }
        .alamat-text { font-size: 11px; font-weight: bold; margin-top: 2px; }
        .telp-text { font-size: 20px; font-weight: bold; margin-top: -2px; }
        .no-nota { font-size: 12px; margin-top: 5px; }
        .no-nota-angka { font-size: 18px; font-weight: bold; margin-left: 10px; }

        .col-tengah { width: 22%; }
        .box-ahli {
            border: 2px solid #2b2b2b;
            background: #2b2b2b !important;
            color: #fefefe !important; 
            padding: 4px 8px;
            border-radius: 6px;
        }
        .box-ahli-title { text-align: center; font-size: 10px; border-bottom: 1px solid #fafafa; margin-bottom: 3px; line-height: 1.1; padding-bottom: 2px; }
        .box-ahli ul { list-style: none; padding: 0; margin: 0; font-size: 9px; font-weight: bold; line-height: 1.3; }

        .col-kanan { width: 35%; text-align: right; }
        .title-nota { 
            font-family: 'Orbitron', 'Arial Black', sans-serif; 
            font-size: 28px; 
            margin: 0; 
            letter-spacing: 3px; 
            color: transparent; 
            -webkit-text-stroke: 1px #2b2b2b; 
        }
        .tgl-box-container { display: flex; justify-content: flex-end; align-items: center; gap: 4px; font-size: 11px; font-weight: bold; margin-top: 2px; }
        .box-tgl { width: 30px; height: 14px; border: 1.5px solid #2b2b2b; border-radius: 4px; display: inline-block; text-align:center; line-height:14px; font-weight:normal; font-size:10px; }
        .box-thn { width: 45px; height: 14px; border: 1.5px solid #2b2b2b; border-radius: 4px; display: inline-block; text-align:center; line-height:14px; font-weight:normal; font-size:10px; }
        
        .info-pelanggan { text-align: left; margin-top: 15px; font-size: 12px; font-weight: bold; line-height: 1.8; }
        .row-info { display: flex; align-items: flex-end; }
        .label-info { width: 115px; }
        .titik-dua { margin-right: 5px; }
        .garis-titik { flex-grow: 1; border-bottom: 1.5px dotted #2b2b2b; padding-left: 5px; font-weight: normal; }

        /* --- TABEL UTAMA --- */
        .tabel-ncr {
            width: 100%;
            border-collapse: collapse;
            border: 2px solid #2b2b2b;
        }
        .tabel-ncr th, .tabel-ncr td {
            border: 1.5px solid #2b2b2b;
            padding: 6px 10px;
        }
        .tabel-ncr th {
            text-align: center; font-size: 11px; font-weight: bold;
            padding: 8px;
        }

        .row-barang td { height: 50px; vertical-align: top; font-size: 12px; }
        .row-bawah td { padding: 4px 10px; vertical-align: middle; }
        
        .bg-gelap {
            background: #2b2b2b !important;
            color: #ffffff !important;
            text-align: center;
            font-weight: bold;
            font-size: 13px;
        }

        .catatan-teks { font-size: 9px; line-height: 1.3; font-weight: bold; color: var(--brand-red); }
        .catatan-teks span { color: #2b2b2b; font-weight: normal; }
        
        .norek-box {
            padding: 4px !important;
            text-align: center; 
            vertical-align: middle; 
            font-size: 10px;
        }

        .norek-image {
            display: block;
            max-width: 100%;
            max-height: 95px;
            height: auto;
            margin: 0 auto;
            object-fit: contain;
        }
        
        .ttd-box { text-align: center; font-size: 11px; font-weight: bold; vertical-align: top; padding-top: 10px; }

        .motto-bar {
            background: #2b2b2b !important;
            color: #fefefe !important;
            text-align: center;
            padding: 4px;
            font-size: 11px;
            font-style: italic;
            font-weight: bold;
        }

        @media print {
            .no-print { display: none; }
            body { background: none !important; padding: 0; display: block; }
            .kertas-ncr { box-shadow: none; margin: 0; width: 100%; }
        }
    </style>
</head>
<body>

<div class="no-print">
    <button onclick="window.print()" class="btn btn-print">Cetak Faktur</button>
    <a href="detail.php?id=<?php echo $id; ?>" class="btn btn-back">Kembali ke Detail</a>
</div>

<div class="kertas-ncr">
    <!-- HEADER SECTION -->
    <div class="header-ncr">
        <div class="col-kiri">
            <div class="logo-wrap">
                <img src="assets/logo.jpeg" alt="Logo Rabbani Komputer" class="logo-img">
                <div>
                    <div class="logo-text">RABBANI</div>
                    <div class="logo-sub">COMPUTER</div>
                </div>
            </div>
            <div class="alamat-text"><?php echo htmlspecialchars(ALAMAT_TOKO); ?></div>
            <div class="telp-text"><?php echo htmlspecialchars(TELP_TOKO); ?></div>
            <div class="no-nota">NO.NOTA : <span class="no-nota-angka"><?php echo htmlspecialchars($data['no_nota']); ?></span></div>
        </div>

        <div class="col-tengah">
            <div class="box-ahli">
                <div class="box-ahli-title">AHLINYA<br>SERVICE</div>
                <ul>
                    <li>* LAPTOP</li>
                    <li>* KOMPUTER</li>
                    <li>* HANDPHONE</li>
                    <li>* PRINTER</li>
                    <li>* MONITOR</li>
                    <li>* CCTV</li>
                </ul>
            </div>
        </div>

        <div class="col-kanan">
            <h1 class="title-nota">NOTA BAYAR</h1>
            <div class="tgl-box-container">
                Tgl. Bayar 
                <span class="box-tgl"><?= $tgl_d ?></span>
                <span class="box-tgl"><?= $tgl_m ?></span>
                <span class="box-thn"><?= $tgl_y ?></span>
            </div>
            
            <div class="info-pelanggan">
                <div class="row-info">
                    <span class="label-info">Nama Pelanggan</span>
                    <span class="titik-dua">:</span>
                    <span class="garis-titik"><?php echo htmlspecialchars($data['nama_pelanggan']); ?></span>
                </div>
                <div class="row-info" style="margin-top: 8px;">
                    <span class="label-info">No. WA</span>
                    <span class="titik-dua">:</span>
                    <span class="garis-titik"><?php echo htmlspecialchars($data['no_wa']); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- TABEL SECTION -->
    <table class="tabel-ncr">
        <tr>
            <th width="45%">NAMA BARANG / MERK</th>
            <th width="15%">BANYAK</th>
            <th width="20%">HARGA<br>SATUAN</th>
            <th width="20%">JUMLAH</th>
        </tr>
        
        <tr class="row-barang">
            <td colspan="4">
                <strong><?php echo htmlspecialchars($data['jenis_barang'] . ' ' . $data['merk_model']); ?></strong><br>
                <span style="font-size: 11px;">Keterangan: <?php echo htmlspecialchars($keterangan_tampil); ?></span>
            </td>
        </tr>

        <tr class="row-bawah" style="font-size: 12px;">
            <td>Estimasi Biaya Servis</td>
            <td align="center">1</td>
            <td align="right"><?php echo $rp($biaya); ?></td>
            <td align="right"><?php echo $rp($biaya); ?></td>
        </tr>

        <?php if ($sparepart > 0): ?>
        <tr class="row-bawah" style="font-size: 12px;">
            <td>Biaya Sparepart<?php echo $ket_sparepart !== '' ? ': ' . htmlspecialchars($ket_sparepart) : ''; ?></td>
            <td align="center">1</td>
            <td align="right"><?php echo $rp($sparepart); ?></td>
            <td align="right"><?php echo $rp($sparepart); ?></td>
        </tr>
        <?php endif; ?>

        <tr class="row-bawah">
            <td colspan="2" style="font-size: 11px; font-weight: bold;">
                GARANSI : 
                <?php 
                $opsi_garansi = ['1 BLN', '3 BLN', '6 BLN', '1 THN'];
                foreach($opsi_garansi as $g) {
                    $symbol = ($garansi_dipilih === $g) ? '●' : '◯';
                    echo "&nbsp;&nbsp;{$symbol} {$g}";
                }
                ?>
            </td>
            <td class="bg-gelap">TOTAL RP.</td>
            <td align="right" style="font-size: 13px; font-weight: bold;">
                <?php echo $rp($total); ?>
            </td>
        </tr>

        <tr class="row-bawah">
            <td colspan="2" style="padding-top: 8px; padding-bottom: 8px;">
                <div class="catatan-teks">
                    CATATAN :<br>
                    <span>1. Service yang tidak diambil dengan jangka waktu 30 hari<br>&nbsp;&nbsp;&nbsp;&nbsp;bukan menjadi tanggungjawab kami.<br></span>
                    <span>2. Komplen Service berlaku 1 bulan GARANSI<br></span>
                    <span>3. Terima Kasih</span>
                </div>
            </td>
            <td class="norek-box">
                <img class="norek-image" src="assets/norek.png" alt="QR pembayaran Rabbani Computer">
            </td>
            <td class="ttd-box">
                HORMAT KAMI
                <br><br><br><br>
                <span style="font-weight:normal; border-bottom:1px dotted #2b2b2b; display:inline-block; width:90%;"></span>
            </td>
        </tr>

        <tr>
            <td colspan="4" class="motto-bar">
                ★★★★★★★★★★★ motto : Anda Senang - Kami Senang ★★★★★★★★★★★
            </td>
        </tr>
    </table>
</div>

</body>
</html>