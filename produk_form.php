<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/etalase.php';

$galat = '';
$id = isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;
$baris = null;

try {
    etalase_pastikan_tabel($koneksi);
    if ($id > 0) {
        $s = $koneksi->prepare("SELECT * FROM products WHERE id_products = ?");
        $s->bind_param('i', $id);
        $s->execute();
        $baris = $s->get_result()->fetch_assoc();
        if (!$baris) {
            $_SESSION['etalase_flash_admin'] = 'Produk yang ingin diedit tidak ditemukan.';
            header('Location: kelola_etalase.php');
            exit;
        }
    }
} catch (Throwable $e) {
    error_log('[rabbani] produk_form gagal: ' . $e->getMessage());
    $galat = 'Data produk tidak dapat dimuat.';
}

$form = [
    'nama' => $baris['nama'] ?? '',
    'kondisi' => $baris['kondisi'] ?? 'Second Mulus',
    'harga' => isset($baris['harga']) ? (string) (int) $baris['harga'] : '',
    'prosesor' => $baris['prosesor'] ?? '',
    'ram' => $baris['ram'] ?? '',
    'storage' => $baris['storage'] ?? '',
    'layar' => $baris['layar'] ?? '',
    'garansi' => $baris['garansi'] ?? '',
    'deskripsi' => $baris['deskripsi'] ?? '',
    'stok' => isset($baris['stok']) ? (string) (int) $baris['stok'] : '1',
    'aktif' => isset($baris['aktif']) ? (int) $baris['aktif'] : 1,
];
if ($baris && fmod((float) $baris['harga'], 1.0) != 0.0) {
    $form['harga'] = number_format((float) $baris['harga'], 2, ',', '');
}

if ($galat === '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['nama', 'kondisi', 'harga', 'prosesor', 'ram', 'storage', 'layar', 'garansi', 'deskripsi', 'stok'] as $k) {
        $form[$k] = post_str($k);
    }
    $form['aktif'] = isset($_POST['aktif']) ? 1 : 0;
    $hapusFoto = isset($_POST['hapus_foto']);

    $harga = 0;
    $hargaOk = parse_tracking_amount($form['harga'], $harga);

    if (!tracking_csrf_is_valid()) {
        $galat = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } elseif ($form['nama'] === '' || strlen($form['nama']) > 150) {
        $galat = 'Nama produk wajib diisi (maksimal 150 karakter).';
    } elseif (!in_array($form['kondisi'], etalase_opsi_kondisi(), true)) {
        $galat = 'Kondisi produk tidak valid.';
    } elseif (!$hargaOk || $harga <= 0) {
        $galat = 'Harga harus berupa angka rupiah lebih dari 0, contoh: 9450000 atau 9.450.000.';
    } elseif (!ctype_digit($form['stok']) || (int) $form['stok'] > 9999) {
        $galat = 'Stok harus berupa angka 0 sampai 9999.';
    } elseif (strlen($form['prosesor']) > 120 || strlen($form['ram']) > 80 || strlen($form['storage']) > 80 || strlen($form['layar']) > 80 || strlen($form['garansi']) > 80) {
        $galat = 'Salah satu kolom spesifikasi terlalu panjang.';
    } elseif (strlen($form['deskripsi']) > 3000) {
        $galat = 'Deskripsi maksimal 3000 karakter.';
    } else {
        list($fotoBaru, $galatFoto) = etalase_simpan_foto(isset($_FILES['foto']) ? $_FILES['foto'] : ['error' => UPLOAD_ERR_NO_FILE]);
        if ($galatFoto !== '') {
            $galat = $galatFoto;
        } else {
            $fotoLama = $baris['foto'] ?? null;
            $fotoAkhir = $fotoLama;
            if ($fotoBaru !== null) {
                $fotoAkhir = $fotoBaru;
            } elseif ($hapusFoto) {
                $fotoAkhir = null;
            }

            $opsi = function ($v) { return $v === '' ? null : $v; };
            $nama = $form['nama'];
            $kondisi = $form['kondisi'];
            $prosesor = $opsi($form['prosesor']);
            $ram = $opsi($form['ram']);
            $storage = $opsi($form['storage']);
            $layar = $opsi($form['layar']);
            $garansi = $opsi($form['garansi']);
            $deskripsi = $opsi($form['deskripsi']);
            $stok = (int) $form['stok'];
            $aktif = $form['aktif'];

            try {
                if ($baris) {
                    $q = $koneksi->prepare(
                        "UPDATE products SET nama=?, kondisi=?, harga=?, prosesor=?, ram=?, storage=?, layar=?, garansi=?, deskripsi=?, stok=?, foto=?, aktif=? WHERE id_products=?"
                    );
                    $q->bind_param('ssdssssssisii', $nama, $kondisi, $harga, $prosesor, $ram, $storage, $layar, $garansi, $deskripsi, $stok, $fotoAkhir, $aktif, $id);
                } else {
                    $q = $koneksi->prepare(
                        "INSERT INTO products (nama, kondisi, harga, prosesor, ram, storage, layar, garansi, deskripsi, stok, foto, aktif) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    $q->bind_param('ssdssssssisi', $nama, $kondisi, $harga, $prosesor, $ram, $storage, $layar, $garansi, $deskripsi, $stok, $fotoAkhir, $aktif);
                }
                $q->execute();

                if ($fotoLama !== null && $fotoLama !== $fotoAkhir) {
                    etalase_hapus_foto($fotoLama);
                }
                $_SESSION['etalase_flash_admin'] = $baris ? 'Produk berhasil diperbarui.' : 'Produk berhasil ditambahkan ke etalase.';
                header('Location: kelola_etalase.php');
                exit;
            } catch (Throwable $e) {
                if ($fotoBaru !== null) {
                    etalase_hapus_foto($fotoBaru);
                }
                $galat = 'Gagal menyimpan produk: ' . public_error_message($e, 'terjadi kesalahan pada database.');
            }
        }
    }
}

$fotoSekarang = $baris ? etalase_foto_url($baris['foto'] ?? null, false) : null;

// Diagnosis singkat kemampuan server untuk memproses foto (ditampilkan di bawah kolom foto).
$diagFoto = [
    'GD' => function_exists('imagecreatefromstring') && function_exists('imagecopyresampled'),
    'WebP' => function_exists('imagewebp'),
    'Folder foto bisa ditulis' => is_dir(ETALASE_DIR) ? is_writable(ETALASE_DIR) : is_writable(dirname(ETALASE_DIR)),
];
$batasUnggah = (string) ini_get('upload_max_filesize');
$judul_halaman = $baris ? 'Edit Produk' : 'Tambah Produk';
require 'includes/header.php';
require 'includes/produk_form_view.php';
require 'includes/footer.php';
