<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_login();

// Divisi & PIC peminta mengikuti akun yang mengajukan (tidak dipilih di form).
$divisiId = requester_divisi_id($user);

$values = [
    'nama_proyek'      => '',
    'divisi_id'        => $divisiId,
    'pic_peminta_id'   => (string) ($user['pic_peminta_id'] ?? ''),
    'deadline'         => '',
    'pdf_copm'         => '',
    'jenis_content_ids' => [],
    'keterangan'       => '',
    'platform_mode'    => 'publikasi',
    'platforms'        => [],
    'publish_date'     => '',
    'publish_time'     => '',
];
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    [$values, $errors] = validate_copm_input($_POST);

    $values['divisi_id'] = $divisiId;
    $values['pic_peminta_id'] = (string) ($user['pic_peminta_id'] ?? '');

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
    if ($values['platform_mode'] === 'publikasi' && !$values['platforms']
        && !in_array('Pilih minimal satu sosial media untuk proyek yang dipublikasikan.', $errors, true)) {
        $errors[] = 'Pilih minimal satu sosial media untuk proyek yang dipublikasikan.';
    }

    if (!$errors) {
        if ($values['pic_peminta_id'] === '') {
            $values['pic_peminta_id'] = internal_pic_peminta_id($user);
        }

        $pdo = db();
        try {
            $pdo->beginTransaction();
            $next = next_project_number($pdo);
            $projectId = 'P' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
            $nomor = '#' . $next;

            q(
                'INSERT INTO proyek (project_id, subdivisi_id, nomor_project, tanggal_pengajuan, pdf_copm,
                                     nama_proyek, status_id, divisi_id, pic_peminta_id, deadline,
                                     publish_date, publish_time, jenis_content_id, keterangan, created_by)
                 VALUES (:id, :sd, :nomor, CURRENT_DATE, :pdf, :nama, :status, :divisi, :pic,
                         :deadline, :pubdate, :pubtime, :jenis, :ket, :created_by)',
                [
                    'id'         => $projectId,
                    'sd'         => $primaryJenis['subdivisi_id'],
                    'nomor'      => $nomor,
                    'pdf'        => $values['pdf_copm'] !== '' ? $values['pdf_copm'] : null,
                    'nama'       => $values['nama_proyek'],
                    'status'     => 'ST002',
                    'divisi'     => $values['divisi_id'],
                    'pic'        => $values['pic_peminta_id'],
                    'deadline'   => $values['deadline'],
                    'pubdate'    => $values['publish_date'] !== '' ? $values['publish_date'] : null,
                    'pubtime'    => $values['publish_time'] !== '' ? $values['publish_time'] : null,
                    'jenis'      => $primaryJenis['jenis_content_id'],
                    'ket'        => $values['keterangan'] !== '' ? $values['keterangan'] : null,
                    'created_by' => $user['user_id'],
                ]
            );
            foreach ($values['jenis_content_ids'] as $jenisId) {
                q(
                    'INSERT INTO proyek_jenis (project_id, jenis_content_id) VALUES (:pid, :jenis) ON CONFLICT DO NOTHING',
                    ['pid' => $projectId, 'jenis' => $jenisId]
                );
            }
            foreach ($values['platforms'] as $smId) {
                q(
                    'INSERT INTO proyek_platform (project_id, social_media_id) VALUES (:pid, :sm) ON CONFLICT DO NOTHING',
                    ['pid' => $projectId, 'sm' => $smId]
                );
            }
            $pdo->commit();
            flash('success', 'COPM ' . $nomor . ' berhasil diajukan dengan status Pending.');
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
    <p class="muted small mt0">Nomor project dan tanggal pengajuan dibuat otomatis. Subdivisi mengikuti jenis konten yang dipilih (boleh lebih dari satu); status awal Pending sampai di-accept admin.</p>
    <?php require __DIR__ . '/../../includes/copm_form.php'; ?>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
