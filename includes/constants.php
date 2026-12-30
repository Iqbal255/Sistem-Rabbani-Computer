<?php
// Pilihan-pilihan ini mengikuti kolom checklist di kertas Nota Service asli

$OPSI_JENIS_BARANG = [
    'Laptop', 'Handphone', 'Netbook', 'PC / Komputer', 'Printer', 'Lainnya'
];

// Opsi per jenis barang. Jenis tanpa entri (mis. "Lainnya") hanya memakai isian teks.
$opsiLaptop = [
    'kelengkapan' => ['Unit Saja', 'Charger/Adaptor', 'Tas', 'Dus'],
    'kondisi'     => ['Mati Total', 'Windows Error/Install Ulang', 'LCD Rusak', 'Keyboard Rusak', 'Baterai Drop', 'Engsel/Casing Rusak'],
];
$OPSI_PER_JENIS = [
    'Laptop'  => $opsiLaptop,
    'Netbook' => $opsiLaptop,
    'Printer' => [
        'kelengkapan' => ['Unit Saja', 'Kabel Power', 'Kabel Data/USB', 'Dus'],
        'kondisi'     => ['Mati Total', 'Paper Jam/Tidak Narik Kertas', 'Hasil Cetak Bergaris/Putus', 'Lampu Blink/Error', 'Tinta Bocor'],
    ],
    'Handphone' => [
        'kelengkapan' => ['Unit Saja', 'Charger/Kabel Data', 'Dus'],
        'kondisi'     => ['Mati Total', 'LCD/Touchscreen Pecah', 'Baterai Drop/Kembung', 'Tidak Bisa Dicas', 'Bootloop/Restart Sendiri'],
    ],
    'PC / Komputer' => [
        'kelengkapan' => ['Unit CPU Saja', 'Kabel Power', 'Monitor', 'Keyboard/Mouse'],
        'kondisi'     => ['Mati Total', 'Windows Error/Install Ulang', 'Tidak Tampil di Monitor', 'Blue Screen/Restart', 'Lemot/Hang'],
    ],
];

$OPSI_STATUS = [
    'Diterima', 'Proses', 'Menunggu Sparepart', 'Selesai', 'Sudah Diambil', 'Batal'
];

function label_status_kelas($status) {
    $peta = [
        'Diterima' => 'badge-abu',
        'Proses' => 'badge-kuning',
        'Menunggu Sparepart' => 'badge-oranye',
        'Selesai' => 'badge-hijau',
        'Sudah Diambil' => 'badge-biru',
        'Batal' => 'badge-merah',
    ];
    return $peta[$status] ?? 'badge-abu';
}

// Ubah "Tanpa Charger,Tanpa Tas" jadi array untuk ditampilkan / dicentang ulang
function teks_ke_array($teks) {
    if (!$teks) return [];
    return array_filter(array_map('trim', explode(',', $teks)));
}

function array_ke_teks($array) {
    if (!$array) return '';
    return implode(',', array_map('trim', $array));
}

// Pisahkan teks tersimpan menjadi [opsi tercentang, teks lain]. Cocok utuh per item.
function pisah_checklist($teks, array $opsi) {
    $terpilih = [];
    $lain = [];
    foreach (teks_ke_array($teks) as $item) {
        $cocok = null;
        foreach ($opsi as $o) {
            if (strcasecmp($o, $item) === 0) { $cocok = $o; break; }
        }
        if ($cocok !== null) { $terpilih[] = $cocok; } else { $lain[] = $item; }
    }
    return [$terpilih, implode(', ', $lain)];
}

// Pisahkan format "Kondisi: ... | Catatan: ..." menjadi [kondisi, catatan].
function pisah_keterangan($teks) {
    $teks = (string) $teks;
    if (preg_match('/^\s*Kondisi:\s*(.*?)\s*(?:\|\s*Catatan:\s*(.*))?$/is', $teks, $m)) {
        return [trim($m[1]), trim($m[2] ?? '')];
    }
    if (preg_match('/^\s*Catatan:\s*(.*)$/is', $teks, $m)) {
        return ['', trim($m[1])];
    }
    return ['', $teks];
}

// Ambil checkbox dari POST, hanya nilai yang sah untuk jenis barangnya.
function checklist_post($nama, $jenis) {
    global $OPSI_PER_JENIS;
    $raw = $_POST[$nama] ?? [];
    if (!is_array($raw)) return [];
    return array_values(array_intersect($OPSI_PER_JENIS[$jenis][$nama] ?? [], array_filter($raw, 'is_string')));
}

// Tarif estimasi servis (Rp) per jenis barang & keluhan. Sesuaikan nominalnya di sini.
// Nama keluhan harus sama persis dengan $OPSI_PER_JENIS.
$tarifLaptop = [
    'Mati Total' => 250000, 'Windows Error/Install Ulang' => 100000, 'LCD Rusak' => 750000,
    'Keyboard Rusak' => 250000, 'Baterai Drop' => 350000, 'Engsel/Casing Rusak' => 200000,
];
$TARIF_SERVIS = [
    'Laptop'  => $tarifLaptop,
    'Netbook' => $tarifLaptop,
    'Printer' => [
        'Mati Total' => 150000, 'Paper Jam/Tidak Narik Kertas' => 75000, 'Hasil Cetak Bergaris/Putus' => 75000,
        'Lampu Blink/Error' => 75000, 'Tinta Bocor' => 100000,
    ],
    'Handphone' => [
        'Mati Total' => 200000, 'LCD/Touchscreen Pecah' => 450000, 'Baterai Drop/Kembung' => 200000,
        'Tidak Bisa Dicas' => 100000, 'Bootloop/Restart Sendiri' => 150000,
    ],
    'PC / Komputer' => [
        'Mati Total' => 200000, 'Windows Error/Install Ulang' => 100000, 'Tidak Tampil di Monitor' => 150000,
        'Blue Screen/Restart' => 150000, 'Lemot/Hang' => 100000,
    ],
];

function hitung_estimasi($jenis, array $kondisi) {
    global $TARIF_SERVIS;
    $total = 0;
    foreach (array_unique($kondisi) as $k) {
        $total += $TARIF_SERVIS[$jenis][$k] ?? 0;
    }
    return $total;
}

// Nilai estimasi yang dikunci, atau null bila boleh diisi manual (tidak ada keluhan bertarif).
// Harga tersimpan dipertahankan selama jenis & keluhan tidak berubah.
function estimasi_terkunci($jenis, array $kondisi, $biayaLama = 0, $berubah = true, $final = false) {
    $estimasi = hitung_estimasi($jenis, $kondisi);
    if ($estimasi <= 0) return null;
    if (!$berubah && $biayaLama > 0) return (float) $biayaLama;
    if (!$berubah && $final) return null;
    return (float) $estimasi;
}

// Keluhan bertarif yang tersimpan pada sebuah nota.
function kondisi_tersimpan(array $data) {
    global $OPSI_PER_JENIS;
    [$teks] = pisah_keterangan($data['keterangan'] ?? '');
    return pisah_checklist($teks, $OPSI_PER_JENIS[$data['jenis_barang'] ?? '']['kondisi'] ?? [])[0];
}

function angka_input($v) {
    $v = (float) $v;
    return fmod($v, 1.0) == 0.0 ? (string) (int) $v : number_format($v, 2, ',', '');
}
