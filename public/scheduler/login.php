<?php
require_once __DIR__ . '/../../includes/functions.php';

if (currentScheduler() !== null) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = normalizeEmail($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare("SELECT * FROM scheduler_users WHERE email = ? COLLATE NOCASE LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    $error = attemptSignIn('scheduler', $email, $user, $password, t('incorrect_credentials')) ?? '';
    if ($error === '') {
        signIn('scheduler', ['scheduler_id' => $user['id']]);
        header('Location: index.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= currentLang() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= t('scheduler_access') ?></title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body class="login-bg">
    <div style="position: absolute; top: 15px; right: 20px;">
        <?= langSwitcher('light') ?>
    </div>
    <div class="login-container">
        <h2 style="text-align:center;">📅 <?= t('scheduler_access') ?></h2>
        <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="post">
            <?= csrfField() ?>
            <div class="form-group">
                <label><?= t('email') ?></label>
                <input type="email" name="email" required placeholder="scheduler@example.com">
            </div>
            <div class="form-group">
                <label><?= t('password') ?></label>
                <input type="password" name="password" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block"><?= t('enter_btn') ?></button>
        </form>
    </div>
</body>
</html>