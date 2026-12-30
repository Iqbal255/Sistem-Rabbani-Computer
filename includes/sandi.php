<?php
// Fungsi bantu lupa / reset kata sandi.
// Alur pelanggan: ajukan permintaan (username + WA) -> admin verifikasi lewat WhatsApp
// -> admin membuat tautan sekali pakai (60 menit) -> pelanggan membuat kata sandi baru.
require_once __DIR__ . '/tracking.php';
require_once __DIR__ . '/security.php';

const SANDI_MASA_BERLAKU_MENIT = 60;

// Membuat tabel permintaan reset bila belum ada (hanya hash token yang disimpan, bukan token-nya).
function sandi_pastikan_tabel(mysqli $koneksi): void
{
    if (!empty($_SESSION['sandi_tabel_ok'])) {
        return;
    }

    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS `password_resets` (
            `id_password_resets` INT(11) NOT NULL AUTO_INCREMENT,
            `user_id` INT NOT NULL,
            `status` VARCHAR(12) NOT NULL DEFAULT 'pending',
            `token_hash` CHAR(64) NULL DEFAULT NULL,
            `expires_at` DATETIME NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `handled_by` INT NULL DEFAULT NULL,
            `handled_at` DATETIME NULL DEFAULT NULL,
            `used_at` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`id_password_resets`),
            UNIQUE KEY `uq_password_resets_token` (`token_hash`),
            KEY `idx_password_resets_status` (`status`, `created_at`),
            KEY `idx_password_resets_user` (`user_id`, `status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $_SESSION['sandi_tabel_ok'] = true;
}

// Samakan format nomor WA (0812..., +62812..., 62812...) agar bisa dibandingkan.
function sandi_normalisasi_wa($no): string
{
    $d = preg_replace('/\D/', '', (string) $no);
    if (strncmp($d, '62', 2) === 0) {
        $d = '0' . substr($d, 2);
    }
    return $d;
}

// Alamat dasar situs (https://domain/folder) untuk membuat tautan reset.
function sandi_url_dasar(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^[A-Za-z0-9.-]+(:\d{1,5})?$/', $host)) {
        $host = 'localhost';
    }
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');

    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

// Tautan wa.me ke nomor pelanggan dengan pesan yang sudah terisi.
function sandi_wa_link(string $noWa, string $pesan): ?string
{
    $d = sandi_normalisasi_wa($noWa);
    if (strlen($d) < 9) {
        return null;
    }
    if ($d[0] === '0') {
        $d = '62' . substr($d, 1);
    }
    return 'https://wa.me/' . $d . '?text=' . rawurlencode($pesan);
}

// Kembalian: pesan error, atau string kosong bila kata sandi memenuhi syarat.
function sandi_cek_kata_sandi(string $sandi, string $username): string
{
    if (strlen($sandi) < 8 || strlen($sandi) > 72) {
        return 'Kata sandi harus 8 sampai 72 karakter.';
    }
    if (strcasecmp($sandi, $username) === 0) {
        return 'Kata sandi tidak boleh sama dengan username.';
    }
    return '';
}

function sandi_opsi_status(): array
{
    return [
        'pending'  => ['Menunggu verifikasi', 'badge-pending'],
        'issued'   => ['Tautan dibuat', 'badge-proses'],
        'used'     => ['Sudah dipakai', 'badge-selesai'],
        'rejected' => ['Ditolak', 'badge-batal'],
        'expired'  => ['Diganti', 'badge-abu'],
    ];
}
