<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role(['admin']);

$projects = q(
    "SELECT p.*, st.nama_status, d.nama_divisi, sd.nama_subdivisi,
            jc.nama_jenis, pk.nama_pic AS pic_kreatif,
            (SELECT COUNT(*) FROM proyek_unit pu WHERE pu.project_id = p.project_id) AS unit_count
       FROM proyek p
       JOIN status_proyek st ON st.status_id = p.status_id
       JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
       JOIN jenis_content jc ON jc.jenis_content_id = p.jenis_content_id
       JOIN subdivisi sd ON sd.subdivisi_id = p.subdivisi_id
       LEFT JOIN pic_kreatif pk ON pk.pic_kreatif_id = p.pic_kreatif_id
      WHERE p.status_id IN ('ST006','ST003')
         OR (p.status_id = 'ST005' AND EXISTS (
                SELECT 1 FROM proyek_unit pu WHERE pu.project_id = p.project_id))
      ORDER BY CASE p.status_id WHEN 'ST006' THEN 0 WHEN 'ST003' THEN 1 ELSE 2 END,
               p.deadline NULLS LAST, p.project_id"
)->fetchAll();

$pageTitle = 'Manage COPM';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card">
    <h2 class="mt0">COPM yang perlu ditangani</h2>
    <p class="muted small">
        Hanya COPM yang sudah di-accept di halaman Request yang muncul di sini.
        Ambil COPM Not started, lalu tentukan unit, urutan pengerjaan, dan PIC kreatif tiap unit.
        Unit yang tersedia mengikuti subdivisi hasil pemetaan jenis konten.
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
                    <th>Jenis konten</th>
                    <th>Subdivisi</th>
                    <th>Deadline</th>
                    <th class="num">Unit</th>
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
                        <td><?= e($p['nama_jenis']) ?></td>
                        <td><?= e($p['nama_subdivisi']) ?></td>
                        <td class="nowrap"><?= e($p['deadline'] ?? '—') ?></td>
                        <td class="num"><?= (int) $p['unit_count'] ?></td>
                        <td><?= status_badge($p['status_id'], $p['nama_status']) ?></td>
                        <td class="actions">
                            <?php if (in_array($p['status_id'], ['ST006', 'ST003'], true)): ?>
                                <a class="btn small" href="/manage/take.php?id=<?= e($p['project_id']) ?>">
                                    <?= $p['status_id'] === 'ST006' ? 'Ambil & atur' : 'Atur unit' ?>
                                </a>
                            <?php else: ?>
                                <span class="muted small">Menunggu revisi</span>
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
