<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/lang.php';
$admin = requireAdmin();

$messageEmp = null;          // shown in the Employee Management card
$messageEmpType = 'success';
$messageSched = null;        // shown in the Scheduler Accounts card
$messageSchedType = 'success';
$temporary = null;           // a new temporary password, shown once on this page and never stored as text

// A place's radius in meters: under 20 no phone is precise enough, and over 50 km it checks nothing.
const MIN_PLACE_RADIUS = 20;
const MAX_PLACE_RADIUS = 50000;

// Back to the dashboard after a delete, keeping the filters the admin was looking at.
function redirectToDashboard(array $flag): never
{
    $filters = array_intersect_key($_GET, array_flip(['date', 'employee', 'type', 'area', 'page']));
    header('Location: dashboard.php?' . http_build_query($filters + $flag));
    exit;
}

// Deletes are POST forms with the CSRF token (checked in functions.php), never GET links:
// a link can be triggered by any page the admin visits, by an <img> tag or by a link prefetcher.
$postAction = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['action'] ?? '') : '';

// Accounts (issue #10). The administrator never types or sees anyone's own password: a new or reset
// account gets a temporary one, shown once here, and its owner chooses their own at the next sign-in.
function newAccountEmail(string $table, string $email): string
{
    $email = normalizeEmail($email);
    if ($email === '') {
        throw new UserFacingException(t('all_fields_required'));
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new UserFacingException(t('email_invalid'));
    }
    $check = db()->prepare("SELECT COUNT(*) FROM $table WHERE email = ? COLLATE NOCASE");
    $check->execute([$email]);
    if ($check->fetchColumn() > 0) {
        throw new UserFacingException(t('email_already_exists'));
    }
    return $email;
}

// --- LÓGICA: AGREGAR NUEVO EMPLEADO ---
if ($postAction === 'add_employee') {
    try {
        $name = trim($_POST['emp_name'] ?? '');
        if ($name === '') {
            throw new UserFacingException(t('all_fields_required'));
        }
        $password = temporaryPassword();
        // An email whose access was removed comes back as the same employee, with their history.
        $removed = db()->prepare("SELECT id FROM employees WHERE email = ? COLLATE NOCASE AND active = 0");
        $removed->execute([normalizeEmail($_POST['emp_email'] ?? '')]);
        if ($removedId = $removed->fetchColumn()) {
            db()->prepare("UPDATE employees SET full_name = ?, active = 1 WHERE id = ?")->execute([$name, $removedId]);
            setAccountPassword('employee', (int) $removedId, $password, true);
            $email = normalizeEmail($_POST['emp_email']);
            $messageEmp = sprintf(t('employee_reactivated'), $name);
        } else {
            $email = newAccountEmail('employees', $_POST['emp_email'] ?? '');
            db()->prepare("INSERT INTO employees (full_name, email, password_hash, must_change_password, created_at) VALUES (?, ?, ?, 1, ?)")
                ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
            $messageEmp = sprintf(t('employee_created'), $name);
        }
        $temporary = ['for' => $email, 'password' => $password];
    } catch (UserFacingException $e) { // anything else reaches showUnexpectedError()
        $messageEmp = $e->getMessage();
        $messageEmpType = 'error';
    }
}

if ($postAction === 'reset_employee_password') {
    $stmt = db()->prepare("SELECT id, full_name, email FROM employees WHERE id = ? AND active = 1");
    $stmt->execute([(int) ($_POST['id'] ?? 0)]);
    if ($emp = $stmt->fetch()) {
        $password = temporaryPassword();
        setAccountPassword('employee', (int) $emp['id'], $password, true);
        $messageEmp = sprintf(t('password_reset_done'), $emp['full_name']);
        $temporary = ['for' => $emp['email'], 'password' => $password];
    }
}

if ($postAction === 'add_scheduler') {
    try {
        $email = newAccountEmail('scheduler_users', $_POST['sched_email'] ?? '');
        $password = temporaryPassword();
        db()->prepare("INSERT INTO scheduler_users (email, password_hash, must_change_password, created_at) VALUES (?, ?, 1, ?)")
            ->execute([$email, password_hash($password, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
        $messageSched = sprintf(t('scheduler_created'), $email);
        $temporary = ['for' => $email, 'password' => $password];
    } catch (UserFacingException $e) { // anything else reaches showUnexpectedError()
        $messageSched = $e->getMessage();
        $messageSchedType = 'error';
    }
}

if ($postAction === 'reset_scheduler_password') {
    $stmt = db()->prepare("SELECT id, email FROM scheduler_users WHERE id = ?");
    $stmt->execute([(int) ($_POST['id'] ?? 0)]);
    if ($sched = $stmt->fetch()) {
        $password = temporaryPassword();
        setAccountPassword('scheduler', (int) $sched['id'], $password, true);
        $messageSched = sprintf(t('password_reset_done'), $sched['email']);
        $temporary = ['for' => $sched['email'], 'password' => $password];
    }
}

if ($postAction === 'delete_scheduler') {
    db()->prepare("DELETE FROM scheduler_users WHERE id = ?")->execute([(int) ($_POST['id'] ?? 0)]);
    redirectToDashboard(['deleted_scheduler' => 1]);
}

// --- Remove an employee's access (issue #20) ---
// The employee is deactivated, not deleted: their punches keep pointing at them, so the history still
// shows who they were, and adding the same email again brings them back. Their shifts from today on go.
if ($postAction === 'delete_employee') {
    $id = (int) ($_POST['id'] ?? 0);
    db()->prepare("UPDATE employees SET active = 0 WHERE id = ?")->execute([$id]);
    db()->prepare("DELETE FROM schedules WHERE employee_id = ? AND schedule_date >= ?")->execute([$id, appDate()]);
    redirectToDashboard(['deleted_emp' => 1]);
}

// --- Allowed places (issue #42) ---
$messagePlace = null; // a refused place, shown in its card with what was typed
if ($postAction === 'add_place') {
    $placeName = trim((string) ($_POST['place_name'] ?? ''));
    $coordinates = parseCoordinates((string) ($_POST['place_coordinates'] ?? ''));
    $radius = filter_var($_POST['place_radius'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => MIN_PLACE_RADIUS, 'max_range' => MAX_PLACE_RADIUS]]);
    if ($placeName === '' || mb_strlen($placeName) > 60) {
        $messagePlace = t('place_name_invalid');
    } elseif ($coordinates === null) {
        $messagePlace = t('place_coordinates_invalid');
    } elseif ($radius === false) {
        $messagePlace = sprintf(t('place_radius_invalid'), MIN_PLACE_RADIUS, MAX_PLACE_RADIUS);
    } else {
        db()->prepare("INSERT INTO places (name, latitude, longitude, radius_m, created_at) VALUES (?, ?, ?, ?, ?)")
            ->execute([$placeName, (float) $coordinates['latitude'], (float) $coordinates['longitude'], $radius, date('Y-m-d H:i:s')]);
        flash(sprintf(t('place_added'), $placeName));
        redirectToDashboard([]);
    }
}

if ($postAction === 'delete_place') {
    db()->prepare("DELETE FROM places WHERE id = ?")->execute([(int) ($_POST['id'] ?? 0)]);
    flash(t('place_deleted'));
    redirectToDashboard([]);
}

// --- LÓGICA: ELIMINAR REGISTRO DE ASISTENCIA ---
if ($postAction === 'delete_record') {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = db()->prepare("SELECT photo_path FROM attendance_records WHERE id = ?");
    $stmt->execute([$id]);
    $record = $stmt->fetch();
    if ($record) {
        $filePath = BASE_PATH . '/' . $record['photo_path'];
        if (is_file($filePath)) {
            @unlink($filePath);
        }
        $deleteStmt = db()->prepare("DELETE FROM attendance_records WHERE id = ?");
        $deleteStmt->execute([$id]);
    }
    redirectToDashboard(['deleted' => 1]);
}

// Extraer datos para las vistas
$date = $_GET['date'] ?? appDate();
$employee = $_GET['employee'] ?? '';
$type = $_GET['type'] ?? '';
$area = ($_GET['area'] ?? '') === 'outside' ? 'outside' : '';
// Detailed records, one page at a time (issue #23); the counts come from SQL, not from the rows.
const RECORDS_PER_PAGE = 50;
$counts = countFilteredRecords($date, $employee, $type, $area);
$pages = max(1, (int) ceil($counts['records'] / RECORDS_PER_PAGE));
$page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
$records = getFilteredRecords($date, $employee, $type, null, RECORDS_PER_PAGE, ($page - 1) * RECORDS_PER_PAGE, $area);
$pageLink = fn (int $to): string => 'dashboard.php?' . http_build_query(['date' => $date, 'employee' => $employee, 'type' => $type, 'area' => $area, 'page' => $to]);
$employees = getEmployees();
$summary = getDailySummary($date, $employee);

// Extraer lista de empleados con acceso al sistema
$dbEmployees = db()->query("SELECT id, full_name, email FROM employees WHERE active = 1 ORDER BY full_name ASC, email ASC")->fetchAll();
$dbSchedulers = db()->query("SELECT id, email FROM scheduler_users ORDER BY email ASC")->fetchAll();
$places = allowedPlaces();

// Failed administrator sign-ins in the last 24 hours (issue #21), from any address.
$failedAdmin = db()->prepare("SELECT COUNT(*) FROM login_failures WHERE role = 'admin' AND subject NOT LIKE 'password-change:%' AND failed_at > ?");
$failedAdmin->execute([time() - 24 * 3600]);
$failedAdminSignIns = (int) $failedAdmin->fetchColumn();

// Estadísticas
$totalEmployees = $counts['people'];
$presentTodayStmt = db()->prepare("SELECT COUNT(DISTINCT COALESCE('id:' || employee_id, 'name:' || full_name)) FROM attendance_records WHERE record_date = ? AND record_type = 'entrada'");
$presentTodayStmt->execute([appDate()]);
$presentToday = (int) $presentTodayStmt->fetchColumn();

// Average hours per employee and day, over the days with at least one finished shift.
$worked = array_filter(array_column($summary, 'minutes'));
$avgHours = $worked ? round(array_sum($worked) / count($worked) / 60, 1) . 'h' : '0h';
?>
<!DOCTYPE html>
<html lang="<?= currentLang() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= t('admin_panel_title') ?></title>
    <link rel="stylesheet" href="../assets/style.css">
    <script src="../assets/app.js" defer></script>
</head>
<body>
<header>
    <div class="header-content">
        <div class="logo"><span>📊</span><span><?= t('admin_panel_title') ?></span></div>
        <div class="actions">
            <span class="role-badge"><?= t('user_label') ?> <?= e($admin['username']) ?></span>
            <?= langSwitcher() ?>
            <a class="logout-link" href="password.php"><?= t('change_password') ?></a>
            <a class="logout-link" href="logout.php"><?= t('logout') ?></a>
        </div>
    </div>
</header>
<div class="container">
    <?= flashHtml() ?>
    <?php if ($failedAdminSignIns > 0): ?>
        <div class="alert alert-warning"><?= e(sprintf(t($failedAdminSignIns === 1 ? 'failed_admin_signins_one' : 'failed_admin_signins'), $failedAdminSignIns)) ?></div>
    <?php endif; ?>
    <?php if ($temporary): ?>
        <div class="alert alert-warning temp-password">
            <?= e(sprintf(t('temporary_password_for'), $temporary['for'])) ?>
            <code><?= e($temporary['password']) ?></code>
            <div class="small"><?= t('temporary_password_hint') ?></div>
        </div>
    <?php endif; ?>
    <?php if (!empty($_GET['deleted_scheduler'])): ?>
        <div class="alert alert-success"><?= t('scheduler_deleted') ?></div>
    <?php endif; ?>
    <?php if (!empty($_GET['deleted'])): ?>
        <div class="alert alert-success"><?= t('record_deleted') ?></div>
    <?php endif; ?>
    <?php if (!empty($_GET['deleted_emp'])): ?>
        <div class="alert alert-success"><?= t('employee_access_deleted') ?></div>
    <?php endif; ?>

    <div class="top-actions">
        <div class="hint"><?= t('timezone_notice') ?> (<strong><?= e(APP_TIMEZONE) ?></strong>).</div>
        <div class="actions">
            <a class="btn btn-secondary" href="export.php?date=<?= urlencode($date) ?>&employee=<?= urlencode($employee) ?>&type=<?= urlencode($type) ?>&area=<?= urlencode($area) ?>"><?= t('export_csv') ?></a>
            <a class="btn btn-primary" href="../index.php"><?= t('view_public_portal') ?></a>
        </div>
    </div>

    <div class="card" style="border-left: 4px solid var(--primary);">
        <h2 class="card-title"><?= t('employee_management') ?></h2>
        <?php if ($messageEmp): ?>
            <div class="alert alert-<?= $messageEmpType === 'success' ? 'success' : 'error' ?>"><?= e($messageEmp) ?></div>
        <?php endif; ?>
        
        <div class="grid-2">
            <div>
                <h3 style="margin-bottom: 1rem; font-size: 1rem;"><?= t('add_new_employee') ?></h3>
                <form method="post">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_employee">
                    <div class="form-group">
                        <label><?= t('full_name') ?></label>
                        <input type="text" name="emp_name" required placeholder="<?= t('name_placeholder') ?>">
                    </div>
                    <div class="form-group">
                        <label><?= t('email_user') ?></label>
                        <input type="email" name="emp_email" required placeholder="user@example.com">
                    </div>
                    <p class="hint" style="margin-bottom:1rem;"><?= t('temporary_password_note') ?></p>
                    <button class="btn btn-success btn-block" type="submit"><?= t('create_access') ?></button>
                </form>
            </div>
            <div>
                <h3 style="margin-bottom: 1rem; font-size: 1rem;"><?= t('active_employees') ?></h3>
                <div class="table-container" style="max-height: 280px; overflow-y: auto;">
                    <table>
                        <thead>
                            <tr>
                                <th><?= t('name') ?></th>
                                <th><?= t('email_col') ?></th>
                                <th><?= t('action') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$dbEmployees): ?>
                                <tr><td colspan="3" class="text-center"><?= t('no_employees') ?></td></tr>
                            <?php else: ?>
                                <?php foreach ($dbEmployees as $emp): ?>
                                    <tr>
                                        <td><strong><?= e($emp['full_name']) ?></strong></td>
                                        <td class="small"><?= e($emp['email']) ?></td>
                                        <td class="row-actions">
                                            <form method="post" class="inline-form">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="reset_employee_password">
                                                <input type="hidden" name="id" value="<?= (int)$emp['id'] ?>">
                                                <button class="btn btn-secondary small" type="submit" data-confirm="<?= e(sprintf(t('confirm_reset_password'), $emp['full_name'])) ?>"><?= t('reset_password') ?></button>
                                            </form>
                                            <form method="post" class="inline-form">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete_employee">
                                                <input type="hidden" name="id" value="<?= (int)$emp['id'] ?>">
                                                <button class="btn btn-danger small" type="submit" data-confirm="<?= e(t('confirm_delete_employee')) ?>"><?= t('delete_btn') ?></button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card" style="border-left: 4px solid var(--success);">
        <h2 class="card-title"><?= t('scheduler_accounts') ?></h2>
        <?php if ($messageSched): ?>
            <div class="alert alert-<?= $messageSchedType === 'success' ? 'success' : 'error' ?>"><?= e($messageSched) ?></div>
        <?php endif; ?>
        <div class="grid-2">
            <div>
                <h3 style="margin-bottom: 1rem; font-size: 1rem;"><?= t('add_scheduler') ?></h3>
                <form method="post">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_scheduler">
                    <div class="form-group">
                        <label><?= t('email_user') ?></label>
                        <input type="email" name="sched_email" required placeholder="scheduler@example.com">
                    </div>
                    <p class="hint" style="margin-bottom:1rem;"><?= t('temporary_password_note') ?></p>
                    <button class="btn btn-success btn-block" type="submit"><?= t('create_access') ?></button>
                </form>
            </div>
            <div>
                <div class="table-container" style="max-height: 280px; overflow-y: auto;">
                    <table>
                        <thead>
                            <tr>
                                <th><?= t('email_col') ?></th>
                                <th><?= t('action') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$dbSchedulers): ?>
                                <tr><td colspan="2" class="text-center"><?= t('no_schedulers') ?></td></tr>
                            <?php endif; ?>
                            <?php foreach ($dbSchedulers as $sched): ?>
                                <tr>
                                    <td class="small"><?= e($sched['email']) ?></td>
                                    <td class="row-actions">
                                        <form method="post" class="inline-form">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="reset_scheduler_password">
                                            <input type="hidden" name="id" value="<?= (int)$sched['id'] ?>">
                                            <button class="btn btn-secondary small" type="submit" data-confirm="<?= e(sprintf(t('confirm_reset_password'), $sched['email'])) ?>"><?= t('reset_password') ?></button>
                                        </form>
                                        <form method="post" class="inline-form">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete_scheduler">
                                            <input type="hidden" name="id" value="<?= (int)$sched['id'] ?>">
                                            <button class="btn btn-danger small" type="submit" data-confirm="<?= e(t('confirm_delete_scheduler')) ?>"><?= t('delete_btn') ?></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-accent">
        <h2 class="card-title"><?= t('allowed_places') ?></h2>
        <?php if ($messagePlace): ?>
            <div class="alert alert-error"><?= e($messagePlace) ?></div>
        <?php endif; ?>
        <p class="hint places-mode"><?= t(!$places ? 'places_none_mode' : (GEOFENCE_REFUSE ? 'places_refuse_mode' : 'places_flag_mode')) ?></p>
        <div class="grid-2">
            <div>
                <form method="post">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_place">
                    <div class="form-group">
                        <label for="place_name"><?= t('place_name') ?></label>
                        <input type="text" name="place_name" id="place_name" required maxlength="60" placeholder="<?= e(t('place_name_placeholder')) ?>" value="<?= $messagePlace ? e((string) ($_POST['place_name'] ?? '')) : '' ?>">
                    </div>
                    <div class="form-group">
                        <label for="place_coordinates"><?= t('place_coordinates') ?></label>
                        <input type="text" name="place_coordinates" id="place_coordinates" required placeholder="39.7392, -104.9903" value="<?= $messagePlace ? e((string) ($_POST['place_coordinates'] ?? '')) : '' ?>">
                        <div class="hint hint-below" id="place_location_status" role="status"><?= t('place_coordinates_hint') ?></div>
                        <button class="btn btn-secondary small use-location" type="button" data-fill-location="place_coordinates" data-status="place_location_status"
                            data-geo-waiting="<?= e(t('getting_location')) ?>" data-geo-captured="<?= e(t('place_location_captured')) ?>"
                            data-geo-error="<?= e(t('geo_error')) ?>" data-geo-unsupported="<?= e(t('geo_unsupported')) ?>"><?= t('use_my_location') ?></button>
                    </div>
                    <div class="form-group">
                        <label for="place_radius"><?= t('place_radius') ?></label>
                        <input type="number" name="place_radius" id="place_radius" required min="<?= MIN_PLACE_RADIUS ?>" max="<?= MAX_PLACE_RADIUS ?>" value="<?= $messagePlace ? e((string) ($_POST['place_radius'] ?? '')) : '150' ?>">
                    </div>
                    <button class="btn btn-success btn-block" type="submit"><?= t('add_place') ?></button>
                </form>
            </div>
            <div>
                <div class="table-container places-table">
                    <table>
                        <thead>
                            <tr>
                                <th><?= t('place_name') ?></th>
                                <th><?= t('radius_col') ?></th>
                                <th><?= t('action') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$places): ?>
                                <tr><td colspan="3" class="text-center"><?= t('no_places') ?></td></tr>
                            <?php endif; ?>
                            <?php foreach ($places as $place): ?>
                                <tr>
                                    <td><strong><?= e($place['name']) ?></strong><br><a class="small" href="<?= e(mapUrl((string) $place['latitude'], (string) $place['longitude'])) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('view_map')) ?></a></td>
                                    <td><?= e(formatDistance((int) $place['radius_m'])) ?></td>
                                    <td class="row-actions">
                                        <form method="post" class="inline-form">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete_place">
                                            <input type="hidden" name="id" value="<?= (int) $place['id'] ?>">
                                            <button class="btn btn-danger small" type="submit" data-confirm="<?= e(sprintf(t('confirm_delete_place'), $place['name'])) ?>"><?= t('delete_btn') ?></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="stats-grid">
        <div class="stat-card"><div class="stat-number"><?= $totalEmployees ?></div><div class="stat-label"><?= t('total_filtered') ?></div></div>
        <div class="stat-card"><div class="stat-number"><?= $presentToday ?></div><div class="stat-label"><?= t('present_today') ?></div></div>
        <div class="stat-card"><div class="stat-number"><?= e($avgHours) ?></div><div class="stat-label"><?= t('avg_hours') ?></div></div>
    </div>

    <div class="card">
        <h2 class="card-title"><?= t('attendance_filters') ?></h2>
        <form method="get" class="filters">
            <div>
                <label for="date"><?= t('date') ?></label>
                <input type="date" name="date" id="date" value="<?= e($date) ?>">
            </div>
            <div>
                <label for="employee"><?= t('employee') ?></label>
                <select name="employee" id="employee">
                    <option value=""><?= t('all') ?></option>
                    <?php foreach ($employees as $emp): ?>
                        <option value="<?= e($emp['value']) ?>" <?= $employee === $emp['value'] ? 'selected' : '' ?>><?= e($emp['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="type"><?= t('type') ?></label>
                <select name="type" id="type">
                    <option value=""><?= t('all') ?></option>
                    <option value="entrada" <?= $type === 'entrada' ? 'selected' : '' ?>><?= t('clock_in') ?></option>
                    <option value="salida" <?= $type === 'salida' ? 'selected' : '' ?>><?= t('clock_out') ?></option>
                </select>
            </div>
            <div>
                <label for="area"><?= t('location') ?></label>
                <select name="area" id="area">
                    <option value=""><?= t('all') ?></option>
                    <option value="outside" <?= $area === 'outside' ? 'selected' : '' ?>><?= t('outside_filter') ?></option>
                </select>
            </div>
            <div>
                <button class="btn btn-primary btn-block" type="submit"><?= t('apply_filters') ?></button>
            </div>
        </form>
    </div>

    <div class="card">
        <h2 class="card-title"><?= t('daily_summary') ?></h2>
        <?php if (!$summary): ?>
            <p class="hint text-center"><?= t('no_records_date') ?></p>
        <?php else: ?>
            <?php foreach ($summary as $item): ?>
                <div class="employee-card">
                    <div class="employee-avatar"><?= e(mb_strtoupper(mb_substr($item['name'], 0, 1))) ?></div>
                    <div>
                        <strong><?= e($item['name']) ?></strong><br>
                        <span class="hint"><?= $date === '' ? e($item['date']) . ' · ' : '' ?><?= e(recordCount((int) $item['count'])) ?></span>
                        <?php if ($item['open'] !== null): ?>
                            <br><span class="badge badge-entrada"><?= e(sprintf(t('open_since'), $item['open'])) ?></span>
                        <?php endif; ?>
                        <?php if ($item['unmatched_out'] > 0): ?>
                            <br><span class="badge badge-salida"><?= e(sprintf(t($item['unmatched_out'] === 1 ? 'unmatched_out_one' : 'unmatched_out'), $item['unmatched_out'])) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="actions">
                        <div><div class="time-main"><?= e($item['first_in'] ?? '--:--') ?></div><div class="time-label"><?= t('first_clock_in') ?></div></div>
                        <div><div class="time-main"><?= e($item['last_out'] ?? '--:--') ?><?= $item['last_out_date'] !== null && $item['last_out_date'] !== $item['date'] ? ' <small title="' . e($item['last_out_date']) . '">(+1)</small>' : '' ?></div><div class="time-label"><?= t('last_clock_out') ?></div></div>
                        <div><div class="time-main"><?= $item['minutes'] > 0 || $item['last_out'] !== null ? e(formatMinutes($item['minutes'])) : '--' ?></div><div class="time-label"><?= t('time_worked') ?></div></div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2 class="card-title"><?= t('detailed_records') ?></h2>
        <div class="table-container">
            <table>
                <thead>
                <tr>
                    <th><?= t('employee') ?></th>
                    <th><?= t('type') ?></th>
                    <th><?= t('date') ?></th>
                    <th><?= t('time') ?></th>
                    <th><?= t('location') ?></th>
                    <th><?= t('photo') ?></th>
                    <th><?= t('actions') ?></th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$records): ?>
                    <tr><td colspan="7" class="text-center"><?= t('no_records') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($records as $record): ?>
                        <tr>
                            <td><?= e($record['full_name']) ?></td>
                            <td><span class="badge badge-<?= e($record['record_type']) ?>"><?= e(recordTypeLabel($record['record_type'])) ?></span></td>
                            <td><?= e($record['record_date']) ?></td>
                            <td><?= e($record['record_time']) ?></td>
                            <td>
                                <?= locationCell($record) ?>
                            </td>
                            <td><a href="../photo.php?id=<?= (int)$record['id'] ?>" target="_blank"><img src="../photo.php?id=<?= (int)$record['id'] ?>" class="photo-thumb" alt="<?= t('photo') ?>" width="54" height="54" loading="lazy" decoding="async"></a></td>
                            <td>
                                <form method="post" class="inline-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete_record">
                                    <input type="hidden" name="id" value="<?= (int)$record['id'] ?>">
                                    <button class="btn btn-danger small" type="submit" data-confirm="<?= e(t('confirm_delete_record')) ?>"><?= t('delete') ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($counts['records'] > 0): ?>
            <nav class="pagination" aria-label="<?= e(t('detailed_records')) ?>">
                <?php if ($page > 1): ?><a class="btn btn-secondary" href="<?= e($pageLink($page - 1)) ?>"><?= t('page_previous') ?></a><?php else: ?><span></span><?php endif; ?>
                <span class="hint"><?= e(sprintf(t('pagination_showing'), ($page - 1) * RECORDS_PER_PAGE + 1, ($page - 1) * RECORDS_PER_PAGE + count($records), recordCount($counts['records']))) ?></span>
                <?php if ($page < $pages): ?><a class="btn btn-secondary" href="<?= e($pageLink($page + 1)) ?>"><?= t('page_next') ?></a><?php else: ?><span></span><?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
</div>
</body>
</html>