<?php
/**
 * First run (issue #10): with no administrator in the database, this page creates one. Once an
 * administrator exists it only redirects to the login, so it can't be used to add another.
 * Open it right after installing: until then, whoever reaches the app first could claim it.
 */
require_once __DIR__ . '/../../includes/functions.php';

function adminExists(): bool
{
    return (int) db()->query("SELECT COUNT(*) FROM admin_users")->fetchColumn() > 0;
}

if (adminExists()) {
    header('Location: login.php');
    exit;
}

$error = null;
$username = trim((string) ($_POST['username'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    $problem = passwordProblem($password, (string) ($_POST['confirm_password'] ?? ''));

    if (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $username)) {
        $error = t('username_rules');
    } elseif ($problem !== null) {
        $error = sprintf(t($problem), PASSWORD_MIN_LENGTH);
    } else {
        // The write lock first: of two setups sent at once, only the first creates an administrator.
        db()->exec('BEGIN IMMEDIATE');
        if (adminExists()) {
            db()->exec('ROLLBACK');
            header('Location: login.php');
            exit;
        }
        db()->prepare("INSERT INTO admin_users (username, password_hash, created_at) VALUES (?, ?, ?)")
            ->execute([$username, password_hash($password, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
        $id = (int) db()->lastInsertId();
        db()->exec('COMMIT');

        signIn('admin', ['admin_user_id' => $id]);
        flash(t('setup_done'));
        header('Location: dashboard.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= currentLang() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= t('setup_title') ?></title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<header>
    <div class="header-content">
        <div class="logo"><span>🛠️</span><span><?= e(t('app_name')) ?></span></div>
        <div class="actions"><?= langSwitcher() ?></div>
    </div>
</header>
<div class="auth-container">
    <div class="card">
        <h2 class="card-title"><?= t('setup_title') ?></h2>
        <p class="hint" style="margin-bottom:1rem;"><?= t('setup_hint') ?></p>
        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post">
            <?= csrfField() ?>
            <div class="form-group">
                <label for="username"><?= t('username') ?></label>
                <input type="text" name="username" id="username" required value="<?= e($username) ?>" autocomplete="username">
            </div>
            <div class="form-group">
                <label for="password"><?= t('password') ?></label>
                <input type="password" name="password" id="password" required minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password">
                <div class="hint" style="margin-top:.35rem;"><?= e(sprintf(t('password_rules'), PASSWORD_MIN_LENGTH)) ?></div>
            </div>
            <div class="form-group">
                <label for="confirm_password"><?= t('confirm_password') ?></label>
                <input type="password" name="confirm_password" id="confirm_password" required autocomplete="new-password">
            </div>
            <button class="btn btn-primary btn-block" type="submit"><?= t('setup_create') ?></button>
        </form>
    </div>
</div>
</body>
</html>
