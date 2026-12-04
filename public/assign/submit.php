<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_login();
$project = find_project(trim((string) ($_GET['id'] ?? '')));
if ($project === null) {
    not_found('COPM tidak ditemukan.');
}
if (!in_array($user['role'], ['anggota', 'ketua_subdiv'], true)) {
    forbidden('Hanya anggota atau ketua sub divisi yang dapat men-submit hasil.');
}
if (!can_view_project($user, $project)) {
    forbidden();
}
if (!is_last_unit_pic($user, $project['project_id'])) {
    forbidden('Submit hanya dilakukan PIC unit terakhir.');
}
if (!in_array($project['status_id'], ['ST003', 'ST005'], true)) {
    forbidden('Status COPM saat ini tidak memungkinkan submit baru.');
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
                ['id' => $project['project_id']]
            )->fetch();
            if (!$lock || !in_array($lock['status_id'], ['ST003', 'ST005'], true)) {
                throw new RuntimeException('Status COPM sudah berubah. Muat ulang halaman.');
            }
            $version = (int) q(
                'SELECT COALESCE(MAX(versi), 0) + 1 FROM submisi WHERE project_id = :id',
                ['id' => $project['project_id']]
            )->fetchColumn();

            q(
                'INSERT INTO submisi (project_id, versi, drive_link, submitted_by)
                 VALUES (:pid, :versi, :link, :by)',
                ['pid' => $project['project_id'], 'versi' => $version, 'link' => $driveLink, 'by' => $user['user_id']]
            );
            q(
                "UPDATE proyek SET status_id = 'ST006' WHERE project_id = :id",
                ['id' => $project['project_id']]
            );
            $pdo->commit();
            flash('success', 'Hasil versi ' . $version . ' di-submit dan menunggu approval tahap 1.');
            redirect('/request/show.php?id=' . urlencode($project['project_id']));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[COPM] Gagal submit hasil: ' . $e->getMessage());
            $errors[] = $e instanceof RuntimeException ? $e->getMessage() : 'Submit gagal. Silakan coba lagi.';
        }
    }
}

$submissions = project_submissions($project['project_id']);
$nextVersion = $submissions ? ((int) $submissions[0]['versi'] + 1) : 1;

$pageTitle = 'Submit hasil';
require __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="alert error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="card" style="max-width:640px">
    <div class="muted small"><?= e($project['nomor_project']) ?> · <?= e($project['nama_proyek']) ?></div>
    <h2 style="margin:6px 0 12px">Submit hasil <?= $nextVersion > 1 ? '(versi ' . $nextVersion . ')' : '' ?></h2>
    <?php if ($project['status_id'] === 'ST005'): ?>
        <div class="alert info">COPM ini ditolak. Submit baru akan menjadi versi <?= $nextVersion ?> dan approval dimulai lagi dari tahap 1.</div>
    <?php endif; ?>
    <form method="post" action="/assign/submit.php?id=<?= e($project['project_id']) ?>" class="stack">
        <?= csrf_field() ?>
        <div class="field">
            <label for="drive_link">Link Drive hasil <span class="req">*</span></label>
            <input type="url" id="drive_link" name="drive_link" required maxlength="250" placeholder="https://drive.google.com/..." value="<?= e($driveLink) ?>">
            <span class="hint">File tidak diunggah ke server, cukup tautan Drive.</span>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn">Submit</button>
            <a class="btn secondary" href="/assign/index.php">Batal</a>
        </div>
    </form>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
