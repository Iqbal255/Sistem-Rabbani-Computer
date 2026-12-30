<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/tracking.php';
require 'includes/constants.php';

$pesan_error = '';
$akun_pelanggan = get_customer_accounts($koneksi);
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$loadStmt = $koneksi->prepare("SELECT * FROM services WHERE id_services = ? AND deleted_at IS NULL");
$loadStmt->bind_param('i', $id);
$loadStmt->execute();
$data = $loadStmt->get_result()->fetch_assoc();

if (!$data) {
    echo "<script>window.location='index.php';</script>";
    exit;
}

$finalized = in_array($data['status'] ?? '', ['Selesai', 'Sudah Diambil'], true) || !empty($data['tgl_bayar']);

// Pisahkan data tersimpan menjadi checkbox, teks lain, dan catatan.
[$db_kondisi_str, $murni_catatan] = pisah_keterangan($data['keterangan'] ?? '');
$jenisBarangSaatIni = $data['jenis_barang'] ?? '';
$opsiSaatIni = $OPSI_PER_JENIS[$jenisBarangSaatIni] ?? [];
[$kelDipilih, $val_kelengkapan_lain] = pisah_checklist($data['kelengkapan'] ?? '', $opsiSaatIni['kelengkapan'] ?? []);
[$konDipilih, $val_kondisi_lain] = pisah_checklist($db_kondisi_str, $opsiSaatIni['kondisi'] ?? []);

$jenisTersimpan = $jenisBarangSaatIni;
$konTersimpan = $konDipilih;
$val_biaya = angka_input($data['biaya'] ?? 0);
$val_sparepart = (string) (int) ($data['biaya_sparepart'] ?? 0);
$val_ket_sparepart = (string) ($data['keterangan_sparepart'] ?? '');

// Setelah submit (mis. gagal validasi), tampilkan kembali isian admin.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $jenisBarangSaatIni = post_str('jenis_barang');
    $kelDipilih = checklist_post('kelengkapan', $jenisBarangSaatIni);
    $konDipilih = checklist_post('kondisi', $jenisBarangSaatIni);
    $val_kelengkapan_lain = post_str('kelengkapan_lain');
    $val_kondisi_lain = post_str('kondisi_lain');
    $val_biaya = post_str('biaya');
    $val_sparepart = post_str('biaya_sparepart');
    $val_ket_sparepart = post_str('keterangan_sparepart');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !tracking_csrf_is_valid()) {
    $pesan_error = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tanggal_masuk  = post_str('tanggal_masuk');
    $nama_pelanggan = post_str('nama_pelanggan');
    $no_wa         = post_str('no_wa');
    $jenis_barang  = post_str('jenis_barang');
    $merk_model    = post_str('merk_model');
    
    // Simpan Kelengkapan
    $kelengkapan_arr = checklist_post('kelengkapan', $jenis_barang);
    $kelengkapan_lain = post_str('kelengkapan_lain');
    if (!empty($kelengkapan_lain)) { $kelengkapan_arr[] = $kelengkapan_lain; }
    $kelengkapan = implode(', ', $kelengkapan_arr);

    // Simpan Kondisi
    $kondisi_arr = checklist_post('kondisi', $jenis_barang);
    $kondisi_lain = post_str('kondisi_lain');
    if (!empty($kondisi_lain)) { $kondisi_arr[] = $kondisi_lain; }
    $catatan_kondisi = implode(', ', $kondisi_arr);

    $statusRaw     = $_POST['status'] ?? '';
    $status        = is_string($statusRaw) ? trim($statusRaw) : '';
    
    $biaya         = 0;
    $biayaValid    = parse_tracking_amount($_POST['biaya'] ?? '', $biaya);
    
    $sparepartInput = post_str('biaya_sparepart');
    $sparepart     = 0;
    $sparepartValid = $sparepartInput === '' || parse_tracking_amount($sparepartInput, $sparepart);
    $ketSparepart  = post_str('keterangan_sparepart') ?: null;
    $kondisiDipilih = checklist_post('kondisi', $jenis_barang);
    $berubahKeluhan = $jenis_barang !== $jenisTersimpan
        || array_diff($kondisiDipilih, $konTersimpan) || array_diff($konTersimpan, $kondisiDipilih);
    $terkunci = estimasi_terkunci($jenis_barang, $kondisiDipilih, (float) ($data['biaya'] ?? 0), $berubahKeluhan, $finalized);
    if ($terkunci !== null) { $biaya = $terkunci; $biayaValid = true; }

    $garansi       = post_str('garansi');
    $tglBayarRaw   = $_POST['tgl_bayar'] ?? '';
    $tgl_bayar     = is_string($tglBayarRaw) && $tglBayarRaw !== '' ? $tglBayarRaw : null;
    
    $input_keterangan = post_str('keterangan');
    // Menggabungkan kembali secara rapi saat disimpan ke database
    $keterangan    = (!empty($catatan_kondisi) ? "Kondisi: " . $catatan_kondisi . " | " : "") . "Catatan: " . $input_keterangan;
    
    $teknisi       = post_str('teknisi');
    $customerUserIdRaw = $_POST['customer_user_id'] ?? '';
    $customerUserIdValid = is_string($customerUserIdRaw)
        && ($customerUserIdRaw === '' || (ctype_digit($customerUserIdRaw) && (int) $customerUserIdRaw > 0));
    $customerUserId = $customerUserIdRaw !== '' && $customerUserIdValid ? (int) $customerUserIdRaw : null;
    $catatanPelangganRaw = $_POST['catatan_pelanggan'] ?? '';
    $catatanPelanggan = is_string($catatanPelangganRaw) ? trim($catatanPelangganRaw) : '';
    $alasanPerubahanRaw = $_POST['alasan_perubahan'] ?? '';
    $alasanPerubahan = is_string($alasanPerubahanRaw) ? trim($alasanPerubahanRaw) : '';

    $beforeAudit = service_audit_snapshot($data);
    $afterAudit = service_audit_snapshot([
        'no_nota' => $data['no_nota'],
        'tanggal_masuk' => $tanggal_masuk,
        'nama_pelanggan' => $nama_pelanggan,
        'no_wa' => $no_wa,
        'jenis_barang' => $jenis_barang,
        'merk_model' => $merk_model,
        'kelengkapan' => $kelengkapan,
        'status' => $status,
        'biaya' => $biaya,
        'garansi' => $garansi,
        'tgl_bayar' => $tgl_bayar,
        'keterangan' => $keterangan,
        'teknisi' => $teknisi,
        'customer_user_id' => $customerUserId,
        'deleted_at' => $data['deleted_at'] ?? null,
    ]);
    $beforeAudit['biaya_sparepart'] = (int) ($data['biaya_sparepart'] ?? 0);
    $beforeAudit['keterangan_sparepart'] = $data['keterangan_sparepart'] ?? null;
    $afterAudit['biaya_sparepart'] = (int) round((float) $sparepart);
    $afterAudit['keterangan_sparepart'] = $ketSparepart;
    $changedFields = [];
    foreach ($afterAudit as $field => $newValue) {
        $oldValue = $beforeAudit[$field] ?? null;
        $sameValue = $field === 'biaya'
            ? round((float) $oldValue, 2) === round((float) $newValue, 2)
            : (string) ($oldValue ?? '') === (string) ($newValue ?? '');
        if (!$sameValue) {
            $changedFields[] = $field;
        }
    }
    $finalizedFields = [
        'tanggal_masuk', 'nama_pelanggan', 'no_wa', 'jenis_barang', 'merk_model',
        'kelengkapan', 'status', 'biaya', 'biaya_sparepart', 'tgl_bayar', 'customer_user_id',
    ];
    $finalizedCorrection = $finalized && (bool) array_intersect($changedFields, $finalizedFields);
    $finalizedConfirmation = ($_POST['konfirmasi_koreksi_final'] ?? '') === '1';

    if (empty($nama_pelanggan) || empty($jenis_barang)) {
        $pesan_error = "Nama Pelanggan dan Jenis Barang wajib diisi!";
    } elseif (!is_tracking_date_valid($tanggal_masuk) || !is_tracking_date_valid($tgl_bayar ?? '', true)) {
        $pesan_error = "Tanggal masuk atau pembayaran tidak valid.";
    } elseif (!$biayaValid || $biaya < 0) {
        $pesan_error = "Biaya harus berupa angka rupiah yang tidak negatif.";
    } elseif (!$sparepartValid || $sparepart < 0 || $sparepart > 2147483647) {
        $pesan_error = "Biaya sparepart harus berupa angka rupiah yang tidak negatif.";
    } elseif (strlen((string) $ketSparepart) > 255) {
        $pesan_error = "Keterangan sparepart maksimal 255 karakter.";
    } elseif (!$customerUserIdValid || !validate_customer_account($koneksi, $customerUserId)) {
        $pesan_error = "Akun pelanggan yang dipilih tidak valid.";
    } elseif (!in_array($status, $OPSI_STATUS, true)) {
        $pesan_error = "Status service tidak valid.";
    } elseif (!empty($changedFields) && strlen($alasanPerubahan) < 8) {
        $pesan_error = "Jelaskan alasan perubahan (minimal 8 karakter) agar koreksi tercatat.";
    } elseif ($finalizedCorrection && !$finalizedConfirmation) {
        $pesan_error = "Konfirmasi koreksi nota yang sudah selesai/diambil sebelum menyimpan.";
    } else {
        $stmt = $koneksi->prepare("UPDATE services SET tanggal_masuk=?, nama_pelanggan=?, no_wa=?, jenis_barang=?, merk_model=?, kelengkapan=?, status=?, biaya=?, biaya_sparepart=?, keterangan_sparepart=?, garansi=?, tgl_bayar=?, keterangan=?, teknisi=?, customer_user_id=? WHERE id_services=? AND deleted_at IS NULL");
        $sparepartSimpan = (int) round((float) $sparepart);
        $stmt->bind_param("sssssssdisssssii", $tanggal_masuk, $nama_pelanggan, $no_wa, $jenis_barang, $merk_model, $kelengkapan, $status, $biaya, $sparepartSimpan, $ketSparepart, $garansi, $tgl_bayar, $keterangan, $teknisi, $customerUserId, $id);

        $koneksi->begin_transaction();
        try {
            $stmt->execute();
            if (!empty($changedFields)) {
                record_service_audit($koneksi, $id, 'updated', $alasanPerubahan, $beforeAudit, $afterAudit, (int) $_SESSION['user_id']);
            }
            if ($status !== $data['status'] || $catatanPelanggan !== '') {
                record_service_status_update($koneksi, $id, $status, $catatanPelanggan, (int) $_SESSION['user_id']);
            }
            $koneksi->commit();
            echo "<script>window.location='index.php';</script>";
            exit;
        } catch (mysqli_sql_exception | RuntimeException $e) {
            $koneksi->rollback();
            $pesan_error = 'Gagal memperbarui nota: ' . public_error_message($e, 'terjadi kesalahan pada database.');
        }
    }
}

$judul_halaman = 'Edit Nota Service';
require 'includes/header.php';
?>

<style>
    .form-container {
        max-width: 950px;
        margin: 10px auto 40px auto;
        background: var(--surface);
        border-radius: 12px;
        box-shadow: var(--shadow-card);
        overflow: hidden;
        color: var(--text-primary);
    }

    .form-header {
        background: var(--brand-red);
        color: #ffffff;
        padding: 15px 25px;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .form-header h2 {
        font-size: 1.2rem;
        font-weight: 600;
        margin: 0;
    }

    .form-body {
        padding: 25px;
    }

    .form-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 15px 20px;
    }

    .form-group {
        display: flex;
        flex-direction: column;
    }

    .form-group.full-width {
        grid-column: span 2;
    }

    .form-group label {
        font-size: 0.75rem;
        text-transform: uppercase;
        color: var(--text-secondary);
        font-weight: 600;
        margin-bottom: 5px;
        letter-spacing: 0.5px;
    }

    .form-control {
        width: 100%;
        padding: 8px 12px;
        background: var(--surface-muted);
        border: 1px solid var(--border);
        border-radius: 6px;
        color: var(--text-primary);
        font-size: 0.9rem;
    }

    .form-control:focus {
        outline: none;
        border-color: var(--brand-red);
        background: var(--surface);
        box-shadow: 0 0 0 3px rgba(30,58,138,0.12);
    }

    .checkbox-group {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        background: var(--surface-muted);
        border: 1px solid var(--border);
        padding: 10px 12px;
        border-radius: 6px;
    }

    .checkbox-group label {
        font-size: 0.85rem;
        text-transform: none;
        color: var(--text-primary);
        font-weight: 500;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        cursor: pointer;
        margin-bottom: 0;
    }

    .divider {
        border: 0;
        border-top: 1px solid var(--border);
        margin: 20px 0;
    }

    .form-footer {
        padding: 15px 25px;
        background: var(--surface-muted);
        border-top: 1px solid var(--border);
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .btn-custom {
        padding: 8px 18px;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 600;
        text-decoration: none;
        color: #fff;
        border: none;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        box-shadow: 0 2px 4px rgba(36, 36, 36, 0.08);
        transition: opacity 0.2s;
    }

    .btn-custom:hover { opacity: 0.85; }
    .bg-back { background-color: #52525b; }
    .bg-save { background-color: var(--brand-red); }
</style>

<div class="form-container">
    <div class="form-header">
        <h2>Edit Nota Service #<?php echo htmlspecialchars($data['no_nota'] ?? ''); ?></h2>
        <a href="index.php" style="color: #fff; font-size: 0.85rem; text-decoration: none;">← Kembali</a>
    </div>

    <?php if (!empty($pesan_error)): ?>
        <div style="background: var(--brand-red-soft); color: var(--brand-red-hover); padding: 12px 25px; font-size: 0.85rem; border-bottom: 1px solid #bfdbfe;">
            <?php echo htmlspecialchars($pesan_error); ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
        <div class="form-body">
            <div class="form-grid">
                <div class="form-group">
                    <label>No. Nota *</label>
                    <input type="text" value="<?php echo htmlspecialchars($data['no_nota'] ?? ''); ?>" class="form-control" readonly>
                </div>
                
                <div class="form-group">
                    <label>Tanggal Masuk *</label>
                    <!-- Ditambahkan !empty agar tidak error di PHP 8.1 jika tanggal masuk kosong/null -->
                    <input type="date" name="tanggal_masuk" value="<?php echo (!empty($data['tanggal_masuk']) && $data['tanggal_masuk'] != '0000-00-00') ? date('Y-m-d', strtotime($data['tanggal_masuk'])) : ''; ?>" class="form-control" required>
                </div>

                <div class="form-group">
                    <label>Nama Pelanggan *</label>
                    <input type="text" name="nama_pelanggan" value="<?php echo htmlspecialchars($data['nama_pelanggan'] ?? ''); ?>" placeholder="Nama lengkap pelanggan" class="form-control" required autocomplete="off">
                </div>

                <div class="form-group">
                    <label>Nomor WhatsApp</label>
                    <input type="text" name="no_wa" value="<?php echo htmlspecialchars($data['no_wa'] ?? ''); ?>" placeholder="08xxxxxxxxxx" class="form-control" autocomplete="off">
                </div>

                <div class="form-group">
                    <label>Jenis Barang *</label>
                    <select id="jenis_barang" name="jenis_barang" class="form-control" required>
                        <option value="">-- Pilih Jenis Barang --</option>
                        <?php if ($jenisBarangSaatIni !== '' && !in_array($jenisBarangSaatIni, $OPSI_JENIS_BARANG, true)): ?>
                            <option value="<?php echo htmlspecialchars($jenisBarangSaatIni); ?>" selected><?php echo htmlspecialchars($jenisBarangSaatIni); ?></option>
                        <?php endif; ?>
                        <?php foreach ($OPSI_JENIS_BARANG as $jenisOption): ?>
                            <option value="<?php echo htmlspecialchars($jenisOption); ?>" <?php echo $jenisBarangSaatIni === $jenisOption ? 'selected' : ''; ?>><?php echo htmlspecialchars($jenisOption); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Merk / Model / Tipe</label>
                    <input type="text" name="merk_model" value="<?php echo htmlspecialchars($data['merk_model'] ?? ''); ?>" placeholder="Contoh: Asus ROG / iPhone 11 / Epson L3210" class="form-control" autocomplete="off">
                </div>

                <div class="form-group full-width">
                    <label>Kelengkapan</label>
                    <div class="checkbox-group" id="opsi_kelengkapan" hidden></div>
                    <input type="text" id="kelengkapan_lain" name="kelengkapan_lain" value="<?php echo htmlspecialchars($val_kelengkapan_lain); ?>" placeholder="Kelengkapan lain (opsional)" class="form-control" style="margin-top: 8px;">
                </div>

                <div class="form-group full-width">
                    <label>Akun tracking pelanggan</label>
                    <select name="customer_user_id" class="form-control">
                        <option value="">-- Tidak dihubungkan --</option>
                        <?php foreach ($akun_pelanggan as $akun): ?>
                            <option value="<?php echo (int) $akun['id_users']; ?>" <?php if ((int) ($data['customer_user_id'] ?? 0) === (int) $akun['id_users']) echo 'selected'; ?>>
                                <?php echo htmlspecialchars($akun['nama'] . ' (' . $akun['username'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group full-width">
                    <label>Kondisi Saat Diterima / Keluhan</label>
                    <div class="checkbox-group" id="opsi_kondisi" hidden></div>
                    <input type="text" id="kondisi_lain" name="kondisi_lain" value="<?php echo htmlspecialchars($val_kondisi_lain); ?>" placeholder="Kondisi fisik lain / keluhan rinci..." class="form-control" style="margin-top: 8px;">
                </div>
            </div>

            <hr class="divider">

            <div class="form-grid">
                <div class="form-group">
                    <label>Status Service *</label>
                    <select name="status" class="form-control" required>
                        <?php foreach ($OPSI_STATUS as $statusOption): ?>
                            <option value="<?php echo htmlspecialchars($statusOption); ?>" <?php echo ($data['status'] ?? '') === $statusOption ? 'selected' : ''; ?>><?php echo htmlspecialchars($statusOption); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Estimasi Biaya (Rp)</label>
                    <input type="text" id="biaya" name="biaya" value="<?php echo htmlspecialchars($val_biaya); ?>" class="form-control" placeholder="Contoh: 150000 atau 150.000" required autocomplete="off">
                </div>

                <div class="form-group">
                    <label>Biaya Tambahan Sparepart (Rp)</label>
                    <input type="text" name="biaya_sparepart" value="<?php echo htmlspecialchars($val_sparepart); ?>" class="form-control" inputmode="numeric" autocomplete="off">
                </div>

                <div class="form-group">
                    <label>Keterangan Sparepart</label>
                    <input type="text" name="keterangan_sparepart" value="<?php echo htmlspecialchars($val_ket_sparepart); ?>" maxlength="255" class="form-control">
                </div>

                <div class="form-group">
                    <label>Garansi</label>
                    <select name="garansi" class="form-control">
                        <option value="1 Bulan" <?php if(($data['garansi'] ?? '') =='1 Bulan') echo 'selected'; ?>>1 Bulan</option>
                        <option value="2 Minggu" <?php if(($data['garansi'] ?? '') =='2 Minggu') echo 'selected'; ?>>2 Minggu</option>
                        <option value="1 Minggu" <?php if(($data['garansi'] ?? '') =='1 Minggu') echo 'selected'; ?>>1 Minggu</option>
                        <option value="Tidak Ada" <?php if(($data['garansi'] ?? '') =='Tidak Ada') echo 'selected'; ?>>Tidak Ada</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Tanggal Pembayaran / Ambil</label>
                    <!-- Ini yang menyebabkan error sebelumnya jika tgl_bayar kosong/null -->
                    <input type="date" name="tgl_bayar" value="<?php echo htmlspecialchars($data['tgl_bayar'] ?? ''); ?>" class="form-control">
                </div>

                <div class="form-group full-width">
                    <label>Keterangan / Catatan Service</label>
                    <textarea name="keterangan" rows="2" placeholder="Catatan tambahan teknisi..." class="form-control"><?php echo htmlspecialchars($murni_catatan); ?></textarea>
                </div>

                <div class="form-group full-width">
                    <label>Pembaruan untuk pelanggan (opsional)</label>
                    <textarea name="catatan_pelanggan" rows="2" placeholder="Catatan ini akan terlihat pada timeline pelanggan." class="form-control"></textarea>
                </div>

                <div class="form-group full-width">
                    <label>Alasan perubahan (wajib jika mengubah data)</label>
                    <textarea name="alasan_perubahan" rows="2" placeholder="Contoh: Koreksi tanggal masuk berdasarkan bukti nota asli." class="form-control"></textarea>
                </div>

                <?php if ($finalized): ?>
                    <div class="form-group full-width">
                        <label style="display:flex;align-items:flex-start;gap:8px;text-transform:none;">
                            <input type="checkbox" name="konfirmasi_koreksi_final" value="1">
                            Saya mengonfirmasi bahwa koreksi pada nota selesai/diambil memang diperlukan dan alasannya telah dicatat.
                        </label>
                    </div>
                <?php endif; ?>

                <div class="form-group full-width">
                    <label>Teknisi / Diterima Oleh</label>
                    <input type="text" name="teknisi" value="<?php echo htmlspecialchars($data['teknisi'] ?? ''); ?>" placeholder="Nama penerima / teknisi" class="form-control" autocomplete="off">
                </div>
            </div>
        </div>

        <div class="form-footer">
            <a href="index.php" class="btn-custom bg-back">← Kembali</a>
            <button type="submit" class="btn-custom bg-save">Simpan Perubahan</button>
        </div>
    </form>
</div>

<?php
$terpilih = ['kelengkapan' => $kelDipilih, 'kondisi' => $konDipilih];
$keluhanWajib = false;
$tersimpan = ['jenis' => $jenisTersimpan, 'kondisi' => $konTersimpan, 'biaya' => (float) ($data['biaya'] ?? 0), 'final' => $finalized];
require 'includes/checklist_js.php';
require 'includes/footer.php';
?>