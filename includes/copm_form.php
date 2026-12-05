<?php
/**
 * Partial form COPM. Variabel yang dibutuhkan:
 * $formAction, $values, $errors, $submitLabel
 */
$jenisContent = q(
    'SELECT jc.jenis_content_id, jc.nama_jenis, sd.nama_subdivisi
       FROM jenis_content jc
       JOIN subdivisi sd ON sd.subdivisi_id = jc.subdivisi_id
      ORDER BY jc.jenis_content_id'
)->fetchAll();
$platforms = q(
    "SELECT social_media_id, nama_social_media FROM social_media
      WHERE social_media_id <> '" . INTERNAL_PLATFORM_ID . "'
      ORDER BY social_media_id"
)->fetchAll();
$platformMode = $values['platform_mode'] ?? 'publikasi';
$divisiId = (string) ($values['divisi_id'] ?? '');
$divisiNama = $divisiId !== ''
    ? (string) q('SELECT nama_divisi FROM divisi_peminta WHERE divisi_id = :id', ['id' => $divisiId])->fetchColumn()
    : '';
$picPemintaId = (string) ($values['pic_peminta_id'] ?? '');
$picPemintaNama = $picPemintaId !== ''
    ? (string) q('SELECT u.nama FROM users_peminta pp JOIN users u ON u.user_id = pp.user_id WHERE pp.user_id = :id', ['id' => $picPemintaId])->fetchColumn()
    : '';
$isInternal = $platformMode === 'internal';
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
            <input type="text" id="nama_proyek" name="nama_proyek" maxlength="250" required value="<?= e($values['nama_proyek']) ?>">
        </div>
        <div class="field">
            <label>Peminta</label>
            <p class="small mt0" style="margin:0"><?= e($divisiNama !== '' ? $divisiNama : '—') ?><?= $picPemintaNama !== '' ? ' · ' . e($picPemintaNama) : '' ?></p>
            <span class="hint">Divisi dan PIC peminta otomatis mengikuti akun yang mengajukan COPM.</span>
        </div>
        <div class="field full">
            <label>Jenis konten <span class="req">*</span></label>
            <div class="grid grid-3">
                <?php foreach ($jenisContent as $j): ?>
                    <label class="small" style="display:flex;gap:8px;align-items:center;font-weight:400">
                        <input type="checkbox" name="jenis_content_ids[]" value="<?= e($j['jenis_content_id']) ?>"
                            <?= in_array($j['jenis_content_id'], $values['jenis_content_ids'] ?? [], true) ? 'checked' : '' ?>
                            style="width:auto">
                        <?= e($j['nama_jenis']) ?> · <?= e($j['nama_subdivisi']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <span class="hint">Boleh pilih lebih dari satu. Satuan kerja yang bisa dipilih di Manage adalah gabungan subdivisi dari jenis yang dipilih.</span>
        </div>
        <div class="field">
            <label for="deadline">Deadline <span class="req">*</span></label>
            <input type="date" id="deadline" name="deadline" required min="<?= e(date('Y-m-d')) ?>" value="<?= e($values['deadline']) ?>">
        </div>
        <div class="field full">
            <label>Proyek platform <span class="req">*</span></label>
            <div class="grid grid-3">
                <label class="small" style="display:flex;gap:8px;align-items:center;font-weight:400">
                    <input type="radio" name="platform_mode" value="internal" <?= $isInternal ? 'checked' : '' ?> style="width:auto">
                    Internal — tidak dipublikasikan
                </label>
                <label class="small" style="display:flex;gap:8px;align-items:center;font-weight:400">
                    <input type="radio" name="platform_mode" value="publikasi" <?= $isInternal ? '' : 'checked' ?> style="width:auto">
                    Publikasi ke sosial media
                </label>
            </div>
        </div>
        <div class="field full" id="sosmed-box" <?= $isInternal ? 'hidden' : '' ?>>
            <label>Sosial media publikasi <span class="req">*</span></label>
            <div class="grid grid-3">
                <?php foreach ($platforms as $pl): ?>
                    <label class="small" style="display:flex;gap:8px;align-items:center;font-weight:400">
                        <input type="checkbox" name="platforms[]" value="<?= e($pl['social_media_id']) ?>"
                            <?= in_array($pl['social_media_id'], $values['platforms'] ?? [], true) ? 'checked' : '' ?>
                            style="width:auto">
                        <?= e($pl['nama_social_media']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="field" id="jadwal-box" <?= $isInternal ? 'hidden' : '' ?>>
            <label for="publish_date">Rencana publikasi (tanggal)</label>
            <input type="date" id="publish_date" name="publish_date" value="<?= e($values['publish_date'] ?? '') ?>">
        </div>
        <div class="field" id="jam-box" <?= $isInternal ? 'hidden' : '' ?>>
            <label for="publish_time">Rencana publikasi (jam)</label>
            <input type="time" id="publish_time" name="publish_time" value="<?= e(substr((string) ($values['publish_time'] ?? ''), 0, 5)) ?>">
        </div>
        <div class="field full">
            <label for="brief_copm">Link PDF COPM</label>
            <input type="url" id="brief_copm" name="brief_copm" maxlength="250" placeholder="https://drive.google.com/..." value="<?= e($values['brief_copm']) ?>">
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
<script>
(function () {
    var modes = document.querySelectorAll('input[name="platform_mode"]');
    var sosmed = document.getElementById('sosmed-box');
    var jadwal = document.getElementById('jadwal-box');
    var jam = document.getElementById('jam-box');
    function sync() {
        var checked = document.querySelector('input[name="platform_mode"]:checked');
        var internal = !checked || checked.value === 'internal';
        [sosmed, jadwal, jam].forEach(function (el) { if (el) { el.hidden = internal; } });
    }
    modes.forEach(function (m) { m.addEventListener('change', sync); });
    sync();

})();
</script>
