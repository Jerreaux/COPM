<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_login();
$project = find_project(trim((string) ($_GET['id'] ?? '')));
if ($project === null) {
    not_found('COPM tidak ditemukan.');
}
if (!can_view_project($user, $project)) {
    forbidden();
}

$units = project_units($project['project_id']);
$jenisList = project_jenis($project['project_id']);
$platforms = project_platforms($project['project_id']);
$submissions = project_submissions($project['project_id']);
$unitSubmissions = project_unit_submissions($project['project_id']);
$editable = can_edit_copm($user, $project);
$internal = in_array(INTERNAL_PLATFORM_ID, array_column($platforms, 'social_media_id'), true);
$lastSubmisi = $submissions[0] ?? null;

$pageTitle = 'Detail COPM';
require __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="pagehead" style="margin-bottom:10px">
        <div>
            <div class="muted small"><?= e($project['nomor_proyek']) ?> · Diajukan <?= e($project['tanggal_pengajuan']) ?></div>
            <h2 class="mt0" style="font-size:22px;margin-top:4px"><?= e($project['nama_proyek']) ?></h2>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
            <?= status_badge($project['status_id'], $project['nama_status']) ?>
            <?php if ($editable): ?>
                <a class="btn small secondary" href="/request/edit.php?id=<?= e($project['project_id']) ?>">Ubah</a>
                <a class="btn small danger" href="/request/delete.php?id=<?= e($project['project_id']) ?>">Hapus</a>
            <?php endif; ?>
        </div>
    </div>

    <ul class="meta">
        <li><span class="k">Divisi peminta</span><span class="v"><?= e($project['nama_divisi']) ?></span></li>
        <li><span class="k">PIC peminta</span><span class="v"><?= e($project['pic_peminta'] ?? '—') ?></span></li>
        <li><span class="k">Deadline</span><span class="v"><?= e($project['deadline'] ?? '—') ?></span></li>
        <li><span class="k">Jenis konten</span><span class="v"><?= e(implode(', ', array_column($jenisList, 'nama_jenis'))) ?></span></li>
        <li><span class="k">Subdivisi</span><span class="v"><?= e(implode(', ', array_unique(array_column($jenisList, 'nama_subdivisi')))) ?></span></li>
        <li><span class="k">PIC kreatif</span><span class="v"><?= e($project['pic_kreatif'] ?? 'Belum ditentukan') ?></span></li>
        <li><span class="k">Dibuat oleh</span><span class="v"><?= e($project['pic_peminta'] ?? '—') ?></span></li>
        <li><span class="k">Link PDF COPM</span><span class="v">
            <?php if ($project['brief_copm']): ?>
                <a href="<?= e($project['brief_copm']) ?>" target="_blank" rel="noopener">Buka PDF</a>
            <?php else: ?>—<?php endif; ?>
        </span></li>
        <li><span class="k">Hasil akhir</span><span class="v">
            <?php if ($project['drive_hasil_copm']): ?>
                <?php if (is_url($project['drive_hasil_copm'])): ?>
                    <a href="<?= e($project['drive_hasil_copm']) ?>" target="_blank" rel="noopener">Buka hasil</a>
                <?php else: ?>
                    <?= e($project['drive_hasil_copm']) ?>
                <?php endif; ?>
            <?php else: ?>—<?php endif; ?>
        </span></li>
    </ul>

    <?php if ($project['keterangan']): ?>
        <h3>Keterangan</h3>
        <p style="white-space:pre-line"><?= e($project['keterangan']) ?></p>
    <?php endif; ?>
</div>

<div class="split">
    <div>
        <div class="card">
            <h2>Unit pekerjaan</h2>
            <?php if (!$units): ?>
                <p class="muted">Belum ada unit. Admin menentukan unit, urutan, dan PIC kreatif saat COPM diambil.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th class="num">Urutan</th><th>Unit</th><th>PIC kreatif</th><th>Hasil unit</th></tr></thead>
                        <tbody>
                        <?php foreach ($units as $u): ?>
                            <?php $unitSub = $unitSubmissions[$u['unit_id']] ?? null; ?>
                            <tr>
                                <td class="num"><?= (int) $u['work_order'] ?></td>
                                <td><?= e($u['nama_unit']) ?></td>
                                <td><?= e($u['nama_pic'] ?? '—') ?></td>
                                <td>
                                    <?php if ($unitSub): ?>
                                        <a href="<?= e($unitSub['hasil_link']) ?>" target="_blank" rel="noopener">Buka hasil</a>
                                        <div class="muted small"><?= e($unitSub['submitter']) ?> · <?= e($unitSub['submitted_at']) ?></div>
                                    <?php else: ?>
                                        <span class="muted small">Belum submit</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>Riwayat submisi</h2>
            <?php if (!$submissions): ?>
                <p class="muted">Belum ada submisi. Submisi final dibuat saat unit terakhir submit.</p>
            <?php else: ?>
                <?php foreach ($submissions as $s): ?>
                    <div class="card" style="background:#fbfcfb;margin-bottom:12px">
                        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
                            <strong>Versi <?= (int) $s['versi'] ?></strong>
                            <span class="muted small"><?= e($s['submitted_at']) ?> · <?= e($s['submitter']) ?></span>
                        </div>
                        <p class="small" style="margin:8px 0">Link hasil:
                            <a href="<?= e($s['hasil_link']) ?>" target="_blank" rel="noopener"><?= e($s['hasil_link']) ?></a>
                        </p>
                        <div class="small">
                            <?php if ($s['keputusan'] === 'approved'): ?>
                                <span class="badge done">Diterima</span>
                            <?php elseif ($s['keputusan'] === 'rejected'): ?>
                                <span class="badge rejected">Revisi</span>
                            <?php elseif ($s['admin_decided_at']): ?>
                                <span class="badge progress">Menunggu PIC peminta</span>
                            <?php else: ?>
                                <span class="badge progress">Menunggu persetujuan admin</span>
                            <?php endif; ?>
                            <?php if ($s['approver']): ?>
                                <span class="muted"> · <?= e($s['approver']) ?> · <?= e($s['decided_at']) ?></span>
                            <?php endif; ?>
                            <?php if ($s['admin_approver']): ?>
                                <div class="muted small">Disetujui admin: <?= e($s['admin_approver']) ?> · <?= e($s['admin_decided_at']) ?></div>
                            <?php endif; ?>
                            <?php if ($s['catatan']): ?>
                                <div class="muted">Catatan: <?= e($s['catatan']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="card">
            <h2>Platform</h2>
            <?php if (!$platforms): ?>
                <p class="muted">Belum ada platform dipilih.</p>
            <?php else: ?>
                <ul class="meta">
                    <?php foreach ($platforms as $pl): ?>
                        <li>
                            <span class="k"><?= e(platform_label($pl)) ?></span>
                            <span class="v"><?= $pl['social_media_id'] === INTERNAL_PLATFORM_ID ? 'Tidak dipublikasikan' : 'Dipublikasikan' ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($internal): ?>
                    <p class="small muted">Proyek Internal tidak dipublikasikan ke sosial media.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>Rencana publikasi</h2>
            <?php if ($project['publish_date']): ?>
                <p class="small mt0"><?= e($project['publish_date']) ?> <?= e(substr((string) $project['publish_time'], 0, 5)) ?></p>
            <?php else: ?>
                <p class="muted small mt0">Belum ada jadwal publikasi.</p>
            <?php endif; ?>
        </div>

        <?php if ($lastSubmisi): ?>
            <div class="card">
                <h2>Status hasil</h2>
                <p class="small mt0">
                    Versi terbaru: <strong><?= (int) $lastSubmisi['versi'] ?></strong><br>
                    <?php if ($lastSubmisi['keputusan'] === 'approved'): ?>
                        Diterima · proyek selesai.
                    <?php elseif ($lastSubmisi['keputusan'] === 'rejected'): ?>
                        Perlu revisi · menunggu anggota submit ulang.
                    <?php elseif ($lastSubmisi['admin_decided_at']): ?>
                        Menunggu keputusan PIC peminta (tahap 2).
                    <?php else: ?>
                        Menunggu persetujuan admin (tahap 1).
                    <?php endif; ?>
                </p>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
