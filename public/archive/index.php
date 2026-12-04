<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_login();

$filters = [
    'divisi' => trim((string) ($_GET['divisi'] ?? '')),
    'pic'    => trim((string) ($_GET['pic'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? 'ST001')),
    'dari'   => trim((string) ($_GET['dari'] ?? '')),
    'sampai' => trim((string) ($_GET['sampai'] ?? '')),
    'q'      => trim((string) ($_GET['q'] ?? '')),
];

$where = [];
$params = [];
if ($filters['divisi'] !== '') {
    $where[] = 'p.divisi_id = :f_div';
    $params['f_div'] = $filters['divisi'];
}
if ($filters['pic'] !== '') {
    $where[] = 'p.pic_kreatif_id = :f_pic';
    $params['f_pic'] = $filters['pic'];
}
if ($filters['status'] !== '') {
    $where[] = 'p.status_id = :f_status';
    $params['f_status'] = $filters['status'];
}
if ($filters['dari'] !== '') {
    $where[] = 'p.tanggal_pengajuan >= :f_dari';
    $params['f_dari'] = $filters['dari'];
}
if ($filters['sampai'] !== '') {
    $where[] = 'p.tanggal_pengajuan <= :f_sampai';
    $params['f_sampai'] = $filters['sampai'];
}
if ($filters['q'] !== '') {
    $where[] = '(p.nama_proyek ILIKE :f_q OR p.nomor_project ILIKE :f_q2)';
    $params['f_q'] = '%' . $filters['q'] . '%';
    $params['f_q2'] = '%' . $filters['q'] . '%';
}
$whereSql = $where ? implode(' AND ', $where) : 'TRUE';

$projects = q(
    "SELECT p.*, st.nama_status, d.nama_divisi, pk.nama_pic AS pic_kreatif, pp.nama_pic AS pic_peminta,
            sd.nama_subdivisi,
            (SELECT string_agg(CASE WHEN sm.social_media_id = 'SM003' THEN 'Tanpa publikasi' ELSE sm.nama_social_media END, ', ' ORDER BY sm.social_media_id)
               FROM proyek_platform x JOIN social_media sm ON sm.social_media_id = x.social_media_id
              WHERE x.project_id = p.project_id) AS platform,
            (SELECT string_agg(COALESCE(x.link_publikasi, '-'), ' ' ORDER BY x.social_media_id)
               FROM proyek_platform x WHERE x.project_id = p.project_id AND x.link_publikasi IS NOT NULL) AS publikasi_links,
            (SELECT MIN(x.tanggal_publikasi) FROM proyek_platform x WHERE x.project_id = p.project_id) AS tanggal_publikasi
       FROM proyek p
       JOIN status_proyek st ON st.status_id = p.status_id
       JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
       LEFT JOIN pic_kreatif pk ON pk.pic_kreatif_id = p.pic_kreatif_id
       LEFT JOIN pic_peminta pp ON pp.pic_peminta_id = p.pic_peminta_id
       LEFT JOIN subdivisi sd ON sd.subdivisi_id = p.subdivisi_id
      WHERE $whereSql
      ORDER BY p.tanggal_pengajuan DESC, p.project_id DESC",
    $params
)->fetchAll();

$divisis = q('SELECT divisi_id, nama_divisi FROM divisi_peminta ORDER BY nama_divisi')->fetchAll();
$pics = q('SELECT pic_kreatif_id, nama_pic FROM pic_kreatif ORDER BY nama_pic')->fetchAll();
$statuses = q('SELECT status_id, nama_status FROM status_proyek ORDER BY status_id')->fetchAll();

$pageTitle = 'Archive';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card">
    <h2 class="mt0">Arsip COPM</h2>
    <p class="muted small">Semua role dapat melihat arsip. Filter berdasarkan divisi, PIC kreatif, status, dan periode pengajuan.</p>
    <form method="get" action="/archive/index.php" class="filters">
        <div class="field">
            <label for="q">Cari</label>
            <input type="search" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Nama atau nomor">
        </div>
        <div class="field">
            <label for="divisi">Divisi</label>
            <select id="divisi" name="divisi">
                <option value="">Semua divisi</option>
                <?php foreach ($divisis as $d): ?>
                    <option value="<?= e($d['divisi_id']) ?>" <?= $filters['divisi'] === $d['divisi_id'] ? 'selected' : '' ?>><?= e($d['nama_divisi']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="pic">PIC kreatif</label>
            <select id="pic" name="pic">
                <option value="">Semua PIC</option>
                <?php foreach ($pics as $p): ?>
                    <option value="<?= e($p['pic_kreatif_id']) ?>" <?= $filters['pic'] === $p['pic_kreatif_id'] ? 'selected' : '' ?>><?= e($p['nama_pic']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">Semua status</option>
                <?php foreach ($statuses as $s): ?>
                    <option value="<?= e($s['status_id']) ?>" <?= $filters['status'] === $s['status_id'] ? 'selected' : '' ?>><?= e($s['nama_status']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field narrow">
            <label for="dari">Dari tanggal</label>
            <input type="date" id="dari" name="dari" value="<?= e($filters['dari']) ?>">
        </div>
        <div class="field narrow">
            <label for="sampai">Sampai tanggal</label>
            <input type="date" id="sampai" name="sampai" value="<?= e($filters['sampai']) ?>">
        </div>
        <div class="buttons">
            <button type="submit" class="btn secondary">Filter</button>
            <a class="btn secondary" href="/archive/index.php">Reset</a>
        </div>
    </form>
</div>

<div class="card">
    <div class="pagehead" style="margin-bottom:12px">
        <h2 class="mt0"><?= count($projects) ?> proyek</h2>
    </div>
    <?php if (!$projects): ?>
        <p class="muted">Tidak ada proyek yang cocok dengan filter.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>Nomor</th>
                    <th>Nama proyek</th>
                    <th>Divisi</th>
                    <th>Sub divisi</th>
                    <th>PIC kreatif</th>
                    <th>Pengajuan</th>
                    <th>PIC peminta</th>
                    <th>Status</th>
                    <th>Publikasi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($projects as $p): ?>
                    <tr>
                        <td><?= e($p['nomor_project']) ?></td>
                        <td>
                            <a href="/request/show.php?id=<?= e($p['project_id']) ?>"><?= e($p['nama_proyek']) ?></a>
                            <?php if ($p['drive_hasil_copm']): ?>
                                <div class="muted small">
                                    <?php if (is_url($p['drive_hasil_copm'])): ?>
                                        <a href="<?= e($p['drive_hasil_copm']) ?>" target="_blank" rel="noopener">Hasil</a>
                                    <?php else: ?>
                                        <?= e($p['drive_hasil_copm']) ?>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td><?= e($p['nama_divisi']) ?></td>
                        <td><?= e($p['nama_subdivisi'] ?? '—') ?></td>
                        <td><?= e($p['pic_kreatif'] ?? '—') ?></td>
                        <td class="nowrap"><?= e($p['tanggal_pengajuan']) ?><div class="muted small">deadline <?= e($p['deadline'] ?? '—') ?></div></td>
                        <td><?= e($p['pic_peminta'] ?? '—') ?></td>
                        <td><?= status_badge($p['status_id'], $p['nama_status']) ?></td>
                        <td class="small">
                            <?php if ($p['platform']): ?>
                                <?= e($p['platform']) ?>
                                <?php if ($p['tanggal_publikasi']): ?>
                                    <div class="muted"><?= e($p['tanggal_publikasi']) ?></div>
                                <?php endif; ?>
                                <?php if ($p['publikasi_links']): ?>
                                    <div><?= nl2br(e($p['publikasi_links'])) ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="muted">—</span>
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
