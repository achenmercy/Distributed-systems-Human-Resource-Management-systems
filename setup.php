<?php
declare(strict_types=1);
require_once __DIR__ . '/app.php';

$error = '';
$done = false;
try {
    $count = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($count > 0) {
        $done = true;
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $username = trim($_POST['username'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        if ($username === '' || strlen($password) < 10) {
            throw new DomainException('Enter a username and a password of at least 10 characters.');
        }
        $pdo = db();
        $lock = (int)$pdo->query("SELECT GET_LOCK('peopledesk_initial_admin_setup', 10)")->fetchColumn();
        if ($lock !== 1) {
            throw new DomainException('Administrator setup is busy. Please try again.');
        }
        try {
            $count = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            if ($count > 0) {
                $done = true;
            } else {
                $stmt = $pdo->prepare('INSERT INTO users (username, password_hash, role) VALUES (?, ?, "admin")');
                $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
                $done = true;
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('peopledesk_initial_admin_setup')");
        }
    }
} catch (DomainException $exception) {
    $error = $exception->getMessage();
} catch (PDOException $exception) {
    $error = 'Database not ready. Import database/schema.sql and check the database settings in config.php.';
}
?><!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Initial setup | PeopleDesk</title><link rel="stylesheet" href="assets/style.css"></head>
<body class="login-page">
<main class="setup-card">
    <div class="brand-mark">P</div>
    <div class="eyebrow">PEOPLEDESK · FIRST-TIME SETUP</div>
    <?php if ($done): ?>
        <h1>Setup complete</h1>
        <p><?= isset($count) && $count > 0 ? 'An administrator account already exists.' : 'Your administrator account is ready.' ?></p>
        <a class="button primary wide" href="login.php">Continue to sign in →</a>
    <?php else: ?>
        <h1>Create your administrator</h1>
        <p>This creates the first account with full HRIS access.</p>
        <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="stack-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <label>Username<input name="username" required autocomplete="username"></label>
            <label>Password <span class="muted">(at least 10 characters)</span>
                <span class="password-field">
                    <input type="password" name="password" required minlength="10" autocomplete="new-password">
                    <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false">Show</button>
                </span>
            </label>
            <button class="button primary wide">Create admin account →</button>
        </form>
    <?php endif; ?>
</main>
<script src="assets/password-toggle.js" defer></script>
</body>
</html>
