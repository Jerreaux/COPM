<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_login();
$project = find_project(trim((string) ($_GET['id'] ?? '')));
if ($project === null) {
    not_found('COPM tidak ditemukan.');
}
if ($project['created_by'] !== $user['user_id']) {
    forbidden('Hanya pembuat COPM yang boleh mengubahnya.');
}
if ($project['status_id'] !== 'ST002' || $project['subdivisi_id'] !== null) {
    forbidden('COPM yang sudah diambil sub divisi tidak dapat diubah.');
}

$values = [
    'nama_proyek'      => $project['nama_proyek'],
    'divisi_id'        => $project['divisi_id'],
    'pic_peminta_id'   => (string) $project['pic_peminta_id'],
    'deadline'         => (string) $project['deadline'],
    'pdf_copm'         => (string) $project['pdf_copm'],
    'jenis_content_id' => (string) $project['jenis_content_id'],
    'keterangan'       => (string) $project['keterangan'],
];
$selectedPlatforms = project_platform_ids($project['project_id']);
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    [$values, $errors] = validate_copm_input($_POST);
    $selectedPlatforms = $values['platforms'];

    $validDivisi = q('SELECT 1 FROM divisi_peminta WHERE divisi_id = :id', ['id' => $values['divisi_id']])->fetchColumn();
    $validPic = $values['pic_peminta_id'] !== ''
        ? q('SELECT divisi_id FROM pic_peminta WHERE pic_peminta_id = :id', ['id' => $values['pic_peminta_id']])->fetch()
        : false;
    if ($values['divisi_id'] !== '' && !$validDivisi) {
        $errors[] = 'Divisi peminta tidak dikenal.';
    }
    if ($values['pic_peminta_id'] !== '' && !$validPic) {
        $errors[] = 'PIC peminta tidak dikenal.';
    }
    if ($validPic && $validPic['divisi_id'] !== null && $validPic['divisi_id'] !== $values['divisi_id']) {
        $errors[] = 'PIC peminta tidak berada di divisi peminta yang dipilih.';
    }
    $selectedPlatforms = array_values(array_filter(
        $selectedPlatforms,
        static fn ($id) => (bool) q('SELECT 1 FROM social_media WHERE social_media_id = :id', ['id' => $id])->fetchColumn()
    ));

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            q(
                "UPDATE proyek
                    SET nama_proyek = :nama, divisi_id = :divisi, pic_peminta_id = :pic,
                        deadline = :deadline, pdf_copm = :pdf, jenis_content_id = :jenis, keterangan = :ket
                  WHERE project_id = :id AND status_id = 'ST002' AND subdivisi_id IS NULL",
                [
                    'nama'     => $values['nama_proyek'],
                    'divisi'   => $values['divisi_id'],
                    'pic'      => $values['pic_peminta_id'],
                    'deadline' => $values['deadline'],
                    'pdf'      => $values['pdf_copm'] !== '' ? $values['pdf_copm'] : null,
                    'jenis'    => $values['jenis_content_id'] !== '' ? $values['jenis_content_id'] : null,
                    'ket'      => $values['keterangan'] !== '' ? $values['keterangan'] : null,
                    'id'       => $project['project_id'],
                ]
            );
            q('DELETE FROM proyek_platform WHERE project_id = :id', ['id' => $project['project_id']]);
            foreach ($selectedPlatforms as $smId) {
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
    <p class="muted small mt0"><?= e($project['nomor_project']) ?> · diajukan <?= e($project['tanggal_pengajuan']) ?>. COPM hanya bisa diubah sebelum diambil sub divisi.</p>
    <?php require __DIR__ . '/../../includes/copm_form.php'; ?>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
