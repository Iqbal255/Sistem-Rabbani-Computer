<?php
require 'config.php';
require 'includes/auth.php';

$judul_halaman = 'Tentang Aplikasi';
require 'includes/header.php';
?>

<style>
    body {
        background-color: var(--page-bg) !important;
        color: var(--text-primary);
    }

    .about-container {
        max-width: 1150px;
        margin: 40px auto 60px;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 16px;
        box-shadow: var(--shadow-card);
        overflow: hidden;
    }

    .about-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 20px;
        padding: 28px 35px;
        background: var(--brand-red);
        color: #fff;
    }

    .about-header h2 {
        margin: 0;
        font-size: 1.65rem;
        font-weight: 700;
    }

    .about-back-link {
        color: #fff;
        font-size: 0.95rem;
        font-weight: 500;
        text-decoration: none;
        white-space: nowrap;
    }

    .about-back-link:hover {
        opacity: 0.8;
    }

    .about-body {
        padding: 40px 45px;
        line-height: 1.8;
    }

    .about-intro {
        margin: 0;
        color: var(--text-secondary);
        font-size: 1.05rem;
    }

    .about-section {
        margin-top: 38px;
    }

    .about-section h3 {
        margin: 0 0 18px;
        padding-bottom: 10px;
        border-bottom: 2px solid var(--border);
        color: var(--text-primary);
        font-size: 1.35rem;
        font-weight: 700;
    }

    .about-card {
        padding: 26px 28px;
        background: #f8fafc;
        border: 1px solid var(--border);
        border-radius: 12px;
    }

    .about-card p {
        margin: 0;
        color: var(--text-secondary);
    }

    .about-card p + p {
        margin-top: 12px;
    }

    .project-title {
        margin: 0 0 16px;
        color: var(--text-primary);
        font-size: 1.2rem;
        font-weight: 700;
        line-height: 1.6;
    }

    .project-meta {
        margin: 18px 0 0;
        padding: 16px 20px;
        background: #fff;
        border-left: 4px solid var(--brand-red);
        border-radius: 8px;
        color: var(--text-primary);
    }

    .project-meta strong {
        color: var(--brand-red);
    }

    .member-table-wrap {
        margin-top: 22px;
        overflow-x: auto;
        border: 1px solid var(--border);
        border-radius: 10px;
        background: #fff;
    }

    .member-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
    }

    .member-table th,
    .member-table td {
        padding: 11px 16px;
        border-bottom: 1px solid var(--border);
    }

    .member-table th {
        background: var(--brand-red-soft);
        color: var(--brand-red-hover);
        font-size: 0.85rem;
    }

    .member-table tr:last-child td {
        border-bottom: 0;
    }

    .member-table td:last-child {
        color: var(--text-secondary);
        white-space: nowrap;
    }

    .requirements-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px;
        margin-top: 20px;
    }

    .requirement-card {
        padding: 22px 24px;
        background: #f8fafc;
        border: 1px solid var(--border);
        border-radius: 10px;
    }

    .requirement-card h4 {
        margin: 0 0 12px;
        color: var(--text-primary);
        font-size: 1.05rem;
    }

    .requirement-card ul {
        margin: 0;
        padding-left: 20px;
        color: var(--text-secondary);
    }

    .requirement-card li + li {
        margin-top: 5px;
    }

    .version-badge {
        display: inline-block;
        margin-bottom: 14px;
        padding: 5px 13px;
        border: 1px solid #bfdbfe;
        border-radius: 20px;
        background: var(--brand-red-soft);
        color: var(--brand-red);
        font-size: 0.9rem;
        font-weight: 700;
    }

    @media (max-width: 700px) {
        .about-container {
            margin: 20px 12px 35px;
        }

        .about-header {
            align-items: flex-start;
            flex-direction: column;
            padding: 22px;
        }

        .about-body {
            padding: 26px 20px;
        }

        .about-card {
            padding: 20px;
        }

        .requirements-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<main class="about-container">
    <header class="about-header">
        <h2>Informasi Aplikasi</h2>
        <a class="about-back-link" href="index.php">← Kembali ke Beranda</a>
    </header>

    <div class="about-body">
        <p class="about-intro">Kenali asal-usul aplikasi, tujuan pengembangannya, dan persyaratan sistem yang digunakan dalam proyek ini.</p>

        <section class="about-section" aria-labelledby="origin-title">
            <h3 id="origin-title">Asal-Usul Aplikasi</h3>
            <div class="about-card">
                <p>Aplikasi Sistem Informasi Nota Service versi 1.0 dibuat oleh <strong>Rapi</strong> untuk membantu Rabbani Computer mengelola transaksi servis, membuat nota, mencatat estimasi biaya, dan mencetak nota.</p>
                <p>Dengan izin dari pencipta versi awal, Kelompok 1 mengembangkan sistem tersebut menjadi versi 2.0 dengan menambahkan kebutuhan pelacakan servis, pengajuan servis secara online, dan etalase laptop.</p>
            </div>
        </section>

        <section class="about-section" aria-labelledby="project-title">
            <h3 id="project-title">Proyek TISI Kelompok 1</h3>
            <div class="about-card">
                <p class="project-title">Sistem Informasi Nota Service, Tracking Servis, dan Etalase Laptop Berbasis Web pada Rabbani Computer</p>
                <p>Proyek ini dibuat untuk mata kuliah <strong>Testing Implementasi Sistem Informasi (TISI)</strong> oleh Kelompok 1 dari Program Studi Sistem Informasi, Fakultas Komputer, Universitas Ma’soem.</p>
                <p>Pengembangan ini berangkat dari kebutuhan agar pelanggan tidak hanya mengandalkan pencatatan nota di toko. Versi sebelumnya belum menyediakan pelacakan servis oleh pelanggan, pengajuan servis online, maupun informasi laptop dalam satu etalase. Versi ini bertujuan memudahkan pelanggan memantau progres dan mengajukan servis, sekaligus melihat informasi produk.</p>
                <p>Informasi kebutuhan sistem dihimpun melalui observasi, wawancara dengan pemilik dan staf, serta studi pustaka. Pengembangan sistem menggunakan metode Waterfall.</p>

                <div class="project-meta"><strong>Institusi:</strong> Sistem Informasi · Fakultas Komputer · Universitas Ma’soem</div>

                <div class="member-table-wrap">
                    <table class="member-table">
                        <thead>
                            <tr>
                                <th scope="col">Anggota Kelompok 1</th>
                                <th scope="col">NIM</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td>Muhamad Iqbal</td><td>242505013</td></tr>
                            <tr><td>Listya Nur Fadilah</td><td>242505028</td></tr>
                            <tr><td>Mochamad Adam Miftah Faridl</td><td>242505002</td></tr>
                            <tr><td>Rafli Fauzi</td><td>212505042</td></tr>
                            <tr><td>Reza Maulana</td><td>242505037</td></tr>
                            <tr><td>Dini Asyfa</td><td>242505008</td></tr>
                            <tr><td>Hafidz Al Fathin</td><td>242505034</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section class="about-section" aria-labelledby="system-status-title">
            <h3 id="system-status-title">Kondisi Website dan Persyaratan Sistem</h3>
            <div class="about-card">
                <span class="version-badge">Website versi 2.0</span>
                <p>Versi 2.0 mencakup pengelolaan nota servis, tracking servis pelanggan, pengajuan servis online, dan etalase laptop. Persyaratan berikut merujuk pada spesifikasi perangkat dan perangkat lunak yang digunakan dalam pengembangan serta pengujian sistem.</p>

                <div class="requirements-grid">
                    <div class="requirement-card">
                        <h4>Persyaratan Perangkat Keras</h4>
                        <ul>
                            <li>Prosesor Intel Core i3 atau setara</li>
                            <li>RAM 4 GB</li>
                            <li>SSD 128 GB</li>
                            <li>Monitor dengan resolusi 1366 × 768</li>
                            <li>Keyboard dan mouse standar</li>
                        </ul>
                    </div>
                    <div class="requirement-card">
                        <h4>Perangkat Lunak Pengembangan dan Pengujian</h4>
                        <ul>
                            <li>Windows 10</li>
                            <li>PHP, HTML, CSS, dan JavaScript</li>
                            <li>MySQL</li>
                            <li>Visual Studio Code</li>
                            <li>XAMPP</li>
                            <li>Google Chrome</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>
    </div>
</main>

<?php require 'includes/footer.php'; ?>
