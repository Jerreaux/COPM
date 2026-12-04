<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role(['anggota', 'ketua_subdiv']);
$params = [];
$where = [];

if ($user['role'] === 'anggota') {
    if (!$user['pic_kreatif_id']) {
        forbidden('Akun Anda belum terhubung ke PIC kreatif, hubungi pengelola.');
    }
    $where[] = 'pu.pic_kreatif_id = :pic';
    $params['pic'] = $user['pic_kreatif_id'];
} else {
    $where[] = 'p.subdivisi_id = :sd';
    $params['sd'] = $user['subdivisi_id'];
}
$where[] = "p.status_id IN ('ST003','ST005','ST006','ST001')";

$tasks = q(
    "SELECT p.project_id, p.nomor_project, p.nama_proyek, p.status_id, st.nama_status,
            p.deadline, d.nama_divisi, pu.unit_id, uk.nama_unit, pu.work_order, pu.pic_kreatif_id,
            pk.nama_pic,
            (SELECT MAX(work_order) FROM proyek_unit x WHERE x.project_id = p.project_id) AS last_order,
            (SELECT COUNT(*) FROM submisi s WHERE s.project_id = p.project_id) AS submission_count
       FROM proyek_unit pu
       JOIN proyek p ON p.project_id = pu.project_id
       JOIN status_proyek st ON st.status_id = p.status_id
       JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
       JOIN unit_khusbang uk ON uk.unit_id = pu.unit_id
       LEFT JOIN pic_kreatif pk ON pk.pic_kreatif_id = pu.pic_kreatif_id
      WHERE " . implode(' AND ', $where) . "
      ORDER BY CASE p.status_id WHEN 'ST003' THEN 0 WHEN 'ST005' THEN 1 WHEN 'ST006' THEN 2 ELSE 3 END,
               p.deadline NULLS LAST, pu.work_order",
    $params
)->fetchAll();

$pageTitle = 'Assign';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card">
    <h2 class="mt0">Tugas Anda</h2>
    <p class="muted small">
        <?php if ($user['role'] === 'anggota'): ?>
            Kerjakan unit sesuai urutan. Unit dengan urutan terakhir yang men-submit link hasil; submit baru setelah ditolak membuat versi baru.
        <?php else: ?>
            Daftar unit pada sub divisi Anda beserta PIC-nya.
        <?php endif; ?>
    </p>

    <?php if (!$tasks): ?>
        <p class="muted">Belum ada tugas yang diberikan kepada Anda.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>Nomor</th>
                    <th>Proyek</th>
                    <th>Unit</th>
                    <th class="num">Urutan</th>
                    <th>PIC unit</th>
                    <th>Deadline</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($tasks as $t): ?>
                    <?php
                    $isMine = $user['pic_kreatif_id'] && $t['pic_kreatif_id'] === $user['pic_kreatif_id'];
                    $isLast = (int) $t['work_order'] === (int) $t['last_order'];
                    $canSubmit = $isMine && $isLast && in_array($t['status_id'], ['ST003', 'ST005'], true);
                    ?>
                    <tr>
                        <td><?= e($t['nomor_project']) ?></td>
                        <td><a href="/request/show.php?id=<?= e($t['project_id']) ?>"><?= e($t['nama_proyek']) ?></a>
                            <div class="muted small"><?= e($t['nama_divisi']) ?></div>
                        </td>
                        <td><?= e($t['nama_unit']) ?></td>
                        <td class="num"><?= e($t['work_order'] ?? '—') ?></td>
                        <td><?= e($t['nama_pic'] ?? '—') ?></td>
                        <td class="nowrap"><?= e($t['deadline'] ?? '—') ?></td>
                        <td><?= status_badge($t['status_id'], $t['nama_status']) ?></td>
                        <td class="actions">
                            <?php if ($canSubmit): ?>
                                <a class="btn small" href="/assign/submit.php?id=<?= e($t['project_id']) ?>">
                                    <?= $t['submission_count'] > 0 ? 'Submit revisi' : 'Submit hasil' ?>
                                </a>
                            <?php elseif ($isMine && $isLast && $t['status_id'] === 'ST006'): ?>
                                <span class="muted small">Menunggu approval</span>
                            <?php elseif ($isMine && !$isLast): ?>
                                <span class="muted small">Bukan unit terakhir</span>
                            <?php else: ?>
                                <span class="muted small">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
