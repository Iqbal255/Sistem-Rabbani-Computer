<?php
require 'config.php';
require 'includes/customer_auth.php';
require_once 'includes/tracking.php';
require 'includes/constants.php';

$opsiPerJenis = $OPSI_PER_JENIS;

if (get_customer_account_status($koneksi, (int) $_SESSION['user_id']) !== 'approved') {
    header('Location: customer_dashboard.php');
    exit;
}

$error = '';
$formValues = [
    'jenis_barang' => '',
    'merk_model' => '',
    'kelengkapan' => [],
    'kelengkapan_lain' => '',
    'kondisi' => [],
    'kondisi_lain' => '',
];
$normalizeChecklist = static function ($raw, array $allowed): ?array {
    if (!is_array($raw)) {
        return null;
    }

    $values = [];
    foreach ($raw as $value) {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (!in_array($value, $allowed, true)) {
            return null;
        }
        if (!in_array($value, $values, true)) {
            $values[] = $value;
        }
    }

    return $values;
};

$accountStmt = $koneksi->prepare("SELECT nama, no_wa FROM users WHERE id_users = ? AND account_status = 'approved'");
$accountStmt->bind_param('i', $_SESSION['user_id']);
$accountStmt->execute();
$account = $accountStmt->get_result()->fetch_assoc();

if (!$account) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !tracking_csrf_is_valid()) {
    $error = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $jenisRaw = $_POST['jenis_barang'] ?? '';
    $modelRaw = $_POST['merk_model'] ?? '';
    $kelengkapanRaw = $_POST['kelengkapan'] ?? [];
    $jenis = is_string($jenisRaw) ? trim($jenisRaw) : '';
    $model = is_string($modelRaw) ? trim($modelRaw) : '';
    $kelengkapanOptions = $normalizeChecklist($kelengkapanRaw, $opsiPerJenis[$jenis]['kelengkapan'] ?? []);
    $kondisiOptions = $normalizeChecklist($_POST['kondisi'] ?? [], $opsiPerJenis[$jenis]['kondisi'] ?? []);
    $kelengkapanLainRaw = $_POST['kelengkapan_lain'] ?? '';
    $kondisiLainRaw = $_POST['kondisi_lain'] ?? '';
    $kelengkapanLainValid = is_string($kelengkapanLainRaw);
    $kondisiLainValid = is_string($kondisiLainRaw);
    $kelengkapanLain = $kelengkapanLainValid ? trim($kelengkapanLainRaw) : '';
    $kondisiLain = $kondisiLainValid ? trim($kondisiLainRaw) : '';

    $kelengkapanValues = $kelengkapanOptions ?? [];
    if ($kelengkapanLain !== '') {
        $kelengkapanValues[] = $kelengkapanLain;
    }
    $keluhanValues = $kondisiOptions ?? [];
    if ($kondisiLain !== '') {
        $keluhanValues[] = $kondisiLain;
    }
    $kelengkapan = implode(', ', $kelengkapanValues);
    $keluhan = implode(', ', $keluhanValues);

    $formValues = [
        'jenis_barang' => $jenis,
        'merk_model' => $model,
        'kelengkapan' => $kelengkapanOptions ?? [],
        'kelengkapan_lain' => $kelengkapanLain,
        'kondisi' => $kondisiOptions ?? [],
        'kondisi_lain' => $kondisiLain,
    ];

    if ($kelengkapanOptions === null || $kondisiOptions === null || !$kelengkapanLainValid || !$kondisiLainValid) {
        $error = 'Pilihan kelengkapan atau keluhan tidak valid. Muat ulang halaman, lalu coba lagi.';
    } elseif (!in_array($jenis, $OPSI_JENIS_BARANG, true)) {
        $error = 'Pilih jenis barang yang valid.';
    } elseif ($model === '' || strlen($model) > 150) {
        $error = 'Merk/model wajib diisi dan maksimal 150 karakter.';
    } elseif ($keluhan === '') {
        $error = 'Pilih minimal satu keluhan atau isi rincian keluhan.';
    } elseif (strlen($kelengkapan) > 2000 || strlen($kelengkapanLain) > 2000) {
        $error = 'Kelengkapan maksimal 2000 karakter.';
    } elseif (strlen($keluhan) > 5000 || strlen($kondisiLain) > 5000) {
        $error = 'Keluhan maksimal 5000 karakter.';
    } else {
        $customerId = (int) $_SESSION['user_id'];
        $customerName = $account['nama'];
        $customerPhone = $account['no_wa'] ?? '';
        $requestCode = 'REQ-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
        $create = $koneksi->prepare(
            "INSERT INTO service_requests
                (request_code, customer_user_id, nama_pelanggan, no_wa, jenis_barang, merk_model, kelengkapan, keluhan)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $create->bind_param(
            'sissssss',
            $requestCode,
            $customerId,
            $customerName,
            $customerPhone,
            $jenis,
            $model,
            $kelengkapan,
            $keluhan
        );
        $create->execute();
        header('Location: customer_dashboard.php?pengajuan=terkirim');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajukan Servis - Rabbani Computer</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        .psv-card { max-width: 960px; height: auto; min-height: 0; margin: 30px auto 40px; padding: 0; background: var(--surface); border-radius: 14px; box-shadow: var(--shadow-card); overflow: hidden; color: var(--text-primary); }
        .psv-head { padding: 17px 26px; background: var(--brand-red); color: #fff; }
        .psv-card .psv-head h1 { margin: 0; color: #fff; font-size: 1.2rem; font-weight: 600; }
        .psv-card .psv-form { margin: 0; padding: 0; }
        .psv-error { padding: 12px 26px; background: var(--brand-red-soft); color: var(--brand-red-hover); font-size: .86rem; }
        .psv-body { padding: 22px 26px; }
        .psv-section { margin-bottom: 18px; padding: 18px 20px 20px; border: 1px solid var(--border); border-radius: 12px; }
        .psv-card .psv-title { margin: 0 0 16px; padding: 0 0 10px 10px; border-bottom: 1px solid var(--border); box-shadow: inset 3px 0 0 var(--brand-red); font-size: .98rem; font-weight: 700; }
        .psv-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 20px; }
        .psv-group { display: flex; flex-direction: column; min-width: 0; margin: 0; }
        .psv-full { grid-column: 1 / -1; }
        .psv-card .psv-label { margin: 0 0 6px; color: var(--text-primary); font-size: .85rem; font-weight: 700; text-transform: none; letter-spacing: 0; }
        .psv-card .psv-input { width: 100%; min-height: 42px; box-sizing: border-box; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #1f2937; font: inherit; font-size: .92rem; }
        .psv-card .psv-input:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, .2); }
        .psv-card .psv-input[readonly] { background: #f1f5f9; border-color: var(--border); color: #475569; cursor: default; }
        .psv-checks { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 8px; }
        .psv-checks[hidden], .psv-checks:empty { display: none; }
        .psv-card .psv-checks label { display: inline-flex; align-items: center; gap: 8px; min-height: 42px; box-sizing: border-box; margin: 0; padding: 8px 13px; border: 1px solid #cbd5e1; border-radius: 10px; background: #fff; color: #1f2937; font-size: .87rem; font-weight: 500; text-transform: none; letter-spacing: 0; cursor: pointer; user-select: none; }
        .psv-card .psv-checks label:hover { border-color: #60a5fa; }
        .psv-card .psv-checks label:has(input:checked) { border-color: #3b82f6; background: #eff6ff; color: #1e3a8a; font-weight: 600; }
        .psv-card .psv-checks label:has(input:focus-visible) { outline: 2px solid #3b82f6; outline-offset: 2px; }
        .psv-checks input { width: 17px; height: 17px; margin: 0; accent-color: #2563eb; }
        .psv-estimasi { padding: 16px 20px; border: 1px solid #bfdbfe; border-left: 4px solid #2563eb; border-radius: 10px; background: #eff6ff; color: #1e3a8a; transition: background-color .4s, box-shadow .4s; }
        .psv-estimasi span { display: block; font-size: .82rem; font-weight: 600; }
        .psv-estimasi strong { display: block; margin: 3px 0 8px; font-size: 1.45rem; font-variant-numeric: tabular-nums; }
        .psv-card .psv-estimasi p { margin: 3px 0 0; color: #475569; font-size: .8rem; }
        .psv-estimasi.psv-berubah { background: #dbeafe; box-shadow: 0 0 0 4px rgba(59, 130, 246, .25); }
        .psv-foot { display: flex; justify-content: space-between; gap: 12px; margin: 0; padding: 16px 26px; border-top: 1px solid var(--border); background: var(--surface-muted); }
        .psv-card .psv-btn { display: inline-flex; justify-content: center; align-items: center; min-height: 44px; box-sizing: border-box; padding: 10px 22px; border: 1px solid transparent; border-radius: 8px; font: inherit; font-size: .9rem; font-weight: 600; text-decoration: none; cursor: pointer; }
        .psv-card .psv-back { border-color: #cbd5e1; background: #fff; color: #334155; }
        .psv-card .psv-save { min-width: 200px; background: var(--brand-red); color: #fff; }
        .psv-card .psv-btn:hover { filter: brightness(.95); }
        .psv-card .psv-btn:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
        @media (max-width: 767px) {
            .psv-card { margin: 16px 12px 28px; }
            .psv-head, .psv-body, .psv-foot, .psv-error { padding-left: 14px; padding-right: 14px; }
            .psv-section { padding: 14px; }
            .psv-grid { grid-template-columns: minmax(0, 1fr); }
            .psv-foot { flex-direction: column-reverse; }
            .psv-card .psv-save { min-width: 0; }
        }
    </style>
</head>
<body>
    <?php $accountStatus = 'approved'; require 'includes/navbar.php'; ?>
    <div class="psv-card">
        <div class="psv-head">
            <h1>Pengajuan Servis Online</h1>
        </div>

        <?php if ($error !== ''): ?>
            <div class="psv-error" role="alert"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" class="psv-form">
            <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
            <div class="psv-body">
                <section class="psv-section">
                    <h2 class="psv-title">Info Pelanggan</h2>
                    <div class="psv-grid">
                    <div class="form-group psv-group">
                        <label for="nama" class="psv-label">Nama Pelanggan</label>
                        <input id="nama" type="text" value="<?php echo htmlspecialchars($account['nama']); ?>" class="form-control psv-input" readonly>
                    </div>
                    <div class="form-group psv-group">
                        <label for="no_wa" class="psv-label">Nomor WhatsApp</label>
                        <input id="no_wa" type="text" value="<?php echo htmlspecialchars($account['no_wa'] ?? ''); ?>" class="form-control psv-input" readonly>
                    </div>
                    </div>
                </section>
                <section class="psv-section">
                    <h2 class="psv-title">Detail Perangkat &amp; Keluhan</h2>
                    <div class="psv-grid">
                    <div class="form-group psv-group">
                        <label for="jenis_barang" class="psv-label">Jenis Barang *</label>
                        <select id="jenis_barang" name="jenis_barang" class="form-control psv-input" required>
                            <option value="">-- Pilih Jenis Barang --</option>
                            <?php foreach ($OPSI_JENIS_BARANG as $jenisOption): ?>
                                <option value="<?php echo htmlspecialchars($jenisOption); ?>" <?php echo $formValues['jenis_barang'] === $jenisOption ? 'selected' : ''; ?>><?php echo htmlspecialchars($jenisOption); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group psv-group">
                        <label for="merk_model" class="psv-label">Merk / Model / Tipe *</label>
                        <input id="merk_model" name="merk_model" value="<?php echo htmlspecialchars($formValues['merk_model']); ?>" maxlength="150" required placeholder="Contoh: Asus ROG / iPhone 11 / Epson L3210" class="form-control psv-input" autocomplete="off">
                    </div>
                    <div class="form-group psv-group psv-full">
                        <label for="kelengkapan_lain" class="psv-label">Kelengkapan</label>
                        <div class="checkbox-group psv-checks" id="opsi_kelengkapan" hidden></div>
                        <input id="kelengkapan_lain" type="text" name="kelengkapan_lain" value="<?php echo htmlspecialchars($formValues['kelengkapan_lain']); ?>" maxlength="2000" class="form-control psv-input">
                    </div>
                    <div class="form-group psv-group psv-full">
                        <label for="kondisi_lain" class="psv-label">Keluhan / Gejala Kerusakan *</label>
                        <div class="checkbox-group psv-checks" id="opsi_kondisi" hidden></div>
                        <input id="kondisi_lain" type="text" name="kondisi_lain" value="<?php echo htmlspecialchars($formValues['kondisi_lain']); ?>" maxlength="5000" class="form-control psv-input">
                    </div>
                    </div>
                </section>
                <div class="psv-estimasi" id="psv-estimasi" aria-live="polite">
                    <span>Estimasi biaya awal</span>
                    <strong id="estimasi_awal">Ditentukan setelah pengecekan</strong>
                    <p>Estimasi belum termasuk sparepart dan dapat berubah setelah pengecekan.</p>
                    <p>Pengajuan akan masuk antrean review dan belum menjadi nota resmi sampai diterima admin.</p>
                </div>
            </div>
            <div class="psv-foot">
                <a href="customer_dashboard.php" class="psv-btn psv-back">← Kembali</a>
                <button class="psv-btn psv-save" type="submit">Kirim Pengajuan</button>
            </div>
        </form>
    </div>
    <footer class="footer"><p>&copy; <?php echo date('Y'); ?> Rabbani Computer &mdash; Anda Senang, Kami Senang</p></footer>
    <?php
    $terpilih = ['kelengkapan' => $formValues['kelengkapan'], 'kondisi' => $formValues['kondisi']];
    $keluhanWajib = true;
    require 'includes/checklist_js.php';
    ?>
    <script>
    (function () {
        // Kilau singkat saat nominal estimasi berubah
        var nilai = document.getElementById('estimasi_awal');
        var kotak = document.getElementById('psv-estimasi');
        var terakhir = nilai.textContent;
        var jeda;
        new MutationObserver(function () {
            if (nilai.textContent === terakhir) return;
            terakhir = nilai.textContent;
            kotak.classList.add('psv-berubah');
            clearTimeout(jeda);
            jeda = setTimeout(function () { kotak.classList.remove('psv-berubah'); }, 1200);
        }).observe(nilai, { childList: true, characterData: true, subtree: true });
    }());
    </script>
</body>
</html>