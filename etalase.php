<?php
require 'config.php';
require_once 'includes/etalase.php';

$q = isset($_GET['q']) && is_string($_GET['q']) ? substr(trim($_GET['q']), 0, 60) : '';
$filter = isset($_GET['kondisi']) && is_string($_GET['kondisi']) ? $_GET['kondisi'] : 'semua';
if (!in_array($filter, ['semua', 'baru', 'second'], true)) {
    $filter = 'semua';
}
$halaman = isset($_GET['page']) && is_string($_GET['page']) ? max(1, (int) $_GET['page']) : 1;

$produk = [];
$total = 0;
$galat = '';

try {
    etalase_pastikan_tabel($koneksi);

    $where = 'aktif = 1';
    $tipe = '';
    $param = [];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '\\%_') . '%';
        $where .= ' AND (nama LIKE ? OR prosesor LIKE ? OR ram LIKE ? OR storage LIKE ?)';
        array_push($param, $like, $like, $like, $like);
        $tipe .= 'ssss';
    }
    if ($filter === 'baru') {
        $where .= " AND kondisi = 'Baru'";
    } elseif ($filter === 'second') {
        $where .= " AND kondisi <> 'Baru'";
    }

    $hitung = $koneksi->prepare("SELECT COUNT(*) AS total FROM products WHERE $where");
    if ($param) {
        $hitung->bind_param($tipe, ...$param);
    }
    $hitung->execute();
    $total = (int) $hitung->get_result()->fetch_assoc()['total'];

    $offset = ($halaman - 1) * ETALASE_PER_HALAMAN;
    $daftar = $koneksi->prepare("SELECT * FROM products WHERE $where ORDER BY (stok > 0) DESC, id_products DESC LIMIT ? OFFSET ?");
    $param2 = array_merge($param, [ETALASE_PER_HALAMAN, $offset]);
    $daftar->bind_param($tipe . 'ii', ...$param2);
    $daftar->execute();
    $produk = $daftar->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    error_log('[rabbani] etalase gagal: ' . $e->getMessage());
    $galat = 'Etalase sedang tidak dapat dimuat. Coba lagi beberapa saat lagi.';
}

$pelanggan = isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'customer';
$accountStatus = null;
if ($pelanggan) {
    try {
        $accountStatus = get_customer_account_status($koneksi, (int) $_SESSION['user_id']);
    } catch (Throwable $e) {
        error_log('[rabbani] status akun gagal: ' . $e->getMessage());
    }
}

$url = function (array $timpa) use ($q, $filter) {
    $p = array_merge(['q' => $q, 'kondisi' => $filter, 'page' => 1], $timpa);
    if ($p['q'] === '') {
        unset($p['q']);
    }
    if ($p['kondisi'] === 'semua') {
        unset($p['kondisi']);
    }
    if ((int) $p['page'] <= 1) {
        unset($p['page']);
    }
    return 'etalase.php' . ($p ? '?' . http_build_query($p) : '');
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Etalase Laptop - <?php echo etalase_h(NAMA_TOKO); ?></title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="assets/etalase.css">
</head>
<body>
<?php if ($pelanggan) { require 'includes/navbar.php'; } else { public_nav('etalase'); } ?>
<main class="band" style="border-top:0;">
    <div class="wrap ep-wrap">
        <div class="section-bar">
            <div>
                <h2>Etalase Laptop Pilihan</h2>
                <p class="muted" style="margin:0;">Unit baru &amp; second mulus lulus inspeksi 25 titik teknisi <?php echo etalase_h(NAMA_TOKO); ?>.</p>
            </div>
        </div>

        <div class="ep-toolbar">
            <div class="chips">
                <a class="chip<?php echo $filter === 'semua' ? ' active' : ''; ?>" href="<?php echo etalase_h($url(['kondisi' => 'semua'])); ?>">Semua</a>
                <a class="chip<?php echo $filter === 'baru' ? ' active' : ''; ?>" href="<?php echo etalase_h($url(['kondisi' => 'baru'])); ?>">Baru</a>
                <a class="chip<?php echo $filter === 'second' ? ' active' : ''; ?>" href="<?php echo etalase_h($url(['kondisi' => 'second'])); ?>">Second</a>
            </div>
            <form method="GET" action="etalase.php">
                <?php if ($filter !== 'semua'): ?><input type="hidden" name="kondisi" value="<?php echo etalase_h($filter); ?>"><?php endif; ?>
                <div class="search-box">
                    <?php echo ikon('search', 18); ?>
                    <input type="text" name="q" value="<?php echo etalase_h($q); ?>" placeholder="Cari nama, prosesor, RAM..." aria-label="Cari unit" maxlength="60">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Cari</button>
            </form>
        </div>

        <?php if ($galat !== ''): ?>
            <div class="alert alert-error" role="alert"><?php echo etalase_h($galat); ?></div>
        <?php elseif (empty($produk)): ?>
            <div class="empty-card">
                <?php echo ($q !== '' || $filter !== 'semua') ? 'Tidak ada unit yang cocok dengan pencarian Anda.' : 'Belum ada unit di etalase. Silakan cek kembali nanti.'; ?>
            </div>
        <?php else: ?>
            <div class="ep-grid">
                <?php foreach ($produk as $p) { echo etalase_kartu($p); } ?>
            </div>
            <?php echo etalase_paginasi($total, ETALASE_PER_HALAMAN, $halaman, function ($i) use ($url) { return $url(['page' => $i]); }); ?>
        <?php endif; ?>
    </div>
</main>
<?php public_footer(); ?>
</body>
</html>
