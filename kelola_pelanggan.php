<?php
require 'config.php';
require 'includes/auth.php';
require_once 'includes/tracking.php';

$error = '';
$success = '';
$roleColumn = $koneksi->query("SHOW COLUMNS FROM `users` LIKE 'role'");
$statusColumn = $koneksi->query("SHOW COLUMNS FROM `users` LIKE 'account_status'");
$approvalLogTable = $koneksi->query("SHOW TABLES LIKE 'account_approval_log'");
$requestsTable = $koneksi->query("SHOW TABLES LIKE 'service_requests'");
$trackingReady = $roleColumn->num_rows > 0
    && $statusColumn->num_rows > 0
    && $approvalLogTable->num_rows > 0
    && $requestsTable->num_rows > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$trackingReady) {
    $error = 'Jalankan migrasi tracking terlebih dahulu.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !tracking_csrf_is_valid()) {
    $error = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accountIdRaw = $_POST['account_id'] ?? '';
    $actionRaw = $_POST['action'] ?? '';
    $reasonRaw = $_POST['reason'] ?? '';
    $accountId = is_string($accountIdRaw) && ctype_digit($accountIdRaw) ? (int) $accountIdRaw : 0;
    $action = is_string($actionRaw) ? $actionRaw : '';
    $reason = is_string($reasonRaw) ? trim($reasonRaw) : '';

    if ($accountId < 1 || !in_array($action, ['approve', 'reject'], true)) {
        $error = 'Permintaan persetujuan tidak valid.';
    } elseif ($action === 'reject' && strlen($reason) < 8) {
        $error = 'Alasan penolakan wajib diisi (minimal 8 karakter).';
    } else {
        $lookup = $koneksi->prepare(
            "SELECT id_users, username FROM users WHERE id_users = ? AND role = 'customer' AND account_status = 'pending'"
        );
        $lookup->bind_param('i', $accountId);
        $lookup->execute();
        $account = $lookup->get_result()->fetch_assoc();

        if (!$account) {
            $error = 'Akun pending tidak ditemukan atau sudah ditinjau.';
        } else {
            $koneksi->begin_transaction();
            try {
                if ($action === 'approve') {
                    $update = $koneksi->prepare(
                        "UPDATE users SET account_status = 'approved', account_approved_at = NOW()
                         WHERE id_users = ? AND role = 'customer' AND account_status = 'pending'"
                    );
                    $update->bind_param('i', $accountId);
                    $update->execute();
                    if ($update->affected_rows !== 1) {
                        throw new RuntimeException('Status akun berubah sebelum persetujuan selesai.');
                    }
                    $logAction = 'approved';
                    $success = 'Akun pelanggan berhasil disetujui.';
                } else {
                    $linked = $koneksi->prepare(
                        "SELECT
                            (SELECT COUNT(*) FROM services WHERE customer_user_id = ?) +
                            (SELECT COUNT(*) FROM service_requests WHERE customer_user_id = ?) AS linked_records"
                    );
                    $linked->bind_param('ii', $accountId, $accountId);
                    $linked->execute();
                    $linkedRecords = (int) $linked->get_result()->fetch_assoc()['linked_records'];
                    if ($linkedRecords !== 0) {
                        throw new RuntimeException('Akun memiliki data terkait sehingga tidak dapat ditolak dengan menghapusnya.');
                    }

                    $logAction = 'rejected';
                    $delete = $koneksi->prepare(
                        "DELETE FROM users WHERE id_users = ? AND role = 'customer' AND account_status = 'pending'"
                    );
                    $delete->bind_param('i', $accountId);
                    $delete->execute();
                    if ($delete->affected_rows !== 1) {
                        throw new RuntimeException('Akun berubah sebelum penolakan selesai.');
                    }
                    $success = 'Akun ditolak dan dihapus. Alasan tersimpan hanya untuk audit admin.';
                }

                $log = $koneksi->prepare(
                    "INSERT INTO account_approval_log (account_id, username, action, reason, reviewed_by)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $reviewedBy = (int) $_SESSION['user_id'];
                $log->bind_param('isssi', $accountId, $account['username'], $logAction, $reason, $reviewedBy);
                $log->execute();
                $koneksi->commit();
            } catch (mysqli_sql_exception | RuntimeException $e) {
                $koneksi->rollback();
                $error = 'Gagal memproses akun: ' . public_error_message($e, 'terjadi kesalahan pada database.');
            }
        }
    }
}

$pendingAccounts = [];
if ($trackingReady) {
    $pendingQuery = $koneksi->query(
        "SELECT id_users, username, nama, no_wa, created_at
         FROM users WHERE role = 'customer' AND account_status = 'pending'
         ORDER BY created_at ASC"
    );
    $pendingAccounts = $pendingQuery->fetch_all(MYSQLI_ASSOC);
}

// ---- Data semua akun pelanggan (di bawah antrean persetujuan) ----
$cariAkun = isset($_GET['q']) && is_string($_GET['q']) ? substr(trim($_GET['q']), 0, 60) : '';
$filterAkun = isset($_GET['f']) && is_string($_GET['f']) ? $_GET['f'] : 'semua';
if (!in_array($filterAkun, ['semua', 'approved', 'pending'], true)) {
    $filterAkun = 'semua';
}
$daftarAkun = [];
$hitungAkun = ['approved' => 0, 'pending' => 0];
$galatDaftar = '';

if ($trackingReady) {
    try {
        $res = $koneksi->query("SELECT account_status, COUNT(*) AS jumlah FROM users WHERE role = 'customer' GROUP BY account_status");
        while ($r = $res->fetch_assoc()) {
            if (isset($hitungAkun[$r['account_status']])) {
                $hitungAkun[$r['account_status']] = (int) $r['jumlah'];
            }
        }

        $adaPesanan = $koneksi->query("SHOW TABLES LIKE 'product_orders'")->num_rows > 0;
        $subPesanan = $adaPesanan ? "(SELECT COUNT(*) FROM product_orders o WHERE o.customer_user_id = u.id_users)" : "0";

        $where = "u.role = 'customer'";
        $tipe = '';
        $param = [];
        if ($filterAkun !== 'semua') {
            $where .= ' AND u.account_status = ?';
            $tipe .= 's';
            $param[] = $filterAkun;
        }
        if ($cariAkun !== '') {
            $like = '%' . addcslashes($cariAkun, '\\%_') . '%';
            $where .= ' AND (u.nama LIKE ? OR u.username LIKE ? OR u.no_wa LIKE ?)';
            array_push($param, $like, $like, $like);
            $tipe .= 'sss';
        }

        $stmtAkun = $koneksi->prepare(
            "SELECT u.id_users, u.username, u.nama, u.no_wa, u.account_status, u.created_at, u.account_approved_at,
                    (SELECT COUNT(*) FROM services s WHERE s.customer_user_id = u.id_users AND s.deleted_at IS NULL) AS jml_nota,
                    (SELECT COUNT(*) FROM service_requests q WHERE q.customer_user_id = u.id_users) AS jml_pengajuan,
                    $subPesanan AS jml_pesanan
             FROM users u WHERE $where ORDER BY u.id_users DESC LIMIT 200"
        );
        if ($param) {
            $stmtAkun->bind_param($tipe, ...$param);
        }
        $stmtAkun->execute();
        $daftarAkun = $stmtAkun->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) {
        error_log('[rabbani] daftar akun pelanggan gagal: ' . $e->getMessage());
        $galatDaftar = 'Data akun pelanggan tidak dapat dimuat.';
    }
}

$linkWaAkun = function ($no, $nama) {
    $d = preg_replace('/\D/', '', (string) $no);
    if (strlen($d) < 9) {
        return null;
    }
    if ($d[0] === '0') {
        $d = '62' . substr($d, 1);
    }
    return 'https://wa.me/' . $d . '?text=' . rawurlencode('Halo ' . $nama . ', kami dari ' . (defined('NAMA_TOKO') ? NAMA_TOKO : 'Rabbani Computer') . '.');
};
$urlAkun = function (array $timpa) use ($cariAkun, $filterAkun) {
    $p = array_merge(['q' => $cariAkun, 'f' => $filterAkun], $timpa);
    if ($p['q'] === '') { unset($p['q']); }
    if ($p['f'] === 'semua') { unset($p['f']); }
    return 'kelola_pelanggan.php' . ($p ? '?' . http_build_query($p) : '') . '#data-akun';
};

$judul_halaman = 'Persetujuan Akun Pelanggan';
require 'includes/header.php';
?>

<style>
    .plg-page { max-width: 1200px; margin: 10px auto 40px; }
    .plg-page .plg-section { margin-bottom: 20px; padding: 22px; background: var(--surface); border: 1px solid var(--border); border-radius: 14px; box-shadow: 0 1px 3px rgba(15, 23, 42, .07); }
    .plg-page .plg-judul { margin: 0 0 14px; font-size: 1.1rem; }
    .plg-page .plg-alert { margin-bottom: 16px; padding: 12px 14px; border-radius: 8px; }
    .plg-gagal { background: var(--brand-red-soft); color: var(--brand-red-hover); }
    .plg-sukses { background: #ecfdf5; color: #047857; }
    .plg-muted { color: var(--text-secondary); }
    .plg-antrean { display: grid; gap: 12px; }
    .plg-kartu { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr); gap: 18px; padding: 16px 18px; border: 1px solid var(--border); border-left: 4px solid #f59e0b; border-radius: 10px; }
    .plg-info { display: grid; gap: 3px; align-content: start; font-size: .88rem; overflow-wrap: anywhere; }
    .plg-info strong { font-size: 1.05rem; }
    .plg-form { display: grid; gap: 9px; margin: 0; }
    .plg-page .plg-form textarea { width: 100%; box-sizing: border-box; padding: 8px 11px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; font-size: .86rem; resize: vertical; }
    .plg-tombol { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; }
    .plg-page .plg-btn { display: inline-flex; justify-content: center; align-items: center; min-height: 36px; box-sizing: border-box; padding: 7px 14px; border: 1px solid #cbd5e1; border-radius: 8px; background: var(--surface); color: var(--text-primary); font: inherit; font-size: .82rem; font-weight: 600; text-decoration: none; white-space: nowrap; cursor: pointer; }
    .plg-page .plg-btn:hover { background: var(--surface-muted); }
    .plg-page .plg-setuju { background: #15803d; border-color: #15803d; color: #fff; }
    .plg-page .plg-setuju:hover { background: #166534; }
    .plg-page .plg-tolak { border-color: #dc2626; color: #b91c1c; }
    .plg-page .plg-tolak:hover { background: #fef2f2; }
    .plg-page .plg-utama, .plg-page .plg-utama:hover { background: var(--brand-red); border-color: var(--brand-red); color: #fff; }
    .plg-page .plg-btn:focus-visible, .plg-page .plg-item:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
    .plg-toolbar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 14px; }
    .plg-pills { display: flex; flex-wrap: wrap; gap: 8px; }
    .plg-cari { display: flex; gap: 8px; margin: 0; }
    .plg-page .plg-cari input { width: 280px; min-width: 0; padding: 8px 11px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; font-size: .86rem; }
    .plg-scroll { overflow-x: auto; border: 1px solid var(--border); border-radius: 10px; }
    .plg-page .plg-table { width: 100%; min-width: 900px; margin: 0; border-collapse: collapse; font-size: .86rem; }
    .plg-page .plg-table th, .plg-page .plg-table td { padding: 11px 12px; border-bottom: 1px solid var(--border); text-align: left; vertical-align: middle; }
    .plg-page .plg-table thead th { background: var(--surface-muted, #f8fafc); color: var(--text-secondary); font-size: .8rem; }
    .plg-page .plg-table tbody tr:hover td { background: rgba(100, 116, 139, .07); }
    .plg-page .plg-table tbody tr:last-child td { border-bottom: 0; }
    .plg-nama { min-width: 150px; }
    .plg-nowrap { white-space: nowrap; font-variant-numeric: tabular-nums; }
    .plg-chips { display: flex; gap: 6px; white-space: nowrap; }
    .plg-chip { padding: 3px 9px; border-radius: 999px; background: var(--surface-muted); border: 1px solid var(--border); font-size: .76rem; }
    .plg-aksi { display: flex; justify-content: flex-end; align-items: center; gap: 6px; }
    .plg-page .plg-menu summary { list-style: none; min-width: 36px; font-size: 1.1rem; }
    .plg-page .plg-menu summary::-webkit-details-marker { display: none; }
    .plg-menu-isi { min-width: 150px; margin-top: 4px; padding: 5px; background: var(--surface); border: 1px solid var(--border); border-radius: 10px; box-shadow: 0 8px 24px rgba(15, 23, 42, .16); }
    .plg-menu-isi form { margin: 0; }
    .plg-page .plg-item { display: block; width: 100%; box-sizing: border-box; padding: 8px 12px; border: 0; border-radius: 6px; background: none; color: var(--text-primary); font: inherit; font-size: .84rem; text-align: left; text-decoration: none; cursor: pointer; }
    .plg-page .plg-item:hover { background: var(--surface-muted); }
    @media (max-width: 767px) {
        .plg-page .plg-section { padding: 14px; }
        .plg-kartu { grid-template-columns: minmax(0, 1fr); }
        .plg-tombol .plg-btn { flex: 1; }
        .plg-cari { width: 100%; }
        .plg-page .plg-cari input { flex: 1; width: auto; }
    }
</style>

<main class="plg-page">
    <div class="page-head">
        <div>
            <h1>Persetujuan Akun Pelanggan</h1>
            <p style="color:var(--text-secondary);margin-top:5px;">Tinjau pendaftaran sebelum pelanggan dapat mengajukan servis.</p>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <a href="migrasi_tracking.php" class="btn btn-secondary">Siapkan Tracking</a>
            <a href="kelola_pengajuan.php" class="btn btn-primary">Review Pengajuan Servis</a>
        </div>
    </div>

    <?php if (!$trackingReady): ?>
        <div class="plg-alert plg-gagal">Jalankan migrasi tracking terlebih dahulu.</div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="plg-alert plg-gagal" role="alert"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if ($success !== ''): ?>
        <div class="plg-alert plg-sukses" role="status"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>

    <section class="plg-section">
        <h2 class="plg-judul">Pendaftaran menunggu (<?php echo count($pendingAccounts); ?>)</h2>
        <?php if (empty($pendingAccounts)): ?>
            <p style="color:var(--text-secondary);">Tidak ada pendaftaran yang menunggu persetujuan.</p>
        <?php else: ?>
            <div class="plg-antrean">
                <?php foreach ($pendingAccounts as $account): ?>
                    <article class="plg-kartu">
                        <div class="plg-info">
                            <strong><?php echo htmlspecialchars($account['nama']); ?></strong>
                            <span class="plg-muted">@<?php echo htmlspecialchars($account['username']); ?></span>
                            <span>WhatsApp: <?php echo htmlspecialchars($account['no_wa'] ?? ''); ?></span>
                            <span class="plg-muted">Daftar: <?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($account['created_at']))); ?></span>
                        </div>
                                <form method="POST" class="plg-form">
                                    <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
                                    <input type="hidden" name="account_id" value="<?php echo (int) $account['id_users']; ?>">
                                    <textarea name="reason" aria-label="Alasan penolakan" rows="2" placeholder="Alasan penolakan (wajib saat menolak)"></textarea>
                                    <div class="plg-tombol">
                                        <button class="plg-btn plg-setuju" type="submit" name="action" value="approve">Setujui akun</button>
                                        <button class="plg-btn plg-tolak" type="submit" name="action" value="reject" onclick="return confirm('Tolak dan hapus akun ini? Pemilik tidak akan diberi notifikasi penolakan.')">Tolak &amp; hapus</button>
                                    </div>
                                </form>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="plg-section" id="data-akun">
        <h2 class="plg-judul">Data akun pelanggan (<?php echo $hitungAkun['approved'] + $hitungAkun['pending']; ?>)</h2>
        <div class="plg-toolbar">
            <div class="chips plg-pills" style="margin:0;">
            <a class="chip<?php echo $filterAkun === 'semua' ? ' active' : ''; ?>" href="<?php echo htmlspecialchars($urlAkun(['f' => 'semua'])); ?>">Semua (<?php echo $hitungAkun['approved'] + $hitungAkun['pending']; ?>)</a>
            <a class="chip<?php echo $filterAkun === 'approved' ? ' active' : ''; ?>" href="<?php echo htmlspecialchars($urlAkun(['f' => 'approved'])); ?>">Disetujui (<?php echo $hitungAkun['approved']; ?>)</a>
            <a class="chip<?php echo $filterAkun === 'pending' ? ' active' : ''; ?>" href="<?php echo htmlspecialchars($urlAkun(['f' => 'pending'])); ?>">Menunggu (<?php echo $hitungAkun['pending']; ?>)</a>
            </div>
            <form method="GET" action="kelola_pelanggan.php#data-akun" class="plg-cari">
                <?php if ($filterAkun !== 'semua'): ?><input type="hidden" name="f" value="<?php echo htmlspecialchars($filterAkun); ?>"><?php endif; ?>
                <input type="text" name="q" value="<?php echo htmlspecialchars($cariAkun); ?>" placeholder="Cari nama, username, WA..." maxlength="60" aria-label="Cari akun pelanggan">
                <button type="submit" class="plg-btn">Cari</button>
            </form>
        </div>

        <?php if ($galatDaftar !== ''): ?>
            <div class="plg-alert plg-gagal" role="alert"><?php echo htmlspecialchars($galatDaftar); ?></div>
        <?php elseif (empty($daftarAkun)): ?>
            <p style="color:var(--text-secondary);"><?php echo ($cariAkun !== '' || $filterAkun !== 'semua') ? 'Tidak ada akun yang cocok dengan pencarian ini.' : 'Belum ada akun pelanggan.'; ?></p>
        <?php else: ?>
            <div class="plg-scroll">
                <table class="plg-table">
                    <thead><tr><th>Nama / Username</th><th>WhatsApp</th><th>Status</th><th>Tanggal</th><th>Aktivitas</th><th style="text-align:right;">Aksi</th></tr></thead>
                    <tbody>
                    <?php foreach ($daftarAkun as $akun):
                        $disetujui = $akun['account_status'] === 'approved';
                        $waAkun = $linkWaAkun($akun['no_wa'] ?? '', $akun['nama']);
                    ?>
                        <tr>
                            <td class="plg-nama"><strong><?php echo htmlspecialchars($akun['nama']); ?></strong><br><span class="plg-muted">@<?php echo htmlspecialchars($akun['username']); ?></span></td>
                            <td class="plg-nowrap"><?php echo htmlspecialchars($akun['no_wa'] ?? '-'); ?></td>
                            <td><span class="badge <?php echo $disetujui ? 'badge-selesai' : 'badge-pending'; ?>"><?php echo $disetujui ? 'Disetujui' : 'Menunggu'; ?></span></td>
                            <td class="plg-nowrap">
                                Daftar: <?php echo htmlspecialchars(date('d/m/Y H:i', strtotime((string) $akun['created_at']))); ?><br>
                                <span class="plg-muted">Disetujui: <?php echo !empty($akun['account_approved_at']) ? htmlspecialchars(date('d/m/Y H:i', strtotime((string) $akun['account_approved_at']))) : '-'; ?></span>
                            </td>
                            <td>
                                <div class="plg-chips">
                                    <span class="plg-chip">Nota: <strong><?php echo (int) $akun['jml_nota']; ?></strong></span>
                                    <span class="plg-chip">Pengajuan: <strong><?php echo (int) $akun['jml_pengajuan']; ?></strong></span>
                                    <span class="plg-chip">Etalase: <strong><?php echo (int) $akun['jml_pesanan']; ?></strong></span>
                                </div>
                            </td>
                            <td>
                                <div class="plg-aksi">
                                    <?php if ((int) $akun['jml_nota'] > 0): ?><a class="plg-btn plg-utama" href="index.php?q=<?php echo rawurlencode(($akun['no_wa'] ?? '') !== '' ? $akun['no_wa'] : $akun['nama']); ?>">Lihat nota</a><?php endif; ?>
                                    <details class="plg-menu">
                                        <summary class="plg-btn" aria-label="Aksi lain untuk <?php echo htmlspecialchars($akun['username']); ?>">&#8942;</summary>
                                        <div class="plg-menu-isi">
                                            <?php if ($waAkun !== null): ?><a class="plg-item" target="_blank" rel="noopener" href="<?php echo htmlspecialchars($waAkun); ?>">Chat WA</a><?php endif; ?>
                                            <form method="POST" action="kelola_reset_sandi.php" onsubmit="return confirm('Buat permintaan reset kata sandi untuk akun ini? Verifikasi identitasnya lewat WhatsApp sebelum membuat tautan.');">
                                        <input type="hidden" name="tracking_csrf_token" value="<?php echo htmlspecialchars(tracking_csrf_token()); ?>">
                                        <input type="hidden" name="aksi" value="manual">
                                        <input type="hidden" name="username" value="<?php echo htmlspecialchars($akun['username']); ?>">
                                        <button type="submit" class="plg-item">Reset sandi</button>
                                    </form>
                                        </div>
                                    </details>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (count($daftarAkun) >= 200): ?><p style="color:var(--text-secondary);font-size:.82rem;margin-top:10px;">Menampilkan 200 akun terbaru. Gunakan pencarian untuk mempersempit.</p><?php endif; ?>
        <?php endif; ?>
    </section>
</main>

<script>
(function () {
    // Menu dibuat melayang agar tidak terpotong oleh area gulir tabel
    var menus = document.querySelectorAll('.plg-menu');
    function tutup(kecuali) {
        menus.forEach(function (m) { if (m !== kecuali) m.open = false; });
    }
    menus.forEach(function (menu) {
        menu.addEventListener('toggle', function () {
            if (!menu.open) return;
            tutup(menu);
            var isi = menu.querySelector('.plg-menu-isi');
            var tombol = menu.querySelector('summary').getBoundingClientRect();
            isi.style.position = 'fixed';
            isi.style.zIndex = '1000';
            isi.style.marginTop = '0';
            isi.style.left = Math.max(8, tombol.right - isi.offsetWidth) + 'px';
            var bawah = tombol.bottom + 4;
            isi.style.top = (bawah + isi.offsetHeight > window.innerHeight ? tombol.top - isi.offsetHeight - 4 : bawah) + 'px';
        });
    });
    document.addEventListener('click', function (e) { tutup(e.target.closest('.plg-menu')); }, true);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutup(null); });
    window.addEventListener('scroll', function () { tutup(null); }, true);
    window.addEventListener('resize', function () { tutup(null); });
}());
</script>

<?php require 'includes/footer.php'; ?>
