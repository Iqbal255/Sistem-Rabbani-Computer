<?php
// Pembatasan percobaan login: 5 kegagalan per username dalam 10 menit.
const LOGIN_MAX_FAILURES = 5;
const LOGIN_WINDOW_MINUTES = 10;

function login_throttle_key(string $username): string
{
    return substr(strtolower($username), 0, 50);
}

function login_throttle_ensure_table(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS `login_attempts` (
            `id_login_attempts` INT(11) NOT NULL AUTO_INCREMENT,
            `username` VARCHAR(50) NOT NULL,
            `attempted_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id_login_attempts`),
            KEY `idx_login_attempts_user_time` (`username`, `attempted_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

function login_is_locked(mysqli $koneksi, string $username): bool
{
    $key = login_throttle_key($username);
    $stmt = $koneksi->prepare(
        "SELECT COUNT(*) AS total FROM login_attempts
         WHERE username = ? AND attempted_at > (NOW() - INTERVAL " . LOGIN_WINDOW_MINUTES . " MINUTE)"
    );
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    return (int) ($row['total'] ?? 0) >= LOGIN_MAX_FAILURES;
}

function login_record_failure(mysqli $koneksi, string $username): void
{
    $key = login_throttle_key($username);
    $stmt = $koneksi->prepare("INSERT INTO login_attempts (username) VALUES (?)");
    $stmt->bind_param('s', $key);
    $stmt->execute();

    // Bersihkan catatan lama agar tabel tidak membengkak.
    $koneksi->query("DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)");
}

function login_clear_failures(mysqli $koneksi, string $username): void
{
    $key = login_throttle_key($username);
    $stmt = $koneksi->prepare("DELETE FROM login_attempts WHERE username = ?");
    $stmt->bind_param('s', $key);
    $stmt->execute();
}
