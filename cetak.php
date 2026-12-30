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

$tgl_masuk = !empty($data['tanggal_masuk']) ? date('d/m/Y', strtotime($data['tanggal_masuk'])) : '';

// 3. PENCARIAN OTOMATIS KOLOM MERK / MODEL DI DATABASE
$possible_merk_keys = ['merk_barang', 'merk', 'merek', 'model', 'tipe', 'brand', 'merk_model', 'merk_model_tipe'];
$merk_barang = '';
foreach ($possible_merk_keys as $key) {
    if (!empty($data[$key])) {
        $merk_barang = $data[$key];
        break;
    }
}

// 4. PISAHKAN OPSI CHECKLIST DAN TEKS LAIN SESUAI JENIS BARANG
$jenis_barang = trim($data['jenis_barang'] ?? '');
$opsi = $OPSI_PER_JENIS[$jenis_barang] ?? [];
$opt_kelengkapan = $opsi['kelengkapan'] ?? [];
$opt_kondisi = $opsi['kondisi'] ?? [];

[$kondisi_teks, $keterangan_akhir] = pisah_keterangan($data['keterangan'] ?? $data['catatan'] ?? '');
if ($kondisi_teks === '') {
    $kondisi_teks = $data['kondisi'] ?? $data['keluhan'] ?? '';
}
[$kel_dipilih, $kelengkapan_lain] = pisah_checklist($data['kelengkapan'] ?? '', $opt_kelengkapan);
[$kon_dipilih, $kondisi_lain] = pisah_checklist($kondisi_teks, $opt_kondisi);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Cetak Nota Rabbani - #<?php echo htmlspecialchars($data['no_nota']); ?></title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        /* RESET & BASE */
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { 
            font-family: Arial, Helvetica, sans-serif; 
            background: #e2e8f0;
            display: flex; flex-direction: column; align-items: center; padding: 20px;
            min-height: 100vh;
        }

        /* WARNA UTAMA NOTA */
        :root {
            --green: #2b2b2b;
            --red: #2b2b2b;
            --text-dark: #2b2b2b;
        }

        /* TOMBOL AKSI ATAS */
        .no-print {
            width: 250mm;
            max-width: 100%;
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }
        .btn {
            padding: 8px 15px;
            font-size: 14px; font-weight: bold; border-radius: 4px; cursor: pointer;
            border: none; text-decoration: none; display: inline-block;
        }
        .btn-print { background: var(--brand-red); color: white; }
        .btn-print:hover { background: var(--brand-red-hover); }
        .btn-back { background: #fff; color: #333; border: 1px solid #333; }
        .btn-back:hover { background: #f1f5f9; }

        /* KERTAS NOTA */
        .nota-container {
            width: 250mm;
            max-width: 100%;
            background: #fff;
            border: 3px solid var(--green);
            padding: 8px;
            color: var(--green);
            position: relative;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }

        /* ================= HEADER ================= */
        .header {
            display: grid;
            grid-template-columns: 1.5fr 1fr 1.6fr;
            border: 2px solid var(--green);
            border-bottom: none;
        }

        .hdr-left {
            padding: 8px 10px;
            border-right: 2px solid var(--green);
        }
        .logo-wrap { display: flex; align-items: center; gap: 8px; margin-bottom: 5px; }
        .logo-img { height: 42px; width: auto; object-fit: contain; border-radius: 4px; }
        .brand-text .rabbani {
            font-size: 24px; font-weight: 900; font-style: italic;
            color: white; -webkit-text-stroke: 1px var(--green);
            letter-spacing: 1px; line-height: 1;
        }
        .brand-text .computer {
            font-size: 11px; font-weight: bold; color: var(--red);
            letter-spacing: 4px; border-bottom: 2px solid var(--red);
            display: inline-block; padding-right: 20px;
        }
        .alamat { font-size: 9px; color: var(--text-dark); margin-top: 2px; }
        .telp { font-size: 20px; font-weight: bold; color: var(--green); letter-spacing: 1px; margin-top: 2px; }
        .no-nota { font-size: 11px; color: var(--text-dark); margin-top: 5px; display: flex; align-items: center; gap: 15px; }
        .no-nota-angka { font-size: 22px; font-weight: bold; color: var(--text-dark); }

        .hdr-center {
            padding: 4px; border-right: 2px solid var(--green); display: flex; flex-direction: column;
        }
        .ahli-title {
            text-align: center; font-size: 10px; font-weight: bold; letter-spacing: 2px;
            -webkit-text-stroke: 0.5px var(--green); color: white;
            border: 1px solid var(--green); border-radius: 4px; padding: 2px; margin-bottom: 4px;
        }
        .ahli-list {
            background: var(--green); color: #fff; flex: 1;
            border-radius: 4px; padding: 6px 12px;
            font-size: 10px; font-weight: bold; line-height: 1.5;
        }

        .hdr-right { padding: 8px 12px; }
        .nota-title-wrap { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 10px; }
        .nota-title {
            font-size: 22px; font-weight: bold; letter-spacing: 3px;
            -webkit-text-stroke: 1px var(--green); color: white;
        }
        .kotak-tiga { display: flex; gap: 4px; }
        .kotak-tiga div { width: 20px; height: 12px; border: 1.5px solid var(--green); border-radius: 3px; }
        
        .input-baris { display: flex; align-items: baseline; font-size: 11px; color: var(--text-dark); margin-bottom: 8px; }
        .input-baris .label { width: 100px; }
        .input-baris .titik2 { margin-right: 5px; }
        .input-baris .isian { flex: 1; border-bottom: 1.5px dotted var(--text-dark); padding-bottom: 2px; color: black; font-weight: bold; }

        /* ================= TABEL UTAMA ================= */
        .tabel-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr 1fr;
            border: 2px solid var(--green);
            align-items: stretch;
        }
        .col { border-right: 1.5px solid var(--green); display: flex; flex-direction: column; }
        .col:last-child { border-right: none; }
        
        .col-title {
            text-align: center; font-size: 10px; font-weight: bold;
            padding: 8px 4px; border-bottom: 1.5px solid var(--green);
            letter-spacing: 0.5px;
        }
        .col-body { 
            padding: 8px 10px; font-size: 10px; color: var(--text-dark); 
            flex: 1; display: flex; flex-direction: column; justify-content: flex-start;
        }
        
        .radio-item { display: flex; align-items: center; gap: 8px; margin-bottom: 7px; font-weight: bold; }
        .circle {
            width: 12px; height: 12px; border: 1.5px solid var(--green); border-radius: 50%;
            display: inline-block; flex-shrink: 0;
        }
        .circle.checked { background-color: var(--green); }

        .col-input-text {
            border-bottom: 1.5px dotted var(--text-dark);
            margin-top: auto;
            padding-bottom: 4px;
            font-size: 10px;
            font-weight: bold;
            color: black;
            word-break: break-word;
            white-space: normal;
            line-height: 1.3;
            min-height: 20px;
            text-transform: uppercase;
        }

        /* ================= FOOTER ================= */
        .footer {
            display: grid;
            grid-template-columns: 1.8fr 1fr 1fr;
            border: 2px solid var(--green);
            border-top: none;
            padding: 8px; gap: 12px;
            align-items: center;
        }
        .catatan { font-size: 9px; color: var(--text-dark); }
        .catatan strong { font-size: 10px; letter-spacing: 1px; }
        .catatan ol { padding-left: 15px; margin-top: 4px; line-height: 1.4; }
        
        /* KOTAK NOREK DISESUAIKAN PENUH MENGIKUTI KOLOM */
        .norek-container {
            border: 2px solid var(--green);
            border-radius: 5px;
            overflow: hidden;
            background: #fff;
            display: flex;
            flex-direction: column;
            width: 100%;
        }
        .norek-header {
            background: var(--green);
            color: white;
            text-align: center;
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 1.5px;
            padding: 3px 0;
        }
        .bca-box {
            text-align: center; 
            padding: 0; 
            background: #fff;
            display: flex; 
            align-items: center; 
            justify-content: center;
            height: 108px;
        }
        .bca-box span {
            padding: 8px;
            color: var(--text-dark);
            font-size: 10px;
            font-weight: bold;
        }
        .bca-box img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .ttd-box { text-align: center; font-size: 11px; display: flex; flex-direction: column; justify-content: space-between; height: 100%; }
        .ttd-box strong { letter-spacing: 1px; }
        .ttd-line { border-bottom: 1.5px dotted var(--text-dark); margin-top: 65px; }

        /* ================= MOTTO ================= */
        .motto {
            background: var(--green); color: white; text-align: center;
            font-size: 11px; font-weight: bold; font-style: italic;
            padding: 4px; border-radius: 4px; margin-top: 4px;
            letter-spacing: 1px;
            display: flex; justify-content: center; align-items: center; gap: 15px;
        }
        .motto span { font-size: 8px; letter-spacing: 2px; }
        
        @media print {
            body { background: white; padding: 0; }
            .no-print { display: none; }
            .nota-container { border: 2px solid var(--green); box-shadow: none; width: 100%; margin-top: 0; }
        }
    </style>
</head>
<body>

    <!-- TOMBOL AKSI -->
    <div class="no-print">
        <button class="btn btn-print" onclick="window.print()">Cetak Nota</button>
        <a href="detail.php?id=<?php echo $id; ?>" class="btn btn-back">Kembali ke Detail</a>
    </div>

    <div class="nota-container">
        
        <!-- HEADER -->
        <div class="header">
            <div class="hdr-left">
                <div class="logo-wrap">
                    <img src="assets/logo.jpeg" alt="Logo Rabbani Computer" class="logo-img">
                    <div class="brand-text">
                        <div class="rabbani">RABBANI</div>
                        <div class="computer">COMPUTER</div>
                    </div>
                </div>
                <div class="alamat"><?php echo htmlspecialchars(ALAMAT_TOKO); ?></div>
                <div class="telp"><?php echo htmlspecialchars(TELP_TOKO); ?></div>
                <div class="no-nota">NO.NOTA <span class="no-nota-angka"><?php echo htmlspecialchars($data['no_nota']); ?></span></div>
            </div>

            <div class="hdr-center">
                <div class="ahli-title">AHLINYA SERVICE</div>
                <div class="ahli-list">
                    * LAPTOP<br>
                    * KOMPUTER<br>
                    * HANDPHONE<br>
                    * PRINTER<br>
                    * MONITOR<br>
                    * CCTV
                </div>
            </div>

            <div class="hdr-right">
                <div class="nota-title-wrap">
                    <div class="nota-title">NOTA SERVICE</div>
                    <div class="kotak-tiga"><div></div><div></div><div></div></div>
                </div>
                <div class="input-baris">
                    <span class="label">Tgl. Masuk</span><span class="titik2">:</span>
                    <span class="isian"><?php echo $tgl_masuk; ?></span>
                </div>
                <div class="input-baris">
                    <span class="label">Nama Pelanggan</span><span class="titik2">:</span>
                    <span class="isian"><?php echo htmlspecialchars($data['nama_pelanggan']); ?></span>
                </div>
                <div class="input-baris">
                    <span class="label">No. WA</span><span class="titik2">:</span>
                    <span class="isian"><?php echo htmlspecialchars($data['no_wa']); ?></span>
                </div>
            </div>
        </div>

        <!-- TABEL TENGAH -->
        <div class="tabel-grid">
            
            <!-- 1. JENIS BARANG & MERK -->
            <div class="col">
                <div class="col-title">JENIS BARANG / MERK</div>
                <div class="col-body">
                    <div>
                        <?php 
                        foreach($OPSI_JENIS_BARANG as $j) {
                            $checked = (strcasecmp($jenis_barang, $j) === 0) ? 'checked' : '';
                            echo '<div class="radio-item"><span class="circle '.$checked.'"></span> '.htmlspecialchars(strtoupper($j)).'</div>';
                        }
                        ?>
                    </div>
                    <div class="col-input-text"><?php echo htmlspecialchars($merk_barang); ?></div>
                </div>
            </div>

            <!-- 2. KELENGKAPAN -->
            <div class="col">
                <div class="col-title">KELENGKAPAN</div>
                <div class="col-body">
                    <div>
                        <?php 
                        foreach($opt_kelengkapan as $k) {
                            $checked = in_array($k, $kel_dipilih, true) ? 'checked' : '';
                            echo '<div class="radio-item"><span class="circle '.$checked.'"></span> '.htmlspecialchars(strtoupper($k)).'</div>';
                        }
                        ?>
                    </div>
                    <div class="col-input-text"><?php echo htmlspecialchars($kelengkapan_lain); ?></div>
                </div>
            </div>

            <!-- 3. KONDISI -->
            <div class="col">
                <div class="col-title">KONDISI SAAT TERIMA</div>
                <div class="col-body">
                    <div>
                        <?php 
                        foreach($opt_kondisi as $kd) {
                            $checked = in_array($kd, $kon_dipilih, true) ? 'checked' : '';
                            echo '<div class="radio-item"><span class="circle '.$checked.'"></span> '.htmlspecialchars(strtoupper($kd)).'</div>';
                        }
                        ?>
                    </div>
                    <div class="col-input-text"><?php echo htmlspecialchars($kondisi_lain); ?></div>
                </div>
            </div>

            <!-- 4. KETERANGAN -->
            <div class="col">
                <div class="col-title">KETERANGAN</div>
                <div class="col-body" style="font-weight: bold; color: black; word-break: break-word; white-space: pre-line;">
                    <?php echo htmlspecialchars($keterangan_akhir); ?>
                </div>
            </div>

        </div>

        <!-- FOOTER -->
        <div class="footer">
            <div class="catatan">
                <strong>CATATAN :</strong>
                <ol>
                    <li>Service yang tidak diambil dengan jangka waktu 30 hari bukan menjadi tanggungjawab kami.</li>
                    <li>Komplen Service berlaku 1 bulan GARANSI.</li>
                    <li>Terima Kasih</li>
                </ol>
            </div>
            
            <div class="norek-container">
                <div class="norek-header">NO. REKENING</div>
                <div class="bca-box">
                    <img src="assets/norek.png" alt="QR pembayaran Rabbani Computer">
                </div>
            </div>

            <div class="ttd-box">
                <strong>HORMAT KAMI</strong>
                <div class="ttd-line"></div>
            </div>
        </div>

        <!-- MOTTO -->
        <div class="motto">
            <span>●●●●●●●●●●●●●●●●●</span>
            motto : Anda Senang - Kami Senang
            <span>●●●●●●●●●●●●●●●●●</span>
        </div>

    </div>

</body>
</html>