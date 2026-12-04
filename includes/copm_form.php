<?php
/**
 * Partial form COPM. Variabel yang dibutuhkan:
 * $formAction, $values, $errors, $selectedPlatforms, $submitLabel
 */
$divisis = q('SELECT divisi_id, nama_divisi FROM divisi_peminta ORDER BY nama_divisi')->fetchAll();
$picsPeminta = q(
    'SELECT pp.pic_peminta_id, pp.nama_pic, pp.divisi_id, d.nama_divisi
       FROM pic_peminta pp
       LEFT JOIN divisi_peminta d ON d.divisi_id = pp.divisi_id
      ORDER BY pp.nama_pic'
)->fetchAll();
$jenisContent = q('SELECT jenis_content_id, nama_jenis FROM jenis_content ORDER BY nama_jenis')->fetchAll();
$platforms = q('SELECT social_media_id, nama_social_media FROM social_media ORDER BY social_media_id')->fetchAll();
?>
<?php if ($errors): ?>
    <div class="errors">
        <strong>Periksa kembali isian berikut:</strong>
        <ul>
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
<form method="post" action="<?= e($formAction) ?>">
    <?= csrf_field() ?>
    <div class="form-grid">
        <div class="field full">
            <label for="nama_proyek">Nama proyek <span class="req">*</span></label>
            <input type="text" id="nama_proyek" name="nama_proyek" maxlength="200" required value="<?= e($values['nama_proyek']) ?>">
        </div>
        <div class="field">
            <label for="divisi_id">Divisi peminta <span class="req">*</span></label>
            <select id="divisi_id" name="divisi_id" required>
                <option value="">— Pilih divisi —</option>
                <?php foreach ($divisis as $d): ?>
                    <option value="<?= e($d['divisi_id']) ?>" <?= $values['divisi_id'] === $d['divisi_id'] ? 'selected' : '' ?>><?= e($d['nama_divisi']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="pic_peminta_id">PIC peminta <span class="req">*</span></label>
            <select id="pic_peminta_id" name="pic_peminta_id" required>
                <option value="">— Pilih PIC —</option>
                <?php foreach ($picsPeminta as $p): ?>
                    <option value="<?= e($p['pic_peminta_id']) ?>" <?= $values['pic_peminta_id'] === $p['pic_peminta_id'] ? 'selected' : '' ?>>
                        <?= e($p['nama_pic']) ?><?= $p['nama_divisi'] ? ' · ' . e($p['nama_divisi']) : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <span class="hint">PIC yang dipilih sebaiknya berasal dari divisi peminta yang sama.</span>
        </div>
        <div class="field">
            <label for="deadline">Deadline <span class="req">*</span></label>
            <input type="date" id="deadline" name="deadline" required min="<?= e(date('Y-m-d')) ?>" value="<?= e($values['deadline']) ?>">
            <span class="hint">Tidak boleh sebelum tanggal pengajuan.</span>
        </div>
        <div class="field">
            <label for="jenis_content_id">Jenis content</label>
            <select id="jenis_content_id" name="jenis_content_id">
                <option value="">— Pilih jenis —</option>
                <?php foreach ($jenisContent as $j): ?>
                    <option value="<?= e($j['jenis_content_id']) ?>" <?= $values['jenis_content_id'] === $j['jenis_content_id'] ? 'selected' : '' ?>><?= e($j['nama_jenis']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field full">
            <label for="pdf_copm">Link PDF COPM</label>
            <input type="url" id="pdf_copm" name="pdf_copm" maxlength="250" placeholder="https://drive.google.com/..." value="<?= e($values['pdf_copm']) ?>">
        </div>
        <div class="field full">
            <label>Platform publikasi</label>
            <div class="grid grid-3">
                <?php foreach ($platforms as $pl): ?>
                    <label class="small" style="display:flex;gap:8px;align-items:center;font-weight:400">
                        <input type="checkbox" name="platforms[]" value="<?= e($pl['social_media_id']) ?>"
                            <?= in_array($pl['social_media_id'], $selectedPlatforms, true) ? 'checked' : '' ?>
                            style="width:auto">
                        <?= e($pl['social_media_id'] === 'SM003' ? 'Tanpa publikasi' : $pl['nama_social_media']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="field full">
            <label for="keterangan">Keterangan</label>
            <textarea id="keterangan" name="keterangan" maxlength="2000" placeholder="Konteks tambahan untuk Divisi Kreatif..."><?= e($values['keterangan']) ?></textarea>
        </div>
    </div>
    <div class="form-actions">
        <button type="submit" class="btn"><?= e($submitLabel ?? 'Simpan') ?></button>
        <a class="btn secondary" href="/request/index.php">Batal</a>
    </div>
</form>
