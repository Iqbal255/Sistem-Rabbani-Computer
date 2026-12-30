<?php
// Modul Etalase: tabel, foto (diproses & disimpan hemat ruang), kartu produk, status pesanan.
require_once __DIR__ . '/tracking.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/tampilan.php';

const ETALASE_DIR = __DIR__ . '/../uploads/produk';
const ETALASE_URL = 'uploads/produk/';
const ETALASE_PER_HALAMAN = 12;

function etalase_h($teks): string
{
    return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
}

function etalase_rupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function etalase_opsi_kondisi(): array
{
    return ['Baru', 'Second Mulus', 'Second'];
}

function etalase_tag_class(string $kondisi): string
{
    return $kondisi === 'Baru' ? 'baru' : 'sekon';
}

function etalase_opsi_status(): array
{
    return [
        'baru'      => 'Baru masuk',
        'dihubungi' => 'Sudah dihubungi',
        'deal'      => 'Disepakati',
        'terjual'   => 'Terjual / diambil',
        'batal'     => 'Batal',
    ];
}

function etalase_badge_status(string $status): string
{
    $peta = [
        'baru'      => 'badge-pending',
        'dihubungi' => 'badge-proses',
        'deal'      => 'badge-konfirmasi',
        'terjual'   => 'badge-selesai',
        'batal'     => 'badge-batal',
    ];
    return $peta[$status] ?? 'badge-abu';
}

// Membuat tabel bila belum ada (aman dijalankan berulang; hasilnya diingat per sesi).
function etalase_pastikan_tabel(mysqli $koneksi): void
{
    if (!empty($_SESSION['etalase_tabel_v2'])) {
        return;
    }

    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS `products` (
            `id_products` INT(11) NOT NULL AUTO_INCREMENT,
            `nama` VARCHAR(150) NOT NULL,
            `kondisi` VARCHAR(20) NOT NULL DEFAULT 'Second Mulus',
            `harga` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `prosesor` VARCHAR(120) NULL DEFAULT NULL,
            `ram` VARCHAR(80) NULL DEFAULT NULL,
            `storage` VARCHAR(80) NULL DEFAULT NULL,
            `layar` VARCHAR(80) NULL DEFAULT NULL,
            `garansi` VARCHAR(80) NULL DEFAULT NULL,
            `deskripsi` TEXT NULL,
            `stok` INT NOT NULL DEFAULT 1,
            `foto` VARCHAR(40) NULL DEFAULT NULL,
            `aktif` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id_products`),
            KEY `idx_products_aktif` (`aktif`, `id_products`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS `product_orders` (
            `id_product_orders` INT(11) NOT NULL AUTO_INCREMENT,
            `order_code` VARCHAR(24) NOT NULL,
            `product_id` INT(11) NULL DEFAULT NULL,
            `product_nama` VARCHAR(150) NOT NULL,
            `product_harga` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `jenis` VARCHAR(10) NOT NULL DEFAULT 'pesan',
            `nama` VARCHAR(100) NOT NULL,
            `no_wa` VARCHAR(30) NOT NULL,
            `catatan` TEXT NULL,
            `customer_user_id` INT NULL DEFAULT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'baru',
            `admin_note` TEXT NULL,
            `terjual_at` DATETIME NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id_product_orders`),
            UNIQUE KEY `uq_product_orders_code` (`order_code`),
            KEY `idx_product_orders_status_time` (`status`, `created_at`),
            KEY `idx_product_orders_product` (`product_id`),
            KEY `idx_product_orders_customer` (`customer_user_id`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Tabel lama (dibuat sebelum fitur laporan) belum punya kolom tanggal terjual: tambahkan sekali.
    $kolom = $koneksi->query("SHOW COLUMNS FROM `product_orders` LIKE 'terjual_at'");
    if ($kolom->num_rows === 0) {
        $koneksi->query("ALTER TABLE `product_orders` ADD COLUMN `terjual_at` DATETIME NULL DEFAULT NULL AFTER `admin_note`");
        $koneksi->query("UPDATE `product_orders` SET `terjual_at` = `updated_at` WHERE `status` = 'terjual' AND `terjual_at` IS NULL");
    }

    $_SESSION['etalase_tabel_v2'] = true;
}

// ---------------------------------------------------------------- Foto

function etalase_nama_foto_valid($nama): bool
{
    return is_string($nama) && preg_match('/^[a-f0-9]{16}\.(webp|jpg)$/', $nama) === 1;
}

function etalase_foto_url($nama, bool $thumb = true): ?string
{
    if (!etalase_nama_foto_valid($nama)) {
        return null;
    }
    return ETALASE_URL . ($thumb ? 't_' : '') . $nama;
}

function etalase_hapus_foto($nama): void
{
    if (!etalase_nama_foto_valid($nama)) {
        return;
    }
    foreach ([ETALASE_DIR . '/' . $nama, ETALASE_DIR . '/t_' . $nama] as $berkas) {
        if (is_file($berkas)) {
            @unlink($berkas);
        }
    }
}

function etalase_tulis_gambar($sumber, string $tujuan, int $sisiMaks, bool $webp): bool
{
    $w = imagesx($sumber);
    $h = imagesy($sumber);
    $skala = min(1, $sisiMaks / max($w, $h));
    $nw = max(1, (int) round($w * $skala));
    $nh = max(1, (int) round($h * $skala));

    $kanvas = imagecreatetruecolor($nw, $nh);
    imagefill($kanvas, 0, 0, imagecolorallocate($kanvas, 255, 255, 255)); // latar putih untuk PNG transparan
    imagecopyresampled($kanvas, $sumber, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = $webp ? imagewebp($kanvas, $tujuan, 78) : imagejpeg($kanvas, $tujuan, 80);
    imagedestroy($kanvas);

    return $ok && is_file($tujuan);
}

/**
 * Memvalidasi & menyimpan foto unggahan. Foto dikodekan ulang (menghapus metadata) dan
 * dibuat dua ukuran: detail (maks. 1100 px) dan thumbnail (480 px), agar ruang hosting hemat.
 * Kembalian: [nama file atau null, pesan error].
 */
function etalase_simpan_foto(array $berkas): array
{
    $kode = $berkas['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($kode === UPLOAD_ERR_NO_FILE) {
        return [null, ''];
    }
    if ($kode !== UPLOAD_ERR_OK) {
        return [null, 'Unggah foto gagal (kode ' . (int) $kode . '). Coba foto yang lebih kecil.'];
    }
    if (!is_uploaded_file($berkas['tmp_name'])) {
        return [null, 'Berkas foto tidak valid.'];
    }
    if ($berkas['size'] > 6 * 1024 * 1024) {
        return [null, 'Ukuran foto terlalu besar (maksimal 6 MB).'];
    }

    $info = @getimagesize($berkas['tmp_name']);
    $tipeWebp = defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : 18;
    if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, $tipeWebp], true)) {
        return [null, 'Format foto harus JPG, PNG, atau WebP.'];
    }
    if ($info[0] * $info[1] > 16000000) {
        return [null, 'Resolusi foto terlalu besar. Pastikan JavaScript aktif agar foto dikompres otomatis sebelum diunggah.'];
    }
    if (!is_dir(ETALASE_DIR) && !@mkdir(ETALASE_DIR, 0755, true)) {
        return [null, 'Folder penyimpanan foto tidak dapat dibuat di server.'];
    }

    $dasar = bin2hex(random_bytes(8));

    if (function_exists('imagecreatefromstring') && function_exists('imagecopyresampled')) {
        $sumber = @imagecreatefromstring((string) file_get_contents($berkas['tmp_name']));
        if ($sumber !== false) {
            $webp = function_exists('imagewebp');
            $ext = $webp ? 'webp' : 'jpg';
            $nama = $dasar . '.' . $ext;
            $ok = etalase_tulis_gambar($sumber, ETALASE_DIR . '/' . $nama, 1100, $webp)
                && etalase_tulis_gambar($sumber, ETALASE_DIR . '/t_' . $nama, 480, $webp);
            imagedestroy($sumber);
            if ($ok) {
                return [$nama, ''];
            }
            etalase_hapus_foto($nama);
            return [null, 'Foto gagal diproses di server. Coba foto lain.'];
        }
    }

    // Cadangan bila GD tidak tersedia: terima JPG/WebP kecil (hasil kompres di browser) apa adanya.
    if (($info[2] === IMAGETYPE_JPEG || $info[2] === $tipeWebp) && $berkas['size'] <= 600 * 1024) {
        $ext = $info[2] === IMAGETYPE_JPEG ? 'jpg' : 'webp';
        $nama = $dasar . '.' . $ext;
        if (move_uploaded_file($berkas['tmp_name'], ETALASE_DIR . '/' . $nama) && @copy(ETALASE_DIR . '/' . $nama, ETALASE_DIR . '/t_' . $nama)) {
            return [$nama, ''];
        }
        etalase_hapus_foto($nama);
        return [null, 'Foto gagal disimpan di server.'];
    }

    return [null, 'Server tidak dapat memproses gambar. Gunakan foto JPG/WebP di bawah 600 KB.'];
}

// ---------------------------------------------------------------- Tampilan

function etalase_ikon(string $nama): string
{
    static $path = [
        'cpu'     => '<rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 1v3M15 1v3M9 20v3M15 20v3M20 9h3M20 14h3M1 9h3M1 14h3"/>',
        'ram'     => '<rect x="2" y="7" width="20" height="10" rx="1"/><path d="M6 17v3M10 17v3M14 17v3M18 17v3M6 11v2M10 11v2M14 11v2M18 11v2"/>',
        'drive'   => '<path d="M22 12H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/><path d="M6 16h.01M10 16h.01"/>',
        'monitor' => '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>',
        'shield'  => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
    ];
    return '<svg class="ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($path[$nama] ?? '') . '</svg>';
}

function etalase_kartu(array $p): string
{
    $id = (int) $p['id_products'];
    $habis = ((int) $p['stok']) <= 0;
    $foto = etalase_foto_url($p['foto'] ?? null, true);

    $media = $foto !== null
        ? '<img src="' . etalase_h($foto) . '" alt="' . etalase_h($p['nama']) . '" width="480" height="300" loading="lazy">'
        : '<div class="ep-noimg">' . ikon_laptop() . '</div>';
    if ($habis) {
        $media .= '<span class="ep-habis">Stok habis</span>';
    }

    $spek = '';
    foreach ([['prosesor', 'cpu'], ['ram', 'ram'], ['storage', 'drive']] as $s) {
        $nilai = trim((string) ($p[$s[0]] ?? ''));
        if ($nilai !== '') {
            $spek .= '<li>' . etalase_ikon($s[1]) . '<span>' . etalase_h($nilai) . '</span></li>';
        }
    }

    $kondisi = (string) $p['kondisi'];
    return '<article class="ep-card">'
        . '<a class="ep-media" href="produk.php?id=' . $id . '" tabindex="-1" aria-hidden="true">' . $media . '</a>'
        . '<div class="ep-body">'
        . '<div class="ep-head"><h3><a href="produk.php?id=' . $id . '">' . etalase_h($p['nama']) . '</a></h3>'
        . '<span class="tag ' . etalase_tag_class($kondisi) . '">' . etalase_h($kondisi) . '</span></div>'
        . ($spek !== '' ? '<ul class="ep-specs">' . $spek . '</ul>' : '')
        . '<div class="ep-price">' . etalase_rupiah($p['harga']) . '</div>'
        . '<div class="ep-actions">'
        . '<a class="btn btn-secondary btn-sm" href="produk.php?id=' . $id . '">Detail</a>'
        . '<a class="btn btn-primary btn-sm" href="produk.php?id=' . $id . '#pesan">' . ($habis ? 'Tanya Unit' : 'Pesan / Tanya Unit') . '</a>'
        . '</div></div></article>';
}

function etalase_paginasi(int $total, int $perHalaman, int $halaman, callable $url): string
{
    $jumlah = (int) ceil($total / max(1, $perHalaman));
    if ($jumlah <= 1) {
        return '';
    }
    $html = '<nav class="ep-paginasi" aria-label="Halaman">';
    for ($i = 1; $i <= $jumlah; $i++) {
        $html .= '<a class="chip' . ($i === $halaman ? ' active' : '') . '" href="' . etalase_h($url($i)) . '">' . $i . '</a>';
    }
    return $html . '</nav>';
}

function etalase_wa_pelanggan(string $noWa, string $pesan = ''): ?string
{
    $d = normalisasi_wa($noWa);
    if (strlen($d) < 9) {
        return null;
    }
    if ($d[0] === '0') {
        $d = '62' . substr($d, 1);
    }
    return 'https://wa.me/' . $d . ($pesan !== '' ? '?text=' . rawurlencode($pesan) : '');
}

// ---------------------------------------------------------------- Pesanan

/**
 * Mengubah status pesanan. Saat masuk ke "terjual" stok produk berkurang 1 dan saat keluar
 * dari "terjual" stok dikembalikan, semuanya dalam satu transaksi.
 */
function etalase_ubah_status_pesanan(mysqli $koneksi, int $id, string $statusBaru, string $catatan): void
{
    if (!array_key_exists($statusBaru, etalase_opsi_status())) {
        throw new RuntimeException('Status pesanan tidak valid.');
    }

    $koneksi->begin_transaction();
    try {
        $cek = $koneksi->prepare("SELECT status, product_id FROM product_orders WHERE id_product_orders = ? FOR UPDATE");
        $cek->bind_param('i', $id);
        $cek->execute();
        $baris = $cek->get_result()->fetch_assoc();
        if (!$baris) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }

        $lama = (string) $baris['status'];
        $produkId = $baris['product_id'] !== null ? (int) $baris['product_id'] : null;

        if ($produkId !== null && $statusBaru === 'terjual' && $lama !== 'terjual') {
            $kurangi = $koneksi->prepare("UPDATE products SET stok = stok - 1 WHERE id_products = ? AND stok > 0");
            $kurangi->bind_param('i', $produkId);
            $kurangi->execute();
            if ($kurangi->affected_rows !== 1) {
                throw new RuntimeException('Stok produk sudah habis. Tambah stok lebih dulu sebelum menandai terjual.');
            }
        } elseif ($produkId !== null && $lama === 'terjual' && $statusBaru !== 'terjual') {
            $kembali = $koneksi->prepare("UPDATE products SET stok = stok + 1 WHERE id_products = ?");
            $kembali->bind_param('i', $produkId);
            $kembali->execute();
        }

        // Catat kapan unit ditandai terjual (dasar laporan penjualan); kosongkan bila status dibatalkan.
        if ($statusBaru === 'terjual' && $lama !== 'terjual') {
            $sql = "UPDATE product_orders SET status = ?, admin_note = ?, terjual_at = NOW() WHERE id_product_orders = ?";
        } elseif ($statusBaru !== 'terjual') {
            $sql = "UPDATE product_orders SET status = ?, admin_note = ?, terjual_at = NULL WHERE id_product_orders = ?";
        } else {
            $sql = "UPDATE product_orders SET status = ?, admin_note = ? WHERE id_product_orders = ?";
        }
        $ubah = $koneksi->prepare($sql);
        $ubah->bind_param('ssi', $statusBaru, $catatan, $id);
        $ubah->execute();

        $koneksi->commit();
    } catch (Throwable $e) {
        $koneksi->rollback();
        throw $e;
    }
}
