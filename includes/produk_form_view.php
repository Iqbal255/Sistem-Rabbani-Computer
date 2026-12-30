<?php
// Tampilan form produk. Dipanggil dari produk_form.php (memakai $form, $galat, $baris, $fotoSekarang).
?>
<link rel="stylesheet" href="assets/etalase.css">
<div class="ep-wrap">
    <div class="topbar">
        <div>
            <h1><?php echo $baris ? 'Edit Produk Etalase' : 'Tambah Produk Etalase'; ?></h1>
            <p>Foto otomatis dikompres di browser sebelum diunggah agar hemat ruang hosting.</p>
        </div>
        <div class="topbar-actions"><a href="kelola_etalase.php" class="btn btn-secondary">&larr; Kembali</a></div>
    </div>

    <?php if ($galat !== ''): ?><div class="alert alert-error" role="alert"><?php echo etalase_h($galat); ?></div><?php endif; ?>

    <form method="POST" enctype="multipart/form-data" id="form-produk" action="produk_form.php<?php echo $baris ? '?id=' . (int) $baris['id_products'] : ''; ?>">
        <input type="hidden" name="tracking_csrf_token" value="<?php echo etalase_h(tracking_csrf_token()); ?>">
        <div class="ep-formgrid">
            <div class="dashboard-card ep-card-form">
                <h2>Detail unit</h2>
                <div class="ep-field">
                    <label for="nama">Nama produk *</label>
                    <input class="ep-input" id="nama" name="nama" type="text" maxlength="150" required value="<?php echo etalase_h($form['nama']); ?>" placeholder="Contoh: ThinkPad X1 Carbon G9">
                </div>
                <div class="ep-row2">
                    <div class="ep-field">
                        <label for="kondisi">Kondisi *</label>
                        <select class="ep-input" id="kondisi" name="kondisi" required>
                            <?php foreach (etalase_opsi_kondisi() as $o): ?>
                                <option value="<?php echo etalase_h($o); ?>" <?php echo $form['kondisi'] === $o ? 'selected' : ''; ?>><?php echo etalase_h($o); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="ep-field">
                        <label for="harga">Harga (Rp) *</label>
                        <input class="ep-input" id="harga" name="harga" type="text" inputmode="numeric" required value="<?php echo etalase_h($form['harga']); ?>" placeholder="9450000 atau 9.450.000" autocomplete="off">
                    </div>
                </div>
                <div class="ep-row2">
                    <div class="ep-field">
                        <label for="stok">Stok (unit) *</label>
                        <input class="ep-input" id="stok" name="stok" type="number" min="0" max="9999" required value="<?php echo etalase_h($form['stok']); ?>">
                    </div>
                    <div class="ep-field">
                        <label for="garansi">Garansi</label>
                        <input class="ep-input" id="garansi" name="garansi" type="text" maxlength="80" value="<?php echo etalase_h($form['garansi']); ?>" placeholder="Contoh: Garansi toko 1 bulan">
                    </div>
                </div>
                <div class="ep-field">
                    <label for="prosesor">Prosesor</label>
                    <input class="ep-input" id="prosesor" name="prosesor" type="text" maxlength="120" value="<?php echo etalase_h($form['prosesor']); ?>" placeholder="Intel Core i7-1165G7">
                </div>
                <div class="ep-row2">
                    <div class="ep-field">
                        <label for="ram">RAM</label>
                        <input class="ep-input" id="ram" name="ram" type="text" maxlength="80" value="<?php echo etalase_h($form['ram']); ?>" placeholder="RAM 16GB LPDDR4x">
                    </div>
                    <div class="ep-field">
                        <label for="storage">Penyimpanan</label>
                        <input class="ep-input" id="storage" name="storage" type="text" maxlength="80" value="<?php echo etalase_h($form['storage']); ?>" placeholder="SSD 512GB NVMe">
                    </div>
                </div>
                <div class="ep-field">
                    <label for="layar">Layar</label>
                    <input class="ep-input" id="layar" name="layar" type="text" maxlength="80" value="<?php echo etalase_h($form['layar']); ?>" placeholder="14 inci FHD IPS">
                </div>
                <div class="ep-field">
                    <label for="deskripsi">Deskripsi / detail unit</label>
                    <textarea class="ep-input" id="deskripsi" name="deskripsi" maxlength="3000" rows="6" placeholder="Kondisi fisik, kelengkapan, baterai, catatan lain yang perlu diketahui pembeli."><?php echo etalase_h($form['deskripsi']); ?></textarea>
                    <div class="ep-hint">Teks ini tampil di halaman detail produk.</div>
                </div>
            </div>

            <div class="dashboard-card ep-card-form">
                <h2>Foto produk</h2>
                <div class="ep-preview" id="foto-preview">
                    <?php if ($fotoSekarang !== null): ?>
                        <img src="<?php echo etalase_h($fotoSekarang); ?>" alt="Foto produk saat ini">
                    <?php else: ?>Belum ada foto<?php endif; ?>
                </div>
                <div class="ep-field">
                    <label for="foto"><?php echo $fotoSekarang !== null ? 'Ganti foto' : 'Pilih foto'; ?></label>
                    <input class="ep-input" id="foto" name="foto" type="file" accept="image/jpeg,image/png,image/webp">
                    <div class="ep-info-kompres" id="foto-info"></div>
                    <div class="ep-hint">JPG/PNG/WebP. Otomatis diperkecil (maks. 1100 px) dan dikompres menjadi sekitar 200 KB sebelum dikirim.</div>
                    <div class="ep-hint">Server:
                        <?php foreach ($diagFoto as $namaDiag => $okDiag): ?>
                            <?php echo etalase_h($namaDiag); ?> <?php echo $okDiag ? '&#10003;' : '&#10007;'; ?> &bull;
                        <?php endforeach; ?>
                        batas unggah <?php echo etalase_h($batasUnggah); ?>
                    </div>
                </div>
                <?php if ($fotoSekarang !== null): ?>
                    <label class="ep-cek"><input type="checkbox" name="hapus_foto" value="1"> Hapus foto saat ini</label>
                <?php endif; ?>

                <hr style="border:0;border-top:1px solid var(--border);margin:18px 0;">
                <label class="ep-cek"><input type="checkbox" name="aktif" value="1" <?php echo $form['aktif'] ? 'checked' : ''; ?>> Tampilkan di etalase publik</label>

                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-primary" id="btn-simpan">Simpan Produk</button>
                    <a class="btn btn-secondary" href="kelola_etalase.php">Batal</a>
                </div>
            </div>
        </div>
    </form>
</div>
<script src="assets/kompres-foto.js"></script>
