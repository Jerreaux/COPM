<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role(['peminta', 'admin']);

// Antrian tahap 1 (admin) = belum disetujui admin; tahap 2 (PIC peminta) = sudah
// disetujui admin tetapi belum diputuskan.
$queueScope = $user['role'] === 'peminta'
    ? 'AND p.pic_divisi_peminta_id = :pp AND l.admin_decided_at IS NOT NULL'
    : 'AND l.admin_decided_at IS NULL';
$params = $user['role'] === 'peminta' ? ['pp' => $user['pic_peminta_id']] : [];

$historyScope = '';
$historyParams = [];
if ($user['role'] === 'peminta') {
    $historyScope = 'AND p.pic_divisi_peminta_id = :hpp';
    $historyParams['hpp'] = $user['pic_peminta_id'];
}

$queue = q(
    "SELECT p.project_id, p.nomor_proyek, p.nama_proyek, p.deadline,
            d.nama_divisi,
            COALESCE((SELECT string_agg(sd2.nama_subdivisi, ', ' ORDER BY sd2.nama_subdivisi)
                        FROM proyek_jenis pj
                        JOIN jenis_content jc2 ON jc2.jenis_content_id = pj.jenis_content_id
                        JOIN subdivisi sd2 ON sd2.subdivisi_id = jc2.subdivisi_id
                       WHERE pj.project_id = p.project_id), sd.nama_subdivisi) AS nama_subdivisi,
            l.submisi_id, l.versi, l.hasil_link, l.submitted_at,
            u.nama AS submitter
       FROM proyek p
       JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
       JOIN subdivisi sd ON sd.subdivisi_id = p.subdivisi_id
       JOIN LATERAL (
            SELECT * FROM submisi s WHERE s.project_id = p.project_id ORDER BY s.versi DESC LIMIT 1
       ) l ON TRUE
       JOIN ONLY users u ON u.user_id = l.submitted_by
      WHERE p.status_id = 'ST003' AND l.keputusan IS NULL
        $queueScope
      ORDER BY l.submitted_at ASC",
    $params
)->fetchAll();

$history = q(
    "SELECT s.submisi_id, s.project_id, s.versi, s.keputusan, s.catatan, s.decided_at,
            u.nama AS approver, p.nomor_proyek, p.nama_proyek
       FROM submisi s
       JOIN proyek p ON p.project_id = s.project_id
       JOIN ONLY users u ON u.user_id = s.approver_id
      WHERE s.keputusan IS NOT NULL
        $historyScope
      ORDER BY s.decided_at DESC
      LIMIT 10",
    $historyParams
)->fetchAll();

// Admin: submisi yang lolos tahap 1 dan menunggu PIC peminta.
$forwarded = $user['role'] === 'admin' ? q(
    "SELECT p.project_id, p.nomor_proyek, p.nama_proyek, upu.nama AS pic_peminta,
            l.submisi_id, l.versi, l.admin_decided_at, u.nama AS admin_approver
       FROM proyek p
       JOIN LATERAL (
            SELECT * FROM submisi s WHERE s.project_id = p.project_id ORDER BY s.versi DESC LIMIT 1
       ) l ON TRUE
       JOIN ONLY users u ON u.user_id = l.admin_id
       LEFT JOIN users upu ON upu.user_id = p.pic_divisi_peminta_id
      WHERE p.status_id = 'ST003' AND l.keputusan IS NULL AND l.admin_decided_at IS NOT NULL
      ORDER BY l.admin_decided_at ASC"
)->fetchAll() : [];

$pageTitle = 'Approve';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card">
    <h2 class="mt0">Menunggu keputusan Anda</h2>
    <p class="muted small"><?= $user['role'] === 'admin'
        ? 'Tahap 1: setujui untuk meneruskan submisi ke PIC peminta. Bila PIC peminta COPM ini admin/tanpa akun peminta, keputusan Anda langsung final. Revisi mengembalikan COPM ke anggota.'
        : 'Tahap 2: submisi sudah disetujui admin. Terima untuk menyelesaikan proyek, atau Revisi dengan catatan agar anggota memperbaiki hasilnya.' ?></p>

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
                        <td><?= e($row['nomor_proyek']) ?></td>
                        <td>
                            <a href="/request/show.php?id=<?= e($row['project_id']) ?>"><?= e($row['nama_proyek']) ?></a>
                            <div class="muted small"><?= e($row['nama_subdivisi']) ?></div>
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

<?php if ($forwarded): ?>
    <div class="card">
        <h2>Menunggu PIC peminta (tahap 2)</h2>
        <ul class="timeline">
            <?php foreach ($forwarded as $f): ?>
                <li>
                    <span class="stepnum"><?= (int) $f['versi'] ?></span>
                    <div>
                        <a class="small" href="/request/show.php?id=<?= e($f['project_id']) ?>"><?= e($f['nomor_proyek']) ?> · <?= e($f['nama_proyek']) ?></a>
                        <div class="muted small">PIC peminta: <?= e($f['pic_peminta'] ?? '—') ?> · disetujui admin <?= e($f['admin_approver']) ?> · <?= e($f['admin_decided_at']) ?></div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($history): ?>
    <div class="card">
        <h2>Keputusan terakhir</h2>
        <ul class="timeline">
            <?php foreach ($history as $h): ?>
                <li>
                    <span class="stepnum"><?= (int) $h['versi'] ?></span>
                    <div>
                        <strong><?= e($h['approver']) ?></strong>
                        <?= $h['keputusan'] === 'approved' ? '<span class="badge done">Diterima</span>' : '<span class="badge rejected">Revisi</span>' ?>
                        <a class="small" href="/request/show.php?id=<?= e($h['project_id']) ?>"><?= e($h['nama_proyek']) ?></a>
                        <div class="muted small"><?= e($h['decided_at']) ?><?= $h['catatan'] ? ' · ' . e($h['catatan']) : '' ?></div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
