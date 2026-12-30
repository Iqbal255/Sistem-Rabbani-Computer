# Sistem Informasi Rabbani Computer

Aplikasi web manajemen servis dan etalase laptop berbasis **PHP Native** dan **MySQL**, dibuat untuk mata kuliah **Testing dan Implementasi Sistem Informasi**.

## Demo Live
- Website: https://rabbani-komputer.gt.tc

## Fitur Utama
- **Admin & Teknisi:**
  - Dashboard ringkasan operasional servis dan stok etalase
  - Tambah, edit, detail, dan update status servis (dengan kalkulasi otomatis biaya jasa + sparepart)
  - Cetak nota servis & faktur pembayaran
  - Review pengajuan servis online dan persetujuan akun pelanggan
  - Kelola etalase laptop & pesanan etalase
  - Laporan penjualan & servis (filter tanggal, cetak, dan ekspor CSV)
  - Riwayat koreksi admin & tempat sampah (arsip data)
- **Pelanggan & Publik:**
  - Beranda & pelacakan status servis cepat (`lacak.php`)
  - Dashboard pelanggan (tab *Servis Aktif* dan *Riwayat Selesai*)
  - Pengajuan servis online dengan checklist kelengkapan & keluhan dinamis
  - Katalog etalase laptop & pemesanan

## Teknologi yang Digunakan
- PHP Native
- MySQL / MariaDB
- HTML, CSS, & JavaScript

## Cara Menjalankan di Lokal (XAMPP)
1. Clone atau unduh repository ini, lalu letakkan di dalam folder `htdocs` XAMPP (misalnya `htdocs/rabbani-computer`).
2. Jalankan **Apache** dan **MySQL** di XAMPP Control Panel.
3. Buka **phpMyAdmin** (`http://localhost/phpmyadmin`), buat database baru, lalu import file `.sql` database proyek.
4. Periksa konfigurasi database di file `config.php` (sudah menggunakan pengaturan default XAMPP lokal).
5. Akses melalui browser: `http://localhost/rabbani-computer/beranda.php`.

> **Catatan Keamanan:** File `config.local.php` (kredensial hosting InfinityFree) sengaja tidak diunggah ke repository ini.
