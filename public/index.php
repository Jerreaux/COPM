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
    "SELECT p.*, st.nama_status, d.nama_divisi, ku.nama AS pic_kreatif,
              p.pic_divisi_peminta_id AS pic_peminta_id, p.pic_kreatif_id
       FROM proyek p
       JOIN status_proyek st ON st.status_id = p.status_id
       JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
       LEFT JOIN users ku ON ku.user_id = p.pic_kreatif_id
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
if (in_array($user['role'], ['peminta', 'admin'], true)) {
    $scope = '';
    $approvalParams = [];
    if ($user['role'] === 'peminta') {
        // Tahap 2: hanya submisi yang sudah disetujui admin.
        $scope = 'AND p.pic_divisi_peminta_id = :pp AND l.admin_decided_at IS NOT NULL';
        $approvalParams['pp'] = $user['pic_peminta_id'];
    } else {
        // Tahap 1: menunggu keputusan admin.
        $scope = 'AND l.admin_decided_at IS NULL';
    }
    $pendingApprovals = (int) q(
        "SELECT COUNT(*)
           FROM proyek p
           JOIN LATERAL (
                SELECT submisi_id, keputusan, admin_decided_at FROM submisi s
                 WHERE s.project_id = p.project_id ORDER BY s.versi DESC LIMIT 1
           ) l ON TRUE
          WHERE p.status_id = 'ST003' AND l.keputusan IS NULL $scope",
        $approvalParams
    )->fetchColumn();
}

$pageTitle = 'Home';
require __DIR__ . '/../includes/header.php';
?>
<?php
$tone = [
    'ST001' => 'tone-done',
    'ST002' => 'tone-idle',
    'ST003' => 'tone-progress',
    'ST004' => 'tone-skipped',
    'ST005' => 'tone-rejected',
    'ST006' => 'tone-review',
];
?>
<section class="card">
    <div class="board-head">
        <div>
            <h2>Papan status</h2>
            <p class="muted small">Sebaran COPM yang terlihat untuk Anda saat ini.</p>
        </div>
        <div class="board-total">
            <span class="num"><?= (int) $total ?></span>
            <span class="cap">COPM</span>
        </div>
    </div>
    <div class="dist" role="img" aria-label="Sebaran <?= (int) $total ?> COPM per status">
        <?php if ($total === 0): ?>
            <span class="dist-empty"></span>
        <?php else: ?>
            <?php foreach ($statusRows as $row): ?>
                <?php if ((int) $row['total'] > 0): ?>
                    <span class="dist-seg <?= e($tone[$row['status_id']]) ?>" style="flex: <?= (int) $row['total'] ?>" title="<?= e($row['nama_status']) ?>: <?= (int) $row['total'] ?>"></span>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <ul class="legend">
        <?php foreach ($statusRows as $row): ?>
            <li>
                <span class="dot <?= e($tone[$row['status_id']]) ?>"></span>
                <span class="name"><?= e($row['nama_status']) ?></span>
                <span class="count"><?= (int) $row['total'] ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>

<?php if (($user['role'] === 'anggota' && $myTasks > 0) || $pendingApprovals > 0): ?>
    <div class="callouts">
        <?php if ($user['role'] === 'anggota' && $myTasks > 0): ?>
            <a class="callout" href="/assign/index.php">
                <span class="count"><?= $myTasks ?></span>
                <span>
                    <span class="label">Tugas aktif Anda</span><br>
                    <span class="sub">Menunggu dikerjakan atau disubmit</span>
                </span>
                <span class="arrow" aria-hidden="true">→</span>
            </a>
        <?php endif; ?>
        <?php if ($pendingApprovals > 0): ?>
            <a class="callout" href="/approve/index.php">
                <span class="count"><?= $pendingApprovals ?></span>
                <span>
                    <span class="label">Menunggu approval Anda</span><br>
                    <span class="sub">Submisi yang belum diputuskan</span>
                </span>
                <span class="arrow" aria-hidden="true">→</span>
            </a>
        <?php endif; ?>
    </div>
<?php endif; ?>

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
                        <td><?= e($p['nomor_proyek']) ?></td>
                        <td><a href="/request/show.php?id=<?= e($p['project_id']) ?>"><?= e($p['nama_proyek']) ?></a></td>
                        <td><?= e($p['nama_divisi']) ?></td>
                        <td class="nowrap"><?= e($p['deadline'] ?? '—') ?></td>
                        <td><?= status_badge($p['status_id'], $p['nama_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
