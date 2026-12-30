<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/tracking.php';

$error = '';
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = $koneksi->prepare("SELECT * FROM services WHERE id_services = ? AND deleted_at IS NULL");
$stmt->bind_param('i', $id);
$stmt->execute();
$service = $stmt->get_result()->fetch_assoc();

if (!$service) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !tracking_csrf_is_valid()) {
    $error = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reasonRaw = $_POST['reason'] ?? '';
    $reason = is_string($reasonRaw) ? trim($reasonRaw) : '';

    if (strlen($reason) < 8) {
        $error = 'Alasan pengarsipan wajib diisi (minimal 8 karakter).';
    } else {
        $before = service_audit_snapshot($service);
        $koneksi->begin_transaction();
        try {
            $archive = $koneksi->prepare("UPDATE services SET deleted_at = NOW() WHERE id_services = ? AND deleted_at IS NULL");
            $archive->bind_param('i', $id);
            $archive->execute();
            if ($archive->affected_rows !== 1) {
                throw new RuntimeException('Nota tidak ditemukan atau sudah diarsipkan.');
            }

            $afterQuery = $koneksi->prepare("SELECT * FROM services WHERE id_services = ?");
            $afterQuery->bind_param('i', $id);
            $afterQuery->execute();
            $after = $afterQuery->get_result()->fetch_assoc();
            if (!$after) {
                throw new RuntimeException('Snapshot arsip tidak dapat dibaca.');
            }
            record_service_audit($koneksi, $id, 'archived', $reason, $before, service_audit_snapshot($after), (int) $_SESSION['user_id']);
            $koneksi->commit();
            header('Location: sampah.php?pesan=archived');
            exit;
        } catch (mysqli_sql_exception | RuntimeException $e) {
            $koneksi->rollback();
            $error = 'Gagal mengarsipkan nota: ' . public_error_message($e, 'terjadi kesalahan pada database.');
        }
    }
}

$judul_halaman = 'Arsipkan Nota Service';
require 'includes/header.php';
?>

<section class="detail-box" style="max-width: 720px; margin: 20px auto; padding: 24px;">
    <h1 style="font-size: 1.3rem; margin-bottom: 12px;">Arsipkan nota #<?php echo htmlspecialchars($service['no_nota']); ?>?</h1>
    <p>Nota akan dipindahkan ke Tempat Sampah dan tidak dihitung pada laporan aktif. Riwayat dan datanya tetap tersimpan dan bisa dipulihkan.</p>
    <?php if ($error !== ''): ?>
        <p role="alert" style="margin-top: 14px; color: var(--brand-red-hover);"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>
    <form method="POST" style="margin-top: 18px;">
        <input type="hidden" name="id" value="<?php echo $id; ?>">
        <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
        <label for="reason" style="display:block; font-weight:600; margin-bottom:6px;">Alasan pengarsipan</label>
        <textarea id="reason" name="reason" class="form-control" rows="3" minlength="8" required placeholder="Contoh: Nota duplikat, dibuat ulang dengan data yang benar."></textarea>
        <div style="display:flex; gap:10px; margin-top:16px;">
            <a href="index.php" class="btn btn-secondary">Batal</a>
            <button type="submit" class="btn btn-primary">Arsipkan nota</button>
        </div>
    </form>
</section>

<?php require 'includes/footer.php'; ?>
