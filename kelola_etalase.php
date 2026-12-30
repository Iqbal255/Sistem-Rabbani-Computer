<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/etalase.php';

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

// ---- Aksi (POST + CSRF): tampil/sembunyi dan hapus ----
if ($galat === '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = post_str('aksi');
    $pid = ctype_digit(post_str('id')) ? (int) post_str('id') : 0;

    if (!tracking_csrf_is_valid()) {
        $galat = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } elseif ($pid <= 0 || !in_array($aksi, ['toggle', 'hapus'], true)) {
        $galat = 'Permintaan tidak valid.';
    } else {
        try {
            if ($aksi === 'toggle') {
                $s = $koneksi->prepare("UPDATE products SET aktif = 1 - aktif WHERE id_products = ?");
                $s->bind_param('i', $pid);
                $s->execute();
                $_SESSION['etalase_flash_admin'] = 'Status tampil produk diperbarui.';
            } else {
                $koneksi->begin_transaction();
                try {
                    $f = $koneksi->prepare("SELECT foto FROM products WHERE id_products = ? FOR UPDATE");
                    $f->bind_param('i', $pid);
                    $f->execute();
                    $baris = $f->get_result()->fetch_assoc();
                    if (!$baris) {
                        throw new RuntimeException('Produk tidak ditemukan.');
                    }
                    $lepas = $koneksi->prepare("UPDATE product_orders SET product_id = NULL WHERE product_id = ?");
                    $lepas->bind_param('i', $pid);
                    $lepas->execute();
                    $hapus = $koneksi->prepare("DELETE FROM products WHERE id_products = ?");
                    $hapus->bind_param('i', $pid);
                    $hapus->execute();
                    $koneksi->commit();
                    etalase_hapus_foto($baris['foto']);
                    $_SESSION['etalase_flash_admin'] = 'Produk dihapus. Riwayat pesanannya tetap tersimpan.';
                } catch (Throwable $e) {
                    $koneksi->rollback();
                    throw $e;
                }
            }
            header('Location: kelola_etalase.php');
            exit;
        } catch (Throwable $e) {
            $galat = 'Aksi gagal: ' . public_error_message($e, 'terjadi kesalahan pada database.');
        }
    }
}

// ---- Data ----
$q = isset($_GET['q']) && is_string($_GET['q']) ? substr(trim($_GET['q']), 0, 60) : '';
$f = isset($_GET['f']) && is_string($_GET['f']) ? $_GET['f'] : 'semua';
if (!in_array($f, ['semua', 'tampil', 'sembunyi', 'habis'], true)) {
    $f = 'semua';
}

$daftar = [];
$statistik = ['total' => 0, 'tampil' => 0, 'habis' => 0, 'pesanan' => 0];
if ($galat === '' || $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $r = $koneksi->query("SELECT COUNT(*) AS total, COALESCE(SUM(aktif = 1), 0) AS tampil, COALESCE(SUM(stok <= 0), 0) AS habis FROM products")->fetch_assoc();
        $statistik['total'] = (int) $r['total'];
        $statistik['tampil'] = (int) $r['tampil'];
        $statistik['habis'] = (int) $r['habis'];
        $statistik['pesanan'] = (int) $koneksi->query("SELECT COUNT(*) FROM product_orders WHERE status = 'baru'")->fetch_row()[0];

        $where = '1 = 1';
        $tipe = '';
        $param = [];
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $where .= ' AND (nama LIKE ? OR prosesor LIKE ?)';
            array_push($param, $like, $like);
            $tipe = 'ss';
        }
        if ($f === 'tampil') {
            $where .= ' AND aktif = 1';
        } elseif ($f === 'sembunyi') {
            $where .= ' AND aktif = 0';
        } elseif ($f === 'habis') {
            $where .= ' AND stok <= 0';
        }
        $s = $koneksi->prepare("SELECT * FROM products WHERE $where ORDER BY id_products DESC LIMIT 300");
        if ($param) {
            $s->bind_param($tipe, ...$param);
        }
        $s->execute();
        $daftar = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) {
        error_log('[rabbani] kelola etalase gagal: ' . $e->getMessage());
        $galat = $galat !== '' ? $galat : 'Data etalase tidak dapat dimuat.';
    }
}

$csrf = etalase_h(tracking_csrf_token());
$judul_halaman = 'Kelola Etalase';
require 'includes/header.php';
?>
<link rel="stylesheet" href="assets/etalase.css">
<style>
    .ket-wrap { max-width: 1200px; margin: 0 auto 40px; }
    .ket-statbar { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 18px; }
    .ket-wrap .ket-stat { display: flex; flex-direction: column; gap: 4px; padding: 18px 20px; border-top: 3px solid var(--ket-aksen); border-radius: 12px; background: linear-gradient(var(--ket-tint), var(--ket-tint)), var(--surface); box-shadow: 0 1px 3px rgba(15, 23, 42, .07); }
    .ket-stat span { font-size: .8rem; font-weight: 600; color: var(--text-secondary); }
    .ket-stat strong { font-size: 1.7rem; line-height: 1.2; font-variant-numeric: tabular-nums; }
    .ket-wrap .ket-biru { --ket-aksen: #3b82f6; --ket-tint: rgba(59, 130, 246, .06); }
    .ket-wrap .ket-hijau { --ket-aksen: #16a34a; --ket-tint: rgba(22, 163, 74, .06); }
    .ket-wrap .ket-amber { --ket-aksen: #d97706; --ket-tint: rgba(217, 119, 6, .07); }
    .ket-wrap .ket-ungu { --ket-aksen: #7c3aed; --ket-tint: rgba(124, 58, 237, .06); }
    .ket-card { background: var(--surface); border: 1px solid var(--border); border-radius: 14px; box-shadow: 0 1px 3px rgba(15, 23, 42, .07); overflow: hidden; }
    .ket-toolbar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; padding: 14px 16px; border-bottom: 1px solid var(--border); }
    .ket-wrap .ket-toolbar .chips, .ket-wrap .ket-toolbar form { margin: 0; }
    .ket-toolbar .chips { display: flex; flex-wrap: wrap; gap: 8px; }
    .ket-wrap .ket-cari { width: 280px; max-width: 100%; }
    .ket-wrap .ket-cari input { width: 100%; min-width: 0; }
    .ket-scroll { overflow-x: auto; }
    .ket-wrap .ket-table { width: 100%; min-width: 760px; margin: 0; border-collapse: collapse; }
    .ket-wrap .ket-table th, .ket-wrap .ket-table td { padding: 12px 16px; border-bottom: 1px solid var(--border); vertical-align: middle; }
    .ket-wrap .ket-table thead th { background: var(--surface-muted, #f8fafc); text-align: left; }
    .ket-wrap .ket-table tbody tr:hover td { background: rgba(100, 116, 139, .07); }
    .ket-wrap .ket-table tbody tr:last-child td { border-bottom: 0; }
    .ket-wrap .ket-thumb { display: flex; justify-content: center; align-items: center; width: 68px; height: 52px; box-sizing: border-box; object-fit: cover; border: 1px solid var(--border); border-radius: 8px; background: var(--surface-muted); color: var(--text-secondary); font-size: .68rem; }
    .ket-judul { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; }
    .ket-judul strong { font-size: .95rem; }
    .ket-wrap .ket-judul .tag { margin: 0; font-size: .7rem; white-space: nowrap; }
    .ket-spek { display: block; margin-top: 4px; color: var(--text-secondary); font-size: .8rem; }
    .ket-harga { white-space: nowrap; font-variant-numeric: tabular-nums; }
    .ket-wrap .ket-table .badge { white-space: nowrap; }
    .ket-aksi { display: flex; justify-content: flex-end; align-items: center; gap: 6px; }
    .ket-wrap .ket-btn { display: inline-flex; justify-content: center; align-items: center; min-height: 36px; min-width: 36px; box-sizing: border-box; padding: 7px 16px; border: 1px solid #cbd5e1; border-radius: 8px; background: var(--surface); color: var(--text-primary); font-size: .82rem; font-weight: 600; text-decoration: none; cursor: pointer; }
    .ket-wrap .ket-utama, .ket-wrap .ket-utama:hover { background: var(--brand-red); border-color: var(--brand-red); color: #fff; }
    .ket-wrap .ket-utama:hover { filter: brightness(.92); }
    .ket-wrap .ket-menu summary { list-style: none; padding: 4px 8px; font-size: 1.1rem; }
    .ket-menu summary::-webkit-details-marker { display: none; }
    .ket-menu-isi { min-width: 160px; margin-top: 4px; padding: 5px; background: var(--surface); border: 1px solid var(--border); border-radius: 10px; box-shadow: 0 8px 24px rgba(15, 23, 42, .16); text-align: left; }
    .ket-menu-isi form { margin: 0; }
    .ket-wrap .ket-item { display: block; width: 100%; box-sizing: border-box; padding: 8px 12px; border: 0; border-radius: 6px; background: none; color: var(--text-primary); font: inherit; font-size: .84rem; text-align: left; text-decoration: none; cursor: pointer; }
    .ket-wrap .ket-item:hover { background: var(--surface-muted); }
    .ket-wrap .ket-bahaya { color: #b91c1c; }
    .ket-wrap .ket-btn:focus-visible, .ket-wrap .ket-item:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
    @media (max-width: 1000px) { .ket-statbar { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 600px) {
        .ket-statbar { grid-template-columns: minmax(0, 1fr); }
        .ket-wrap .ket-cari { width: 100%; }
        .ket-toolbar form { width: 100%; }
    }
</style>
<div class="ket-wrap">
    <div class="topbar">
        <div>
            <h1>Kelola Etalase Laptop</h1>
            <p>Tambah unit, atur stok, dan pilih apa yang tampil di etalase publik.</p>
        </div>
        <div class="topbar-actions">
            <a href="kelola_pesanan.php" class="btn btn-secondary">Pesanan Etalase<?php echo $statistik['pesanan'] > 0 ? ' (' . $statistik['pesanan'] . ' baru)' : ''; ?></a>
            <a href="produk_form.php" class="btn btn-primary">+ Tambah Produk</a>
        </div>
    </div>

    <?php if ($sukses !== ''): ?><div class="alert alert-ok" role="status"><?php echo etalase_h($sukses); ?></div><?php endif; ?>
    <?php if ($galat !== ''): ?><div class="alert alert-error" role="alert"><?php echo etalase_h($galat); ?></div><?php endif; ?>

    <div class="ket-statbar">
        <div class="dashboard-card ket-stat ket-biru"><span>Total produk</span><strong><?php echo $statistik['total']; ?></strong></div>
        <div class="dashboard-card ket-stat ket-hijau"><span>Tampil di etalase</span><strong><?php echo $statistik['tampil']; ?></strong></div>
        <div class="dashboard-card ket-stat ket-amber"><span>Stok habis</span><strong><?php echo $statistik['habis']; ?></strong></div>
        <div class="dashboard-card ket-stat ket-ungu"><span>Pesanan baru</span><strong><?php echo $statistik['pesanan']; ?></strong></div>
    </div>

    <div class="ket-card">
    <div class="ket-toolbar">
        <div class="chips">
            <?php foreach (['semua' => 'Semua', 'tampil' => 'Tampil', 'sembunyi' => 'Disembunyikan', 'habis' => 'Stok habis'] as $k => $label): ?>
                <a class="chip<?php echo $f === $k ? ' active' : ''; ?>" href="kelola_etalase.php?<?php echo etalase_h(http_build_query(array_filter(['f' => $k === 'semua' ? '' : $k, 'q' => $q], function ($v) { return $v !== ''; }))); ?>"><?php echo etalase_h($label); ?></a>
            <?php endforeach; ?>
        </div>
        <form method="GET" action="kelola_etalase.php">
            <?php if ($f !== 'semua'): ?><input type="hidden" name="f" value="<?php echo etalase_h($f); ?>"><?php endif; ?>
            <div class="search-box ket-cari">
                <?php echo ikon('search', 18); ?>
                <input type="text" name="q" value="<?php echo etalase_h($q); ?>" placeholder="Cari nama / prosesor..." aria-label="Cari produk" maxlength="60">
            </div>
        </form>
    </div>

    <div class="ket-scroll">
        <table class="data-table ket-table">
            <thead>
                <tr><th>Foto</th><th>Produk</th><th>Harga</th><th>Stok</th><th>Status</th><th style="text-align:right;">Aksi</th></tr>
            </thead>
            <tbody>
            <?php if (empty($daftar)): ?>
                <tr><td colspan="6" style="text-align:center;padding:36px;" class="muted">Belum ada produk. Klik “+ Tambah Produk” untuk mulai mengisi etalase.</td></tr>
            <?php else: foreach ($daftar as $p):
                $foto = etalase_foto_url($p['foto'] ?? null, true);
                $habis = ((int) $p['stok']) <= 0;
                $spek = array_filter([trim((string) $p['prosesor']), trim((string) $p['ram']), trim((string) $p['storage'])], function ($v) { return $v !== ''; });
            ?>
                <tr>
                    <td><?php if ($foto !== null): ?><img class="ket-thumb" src="<?php echo etalase_h($foto); ?>" alt="" width="68" height="52" loading="lazy"><?php else: ?><div class="ket-thumb">no foto</div><?php endif; ?></td>
                    <td>
                        <div class="ket-judul">
                            <strong><?php echo etalase_h($p['nama']); ?></strong>
                            <span class="tag <?php echo etalase_tag_class((string) $p['kondisi']); ?>"><?php echo etalase_h($p['kondisi']); ?></span>
                        </div>
                        <?php if ($spek): ?><span class="ket-spek"><?php echo etalase_h(implode(' • ', $spek)); ?></span><?php endif; ?>
                    </td>
                    <td class="ket-harga"><strong><?php echo etalase_rupiah($p['harga']); ?></strong></td>
                    <td><span class="badge <?php echo $habis ? 'badge-batal' : 'badge-selesai'; ?>"><?php echo (int) $p['stok']; ?> unit</span></td>
                    <td><span class="badge <?php echo ((int) $p['aktif']) === 1 ? 'badge-proses' : 'badge-abu'; ?>"><?php echo ((int) $p['aktif']) === 1 ? 'Tampil' : 'Disembunyikan'; ?></span></td>
                    <td>
                        <div class="ket-aksi">
                            <a class="ket-btn ket-utama" href="produk_form.php?id=<?php echo (int) $p['id_products']; ?>">Edit</a>
                            <details class="ket-menu">
                                <summary class="ket-btn" aria-label="Aksi lain untuk <?php echo etalase_h($p['nama']); ?>">&#8942;</summary>
                                <div class="ket-menu-isi">
                                    <a class="ket-item" href="produk.php?id=<?php echo (int) $p['id_products']; ?>" target="_blank" rel="noopener">Lihat</a>
                            <form method="POST">
                                <input type="hidden" name="tracking_csrf_token" value="<?php echo $csrf; ?>">
                                <input type="hidden" name="aksi" value="toggle">
                                <input type="hidden" name="id" value="<?php echo (int) $p['id_products']; ?>">
                                <button type="submit" class="ket-item"><?php echo ((int) $p['aktif']) === 1 ? 'Sembunyikan' : 'Tampilkan'; ?></button>
                            </form>
                            <form method="POST" onsubmit="return confirm('Hapus produk ini beserta fotonya? Riwayat pesanan tetap tersimpan.');">
                                <input type="hidden" name="tracking_csrf_token" value="<?php echo $csrf; ?>">
                                <input type="hidden" name="aksi" value="hapus">
                                <input type="hidden" name="id" value="<?php echo (int) $p['id_products']; ?>">
                                <button type="submit" class="ket-item ket-bahaya">Hapus</button>
                            </form>
                                </div>
                            </details>
                        </div>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    </div>
</div>
<script>
(function () {
    // Menu dibuat melayang agar tidak terpotong oleh area gulir tabel
    var menus = document.querySelectorAll('.ket-menu');
    function tutup(kecuali) {
        menus.forEach(function (m) { if (m !== kecuali) m.open = false; });
    }
    menus.forEach(function (menu) {
        menu.addEventListener('toggle', function () {
            if (!menu.open) return;
            tutup(menu);
            var isi = menu.querySelector('.ket-menu-isi');
            var tombol = menu.querySelector('summary').getBoundingClientRect();
            isi.style.position = 'fixed';
            isi.style.zIndex = '1000';
            isi.style.marginTop = '0';
            isi.style.left = Math.max(8, tombol.right - isi.offsetWidth) + 'px';
            var bawah = tombol.bottom + 4;
            isi.style.top = (bawah + isi.offsetHeight > window.innerHeight ? tombol.top - isi.offsetHeight - 4 : bawah) + 'px';
        });
    });
    document.addEventListener('click', function (e) { tutup(e.target.closest('.ket-menu')); }, true);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutup(null); });
    window.addEventListener('scroll', function () { tutup(null); }, true);
    window.addEventListener('resize', function () { tutup(null); });
}());
</script>
<?php require 'includes/footer.php'; ?>
