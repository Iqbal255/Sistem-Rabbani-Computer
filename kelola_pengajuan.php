<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/tracking.php';

$error = '';
$success = '';
$tableCheck = $koneksi->query("SHOW TABLES LIKE 'service_requests'");
$requestsReady = $tableCheck->num_rows > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$requestsReady) {
    $error = 'Jalankan migrasi tracking terlebih dahulu.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !tracking_csrf_is_valid()) {
    $error = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $requestIdRaw = $_POST['request_id'] ?? '';
    $actionRaw = $_POST['action'] ?? '';
    $noteRaw = $_POST['review_note'] ?? '';
    $requestId = is_string($requestIdRaw) && ctype_digit($requestIdRaw) ? (int) $requestIdRaw : 0;
    $action = is_string($actionRaw) ? $actionRaw : '';
    $reviewNote = is_string($noteRaw) ? trim($noteRaw) : '';

    if ($requestId < 1 || !in_array($action, ['accept', 'reject'], true)) {
        $error = 'Permintaan review tidak valid.';
    } elseif ($action === 'reject' && strlen($reviewNote) < 8) {
        $error = 'Alasan penolakan wajib diisi (minimal 8 karakter).';
    } else {
        $numberLockAcquired = false;
        try {
            if ($action === 'accept') {
                $numberLockAcquired = acquire_tracking_number_lock($koneksi);
                if (!$numberLockAcquired) {
                    throw new RuntimeException('Nomor nota sedang digunakan. Coba proses pengajuan lagi.');
                }
            }

            $koneksi->begin_transaction();
            $requestStmt = $koneksi->prepare(
                "SELECT * FROM service_requests WHERE id_service_requests = ? AND status = 'pending' FOR UPDATE"
            );
            $requestStmt->bind_param('i', $requestId);
            $requestStmt->execute();
            $request = $requestStmt->get_result()->fetch_assoc();

            if (!$request) {
                throw new RuntimeException('Pengajuan tidak ditemukan atau sudah ditinjau.');
            }

            $reviewedBy = (int) $_SESSION['user_id'];
            if ($action === 'reject') {
                $update = $koneksi->prepare(
                    "UPDATE service_requests SET status = 'rejected', review_note = ?, admin_note = ?, reviewed_by = ?, reviewed_at = NOW()
                     WHERE id_service_requests = ? AND status = 'pending'"
                );
                $update->bind_param('ssii', $reviewNote, $reviewNote, $reviewedBy, $requestId);
                $update->execute();
                if ($update->affected_rows !== 1) {
                    throw new RuntimeException('Status pengajuan berubah sebelum penolakan selesai.');
                }
                $koneksi->commit();
                $success = 'Pengajuan ditolak. Data permintaan tetap tersimpan dan tidak dibuat menjadi nota.';
            } else {
                $customerId = $request['customer_user_id'] !== null ? (int) $request['customer_user_id'] : null;
                if ($customerId !== null) {
                    $customerStatus = get_customer_account_status($koneksi, $customerId);
                    if ($customerStatus !== 'approved') {
                        throw new RuntimeException('Akun pelanggan tidak lagi aktif; pengajuan tidak dapat diterima.');
                    }
                }

                $today = date('Y-m-d');
                $status = 'Diterima';
                $cost = 0.0;
                $warranty = 'Tidak Ada';
                $paymentDate = null;
                // "|" adalah pemisah bagian dan baris baru bisa memutus pembacaan tarif otomatis.
                $keluhan = trim(preg_replace('/\s+/', ' ', str_replace('|', '/', (string) $request['keluhan'])));
                $keterangan = 'Kondisi: ' . $keluhan . ' | Catatan: ';
                $sparepartCost = 0;
                $sparepartNote = '';
                $technician = '';
                $serviceNumber = next_tracking_service_number($koneksi);

                $createService = $koneksi->prepare(
                    "INSERT INTO services
                        (no_nota, tanggal_masuk, nama_pelanggan, no_wa, jenis_barang, merk_model, kelengkapan,
                         status, biaya, garansi, tgl_bayar, keterangan, teknisi, customer_user_id,
                         biaya_sparepart, keterangan_sparepart)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $createService->bind_param(
                    'ssssssssdssssiis',
                    $serviceNumber,
                    $today,
                    $request['nama_pelanggan'],
                    $request['no_wa'],
                    $request['jenis_barang'],
                    $request['merk_model'],
                    $request['kelengkapan'],
                    $status,
                    $cost,
                    $warranty,
                    $paymentDate,
                    $keterangan,
                    $technician,
                    $customerId,
                    $sparepartCost,
                    $sparepartNote
                );
                $createService->execute();
                $serviceId = (int) $koneksi->insert_id;

                $updateRequest = $koneksi->prepare(
                    "UPDATE service_requests SET status = 'accepted', review_note = ?, admin_note = ?, reviewed_by = ?,
                     reviewed_at = NOW(), service_id = ? WHERE id_service_requests = ? AND status = 'pending'"
                );
                $updateRequest->bind_param('ssiii', $reviewNote, $reviewNote, $reviewedBy, $serviceId, $requestId);
                $updateRequest->execute();
                if ($updateRequest->affected_rows !== 1) {
                    throw new RuntimeException('Pengajuan berubah sebelum pembuatan nota selesai.');
                }

                record_service_status_update(
                    $koneksi,
                    $serviceId,
                    $status,
                    'Pengajuan servis diterima admin.',
                    $reviewedBy
                );
                $serviceQuery = $koneksi->prepare("SELECT * FROM services WHERE id_services = ?");
                $serviceQuery->bind_param('i', $serviceId);
                $serviceQuery->execute();
                $service = $serviceQuery->get_result()->fetch_assoc();
                if (!$service) {
                    throw new RuntimeException('Nota dibuat tetapi snapshot audit tidak dapat dibaca.');
                }
                record_service_audit(
                    $koneksi,
                    $serviceId,
                    'created',
                    'Nota service dibuat.',
                    null,
                    service_audit_snapshot($service),
                    $reviewedBy
                );

                $koneksi->commit();
                $success = 'Pengajuan diterima dan nota #' . $serviceNumber . ' berhasil dibuat.';
            }
        } catch (mysqli_sql_exception | RuntimeException $e) {
            $koneksi->rollback();
            $error = 'Gagal memproses pengajuan: ' . public_error_message($e, 'terjadi kesalahan pada database.');
        } finally {
            if ($numberLockAcquired) {
                release_tracking_number_lock($koneksi);
            }
        }
    }
}

$pendingRequests = [];
$reviewedRequests = [];
if ($requestsReady) {
    $pendingQuery = $koneksi->query(
        "SELECT r.*, u.username
         FROM service_requests r
         LEFT JOIN users u ON u.id_users = r.customer_user_id
         WHERE r.status = 'pending'
         ORDER BY r.created_at ASC"
    );
    $pendingRequests = $pendingQuery->fetch_all(MYSQLI_ASSOC);
    $reviewedQuery = $koneksi->query(
        "SELECT r.*, u.username
         FROM service_requests r
         LEFT JOIN users u ON u.id_users = r.customer_user_id
         WHERE r.status <> 'pending'
         ORDER BY r.reviewed_at DESC, r.id_service_requests DESC
         LIMIT 50"
    );
    $reviewedRequests = $reviewedQuery->fetch_all(MYSQLI_ASSOC);
}

$judul_halaman = 'Review Pengajuan Servis';
require 'includes/header.php';
?>

<style>
    .pgj-page { max-width: 1200px; margin: 10px auto 40px; }
    .pgj-page .pgj-section { margin-bottom: 20px; padding: 22px; background: var(--surface); border: 1px solid var(--border); border-radius: 14px; box-shadow: 0 1px 3px rgba(15, 23, 42, .07); }
    .pgj-page .pgj-judul { margin: 0 0 14px; font-size: 1.1rem; }
    .pgj-page .pgj-alert { margin-bottom: 16px; padding: 12px 14px; border-radius: 8px; }
    .pgj-gagal { background: var(--brand-red-soft); color: var(--brand-red-hover); }
    .pgj-sukses { background: #ecfdf5; color: #047857; }
    .pgj-muted { color: var(--text-secondary); }
    .pgj-kosong { padding: 30px 16px; border: 2px dashed var(--border); border-radius: 12px; background: var(--surface-muted); text-align: center; }
    .pgj-kosong span { display: block; margin-bottom: 6px; font-size: 1.6rem; color: #15803d; }
    .pgj-page .pgj-kosong p { margin: 2px 0; }
    .pgj-antrean { display: grid; gap: 12px; }
    .pgj-kartu { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: 20px; padding: 16px 18px; border: 1px solid var(--border); border-left: 4px solid #f59e0b; border-radius: 10px; }
    .pgj-info { min-width: 0; font-size: .88rem; overflow-wrap: anywhere; }
    .pgj-page .pgj-info h3 { margin: 0 0 4px; font-size: 1.02rem; }
    .pgj-page .pgj-info p { margin: 3px 0; }
    .pgj-page .pgj-info .pgj-keluhan { margin-top: 9px; padding: 9px 12px; border-radius: 8px; background: var(--surface-muted); white-space: pre-wrap; }
    .pgj-form { display: grid; gap: 9px; align-content: start; margin: 0; }
    .pgj-page .pgj-form textarea { width: 100%; box-sizing: border-box; padding: 8px 11px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; font-size: .86rem; resize: vertical; }
    .pgj-tombol { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; }
    .pgj-page .pgj-btn { display: inline-flex; justify-content: center; align-items: center; min-height: 36px; box-sizing: border-box; padding: 7px 14px; border: 1px solid #cbd5e1; border-radius: 8px; background: var(--surface); color: var(--text-primary); font: inherit; font-size: .82rem; font-weight: 600; text-decoration: none; white-space: nowrap; cursor: pointer; }
    .pgj-page .pgj-btn:hover { background: var(--surface-muted); }
    .pgj-page .pgj-terima { background: #15803d; border-color: #15803d; color: #fff; }
    .pgj-page .pgj-terima:hover { background: #166534; }
    .pgj-page .pgj-tolak { border-color: #dc2626; color: #b91c1c; }
    .pgj-page .pgj-tolak:hover { background: #fef2f2; }
    .pgj-page .pgj-btn:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
    .pgj-scroll { overflow-x: auto; border: 1px solid var(--border); border-radius: 10px; }
    .pgj-page .pgj-table { width: 100%; min-width: 720px; margin: 0; border-collapse: collapse; font-size: .86rem; }
    .pgj-page .pgj-table th, .pgj-page .pgj-table td { padding: 11px 13px; border-bottom: 1px solid var(--border); text-align: left; vertical-align: middle; }
    .pgj-page .pgj-table thead th { background: var(--surface-muted, #f8fafc); color: var(--text-secondary); font-size: .8rem; }
    .pgj-page .pgj-table tbody tr:hover td { background: rgba(100, 116, 139, .07); }
    .pgj-page .pgj-table tbody tr:last-child td { border-bottom: 0; }
    .pgj-page .pgj-table small { display: block; color: var(--text-secondary); font-size: .78rem; }
    .pgj-catatan { max-width: 320px; overflow-wrap: anywhere; }
    .pgj-badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: .76rem; font-weight: 700; white-space: nowrap; }
    .pgj-hijau { background: #dcfce7; color: #166534; }
    .pgj-merah { background: #fee2e2; color: #991b1b; }
    .pgj-abu { background: #e2e8f0; color: #334155; }
    @media (max-width: 767px) {
        .pgj-page .pgj-section { padding: 14px; }
        .pgj-kartu { grid-template-columns: minmax(0, 1fr); }
        .pgj-tombol .pgj-btn { flex: 1; }
    }
</style>

<main class="pgj-page">
    <div class="page-head">
        <div>
            <h1>Review Pengajuan Servis</h1>
            <p style="color:var(--text-secondary);margin-top:5px;">Hanya pengajuan yang diterima menjadi nota resmi dan masuk ke laporan.</p>
        </div>
        <a href="kelola_pelanggan.php" class="btn btn-secondary">Persetujuan Akun</a>
    </div>
    <?php if (!$requestsReady): ?><p class="pgj-alert pgj-gagal">Jalankan migrasi tracking terlebih dahulu.</p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="pgj-alert pgj-gagal" role="alert"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>
    <?php if ($success !== ''): ?><p class="pgj-alert pgj-sukses" role="status"><?php echo htmlspecialchars($success); ?></p><?php endif; ?>

    <section class="pgj-section">
        <h2 class="pgj-judul">Menunggu review (<?php echo count($pendingRequests); ?>)</h2>
        <?php if (empty($pendingRequests)): ?>
            <div class="pgj-kosong">
                <span aria-hidden="true">&#10003;</span>
                <p><strong>Semua sudah ditinjau</strong></p>
                <p class="pgj-muted">Tidak ada pengajuan servis yang menunggu.</p>
            </div>
        <?php else: ?>
            <div class="pgj-antrean">
                <?php foreach ($pendingRequests as $request): ?>
                    <article class="pgj-kartu">
                        <div class="pgj-info">
                            <h3><?php echo htmlspecialchars($request['jenis_barang'] . ' ' . $request['merk_model']); ?></h3>
                            <p><strong><?php echo htmlspecialchars($request['nama_pelanggan']); ?></strong> <span class="pgj-muted">@<?php echo htmlspecialchars($request['username'] ?? 'akun dihapus'); ?></span></p>
                            <p>WhatsApp: <?php echo htmlspecialchars($request['no_wa']); ?></p>
                            <p class="pgj-muted">Diajukan: <?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($request['created_at']))); ?></p>
                            <p>Kelengkapan: <strong><?php echo htmlspecialchars($request['kelengkapan'] ?: 'Tidak dicantumkan'); ?></strong></p>
                            <p class="pgj-keluhan"><?php echo htmlspecialchars($request['keluhan']); ?></p>
                        </div>
                                <form method="POST" class="pgj-form">
                                    <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
                                    <input type="hidden" name="request_id" value="<?php echo (int) $request['id_service_requests']; ?>">
                                    <textarea name="review_note" aria-label="Alasan penolakan" rows="2" placeholder="Alasan penolakan (wajib saat menolak)"></textarea>
                                    <div class="pgj-tombol">
                                        <button class="pgj-btn pgj-terima" type="submit" name="action" value="accept" onclick="return confirm('Terima pengajuan dan buat nota resmi yang masuk laporan?')">Terima &amp; buat nota</button>
                                        <button class="pgj-btn pgj-tolak" type="submit" name="action" value="reject" onclick="return confirm('Tolak pengajuan ini? Pengajuan tidak akan menjadi nota.')">Tolak</button>
                                    </div>
                                </form>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="pgj-section">
        <h2 class="pgj-judul">Riwayat review terakhir</h2>
        <?php if (empty($reviewedRequests)): ?>
            <p class="pgj-muted">Belum ada pengajuan yang ditinjau.</p>
        <?php else: ?>
            <div class="pgj-scroll">
                <table class="pgj-table">
                    <thead><tr><th>Pemohon</th><th>Perangkat</th><th>Hasil</th><th>Catatan admin</th><th>Nota</th></tr></thead>
                    <tbody>
                    <?php foreach ($reviewedRequests as $request): ?>
                        <?php
                        $labelHasil = [
                            'accepted' => ['Diterima', 'hijau'],
                            'rejected' => ['Ditolak', 'merah'],
                            'cancelled' => ['Dibatalkan', 'abu'],
                        ];
                        [$teksHasil, $warnaHasil] = $labelHasil[$request['status']] ?? [ucfirst((string) $request['status']), 'abu'];
                        $catatanAdmin = trim((string) ($request['review_note'] ?? ''));
                        ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($request['nama_pelanggan']); ?></strong><small>@<?php echo htmlspecialchars($request['username'] ?? 'akun dihapus'); ?></small></td>
                            <td><?php echo htmlspecialchars($request['jenis_barang'] . ' ' . $request['merk_model']); ?></td>
                            <td><span class="pgj-badge pgj-<?php echo $warnaHasil; ?>"><?php echo htmlspecialchars($teksHasil); ?></span></td>
                            <td class="pgj-catatan"><?php if ($catatanAdmin !== ''): ?><?php echo htmlspecialchars($catatanAdmin); ?><?php else: ?><span class="pgj-muted">—</span><?php endif; ?></td>
                            <td><?php if ($request['service_id'] !== null): ?><a class="pgj-btn" href="detail.php?id=<?php echo (int) $request['service_id']; ?>">Lihat nota</a><?php else: ?><span class="pgj-muted">—</span><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>

<?php require 'includes/footer.php'; ?>
