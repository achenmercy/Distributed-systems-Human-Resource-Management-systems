<?php
declare(strict_types=1);
require_once __DIR__ . '/app.php';

if (signed_in()) {
    redirect();
}
$setupAvailable = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $stmt = db()->prepare('SELECT id, username, password_hash, role, employee_id FROM users WHERE username = ?');
    $stmt->execute([trim($_POST['username'] ?? '')]);
    $user = $stmt->fetch();
    if ($user && password_verify((string)($_POST['password'] ?? ''), $user['password_hash'])) {
        revoke_remember_token();
        session_regenerate_id(true);
        unset($user['password_hash']);
        $_SESSION['user'] = $user;
        if (isset($_POST['remember_me']) && $_POST['remember_me'] === '1') {
            create_remember_token((int)$user['id']);
        }
        flash('Welcome back, ' . $user['username'] . '.');
        redirect();
    }
    $error = 'The username or password is incorrect.';
}
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in | PeopleDesk HRIS</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="login-page">
<main class="login-shell">
    <section class="login-brand">
        <div class="brand-mark">P</div>
        <div class="eyebrow">PEOPLE OPERATIONS</div>
        <h1>PeopleDesk</h1>
        <p>A clearer view of your people, all in one place.</p>
        <div class="login-decoration"><span></span><span></span><span></span></div>
        <small>Human Resources Information System</small>
    </section>
    <section class="login-form-wrap">
        <div class="mobile-brand"><span class="brand-mark">P</span><strong>PeopleDesk</strong></div>
        <div class="form-heading">
            <div class="eyebrow">WELCOME BACK</div>
            <h2>Sign in to your account</h2>
            <p>Enter your credentials to continue to your workspace.</p>
        </div>
        <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="stack-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <label>Username<input name="username" autocomplete="username" required autofocus></label>
            <label>Password
                <span class="password-field">
                    <input type="password" name="password" autocomplete="current-password" required>
                    <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false">Show</button>
                </span>
            </label>
            <label class="remember-option"><input type="checkbox" name="remember_me" value="1" <?= isset($_POST['remember_me']) ? 'checked' : '' ?>> Remember me on this device</label>
            <button class="button primary wide" type="submit">Sign in <span aria-hidden="true">→</span></button>
        </form>
        <div class="login-foot">
            <?php if ($setupAvailable): ?>
                First time here? <a href="setup.php">Create the administrator account</a>
            <?php else: ?>
                Need access? Contact your HR administrator.
            <?php endif; ?>
        </div>
    </section>
</main>
<script src="assets/password-toggle.js" defer></script>
</body>
</html>
