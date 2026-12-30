<?php
require 'config.php';
require_once 'includes/etalase.php';

$id = isset($_GET['id']) && is_string($_GET['id']) ? (int) $_GET['id'] : 0;
$produk = null;
$galat = '';
$errForm = '';
$flash = null;
$nilai = ['jenis' => 'pesan', 'nama' => '', 'no_wa' => '', 'catatan' => ''];
$customerId = (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'customer') ? (int) $_SESSION['user_id'] : null;

try {
    etalase_pastikan_tabel($koneksi);

    $stmt = $koneksi->prepare("SELECT * FROM products WHERE id_products = ? AND aktif = 1");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $produk = $stmt->get_result()->fetch_assoc();

    // Pelanggan yang sudah masuk: isi nama & WhatsApp otomatis.
    if ($produk && $customerId !== null) {
        $u = $koneksi->prepare("SELECT nama, no_wa FROM users WHERE id_users = ? AND role = 'customer'");
        $u->bind_param('i', $customerId);
        $u->execute();
        $akun = $u->get_result()->fetch_assoc();
        if ($akun) {
            $nilai['nama'] = (string) $akun['nama'];
            $nilai['no_wa'] = (string) ($akun['no_wa'] ?? '');
        }
    }
} catch (Throwable $e) {
    error_log('[rabbani] produk gagal: ' . $e->getMessage());
    $galat = 'Halaman produk sedang tidak dapat dimuat. Coba lagi beberapa saat lagi.';
}

if ($produk && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $nilai['jenis'] = post_str('jenis');
    $nilai['nama'] = post_str('nama');
    $nilai['no_wa'] = post_str('no_wa');
    $nilai['catatan'] = post_str('catatan');
    $stok = (int) $produk['stok'];
    $kunci = 'pesan:' . ($_SERVER['REMOTE_ADDR'] ?? 'x');

    if (!tracking_csrf_is_valid()) {
        $errForm = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } elseif (post_str('website') !== '') {
        $errForm = 'Permintaan tidak dapat diproses.';
    } elseif (!in_array($nilai['jenis'], ['pesan', 'tanya'], true)) {
        $errForm = 'Pilih jenis permintaan: pesan unit atau bertanya.';
    } elseif ($nilai['jenis'] === 'pesan' && $stok <= 0) {
        $errForm = 'Stok unit ini sedang habis. Anda tetap dapat mengirim pertanyaan.';
    } elseif ($nilai['nama'] === '' || strlen($nilai['nama']) > 100) {
        $errForm = 'Nama wajib diisi dan maksimal 100 karakter.';
    } elseif (!preg_match('/^\+?[0-9\s()-]{8,30}$/', $nilai['no_wa'])) {
        $errForm = 'Masukkan nomor WhatsApp yang valid (8–30 digit).';
    } elseif (strlen($nilai['catatan']) > 500) {
        $errForm = 'Catatan maksimal 500 karakter.';
    } else {
        try {
            login_throttle_ensure_table($koneksi);
            if (login_is_locked($koneksi, $kunci)) {
                $errForm = 'Terlalu banyak pengiriman dalam waktu singkat. Coba lagi dalam ' . LOGIN_WINDOW_MINUTES . ' menit.';
            } else {
                $kode = '';
                $pid = (int) $produk['id_products'];
                $pnama = (string) $produk['nama'];
                $pharga = (float) $produk['harga'];
                $jenis = $nilai['jenis'];
                $nama = $nilai['nama'];
                $wa = $nilai['no_wa'];
                $catatan = $nilai['catatan'];

                $simpan = $koneksi->prepare(
                    "INSERT INTO product_orders (order_code, product_id, product_nama, product_harga, jenis, nama, no_wa, catatan, customer_user_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $simpan->bind_param('sisdssssi', $kode, $pid, $pnama, $pharga, $jenis, $nama, $wa, $catatan, $customerId);

                $tersimpan = false;
                for ($i = 0; $i < 5 && !$tersimpan; $i++) {
                    $kode = 'PSN-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
                    try {
                        $simpan->execute();
                        $tersimpan = true;
                    } catch (mysqli_sql_exception $e) {
                        if ((int) $e->getCode() !== 1062) {
                            throw $e;
                        }
                    }
                }
                if (!$tersimpan) {
                    throw new RuntimeException('Kode pesanan bentrok berulang kali.');
                }

                login_record_failure($koneksi, $kunci); // dihitung sebagai satu pengiriman untuk pembatasan laju
                $_SESSION['etalase_flash'] = ['kode' => $kode, 'jenis' => $jenis, 'produk' => $pnama];
                header('Location: produk.php?id=' . $pid . '#pesan');
                exit;
            }
        } catch (Throwable $e) {
            error_log('[rabbani] pesan gagal: ' . $e->getMessage());
            $errForm = 'Permintaan gagal dikirim. Coba lagi beberapa saat lagi.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_SESSION['etalase_flash'])) {
    $flash = $_SESSION['etalase_flash'];
    unset($_SESSION['etalase_flash']);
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

if (!$produk) {
    http_response_code($galat !== '' ? 500 : 404);
}
$judul = $produk ? $produk['nama'] : 'Produk tidak ditemukan';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo etalase_h($judul); ?> - <?php echo etalase_h(NAMA_TOKO); ?></title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="assets/etalase.css">
</head>
<body>
<?php if ($pelanggan) { require 'includes/navbar.php'; } else { public_nav('etalase'); } ?>
<main class="band" style="border-top:0;">
    <div class="wrap ep-wrap">
<?php if (!$produk): ?>
        <div class="empty-card">
            <?php echo $galat !== '' ? etalase_h($galat) : 'Unit tidak ditemukan atau sudah tidak ditampilkan di etalase.'; ?>
            <div style="margin-top:14px;"><a class="btn btn-primary btn-sm" href="etalase.php">Kembali ke etalase</a></div>
        </div>
<?php else:
    $habis = ((int) $produk['stok']) <= 0;
    $foto = etalase_foto_url($produk['foto'] ?? null, false);
    $kondisi = (string) $produk['kondisi'];
    $baris = [
        ['Kondisi', $kondisi],
        ['Prosesor', $produk['prosesor'] ?? ''],
        ['RAM', $produk['ram'] ?? ''],
        ['Penyimpanan', $produk['storage'] ?? ''],
        ['Layar', $produk['layar'] ?? ''],
        ['Garansi', $produk['garansi'] ?? ''],
    ];
?>
        <p class="ep-crumb muted"><a href="beranda.php">Beranda</a> &rsaquo; <a href="etalase.php">Etalase</a> &rsaquo; <?php echo etalase_h($produk['nama']); ?></p>

        <div class="ep-detail">
            <div class="ep-photo">
                <?php if ($foto !== null): ?>
                    <img src="<?php echo etalase_h($foto); ?>" alt="<?php echo etalase_h($produk['nama']); ?>" width="1100" height="825">
                <?php else: ?>
                    <div class="ep-noimg"><?php echo ikon_laptop(); ?></div>
                <?php endif; ?>
                <?php if ($habis): ?><span class="ep-habis">Stok habis</span><?php endif; ?>
            </div>

            <div class="ep-info">
                <span class="tag <?php echo etalase_tag_class($kondisi); ?>"><?php echo etalase_h($kondisi); ?></span>
                <h1><?php echo etalase_h($produk['nama']); ?></h1>
                <div class="ep-price"><?php echo etalase_rupiah($produk['harga']); ?></div>
                <div class="ep-stok <?php echo $habis ? 'habis' : 'ada'; ?>">
                    <?php echo $habis ? 'Stok habis' : 'Stok tersedia: ' . (int) $produk['stok'] . ' unit'; ?>
                </div>

                <table class="ep-table">
                    <?php foreach ($baris as $b): if (trim((string) $b[1]) === '') { continue; } ?>
                        <tr><th><?php echo etalase_h($b[0]); ?></th><td><?php echo etalase_h($b[1]); ?></td></tr>
                    <?php endforeach; ?>
                </table>

                <?php if (trim((string) ($produk['deskripsi'] ?? '')) !== ''): ?>
                    <div class="ep-desc"><?php echo nl2br(etalase_h($produk['deskripsi'])); ?></div>
                <?php endif; ?>

                <div style="margin-top:18px;">
                    <a class="btn btn-primary" href="#pesan"><?php echo $habis ? 'Tanya Unit' : 'Pesan / Tanya Unit'; ?></a>
                </div>
            </div>
        </div>

        <section class="dashboard-card ep-order" id="pesan">
<?php if ($flash !== null):
    $waToko = wa_toko_url('Halo ' . NAMA_TOKO . ', saya baru mengirim ' . ($flash['jenis'] === 'pesan' ? 'pesanan' : 'pertanyaan') . ' ' . $flash['kode'] . ' untuk unit ' . $flash['produk'] . '.');
?>
            <div class="alert alert-ok" role="status">
                <strong><?php echo $flash['jenis'] === 'pesan' ? 'Pesanan terkirim!' : 'Pertanyaan terkirim!'; ?></strong>
                Kode: <span class="code"><?php echo etalase_h($flash['kode']); ?></span>. Admin akan menghubungi Anda lewat WhatsApp.
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
                <?php if ($waToko !== null): ?><a class="btn btn-ok btn-sm" target="_blank" rel="noopener" href="<?php echo etalase_h($waToko); ?>">Kirim juga lewat WhatsApp</a><?php endif; ?>
                <a class="btn btn-secondary btn-sm" href="etalase.php">Lihat unit lain</a>
            </div>
<?php else: ?>
            <h2>Pesan / Tanya Unit Ini</h2>
            <p class="muted" style="margin:0 0 16px;font-size:.88rem;">Isi data berikut. Admin akan menghubungi Anda lewat WhatsApp untuk konfirmasi. Belum ada pembayaran pada tahap ini.</p>

            <?php if ($errForm !== ''): ?><div class="alert alert-error" role="alert"><?php echo etalase_h($errForm); ?></div><?php endif; ?>

            <form method="POST" action="produk.php?id=<?php echo (int) $produk['id_products']; ?>#pesan">
                <input type="hidden" name="tracking_csrf_token" value="<?php echo etalase_h(tracking_csrf_token()); ?>">
                <div class="ep-hp" aria-hidden="true"><label for="website">Jangan diisi</label><input id="website" name="website" type="text" tabindex="-1" autocomplete="off"></div>

                <div class="ep-field">
                    <span class="ep-label">Saya ingin</span>
                    <div class="ep-pilihan">
                        <label><input type="radio" name="jenis" value="pesan" <?php echo ($nilai['jenis'] === 'pesan' && !$habis) ? 'checked' : ''; ?> <?php echo $habis ? 'disabled' : ''; ?>> <span>Memesan unit ini</span></label>
                        <label><input type="radio" name="jenis" value="tanya" <?php echo ($nilai['jenis'] === 'tanya' || $habis) ? 'checked' : ''; ?>> <span>Bertanya dulu</span></label>
                    </div>
                    <?php if ($habis): ?><div class="ep-hint">Stok sedang habis, jadi hanya tersedia pilihan bertanya.</div><?php endif; ?>
                </div>

                <div class="ep-row2">
                    <div class="ep-field">
                        <label for="nama">Nama</label>
                        <input class="ep-input" id="nama" name="nama" type="text" maxlength="100" required autocomplete="name" value="<?php echo etalase_h($nilai['nama']); ?>">
                    </div>
                    <div class="ep-field">
                        <label for="no_wa">Nomor WhatsApp</label>
                        <input class="ep-input" id="no_wa" name="no_wa" type="tel" maxlength="30" required autocomplete="tel" placeholder="Contoh: 0812xxxxxxx" value="<?php echo etalase_h($nilai['no_wa']); ?>">
                    </div>
                </div>

                <div class="ep-field">
                    <label for="catatan">Catatan (opsional)</label>
                    <textarea class="ep-input" id="catatan" name="catatan" maxlength="500" placeholder="Contoh: Apakah masih ada? Bisa dicoba dulu? Mau tukar tambah?"><?php echo etalase_h($nilai['catatan']); ?></textarea>
                </div>

                <button type="submit" class="btn btn-primary">Kirim</button>
            </form>
<?php endif; ?>
        </section>
<?php endif; ?>
    </div>
</main>
<?php public_footer(); ?>
</body>
</html>
