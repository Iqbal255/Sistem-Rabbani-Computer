<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/tracking.php';

function tracking_column_type(mysqli $koneksi, string $table, string $column): string
{
    $result = $koneksi->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    $definition = $result->fetch_assoc();

    if (!$definition || !preg_match('/^(tinyint|smallint|mediumint|int|bigint)(\(\d+\))?(\s+unsigned)?$/i', $definition['Type'])) {
        throw new RuntimeException("Kolom $table.$column harus tersedia dan bertipe bilangan bulat.");
    }

    return $definition['Type'];
}

$migrationRan = false;
$migrationError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !tracking_csrf_is_valid()) {
    $migrationError = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $usersIdType = tracking_column_type($koneksi, 'users', 'id_users');
        $serviceIdType = tracking_column_type($koneksi, 'services', 'id_services');

        $roleColumn = $koneksi->query("SHOW COLUMNS FROM `users` LIKE 'role'");
        if ($roleColumn->num_rows === 0) {
            $koneksi->query("ALTER TABLE `users` ADD COLUMN `role` VARCHAR(20) NOT NULL DEFAULT 'admin'");
        } else {
            $roleDefinition = $roleColumn->fetch_assoc();
            $roleType = strtolower($roleDefinition['Type']);
            $roleSupportsCustomer = false;
            if (preg_match('/^(varchar|char)\((\d+)\)/', $roleType, $roleLength)) {
                $roleSupportsCustomer = (int) $roleLength[2] >= 8;
            } elseif (strpos($roleType, 'enum(') === 0) {
                $roleSupportsCustomer = strpos($roleType, "'customer'") !== false;
            }

            if (!$roleSupportsCustomer) {
                $koneksi->query("ALTER TABLE `users` MODIFY COLUMN `role` VARCHAR(50) NULL DEFAULT NULL");
                $koneksi->query("ALTER TABLE `users` MODIFY COLUMN `role` VARCHAR(50) NOT NULL DEFAULT 'admin'");
            }
        }
        $koneksi->query("UPDATE `users` SET `role` = 'admin' WHERE `role` IS NULL OR `role` = ''");

        $accountStatus = $koneksi->query("SHOW COLUMNS FROM `users` LIKE 'account_status'");
        if ($accountStatus->num_rows === 0) {
            $koneksi->query("ALTER TABLE `users` ADD COLUMN `account_status` VARCHAR(20) NOT NULL DEFAULT 'approved'");
        }

        $approvalNotice = $koneksi->query("SHOW COLUMNS FROM `users` LIKE 'account_approved_at'");
        if ($approvalNotice->num_rows === 0) {
            $koneksi->query("ALTER TABLE `users` ADD COLUMN `account_approved_at` DATETIME NULL DEFAULT NULL");
        }

        $customerPhone = $koneksi->query("SHOW COLUMNS FROM `users` LIKE 'no_wa'");
        if ($customerPhone->num_rows === 0) {
            $koneksi->query("ALTER TABLE `users` ADD COLUMN `no_wa` VARCHAR(30) NULL DEFAULT NULL");
        }

        $koneksi->query("UPDATE `users` SET `account_status` = 'approved' WHERE `role` <> 'customer' OR `account_status` IS NULL OR `account_status` = ''");

        $customerLink = $koneksi->query("SHOW COLUMNS FROM `services` LIKE 'customer_user_id'");
        if ($customerLink->num_rows === 0) {
            $koneksi->query("ALTER TABLE `services` ADD COLUMN `customer_user_id` $usersIdType NULL DEFAULT NULL");
        } else {
            $customerLinkDefinition = $customerLink->fetch_assoc();
            if (strtolower($customerLinkDefinition['Type']) !== strtolower($usersIdType)) {
                throw new RuntimeException('Kolom services.customer_user_id harus bertipe sama dengan users.id_users.');
            }
        }

        $customerIndex = $koneksi->query("SHOW INDEX FROM `services` WHERE `Key_name` = 'idx_services_customer_user'");
        if ($customerIndex->num_rows === 0) {
            $koneksi->query("CREATE INDEX `idx_services_customer_user` ON `services` (`customer_user_id`)");
        }

        $koneksi->query(
            "CREATE TABLE IF NOT EXISTS `service_status_history` (
                `id_service_status_history` INT(11) NOT NULL AUTO_INCREMENT,
                `service_id` $serviceIdType NOT NULL,
                `status` VARCHAR(50) NOT NULL,
                `public_note` TEXT NULL,
                `updated_by` $usersIdType NULL DEFAULT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id_service_status_history`),
                KEY `idx_service_status_history_service_time` (`service_id`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        $requiredHistoryColumns = ['id_service_status_history', 'service_id', 'status', 'public_note', 'updated_by', 'created_at'];
        $historyColumns = $koneksi->query("SHOW COLUMNS FROM `service_status_history`");
        $availableHistoryColumns = [];
        while ($column = $historyColumns->fetch_assoc()) {
            $availableHistoryColumns[] = $column['Field'];
        }

        if (array_diff($requiredHistoryColumns, $availableHistoryColumns)) {
            throw new RuntimeException('Tabel service_status_history sudah ada tetapi strukturnya tidak cocok.');
        }

        $koneksi->query(
            "INSERT INTO `service_status_history` (`service_id`, `status`, `public_note`)
             SELECT s.`id_services`, s.`status`, 'Status saat tracking diaktifkan'
             FROM `services` s
             WHERE NOT EXISTS (
                 SELECT 1 FROM `service_status_history` h WHERE h.`service_id` = s.`id_services`
             )"
        );

        $koneksi->query(
             "CREATE TABLE IF NOT EXISTS `service_audit_log` (
                 `id_service_audit_log` INT(11) NOT NULL AUTO_INCREMENT,
                 `service_id` $serviceIdType NOT NULL,
                 `action` VARCHAR(32) NOT NULL,
                 `reason` TEXT NOT NULL,
                 `before_json` LONGTEXT NULL,
                 `after_json` LONGTEXT NULL,
                 `changed_by` $usersIdType NOT NULL,
                 `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 PRIMARY KEY (`id_service_audit_log`),
                 KEY `idx_service_audit_log_service_time` (`service_id`, `created_at`)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        $requiredAuditColumns = ['id_service_audit_log', 'service_id', 'action', 'reason', 'before_json', 'after_json', 'changed_by', 'created_at'];
        $auditColumns = $koneksi->query("SHOW COLUMNS FROM `service_audit_log`");
        $availableAuditColumns = [];
        while ($column = $auditColumns->fetch_assoc()) {
             $availableAuditColumns[] = $column['Field'];
        }

        if (array_diff($requiredAuditColumns, $availableAuditColumns)) {
             throw new RuntimeException('Tabel service_audit_log sudah ada tetapi strukturnya tidak cocok.');
        }

        $koneksi->query(
             "CREATE TABLE IF NOT EXISTS `service_requests` (
                 `id_service_requests` INT(11) NOT NULL AUTO_INCREMENT,
                 `request_code` VARCHAR(40) NOT NULL,
                 `customer_user_id` $usersIdType NULL DEFAULT NULL,
                 `nama_pelanggan` VARCHAR(100) NOT NULL,
                 `no_wa` VARCHAR(30) NOT NULL,
                 `jenis_barang` VARCHAR(50) NOT NULL,
                 `merk_model` VARCHAR(150) NULL,
                 `kelengkapan` TEXT NULL,
                 `keluhan` TEXT NOT NULL,
                 `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
                 `review_note` TEXT NULL,
                 `admin_note` TEXT NULL,
                 `reviewed_by` $usersIdType NULL DEFAULT NULL,
                 `reviewed_at` TIMESTAMP NULL DEFAULT NULL,
                 `service_id` $serviceIdType NULL DEFAULT NULL,
                 `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                 PRIMARY KEY (`id_service_requests`),
                 UNIQUE KEY `uq_service_requests_code` (`request_code`),
                 KEY `idx_service_requests_status_time` (`status`, `created_at`),
                 KEY `idx_service_requests_customer_time` (`customer_user_id`, `created_at`)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        $requestColumns = [];
        $requestColumnResult = $koneksi->query("SHOW COLUMNS FROM `service_requests`");
        while ($column = $requestColumnResult->fetch_assoc()) {
             $requestColumns[$column['Field']] = $column;
        }

        $requiredRequestColumns = [
             'request_code' => "VARCHAR(40) NULL DEFAULT NULL",
             'customer_user_id' => "$usersIdType NULL DEFAULT NULL",
             'kelengkapan' => 'TEXT NULL',
             'review_note' => 'TEXT NULL',
             'admin_note' => 'TEXT NULL',
             'reviewed_by' => "$usersIdType NULL DEFAULT NULL",
             'reviewed_at' => 'DATETIME NULL DEFAULT NULL',
             'service_id' => "$serviceIdType NULL DEFAULT NULL",
        ];
        foreach ($requiredRequestColumns as $columnName => $definition) {
             if (!isset($requestColumns[$columnName])) {
                 $koneksi->query("ALTER TABLE `service_requests` ADD COLUMN `$columnName` $definition");
             }
        }

        $koneksi->query(
             "UPDATE `service_requests`
              SET `request_code` = CONCAT('REQ-', DATE_FORMAT(`created_at`, '%y%m%d'), '-', LPAD(`id_service_requests`, 6, '0'))
              WHERE `request_code` IS NULL OR `request_code` = ''"
        );
        $requestCodeIndex = $koneksi->query("SHOW INDEX FROM `service_requests` WHERE `Key_name` = 'uq_service_requests_code'");
        if ($requestCodeIndex->num_rows === 0) {
             $koneksi->query("ALTER TABLE `service_requests` MODIFY COLUMN `request_code` VARCHAR(40) NOT NULL");
             $koneksi->query("CREATE UNIQUE INDEX `uq_service_requests_code` ON `service_requests` (`request_code`)");
        }

        $adminNoteColumn = $koneksi->query("SHOW COLUMNS FROM `service_requests` LIKE 'admin_note'");
        if ($adminNoteColumn->num_rows > 0) {
             $koneksi->query(
                 "UPDATE `service_requests` SET `review_note` = `admin_note`
                  WHERE `review_note` IS NULL AND `admin_note` IS NOT NULL"
             );
        }

        $requestPhoneColumn = $koneksi->query("SHOW COLUMNS FROM `service_requests` LIKE 'no_wa'")->fetch_assoc();
        if ($requestPhoneColumn && preg_match('/^varchar\((\d+)\)/i', $requestPhoneColumn['Type'], $phoneLength) && (int) $phoneLength[1] < 30) {
             $koneksi->query("ALTER TABLE `service_requests` MODIFY COLUMN `no_wa` VARCHAR(30) NOT NULL");
        }

        $customerRequestIndex = $koneksi->query("SHOW INDEX FROM `service_requests` WHERE `Key_name` = 'idx_service_requests_customer_time'");
        if ($customerRequestIndex->num_rows === 0) {
             $koneksi->query("CREATE INDEX `idx_service_requests_customer_time` ON `service_requests` (`customer_user_id`, `created_at`)");
        }

        $koneksi->query(
             "CREATE TABLE IF NOT EXISTS `account_approval_log` (
                 `id_account_approval_log` INT(11) NOT NULL AUTO_INCREMENT,
                 `account_id` $usersIdType NOT NULL,
                 `username` VARCHAR(50) NOT NULL,
                 `action` VARCHAR(20) NOT NULL,
                 `reason` TEXT NULL,
                 `reviewed_by` $usersIdType NOT NULL,
                 `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 PRIMARY KEY (`id_account_approval_log`),
                 KEY `idx_account_approval_log_account_time` (`account_id`, `created_at`)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        $migrationRan = true;
    } catch (Throwable $e) {
        error_log('[rabbani] migrasi gagal: ' . $e->getMessage());
        $migrationError = 'Migrasi gagal: ' . $e->getMessage();
    }
}

$judul_halaman = 'Migrasi Tracking Servis';
require 'includes/header.php';
?>

<section class="detail-box" style="max-width: 760px; margin: 20px auto; padding: 24px;">
<?php if ($migrationRan): ?>
    <h1 style="font-size: 1.35rem; margin-bottom: 12px;">Tracking servis siap digunakan</h1>
    <p>Skema akun, antrean pengajuan servis, riwayat status, dan audit berhasil diperiksa/diperbarui.</p>
    <a class="btn btn-primary" href="index.php" style="margin-top: 18px;">Kembali ke daftar service</a>
<?php else: ?>
    <h1 style="font-size: 1.35rem; margin-bottom: 12px;">Siapkan Tracking Servis</h1>
    <?php if ($migrationError !== ''): ?>
        <p role="alert" style="color: var(--brand-red-hover); margin-bottom: 12px;"><?php echo htmlspecialchars($migrationError); ?></p>
    <?php endif; ?>
    <p>Proses ini memeriksa dan, bila perlu, menambah kolom/tabel untuk akun pelanggan, pengajuan servis, riwayat status, dan audit. Data nota yang ada tidak dihapus dan proses aman diulang.</p>
    <form method="POST" style="margin-top: 18px;">
        <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
        <a class="btn btn-secondary" href="index.php">Batal</a>
        <button type="submit" class="btn btn-primary">Jalankan migrasi</button>
    </form>
<?php endif; ?>
</section>

<?php require 'includes/footer.php'; ?>
