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
        $stmt = q('SELECT user_id, password_hash FROM ONLY users WHERE username = :u', ['u' => $username]);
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
<body class="auth">
<main class="auth-shell">
    <section class="auth-story">
        <div class="auth-brand">
            <span class="auth-mark">COPM</span>
            <span class="auth-brand-text">Divisi Kreatif<br>MPKMB IPB 63 × AGSN 2026</span>
        </div>

        <div class="auth-story-body">
            <h2>Setiap permintaan desain, satu jalur yang jelas.</h2>
            <p class="auth-lede">Ajukan COPM, tugaskan unit kerja, lalu satu keputusan persetujuan sampai hasilnya terpublikasi dan terarsip.</p>

            <ol class="auth-path">
                <li>
                    <span class="node">1</span>
                    <span class="step"><strong>Pengajuan</strong><em>COPM masuk dari divisi peminta</em></span>
                </li>
                <li>
                    <span class="node">2</span>
                    <span class="step"><strong>Pengerjaan</strong><em>Unit kerja dan PIC ditetapkan admin</em></span>
                </li>
                <li>
                    <span class="node">3</span>
                    <span class="step"><strong>Persetujuan</strong><em>Peminta memilih Terima atau Revisi</em></span>
                </li>
                <li>
                    <span class="node">4</span>
                    <span class="step"><strong>Publikasi &amp; arsip</strong><em>Tautan hasil dicatat per platform</em></span>
                </li>
            </ol>
        </div>

        <p class="auth-story-foot">Sistem internal Divisi Kreatif · 2026</p>
    </section>

    <section class="auth-panel">
        <div class="auth-form">
            <div class="auth-mobile-brand">
                <span class="auth-mark">COPM</span>
                <span class="auth-brand-text">Divisi Kreatif · MPKMB IPB 63 × AGSN 2026</span>
            </div>

            <h1>Masuk</h1>
            <p class="auth-sub">Gunakan akun pengurus divisi untuk melanjutkan.</p>

            <?php foreach ($errors as $err): ?>
                <div class="alert error"><?= e($err) ?></div>
            <?php endforeach; ?>
            <?php foreach (take_flashes() as $flash): ?>
                <div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endforeach; ?>

            <form method="post" action="/login.php" class="auth-fields">
                <?= csrf_field() ?>
                <div class="field">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" value="<?= e($username) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" autofocus>
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" autocomplete="current-password">
                </div>
                <button type="submit" class="btn auth-submit">Masuk</button>
            </form>

            <p class="auth-note">Akses hanya untuk pengurus Divisi Kreatif MPKMB IPB 63 × AGSN 2026.</p>
        </div>
    </section>
</main>
</body>
</html>
