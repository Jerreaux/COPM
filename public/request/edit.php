<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_login();
$project = find_project(trim((string) ($_GET['id'] ?? '')));
if ($project === null) {
    not_found('COPM tidak ditemukan.');
}
if (!can_edit_copm($user, $project)) {
    forbidden('COPM hanya bisa diubah oleh pembuat atau admin selama berstatus Pending.');
}

$platformIds = project_platform_ids($project['project_id']);
$values = [
    'nama_proyek'      => $project['nama_proyek'],
    'divisi_id'        => $project['divisi_id'],
    'pic_peminta_id'   => (string) $project['pic_peminta_id'],
    'deadline'         => (string) $project['deadline'],
    'brief_copm'         => (string) $project['brief_copm'],
    'jenis_content_ids' => array_column(project_jenis($project['project_id']), 'jenis_content_id'),
    'keterangan'       => (string) $project['keterangan'],
    'platform_mode'    => in_array(INTERNAL_PLATFORM_ID, $platformIds, true) ? 'internal' : 'publikasi',
    'platforms'        => array_values(array_diff($platformIds, [INTERNAL_PLATFORM_ID])),
    'publish_date'     => (string) $project['publish_date'],
    'publish_time'     => (string) $project['publish_time'],
];
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    [$values, $errors] = validate_copm_input($_POST);

    // Divisi & PIC peminta tidak diubah lewat form; tetap mengikuti data COPM.
    $values['divisi_id'] = (string) $project['divisi_id'];
    $values['pic_peminta_id'] = (string) $project['pic_peminta_id'];

    $jenisMap = [];
    foreach (q('SELECT jenis_content_id, subdivisi_id FROM jenis_content')->fetchAll() as $row) {
        $jenisMap[$row['jenis_content_id']] = $row;
    }
    $validJenis = [];
    foreach ($values['jenis_content_ids'] as $jenisId) {
        if (isset($jenisMap[$jenisId])) {
            $validJenis[] = $jenisId;
        } else {
            $errors[] = 'Jenis konten tidak dikenal.';
        }
    }
    $values['jenis_content_ids'] = $validJenis;
    $primaryJenis = $validJenis ? $jenisMap[$validJenis[0]] : null;

    $values['platforms'] = array_values(array_filter(
        $values['platforms'],
        static fn ($id) => (bool) q('SELECT 1 FROM social_media WHERE social_media_id = :id', ['id' => $id])->fetchColumn()
    ));

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            q(
                "UPDATE proyek
                    SET nama_proyek = :nama, divisi_id = :divisi, pic_divisi_peminta_id = :pic,
                        deadline = :deadline, brief_copm = :pdf, jenis_content_id = :jenis,
                        subdivisi_id = :sd, keterangan = :ket,
                        publish_date = :pubdate, publish_time = :pubtime
                  WHERE project_id = :id AND status_id = 'ST002'",
                [
                    'nama'     => $values['nama_proyek'],
                    'divisi'   => $values['divisi_id'],
                    'pic'      => $values['pic_peminta_id'],
                    'deadline' => $values['deadline'],
                    'pdf'      => $values['brief_copm'] !== '' ? $values['brief_copm'] : null,
                    'jenis'    => $primaryJenis['jenis_content_id'],
                    'sd'       => $primaryJenis['subdivisi_id'],
                    'ket'      => $values['keterangan'] !== '' ? $values['keterangan'] : null,
                    'pubdate'  => $values['publish_date'] !== '' ? $values['publish_date'] : null,
                    'pubtime'  => $values['publish_time'] !== '' ? $values['publish_time'] : null,
                    'id'       => $project['project_id'],
                ]
            );
            q('DELETE FROM proyek_jenis WHERE project_id = :id', ['id' => $project['project_id']]);
            foreach ($values['jenis_content_ids'] as $jenisId) {
                q(
                    'INSERT INTO proyek_jenis (project_id, jenis_content_id) VALUES (:pid, :jenis) ON CONFLICT DO NOTHING',
                    ['pid' => $project['project_id'], 'jenis' => $jenisId]
                );
            }
            q('DELETE FROM proyek_platform WHERE project_id = :id', ['id' => $project['project_id']]);
            foreach ($values['platforms'] as $smId) {
                q(
                    'INSERT INTO proyek_platform (project_id, social_media_id) VALUES (:pid, :sm) ON CONFLICT DO NOTHING',
                    ['pid' => $project['project_id'], 'sm' => $smId]
                );
            }
            $pdo->commit();
            flash('success', 'COPM berhasil diperbarui.');
            redirect('/request/show.php?id=' . urlencode($project['project_id']));
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log('[COPM] Gagal memperbarui COPM: ' . $e->getMessage());
            $errors[] = 'Perubahan gagal disimpan. Silakan coba lagi.';
        }
    }
}

$formAction = '/request/edit.php?id=' . urlencode($project['project_id']);
$submitLabel = 'Simpan perubahan';
$pageTitle = 'Ubah COPM';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card">
    <p class="muted small mt0"><?= e($project['nomor_proyek']) ?> · diajukan <?= e($project['tanggal_pengajuan']) ?>. COPM hanya bisa diubah selama berstatus Pending.</p>
    <?php require __DIR__ . '/../../includes/copm_form.php'; ?>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
