<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_login();
$project = find_project(trim((string) ($_GET['id'] ?? '')));
if ($project === null) {
    not_found('COPM tidak ditemukan.');
}
if ($project['created_by'] !== $user['user_id']) {
    forbidden('Hanya pembuat COPM yang boleh menghapusnya.');
}
if ($project['status_id'] !== 'ST002' || $project['subdivisi_id'] !== null) {
    forbidden('COPM yang sudah diambil sub divisi tidak dapat dihapus.');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    try {
        q(
            "DELETE FROM proyek WHERE project_id = :id AND status_id = 'ST002' AND subdivisi_id IS NULL",
            ['id' => $project['project_id']]
        );
        flash('success', 'COPM ' . $project['nomor_project'] . ' dihapus.');
        redirect('/request/index.php');
    } catch (PDOException $e) {
        error_log('[COPM] Gagal menghapus COPM: ' . $e->getMessage());
        flash('error', 'COPM gagal dihapus.');
        redirect('/request/show.php?id=' . urlencode($project['project_id']));
    }
}

$pageTitle = 'Hapus COPM';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card" style="max-width:560px">
    <h2>Hapus COPM?</h2>
    <p><strong><?= e($project['nomor_project']) ?> — <?= e($project['nama_proyek']) ?></strong></p>
    <p class="muted">Tindakan ini permanen. COPM hanya bisa dihapus selama belum diambil sub divisi.</p>
    <form method="post" action="/request/delete.php?id=<?= e($project['project_id']) ?>" class="form-actions">
        <?= csrf_field() ?>
        <button type="submit" class="btn danger">Ya, hapus</button>
        <a class="btn secondary" href="/request/show.php?id=<?= e($project['project_id']) ?>">Batal</a>
    </form>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
