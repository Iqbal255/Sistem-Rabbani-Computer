<?php
// Helper tampilan bersama (stepper progres, ikon, tautan WhatsApp toko).
require_once __DIR__ . '/ikon.php';

function tgl_singkat($waktu): string
{
    $ts = strtotime((string) $waktu);
    if (!$ts) {
        return '';
    }
    $bln = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('d', $ts) . ' ' . $bln[(int) date('n', $ts)] . ', ' . date('H:i', $ts);
}

// Urutan tahap sesuai status nyata di aplikasi (tidak menambah status baru).
function indeks_tahap(string $status): int
{
    $peta = ['Diterima' => 0, 'Proses' => 1, 'Menunggu Sparepart' => 1, 'Selesai' => 2, 'Sudah Diambil' => 3];
    return $peta[$status] ?? 0;
}

/**
 * Stepper 4 tahap: Diterima -> Proses -> Selesai -> Sudah Diambil.
 * $timeline: daftar ['status','public_note','created_at'] (catatan publik saja).
 */
function render_stepper(string $status, array $timeline, ?string $tanggalMasuk = null): string
{
    $tahap = [
        ['Diterima', 'Unit diterima di toko.'],
        ['Proses', 'Teknisi memeriksa dan memperbaiki unit.'],
        ['Selesai', 'Perbaikan selesai, unit siap diambil.'],
        ['Sudah Diambil', 'Unit sudah diambil pelanggan.'],
    ];
    $batal = ($status === 'Batal');
    $aktif = indeks_tahap($status);

    // Peristiwa terakhir per tahap (untuk waktu & catatan)
    $perTahap = [];
    foreach ($timeline as $ev) {
        $perTahap[indeks_tahap((string) $ev['status'])] = $ev;
    }

    $html = '<div class="stepper' . ($batal ? ' cancelled' : '') . '">';
    foreach ($tahap as $i => $t) {
        $kelas = '';
        $tanda = (string) ($i + 1);
        if (!$batal) {
            if ($i < $aktif || ($i === $aktif && $status === 'Sudah Diambil')) {
                $kelas = ' done';
                $tanda = ikon('check', 16);
            } elseif ($i === $aktif) {
                $kelas = ' current';
            }
        }
        $ev = $perTahap[$i] ?? null;
        $waktu = $ev ? tgl_singkat($ev['created_at']) : ($i === 0 && $tanggalMasuk ? date('d/m/Y', strtotime($tanggalMasuk)) : '');
        $teks = $t[1];
        if ($i === $aktif && $status === 'Menunggu Sparepart') {
            $teks = 'Menunggu sparepart tiba.';
        }
        if ($ev && trim((string) ($ev['public_note'] ?? '')) !== '') {
            $teks = (string) $ev['public_note'];
        }
        if ($i > $aktif || ($batal && !$ev)) {
            $teks = 'Belum dimulai.';
        }
        $html .= '<div class="step' . $kelas . '"><div class="step-top"><span class="step-dot">' . $tanda . '</span><span class="step-time">'
            . htmlspecialchars($waktu) . '</span></div><h4>' . htmlspecialchars($t[0]) . '</h4><p>'
            . nl2br(htmlspecialchars($teks)) . '</p></div>';
    }
    return $html . '</div>';
}

function ikon_laptop(): string
{
    return '<svg viewBox="0 0 96 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<rect x="16" y="6" width="64" height="40" rx="4"/><path d="M6 54h84l-6 4H12z"/><path d="M40 50h16"/></svg>';
}

// Tautan WhatsApp toko; null bila TELP_TOKO masih berupa placeholder.
function wa_toko_url(string $pesan = ''): ?string
{
    $digit = preg_replace('/\D/', '', defined('TELP_TOKO') ? TELP_TOKO : '');
    if (strlen($digit) < 9) {
        return null;
    }
    if ($digit[0] === '0') {
        $digit = '62' . substr($digit, 1);
    }
    return 'https://wa.me/' . $digit . ($pesan !== '' ? '?text=' . rawurlencode($pesan) : '');
}

function label_pengajuan(string $status): string
{
    $peta = ['pending' => 'Menunggu review', 'accepted' => 'Diterima', 'rejected' => 'Ditolak'];
    return $peta[$status] ?? ucfirst($status);
}

function kartu_produk(array $p, ?string $waUrl): string
{
    $baru = ($p[1] === 'Baru');
    $h = '<article class="dashboard-card product"><div class="product-visual">' . ikon_laptop() . '</div><div class="product-body">'
        . '<div class="product-head"><h3>' . htmlspecialchars($p[0]) . '</h3><span class="tag ' . ($baru ? 'baru' : 'sekon') . '">'
        . ($baru ? 'Baru' : 'Second') . '</span></div>'
        . '<p class="product-spec">' . htmlspecialchars($p[3]) . '</p>'
        . '<div class="product-price">Rp ' . number_format($p[2], 0, ',', '.') . '</div>'
        . '<span class="product-note">Harga contoh/demo</span>';
    if ($waUrl !== null) {
        $link = wa_toko_url('Halo Rabbani Computer, saya tertarik dengan unit ' . $p[0]);
        $h .= '<a class="btn btn-primary btn-sm" target="_blank" rel="noopener" href="' . htmlspecialchars($link) . '">Pesan / Tanya Unit</a>';
    }
    return $h . '</div></article>';
}

// ===== Layout halaman publik (beranda & lacak) =====
function public_nav(string $aktif = ''): void
{
    $login = isset($_SESSION['user_id']);
    $admin = ($_SESSION['role'] ?? '') === 'admin';
    $cls = function ($k) use ($aktif) {
        return 'site-link' . ($aktif === $k ? ' active' : '');
    };
    echo '<header class="site-nav"><div class="site-nav-inner">'
        . '<a href="beranda.php" class="site-brand"><img src="assets/logo.jpeg" alt="Logo Rabbani Computer"><div><strong>Rabbani Computer</strong><small>Service Center &amp; Laptop Store</small></div></a>'
        . '<nav class="site-links">'
        . '<a class="' . $cls('beranda') . '" href="beranda.php">Beranda</a>'
        . '<a class="' . $cls('pengajuan') . '" href="beranda.php#pengajuan">Pengajuan Servis</a>'
        . '<a class="' . $cls('lacak') . '" href="lacak.php">Lacak Servis</a>'
        . '<a class="' . $cls('etalase') . '" href="etalase.php">Etalase Laptop</a>'
        . '</nav><div class="site-actions">';
    if ($login) {
        echo '<a class="btn btn-primary btn-sm" href="' . ($admin ? 'index.php' : 'customer_dashboard.php') . '">Buka Dashboard</a>';
    } else {
        echo '<a class="btn btn-secondary btn-sm" href="login.php">Masuk</a><a class="btn btn-primary btn-sm" href="register.php">Daftar</a>';
    }
    echo '</div></div></header>';
}

function public_footer(): void
{
    $wa = wa_toko_url('Halo Rabbani Computer, saya ingin bertanya.');
    $jam = defined('JAM_OPERASIONAL') ? JAM_OPERASIONAL : '';
    echo '<footer class="site-footer"><div class="wrap"><div class="cols">'
        . '<div><h4>' . htmlspecialchars(NAMA_TOKO) . '</h4><p>' . htmlspecialchars(ALAMAT_TOKO) . '</p>'
        . ($jam !== '' ? '<p>Jam operasional: ' . htmlspecialchars($jam) . '</p>' : '') . '</div>'
        . '<div><h4>Tautan Cepat</h4><a href="beranda.php">Beranda</a><a href="beranda.php#pengajuan">Pengajuan Servis</a><a href="lacak.php">Lacak Servis</a><a href="etalase.php">Etalase Laptop</a></div>'
        . '<div><h4>Butuh Konsultasi Cepat?</h4><p>Tanyakan servis atau ketersediaan unit langsung dengan admin kami.</p>'
        . ($wa !== null ? '<a class="btn-wa" target="_blank" rel="noopener" href="' . htmlspecialchars($wa) . '">Chat via WhatsApp</a>' : '<p>Telp: ' . htmlspecialchars(TELP_TOKO) . '</p>')
        . '</div></div><div class="copy"><span>&copy; ' . date('Y') . ' ' . htmlspecialchars(NAMA_TOKO) . '. Seluruh hak cipta dilindungi.</span><span>Nota Digital &amp; Layanan Servis</span></div></div></footer>';
}

// Samakan format nomor WA (0812..., +62812..., 62812...) agar bisa dibandingkan.
function normalisasi_wa(?string $no): string
{
    $d = preg_replace('/\D/', '', (string) $no);
    if (strncmp($d, '62', 2) === 0) {
        $d = '0' . substr($d, 2);
    }
    return $d;
}
