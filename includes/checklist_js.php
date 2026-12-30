<?php
// Butuh: $OPSI_PER_JENIS, $terpilih ['kelengkapan' => [], 'kondisi' => []], $keluhanWajib (bool).
// Opsional: $tersimpan ['jenis', 'kondisi', 'biaya', 'final'] untuk nota yang sudah ada.
// Elemen opsional: #biaya (field estimasi) dan #estimasi_awal (teks untuk pelanggan).
?>
<style>.checkbox-group[hidden] { display:none; }</style>
<script>
(function () {
    var opsi = <?php echo json_encode($OPSI_PER_JENIS, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    var terpilih = <?php echo json_encode($terpilih, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    var keluhanWajib = <?php echo json_encode($keluhanWajib); ?>;
    var tarif = <?php echo json_encode($TARIF_SERVIS, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    var tersimpan = <?php echo json_encode($tersimpan ?? null, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    var biaya = document.getElementById('biaya');
    var info = document.getElementById('estimasi_awal');
    var biayaManual = biaya ? biaya.value : '';
    var jenis = document.getElementById('jenis_barang');
    var teks = {
        kelengkapan: ['Kelengkapan lain (opsional)', 'Tulis barang yang dibawa, contoh: unit saja, kabel power'],
        kondisi: ['Keluhan rinci / kondisi fisik lain...', 'Tulis keluhan atau gejala kerusakan']
    };

    function tampilkan(dicentang) {
        var data = Object.prototype.hasOwnProperty.call(opsi, jenis.value) ? opsi[jenis.value] : null;
        ['kelengkapan', 'kondisi'].forEach(function (nama) {
            var wadah = document.getElementById('opsi_' + nama);
            var input = document.getElementById(nama + '_lain');
            wadah.textContent = '';
            wadah.hidden = !data;
            (data ? data[nama] : []).forEach(function (nilai) {
                var label = document.createElement('label');
                var cek = document.createElement('input');
                cek.type = 'checkbox';
                cek.name = nama + '[]';
                cek.value = nilai;
                cek.checked = dicentang[nama].indexOf(nilai) !== -1;
                label.append(cek, ' ' + nilai);
                wadah.appendChild(label);
            });
            input.placeholder = teks[nama][data ? 0 : 1];
            input.required = keluhanWajib && !data && nama === 'kondisi';
        });
    }

    function hitung() {
        var dipilih = Array.prototype.map.call(
            document.querySelectorAll('#opsi_kondisi input:checked'),
            function (cek) { return cek.value; }
        );
        var daftar = tarif[jenis.value] || {};
        var total = dipilih.reduce(function (jumlah, k) { return jumlah + (daftar[k] || 0); }, 0);

        if (info) {
            info.textContent = total > 0 ? 'Rp ' + total.toLocaleString('id-ID') : 'Ditentukan setelah pengecekan';
        }
        if (!biaya) return;

        var kunci = total > 0 ? total : null;
        if (kunci !== null && tersimpan && tersimpan.jenis === jenis.value
            && tersimpan.kondisi.slice().sort().join('|') === dipilih.slice().sort().join('|')) {
            if (tersimpan.biaya > 0) kunci = tersimpan.biaya;
            else if (tersimpan.final) kunci = null;
        }

        if (kunci !== null) {
            if (!biaya.readOnly) biayaManual = biaya.value;
            biaya.value = String(kunci).replace('.', ',');
        } else if (biaya.readOnly) {
            biaya.value = biayaManual;
        }
        biaya.readOnly = kunci !== null;
    }

    document.getElementById('opsi_kondisi').addEventListener('change', hitung);

    // "Unit Saja" tidak bisa digabung dengan kelengkapan lain.
    document.getElementById('opsi_kelengkapan').addEventListener('change', function (e) {
        if (!e.target.checked) return;
        var unitSaja = /^Unit .*Saja$/.test(e.target.value);
        this.querySelectorAll('input').forEach(function (cek) {
            if (cek !== e.target && (unitSaja || /^Unit .*Saja$/.test(cek.value))) cek.checked = false;
        });
    });

    jenis.addEventListener('change', function () {
        tampilkan({ kelengkapan: [], kondisi: [] });
        hitung();
    });
    tampilkan(terpilih);
    hitung();
})();
</script>
