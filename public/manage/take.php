<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role(['ketua_subdiv']);
$project = find_project(trim((string) ($_GET['id'] ?? '')));
if ($project === null) {
    not_found('COPM tidak ditemukan.');
}
if (!$user['subdivisi_id']) {
    forbidden('Akun Anda belum terhubung ke sub divisi.');
}
if (!in_array($project['status_id'], ['ST002', 'ST003'], true)) {
    forbidden('COPM ini tidak dapat diatur pada status ' . $project['nama_status'] . '.');
}
if ($project['subdivisi_id'] !== null && $project['subdivisi_id'] !== $user['subdivisi_id']) {
    forbidden('COPM ini sudah diambil sub divisi lain.');
}

$units = q(
    'SELECT unit_id, nama_unit FROM unit_khusbang WHERE subdivisi_id = :sd ORDER BY unit_id',
    ['sd' => $user['subdivisi_id']]
)->fetchAll();
$allowedUnits = array_column($units, 'unit_id');
$pics = q('SELECT pic_kreatif_id, nama_pic FROM pic_kreatif ORDER BY nama_pic')->fetchAll();
$allowedPics = array_column($pics, 'pic_kreatif_id');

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
    foreach ($selected as $unitId => $data) {
        if (!in_array($unitId, $allowedUnits, true)) {
            $errors[] = 'Unit yang dipilih bukan milik sub divisi Anda.';
            continue;
        }
        if ($data['pic'] === '' || !in_array($data['pic'], $allowedPics, true)) {
            $errors[] = 'PIC kreatif wajib dipilih untuk setiap unit.';
            continue;
        }
        if (!preg_match('/^\d+$/', $data['order']) || (int) $data['order'] < 1) {
            $errors[] = 'Urutan unit harus berupa angka minimal 1.';
            continue;
        }
        $rows[] = ['unit' => $unitId, 'pic' => $data['pic'], 'order' => (int) $data['order']];
    }
    usort($rows, static fn ($a, $b) => $a['order'] <=> $b['order']);

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $lock = q(
                'SELECT status_id, subdivisi_id FROM proyek WHERE project_id = :id FOR UPDATE',
                ['id' => $project['project_id']]
            )->fetch();

            if (!$lock || !in_array($lock['status_id'], ['ST002', 'ST003'], true)
                || ($lock['subdivisi_id'] !== null && $lock['subdivisi_id'] !== $user['subdivisi_id'])) {
                throw new RuntimeException('COPM sudah berubah status atau diambil sub divisi lain.');
            }
            if ($lock['status_id'] === 'ST002') {
                $claim = q(
                    "UPDATE proyek
                        SET subdivisi_id = :sd, status_id = 'ST003', pic_kreatif_id = :pic
                      WHERE project_id = :id AND status_id = 'ST002' AND subdivisi_id IS NULL",
                    ['sd' => $user['subdivisi_id'], 'pic' => $rows[0]['pic'], 'id' => $project['project_id']]
                );
                if ($claim->rowCount() !== 1) {
                    throw new RuntimeException('COPM baru saja diambil sub divisi lain.');
                }
            } else {
                q(
                    'UPDATE proyek SET pic_kreatif_id = :pic WHERE project_id = :id',
                    ['pic' => $rows[0]['pic'], 'id' => $project['project_id']]
                );
            }

            q('DELETE FROM proyek_unit WHERE project_id = :id', ['id' => $project['project_id']]);
            $order = 1;
            foreach ($rows as $row) {
                q(
                    'INSERT INTO proyek_unit (project_id, unit_id, work_order, pic_kreatif_id)
                     VALUES (:pid, :unit, :wo, :pic)',
                    ['pid' => $project['project_id'], 'unit' => $row['unit'], 'wo' => $order++, 'pic' => $row['pic']]
                );
            }
            $pdo->commit();
            flash('success', 'COPM diambil dan unit pekerjaan disimpan.');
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

$pageTitle = $project['status_id'] === 'ST002' ? 'Ambil COPM' : 'Atur unit';
require __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="alert error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="card">
    <div class="muted small"><?= e($project['nomor_project']) ?> · <?= e($project['nama_divisi']) ?> · deadline <?= e($project['deadline'] ?? '—') ?></div>
    <h2 style="margin:4px 0 12px"><?= e($project['nama_proyek']) ?></h2>
    <p class="muted small mt0">Sub divisi: <strong><?= e($user['nama_subdivisi']) ?></strong>. Pilih unit, isi PIC kreatif, dan tentukan urutan pengerjaan (1 dikerjakan lebih dulu, nomor terbesar submit terakhir).</p>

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
                            <select name="pic[<?= e($unitId) ?>]">
                                <option value="">— Pilih PIC —</option>
                                <?php foreach ($pics as $pic): ?>
                                    <option value="<?= e($pic['pic_kreatif_id']) ?>" <?= $current['pic'] === $pic['pic_kreatif_id'] ? 'selected' : '' ?>><?= e($pic['nama_pic']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td><input type="number" name="order[<?= e($unitId) ?>]" min="1" step="1" value="<?= e($current['order']) ?>"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="hint">Jika urutan sama, aplikasi mengurutkan ulang otomatis berdasarkan urutan input.</p>
        <div class="form-actions">
            <button type="submit" class="btn"><?= $project['status_id'] === 'ST002' ? 'Ambil COPM & simpan unit' : 'Simpan perubahan unit' ?></button>
            <a class="btn secondary" href="/manage/index.php">Batal</a>
        </div>
    </form>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
