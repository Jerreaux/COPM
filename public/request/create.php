<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_login();

$values = [
    'nama_proyek'      => '',
    'divisi_id'        => $user['divisi_id'] ?? '',
    'pic_peminta_id'   => '',
    'deadline'         => '',
    'pdf_copm'         => '',
    'jenis_content_id' => '',
    'keterangan'       => '',
];
$selectedPlatforms = [];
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
    if ($values['jenis_content_id'] !== '') {
        $ok = q('SELECT 1 FROM jenis_content WHERE jenis_content_id = :id', ['id' => $values['jenis_content_id']])->fetchColumn();
        if (!$ok) {
            $errors[] = 'Jenis content tidak dikenal.';
        }
    }
    $selectedPlatforms = array_values(array_filter(
        $selectedPlatforms,
        static fn ($id) => (bool) q('SELECT 1 FROM social_media WHERE social_media_id = :id', ['id' => $id])->fetchColumn()
    ));

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $next = next_project_number($pdo);
            $projectId = 'P' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
            $nomor = '#' . $next;

            q(
                'INSERT INTO proyek (project_id, nomor_project, tanggal_pengajuan, pdf_copm, nama_proyek,
                                     status_id, divisi_id, pic_peminta_id, deadline, jenis_content_id,
                                     keterangan, created_by)
                 VALUES (:id, :nomor, CURRENT_DATE, :pdf, :nama, :status, :divisi, :pic,
                         :deadline, :jenis, :ket, :created_by)',
                [
                    'id'         => $projectId,
                    'nomor'      => $nomor,
                    'pdf'        => $values['pdf_copm'] !== '' ? $values['pdf_copm'] : null,
                    'nama'       => $values['nama_proyek'],
                    'status'     => 'ST002',
                    'divisi'     => $values['divisi_id'],
                    'pic'        => $values['pic_peminta_id'],
                    'deadline'   => $values['deadline'],
                    'jenis'      => $values['jenis_content_id'] !== '' ? $values['jenis_content_id'] : null,
                    'ket'        => $values['keterangan'] !== '' ? $values['keterangan'] : null,
                    'created_by' => $user['user_id'],
                ]
            );
            foreach ($selectedPlatforms as $smId) {
                q(
                    'INSERT INTO proyek_platform (project_id, social_media_id) VALUES (:pid, :sm) ON CONFLICT DO NOTHING',
                    ['pid' => $projectId, 'sm' => $smId]
                );
            }
            $pdo->commit();
            flash('success', 'COPM ' . $nomor . ' berhasil diajukan.');
            redirect('/request/show.php?id=' . urlencode($projectId));
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log('[COPM] Gagal membuat COPM: ' . $e->getMessage());
            $errors[] = 'COPM gagal disimpan. Silakan coba lagi.';
        }
    }
}

$formAction = '/request/create.php';
$submitLabel = 'Ajukan COPM';
$pageTitle = 'Buat COPM';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card">
    <p class="muted small mt0">Nomor project dan tanggal pengajuan dibuat otomatis. Sub divisi ditentukan oleh ketua sub divisi saat COPM diambil.</p>
    <?php require __DIR__ . '/../../includes/copm_form.php'; ?>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
