<?php
// Migrasi skema otomatis: kolom kunci utama "id" diganti nama yang jelas per tabel
// (mis. users.id -> users.id_users) dan tipe BIGINT diseragamkan menjadi INT(11).
// Aman dijalankan berulang: hanya tabel yang masih memakai nama lama yang diubah, data tidak hilang.

function skema_peta_kunci_utama(): array
{
    return [
        'users'                  => 'id_users',
        'services'               => 'id_services',
        'service_requests'       => 'id_service_requests',
        'service_status_history' => 'id_service_status_history',
        'service_audit_log'      => 'id_service_audit_log',
        'account_approval_log'   => 'id_account_approval_log',
        'login_attempts'         => 'id_login_attempts',
        'products'               => 'id_products',
        'product_orders'         => 'id_product_orders',
        'password_resets'        => 'id_password_resets',
    ];
}

function skema_migrasi_kunci_utama(mysqli $koneksi): void
{
    if (!empty($_SESSION['skema_kunci_utama_v1'])) {
        return;
    }

    $peta = skema_peta_kunci_utama();
    $punyaKunci = false;

    try {
        // Satu pemeriksaan cepat: tabel mana yang MASIH memakai kolom bernama "id".
        $daftar = "'" . implode("','", array_keys($peta)) . "'";
        $hasil = $koneksi->query(
            "SELECT TABLE_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'id' AND TABLE_NAME IN ($daftar)"
        );
        $perluUbah = [];
        while ($baris = $hasil->fetch_assoc()) {
            $perluUbah[] = $baris['TABLE_NAME'];
        }

        if ($perluUbah) {
            // Kunci agar dua pengunjung tidak menjalankan migrasi bersamaan.
            $kunci = $koneksi->query("SELECT GET_LOCK('rabbani_skema_kunci_utama', 15) AS ok")->fetch_assoc();
            $punyaKunci = (int) ($kunci['ok'] ?? 0) === 1;

            foreach ($perluUbah as $tabel) {
                $baru = $peta[$tabel];
                // Periksa ulang di dalam kunci (mungkin sudah diubah oleh proses lain).
                $masihLama = $koneksi->query("SHOW COLUMNS FROM `$tabel` LIKE 'id'")->num_rows > 0;
                $sudahBaru = $koneksi->query("SHOW COLUMNS FROM `$tabel` LIKE '$baru'")->num_rows > 0;
                if ($masihLama && !$sudahBaru) {
                    $koneksi->query("ALTER TABLE `$tabel` CHANGE `id` `$baru` INT(11) NOT NULL AUTO_INCREMENT");
                }
            }
        }

        $_SESSION['skema_kunci_utama_v1'] = true;
    } catch (Throwable $e) {
        error_log('[rabbani] migrasi kunci utama gagal: ' . $e->getMessage());
    } finally {
        if ($punyaKunci) {
            try {
                $koneksi->query("SELECT RELEASE_LOCK('rabbani_skema_kunci_utama')");
            } catch (Throwable $e) {
            }
        }
    }
}
