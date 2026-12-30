<?php
function tracking_csrf_token(): string
{
    if (empty($_SESSION['tracking_csrf_token'])) {
        $_SESSION['tracking_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['tracking_csrf_token'];
}

function tracking_csrf_is_valid(): bool
{
    return isset($_POST['tracking_csrf_token'], $_SESSION['tracking_csrf_token'])
        && is_string($_POST['tracking_csrf_token'])
        && hash_equals($_SESSION['tracking_csrf_token'], $_POST['tracking_csrf_token']);
}

function get_customer_accounts(mysqli $koneksi): array
{
    $result = $koneksi->query("SELECT id_users, username, nama FROM users WHERE role = 'customer' AND account_status = 'approved' ORDER BY nama, username");
    return $result->fetch_all(MYSQLI_ASSOC);
}

function validate_customer_account(mysqli $koneksi, ?int $customerUserId): bool
{
    if ($customerUserId === null) {
        return true;
    }

    $stmt = $koneksi->prepare("SELECT id_users FROM users WHERE id_users = ? AND role = 'customer' AND account_status = 'approved'");
    $stmt->bind_param('i', $customerUserId);
    $stmt->execute();
    return $stmt->get_result()->num_rows === 1;
}

function get_customer_account_status(mysqli $koneksi, int $userId): ?string
{
    $stmt = $koneksi->prepare("SELECT account_status FROM users WHERE id_users = ? AND role = 'customer'");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $account = $stmt->get_result()->fetch_assoc();

    return $account['account_status'] ?? null;
}

function next_tracking_service_number(mysqli $koneksi): string
{
    $result = $koneksi->query(
        "SELECT MAX(CAST(SUBSTRING(no_nota, 4) AS UNSIGNED)) AS max_sequence
         FROM services
         WHERE no_nota REGEXP '^RBN[0-9]+$'"
    );
    $row = $result->fetch_assoc();
    $next = (int) ($row['max_sequence'] ?? 0) + 1;

    return 'RBN' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
}

function acquire_tracking_number_lock(mysqli $koneksi): bool
{
    $result = $koneksi->query("SELECT GET_LOCK('rabbani_service_no_nota', 10) AS acquired");
    $row = $result->fetch_assoc();

    return (int) ($row['acquired'] ?? 0) === 1;
}

function release_tracking_number_lock(mysqli $koneksi): void
{
    $koneksi->query("SELECT RELEASE_LOCK('rabbani_service_no_nota')");
}

function is_tracking_date_valid(string $date, bool $allowEmpty = false): bool
{
    if ($date === '') {
        return $allowEmpty;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    $errors = DateTime::getLastErrors();

    return $parsed !== false
        && $parsed->format('Y-m-d') === $date
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
}

/**
 * Membaca nominal rupiah dari input pengguna.
 * Format Indonesia: titik = pemisah ribuan, koma = desimal.
 *   "150000" "150.000" "Rp 1.500.000" "150,50" "150.5" -> valid
 *   "-5" "abc" "1,2,3" "12.34.56"                       -> tidak valid
 */
function parse_tracking_amount($value, &$amount): bool
{
    if (!is_string($value)) {
        return false;
    }

    $text = preg_replace('/^Rp\.?/i', '', trim($value));
    $text = preg_replace('/\s+/', '', $text);
    if ($text === '' || $text === null) {
        return false;
    }

    if (strpos($text, ',') !== false) {
        if (substr_count($text, ',') > 1) {
            return false;
        }
        [$whole, $fraction] = explode(',', $text, 2);
        if (!preg_match('/^(\d{1,3}(\.\d{3})+|\d+)$/', $whole) || !preg_match('/^\d{1,2}$/', $fraction)) {
            return false;
        }
        $whole = str_replace('.', '', $whole);
    } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $text)) {
        $whole = str_replace('.', '', $text);
        $fraction = '0';
    } elseif (preg_match('/^\d+\.\d{1,2}$/', $text)) {
        [$whole, $fraction] = explode('.', $text, 2);
    } elseif (ctype_digit($text)) {
        $whole = $text;
        $fraction = '0';
    } else {
        return false;
    }

    // Kolom biaya adalah DECIMAL(12,2): maksimal 10 digit bilangan bulat.
    if (strlen(ltrim($whole, '0')) > 10) {
        return false;
    }

    $amount = (float) ($whole . '.' . $fraction);
    return true;
}

/** Ambil nilai POST bertipe string (aman dari input berbentuk array). */
function post_str(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

/**
 * Pesan untuk pengguna: pesan RuntimeException memang ditulis untuk pengguna,
 * sedangkan error database dicatat ke log dan diganti pesan umum.
 */
function public_error_message(Throwable $e, string $fallback): string
{
    if ($e instanceof RuntimeException) {
        return $e->getMessage();
    }

    error_log('[rabbani] ' . get_class($e) . ': ' . $e->getMessage());
    return $fallback;
}

function record_service_status_update(
    mysqli $koneksi,
    int $serviceId,
    string $status,
    string $publicNote,
    ?int $updatedBy
): void {
    $stmt = $koneksi->prepare(
        "INSERT INTO service_status_history (service_id, status, public_note, updated_by) VALUES (?, ?, ?, ?)"
    );
    $stmt->bind_param('issi', $serviceId, $status, $publicNote, $updatedBy);
    $stmt->execute();
}

function service_audit_snapshot(array $service): array
{
    $keys = [
        'no_nota', 'tanggal_masuk', 'nama_pelanggan', 'no_wa', 'jenis_barang',
        'merk_model', 'kelengkapan', 'status', 'biaya', 'garansi', 'tgl_bayar',
        'keterangan', 'teknisi', 'customer_user_id', 'deleted_at',
    ];

    return array_intersect_key($service, array_flip($keys));
}

function record_service_audit(
    mysqli $koneksi,
    int $serviceId,
    string $action,
    string $reason,
    ?array $before,
    ?array $after,
    int $changedBy
): void {
    $beforeJson = $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $afterJson = $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (($before !== null && $beforeJson === false) || ($after !== null && $afterJson === false)) {
        throw new RuntimeException('Gagal membuat snapshot audit service.');
    }

    $stmt = $koneksi->prepare(
        "INSERT INTO service_audit_log (service_id, action, reason, before_json, after_json, changed_by)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('issssi', $serviceId, $action, $reason, $beforeJson, $afterJson, $changedBy);
    $stmt->execute();
}
