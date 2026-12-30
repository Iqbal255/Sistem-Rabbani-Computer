<?php
// =========================================================
// Konfigurasi aplikasi
//
// Kredensial database TIDAK ditulis di sini. Salin
// config.local.example.php menjadi config.local.php lalu isi
// data database (lokal XAMPP maupun hosting InfinityFree).
// Jika config.local.php tidak ada, dipakai default XAMPP.
// =========================================================
$localConfig = __DIR__ . '/config.local.php';
if (is_file($localConfig)) {
    require $localConfig;
}

defined('APP_DEBUG') || define('APP_DEBUG', false);   // true hanya untuk komputer lokal
defined('DB_HOST')   || define('DB_HOST', 'localhost');
defined('DB_USER')   || define('DB_USER', 'root');
defined('DB_PASS')   || define('DB_PASS', '');
defined('DB_NAME')   || define('DB_NAME', 'rabbani_komputer');

// Info toko (dipakai di header & cetak nota)
defined('NAMA_TOKO')   || define('NAMA_TOKO', 'RABBANI COMPUTER');
defined('ALAMAT_TOKO') || define('ALAMAT_TOKO', 'Jalan Polyfin Jl. Raya Cipacing No.4, Cipacing, Kec. Jatinangor, Kabupaten Bandung, Jawa Barat 40394');
defined('TELP_TOKO')   || define('TELP_TOKO', '0000-0000');
defined('NOREK_BCA')   || define('NOREK_BCA', 'Informasi rekening demo belum diatur');

// Error: tampil di layar hanya saat APP_DEBUG; selain itu dicatat ke log server.
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('display_startup_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

date_default_timezone_set('Asia/Jakarta');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $koneksi = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $koneksi->set_charset('utf8mb4');
    $koneksi->query("SET time_zone = '+07:00'");
} catch (mysqli_sql_exception $e) {
    error_log('[rabbani] Koneksi database gagal: ' . $e->getMessage());
    http_response_code(500);
    die(APP_DEBUG
        ? 'Koneksi database gagal. Detail error: ' . htmlspecialchars($e->getMessage())
        : 'Koneksi database gagal. Periksa pengaturan database atau hubungi admin.');
}

// Session: cookie hanya lewat HTTP(S) (tidak bisa dibaca JavaScript) dan tidak ikut permintaan lintas situs.
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $isHttps,
    ]);
    session_start();
}

// Seragamkan nama kolom kunci utama (id -> id_<tabel>) pada database lama secara otomatis.
require_once __DIR__ . '/includes/skema.php';
skema_migrasi_kunci_utama($koneksi);
