<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/tracking.php';
require 'includes/constants.php';

$pesan_error = '';
$sukses = false;
$akun_pelanggan = get_customer_accounts($koneksi);
// Hanya pratinjau. Nomor final dihitung ulang di dalam lock saat data disimpan,
// sehingga dua admin yang menyimpan bersamaan tidak mendapat nomor yang sama.
$nota_otomatis = next_tracking_service_number($koneksi);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !tracking_csrf_is_valid()) {
    $pesan_error = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $no_nota       = '';
    $tanggal_masuk = post_str('tanggal_masuk');
    $nama_pelanggan= post_str('nama_pelanggan');
    $no_wa         = post_str('no_wa');
    $jenis_barang  = post_str('jenis_barang');
    $merk_model    = post_str('merk_model');
    
    // Gabungkan Checkbox Kelengkapan
    $kelengkapan_arr = checklist_post('kelengkapan', $jenis_barang);
    $kelengkapan_lain = post_str('kelengkapan_lain');
    if (!empty($kelengkapan_lain)) { $kelengkapan_arr[] = $kelengkapan_lain; }
    $kelengkapan = implode(', ', $kelengkapan_arr);

    // Gabungkan Checkbox Kondisi
    $kondisi_arr = checklist_post('kondisi', $jenis_barang);
    $kondisi_lain = post_str('kondisi_lain');
    if (!empty($kondisi_lain)) { $kondisi_arr[] = $kondisi_lain; }
    $catatan_kondisi = implode(', ', $kondisi_arr);

    $statusRaw     = $_POST['status'] ?? '';
    $status        = is_string($statusRaw) ? trim($statusRaw) : '';
    $biaya         = 0;
    $biayaValid    = parse_tracking_amount($_POST['biaya'] ?? '', $biaya);
    $garansi       = post_str('garansi');
    $tglBayarRaw   = $_POST['tgl_bayar'] ?? '';
    $tgl_bayar     = is_string($tglBayarRaw) && $tglBayarRaw !== '' ? $tglBayarRaw : null;
    
    // Gabungkan catatan tambahan dan kondisi
    $input_keterangan = post_str('keterangan');
    $keterangan    = (!empty($catatan_kondisi) ? "Kondisi: " . $catatan_kondisi . " | " : "") . "Catatan: " . $input_keterangan;
    
    $teknisi       = post_str('teknisi');
    $customerUserIdRaw = $_POST['customer_user_id'] ?? '';
    $customerUserIdValid = is_string($customerUserIdRaw)
        && ($customerUserIdRaw === '' || (ctype_digit($customerUserIdRaw) && (int) $customerUserIdRaw > 0));
    $customerUserId = $customerUserIdRaw !== '' && $customerUserIdValid ? (int) $customerUserIdRaw : null;
    $catatanPelangganRaw = $_POST['catatan_pelanggan'] ?? '';
    $catatanPelanggan = is_string($catatanPelangganRaw) ? trim($catatanPelangganRaw) : '';

    if (empty($nama_pelanggan) || empty($jenis_barang)) {
        $pesan_error = "Nama Pelanggan dan Jenis Barang wajib diisi!";
    } elseif (!is_tracking_date_valid($tanggal_masuk) || !is_tracking_date_valid($tgl_bayar ?? '', true)) {
        $pesan_error = "Tanggal masuk atau pembayaran tidak valid.";
    } elseif (!$biayaValid || $biaya < 0) {
        $pesan_error = "Biaya harus berupa angka rupiah yang tidak negatif.";
    } elseif (!in_array($status, $OPSI_STATUS, true)) {
        $pesan_error = "Status service tidak valid.";
    } elseif (!$customerUserIdValid || !validate_customer_account($koneksi, $customerUserId)) {
        $pesan_error = "Akun pelanggan yang dipilih tidak valid.";
    } else {
        $biaya = estimasi_terkunci($jenis_barang, $kondisi_arr) ?? $biaya;
        $numberLockAcquired = false;
        try {
            $numberLockAcquired = acquire_tracking_number_lock($koneksi);
            if (!$numberLockAcquired) {
                throw new RuntimeException('Nomor nota sedang digunakan. Coba simpan lagi.');
            }

            $koneksi->begin_transaction();
            $no_nota = next_tracking_service_number($koneksi);
            $stmt = $koneksi->prepare("INSERT INTO services (no_nota, tanggal_masuk, nama_pelanggan, no_wa, jenis_barang, merk_model, kelengkapan, status, biaya, garansi, tgl_bayar, keterangan, teknisi, customer_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssssssdssssi", $no_nota, $tanggal_masuk, $nama_pelanggan, $no_wa, $jenis_barang, $merk_model, $kelengkapan, $status, $biaya, $garansi, $tgl_bayar, $keterangan, $teknisi, $customerUserId);
            $stmt->execute();
            $serviceId = $koneksi->insert_id;
            $createdStmt = $koneksi->prepare("SELECT * FROM services WHERE id_services = ?");
            $createdStmt->bind_param('i', $serviceId);
            $createdStmt->execute();
            $createdService = $createdStmt->get_result()->fetch_assoc();
            if (!$createdService) {
                throw new RuntimeException('Nota tersimpan tetapi snapshot audit tidak dapat dibaca.');
            }
            record_service_status_update($koneksi, $serviceId, $status, $catatanPelanggan, (int) $_SESSION['user_id']);
            record_service_audit(
                $koneksi,
                $serviceId,
                'created',
                'Nota service dibuat.',
                null,
                service_audit_snapshot($createdService),
                (int) $_SESSION['user_id']
            );
            $koneksi->commit();
            $sukses = true;
            $nota_otomatis = $no_nota;
        } catch (mysqli_sql_exception | RuntimeException $e) {
            $koneksi->rollback();
            $pesan_error = 'Gagal menyimpan nota: ' . public_error_message($e, 'terjadi kesalahan pada database.');
        } finally {
            if ($numberLockAcquired) {
                release_tracking_number_lock($koneksi);
            }
        }
    }
}

$judul_halaman = 'Tambah Nota Service';
require 'includes/header.php';
?>

<!-- Panggil SweetAlert2 CDN untuk Pop-up Modern -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.1/dist/sweetalert2.all.min.js"></script>

<style>
    .tbh-wrap { max-width: 1040px; margin: 10px auto 40px; background: var(--surface); border-radius: 14px; box-shadow: var(--shadow-card); overflow: hidden; color: var(--text-primary); }
    .tbh-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 16px 28px; background: var(--brand-red); color: #fff; }
    .tbh-head h2 { margin: 0; font-size: 1.2rem; font-weight: 600; }
    .tbh-head a { color: #fff; font-size: .85rem; text-decoration: none; white-space: nowrap; }
    .tbh-body { padding: 22px 28px; }
    .tbh-section { margin: 0 0 18px; padding: 18px 20px 20px; border: 1px solid var(--border); border-radius: 12px; }
    .tbh-section:last-child { margin-bottom: 0; }
    .tbh-title { margin: 0 0 16px; padding: 0 0 10px 10px; border-bottom: 1px solid var(--border); font-size: .98rem; font-weight: 700; box-shadow: inset 3px 0 0 var(--brand-red); }
    .tbh-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 20px; }
    .tbh-group { display: flex; flex-direction: column; min-width: 0; }
    .tbh-full { grid-column: 1 / -1; }
    .tbh-label { margin-bottom: 6px; font-size: .85rem; font-weight: 700; color: var(--text-primary); }
    .tbh-wrap .tbh-input { width: 100%; box-sizing: border-box; min-height: 42px; padding: 9px 12px; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; color: #1f2937; font: inherit; font-size: .92rem; transition: border-color .15s, box-shadow .15s; }
    .tbh-wrap textarea.tbh-input { resize: vertical; }
    .tbh-wrap .tbh-input:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, .2); }
    .tbh-wrap .tbh-input[readonly] { background: #f1f5f9; }
    .tbh-wrap .tbh-biaya { background: #eff6ff; border-color: #93c5fd; font-size: 1.05rem; font-weight: 700; font-variant-numeric: tabular-nums; }
    .tbh-wrap .tbh-biaya[readonly] { background: #dbeafe; border-style: dashed; color: #1e3a8a; cursor: not-allowed; }
    .tbh-hint { margin-top: 5px; color: var(--text-secondary); }
    .tbh-checks { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 8px; }
    .tbh-checks:empty { display: none; }
    .tbh-checks label { display: inline-flex; align-items: center; gap: 8px; min-height: 40px; margin: 0; padding: 7px 13px; background: #fff; border: 1px solid #cbd5e1; border-radius: 10px; color: #1f2937; font-size: .87rem; font-weight: 500; text-transform: none; cursor: pointer; user-select: none; }
    .tbh-checks label:hover { border-color: #60a5fa; }
    .tbh-checks label:has(input:checked) { background: #eff6ff; border-color: #3b82f6; color: #1e3a8a; font-weight: 600; }
    .tbh-checks label:has(input:focus-visible) { outline: 2px solid #3b82f6; outline-offset: 2px; }
    .tbh-checks input { width: 16px; height: 16px; margin: 0; accent-color: #2563eb; }
    .tbh-foot { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); gap: 12px; padding: 16px 28px; background: var(--surface-muted); border-top: 1px solid var(--border); }
    .tbh-btn { display: flex; justify-content: center; align-items: center; min-height: 44px; box-sizing: border-box; padding: 10px 18px; border: 1px solid transparent; border-radius: 8px; font: inherit; font-size: .9rem; font-weight: 600; text-decoration: none; cursor: pointer; }
    .tbh-back { background: #fff; border-color: #cbd5e1; color: #334155; }
    .tbh-save { background: var(--brand-red); color: #fff; }
    .tbh-btn:hover { filter: brightness(.95); }
    .tbh-btn:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
    @media (max-width: 767px) {
        .tbh-head, .tbh-body, .tbh-foot { padding-left: 14px; padding-right: 14px; }
        .tbh-section { padding: 14px; }
        .tbh-grid, .tbh-foot { grid-template-columns: minmax(0, 1fr); }
    }
</style>

<div class="tbh-wrap">
    <div class="tbh-head">
        <h2>Tambah Nota Service Baru</h2>
        <a href="index.php">← Kembali</a>
    </div>

    <?php if (!empty($pesan_error)): ?>
        <div style="background: var(--brand-red-soft); color: var(--brand-red-hover); padding: 12px 25px; font-size: 0.85rem; border-bottom: 1px solid #bfdbfe;">
            <?php echo htmlspecialchars($pesan_error); ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
        <div class="tbh-body">
            <section class="tbh-section">
                <h3 class="tbh-title">Info Nota &amp; Pelanggan</h3>
                <div class="tbh-grid">
                <div class="form-group tbh-group">
                    <label class="tbh-label">No. Nota *</label>
                    <input type="text" value="<?php echo htmlspecialchars($nota_otomatis); ?>" class="form-control tbh-input" readonly>
                </div>
                
                <div class="form-group tbh-group">
                    <label class="tbh-label">Tanggal Masuk *</label>
                    <input type="date" name="tanggal_masuk" value="<?php echo date('Y-m-d'); ?>" class="form-control tbh-input" required>
                </div>

                <div class="form-group tbh-group">
                    <label class="tbh-label">Nama Pelanggan *</label>
                    <input type="text" name="nama_pelanggan" placeholder="Nama lengkap pelanggan" class="form-control tbh-input" required autocomplete="off">
                </div>

                <div class="form-group tbh-group">
                    <label class="tbh-label">Nomor WhatsApp</label>
                    <input type="text" name="no_wa" placeholder="08xxxxxxxxxx" class="form-control tbh-input" autocomplete="off">
                </div>

                <div class="form-group tbh-group tbh-full">
                    <label class="tbh-label">Akun tracking pelanggan</label>
                    <select name="customer_user_id" class="form-control tbh-input">
                        <option value="">-- Tidak dihubungkan --</option>
                        <?php foreach ($akun_pelanggan as $akun): ?>
                            <option value="<?php echo (int) $akun['id_users']; ?>"><?php echo htmlspecialchars($akun['nama'] . ' (' . $akun['username'] . ')'); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (empty($akun_pelanggan)): ?>
                        <small class="tbh-hint">Akun pelanggan harus mendaftar online dan disetujui admin melalui menu Persetujuan Akun.</small>
                    <?php endif; ?>
                </div>

                </div>
            </section>

            <section class="tbh-section">
                <h3 class="tbh-title">Perangkat &amp; Keluhan</h3>
                <div class="tbh-grid">
                <div class="form-group tbh-group">
                    <label class="tbh-label">Jenis Barang *</label>
                    <select id="jenis_barang" name="jenis_barang" class="form-control tbh-input" required>
                        <option value="">-- Pilih Jenis Barang --</option>
                        <?php foreach ($OPSI_JENIS_BARANG as $jenisOption): ?>
                            <option value="<?php echo htmlspecialchars($jenisOption); ?>" <?php echo ($_POST['jenis_barang'] ?? '') === $jenisOption ? 'selected' : ''; ?>><?php echo htmlspecialchars($jenisOption); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group tbh-group">
                    <label class="tbh-label">Merk / Model / Tipe</label>
                    <input type="text" name="merk_model" placeholder="Contoh: Asus ROG / iPhone 11 / Epson L3210" class="form-control tbh-input" autocomplete="off">
                </div>

                <div class="form-group tbh-group tbh-full">
                    <label class="tbh-label">Kelengkapan</label>
                    <div class="checkbox-group tbh-checks" id="opsi_kelengkapan" hidden></div>
                    <input type="text" id="kelengkapan_lain" name="kelengkapan_lain" value="<?php echo htmlspecialchars(post_str('kelengkapan_lain')); ?>" placeholder="Kelengkapan lain (opsional)" class="form-control tbh-input">
                </div>

                <div class="form-group tbh-group tbh-full">
                    <label class="tbh-label">Kondisi Saat Diterima / Keluhan</label>
                    <div class="checkbox-group tbh-checks" id="opsi_kondisi" hidden></div>
                    <input type="text" id="kondisi_lain" name="kondisi_lain" value="<?php echo htmlspecialchars(post_str('kondisi_lain')); ?>" placeholder="Kondisi fisik lain / keluhan rinci..." class="form-control tbh-input">
                </div>
    </div>
            </section>

            <section class="tbh-section">
                <h3 class="tbh-title">Status, Biaya &amp; Garansi</h3>
                <div class="tbh-grid">
                <div class="form-group tbh-group">
                    <label class="tbh-label">Status Service *</label>
                    <select name="status" class="form-control tbh-input" required>
                        <?php foreach ($OPSI_STATUS as $statusOption): ?>
                            <option value="<?php echo htmlspecialchars($statusOption); ?>" <?php echo $statusOption === 'Diterima' ? 'selected' : ''; ?>><?php echo htmlspecialchars($statusOption); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group tbh-group">
                    <label class="tbh-label">Estimasi Biaya (Rp)</label>
                    <input type="number" id="biaya" name="biaya" value="<?php echo htmlspecialchars(post_str('biaya') ?: '0'); ?>" class="form-control tbh-input tbh-biaya" required>
                </div>

                <div class="form-group tbh-group">
                    <label class="tbh-label">Garansi</label>
                    <select name="garansi" class="form-control tbh-input">
                        <option value="1 Bulan">1 Bulan</option>
                        <option value="2 Minggu">2 Minggu</option>
                        <option value="1 Minggu">1 Minggu</option>
                        <option value="Tidak Ada" selected>Tidak Ada</option>
                    </select>
                </div>

                <div class="form-group tbh-group">
                    <label class="tbh-label">Tanggal Pembayaran / Ambil</label>
                    <input type="date" name="tgl_bayar" class="form-control tbh-input">
                </div>

                </div>
            </section>

            <section class="tbh-section">
                <h3 class="tbh-title">Catatan &amp; Teknisi</h3>
                <div class="tbh-grid">
                <div class="form-group tbh-group tbh-full">
                    <label class="tbh-label">Keterangan / Catatan Service</label>
                    <textarea name="keterangan" rows="2" placeholder="Catatan tambahan teknisi..." class="form-control tbh-input"></textarea>
                </div>

                <div class="form-group tbh-group tbh-full">
                    <label class="tbh-label">Pembaruan untuk pelanggan (opsional)</label>
                    <textarea name="catatan_pelanggan" rows="2" placeholder="Catatan ini akan terlihat pada timeline pelanggan." class="form-control tbh-input"></textarea>
                </div>

                <div class="form-group tbh-group tbh-full">
                    <label class="tbh-label">Teknisi / Diterima Oleh</label>
                    <input type="text" name="teknisi" placeholder="Nama penerima / teknisi" class="form-control tbh-input" autocomplete="off">
                </div>
            </div>
            </section>
        </div>

        <div class="tbh-foot">
            <a href="index.php" class="tbh-btn tbh-back">← Kembali</a>
            <button type="submit" class="tbh-btn tbh-save">Simpan Data</button>
        </div>
    </form>
</div>

<?php if ($sukses): ?>
<script>
    // Pop-up modern otomatis muncul dan langsung mengarah ke halaman index tanpa perlu klik OK
    Swal.fire({
        icon: 'success',
        title: 'Berhasil!',
        text: 'Data service berhasil disimpan!',
        timer: 1500, // Otomatis tertutup dalam 1.5 detik
        showConfirmButton: false,
        background: '#ffffff',
        color: '#242424'
    }).then(() => {
        window.location = 'index.php';
    });
</script>
<?php endif; ?>

<?php
$terpilih = [
    'kelengkapan' => checklist_post('kelengkapan', post_str('jenis_barang')),
    'kondisi' => checklist_post('kondisi', post_str('jenis_barang')),
];
$keluhanWajib = false;
require 'includes/checklist_js.php';
require 'includes/footer.php';
?>