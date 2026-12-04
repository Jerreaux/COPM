<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role(['ketua_subdiv', 'ketua_kreatif', 'divisi_peminta', 'wakorum', 'korum']);
$submisiId = (int) ($_GET['submisi'] ?? 0);
if ($submisiId <= 0) {
    not_found('Submisi tidak ditemukan.');
}

$submisi = q(
    'SELECT s.*, u.nama AS submitter,
            p.nomor_project, p.nama_proyek, p.status_id, p.divisi_id, p.subdivisi_id, p.deadline,
            d.nama_divisi, sd.nama_subdivisi
       FROM submisi s
       JOIN proyek p ON p.project_id = s.project_id
       JOIN users u ON u.user_id = s.submitted_by
       JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
       LEFT JOIN subdivisi sd ON sd.subdivisi_id = p.subdivisi_id
      WHERE s.submisi_id = :id',
    ['id' => $submisiId]
)->fetch();
if (!$submisi) {
    not_found('Submisi tidak ditemukan.');
}
$project = find_project($submisi['project_id']);
$step = approval_step_for_user($user, $project);
if ($step === null) {
    forbidden('Anda bukan approver untuk COPM ini.');
}

$latestVersion = (int) q(
    'SELECT MAX(versi) FROM submisi WHERE project_id = :pid',
    ['pid' => $project['project_id']]
)->fetchColumn();
$approvals = q(
    'SELECT a.*, u.nama AS approver FROM approval a JOIN users u ON u.user_id = a.approver_id
      WHERE a.submisi_id = :sid ORDER BY a.step',
    ['sid' => $submisiId]
)->fetchAll();
$approvedCount = count(array_filter($approvals, static fn ($a) => $a['decision'] === 'approved'));
$alreadyDecided = false;
foreach ($approvals as $a) {
    if ((int) $a['step'] === $step) {
        $alreadyDecided = true;
    }
}

$blocked = null;
if ($project['status_id'] !== 'ST006') {
    $blocked = 'COPM tidak berada pada status In review.';
} elseif ((int) $submisi['versi'] !== $latestVersion) {
    $blocked = 'Submisi ini bukan versi terbaru.';
} elseif ($alreadyDecided) {
    $blocked = 'Anda sudah memberi keputusan pada tahap ini.';
} elseif ($approvedCount !== $step - 1) {
    $blocked = 'Tahap sebelumnya belum disetujui.';
}

$errors = $blocked ? [$blocked] : [];
$note = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    $decision = (string) ($_POST['decision'] ?? '');
    $note = trim((string) ($_POST['note'] ?? ''));

    if (!in_array($decision, ['approved', 'rejected'], true)) {
        $errors[] = 'Keputusan tidak valid.';
    }
    if ($decision === 'rejected' && $note === '') {
        $errors[] = 'Catatan wajib diisi saat menolak.';
    }
    if (mb_strlen($note) > 2000) {
        $errors[] = 'Catatan maksimal 2000 karakter.';
    }

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $lock = q(
                'SELECT status_id FROM proyek WHERE project_id = :id FOR UPDATE',
                ['id' => $project['project_id']]
            )->fetch();
            if (!$lock || $lock['status_id'] !== 'ST006') {
                throw new RuntimeException('Status COPM sudah berubah. Muat ulang halaman.');
            }
            $existing = q(
                'SELECT 1 FROM approval WHERE submisi_id = :sid AND step = :step',
                ['sid' => $submisiId, 'step' => $step]
            )->fetchColumn();
            if ($existing) {
                throw new RuntimeException('Tahap ini sudah diputuskan.');
            }
            $done = (int) q(
                "SELECT COUNT(*) FROM approval WHERE submisi_id = :sid AND decision = 'approved'",
                ['sid' => $submisiId]
            )->fetchColumn();
            if ($done !== $step - 1) {
                throw new RuntimeException('Tahap sebelumnya belum disetujui.');
            }

            q(
                'INSERT INTO approval (submisi_id, step, approver_id, decision, note)
                 VALUES (:sid, :step, :uid, :decision, :note)',
                [
                    'sid' => $submisiId,
                    'step' => $step,
                    'uid' => $user['user_id'],
                    'decision' => $decision,
                    'note' => $note !== '' ? $note : null,
                ]
            );

            if ($decision === 'rejected') {
                q("UPDATE proyek SET status_id = 'ST005' WHERE project_id = :id", ['id' => $project['project_id']]);
                $pdo->commit();
                flash('success', 'COPM ditolak dan dikembalikan untuk revisi.');
            } elseif ($step === 5) {
                q(
                    "UPDATE proyek SET status_id = 'ST001', drive_hasil_copm = :hasil WHERE project_id = :id",
                    ['hasil' => $submisi['drive_link'], 'id' => $project['project_id']]
                );
                $pdo->commit();
                flash('success', 'COPM disetujui penuh dan masuk Archive.');
            } else {
                $pdo->commit();
                flash('success', 'Tahap ' . $step . ' disetujui, diteruskan ke tahap ' . ($step + 1) . '.');
            }
            redirect('/approve/index.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[COPM] Gagal menyimpan approval: ' . $e->getMessage());
            $errors[] = $e instanceof RuntimeException ? $e->getMessage() : 'Keputusan gagal disimpan. Silakan coba lagi.';
        }
    }
}

$pageTitle = 'Tinjau submisi';
require __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="alert error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="split">
    <div class="card">
        <div class="muted small"><?= e($project['nomor_project']) ?> · versi <?= (int) $submisi['versi'] ?></div>
        <h2 style="margin:4px 0 14px"><?= e($project['nama_proyek']) ?></h2>
        <ul class="meta">
            <li><span class="k">Divisi peminta</span><span class="v"><?= e($project['nama_divisi']) ?></span></li>
            <li><span class="k">Sub divisi</span><span class="v"><?= e($project['nama_subdivisi'] ?? '—') ?></span></li>
            <li><span class="k">Deadline</span><span class="v"><?= e($project['deadline'] ?? '—') ?></span></li>
            <li><span class="k">Submit oleh</span><span class="v"><?= e($submisi['submitter']) ?></span></li>
            <li><span class="k">Waktu submit</span><span class="v"><?= e($submisi['submitted_at']) ?></span></li>
        </ul>
        <p style="margin-top:16px">Link hasil:
            <a href="<?= e($submisi['drive_link']) ?>" target="_blank" rel="noopener"><?= e($submisi['drive_link']) ?></a>
        </p>
        <p><a class="btn small secondary" href="/request/show.php?id=<?= e($project['project_id']) ?>">Lihat detail COPM</a></p>

        <h3>Riwayat tahap</h3>
        <ul class="timeline">
            <?php for ($i = 1; $i <= 5; $i++): ?>
                <?php
                $found = null;
                foreach ($approvals as $a) {
                    if ((int) $a['step'] === $i) {
                        $found = $a;
                        break;
                    }
                }
                ?>
                <li>
                    <span class="stepnum"><?= $i ?></span>
                    <div>
                        <strong><?= e(STEP_LABELS[$i]) ?></strong>
                        <?php if ($found): ?>
                            <?= $found['decision'] === 'approved' ? '<span class="badge done">Disetujui</span>' : '<span class="badge rejected">Ditolak</span>' ?>
                            <div class="muted small"><?= e($found['approver']) ?> · <?= e($found['decided_at']) ?></div>
                            <?php if ($found['note']): ?><div class="small">Catatan: <?= e($found['note']) ?></div><?php endif; ?>
                        <?php else: ?>
                            <span class="muted">— menunggu</span>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endfor; ?>
        </ul>
    </div>

    <div class="card">
        <h2 class="mt0">Keputusan Anda · tahap <?= $step ?></h2>
        <p class="muted small"><?= e(STEP_LABELS[$step]) ?></p>
        <?php if ($blocked): ?>
            <div class="alert info"><?= e($blocked) ?></div>
        <?php endif; ?>
        <form method="post" action="/approve/decide.php?submisi=<?= (int) $submisiId ?>" class="stack">
            <?= csrf_field() ?>
            <div class="field">
                <label for="note">Catatan</label>
                <textarea id="note" name="note" maxlength="2000" placeholder="Wajib diisi jika menolak"><?= e($note) ?></textarea>
            </div>
            <div class="form-actions" style="margin-top:0">
                <button type="submit" name="decision" value="approved" class="btn" <?= $blocked ? 'disabled' : '' ?>>Setujui</button>
                <button type="submit" name="decision" value="rejected" class="btn danger" <?= $blocked ? 'disabled' : '' ?>>Tolak</button>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
