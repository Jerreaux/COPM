<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

if (current_user() !== null) {
    redirect('/index.php');
}

$errors = [];
$username = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $errors[] = 'Username dan password wajib diisi.';
    } else {
        $stmt = q('SELECT user_id, password_hash FROM users WHERE username = :u', ['u' => $username]);
        $row = $stmt->fetch();
        if ($row && password_verify($password, $row['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $row['user_id'];
            flash('success', 'Selamat datang.');
            redirect('/index.php');
        }
        error_log('[COPM] Login gagal untuk username: ' . $username);
        $errors[] = 'Username atau password salah.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · COPM Divisi Kreatif</title>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<div class="login-wrap">
    <div class="login-card">
        <div class="login-brand">COPM</div>
        <h1>Masuk</h1>
        <div class="sub">Web COPM Divisi Kreatif MPKMB IPB 63 × AGSN 2026</div>
        <?php foreach ($errors as $err): ?>
            <div class="alert error"><?= e($err) ?></div>
        <?php endforeach; ?>
        <?php foreach (take_flashes() as $flash): ?>
            <div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
        <?php endforeach; ?>
        <form method="post" action="/login.php" class="stack">
            <?= csrf_field() ?>
            <div class="field">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" value="<?= e($username) ?>" autocomplete="username" autofocus>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" autocomplete="current-password">
            </div>
            <button type="submit" class="btn">Masuk</button>
        </form>
    </div>
</div>
</body>
</html>
