<?php require_once __DIR__ . '/../includes/lang.php'; ?>
<!DOCTYPE html>
<html lang="<?= currentLang() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= t('portal_title') ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="login-bg">
    <div class="corner-lang">
        <?= langSwitcher('light') ?>
    </div>
    <div class="container portal">
        <div class="portal-header">
            <h1>🏢 <?= t('app_name') ?></h1>
            <p><?= t('portal_subtitle') ?></p>
            <h2><?= t('select_role') ?></h2>
        </div>
        
        <div class="role-cards">
            <a href="empleado.php" class="role-card">
                <div class="role-icon">🧑‍💻</div>
                <div class="role-title"><?= t('role_employee') ?></div>
                <div class="role-desc"><?= t('role_employee_desc') ?></div>
                <span class="btn btn-primary btn-block"><?= t('enter_as_employee') ?></span>
            </a>
            
            <a href="scheduler/login.php" class="role-card">
                <div class="role-icon">📅</div>
                <div class="role-title"><?= t('role_scheduler') ?></div>
                <div class="role-desc"><?= t('role_scheduler_desc') ?></div>
                <span class="btn btn-success btn-block"><?= t('enter_as_scheduler') ?></span>
            </a>
            
            <a href="admin/login.php" class="role-card">
                <div class="role-icon">⚙️</div>
                <div class="role-title"><?= t('role_admin') ?></div>
                <div class="role-desc"><?= t('role_admin_desc') ?></div>
                <span class="btn btn-secondary btn-block"><?= t('enter_as_admin') ?></span>
            </a>
        </div>
    </div>
</body>
</html>