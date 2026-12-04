<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

$user = current_user();
$pageTitle = $pageTitle ?? 'Web COPM';
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/index.php', PHP_URL_PATH) ?: '/index.php';
$section = basename(dirname($currentPath));
if ($currentPath === '/index.php' || $currentPath === '/') {
    $section = 'home';
}

$nav = [['/index.php', 'Home', 'index.php']];
if ($user) {
    $nav[] = ['/request/index.php', 'Request', 'request'];
    if (in_array($user['role'], ['ketua_subdiv', 'ketua_kreatif'], true)) {
        $nav[] = ['/manage/index.php', 'Manage', 'manage'];
    }
    if (in_array($user['role'], ['anggota', 'ketua_subdiv'], true)) {
        $nav[] = ['/assign/index.php', 'Assign', 'assign'];
    }
    if (in_array($user['role'], ['ketua_subdiv', 'ketua_kreatif', 'divisi_peminta', 'wakorum', 'korum'], true)) {
        $nav[] = ['/approve/index.php', 'Approve', 'approve'];
    }
    $nav[] = ['/archive/index.php', 'Archive', 'archive'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · COPM Divisi Kreatif</title>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<?php if ($user): ?>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="/index.php">
            <span class="brand-mark">COPM</span>
            <span class="brand-sub">Divisi Kreatif MPKMB IPB 63 × AGSN 2026</span>
        </a>
        <nav class="mainnav">
            <?php foreach ($nav as [$href, $label, $key]): ?>
                <?php $active = ($key === 'index.php' ? $section === 'home' : $section === $key); ?>
                <a href="<?= e($href) ?>" class="<?= $active ? 'active' : '' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="userbox">
            <div class="username"><?= e($user['nama']) ?></div>
            <div class="userrole"><?= e(role_label($user['role'])) ?><?= $user['nama_subdivisi'] ? ' · ' . e($user['nama_subdivisi']) : '' ?></div>
            <a class="logout" href="/logout.php">Keluar</a>
        </div>
    </div>
</header>
<?php endif; ?>
<main class="page">
    <?php if ($user): ?>
        <div class="pagehead">
            <h1><?= e($pageTitle) ?></h1>
        </div>
    <?php endif; ?>
    <?php foreach (take_flashes() as $flash): ?>
        <div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endforeach; ?>
