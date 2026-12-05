<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role(['anggota', 'admin']);
$tab = (string) ($_GET['tab'] ?? 'aktif');
$tab = $tab === 'historik' ? 'historik' : 'aktif';

$params = [];
$where = [];

if ($user['role'] === 'anggota') {
    if (!$user['pic_kreatif_id']) {
        forbidden('Akun Anda belum terhubung ke PIC kreatif, hubungi admin.');
    }
    $where[] = 'pu.pic_kreatif_id = :pic';
    $params['pic'] = $user['pic_kreatif_id'];
}

$statuses = $tab === 'aktif' ? ACTIVE_STATUS_IDS : HISTORY_STATUS_IDS;
$placeholders = [];
foreach ($statuses as $i => $statusId) {
    $key = 'st' . $i;
    $placeholders[] = ':' . $key;
    $params[$key] = $statusId;
}
$where[] = 'p.status_id IN (' . implode(',', $placeholders) . ')';

$tasks = q(
    "SELECT p.project_id, p.nomor_project, p.nama_proyek, p.status_id, st.nama_status,
            p.deadline, d.nama_divisi, pu.unit_id, uk.nama_unit, pu.work_order, pu.pic_kreatif_id,
            pk.nama_pic,
            (SELECT MAX(work_order) FROM proyek_unit x WHERE x.project_id = p.project_id) AS last_order,
            (SELECT COUNT(*) FROM submisi s WHERE s.project_id = p.project_id) AS submission_count,
            (SELECT COUNT(*) FROM submisi_unit su
              WHERE su.project_id = p.project_id AND su.unit_id = pu.unit_id) AS unit_submitted,
            (SELECT COUNT(*)
               FROM proyek_unit pv
               LEFT JOIN submisi_unit sv ON sv.project_id = pv.project_id AND sv.unit_id = pv.unit_id
              WHERE pv.project_id = p.project_id AND pv.work_order < pu.work_order
                AND sv.submisi_unit_id IS NULL) AS prev_pending,
            ls.keputusan AS last_keputusan, ls.versi AS last_versi
       FROM proyek_unit pu
       JOIN proyek p ON p.project_id = pu.project_id
       JOIN status_proyek st ON st.status_id = p.status_id
       JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
       JOIN unit_khusbang uk ON uk.unit_id = pu.unit_id
       LEFT JOIN pic_kreatif pk ON pk.pic_kreatif_id = pu.pic_kreatif_id
       LEFT JOIN LATERAL (
            SELECT keputusan, versi FROM submisi s
             WHERE s.project_id = p.project_id
             ORDER BY s.versi DESC LIMIT 1
       ) ls ON TRUE
      WHERE " . implode(' AND ', $where) . "
      ORDER BY p.deadline NULLS LAST, pu.work_order",
    $params
)->fetchAll();

$pageTitle = 'Assign';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card">
    <h2 class="mt0">Tugas Anda</h2>
    <p class="muted small">
        <?php if ($user['role'] === 'anggota'): ?>
            Submit unit sesuai urutan. Hasil unit sebelumnya bisa dilihat di halaman detail COPM; submit unit terakhir yang masuk ke Approve. Submit ulang setelah revisi membuat versi baru.
        <?php else: ?>
            Daftar unit pekerjaan seluruh subdivisi. Admin memantau, submit dilakukan PIC tiap unit secara berurutan.
        <?php endif; ?>
    </p>

    <div class="filters" style="margin-bottom:16px">
        <a class="btn small <?= $tab === 'aktif' ? '' : 'secondary' ?>" href="/assign/index.php?tab=aktif">Aktif</a>
        <a class="btn small <?= $tab === 'historik' ? '' : 'secondary' ?>" href="/assign/index.php?tab=historik">Historik</a>
    </div>

    <?php if (!$tasks): ?>
        <p class="muted">
            <?= $tab === 'aktif' ? 'Tidak ada tugas aktif.' : 'Belum ada tugas historik.' ?>
        </p>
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
                    $isActive = in_array($t['status_id'], ACTIVE_STATUS_IDS, true);
                    $wasSubmitted = (int) $t['unit_submitted'] > 0;
                    $prevPending = (int) $t['prev_pending'] > 0;
                    $waitingApproval = $t['last_keputusan'] === null && (int) $t['submission_count'] > 0;
                    $canSubmit = $isMine && $isActive && !$wasSubmitted && !$prevPending && !$waitingApproval;
                    ?>
                    <tr>
                        <td><?= e($t['nomor_project']) ?></td>
                        <td><a href="/request/show.php?id=<?= e($t['project_id']) ?>"><?= e($t['nama_proyek']) ?></a>
                            <div class="muted small"><?= e($t['nama_divisi']) ?></div>
                        </td>
                        <td><?= e($t['nama_unit']) ?></td>
                        <td class="num"><?= (int) $t['work_order'] ?></td>
                        <td><?= e($t['nama_pic'] ?? '—') ?></td>
                        <td class="nowrap"><?= e($t['deadline'] ?? '—') ?></td>
                        <td><?= status_badge($t['status_id'], $t['nama_status']) ?></td>
                        <td class="actions">
                            <?php if ($canSubmit): ?>
                                <a class="btn small" href="/assign/submit.php?id=<?= e($t['project_id']) ?>">
                                    <?= $t['last_keputusan'] === 'rejected' ? 'Submit revisi' : 'Submit hasil' ?>
                                </a>
                            <?php elseif ($isMine && $wasSubmitted && $waitingApproval): ?>
                                <span class="muted small">Menunggu approval</span>
                            <?php elseif ($isMine && $wasSubmitted): ?>
                                <span class="muted small">Sudah submit</span>
                            <?php elseif ($isMine && $prevPending): ?>
                                <span class="muted small">Menunggu unit sebelumnya</span>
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
