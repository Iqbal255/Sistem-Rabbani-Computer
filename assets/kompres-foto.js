/*
 * Kompres foto di browser SEBELUM diunggah (hemat kuota & ruang hosting).
 * - Foto diperkecil maksimal 1100 px sisi terpanjang, lalu dikodekan WebP (cadangan JPEG).
 * - Kualitas diturunkan bertahap sampai ukuran <= ~200 KB.
 * - Hasilnya dipasang kembali ke <input type="file" id="foto"> sehingga form dikirim seperti biasa.
 * Bila gagal, foto asli tetap dikirim dan server yang memprosesnya.
 */
(function () {
    'use strict';

    var input = document.getElementById('foto');
    if (!input) { return; }

    var info = document.getElementById('foto-info');
    var preview = document.getElementById('foto-preview');
    var tombol = document.getElementById('btn-simpan');
    var form = input.form;

    var MAKS_SISI = 1100;
    var TARGET_BYTE = 200 * 1024;
    var MUTU = [0.82, 0.72, 0.62, 0.5];
    var sibuk = false;
    var urlPratinjau = null;

    function ukuran(byte) {
        if (byte >= 1048576) { return (byte / 1048576).toFixed(1).replace('.', ',') + ' MB'; }
        return Math.max(1, Math.round(byte / 1024)) + ' KB';
    }

    function pesan(teks, galat) {
        if (!info) { return; }
        info.textContent = teks;
        info.className = 'ep-info-kompres' + (galat ? ' galat' : '');
    }

    function tampilkan(blobAtauFile) {
        if (!preview) { return; }
        if (urlPratinjau) { URL.revokeObjectURL(urlPratinjau); }
        urlPratinjau = URL.createObjectURL(blobAtauFile);
        preview.innerHTML = '';
        var img = document.createElement('img');
        img.alt = 'Pratinjau foto';
        img.src = urlPratinjau;
        preview.appendChild(img);
    }

    function muat(file) {
        return new Promise(function (selesai, gagal) {
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () { URL.revokeObjectURL(url); selesai(img); };
            img.onerror = function () { URL.revokeObjectURL(url); gagal(new Error('File bukan gambar yang dapat dibaca.')); };
            img.src = url;
        });
    }

    function keBlob(kanvas, tipe, mutu) {
        return new Promise(function (selesai) { kanvas.toBlob(selesai, tipe, mutu); });
    }

    async function kompres(file) {
        var img = await muat(file);
        var w = img.naturalWidth;
        var h = img.naturalHeight;

        // Sudah kecil dan berformat hemat: tidak perlu dikodekan ulang.
        if (file.size <= TARGET_BYTE && Math.max(w, h) <= MAKS_SISI && /image\/(jpeg|webp)/.test(file.type)) {
            return { blob: file, w: w, h: h };
        }

        var skala = Math.min(1, MAKS_SISI / Math.max(w, h));
        var tipe = 'image/webp';
        var hasil = null;

        for (var putaran = 0; putaran < 4; putaran++) {
            var cw = Math.max(1, Math.round(w * skala));
            var ch = Math.max(1, Math.round(h * skala));
            var kanvas = document.createElement('canvas');
            kanvas.width = cw;
            kanvas.height = ch;
            var ctx = kanvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, cw, ch);
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(img, 0, 0, cw, ch);

            for (var i = 0; i < MUTU.length; i++) {
                var blob = await keBlob(kanvas, tipe, MUTU[i]);
                if (blob && blob.type !== tipe && tipe === 'image/webp') {
                    tipe = 'image/jpeg'; // browser tidak mendukung WebP: pakai JPEG
                    blob = await keBlob(kanvas, tipe, MUTU[i]);
                }
                if (!blob) { throw new Error('Browser gagal mengompres gambar.'); }
                hasil = { blob: blob, w: cw, h: ch };
                if (blob.size <= TARGET_BYTE) { return hasil; }
            }
            skala *= 0.8; // masih besar: perkecil dimensi lalu coba lagi
        }
        return hasil;
    }

    function pasangKeInput(blob, namaAsli) {
        var ext = blob.type === 'image/webp' ? 'webp' : 'jpg';
        var dasar = (namaAsli || 'foto').replace(/\.[^.]+$/, '').replace(/[^a-z0-9_-]+/gi, '-').slice(0, 40) || 'foto';
        var berkas = new File([blob], dasar + '.' + ext, { type: blob.type, lastModified: Date.now() });
        var dt = new DataTransfer();
        dt.items.add(berkas);
        input.files = dt.files;
    }

    function kunci(nilai) {
        sibuk = nilai;
        if (tombol) { tombol.disabled = nilai; }
    }

    input.addEventListener('change', async function () {
        var file = input.files && input.files[0];
        if (!file) { return; }

        if (!/^image\//.test(file.type)) {
            pesan('Pilih berkas gambar (JPG, PNG, atau WebP).', true);
            input.value = '';
            return;
        }

        kunci(true);
        pesan('Mengompres foto…', false);
        try {
            var asli = file.size;
            var hasil = await kompres(file);
            if (!hasil) { throw new Error('Kompres gagal.'); }
            if (hasil.blob !== file) { pasangKeInput(hasil.blob, file.name); }
            tampilkan(hasil.blob);
            pesan('Dikompres: ' + ukuran(asli) + ' → ' + ukuran(hasil.blob.size) + ' (' + hasil.w + '×' + hasil.h + ' px)', false);
        } catch (e) {
            // Foto asli tetap terpilih; server akan memprosesnya.
            tampilkan(file);
            pesan('Kompres di browser tidak tersedia; foto asli (' + ukuran(file.size) + ') akan dikompres oleh server.', true);
        } finally {
            kunci(false);
        }
    });

    if (form) {
        form.addEventListener('submit', function (e) {
            if (sibuk) {
                e.preventDefault();
                alert('Foto masih dikompres. Tunggu sebentar lalu simpan lagi.');
            }
        });
    }
}());
