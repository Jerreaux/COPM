<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role(['admin']);
$project = find_project(trim((string) ($_GET['id'] ?? '')));
if ($project === null) {
    not_found('COPM tidak ditemukan.');
}
if (!in_array($project['status_id'], ['ST006', 'ST003'], true)) {
    forbidden('COPM ini tidak dapat diatur pada status ' . $project['nama_status'] . '.');
}

$jenisList = project_jenis($project['project_id']);
$subdivisiIds = array_values(array_unique(array_column($jenisList, 'subdivisi_id')));
$subdivisiPlaceholders = [];
$subdivisiParams = [];
foreach ($subdivisiIds as $i => $sdId) {
    $subdivisiPlaceholders[] = ':sd' . $i;
    $subdivisiParams['sd' . $i] = $sdId;
}
$units = $subdivisiPlaceholders
    ? q(
        'SELECT unit_id, nama_unit, subdivisi_id FROM unit_khusbang
          WHERE subdivisi_id IN (' . implode(',', $subdivisiPlaceholders) . ')
          ORDER BY subdivisi_id, unit_id',
        $subdivisiParams
    )->fetchAll()
    : [];
$allowedUnits = array_column($units, 'unit_id');
$unitNames = array_column($units, 'nama_unit', 'unit_id');

// PIC setiap unit hanya boleh anggota unit tersebut (tabel user_unit).
$unitMembers = [];
$memberOfUnit = [];
if ($allowedUnits) {
    $memberPlaceholders = [];
    $memberParams = [];
    foreach ($allowedUnits as $i => $unitId) {
        $memberPlaceholders[] = ':mu' . $i;
        $memberParams['mu' . $i] = $unitId;
    }
    $members = q(
        'SELECT uu.unit_id, u.user_id, u.username, pk.pic_kreatif_id, pk.nama_pic
           FROM user_unit uu
           JOIN ONLY users u ON u.user_id = uu.user_id
           JOIN pic_kreatif pk ON pk.pic_kreatif_id = u.pic_kreatif_id
          WHERE uu.unit_id IN (' . implode(',', $memberPlaceholders) . ')
          ORDER BY pk.nama_pic',
        $memberParams
    )->fetchAll();
    foreach ($members as $member) {
        $unitMembers[$member['unit_id']][] = $member;
        $memberOfUnit[$member['unit_id']][$member['pic_kreatif_id']] = true;
    }
}

$existing = [];
foreach (project_units($project['project_id']) as $row) {
    $existing[$row['unit_id']] = $row;
}

$selected = [];
foreach ($existing as $unitId => $row) {
    $selected[$unitId] = [
        'pic'   => (string) $row['pic_kreatif_id'],
        'order' => (string) ($row['work_order'] ?? ''),
    ];
}
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    $postedUnits = array_values(array_filter((array) ($_POST['units'] ?? []), 'is_string'));
    $postedPics = (array) ($_POST['pic'] ?? []);
    $postedOrders = (array) ($_POST['order'] ?? []);

    $selected = [];
    foreach ($postedUnits as $unitId) {
        $selected[$unitId] = [
            'pic'   => (string) ($postedPics[$unitId] ?? ''),
            'order' => (string) ($postedOrders[$unitId] ?? ''),
        ];
    }

    if (!$postedUnits) {
        $errors[] = 'Pilih minimal satu unit pekerjaan.';
    }
    $rows = [];
    $usedOrders = [];
    foreach ($selected as $unitId => $data) {
        if (!in_array($unitId, $allowedUnits, true)) {
            $errors[] = 'Unit yang dipilih bukan milik subdivisi dari jenis konten proyek ini.';
            continue;
        }
        if ($data['pic'] === '') {
            $errors[] = 'PIC kreatif wajib dipilih untuk setiap unit.';
            continue;
        }
        if (!isset($memberOfUnit[$unitId][$data['pic']])) {
            $errors[] = 'PIC yang dipilih bukan anggota unit ' . ($unitNames[$unitId] ?? $unitId) . '.';
            continue;
        }
        if (!preg_match('/^\d+$/', $data['order']) || (int) $data['order'] < 1) {
            $errors[] = 'Urutan unit harus berupa angka minimal 1.';
            continue;
        }
        $order = (int) $data['order'];
        if (isset($usedOrders[$order])) {
            $errors[] = 'Urutan unit tidak boleh sama.';
            continue;
        }
        $usedOrders[$order] = true;
        $rows[] = ['unit' => $unitId, 'pic' => $data['pic'], 'order' => $order];
    }
    usort($rows, static fn ($a, $b) => $a['order'] <=> $b['order']);

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $lock = q(
                'SELECT status_id FROM proyek WHERE project_id = :id FOR UPDATE',
                ['id' => $project['project_id']]
            )->fetch();

            if (!$lock || !in_array($lock['status_id'], ['ST006', 'ST003'], true)) {
                throw new RuntimeException('COPM sudah berubah status. Muat ulang halaman.');
            }

            q(
                "UPDATE proyek
                    SET status_id = 'ST003', pic_kreatif_id = :pic
                  WHERE project_id = :id",
                ['pic' => $rows[0]['pic'], 'id' => $project['project_id']]
            );

            q('DELETE FROM proyek_unit WHERE project_id = :id', ['id' => $project['project_id']]);
            foreach ($rows as $row) {
                q(
                    'INSERT INTO proyek_unit (project_id, unit_id, work_order, pic_kreatif_id)
                     VALUES (:pid, :unit, :wo, :pic)',
                    ['pid' => $project['project_id'], 'unit' => $row['unit'], 'wo' => $row['order'], 'pic' => $row['pic']]
                );
            }
            $pdo->commit();
            flash('success', 'COPM diambil, status menjadi In progress.');
            redirect('/request/show.php?id=' . urlencode($project['project_id']));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[COPM] Gagal mengambil/mengatur COPM: ' . $e->getMessage());
            $errors[] = $e instanceof RuntimeException ? $e->getMessage() : 'COPM gagal disimpan. Silakan coba lagi.';
        }
    }
}

$pageTitle = $project['status_id'] === 'ST006' ? 'Ambil COPM' : 'Atur unit';
require __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="alert error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="card">
    <div class="muted small"><?= e($project['nomor_project']) ?> · <?= e($project['nama_divisi']) ?> · deadline <?= e($project['deadline'] ?? '—') ?></div>
    <h2 style="margin:4px 0 12px"><?= e($project['nama_proyek']) ?></h2>
    <p class="muted small mt0">
        Jenis konten <strong><?= e(implode(', ', array_column($jenisList, 'nama_jenis'))) ?></strong> →
        subdivisi <strong><?= e(implode(', ', array_unique(array_column($jenisList, 'nama_subdivisi')))) ?></strong>.
        Pilih unit, isi PIC kreatif, dan tentukan urutan pengerjaan (1 dikerjakan lebih dulu, nomor terbesar submit terakhir).
        PIC hanya bisa dipilih dari anggota unit itu sendiri.
    </p>

    <form method="post" action="/manage/take.php?id=<?= e($project['project_id']) ?>">
        <?= csrf_field() ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th style="width:70px">Pilih</th>
                    <th>Unit</th>
                    <th>PIC kreatif</th>
                    <th style="width:120px">Urutan</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($units as $unit): ?>
                    <?php
                    $unitId = $unit['unit_id'];
                    $isSelected = array_key_exists($unitId, $selected);
                    $current = $selected[$unitId] ?? ['pic' => '', 'order' => ''];
                    ?>
                    <tr>
                        <td><input type="checkbox" name="units[]" value="<?= e($unitId) ?>" <?= $isSelected ? 'checked' : '' ?> style="width:auto"></td>
                        <td><?= e($unit['nama_unit']) ?><div class="muted small"><?= e($unitId) ?></div></td>
                        <td>
                            <?php if (empty($unitMembers[$unitId])): ?>
                                <span class="muted small">Belum ada anggota di unit ini.</span>
                            <?php else: ?>
                                <select name="pic[<?= e($unitId) ?>]">
                                    <option value="">— Pilih PIC —</option>
                                    <?php foreach ($unitMembers[$unitId] as $pic): ?>
                                        <option value="<?= e($pic['pic_kreatif_id']) ?>" <?= $current['pic'] === $pic['pic_kreatif_id'] ? 'selected' : '' ?>><?= e($pic['nama_pic']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </td>
                        <td><input type="number" name="order[<?= e($unitId) ?>]" min="1" step="1" value="<?= e($current['order']) ?>"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn"><?= $project['status_id'] === 'ST006' ? 'Ambil COPM & simpan unit' : 'Simpan perubahan unit' ?></button>
            <a class="btn secondary" href="/manage/index.php">Batal</a>
        </div>
    </form>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
