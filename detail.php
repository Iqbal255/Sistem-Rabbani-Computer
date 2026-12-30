<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/ikon.php';

$id = (int) ($_GET['id'] ?? 0);
$stmt = $koneksi->prepare("SELECT * FROM services WHERE id_services = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();

if (!$data) {
    die("Data service tidak ditemukan.");
}

$auditStmt = $koneksi->prepare(
    "SELECT a.action, a.reason, a.before_json, a.after_json, a.created_at, u.username
     FROM service_audit_log a
     LEFT JOIN users u ON u.id_users = a.changed_by
     WHERE a.service_id = ?
     ORDER BY a.created_at DESC, a.id_service_audit_log DESC"
);
$auditStmt->bind_param('i', $id);
$auditStmt->execute();
$auditRows = $auditStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$auditLabels = [
    'no_nota' => 'No. Nota',
    'tanggal_masuk' => 'Tanggal masuk',
    'nama_pelanggan' => 'Nama pelanggan',
    'no_wa' => 'Nomor WhatsApp',
    'jenis_barang' => 'Jenis barang',
    'merk_model' => 'Merk / model',
    'kelengkapan' => 'Kelengkapan',
    'status' => 'Status',
    'biaya' => 'Biaya',
    'garansi' => 'Garansi',
    'tgl_bayar' => 'Tanggal pembayaran',
    'keterangan' => 'Catatan teknisi',
    'teknisi' => 'Teknisi',
    'customer_user_id' => 'Akun tracking pelanggan',
    'deleted_at' => 'Status arsip',
];

// Helper function untuk mengambil data dengan aman
function get_val($data, $keys, $default = '-') {
    foreach ((array)$keys as $key) {
        if (isset($data[$key]) && $data[$key] !== '' && $data[$key] !== null) {
            return $data[$key];
        }
    }
    return $default;
}

// Ambil data dasar dari database
$no_nota       = get_val($data, ['no_nota', 'nota'], '-');
$status        = get_val($data, ['status'], 'Diterima');
$tgl_masuk_raw = get_val($data, ['tgl_masuk', 'tanggal_masuk', 'created_at'], '');
$tgl_edit_raw  = get_val($data, ['tgl_edit', 'updated_at'], '');
$tgl_bayar_raw = get_val($data, ['tgl_bayar', 'tanggal_bayar'], '');

$nama_pelanggan= get_val($data, ['nama_pelanggan', 'nama'], '-');
$no_wa         = get_val($data, ['no_wa', 'nohp', 'telepon', 'whatsapp', 'telp'], '-');
$jenis_barang  = get_val($data, ['jenis_barang', 'barang'], '-');
$merk_model    = get_val($data, ['merk_model', 'merk', 'model'], '');
$kelengkapan   = get_val($data, ['kelengkapan'], '-');
$biaya         = get_val($data, ['biaya', 'harga'], 0);

// Ambil nilai mentah dari database untuk kerusakan & keterangan
$db_kerusakan  = get_val($data, ['kerusakan', 'keluhan', 'kerusakan_barang'], '');
$db_keterangan = get_val($data, ['keterangan', 'catatan'], '');

// Pisahkan kondisi yang diterima dari catatan teknis untuk tampilan.
$kerusakan_tampil  = $db_kerusakan;
$keterangan_tampil = $db_keterangan;

if (!empty($db_keterangan)) {
    $hasFormattedDetails = stripos($db_keterangan, 'Kondisi:') !== false
        || stripos($db_keterangan, 'Kerusakan:') !== false
        || stripos($db_keterangan, 'Keluhan:') !== false
        || stripos($db_keterangan, 'Catatan:') !== false
        || stripos($db_keterangan, 'Keterangan:') !== false;

    if ($hasFormattedDetails) {
        $hasDamageLabel = preg_match(
            '/(?:Kondisi|Kerusakan|Keluhan):\s*(.*?)(?:\s*\|\s*(?:Catatan|Keterangan):|$)/i',
            $db_keterangan,
            $match_rusak
        ) === 1;
        $hasNoteLabel = preg_match(
            '/(?:Catatan|Keterangan):\s*(.*)$/i',
            $db_keterangan,
            $match_ket
        ) === 1;

        if (($kerusakan_tampil === '-' || empty($kerusakan_tampil)) && $hasDamageLabel) {
            $kerusakan_tampil = trim($match_rusak[1]);
        }
        $keterangan_tampil = $hasNoteLabel ? trim($match_ket[1]) : '-';
    } elseif ($kerusakan_tampil === '-' || empty($kerusakan_tampil)) {
        $kerusakan_tampil = $db_keterangan;
        $keterangan_tampil = '-';
    }
}

if (empty($kerusakan_tampil)) $kerusakan_tampil = '-';
if (empty($keterangan_tampil)) $keterangan_tampil = '-';

// Warna badge status
$badge_bg = '#1e3a8a';

// Format Tanggal Masuk
if (empty($tgl_masuk_raw) || $tgl_masuk_raw == '0000-00-00 00:00:00' || $tgl_masuk_raw == '0000-00-00') {
    $tgl_masuk_tampil = date('d/m/Y - H:i');
} else {
    $tgl_masuk_tampil = date('d/m/Y - H:i', strtotime($tgl_masuk_raw));
}

// ---- Khusus tampilan ----
$warnaStatus = [
    'Diterima'           => ['#dbeafe', '#1e40af'],
    'Proses'             => ['#fef3c7', '#92400e'],
    'Menunggu Sparepart' => ['#ffedd5', '#9a3412'],
    'Selesai'            => ['#dcfce7', '#166534'],
    'Sudah Diambil'      => ['#ccfbf1', '#115e59'],
    'Batal'              => ['#fee2e2', '#991b1b'],
];
[$statusBg, $statusTeks] = $warnaStatus[$status] ?? ['#e2e8f0', '#334155'];

$jasa = (float) $biaya;
$sparepart = (float) ($data['biaya_sparepart'] ?? 0);
$ketSparepart = trim((string) ($data['keterangan_sparepart'] ?? ''));
$total = $jasa + $sparepart;
$rp = function ($v) { return 'Rp ' . number_format($v, 0, ',', '.'); };

$waLink = preg_replace('/\D+/', '', (string) $no_wa);
if (strpos($waLink, '0') === 0) {
    $waLink = '62' . substr($waLink, 1);
} elseif (strpos($waLink, '8') === 0) {
    $waLink = '62' . $waLink;
}
if (strlen($waLink) < 10) {
    $waLink = '';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Nota #<?php echo htmlspecialchars($no_nota); ?> - Rabbani Komputer</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        body.dtl-page { margin: 0; padding: 28px 16px; min-height: 100vh; box-sizing: border-box; display: block; background: var(--page-bg); color: var(--text-primary); font-family: 'Poppins', 'Segoe UI', sans-serif; line-height: 1.5; }
        .dtl-wrap { max-width: 1000px; margin: 0 auto; }
        .dtl-bar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 16px; }
        .dtl-actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .dtl-wrap .dtl-btn { display: inline-flex; justify-content: center; align-items: center; gap: 7px; min-height: 40px; box-sizing: border-box; padding: 8px 15px; border: 1px solid #cbd5e1; border-radius: 9px; background: var(--surface); color: var(--text-primary); font-size: .85rem; font-weight: 600; text-decoration: none; }
        .dtl-wrap .dtl-btn:hover { background: var(--surface-muted); }
        .dtl-wrap .dtl-btn:focus-visible, .dtl-wrap .dtl-wa:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
        .dtl-wrap .dtl-btn-utama { background: var(--brand-red); border-color: var(--brand-red); color: #fff; }
        .dtl-wrap .dtl-btn-utama:hover { background: var(--brand-red-hover); }
        .dtl-wrap .dtl-btn-kembali { border-color: transparent; background: transparent; padding-left: 4px; }
        .dtl-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; padding: 22px 26px; margin-bottom: 16px; border-radius: 14px; background: var(--brand-red); color: #fff; box-shadow: var(--shadow-card); }
        .dtl-head p { margin: 0; font-size: .85rem; opacity: .85; }
        .dtl-wrap .dtl-head h1 { margin: 2px 0 0; color: #fff; font-size: 1.8rem; letter-spacing: 1px; overflow-wrap: anywhere; }
        .dtl-status { padding: 7px 16px; border-radius: 999px; font-size: .85rem; font-weight: 700; }
        .dtl-grid { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); grid-template-areas: "spek pelanggan" "spek waktu" "biaya biaya"; gap: 16px; margin-bottom: 16px; }
        .dtl-card { min-width: 0; padding: 20px 22px; background: var(--surface); border: 1px solid var(--border); border-radius: 14px; box-shadow: 0 1px 3px rgba(15, 23, 42, .07); }
        .dtl-spek { grid-area: spek; }
        .dtl-pelanggan { grid-area: pelanggan; }
        .dtl-waktu { grid-area: waktu; }
        .dtl-biaya { grid-area: biaya; border: 2px solid var(--brand-red); }
        .dtl-wrap .dtl-title { margin: 0 0 16px; padding-bottom: 10px; border-bottom: 1px solid var(--border); font-size: .95rem; font-weight: 700; }
        .dtl-list { display: grid; gap: 14px; margin: 0; }
        .dtl-list dt { margin-bottom: 3px; color: var(--text-secondary); font-size: .78rem; font-weight: 600; }
        .dtl-list dd { margin: 0; font-size: .98rem; font-weight: 600; overflow-wrap: anywhere; }
        .dtl-spek .dtl-list { gap: 20px; }
        .dtl-spek dd { font-size: 1.05rem; }
        .dtl-catatan { padding: 12px 14px; border-radius: 10px; background: var(--surface-muted); font-weight: 500; }
        .dtl-wrap .dtl-wa { display: inline-flex; align-items: center; margin-left: 8px; padding: 3px 11px; border-radius: 999px; background: #dcfce7; color: #166534; font-size: .76rem; font-weight: 700; text-decoration: none; }
        .dtl-info { display: inline-block; padding: 3px 11px; border-radius: 999px; background: #fef3c7; color: #92400e; font-size: .8rem; font-weight: 600; }
        .dtl-rinci { font-variant-numeric: tabular-nums; }
        .dtl-baris { display: flex; justify-content: space-between; gap: 16px; padding: 7px 0; }
        .dtl-baris span:last-child, .dtl-baris strong:last-child { text-align: right; white-space: nowrap; }
        .dtl-ket { display: block; color: var(--text-secondary); font-size: .8rem; overflow-wrap: anywhere; }
        .dtl-total { align-items: center; margin-top: 6px; padding-top: 14px; border-top: 2px dashed var(--border); }
        .dtl-total strong:last-child { color: var(--brand-red); font-size: 1.6rem; }
        .dtl-kosong { color: var(--text-secondary); }
        .dtl-wrap .dtl-log { margin: 0 0 0 6px; padding: 0; list-style: none; border-left: 2px solid var(--border); }
        .dtl-log-item { position: relative; padding: 0 0 22px 20px; }
        .dtl-log-item:last-child { padding-bottom: 0; }
        .dtl-log-item::before { content: ""; position: absolute; left: -6px; top: 7px; width: 10px; height: 10px; border-radius: 50%; background: #94a3b8; }
        .dtl-log-kepala { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .dtl-log-badge { padding: 2px 10px; border-radius: 999px; font-size: .76rem; font-weight: 700; }
        .dtl-log-hijau { background: #dcfce7; color: #166534; }
        .dtl-log-biru { background: #dbeafe; color: #1e40af; }
        .dtl-log-merah { background: #fee2e2; color: #991b1b; }
        .dtl-log-kuning { background: #fef3c7; color: #92400e; }
        .dtl-log-abu { background: #e2e8f0; color: #334155; }
        .dtl-log-meta { color: var(--text-secondary); font-size: .8rem; }
        .dtl-wrap .dtl-log-alasan { margin: 5px 0 6px; font-size: .88rem; overflow-wrap: anywhere; }
        .dtl-log summary { cursor: pointer; color: #2563eb; font-size: .82rem; font-weight: 600; }
        .dtl-log-gulir { overflow-x: auto; margin-top: 8px; border: 1px solid var(--border); border-radius: 8px; }
        .dtl-wrap .dtl-log-tabel { width: 100%; min-width: 440px; margin: 0; table-layout: fixed; border-collapse: collapse; font-size: .82rem; }
        .dtl-wrap .dtl-log-tabel th, .dtl-wrap .dtl-log-tabel td { padding: 7px 10px; border-bottom: 1px solid var(--border); text-align: left; vertical-align: top; text-transform: none; letter-spacing: 0; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
        .dtl-wrap .dtl-log-tabel thead th { background: var(--surface-muted); color: var(--text-secondary); font-weight: 700; }
        .dtl-wrap .dtl-log-tabel tbody th { font-weight: 600; }
        .dtl-wrap .dtl-log-tabel tbody tr:last-child > * { border-bottom: 0; }
        .dtl-footer { margin-top: 18px; color: var(--text-secondary); font-size: .75rem; text-align: center; }
        @media (max-width: 767px) {
            body.dtl-page { padding: 16px 12px; }
            .dtl-grid { grid-template-columns: minmax(0, 1fr); grid-template-areas: "spek" "pelanggan" "waktu" "biaya"; }
            .dtl-actions { display: grid; grid-template-columns: 1fr 1fr; width: 100%; }
            .dtl-wrap .dtl-actions .dtl-btn-utama { grid-column: 1 / -1; order: -1; }
            .dtl-head, .dtl-card { padding: 16px; }
        }
    </style>
</head>
<body class="dtl-page">

<div class="dtl-wrap">
    <nav class="dtl-bar" aria-label="Aksi nota">
        <a href="index.php" class="dtl-btn dtl-btn-kembali">&lt; Kembali</a>
        <div class="dtl-actions">
            <a href="cetak.php?id=<?php echo $id; ?>" class="dtl-btn"><?php echo ikon('printer', 16); ?> Cetak Nota</a>
            <a href="cetak_faktur.php?id=<?php echo $id; ?>" class="dtl-btn"><?php echo ikon('receipt', 16); ?> Cetak Faktur</a>
            <a href="edit.php?id=<?php echo $id; ?>" class="dtl-btn dtl-btn-utama"><?php echo ikon('pencil', 16); ?> Edit Data</a>
        </div>
    </nav>

    <header class="dtl-head">
        <div>
            <p>Detail Nota Service</p>
            <h1>#<?php echo htmlspecialchars($no_nota); ?></h1>
        </div>
        <span class="dtl-status" style="background:<?php echo $statusBg; ?>;color:<?php echo $statusTeks; ?>;"><?php echo htmlspecialchars($status); ?></span>
    </header>

    <div class="dtl-grid">
        <section class="dtl-card dtl-spek">
            <h2 class="dtl-title">03 · Spesifikasi &amp; Diagnosa</h2>
            <dl class="dtl-list">
                <div><dt>Jenis Barang &amp; Merk / Model</dt><dd><?php echo htmlspecialchars($jenis_barang . (!empty($merk_model) ? ' / ' . $merk_model : '')); ?></dd></div>
                <div><dt>Kelengkapan Aksesori</dt><dd><?php echo htmlspecialchars($kelengkapan); ?></dd></div>
                <div><dt>Kerusakan / Keluhan Utama</dt><dd class="dtl-catatan"><?php echo htmlspecialchars($kerusakan_tampil); ?></dd></div>
                <div><dt>Catatan / Tindakan Teknis</dt><dd class="dtl-catatan"><?php echo htmlspecialchars($keterangan_tampil); ?></dd></div>
            </dl>
        </section>

        <section class="dtl-card dtl-pelanggan">
            <h2 class="dtl-title">02 · Identitas Pelanggan</h2>
            <dl class="dtl-list">
                <div><dt>Nama Pelanggan</dt><dd><?php echo htmlspecialchars($nama_pelanggan); ?></dd></div>
                <div>
                    <dt>Saluran Kontak (WhatsApp)</dt>
                    <dd>
                        <?php echo htmlspecialchars($no_wa); ?>
                        <?php if ($waLink !== ''): ?>
                            <a class="dtl-wa" href="https://wa.me/<?php echo $waLink; ?>" target="_blank" rel="noopener">Chat WA</a>
                        <?php endif; ?>
                    </dd>
                </div>
            </dl>
        </section>

        <section class="dtl-card dtl-waktu">
            <h2 class="dtl-title">01 · Informasi Waktu &amp; Log Transaksi</h2>
            <dl class="dtl-list">
                <div><dt>Waktu Masuk Sistem</dt><dd><?php echo $tgl_masuk_tampil; ?></dd></div>
                <div>
                    <dt>Pembaruan Terakhir</dt>
                    <dd>
                        <?php if (!empty($tgl_edit_raw) && $tgl_edit_raw != '0000-00-00 00:00:00'): ?>
                            <?php echo date('d/m/Y - H:i', strtotime($tgl_edit_raw)); ?>
                        <?php else: ?>
                            <span class="dtl-info">Belum ada pembaruan</span>
                        <?php endif; ?>
                    </dd>
                </div>
                <div>
                    <dt>Waktu Penyelesaian / Pembayaran</dt>
                    <dd>
                        <?php if (!empty($tgl_bayar_raw) && $tgl_bayar_raw != '0000-00-00 00:00:00'): ?>
                            <?php echo date('d/m/Y - H:i', strtotime($tgl_bayar_raw)); ?>
                        <?php else: ?>
                            <span class="dtl-info">Belum lunas / belum diambil</span>
                        <?php endif; ?>
                    </dd>
                </div>
            </dl>
        </section>

        <section class="dtl-card dtl-biaya">
            <h2 class="dtl-title">04 · Estimasi Biaya Service</h2>
            <div class="dtl-rinci">
                <div class="dtl-baris"><span>Estimasi Jasa</span><span><?php echo $rp($jasa); ?></span></div>
                <?php if ($sparepart > 0): ?>
                    <div class="dtl-baris">
                        <span>Biaya Sparepart
                            <?php if ($ketSparepart !== ''): ?><span class="dtl-ket"><?php echo htmlspecialchars($ketSparepart); ?></span><?php endif; ?>
                        </span>
                        <span><?php echo $rp($sparepart); ?></span>
                    </div>
                <?php endif; ?>
                <div class="dtl-baris dtl-total"><strong>Total Pembayaran</strong><strong><?php echo $total == 0 ? 'GRATIS' : $rp($total); ?></strong></div>
            </div>
        </section>
    </div>

    <section class="dtl-card">
        <h2 class="dtl-title">05 · Riwayat Koreksi Admin</h2>
        <?php if (empty($auditRows)): ?>
            <p class="dtl-kosong">Belum ada riwayat koreksi pada nota ini.</p>
        <?php else: ?>
            <?php
            $logLabel = array_merge($auditLabels, [
                'biaya' => 'Biaya Jasa',
                'biaya_sparepart' => 'Biaya Sparepart',
                'keterangan_sparepart' => 'Keterangan Sparepart',
            ]);
            $logAksi = [
                'created' => ['Dibuat', 'hijau'],
                'updated' => ['Diperbarui', 'biru'],
                'status_updated' => ['Status diperbarui', 'biru'],
                'deleted' => ['Dihapus', 'merah'],
                'archived' => ['Diarsipkan', 'merah'],
                'restored' => ['Dipulihkan', 'kuning'],
            ];
            $decode = function ($json) {
                $v = $json ? json_decode($json, true) : [];
                return is_array($v) ? $v : [];
            };

            // Satu query ringan untuk semua ID akun yang muncul di log
            $idAkun = [];
            foreach ($auditRows as $audit) {
                foreach ([$decode($audit['before_json']), $decode($audit['after_json'])] as $nilai) {
                    if (!empty($nilai['customer_user_id'])) {
                        $idAkun[(int) $nilai['customer_user_id']] = true;
                    }
                }
            }
            $namaAkun = [];
            if (!empty($idAkun)) {
                try {
                    $daftarId = implode(',', array_map('intval', array_keys($idAkun)));
                    $q = $koneksi->query("SELECT id_users, username FROM users WHERE id_users IN ($daftarId)");
                    foreach ($q->fetch_all(MYSQLI_ASSOC) as $u) {
                        $namaAkun[(int) $u['id_users']] = $u['username'];
                    }
                } catch (Throwable $e) {
                    error_log('[rabbani] nama akun pada riwayat gagal dimuat: ' . $e->getMessage());
                }
            }

            $format = function ($field, $v) use ($namaAkun, $rp) {
                $v = trim((string) ($v ?? ''));
                if ($field === 'keterangan') {
                    $v = trim(preg_replace('/\s*\|?\s*Catatan:\s*$/i', '', $v));
                }
                if ($v === '') {
                    return '—';
                }
                if (($field === 'biaya' || $field === 'biaya_sparepart') && is_numeric($v)) {
                    return $rp((float) $v);
                }
                if (in_array($field, ['tanggal_masuk', 'tgl_bayar', 'deleted_at'], true)) {
                    if (strpos($v, '0000-00-00') === 0) {
                        return '—';
                    }
                    $waktu = strtotime($v);
                    return $waktu === false ? $v : date('d/m/Y', $waktu);
                }
                if ($field === 'customer_user_id' && ctype_digit($v)) {
                    return isset($namaAkun[(int) $v]) ? '@' . $namaAkun[(int) $v] . ' (#' . $v . ')' : '#' . $v;
                }
                return $v;
            };
            ?>
            <ol class="dtl-log">
            <?php foreach ($auditRows as $audit): ?>
                <?php
                $beforeValues = $decode($audit['before_json']);
                $afterValues = $decode($audit['after_json']);
                $auditChanges = [];
                foreach ($afterValues as $field => $newValue) {
                    $oldValue = $beforeValues[$field] ?? null;
                    $sameValue = in_array($field, ['biaya', 'biaya_sparepart'], true)
                        ? round((float) $oldValue, 2) === round((float) $newValue, 2)
                        : (string) ($oldValue ?? '') === (string) ($newValue ?? '');
                    if (!$sameValue) {
                        $auditChanges[] = [
                            'label' => $logLabel[$field] ?? $field,
                            'old' => $format($field, $oldValue),
                            'new' => $format($field, $newValue),
                        ];
                    }
                }
                $aksi = strtolower((string) $audit['action']);
                [$teksAksi, $warnaAksi] = $logAksi[$aksi] ?? [ucfirst($aksi), 'abu'];
                ?>
                <li class="dtl-log-item">
                    <div class="dtl-log-kepala">
                        <span class="dtl-log-badge dtl-log-<?php echo $warnaAksi; ?>"><?php echo htmlspecialchars($teksAksi); ?></span>
                        <span class="dtl-log-meta"><?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($audit['created_at']))); ?> · oleh <?php echo htmlspecialchars($audit['username'] ?? 'Admin'); ?></span>
                    </div>
                    <p class="dtl-log-alasan"><?php echo htmlspecialchars((string) $audit['reason']); ?></p>
                    <?php if (!empty($auditChanges)): ?>
                        <details<?php echo $aksi === 'created' ? '' : ' open'; ?>>
                            <summary>Rincian (<?php echo count($auditChanges); ?> field)</summary>
                            <div class="dtl-log-gulir">
                                <table class="dtl-log-tabel">
                                    <thead><tr><th>Field</th><th>Sebelumnya</th><th>Menjadi</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($auditChanges as $change): ?>
                                        <tr>
                                            <th scope="row"><?php echo htmlspecialchars($change['label']); ?></th>
                                            <td><?php echo htmlspecialchars($change['old']); ?></td>
                                            <td><strong><?php echo htmlspecialchars($change['new']); ?></strong></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <div class="dtl-footer">
        &copy; 2026 RABBANI COMPUTER &mdash; CYBERNETIC SYSTEM ACTIVE
    </div>
</div>

</body>
</html>
