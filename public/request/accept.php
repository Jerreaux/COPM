<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role(['admin']);
$project = find_project(trim((string) ($_GET['id'] ?? '')));
if ($project === null) {
    not_found('COPM tidak ditemukan.');
}
if ($project['status_id'] !== 'ST002') {
    forbidden('COPM ini sudah diproses (status ' . $project['nama_status'] . ').');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirect('/request/index.php');
}

csrf_verify();
$keputusan = (string) ($_POST['keputusan'] ?? '');
if (!in_array($keputusan, ['accept', 'reject'], true)) {
    flash('error', 'Keputusan tidak dikenal.');
    redirect('/request/index.php');
}

$statusId = $keputusan === 'accept' ? 'ST006' : 'ST005';

try {
    $stmt = q(
        "UPDATE proyek SET status_id = :status WHERE project_id = :id AND status_id = 'ST002'",
        ['status' => $statusId, 'id' => $project['project_id']]
    );
    if ($stmt->rowCount() === 0) {
        flash('error', 'COPM sudah diproses orang lain. Muat ulang halaman.');
        redirect('/request/index.php');
    }
    flash(
        'success',
        $keputusan === 'accept'
            ? 'COPM ' . $project['nomor_project'] . ' di-accept dan sekarang masuk Manage.'
            : 'COPM ' . $project['nomor_project'] . ' ditolak.'
    );
    redirect('/request/index.php');
} catch (PDOException $e) {
    error_log('[COPM] Gagal memproses accept/reject: ' . $e->getMessage());
    flash('error', 'Keputusan gagal disimpan. Silakan coba lagi.');
    redirect('/request/index.php');
}
