<?php
/**
 * "Choose a new password", shared by the three roles (issue #10). Each role's password.php sets:
 *   $role    'employee', 'scheduler' or 'admin'
 *   $home    where to go once the password is changed, and the "back" link
 *   $login   where to send someone who isn't signed in
 *   $assets  the path from that page to public/assets
 * and then includes this file.
 */
require_once __DIR__ . '/functions.php';

$account = match ($role) {
    'employee' => currentEmployee(),
    'scheduler' => currentScheduler(),
    'admin' => currentAdmin(),
};
if ($account === null) {
    header('Location: ' . $login);
    exit;
}

$table = ACCOUNT_TABLES[$role];
$mustChange = !empty($account['must_change_password']);
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['new_password'] ?? '');
    $confirmation = (string) ($_POST['confirm_password'] ?? '');

    $stmt = db()->prepare("SELECT password_hash FROM $table WHERE id = ?");
    $stmt->execute([$account['id']]);
    $hash = (string) $stmt->fetchColumn();

    // Someone at an unattended, signed-in screen can't guess the current password at full speed either.
    $throttle = 'password-change:' . $account['id'];
    $wait = signInWaitSeconds($role, $throttle);
    if ($wait > 0) {
        $error = signInWaitMessage($wait);
    } elseif (!password_verify($current, $hash)) {
        recordSignInFailure($role, $throttle);
        $error = t('current_password_wrong');
    } elseif (($problem = passwordProblem($new, $confirmation)) !== null) {
        $error = sprintf(t($problem), PASSWORD_MIN_LENGTH);
    } elseif (password_verify($new, $hash)) {
        $error = t('password_same_as_current');
    } else {
        setAccountPassword($role, (int) $account['id'], $new, false);
        session_regenerate_id(true);
        flash(t('password_changed'));
        header('Location: ' . $home);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= currentLang() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= t('change_password') ?></title>
    <link rel="stylesheet" href="<?= e($assets) ?>/style.css">
</head>
<body>
<header>
    <div class="header-content">
        <div class="logo"><span>🔑</span><span><?= t('change_password') ?></span></div>
        <div class="actions"><?= langSwitcher() ?></div>
    </div>
</header>
<div class="auth-container">
    <div class="card">
        <h2 class="card-title"><?= t($mustChange ? 'choose_your_password' : 'change_password') ?></h2>
        <?php if ($mustChange): ?>
            <p class="hint" style="margin-bottom:1rem;"><?= t('must_change_password_hint') ?></p>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post">
            <?= csrfField() ?>
            <div class="form-group">
                <label for="current_password"><?= t($mustChange ? 'temporary_password' : 'current_password') ?></label>
                <input type="password" name="current_password" id="current_password" required autocomplete="current-password">
            </div>
            <div class="form-group">
                <label for="new_password"><?= t('new_password') ?></label>
                <input type="password" name="new_password" id="new_password" required minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password">
                <div class="hint" style="margin-top:.35rem;"><?= e(sprintf(t('password_rules'), PASSWORD_MIN_LENGTH)) ?></div>
            </div>
            <div class="form-group">
                <label for="confirm_password"><?= t('confirm_password') ?></label>
                <input type="password" name="confirm_password" id="confirm_password" required autocomplete="new-password">
            </div>
            <button class="btn btn-primary btn-block" type="submit"><?= t('save_password') ?></button>
        </form>
        <?php if (!$mustChange): ?>
            <p class="text-center" style="margin-top:1rem;"><a href="<?= e($home) ?>"><?= t('back') ?></a></p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
