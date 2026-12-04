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

csrf_verify();
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'publish') {
    if ($project['status_id'] !== 'ST001') {
        $errors[] = 'Publikasi hanya dicatat untuk proyek yang sudah Done.';
    }
    $platforms = project_platforms($project['project_id']);
    $allowed = array_column($platforms, 'social_media_id');
    $input = (array) ($_POST['pub'] ?? []);

    if (!$errors) {
        $updates = [];
        foreach ($allowed as $smId) {
            $row = (array) ($input[$smId] ?? []);
            $tanggal = trim((string) ($row['tanggal'] ?? ''));
            $waktu = trim((string) ($row['waktu'] ?? ''));
            $link = trim((string) ($row['link'] ?? ''));

            if ($tanggal !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
                $errors[] = 'Tanggal publikasi tidak valid.';
            }
            if ($waktu !== '' && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $waktu)) {
                $errors[] = 'Waktu publikasi tidak valid.';
            }
            if ($link !== '' && !is_url($link)) {
                $errors[] = 'Link publikasi harus berupa URL yang valid.';
            }
            $updates[$smId] = [
                'tanggal' => $tanggal !== '' ? $tanggal : null,
                'waktu'   => $waktu !== '' ? $waktu : null,
                'link'    => $link !== '' ? $link : null,
            ];
        }

        if (!$errors) {
            try {
                $pdo = db();
                $pdo->beginTransaction();
                foreach ($updates as $smId => $u) {
                    q(
                        'UPDATE proyek_platform
                            SET tanggal_publikasi = :tgl, waktu_publikasi = :waktu, link_publikasi = :link
                          WHERE project_id = :pid AND social_media_id = :sm',
                        ['tgl' => $u['tanggal'], 'waktu' => $u['waktu'], 'link' => $u['link'], 'pid' => $project['project_id'], 'sm' => $smId]
                    );
                }
                $pdo->commit();
                flash('success', 'Data publikasi disimpan.');
                redirect('/request/show.php?id=' . urlencode($project['project_id']));
            } catch (PDOException $e) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                error_log('[COPM] Gagal menyimpan publikasi: ' . $e->getMessage());
                $errors[] = 'Data publikasi gagal disimpan.';
            }
        }
    }
}

$units = project_units($project['project_id']);
$platforms = project_platforms($project['project_id']);
$submissions = project_submissions($project['project_id']);
$editable = can_edit_copm($user, $project);

$pageTitle = 'Detail COPM';
require __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="alert error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="card">
    <div class="pagehead" style="margin-bottom:10px">
        <div>
            <div class="muted small"><?= e($project['nomor_project']) ?> · Diajukan <?= e($project['tanggal_pengajuan']) ?></div>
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
        <li><span class="k">Jenis content</span><span class="v"><?= e($project['nama_jenis'] ?? '—') ?></span></li>
        <li><span class="k">Sub divisi</span><span class="v"><?= e($project['nama_subdivisi'] ?? 'Belum diambil') ?></span></li>
        <li><span class="k">PIC kreatif</span><span class="v"><?= e($project['pic_kreatif'] ?? '—') ?></span></li>
        <li><span class="k">Dibuat oleh</span><span class="v"><?= e($project['creator'] ?? '—') ?></span></li>
        <li><span class="k">Link PDF COPM</span><span class="v">
            <?php if ($project['pdf_copm']): ?>
                <a href="<?= e($project['pdf_copm']) ?>" target="_blank" rel="noopener">Buka PDF</a>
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
                <p class="muted">Belum ada unit. Ketua sub divisi menentukan unit dan PIC saat mengambil COPM.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th class="num">Urutan</th><th>Unit</th><th>PIC kreatif</th></tr></thead>
                        <tbody>
                        <?php foreach ($units as $u): ?>
                            <tr>
                                <td class="num"><?= e($u['work_order'] ?? '—') ?></td>
                                <td><?= e($u['nama_unit']) ?></td>
                                <td><?= e($u['nama_pic'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>Riwayat submisi &amp; approval</h2>
            <?php if (!$submissions): ?>
                <p class="muted">Belum ada submisi.</p>
            <?php else: ?>
                <?php foreach ($submissions as $s): ?>
                    <div class="card" style="background:#fbfcfb;margin-bottom:12px">
                        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
                            <strong>Versi <?= (int) $s['versi'] ?></strong>
                            <span class="muted small"><?= e($s['submitted_at']) ?> · <?= e($s['submitter']) ?></span>
                        </div>
                        <p class="small" style="margin:8px 0">Link hasil:
                            <a href="<?= e($s['drive_link']) ?>" target="_blank" rel="noopener"><?= e($s['drive_link']) ?></a>
                        </p>
                        <ul class="timeline">
                            <?php for ($step = 1; $step <= 5; $step++): ?>
                                <?php
                                $approval = null;
                                foreach ($s['approvals'] as $a) {
                                    if ((int) $a['step'] === $step) {
                                        $approval = $a;
                                        break;
                                    }
                                }
                                ?>
                                <li>
                                    <span class="stepnum"><?= $step ?></span>
                                    <div>
                                        <strong><?= e(STEP_LABELS[$step]) ?></strong>
                                        <?php if ($approval): ?>
                                            — <?= $approval['decision'] === 'approved' ? '<span class="badge done">Disetujui</span>' : '<span class="badge rejected">Ditolak</span>' ?>
                                            <div class="muted small"><?= e($approval['approver']) ?> · <?= e($approval['decided_at']) ?></div>
                                            <?php if ($approval['note']): ?>
                                                <div class="small">Catatan: <?= e($approval['note']) ?></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="muted">— menunggu</span>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endfor; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="card">
            <h2>Platform &amp; publikasi</h2>
            <?php if (!$platforms): ?>
                <p class="muted">Belum ada platform dipilih.</p>
            <?php else: ?>
                <?php if ($project['status_id'] === 'ST001'): ?>
                    <form method="post" action="/request/show.php?id=<?= e($project['project_id']) ?>" class="stack">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="publish">
                        <?php foreach ($platforms as $pl): ?>
                            <div class="card" style="padding:14px;margin:0;background:#fbfcfb">
                                <strong class="small"><?= e($pl['social_media_id'] === 'SM003' ? 'Tanpa publikasi' : $pl['nama_social_media']) ?></strong>
                                <div class="field" style="margin-top:8px">
                                    <label for="tgl-<?= e($pl['social_media_id']) ?>">Tanggal</label>
                                    <input type="date" id="tgl-<?= e($pl['social_media_id']) ?>" name="pub[<?= e($pl['social_media_id']) ?>][tanggal]" value="<?= e($pl['tanggal_publikasi'] ?? '') ?>">
                                </div>
                                <div class="field" style="margin-top:8px">
                                    <label for="wkt-<?= e($pl['social_media_id']) ?>">Waktu</label>
                                    <input type="time" id="wkt-<?= e($pl['social_media_id']) ?>" name="pub[<?= e($pl['social_media_id']) ?>][waktu]" value="<?= e(substr((string) ($pl['waktu_publikasi'] ?? ''), 0, 5)) ?>">
                                </div>
                                <div class="field" style="margin-top:8px">
                                    <label for="lnk-<?= e($pl['social_media_id']) ?>">Link publikasi</label>
                                    <input type="url" id="lnk-<?= e($pl['social_media_id']) ?>" name="pub[<?= e($pl['social_media_id']) ?>][link]" value="<?= e($pl['link_publikasi'] ?? '') ?>" placeholder="https://...">
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <button type="submit" class="btn">Simpan publikasi</button>
                    </form>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data">
                            <thead><tr><th>Platform</th><th>Publikasi</th></tr></thead>
                            <tbody>
                            <?php foreach ($platforms as $pl): ?>
                                <tr>
                                    <td><?= e($pl['social_media_id'] === 'SM003' ? 'Tanpa publikasi' : $pl['nama_social_media']) ?></td>
                                    <td>
                                        <?php if ($pl['tanggal_publikasi']): ?>
                                            <?= e($pl['tanggal_publikasi']) ?> <?= e(substr((string) $pl['waktu_publikasi'], 0, 5)) ?>
                                            <?php if ($pl['link_publikasi']): ?>
                                                <div><a href="<?= e($pl['link_publikasi']) ?>" target="_blank" rel="noopener">Lihat</a></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="muted">Belum dicatat</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="muted small">Publikasi dicatat setelah proyek berstatus Done.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if ($project['publish_date']): ?>
            <div class="card">
                <h2>Rencana publikasi</h2>
                <p class="small mt0"><?= e($project['publish_date']) ?> <?= e(substr((string) $project['publish_time'], 0, 5)) ?></p>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
