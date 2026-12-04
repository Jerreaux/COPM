<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role(['ketua_subdiv', 'ketua_kreatif']);
$params = [];
$where = [];

if ($user['role'] === 'ketua_subdiv') {
    $where[] = "((p.status_id = 'ST002' AND p.subdivisi_id IS NULL) OR p.subdivisi_id = :sd)";
    $where[] = "p.status_id <> 'ST001'";
    $params['sd'] = $user['subdivisi_id'];
} else {
    $where[] = "p.status_id IN ('ST002','ST003','ST005','ST006')";
}

$projects = q(
    'SELECT p.*, st.nama_status, d.nama_divisi, sd.nama_subdivisi,
            pk.nama_pic AS pic_kreatif,
            (SELECT COUNT(*) FROM proyek_unit pu WHERE pu.project_id = p.project_id) AS unit_count
       FROM proyek p
       JOIN status_proyek st ON st.status_id = p.status_id
       JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
       LEFT JOIN subdivisi sd ON sd.subdivisi_id = p.subdivisi_id
       LEFT JOIN pic_kreatif pk ON pk.pic_kreatif_id = p.pic_kreatif_id
      WHERE ' . implode(' AND ', $where) . '
      ORDER BY CASE WHEN p.status_id = \'ST002\' THEN 0 ELSE 1 END, p.deadline NULLS LAST, p.project_id',
    $params
)->fetchAll();

$pageTitle = 'Manage COPM';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card">
    <h2 class="mt0">COPM yang perlu ditangani</h2>
    <p class="muted small">
        <?php if ($user['role'] === 'ketua_subdiv'): ?>
            Ambil COPM baru (belum punya sub divisi), lalu tentukan unit, urutan pengerjaan, dan PIC kreatif tiap unit.
        <?php else: ?>
            Pantau COPM yang sedang berjalan. Pengambilan dan pembagian unit dilakukan ketua sub divisi.
        <?php endif; ?>
    </p>

    <?php if (!$projects): ?>
        <p class="muted">Tidak ada COPM untuk ditangani saat ini.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>Nomor</th>
                    <th>Nama proyek</th>
                    <th>Divisi peminta</th>
                    <th>Deadline</th>
                    <th>Sub divisi</th>
                    <th>Unit</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($projects as $p): ?>
                    <tr>
                        <td><?= e($p['nomor_project']) ?></td>
                        <td><a href="/request/show.php?id=<?= e($p['project_id']) ?>"><?= e($p['nama_proyek']) ?></a></td>
                        <td><?= e($p['nama_divisi']) ?></td>
                        <td class="nowrap"><?= e($p['deadline'] ?? '—') ?></td>
                        <td><?= e($p['nama_subdivisi'] ?? 'Belum diambil') ?></td>
                        <td class="num"><?= (int) $p['unit_count'] ?></td>
                        <td><?= status_badge($p['status_id'], $p['nama_status']) ?></td>
                        <td class="actions">
                            <?php if ($user['role'] === 'ketua_subdiv' && in_array($p['status_id'], ['ST002', 'ST003'], true)): ?>
                                <a class="btn small" href="/manage/take.php?id=<?= e($p['project_id']) ?>">
                                    <?= $p['status_id'] === 'ST002' ? 'Ambil & atur' : 'Atur unit' ?>
                                </a>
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
