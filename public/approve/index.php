<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role(['ketua_subdiv', 'ketua_kreatif', 'divisi_peminta', 'wakorum', 'korum']);
$step = (int) array_search($user['role'], STEP_ROLES, true);

$scope = '';
$params = ['s1' => $step, 's4' => $step - 1];
if ($user['role'] === 'ketua_subdiv') {
    $scope = 'AND p.subdivisi_id = :sd';
    $params['sd'] = $user['subdivisi_id'];
} elseif ($user['role'] === 'divisi_peminta') {
    $scope = 'AND p.divisi_id = :div';
    $params['div'] = $user['divisi_id'];
}

$queue = q(
    "SELECT p.project_id, p.nomor_project, p.nama_proyek, p.deadline, p.divisi_id, p.subdivisi_id,
            d.nama_divisi, sd.nama_subdivisi, l.submisi_id, l.versi, l.drive_link, l.submitted_at,
            u.nama AS submitter,
            (SELECT COUNT(*) FROM approval ax WHERE ax.submisi_id = l.submisi_id) AS approvals_done
       FROM proyek p
       JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
       LEFT JOIN subdivisi sd ON sd.subdivisi_id = p.subdivisi_id
       JOIN LATERAL (
            SELECT * FROM submisi s WHERE s.project_id = p.project_id ORDER BY s.versi DESC LIMIT 1
       ) l ON TRUE
       JOIN users u ON u.user_id = l.submitted_by
      WHERE p.status_id = 'ST006'
        $scope
        AND (SELECT COUNT(*) FROM approval a2 WHERE a2.submisi_id = l.submisi_id AND a2.decision = 'approved') = :s4
        AND NOT EXISTS (SELECT 1 FROM approval a3 WHERE a3.submisi_id = l.submisi_id AND a3.step = :s1)
      ORDER BY l.submitted_at ASC",
    $params
)->fetchAll();

$history = q(
    "SELECT a.*, u.nama AS approver, s.submisi_id, s.project_id
       FROM approval a
       JOIN users u ON u.user_id = a.approver_id
       JOIN submisi s ON s.submisi_id = a.submisi_id
      ORDER BY a.decided_at DESC
      LIMIT 10"
)->fetchAll();

$pageTitle = 'Approve · Tahap ' . $step;
require __DIR__ . '/../../includes/header.php';
?>
<div class="card">
    <h2 class="mt0">Menunggu persetujuan Anda</h2>
    <p class="muted small">Anda adalah approver tahap <?= $step ?> (<?= e(STEP_LABELS[$step]) ?>). Approval berjalan berurutan; jika ditolak, revisi harus melewati seluruh tahap dari awal.</p>

    <?php if (!$queue): ?>
        <p class="muted">Tidak ada submisi yang menunggu persetujuan Anda.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>Nomor</th>
                    <th>Proyek</th>
                    <th>Divisi peminta</th>
                    <th class="num">Versi</th>
                    <th>Submit oleh</th>
                    <th>Deadline</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($queue as $row): ?>
                    <tr>
                        <td><?= e($row['nomor_project']) ?></td>
                        <td>
                            <a href="/request/show.php?id=<?= e($row['project_id']) ?>"><?= e($row['nama_proyek']) ?></a>
                            <div class="muted small"><?= e($row['nama_subdivisi'] ?? '—') ?></div>
                        </td>
                        <td><?= e($row['nama_divisi']) ?></td>
                        <td class="num"><?= (int) $row['versi'] ?></td>
                        <td><?= e($row['submitter']) ?><div class="muted small"><?= e($row['submitted_at']) ?></div></td>
                        <td class="nowrap"><?= e($row['deadline'] ?? '—') ?></td>
                        <td><a class="btn small" href="/approve/decide.php?submisi=<?= (int) $row['submisi_id'] ?>">Tinjau</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if ($history): ?>
    <div class="card">
        <h2>Keputusan terakhir</h2>
        <ul class="timeline">
            <?php foreach ($history as $h): ?>
                <li>
                    <span class="stepnum"><?= (int) $h['step'] ?></span>
                    <div>
                        <strong><?= e($h['approver']) ?></strong>
                        <?= $h['decision'] === 'approved' ? '<span class="badge done">Disetujui</span>' : '<span class="badge rejected">Ditolak</span>' ?>
                        <a class="small" href="/request/show.php?id=<?= e($h['project_id']) ?>">lihat COPM</a>
                        <div class="muted small"><?= e($h['decided_at']) ?><?= $h['note'] ? ' · ' . e($h['note']) : '' ?></div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
