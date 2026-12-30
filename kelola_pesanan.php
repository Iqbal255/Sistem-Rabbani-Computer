<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/etalase.php';

const PESANAN_PER_HALAMAN = 20;

$galat = '';
$sukses = '';
if (isset($_SESSION['etalase_flash_admin'])) {
    $sukses = (string) $_SESSION['etalase_flash_admin'];
    unset($_SESSION['etalase_flash_admin']);
}

try {
    etalase_pastikan_tabel($koneksi);
} catch (Throwable $e) {
    error_log('[rabbani] tabel etalase gagal: ' . $e->getMessage());
    $galat = 'Tabel etalase tidak dapat dibuat. Periksa izin database.';
}

$opsiStatus = etalase_opsi_status();
$filter = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : 'semua';
if ($filter !== 'semua' && !array_key_exists($filter, $opsiStatus)) {
    $filter = 'semua';
}
$q = isset($_GET['q']) && is_string($_GET['q']) ? substr(trim($_GET['q']), 0, 60) : '';
$halaman = isset($_GET['page']) && is_string($_GET['page']) ? max(1, (int) $_GET['page']) : 1;

// ---- Ubah status (POST + CSRF) ----
if ($galat === '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $oid = ctype_digit(post_str('id')) ? (int) post_str('id') : 0;
    $statusBaru = post_str('status');
    $catatanAdmin = post_str('admin_note');

    if (!tracking_csrf_is_valid()) {
        $galat = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } elseif ($oid <= 0) {
        $galat = 'Permintaan tidak valid.';
    } elseif (strlen($catatanAdmin) > 500) {
        $galat = 'Catatan admin maksimal 500 karakter.';
    } else {
        try {
            etalase_ubah_status_pesanan($koneksi, $oid, $statusBaru, $catatanAdmin);
            $_SESSION['etalase_flash_admin'] = 'Pesanan diperbarui.';
            $kembali = 'kelola_pesanan.php?' . http_build_query(array_filter(
                ['status' => $filter === 'semua' ? '' : $filter, 'q' => $q, 'page' => $halaman > 1 ? $halaman : ''],
                function ($v) { return $v !== ''; }
            ));
            header('Location: ' . rtrim($kembali, '?'));
            exit;
        } catch (Throwable $e) {
            $galat = 'Gagal memperbarui pesanan: ' . public_error_message($e, 'terjadi kesalahan pada database.');
        }
    }
}

// ---- Data ----
$hitungStatus = array_fill_keys(array_keys($opsiStatus), 0);
$total = 0;
$daftar = [];
if ($galat === '' || $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $res = $koneksi->query("SELECT status, COUNT(*) AS jumlah FROM product_orders GROUP BY status");
        while ($r = $res->fetch_assoc()) {
            if (isset($hitungStatus[$r['status']])) {
                $hitungStatus[$r['status']] = (int) $r['jumlah'];
            }
        }

        $where = '1 = 1';
        $tipe = '';
        $param = [];
        if ($filter !== 'semua') {
            $where .= ' AND status = ?';
            $tipe .= 's';
            $param[] = $filter;
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $where .= ' AND (order_code LIKE ? OR nama LIKE ? OR no_wa LIKE ? OR product_nama LIKE ?)';
            array_push($param, $like, $like, $like, $like);
            $tipe .= 'ssss';
        }

        $h = $koneksi->prepare("SELECT COUNT(*) AS total FROM product_orders WHERE $where");
        if ($param) {
            $h->bind_param($tipe, ...$param);
        }
        $h->execute();
        $total = (int) $h->get_result()->fetch_assoc()['total'];

        $offset = ($halaman - 1) * PESANAN_PER_HALAMAN;
        $d = $koneksi->prepare("SELECT * FROM product_orders WHERE $where ORDER BY (status = 'baru') DESC, id_product_orders DESC LIMIT ? OFFSET ?");
        $param2 = array_merge($param, [PESANAN_PER_HALAMAN, $offset]);
        $d->bind_param($tipe . 'ii', ...$param2);
        $d->execute();
        $daftar = $d->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) {
        error_log('[rabbani] kelola pesanan gagal: ' . $e->getMessage());
        $galat = $galat !== '' ? $galat : 'Data pesanan tidak dapat dimuat.';
    }
}

$url = function (array $timpa) use ($filter, $q) {
    $p = array_merge(['status' => $filter, 'q' => $q, 'page' => 1], $timpa);
    if ($p['status'] === 'semua') {
        unset($p['status']);
    }
    if ($p['q'] === '') {
        unset($p['q']);
    }
    if ((int) $p['page'] <= 1) {
        unset($p['page']);
    }
    return 'kelola_pesanan.php' . ($p ? '?' . http_build_query($p) : '');
};

$csrf = etalase_h(tracking_csrf_token());
$judul_halaman = 'Pesanan Etalase';
require 'includes/header.php';
?>
<link rel="stylesheet" href="assets/etalase.css">
<div class="ep-wrap">
    <div class="topbar">
        <div>
            <h1>Pesanan Etalase</h1>
            <p>Permintaan pesan &amp; tanya unit dari pelanggan. Menandai <em>Terjual</em> otomatis mengurangi stok produk.</p>
        </div>
        <div class="topbar-actions">
            <a href="kelola_etalase.php" class="btn btn-secondary">Kelola Etalase</a>
        </div>
    </div>

    <?php if ($sukses !== ''): ?><div class="alert alert-ok" role="status"><?php echo etalase_h($sukses); ?></div><?php endif; ?>
    <?php if ($galat !== ''): ?><div class="alert alert-error" role="alert"><?php echo etalase_h($galat); ?></div><?php endif; ?>

    <div class="ep-toolbar">
        <div class="chips">
            <a class="chip<?php echo $filter === 'semua' ? ' active' : ''; ?>" href="<?php echo etalase_h($url(['status' => 'semua'])); ?>">Semua (<?php echo array_sum($hitungStatus); ?>)</a>
            <?php foreach ($opsiStatus as $kode => $label): ?>
                <a class="chip<?php echo $filter === $kode ? ' active' : ''; ?>" href="<?php echo etalase_h($url(['status' => $kode])); ?>"><?php echo etalase_h($label); ?> (<?php echo $hitungStatus[$kode]; ?>)</a>
            <?php endforeach; ?>
        </div>
        <form method="GET" action="kelola_pesanan.php">
            <?php if ($filter !== 'semua'): ?><input type="hidden" name="status" value="<?php echo etalase_h($filter); ?>"><?php endif; ?>
            <div class="search-box">
                <?php echo ikon('search', 18); ?>
                <input type="text" name="q" value="<?php echo etalase_h($q); ?>" placeholder="Cari kode, nama, WA, produk..." aria-label="Cari pesanan" maxlength="60">
            </div>
        </form>
    </div>

    <div class="table-card">
        <table class="data-table">
            <thead>
                <tr><th>Kode</th><th>Produk</th><th>Pelanggan</th><th>Catatan</th><th>Status &amp; tindak lanjut</th></tr>
            </thead>
            <tbody>
            <?php if (empty($daftar)): ?>
                <tr><td colspan="5" style="text-align:center;padding:36px;" class="muted">Belum ada pesanan<?php echo ($filter !== 'semua' || $q !== '') ? ' yang cocok dengan filter ini' : ''; ?>.</td></tr>
            <?php else: foreach ($daftar as $o):
                $wa = etalase_wa_pelanggan((string) $o['no_wa'], 'Halo ' . $o['nama'] . ', kami dari ' . NAMA_TOKO . ' menindaklanjuti ' . ($o['jenis'] === 'pesan' ? 'pesanan' : 'pertanyaan') . ' ' . $o['order_code'] . ' untuk unit ' . $o['product_nama'] . '.');
            ?>
                <tr>
                    <td style="white-space:nowrap;">
                        <span class="code"><?php echo etalase_h($o['order_code']); ?></span>
                        <span class="cell-sub"><?php echo etalase_h(date('d M Y H:i', strtotime((string) $o['created_at']))); ?></span>
                        <span class="badge <?php echo $o['jenis'] === 'pesan' ? 'badge-konfirmasi' : 'badge-abu'; ?>" style="margin-top:4px;"><?php echo $o['jenis'] === 'pesan' ? 'Pesan' : 'Tanya'; ?></span>
                    </td>
                    <td>
                        <?php if ($o['product_id'] !== null): ?>
                            <a href="produk_form.php?id=<?php echo (int) $o['product_id']; ?>"><strong><?php echo etalase_h($o['product_nama']); ?></strong></a>
                        <?php else: ?>
                            <strong><?php echo etalase_h($o['product_nama']); ?></strong> <span class="muted">(produk sudah dihapus)</span>
                        <?php endif; ?>
                        <span class="cell-sub"><?php echo etalase_rupiah($o['product_harga']); ?></span>
                    </td>
                    <td>
                        <strong><?php echo etalase_h($o['nama']); ?></strong>
                        <?php if ($o['customer_user_id'] !== null): ?><span class="badge badge-approved" style="margin-left:4px;">Akun</span><?php endif; ?>
                        <span class="cell-sub"><?php echo etalase_h($o['no_wa']); ?></span>
                        <?php if ($wa !== null): ?><a class="btn-action" style="display:inline-block;margin-top:6px;" target="_blank" rel="noopener" href="<?php echo etalase_h($wa); ?>">Hubungi via WA</a><?php endif; ?>
                    </td>
                    <td><div class="ep-catatan"><?php echo trim((string) $o['catatan']) !== '' ? nl2br(etalase_h($o['catatan'])) : '<span class="muted">-</span>'; ?></div></td>
                    <td>
                        <form method="POST" class="ep-status-form">
                            <input type="hidden" name="tracking_csrf_token" value="<?php echo $csrf; ?>">
                            <input type="hidden" name="id" value="<?php echo (int) $o['id_product_orders']; ?>">
                            <span class="badge <?php echo etalase_badge_status((string) $o['status']); ?>"><?php echo etalase_h($opsiStatus[$o['status']] ?? $o['status']); ?></span>
                            <select class="ep-input" name="status" aria-label="Ubah status">
                                <?php foreach ($opsiStatus as $kode => $label): ?>
                                    <option value="<?php echo etalase_h($kode); ?>" <?php echo $o['status'] === $kode ? 'selected' : ''; ?>><?php echo etalase_h($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input class="ep-input" type="text" name="admin_note" maxlength="500" value="<?php echo etalase_h($o['admin_note'] ?? ''); ?>" placeholder="Catatan admin (opsional)" aria-label="Catatan admin">
                            <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php echo etalase_paginasi($total, PESANAN_PER_HALAMAN, $halaman, function ($i) use ($url) { return $url(['page' => $i]); }); ?>
</div>
<?php require 'includes/footer.php'; ?>
