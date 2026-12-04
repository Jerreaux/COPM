<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

$user = require_login();
[$where, $params] = visibility_sql($user);

$statusRows = q(
    "SELECT st.status_id, st.nama_status, COUNT(p.project_id) AS total
       FROM status_proyek st
       LEFT JOIN proyek p ON p.status_id = st.status_id AND ($where)
      GROUP BY st.status_id, st.nama_status
      ORDER BY st.status_id",
    $params
)->fetchAll();
$total = array_sum(array_map(static fn ($r) => (int) $r['total'], $statusRows));

$recent = q(
    "SELECT p.*, st.nama_status, d.nama_divisi, pk.nama_pic AS pic_kreatif
       FROM proyek p
       JOIN status_proyek st ON st.status_id = p.status_id
       JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
       LEFT JOIN pic_kreatif pk ON pk.pic_kreatif_id = p.pic_kreatif_id
      WHERE $where
      ORDER BY p.tanggal_pengajuan DESC, p.project_id DESC
      LIMIT 8",
    $params
)->fetchAll();

$myTasks = 0;
if ($user['role'] === 'anggota' && $user['pic_kreatif_id']) {
    $myTasks = (int) q(
        "SELECT COUNT(*) FROM proyek_unit pu
           JOIN proyek p ON p.project_id = pu.project_id
          WHERE pu.pic_kreatif_id = :pic AND p.status_id IN ('ST003','ST005')",
        ['pic' => $user['pic_kreatif_id']]
    )->fetchColumn();
}

$pendingApprovals = 0;
if (in_array($user['role'], STEP_ROLES, true)) {
    $myStep = (int) array_search($user['role'], STEP_ROLES, true);
    $pendingApprovals = (int) q(
        "SELECT COUNT(*) FROM (
            SELECT p.project_id,
                   (SELECT s.submisi_id FROM submisi s WHERE s.project_id = p.project_id ORDER BY s.versi DESC LIMIT 1) AS sid
              FROM proyek p WHERE p.status_id = 'ST006'
         ) t
         WHERE t.sid IS NOT NULL
           AND NOT EXISTS (SELECT 1 FROM approval a WHERE a.submisi_id = t.sid AND a.step = :step_a)
           AND (SELECT COUNT(*) FROM approval a2 WHERE a2.submisi_id = t.sid AND a2.decision = 'approved') = :step_b - 1",
        ['step_a' => $myStep, 'step_b' => $myStep]
    )->fetchColumn();
}

$pageTitle = 'Home';
require __DIR__ . '/../includes/header.php';
?>
<div class="grid grid-4">
    <div class="stat">
        <div class="num"><?= (int) $total ?></div>
        <div class="label">COPM terlihat untuk Anda</div>
        <div class="hint"><?= e(role_label($user['role'])) ?></div>
    </div>
    <?php foreach ($statusRows as $row): ?>
        <div class="stat">
            <div class="num"><?= (int) $row['total'] ?></div>
            <div class="label"><?= e($row['nama_status']) ?></div>
        </div>
    <?php endforeach; ?>
    <?php if ($user['role'] === 'anggota'): ?>
        <div class="stat">
            <div class="num"><?= $myTasks ?></div>
            <div class="label">Tugas aktif Anda</div>
            <div class="hint"><a href="/assign/index.php">Buka Assign</a></div>
        </div>
    <?php endif; ?>
    <?php if ($pendingApprovals > 0): ?>
        <div class="stat">
            <div class="num"><?= $pendingApprovals ?></div>
            <div class="label">Menunggu approval Anda</div>
            <div class="hint"><a href="/approve/index.php">Buka Approve</a></div>
        </div>
    <?php endif; ?>
</div>

<div class="card mt16">
    <h2>COPM terbaru</h2>
    <?php if (!$recent): ?>
        <p class="muted">Belum ada COPM yang bisa Anda lihat.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>Nomor</th>
                    <th>Nama proyek</th>
                    <th>Divisi peminta</th>
                    <th>Deadline</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($recent as $p): ?>
                    <tr>
                        <td><?= e($p['nomor_project']) ?></td>
                        <td><a href="/request/show.php?id=<?= e($p['project_id']) ?>"><?= e($p['nama_proyek']) ?></a></td>
                        <td><?= e($p['nama_divisi']) ?></td>
                        <td><?= e($p['deadline'] ?? '—') ?></td>
                        <td><?= status_badge($p['status_id'], $p['nama_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
