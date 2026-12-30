<?php
require 'config.php';
require 'includes/customer_auth.php';
require_once 'includes/etalase.php';

$accountId = (int) $_SESSION['user_id'];
$accountStmt = $koneksi->prepare(
    "SELECT account_status, account_approved_at FROM users WHERE id_users = ? AND role = 'customer'"
);
$accountStmt->bind_param('i', $accountId);
$accountStmt->execute();
$account = $accountStmt->get_result()->fetch_assoc();

if (!$account) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

$accountStatus = $account['account_status'];
$accountApprovedAt = $account['account_approved_at'];
$showApprovalNotice = $accountStatus === 'approved' && $accountApprovedAt !== null;

if ($showApprovalNotice) {
    $acknowledge = $koneksi->prepare(
        "UPDATE users SET account_approved_at = NULL WHERE id_users = ? AND account_status = 'approved'"
    );
    $acknowledge->bind_param('i', $accountId);
    $acknowledge->execute();
}

$services = [];
if ($accountStatus === 'approved') {
    $stmt = $koneksi->prepare(
        "SELECT s.id_services, s.no_nota, s.tanggal_masuk, s.jenis_barang, s.merk_model, s.status,
                s.biaya, s.biaya_sparepart, s.keterangan_sparepart,
                h.id_service_status_history AS history_id, h.status AS history_status, h.public_note, h.created_at
         FROM services s
         LEFT JOIN service_status_history h ON h.service_id = s.id_services
         WHERE s.customer_user_id = ? AND s.deleted_at IS NULL
         ORDER BY s.id_services DESC, h.created_at ASC, h.id_service_status_history ASC"
    );
    $stmt->bind_param('i', $accountId);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = false;
}

while ($result && ($row = $result->fetch_assoc())) {
    $serviceId = (int) $row['id_services'];
    if (!isset($services[$serviceId])) {
        $services[$serviceId] = [
            'no_nota' => $row['no_nota'],
            'tanggal_masuk' => $row['tanggal_masuk'],
            'jenis_barang' => $row['jenis_barang'],
            'merk_model' => $row['merk_model'],
            'status' => $row['status'],
            'biaya' => (float) ($row['biaya'] ?? 0),
            'biaya_sparepart' => (float) ($row['biaya_sparepart'] ?? 0),
            'keterangan_sparepart' => (string) ($row['keterangan_sparepart'] ?? ''),
            'timeline' => [],
        ];
    }

    if ($row['history_id'] !== null) {
        $services[$serviceId]['timeline'][] = [
            'status' => $row['history_status'],
            'public_note' => $row['public_note'],
            'created_at' => $row['created_at'],
        ];
    }
}

// Pisahkan servis yang masih berjalan dari yang sudah ditutup
$servisAktif = [];
$servisRiwayat = [];
foreach ($services as $service) {
    if (in_array($service['status'], ['Sudah Diambil', 'Batal'], true)) {
        $servisRiwayat[] = $service;
    } else {
        $servisAktif[] = $service;
    }
}

$rp = function ($v) { return 'Rp ' . number_format((float) $v, 0, ',', '.'); };
$tampilBiaya = function (array $sv) use ($rp) {
    if ($sv['status'] === 'Batal') {
        return '<span class="muted">&mdash;</span>';
    }
    $total = $sv['biaya'] + $sv['biaya_sparepart'];
    if ($total <= 0) {
        return '<span class="muted">' . (in_array($sv['status'], ['Selesai', 'Sudah Diambil'], true) ? 'Gratis' : 'Menunggu cek') . '</span>';
    }
    $html = '<strong>' . $rp($total) . '</strong>';
    if ($sv['biaya_sparepart'] > 0) {
        $html .= '<div class="muted biaya-rinci">Jasa ' . $rp($sv['biaya']) . ' + Sparepart ' . $rp($sv['biaya_sparepart']);
        if ($sv['keterangan_sparepart'] !== '') {
            $html .= ' (' . htmlspecialchars($sv['keterangan_sparepart']) . ')';
        }
        $html .= '</div>';
    }
    return $html;
};
$daftarRiwayat = function (array $timeline) {
    if (empty($timeline)) {
        echo '<p class="muted">Belum ada riwayat tracking.</p>';
        return;
    }
    echo '<ul class="riwayat-list">';
    foreach (array_reverse($timeline) as $event) {
        echo '<li><strong>' . htmlspecialchars($event['status']) . '</strong>';
        echo '<span class="muted"> · ' . htmlspecialchars(tgl_singkat($event['created_at'])) . '</span>';
        if (trim((string) $event['public_note']) !== '') {
            echo '<div class="muted">' . nl2br(htmlspecialchars($event['public_note'])) . '</div>';
        }
        echo '</li>';
    }
    echo '</ul>';
};

$requests = [];
if ($accountStatus === 'approved') {
    $requestQuery = $koneksi->prepare(
        "SELECT id_service_requests, jenis_barang, merk_model, status, review_note, service_id, created_at
         FROM service_requests WHERE customer_user_id = ? ORDER BY created_at DESC"
    );
    $requestQuery->bind_param('i', $accountId);
    $requestQuery->execute();
    $requests = $requestQuery->get_result()->fetch_all(MYSQLI_ASSOC);
}

$judul_halaman = 'Dashboard Pelanggan';
$waToko = wa_toko_url();

// Pesanan etalase milik pelanggan ini
$pesananSaya = [];
try {
    etalase_pastikan_tabel($koneksi);
    $psn = $koneksi->prepare("SELECT order_code, product_nama, jenis, status, created_at FROM product_orders WHERE customer_user_id = ? ORDER BY id_product_orders DESC LIMIT 5");
    $psn->bind_param('i', $accountId);
    $psn->execute();
    $pesananSaya = $psn->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    error_log('[rabbani] etalase dashboard gagal: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($judul_halaman); ?> - Rabbani Computer</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        .servis-tabs { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px; }
        .servis-tabs button { cursor:pointer; font:inherit; }
        .servis-panel[hidden] { display:none; }
        .riwayat-card { padding:4px 18px; margin-bottom:20px; overflow-x:auto; }
        .riwayat-table { width:100%; border-collapse:collapse; font-size:.88rem; }
        .riwayat-table th, .riwayat-table td { text-align:left; vertical-align:top; padding:12px 8px; border-bottom:1px solid var(--border); }
        .riwayat-table summary { cursor:pointer; font-weight:600; color:var(--accent); }
        .riwayat-list { list-style:none; padding:0; margin:10px 0 0; }
        .riwayat-list li { padding:8px 0; border-bottom:1px solid var(--border); font-size:.85rem; }
        .biaya-rinci { font-size:.78rem; margin-top:2px; }
        .biaya-kartu { display:flex; justify-content:space-between; gap:12px; margin-top:16px; padding-top:12px; border-top:1px solid var(--border); text-align:right; }
        @media (max-width:700px) {
            .riwayat-table thead { display:none; }
            .riwayat-table, .riwayat-table tbody, .riwayat-table tr, .riwayat-table td { display:block; width:100%; }
            .riwayat-table tr { padding:10px 0; border-bottom:1px solid var(--border); }
            .riwayat-table td { border:0; padding:4px 0; }
            .riwayat-table td::before { content:attr(data-label) ": "; color:var(--text-secondary); }
        }
    </style>
</head>
<body>
    <?php require 'includes/navbar.php'; ?>
    <main class="container">
        <div class="page-head">
            <div>
                <h1>Dashboard Pelanggan</h1>
                <p class="muted" style="margin:4px 0 0;">Pantau status servis dan pesanan etalase Anda.</p>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <?php if ($waToko !== null): ?><a class="btn btn-secondary" target="_blank" rel="noopener" href="<?php echo htmlspecialchars($waToko); ?>">Hubungi toko</a><?php endif; ?>
                <?php if ($accountStatus === 'approved'): ?><a class="btn btn-primary" href="pengajuan_servis.php">+ Ajukan Servis</a><?php endif; ?>
            </div>
        </div>

        <?php if ($accountStatus === 'pending'): ?>
            <section id="account-status-banner" class="account-banner pending" role="status">
                <strong>Akun anda sedang di konfirmasi oleh admin.</strong>
                <p style="margin:5px 0 0;">Etalase dapat dilihat selama menunggu. Pengajuan servis tersedia setelah akun disetujui.</p>
            </section>
        <?php elseif ($showApprovalNotice): ?>
            <section id="account-status-banner" class="account-banner approved" role="status">
                <strong>Akun Anda siap digunakan!</strong>
                <p style="margin:5px 0 0;">Pendaftaran telah disetujui. Anda dapat menggunakan fitur dashboard dan mengajukan servis.</p>
            </section>
        <?php endif; ?>

        <?php if (($_GET['pengajuan'] ?? '') === 'terkirim' && $accountStatus === 'approved'): ?>
            <section class="account-banner approved" role="status">
                Pengajuan servis berhasil dikirim dan sedang menunggu review admin. Pengajuan belum menjadi nota resmi.
            </section>
        <?php endif; ?>

        <?php if ($accountStatus === 'approved'): ?>
            <div class="section-heading" style="margin-top:8px;">
                <div>
                    <h2>Tracking Service</h2>
                    <p class="muted" style="margin:3px 0 0;font-size:.85rem;">Status nota resmi yang terhubung ke akun Anda.</p>
                </div>
            </div>
            <?php if (empty($services)): ?>
                <section class="empty-card">
                    Belum ada servis yang terhubung dengan akun Anda. Silakan hubungi <?php echo htmlspecialchars(NAMA_TOKO); ?> untuk bantuan.
                </section>
            <?php else: ?>
                <div class="servis-tabs" role="tablist" aria-label="Daftar servis">
                    <button type="button" class="chip active" role="tab" id="tab-aktif" aria-controls="panel-aktif" aria-selected="true">Servis Aktif (<?php echo count($servisAktif); ?>)</button>
                    <button type="button" class="chip" role="tab" id="tab-riwayat" aria-controls="panel-riwayat" aria-selected="false">Riwayat Selesai (<?php echo count($servisRiwayat); ?>)</button>
                </div>

                <div class="servis-panel" id="panel-aktif" role="tabpanel" aria-labelledby="tab-aktif">
                    <?php if (empty($servisAktif)): ?>
                        <section class="empty-card">Tidak ada servis yang sedang berjalan.</section>
                    <?php endif; ?>
                    <?php foreach ($servisAktif as $service): ?>
                        <article class="service-card dashboard-card">
                            <div class="service-head">
                                <div>
                                    <h2>Nota <span class="code">#<?php echo htmlspecialchars($service['no_nota']); ?></span></h2>
                                    <p class="service-info" style="margin:4px 0 0;">
                                        <?php echo htmlspecialchars($service['jenis_barang'] . (!empty($service['merk_model']) ? ' · ' . $service['merk_model'] : '')); ?>
                                        <?php if (!empty($service['tanggal_masuk'])): ?> · Diterima <?php echo htmlspecialchars(date('d/m/Y', strtotime($service['tanggal_masuk']))); ?><?php endif; ?>
                                    </p>
                                </div>
                                <span class="badge badge-<?php echo strtolower(str_replace(' ', '-', $service['status'])); ?>"><?php echo htmlspecialchars($service['status']); ?></span>
                            </div>
                            <div class="service-body">
                                <?php echo render_stepper($service['status'], $service['timeline'], $service['tanggal_masuk']); ?>
                                <div class="biaya-kartu">
                                    <span>Total biaya</span>
                                    <div><?php echo $tampilBiaya($service); ?></div>
                                </div>
                                <?php if (count($service['timeline']) > 1): ?>
                                    <details style="margin-top:16px;">
                                        <summary style="cursor:pointer;font-size:.85rem;font-weight:600;color:var(--accent);">Lihat riwayat lengkap</summary>
                                        <?php $daftarRiwayat($service['timeline']); ?>
                                    </details>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <div class="servis-panel" id="panel-riwayat" role="tabpanel" aria-labelledby="tab-riwayat">
                    <?php if (empty($servisRiwayat)): ?>
                        <section class="empty-card">Belum ada riwayat servis selesai.</section>
                    <?php else: ?>
                        <section class="dashboard-card riwayat-card">
                            <table class="riwayat-table">
                                <thead><tr><th>No. Nota</th><th>Barang</th><th>Tanggal masuk</th><th>Total Biaya</th><th>Status</th><th>Tracking</th></tr></thead>
                                <tbody>
                                <?php foreach ($servisRiwayat as $service): ?>
                                    <tr>
                                        <td data-label="No. Nota"><span class="code">#<?php echo htmlspecialchars($service['no_nota']); ?></span></td>
                                        <td data-label="Barang"><?php echo htmlspecialchars(trim($service['jenis_barang'] . ' ' . $service['merk_model'])); ?></td>
                                        <td data-label="Tanggal masuk"><?php echo !empty($service['tanggal_masuk']) ? htmlspecialchars(date('d/m/Y', strtotime($service['tanggal_masuk']))) : '-'; ?></td>
                                        <td data-label="Total Biaya"><?php echo $tampilBiaya($service); ?></td>
                                        <td data-label="Status"><span class="badge badge-<?php echo strtolower(str_replace(' ', '-', $service['status'])); ?>"><?php echo htmlspecialchars($service['status']); ?></span></td>
                                        <td data-label="Tracking">
                                            <details>
                                                <summary>Lihat riwayat</summary>
                                                <?php $daftarRiwayat($service['timeline']); ?>
                                            </details>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </section>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($requests)): ?>
                <div class="section-heading">
                    <div>
                        <h2>Pengajuan Servis Saya</h2>
                        <p class="muted" style="margin:3px 0 0;font-size:.85rem;">Pengajuan baru menjadi nota resmi setelah diterima admin.</p>
                    </div>
                </div>
                <section class="dashboard-card" style="padding:6px 22px;">
                    <?php foreach ($requests as $request): ?>
                        <article class="request-row">
                            <div>
                                <strong><?php echo htmlspecialchars($request['jenis_barang'] . ' ' . $request['merk_model']); ?></strong>
                                <div class="muted" style="font-size:.82rem;">
                                    <?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($request['created_at']))); ?>
                                    <?php if ($request['service_id'] !== null): ?> · Nota resmi telah dibuat.<?php endif; ?>
                                </div>
                            </div>
                            <span class="badge badge-<?php echo htmlspecialchars($request['status']); ?>"><?php echo htmlspecialchars(label_pengajuan((string) $request['status'])); ?></span>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (!empty($pesananSaya)): ?>
        <div class="section-heading">
            <div>
                <h2>Pesanan Etalase Saya</h2>
                <p class="muted" style="margin:3px 0 0;font-size:.85rem;">Permintaan pesan/tanya unit yang pernah Anda kirim.</p>
            </div>
        </div>
        <section class="dashboard-card" style="padding:6px 20px;margin-bottom:8px;">
            <?php $opsiStatusEtalase = etalase_opsi_status(); foreach ($pesananSaya as $ps): ?>
                <div class="request-row">
                    <div>
                        <strong><?php echo htmlspecialchars($ps['product_nama']); ?></strong>
                        <div class="muted" style="font-size:.8rem;"><span class="code"><?php echo htmlspecialchars($ps['order_code']); ?></span> &bull; <?php echo $ps['jenis'] === 'pesan' ? 'Pesan unit' : 'Tanya unit'; ?> &bull; <?php echo htmlspecialchars(date('d M Y', strtotime((string) $ps['created_at']))); ?></div>
                    </div>
                    <span class="badge <?php echo etalase_badge_status((string) $ps['status']); ?>"><?php echo htmlspecialchars($opsiStatusEtalase[$ps['status']] ?? $ps['status']); ?></span>
                </div>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>
    </main>
    <footer class="footer"><p>&copy; <?php echo date('Y'); ?> Rabbani Computer &mdash; Anda Senang, Kami Senang</p></footer>
    <script>
        (function () {
            var tabs = document.querySelectorAll('.servis-tabs [role="tab"]');
            function pilihTab(aktif) {
                tabs.forEach(function (tab) {
                    var dipilih = tab === aktif;
                    tab.classList.toggle('active', dipilih);
                    tab.setAttribute('aria-selected', dipilih ? 'true' : 'false');
                    document.getElementById(tab.getAttribute('aria-controls')).hidden = !dipilih;
                });
            }
            tabs.forEach(function (tab) {
                tab.addEventListener('click', function () { pilihTab(tab); });
            });
            if (tabs.length) pilihTab(tabs[0]);
        }());

        (function () {
            var banner = document.getElementById('account-status-banner');

            async function refreshAccountStatus() {
                try {
                    var response = await fetch('status_akun.php', { credentials: 'same-origin', cache: 'no-store' });
                    if (response.status === 401) {
                        window.location.replace('login.php');
                        return;
                    }
                    if (!response.ok) return;

                    var result = await response.json();
                    if (result.status === 'missing') {
                        window.location.replace('login.php');
                        return;
                    }
                    if (result.status === 'approved' && banner && banner.classList.contains('pending')) {
                        window.location.reload();
                    }
                } catch (error) {
                    console.error('Gagal memeriksa status persetujuan akun.', error);
                }
            }

            // Polling hanya selama akun masih menunggu persetujuan (hemat hit hosting).
            if (banner && banner.classList.contains('pending')) {
                window.setInterval(refreshAccountStatus, 7000);
            }
        }());
    </script>
</body>
</html>
