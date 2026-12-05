<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role(['anggota', 'admin']);
$project = find_project(trim((string) ($_GET['id'] ?? '')));
if ($project === null) {
    not_found('COPM tidak ditemukan.');
}
if (!can_view_project($user, $project)) {
    forbidden();
}
if (!in_array($project['status_id'], ACTIVE_STATUS_IDS, true)) {
    forbidden('Status COPM saat ini tidak memungkinkan submit baru.');
}

$projectId = $project['project_id'];
$unit = project_unit_for_pic($projectId, $user['pic_kreatif_id'] ?? null);
if ($unit === null) {
    forbidden('Hanya PIC unit pada COPM ini yang dapat men-submit hasil.');
}

$unitSubmissions = project_unit_submissions($projectId);
$isLastUnit = (int) $unit['work_order'] === (int) $unit['last_order'];
$pendingPrevious = pending_previous_units($projectId, (int) $unit['work_order']);

if (isset($unitSubmissions[$unit['unit_id']])) {
    forbidden('Unit ' . $unit['nama_unit'] . ' sudah submit untuk ronde ini.');
}
if ($pendingPrevious) {
    forbidden('Unit sebelumnya belum submit: ' . implode(', ', array_column($pendingPrevious, 'nama_unit')) . '.');
}

$submissions = project_submissions($projectId);
$latest = $submissions[0] ?? null;
if ($latest && $latest['keputusan'] === null) {
    forbidden('Submisi terbaru masih menunggu approval.');
}

$errors = [];
$driveLink = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    $driveLink = trim((string) ($_POST['drive_link'] ?? ''));
    if ($driveLink === '') {
        $errors[] = 'Link hasil wajib diisi.';
    } elseif (!is_url($driveLink)) {
        $errors[] = 'Link hasil harus berupa URL yang valid.';
    } elseif (mb_strlen($driveLink) > 250) {
        $errors[] = 'Link hasil maksimal 250 karakter.';
    }

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $lock = q(
                'SELECT status_id FROM proyek WHERE project_id = :id FOR UPDATE',
                ['id' => $projectId]
            )->fetch();
            if (!$lock || !in_array($lock['status_id'], ACTIVE_STATUS_IDS, true)) {
                throw new RuntimeException('Status COPM sudah berubah. Muat ulang halaman.');
            }

            $ownSubmit = q(
                'SELECT 1 FROM submisi_unit WHERE project_id = :pid AND unit_id = :unit',
                ['pid' => $projectId, 'unit' => $unit['unit_id']]
            )->fetchColumn();
            if ($ownSubmit) {
                throw new RuntimeException('Unit ini sudah submit. Muat ulang halaman.');
            }
            $stillPending = (int) q(
                'SELECT COUNT(*)
                   FROM proyek_unit pu
                   LEFT JOIN submisi_unit su ON su.project_id = pu.project_id AND su.unit_id = pu.unit_id
                  WHERE pu.project_id = :pid AND pu.work_order < :wo AND su.submisi_unit_id IS NULL',
                ['pid' => $projectId, 'wo' => (int) $unit['work_order']]
            )->fetchColumn();
            if ($stillPending > 0) {
                throw new RuntimeException('Unit sebelumnya belum submit. Muat ulang halaman.');
            }

            q(
                'INSERT INTO submisi_unit (project_id, unit_id, work_order, drive_link, submitted_by)
                 VALUES (:pid, :unit, :wo, :link, :by)',
                [
                    'pid'   => $projectId,
                    'unit'  => $unit['unit_id'],
                    'wo'    => (int) $unit['work_order'],
                    'link'  => $driveLink,
                    'by'    => $user['user_id'],
                ]
            );

            // Hanya submit unit terakhir yang masuk ke Approve.
            if ($isLastUnit) {
                $pending = (int) q(
                    'SELECT COUNT(*) FROM submisi WHERE project_id = :id AND keputusan IS NULL',
                    ['id' => $projectId]
                )->fetchColumn();
                if ($pending > 0) {
                    throw new RuntimeException('Masih ada submisi yang menunggu approval.');
                }
                $version = (int) q(
                    'SELECT COALESCE(MAX(versi), 0) + 1 FROM submisi WHERE project_id = :id',
                    ['id' => $projectId]
                )->fetchColumn();

                q(
                    'INSERT INTO submisi (project_id, versi, drive_link, submitted_by)
                     VALUES (:pid, :versi, :link, :by)',
                    ['pid' => $projectId, 'versi' => $version, 'link' => $driveLink, 'by' => $user['user_id']]
                );
            }

            q(
                "UPDATE proyek SET status_id = 'ST003' WHERE project_id = :id",
                ['id' => $projectId]
            );
            $pdo->commit();

            if ($isLastUnit) {
                flash('success', 'Hasil unit terakhir di-submit dan menunggu approval peminta.');
            } else {
                flash('success', 'Hasil unit ' . $unit['nama_unit'] . ' di-submit. Unit berikutnya bisa melihat hasilnya.');
            }
            redirect('/assign/index.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[COPM] Gagal submit hasil unit: ' . $e->getMessage());
            $errors[] = $e instanceof RuntimeException ? $e->getMessage() : 'Submit gagal. Silakan coba lagi.';
        }
    }
}

$lastKeputusan = $latest['keputusan'] ?? null;

$pageTitle = 'Submit hasil';
require __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="alert error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="card" style="max-width:720px">
    <div class="muted small"><?= e($project['nomor_project']) ?> · <?= e($project['nama_proyek']) ?></div>
    <h2 style="margin:6px 0 12px">Submit hasil unit <?= e($unit['nama_unit']) ?></h2>
    <p class="muted small mt0">
        Unit ini urutan <strong><?= (int) $unit['work_order'] ?></strong>.
        <?php if ($isLastUnit): ?>
            Ini unit terakhir — hasilnya akan masuk ke Approve admin/peminta.
        <?php else: ?>
            Setelah submit, hasil ini bisa dilihat PIC unit berikutnya. Approve admin baru berjalan setelah unit terakhir submit.
        <?php endif; ?>
    </p>
    <?php if ($lastKeputusan === 'rejected'): ?>
        <div class="alert info">COPM ini dikembalikan untuk revisi. Semua unit mengerjakan ulang, mulai dari unit urutan pertama.</div>
    <?php endif; ?>

    <form method="post" action="/assign/submit.php?id=<?= e($projectId) ?>" class="stack">
        <?= csrf_field() ?>
        <div class="field">
            <label for="drive_link">Link Drive hasil unit ini <span class="req">*</span></label>
            <input type="url" id="drive_link" name="drive_link" required maxlength="250" placeholder="https://drive.google.com/..." value="<?= e($driveLink) ?>">
            <span class="hint">File tidak diunggah ke server, cukup tautan Drive.</span>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn">Submit</button>
            <a class="btn secondary" href="/assign/index.php">Batal</a>
        </div>
    </form>
</div>

<?php if ($unitSubmissions): ?>
    <div class="card" style="max-width:720px">
        <h2 class="mt0">Hasil unit sebelumnya</h2>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th class="num">Urutan</th><th>Unit</th><th>Hasil</th></tr></thead>
                <tbody>
                <?php foreach ($unitSubmissions as $sub): ?>
                    <tr>
                        <td class="num"><?= (int) $sub['work_order'] ?></td>
                        <td><?= e($sub['nama_unit']) ?></td>
                        <td>
                            <a href="<?= e($sub['drive_link']) ?>" target="_blank" rel="noopener">Buka hasil</a>
                            <div class="muted small"><?= e($sub['submitter']) ?> · <?= e($sub['submitted_at']) ?></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
