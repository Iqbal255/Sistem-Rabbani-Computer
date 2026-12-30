<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/tracking.php';
require 'includes/constants.php';

$id = isset($_GET['id']) && is_string($_GET['id']) ? (int) $_GET['id'] : 0;

$cari = $koneksi->prepare("SELECT * FROM services WHERE id_services = ? AND deleted_at IS NULL");
$cari->bind_param('i', $id);
$cari->execute();
$data = $cari->get_result()->fetch_assoc();
if (!$data) {
    header('Location: index.php');
    exit;
}

$statusLama = (string) $data['status'];
$biayaLama = (float) ($data['biaya'] ?? 0);
$tglLama = (string) ($data['tgl_bayar'] ?? '');
$teknisiLama = (string) ($data['teknisi'] ?? '');
$final = in_array($statusLama, ['Selesai', 'Sudah Diambil'], true) || $tglLama !== '';

$langkahBerikut = ['Diterima' => 'Proses', 'Proses' => 'Selesai', 'Menunggu Sparepart' => 'Proses', 'Selesai' => 'Sudah Diambil'];
$berikut = $langkahBerikut[$statusLama] ?? null;

$rp = function ($v) { return 'Rp ' . number_format((float) $v, 0, ',', '.'); };
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };

$sparepartLama = (int) ($data['biaya_sparepart'] ?? 0);
$ketSparepartLama = (string) ($data['keterangan_sparepart'] ?? '');
$terkunci = estimasi_terkunci($data['jenis_barang'], kondisi_tersimpan($data), $biayaLama, false, $final);

$galat = '';
$nilai = [
    'status'    => $statusLama,
    'biaya'     => $biayaLama == 0 ? '' : (fmod($biayaLama, 1.0) == 0.0 ? (string) (int) $biayaLama : number_format($biayaLama, 2, ',', '')),
    'tgl_bayar' => $tglLama,
    'teknisi'   => $teknisiLama,
    'catatan'   => '',
    'biaya_sparepart'      => (string) $sparepartLama,
    'keterangan_sparepart' => $ketSparepartLama,
];
if ($terkunci !== null) { $nilai['biaya'] = angka_input($terkunci); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['status', 'biaya', 'tgl_bayar', 'teknisi', 'catatan', 'biaya_sparepart', 'keterangan_sparepart'] as $k) {
        $nilai[$k] = post_str($k);
    }

    if ($terkunci !== null) { $nilai['biaya'] = angka_input($terkunci); }

    $sparepartBaru = 0;
    $sparepartOk = $nilai['biaya_sparepart'] === '' || parse_tracking_amount($nilai['biaya_sparepart'], $sparepartBaru);
    $sparepartBaru = (int) round((float) $sparepartBaru);
    $ketSparepartBaru = $nilai['keterangan_sparepart'];

    $biayaBaru = 0.0;
    $biayaOk = $nilai['biaya'] === '' ? true : parse_tracking_amount($nilai['biaya'], $biayaBaru);
    $tglBaru = $nilai['tgl_bayar'];
    if ($nilai['status'] === 'Sudah Diambil' && $tglBaru === '') {
        $tglBaru = date('Y-m-d');
        $nilai['tgl_bayar'] = $tglBaru;
    }

    $berubahStatus = $nilai['status'] !== $statusLama;
    $berubahBiaya = $biayaOk && round($biayaBaru, 2) !== round($biayaLama, 2);
    $berubahTgl = $tglBaru !== $tglLama;
    $berubahTeknisi = $nilai['teknisi'] !== $teknisiLama;
    $berubahSparepart = $sparepartOk && $sparepartBaru !== $sparepartLama;
    $berubahKetSparepart = $ketSparepartBaru !== $ketSparepartLama;
    $adaPerubahan = $berubahSparepart || $berubahKetSparepart || $berubahStatus || $berubahBiaya || $berubahTgl || $berubahTeknisi;

    // Konfirmasi hanya untuk KOREKSI: mundur dari selesai/diambil, atau mengubah nota yang sudah ditutup (diambil/dibayar).
    $sudahDitutup = $statusLama === 'Sudah Diambil' || $tglLama !== '';
    $mundur = in_array($statusLama, ['Selesai', 'Sudah Diambil'], true) && !in_array($nilai['status'], ['Selesai', 'Sudah Diambil'], true);
    $perluKonfirmasi = ($sudahDitutup && ($berubahStatus || $berubahBiaya || $berubahSparepart || $berubahTgl)) || $mundur;

    if (!tracking_csrf_is_valid()) {
        $galat = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } elseif (!in_array($nilai['status'], $OPSI_STATUS, true)) {
        $galat = 'Pilih status yang tersedia.';
    } elseif (!$biayaOk || $biayaBaru < 0) {
        $galat = 'Biaya harus berupa angka rupiah, contoh: 150000 atau 150.000.';
    } elseif (!$sparepartOk || $sparepartBaru < 0 || $sparepartBaru > 2147483647) {
        $galat = 'Biaya sparepart harus berupa angka rupiah yang tidak negatif.';
    } elseif (strlen($ketSparepartBaru) > 255) {
        $galat = 'Keterangan sparepart maksimal 255 karakter.';
    } elseif (!is_tracking_date_valid($tglBaru, true)) {
        $galat = 'Tanggal bayar/ambil tidak valid.';
    } elseif (strlen($nilai['teknisi']) > 100) {
        $galat = 'Nama teknisi maksimal 100 karakter.';
    } elseif (strlen($nilai['catatan']) > 500) {
        $galat = 'Catatan untuk pelanggan maksimal 500 karakter.';
    } elseif (!$adaPerubahan && $nilai['catatan'] === '') {
        $galat = 'Belum ada yang diubah. Pilih status baru atau isi biaya/catatan.';
    } elseif ($perluKonfirmasi && ($_POST['konfirmasi'] ?? '') !== '1') {
        $galat = 'Ini koreksi pada nota yang sudah selesai/diambil. Centang konfirmasi di bagian bawah, lalu simpan lagi.';
    } else {
        $tglSimpan = $tglBaru === '' ? null : $tglBaru;
        $statusBaru = $nilai['status'];
        $teknisiBaru = $nilai['teknisi'];
        $catatan = $nilai['catatan'];

        $bagian = [];
        if ($berubahStatus) { $bagian[] = 'status ' . $statusLama . ' → ' . $statusBaru; }
        if ($berubahBiaya) { $bagian[] = 'biaya ' . $rp($biayaLama) . ' → ' . $rp($biayaBaru); }
        if ($berubahSparepart) { $bagian[] = 'sparepart ' . $rp($sparepartLama) . ' → ' . $rp($sparepartBaru); }
        if ($berubahKetSparepart) { $bagian[] = 'keterangan sparepart diperbarui'; }
        if ($berubahTgl) { $bagian[] = 'tanggal bayar/ambil ' . ($tglLama !== '' ? $tglLama : '-') . ' → ' . ($tglBaru !== '' ? $tglBaru : '-'); }
        if ($berubahTeknisi) { $bagian[] = 'teknisi diperbarui'; }

        $sebelum = service_audit_snapshot($data);
        $sesudah = array_merge($sebelum, ['status' => $statusBaru, 'biaya' => $biayaBaru, 'tgl_bayar' => $tglSimpan, 'teknisi' => $teknisiBaru]);

        $ketSimpan = $ketSparepartBaru === '' ? null : $ketSparepartBaru;
        $sebelum['biaya_sparepart'] = $sparepartLama;
        $sebelum['keterangan_sparepart'] = $ketSparepartLama;
        $sesudah['biaya_sparepart'] = $sparepartBaru;
        $sesudah['keterangan_sparepart'] = $ketSparepartBaru;

        $koneksi->begin_transaction();
        try {
            $ubah = $koneksi->prepare("UPDATE services SET status = ?, biaya = ?, biaya_sparepart = ?, keterangan_sparepart = ?, tgl_bayar = ?, teknisi = ? WHERE id_services = ? AND deleted_at IS NULL");
            $ubah->bind_param('sdisssi', $statusBaru, $biayaBaru, $sparepartBaru, $ketSimpan, $tglSimpan, $teknisiBaru, $id);
            $ubah->execute();

            if ($adaPerubahan) {
                record_service_audit($koneksi, $id, 'updated', 'Update cepat: ' . implode('; ', $bagian) . '.', $sebelum, $sesudah, (int) $_SESSION['user_id']);
            }
            if ($berubahStatus || $catatan !== '') {
                record_service_status_update($koneksi, $id, $statusBaru, $catatan, (int) $_SESSION['user_id']);
            }
            $koneksi->commit();

            $_SESSION['flash_ok'] = 'Nota ' . $data['no_nota'] . ' diperbarui' . ($bagian ? ': ' . implode(', ', $bagian) : '') . '.';
            header('Location: index.php');
            exit;
        } catch (Throwable $e) {
            $koneksi->rollback();
            $galat = 'Gagal menyimpan: ' . public_error_message($e, 'terjadi kesalahan pada database.');
        }
    }
}

$judul_halaman = 'Update Cepat Nota ' . $data['no_nota'];
require 'includes/header.php';
?>
<style>
    .ust-wrap { max-width: 1180px; margin: 0 auto 40px; }
    .ust-layout { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 18px; align-items: start; }
    .ust-wrap .ust-box { margin-bottom: 16px; padding: 22px; border-radius: 14px; }
    .ust-wrap .ust-box h2 { margin: 0 0 14px; font-size: 1rem; }
    .ust-status { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); grid-auto-rows: 1fr; gap: 10px; }
    .ust-wrap .ust-chip { position: relative; display: flex; margin: 0; cursor: pointer; --ust-warna: #475569; --ust-latar: #f1f5f9; }
    .ust-chip input { position: absolute; opacity: 0; pointer-events: none; }
    .ust-wrap .ust-label { display: flex; flex: 1; flex-direction: column; justify-content: center; gap: 3px; min-height: 72px; box-sizing: border-box; padding: 11px 14px; border: 2px solid var(--border); border-left: 5px solid var(--ust-warna); border-radius: 12px; background: var(--surface); font-weight: 600; }
    .ust-wrap .ust-chip input:checked + .ust-label { border-color: var(--ust-warna); background: var(--ust-latar); color: var(--ust-warna); box-shadow: 0 2px 8px rgba(15, 23, 42, .10); }
    .ust-wrap .ust-chip input:focus-visible + .ust-label { outline: 3px solid #3b82f6; outline-offset: 2px; }
    .ust-label em { font-style: normal; font-size: .72rem; color: var(--ok); }
    .ust-label small { font-size: .72rem; font-weight: 500; color: var(--text-secondary); }
    .ust-wrap .ust-s-proses { --ust-warna: #1d4ed8; --ust-latar: #dbeafe; }
    .ust-wrap .ust-s-menunggu-sparepart { --ust-warna: #c2410c; --ust-latar: #ffedd5; }
    .ust-wrap .ust-s-selesai { --ust-warna: #15803d; --ust-latar: #dcfce7; }
    .ust-wrap .ust-s-sudah-diambil { --ust-warna: #115e59; --ust-latar: #ccfbf1; }
    .ust-wrap .ust-s-batal { --ust-warna: #b91c1c; --ust-latar: #fee2e2; }
    .ust-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; align-items: start; }
    .ust-lebar { grid-column: span 2; }
    .ust-wrap .ust-field label { display: block; margin-bottom: 6px; font-size: .82rem; font-weight: 700; }
    .ust-wrap .ust-input { width: 100%; min-width: 0; min-height: 42px; box-sizing: border-box; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #1f2937; font: inherit; font-size: .92rem; }
    .ust-wrap .ust-input:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, .2); }
    .ust-wrap textarea.ust-input { min-height: 92px; resize: vertical; }
    .ust-rp { display: flex; }
    .ust-rp span { display: flex; align-items: center; padding: 0 12px; border: 1px solid #cbd5e1; border-right: 0; border-radius: 8px 0 0 8px; background: var(--surface-muted); font-size: .85rem; font-weight: 700; }
    .ust-wrap .ust-rp .ust-input { border-radius: 0 8px 8px 0; font-variant-numeric: tabular-nums; }
    .ust-wrap .ust-rp .ust-input[readonly] { background: #eff6ff; border-color: #93c5fd; color: #1e3a8a; font-weight: 700; }
    .ust-wrap .ust-field .ust-hint, .ust-wrap #hint-biaya { margin-top: 5px; font-size: .77rem; color: var(--text-secondary); }
    .ust-wrap #hint-biaya.warn { color: var(--warn); font-weight: 600; }
    .ust-templ { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
    .ust-templ:empty { display: none; }
    .ust-wrap .ust-templ button { padding: 7px 13px; border: 1px solid #cbd5e1; border-radius: 999px; background: var(--surface-muted); color: var(--text-primary); font: inherit; font-size: .8rem; text-align: left; cursor: pointer; }
    .ust-wrap .ust-templ button:hover { border-color: #3b82f6; background: #eff6ff; }
    .ust-wrap .ust-konfirmasi { border-color: #fde68a; background: var(--warn-soft); }
    .ust-konfirmasi label { display: flex; gap: 10px; align-items: flex-start; font-size: .88rem; }
    .ust-aksi { display: flex; justify-content: flex-end; gap: 10px; padding: 14px 18px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); box-shadow: 0 1px 3px rgba(15, 23, 42, .07); }
    .ust-wrap .ust-aksi .btn { display: inline-flex; justify-content: center; align-items: center; min-height: 44px; min-width: 130px; }
    .ust-wrap .ust-aksi .btn-primary { min-width: 210px; }
    .ust-ringkas { position: sticky; top: 16px; }
    .ust-wrap .ust-ringkas dl { margin: 0; }
    .ust-ringkas dt { margin-bottom: 2px; font-size: .76rem; color: var(--text-secondary); }
    .ust-ringkas dd { margin: 0 0 12px; font-size: .92rem; font-weight: 600; overflow-wrap: anywhere; }
    .ust-biaya { padding-top: 12px; border-top: 1px solid var(--border); font-variant-numeric: tabular-nums; font-size: .9rem; }
    .ust-biaya div { display: flex; justify-content: space-between; gap: 12px; padding: 4px 0; }
    .ust-wrap .ust-biaya .ust-total { align-items: center; margin-top: 6px; padding-top: 10px; border-top: 2px dashed var(--border); font-weight: 700; }
    .ust-total strong { font-size: 1.35rem; text-align: right; }
    .ust-wrap .ust-tersimpan { margin: 8px 0 0; font-size: .76rem; color: var(--text-secondary); }
    @media (max-width: 899px) {
        .ust-layout { grid-template-columns: minmax(0, 1fr); }
        .ust-ringkas { position: static; order: -1; }
    }
    @media (max-width: 600px) {
        .ust-status { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .ust-grid { grid-template-columns: minmax(0, 1fr); }
        .ust-lebar { grid-column: auto; }
        .ust-wrap .ust-box { padding: 16px; }
        .ust-aksi { flex-direction: column; }
    }
</style>
<div class="ust-wrap">
    <div class="topbar">
        <div>
            <h1>Update Cepat &middot; <span class="code"><?php echo $h($data['no_nota']); ?></span></h1>
            <p>Ganti status, isi biaya, dan kabari pelanggan dalam satu langkah.</p>
        </div>
        <div class="topbar-actions">
            <a href="edit.php?id=<?php echo (int) $data['id_services']; ?>" class="btn btn-secondary">Edit data lengkap</a>
            <a href="index.php" class="btn btn-secondary">&larr; Kembali</a>
        </div>
    </div>

    <?php if ($galat !== ''): ?><div class="alert alert-error" role="alert"><?php echo $h($galat); ?></div><?php endif; ?>

    <div class="ust-layout">
    <form method="POST" id="form-cepat" action="ubah_status.php?id=<?php echo (int) $data['id_services']; ?>">
        <input type="hidden" name="tracking_csrf_token" value="<?php echo $h(tracking_csrf_token()); ?>">

        <div class="dashboard-card ust-box">
            <h2>1. Status baru</h2>
            <div class="ust-status" role="radiogroup" aria-label="Status baru">
                <?php foreach ($OPSI_STATUS as $st): ?>
                    <label class="ust-chip ust-s-<?php echo $h(strtolower(str_replace(' ', '-', $st))); ?>">
                        <input type="radio" name="status" value="<?php echo $h($st); ?>" <?php echo $nilai['status'] === $st ? 'checked' : ''; ?>>
                        <span class="ust-label">
                            <?php echo $h($st); ?>
                            <?php if ($st === $berikut): ?><em>Langkah berikutnya</em><?php elseif ($st === $statusLama): ?><small>Status sekarang</small><?php endif; ?>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="dashboard-card ust-box">
            <h2>2. Biaya &amp; tanggal</h2>
            <div class="ust-grid">
                <div class="ust-field">
                    <label for="biaya">Biaya / estimasi (Rp)</label>
                    <div class="ust-rp"><span aria-hidden="true">Rp</span><input class="ust-input" id="biaya" name="biaya" type="text" inputmode="numeric" autocomplete="off" <?php echo $terkunci !== null ? 'readonly' : ''; ?> placeholder="Contoh: 150000" value="<?php echo $h($nilai['biaya']); ?>"></div>
                    <div class="qs-hint" id="hint-biaya"><?php echo $terkunci !== null ? 'Otomatis dari tarif keluhan.' : 'Boleh dikosongkan bila belum ada estimasi.'; ?></div>
                </div>
                <div class="ust-field">
                    <label for="tgl_bayar">Tanggal bayar / ambil</label>
                    <input class="ust-input" id="tgl_bayar" name="tgl_bayar" type="date" value="<?php echo $h($nilai['tgl_bayar']); ?>">
                    <div class="ust-hint">Terisi otomatis hari ini saat memilih Sudah Diambil.</div>
                </div>
                <div class="ust-field">
                    <label for="teknisi">Teknisi</label>
                    <input class="ust-input" id="teknisi" name="teknisi" type="text" maxlength="100" value="<?php echo $h($nilai['teknisi']); ?>" placeholder="Nama teknisi">
                </div>
                <div class="ust-field">
                    <label for="biaya_sparepart">Biaya sparepart (Rp)</label>
                    <div class="ust-rp"><span aria-hidden="true">Rp</span><input class="ust-input" id="biaya_sparepart" name="biaya_sparepart" type="text" inputmode="numeric" autocomplete="off" value="<?php echo $h($nilai['biaya_sparepart']); ?>"></div>
                </div>
                <div class="ust-field ust-lebar">
                    <label for="keterangan_sparepart">Keterangan sparepart</label>
                    <input class="ust-input" id="keterangan_sparepart" name="keterangan_sparepart" type="text" maxlength="255" value="<?php echo $h($nilai['keterangan_sparepart']); ?>">
                </div>
            </div>
        </div>

        <div class="dashboard-card ust-box">
            <h2>3. Kabari pelanggan (opsional)</h2>
            <div class="ust-templ" id="qs-templ" aria-label="Contoh catatan"></div>
            <textarea class="ust-input" id="catatan" name="catatan" maxlength="500" placeholder="Catatan ini tampil di halaman lacak servis pelanggan."><?php echo $h($nilai['catatan']); ?></textarea>
        </div>

        <?php if ($final): ?>
        <div class="dashboard-card ust-box ust-konfirmasi">
            <label class="ust-konfirmasi-isi">
                <input type="checkbox" name="konfirmasi" value="1">
                <span>Konfirmasi koreksi. Centang hanya bila Anda mundur dari status selesai/diambil, atau mengubah biaya/tanggal nota yang sudah diambil. Perubahan akan tercatat di riwayat audit. Untuk langkah biasa (misalnya Selesai &rarr; Sudah Diambil) tidak perlu dicentang.</span>
            </label>
        </div>
        <?php endif; ?>

        <div class="ust-aksi">
            <a href="index.php" class="btn btn-secondary">Batal</a>
            <button type="submit" class="btn btn-primary" id="btn-simpan-cepat">Simpan Perubahan</button>
        </div>
    </form>
    <aside class="dashboard-card ust-box ust-ringkas" aria-label="Ringkasan nota">
        <h2>Ringkasan Nota</h2>
        <dl>
            <dt>Pelanggan</dt><dd><?php echo $h($data['nama_pelanggan']); ?></dd>
            <dt>Perangkat</dt><dd><?php echo $h(trim($data['jenis_barang'] . ' ' . ($data['merk_model'] ?? ''))); ?></dd>
            <dt>Status saat ini</dt><dd><span class="badge <?php echo $h(label_status_kelas($statusLama)); ?>"><?php echo $h($statusLama); ?></span></dd>
        </dl>
        <div class="ust-biaya" aria-live="polite">
            <div><span>Biaya Jasa</span><span id="ust-jasa"><?php echo $h($rp($biayaLama)); ?></span></div>
            <div><span>Sparepart</span><span id="ust-sparepart"><?php echo $h($rp($sparepartLama)); ?></span></div>
            <div class="ust-total"><span>Total Akhir</span><strong id="ust-total"><?php echo $h($rp($biayaLama + $sparepartLama)); ?></strong></div>
        </div>
        <p class="ust-tersimpan">Tersimpan saat ini: <?php echo ($biayaLama + $sparepartLama) > 0 ? $h($rp($biayaLama + $sparepartLama)) : 'Menunggu cek'; ?></p>
    </aside>
    </div>
</div>
<script>
(function () {
    var TEMPLATE = {
        'Diterima': ['Unit sudah kami terima dan akan segera dicek teknisi.'],
        'Proses': ['Unit sedang dicek/diperbaiki oleh teknisi.', 'Estimasi biaya sudah kami informasikan.'],
        'Menunggu Sparepart': ['Menunggu sparepart tiba. Kami kabari begitu sudah tersedia.'],
        'Selesai': ['Unit sudah selesai diperbaiki dan siap diambil.'],
        'Sudah Diambil': ['Terima kasih, unit sudah diambil.'],
        'Batal': ['Servis dibatalkan sesuai permintaan pelanggan.']
    };
    var form = document.getElementById('form-cepat');
    var radios = form.querySelectorAll('input[name="status"]');
    var biaya = document.getElementById('biaya');
    var tgl = document.getElementById('tgl_bayar');
    var catatan = document.getElementById('catatan');
    var templ = document.getElementById('qs-templ');
    var hint = document.getElementById('hint-biaya');

    function statusDipilih() {
        for (var i = 0; i < radios.length; i++) { if (radios[i].checked) { return radios[i].value; } }
        return '';
    }
    function hariIni() {
        var d = new Date();
        return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    }
    function biayaKosong() { return !/[1-9]/.test(biaya.value); }
    function perbarui() {
        var s = statusDipilih();
        templ.innerHTML = '';
        (TEMPLATE[s] || []).forEach(function (teks) {
            var b = document.createElement('button');
            b.type = 'button';
            b.textContent = teks;
            b.addEventListener('click', function () { catatan.value = teks; catatan.focus(); });
            templ.appendChild(b);
        });
        if (s === 'Sudah Diambil' && !tgl.value) { tgl.value = hariIni(); }
        var perluBiaya = (s === 'Selesai' || s === 'Sudah Diambil') && biayaKosong();
        hint.textContent = perluBiaya ? 'Biaya masih kosong/0. Isi biaya akhir sebelum menyimpan.' : (biaya.readOnly ? 'Otomatis dari tarif keluhan.' : 'Boleh dikosongkan bila belum ada estimasi.');
        hint.className = 'qs-hint' + (perluBiaya ? ' warn' : '');
    }
    for (var i = 0; i < radios.length; i++) { radios[i].addEventListener('change', perbarui); }
    biaya.addEventListener('input', perbarui);
    form.addEventListener('submit', function (e) {
        var s = statusDipilih();
        if ((s === 'Selesai' || s === 'Sudah Diambil') && biayaKosong()) {
            if (!confirm('Biaya masih kosong/0 untuk status ' + s + '. Tetap simpan?')) { e.preventDefault(); }
        }
    });
    perbarui();
}());
</script>
<script>
(function () {
    var jasa = document.getElementById('biaya');
    var part = document.getElementById('biaya_sparepart');
    function angka(teks) {
        var t = teks.replace(/[^0-9.,]/g, '');
        var desimal = t.match(/[.,](\d{1,2})$/);
        var bulat = (desimal ? t.slice(0, desimal.index) : t).replace(/[.,]/g, '');
        return Number(bulat || 0) + (desimal ? Number('0.' + desimal[1]) : 0);
    }
    function rupiah(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }
    function hitung() {
        var j = angka(jasa.value);
        var p = Math.round(angka(part.value));
        document.getElementById('ust-jasa').textContent = rupiah(j);
        document.getElementById('ust-sparepart').textContent = rupiah(p);
        document.getElementById('ust-total').textContent = rupiah(j + p);
    }
    jasa.addEventListener('input', hitung);
    part.addEventListener('input', hitung);
    hitung();
}());
</script>
<?php require 'includes/footer.php'; ?>
