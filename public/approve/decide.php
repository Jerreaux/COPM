<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role(['peminta', 'admin']);
$submisiId = (int) ($_GET['submisi'] ?? 0);
if ($submisiId <= 0) {
    not_found('Submisi tidak ditemukan.');
}

$submisi = q(
    "SELECT s.*, u.nama AS submitter,
            p.nomor_proyek, p.nama_proyek, p.status_id, p.pic_divisi_peminta_id AS pic_peminta_id, p.deadline,
            d.nama_divisi,
            COALESCE((SELECT string_agg(sd2.nama_subdivisi, ', ' ORDER BY sd2.nama_subdivisi)
                        FROM proyek_jenis pj
                        JOIN jenis_content jc2 ON jc2.jenis_content_id = pj.jenis_content_id
                        JOIN subdivisi sd2 ON sd2.subdivisi_id = jc2.subdivisi_id
                       WHERE pj.project_id = p.project_id), sd.nama_subdivisi) AS nama_subdivisi
       FROM submisi s
       JOIN proyek p ON p.project_id = s.project_id
       JOIN ONLY users u ON u.user_id = s.submitted_by
       JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
       JOIN subdivisi sd ON sd.subdivisi_id = p.subdivisi_id
      WHERE s.submisi_id = :id",
    ['id' => $submisiId]
)->fetch();
if (!$submisi) {
    not_found('Submisi tidak ditemukan.');
}
$project = find_project($submisi['project_id']);
if (!can_approve_copm($user, $project)) {
    forbidden('Anda bukan approver untuk COPM ini.');
}

$latestVersion = (int) q(
    'SELECT MAX(versi) FROM submisi WHERE project_id = :pid',
    ['pid' => $project['project_id']]
)->fetchColumn();

// Approval dua tahap: tahap 1 admin, tahap 2 PIC peminta. Bila PIC peminta-nya
// admin/tanpa akun peminta, keputusan admin langsung final (1 tahap).
$needsPic = needs_pic_approval($project);
$adminApproved = $submisi['admin_decided_at'] !== null;
$isForwardStage = $user['role'] === 'admin' && $needsPic && !$adminApproved;

$blocked = null;
if ($project['status_id'] !== 'ST003') {
    $blocked = 'COPM tidak berada pada status In progress.';
} elseif ((int) $submisi['versi'] !== $latestVersion) {
    $blocked = 'Submisi ini bukan versi terbaru.';
} elseif ($submisi['keputusan'] !== null) {
    $blocked = 'Submisi ini sudah diputuskan.';
} elseif ($user['role'] === 'admin' && $needsPic && $adminApproved) {
    $blocked = 'Tahap 1 (admin) sudah disetujui. Menunggu keputusan PIC peminta.';
} elseif ($user['role'] === 'peminta' && $needsPic && !$adminApproved) {
    $blocked = 'Menunggu persetujuan admin (tahap 1) sebelum PIC peminta memutuskan.';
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
        $errors[] = 'Catatan wajib diisi saat meminta revisi.';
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
            if (!$lock || $lock['status_id'] !== 'ST003') {
                throw new RuntimeException('Status COPM sudah berubah. Muat ulang halaman.');
            }
            $pending = q(
                'SELECT admin_decided_at FROM submisi
                  WHERE submisi_id = :sid AND keputusan IS NULL FOR UPDATE',
                ['sid' => $submisiId]
            )->fetch();
            if (!$pending) {
                throw new RuntimeException('Submisi ini sudah diputuskan.');
            }
            if ($user['role'] === 'admin' && $needsPic && $decision === 'approved' && $pending['admin_decided_at'] === null) {
                // Tahap 1: admin menyetujui, submisi diteruskan ke PIC peminta.
                q(
                    'UPDATE submisi SET admin_id = :uid, admin_decided_at = NOW() WHERE submisi_id = :sid',
                    ['uid' => $user['user_id'], 'sid' => $submisiId]
                );
                $pdo->commit();
                flash('success', 'Disetujui tahap 1 (admin). Menunggu keputusan PIC peminta.');
                redirect('/approve/index.php');
            }
            if ($user['role'] === 'peminta' && $needsPic && $pending['admin_decided_at'] === null) {
                throw new RuntimeException('Menunggu persetujuan admin (tahap 1).');
            }
            if ($user['role'] === 'admin' && $needsPic && $pending['admin_decided_at'] !== null) {
                throw new RuntimeException('Tahap admin sudah selesai; menunggu keputusan PIC peminta.');
            }

            q(
                "UPDATE submisi
                    SET keputusan = :keputusan, catatan = :catatan,
                        approver_id = :uid, decided_at = NOW()
                  WHERE submisi_id = :sid",
                [
                    'keputusan' => $decision,
                    'catatan'   => $note !== '' ? $note : null,
                    'uid'       => $user['user_id'],
                    'sid'       => $submisiId,
                ]
            );

            if ($decision === 'rejected') {
                // Ronde baru: semua unit mengerjakan dan submit ulang dari urutan pertama.
                q('DELETE FROM submisi_unit WHERE project_id = :id', ['id' => $project['project_id']]);
                q("UPDATE proyek SET status_id = 'ST005' WHERE project_id = :id", ['id' => $project['project_id']]);
                $pdo->commit();
                flash('success', 'COPM dikembalikan ke anggota untuk revisi.');
            } else {
                q(
                    "UPDATE proyek SET status_id = 'ST001', drive_hasil_copm = :hasil WHERE project_id = :id",
                    ['hasil' => $submisi['hasil_link'], 'id' => $project['project_id']]
                );
                $pdo->commit();
                flash('success', 'COPM diterima dan masuk Archive.');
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
        <div class="muted small"><?= e($project['nomor_proyek']) ?> · versi <?= (int) $submisi['versi'] ?></div>
        <h2 style="margin:4px 0 14px"><?= e($project['nama_proyek']) ?></h2>
        <ul class="meta">
            <li><span class="k">Divisi peminta</span><span class="v"><?= e($project['nama_divisi']) ?></span></li>
            <li><span class="k">Subdivisi</span><span class="v"><?= e($project['nama_subdivisi']) ?></span></li>
            <li><span class="k">Deadline</span><span class="v"><?= e($project['deadline'] ?? '—') ?></span></li>
            <li><span class="k">Submit oleh</span><span class="v"><?= e($submisi['submitter']) ?></span></li>
            <li><span class="k">Waktu submit</span><span class="v"><?= e($submisi['submitted_at']) ?></span></li>
            <li><span class="k">Tahap approval</span><span class="v"><?= $needsPic
                ? ($adminApproved ? 'Tahap 2 dari 2 — PIC peminta' : 'Tahap 1 dari 2 — admin')
                : '1 tahap — admin' ?></span></li>
        </ul>
        <p style="margin-top:16px">Link hasil:
            <a href="<?= e($submisi['hasil_link']) ?>" target="_blank" rel="noopener"><?= e($submisi['hasil_link']) ?></a>
        </p>
        <p><a class="btn small secondary" href="/request/show.php?id=<?= e($project['project_id']) ?>">Lihat detail COPM</a></p>

        <?php if ($project['status_id'] === 'ST005'): ?>
            <div class="alert info">COPM pernah dikembalikan untuk revisi. Submisi ini adalah versi revisi.</div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2 class="mt0">Keputusan Anda</h2>
        <p class="muted small"><?= $isForwardStage
            ? 'Terima berarti submisi diteruskan ke PIC peminta untuk keputusan akhir. Revisi mengembalikan COPM ke anggota, dan semua unit submit ulang dari urutan pertama.'
            : 'Terima berarti proyek Done. Revisi mengembalikan COPM ke anggota, dan semua unit submit ulang dari urutan pertama.' ?></p>
        <?php if ($blocked): ?>
            <div class="alert info"><?= e($blocked) ?></div>
        <?php endif; ?>
        <form method="post" action="/approve/decide.php?submisi=<?= (int) $submisiId ?>" class="stack">
            <?= csrf_field() ?>
            <div class="field">
                <label for="note">Catatan</label>
                <textarea id="note" name="note" maxlength="2000" placeholder="Wajib diisi jika meminta revisi"><?= e($note) ?></textarea>
            </div>
            <div class="form-actions" style="margin-top:0">
                <button type="submit" name="decision" value="approved" class="btn" <?= $blocked ? 'disabled' : '' ?>><?= $isForwardStage ? 'Setujui &amp; teruskan' : 'Terima' ?></button>
                <button type="submit" name="decision" value="rejected" class="btn danger" <?= $blocked ? 'disabled' : '' ?>>Revisi</button>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
