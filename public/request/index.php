<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_login();
[$where, $params] = visibility_sql($user);

$filters = [
    'divisi' => trim((string) ($_GET['divisi'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? '')),
    'q'      => trim((string) ($_GET['q'] ?? '')),
];

$sqlWhere = [$where];
if ($filters['divisi'] !== '') {
    $sqlWhere[] = 'p.divisi_id = :f_div';
    $params['f_div'] = $filters['divisi'];
}
if ($filters['status'] !== '') {
    $sqlWhere[] = 'p.status_id = :f_status';
    $params['f_status'] = $filters['status'];
}
if ($filters['q'] !== '') {
    $sqlWhere[] = '(p.nama_proyek ILIKE :f_q OR p.nomor_proyek ILIKE :f_q2)';
    $params['f_q'] = '%' . $filters['q'] . '%';
    $params['f_q2'] = '%' . $filters['q'] . '%';
}

$projects = q(
    "SELECT p.*, st.nama_status, d.nama_divisi, upu.nama AS pic_peminta,
            kcu.nama AS pic_kreatif, sd.nama_subdivisi,
            p.pic_divisi_peminta_id AS pic_peminta_id, p.pic_kreatif_id,
            (SELECT string_agg(sd2.nama_subdivisi, ', ' ORDER BY sd2.nama_subdivisi)
               FROM proyek_jenis pj
               JOIN jenis_content jc2 ON jc2.jenis_content_id = pj.jenis_content_id
               JOIN subdivisi sd2 ON sd2.subdivisi_id = jc2.subdivisi_id
              WHERE pj.project_id = p.project_id) AS subdivisi_list
       FROM proyek p
       JOIN status_proyek st ON st.status_id = p.status_id
       JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
       LEFT JOIN users upu ON upu.user_id = p.pic_divisi_peminta_id
       LEFT JOIN users kcu ON kcu.user_id = p.pic_kreatif_id
       LEFT JOIN subdivisi sd ON sd.subdivisi_id = p.subdivisi_id
      WHERE " . implode(' AND ', $sqlWhere) . "
      ORDER BY p.tanggal_pengajuan DESC, p.project_id DESC",
    $params
)->fetchAll();

$divisis = q('SELECT divisi_id, nama_divisi FROM divisi_peminta ORDER BY nama_divisi')->fetchAll();
$statuses = q('SELECT status_id, nama_status FROM status_proyek ORDER BY status_id')->fetchAll();

$pageTitle = 'Request COPM';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card">
    <div class="pagehead" style="margin-bottom:14px">
        <h2 class="mt0">Daftar COPM</h2>
        <a class="btn" href="/request/create.php">+ Buat COPM</a>
    </div>
    <form method="get" action="/request/index.php" class="filters">
        <div class="field">
            <label for="q">Cari</label>
            <input type="search" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Nama proyek atau nomor">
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
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">Semua status</option>
                <?php foreach ($statuses as $s): ?>
                    <option value="<?= e($s['status_id']) ?>" <?= $filters['status'] === $s['status_id'] ? 'selected' : '' ?>><?= e($s['nama_status']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="buttons">
            <button type="submit" class="btn secondary">Filter</button>
            <a class="btn secondary" href="/request/index.php">Reset</a>
        </div>
    </form>
</div>

<div class="card">
    <?php if (!$projects): ?>
        <p class="muted">Tidak ada COPM yang cocok.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>Nomor</th>
                    <th>Nama proyek</th>
                    <th>Divisi peminta</th>
                    <th>Sub divisi</th>
                    <th>Deadline</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($projects as $p): ?>
                    <tr>
                        <td><?= e($p['nomor_proyek']) ?></td>
                        <td>
                            <a href="/request/show.php?id=<?= e($p['project_id']) ?>"><?= e($p['nama_proyek']) ?></a>
                            <div class="muted small">Pengajuan <?= e($p['tanggal_pengajuan']) ?></div>
                        </td>
                        <td><?= e($p['nama_divisi']) ?></td>
                        <td><?= e($p['subdivisi_list'] ?: ($p['nama_subdivisi'] ?? '—')) ?></td>
                        <td class="nowrap"><?= e($p['deadline'] ?? '—') ?></td>
                        <td><?= status_badge($p['status_id'], $p['nama_status']) ?></td>
                        <td class="actions">
                            <?php if (can_accept_copm($user, $p)): ?>
                                <form method="post" action="/request/accept.php?id=<?= e($p['project_id']) ?>" style="display:flex;gap:6px;margin:0">
                                    <?= csrf_field() ?>
                                    <button type="submit" name="keputusan" value="accept" class="btn small">Accept</button>
                                    <button type="submit" name="keputusan" value="reject" class="btn small danger" onclick="return confirm('Tolak COPM ini? COPM yang ditolak tidak masuk Manage.');">Reject</button>
                                </form>
                            <?php else: ?>
                                <span class="muted small">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="muted small mt16"><?= count($projects) ?> COPM ditampilkan.</p>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
