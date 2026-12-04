<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

$user = current_user();
$pageTitle = $pageTitle ?? 'Web COPM';
$pageSubtitle = $pageSubtitle ?? '';
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/index.php', PHP_URL_PATH) ?: '/index.php';
$section = basename(dirname($currentPath));
if ($currentPath === '/index.php' || $currentPath === '/') {
    $section = 'home';
}

$icon = static function (string $name): string {
    $paths = [
        'home' => '<path d="M3.5 10.5 12 3.8l8.5 6.7"/><path d="M5.6 9.4V20h12.8V9.4"/><path d="M9.8 20v-5.4h4.4V20"/>',
        'request' => '<path d="M6.5 3.5h7.2l3.8 3.8v13.2H6.5z"/><path d="M13.5 3.7v4h3.9"/><path d="M9.3 12h5.4M9.3 15.6h5.4"/>',
        'manage' => '<path d="M4 7h10.5M18.6 7H20M4 12h4.4M12.5 12H20M4 17h9.6M17.7 17H20"/><circle cx="16.6" cy="7" r="2"/><circle cx="10.5" cy="12" r="2"/><circle cx="15.7" cy="17" r="2"/>',
        'assign' => '<path d="M8.4 4.5H6.2A1.7 1.7 0 0 0 4.5 6.2v12.6a1.7 1.7 0 0 0 1.7 1.7h11.6a1.7 1.7 0 0 0 1.7-1.7V6.2a1.7 1.7 0 0 0-1.7-1.7h-2.2"/><rect x="8.4" y="2.8" width="7.2" height="3.6" rx="1.1"/><path d="m9.1 13.4 2 2 4-4.2"/>',
        'approve' => '<circle cx="12" cy="9.2" r="5.6"/><path d="m9.6 9.3 1.7 1.7 3.3-3.5"/><path d="M7.4 14.2 5.8 21l6.2-2.6 6.2 2.6-1.6-6.8"/>',
        'archive' => '<rect x="3.6" y="4.2" width="16.8" height="4.1" rx="1.2"/><path d="M5.2 8.3V19a1.4 1.4 0 0 0 1.4 1.3h10.8a1.4 1.4 0 0 0 1.4-1.3V8.3"/><path d="M10.1 12.2h3.8"/>',
        'logout' => '<path d="M14.5 7.2V5.4a1.6 1.6 0 0 0-1.6-1.6H5.8A1.6 1.6 0 0 0 4.2 5.4v13.2a1.6 1.6 0 0 0 1.6 1.6h7.1a1.6 1.6 0 0 0 1.6-1.6v-1.8"/><path d="M9.9 12h10.9m-3.1-3.2L20.9 12l-3.2 3.2"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
    ];
    $body = $paths[$name] ?? $paths['home'];
    return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
};

$navGroups = [['label' => 'Ruang kerja', 'items' => [['/index.php', 'Home', 'home', 'home']]]];
if ($user) {
    $kerja = [];
    $kerja[] = ['/request/index.php', 'Request', 'request', 'request'];
    if (in_array($user['role'], ['ketua_subdiv', 'ketua_kreatif'], true)) {
        $kerja[] = ['/manage/index.php', 'Manage', 'manage', 'manage'];
    }
    if (in_array($user['role'], ['anggota', 'ketua_subdiv'], true)) {
        $kerja[] = ['/assign/index.php', 'Assign', 'assign', 'assign'];
    }
    if (in_array($user['role'], ['ketua_subdiv', 'ketua_kreatif', 'divisi_peminta', 'wakorum', 'korum'], true)) {
        $kerja[] = ['/approve/index.php', 'Approve', 'approve', 'approve'];
    }
    $navGroups[] = ['label' => 'Alur kerja', 'items' => $kerja];
    $navGroups[] = ['label' => 'Arsip', 'items' => [['/archive/index.php', 'Archive', 'archive', 'archive']]];
}

$parts = preg_split('/\s+/', trim((string) ($user['nama'] ?? ''))) ?: [];
$initials = strtoupper(mb_substr($parts[0] ?? '', 0, 1) . mb_substr($parts[1] ?? '', 0, 1));
$userContext = $user ? role_label($user['role']) . ($user['nama_subdivisi'] ? ' · ' . $user['nama_subdivisi'] : '') : '';
$subtitle = $pageSubtitle !== '' ? $pageSubtitle : $userContext;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · COPM Divisi Kreatif</title>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body class="<?= $user ? 'app' : '' ?>">
<?php if ($user): ?>
<a class="skip-link" href="#main">Lewati ke konten</a>
<input type="checkbox" id="nav-toggle" class="nav-toggle" aria-label="Buka menu navigasi">
<aside class="sidebar">
    <a class="side-brand" href="/index.php">
        <span class="side-brand-mark">COPM</span>
        <span class="side-brand-sub">Divisi Kreatif<br>MPKMB IPB 63 × AGSN 2026</span>
    </a>
    <nav class="side-nav" aria-label="Navigasi utama">
        <?php foreach ($navGroups as $group): ?>
            <div class="side-group"><?= e($group['label']) ?></div>
            <?php foreach ($group['items'] as [$href, $label, $key, $iconName]): ?>
                <?php $active = ($key === 'home' ? $section === 'home' : $section === $key); ?>
                <a href="<?= e($href) ?>" class="<?= $active ? 'active' : '' ?>"<?= $active ? ' aria-current="page"' : '' ?>>
                    <?= $icon($iconName) ?>
                    <span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
    <div class="side-user">
        <span class="avatar" aria-hidden="true"><?= e($initials) ?></span>
        <div class="side-user-text">
            <span class="side-user-name"><?= e($user['nama']) ?></span>
            <span class="side-user-role"><?= e($userContext) ?></span>
        </div>
        <a class="icon-btn" href="/logout.php" title="Keluar" aria-label="Keluar">
            <?= $icon('logout') ?>
        </a>
    </div>
</aside>
<label for="nav-toggle" class="nav-scrim" aria-hidden="true"></label>
<div class="shell">
    <header class="appbar">
        <label for="nav-toggle" class="menu-btn" title="Menu" aria-label="Buka menu">
            <?= $icon('menu') ?>
        </label>
        <div class="appbar-text">
            <h1><?= e($pageTitle) ?></h1>
            <?php if ($subtitle !== ''): ?>
                <p><?= e($subtitle) ?></p>
            <?php endif; ?>
        </div>
    </header>
    <main class="page" id="main">
        <?php foreach (take_flashes() as $flash): ?>
            <div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
        <?php endforeach; ?>
<?php else: ?>
<main class="page" id="main">
<?php endif; ?>
