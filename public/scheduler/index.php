<?php
require_once __DIR__ . '/../../includes/functions.php';

$scheduler = requireScheduler();

$pdo = db();

// Active employees, for the picker and to check the one a save names (shifts belong to an id, issue #20).
$employees = getEmployees(true);
$employeesById = array_column($employees, null, 'id');

// The week shown: the one holding week_date, or today's when that isn't a real date (issue #19).
$selectedDate = (string) ($_POST['week_date'] ?? $_GET['week_date'] ?? '');
$week = weekOf($selectedDate);
if ($week === null) {
    $selectedDate = appDate();
    $week = weekOf($selectedDate);
}
$sunday = $week[0];
$selectedEmp = (int) ($_POST['employee_id'] ?? $_GET['employee_id'] ?? 0);
$error = null;
$submitted = null; // a refused week, shown again as it was typed

// Save a week: checked whole, then saved whole in one transaction, or not at all (issue #19).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_schedule') {
    if (!isset($employeesById[$selectedEmp])) {
        $error = t('schedule_unknown_employee');
    } else {
        [$days, $problem] = parseWeekSchedule($week, $_POST['dates'] ?? [], $_POST['starts'] ?? [], $_POST['ends'] ?? [], $_POST['offs'] ?? []);
        if ($problem !== null) {
            [$key, $date] = $problem;
            $dayName = [t('day_sunday'), t('day_monday'), t('day_tuesday'), t('day_wednesday'), t('day_thursday'), t('day_friday'), t('day_saturday')][array_search($date, $week, true)];
            $error = sprintf(t($key), "$dayName $date");
            $submitted = $_POST;
        } else {
            $now = date('Y-m-d H:i:s');
            $save = $pdo->prepare("REPLACE INTO schedules (employee_id, schedule_date, start_time, end_time, is_off, created_at) VALUES (?, ?, ?, ?, ?, ?)");
            $clear = $pdo->prepare("DELETE FROM schedules WHERE employee_id = ? AND schedule_date = ?");
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                foreach ($days as $date => $day) {
                    if ($day === null) {
                        $clear->execute([$selectedEmp, $date]);
                    } else {
                        $save->execute([$selectedEmp, $date, $day['start'] ?? null, $day['end'] ?? null, $day['off'] ? 1 : 0, $now]);
                    }
                }
                $pdo->exec('COMMIT');
            } catch (Throwable $e) {
                $pdo->exec('ROLLBACK');
                throw $e;
            }
            // Post/Redirect/Get: a refresh reloads the week instead of saving it again.
            flash(sprintf(t('schedule_updated'), $employeesById[$selectedEmp]['label']));
            header('Location: index.php?' . http_build_query(['employee_id' => $selectedEmp, 'week_date' => $selectedDate]));
            exit;
        }
    }
}

if (!isset($employeesById[$selectedEmp])) {
    $selectedEmp = (int) ($employees[0]['id'] ?? 0);
}

// Cargar los horarios si ya existen en la base de datos para esa semana
$existingSchedules = [];
if ($submitted !== null) {
    foreach ($week as $i => $date) {
        $existingSchedules[$date] = ['start_time' => (string) ($submitted['starts'][$i] ?? ''),
            'end_time' => (string) ($submitted['ends'][$i] ?? ''), 'is_off' => !empty($submitted['offs'][$i]) ? 1 : 0];
    }
} elseif ($selectedEmp) {
    $stmtEx = $pdo->prepare("SELECT * FROM schedules WHERE employee_id = ? AND schedule_date BETWEEN ? AND ?");
    $stmtEx->execute([$selectedEmp, $week[0], $week[6]]);
    foreach ($stmtEx->fetchAll() as $row) {
        $existingSchedules[$row['schedule_date']] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= currentLang() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= t('scheduler_panel') ?></title>
    <link rel="stylesheet" href="../assets/style.css">
    <style>
        .schedule-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; margin-top: 20px; }
        .day-card { border: 1px solid #ddd; padding: 10px; border-radius: 8px; background: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.05);}
        .day-card h4 { margin-top: 0; text-align: center; border-bottom: 2px solid var(--primary); padding-bottom: 5px; font-size: 0.9rem;}
        .off-check { margin-top: 10px; text-align: center; font-weight: bold; color: var(--danger); font-size: 0.9rem;}
    </style>
</head>
<body>
<header>
    <div class="header-content">
        <div class="logo"><span>📅</span><span><?= t('scheduler_panel') ?></span></div>
        <div class="actions">
            <span class="role-badge">Scheduler: <?= e($scheduler['email']) ?></span>
            <?= langSwitcher() ?>
            <a class="logout-link" href="password.php"><?= t('change_password') ?></a>
            <a class="logout-link" href="logout.php"><?= t('logout') ?></a>
        </div>
    </div>
</header>
<div class="container">
    <?= flashHtml() ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <div class="card" style="border-left: 4px solid var(--primary);">
        <h2><?= t('select_week_employee') ?></h2>
        <form method="get" class="filters" style="display: flex; gap: 15px; align-items: flex-end;">
            <div style="flex: 1;">
                <label><?= t('employee') ?></label>
                <select name="employee_id" onchange="this.form.submit()">
                    <?php foreach ($employees as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= $selectedEmp === (int) $emp['id'] ? 'selected' : '' ?>><?= e($emp['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 1;">
                <label><?= t('any_date_in_week') ?></label>
                <input type="date" name="week_date" value="<?= e($selectedDate) ?>" onchange="this.form.submit()">
            </div>
        </form>
    </div>

    <div class="card">
        <h2><?= sprintf(t('assign_schedules'), e($sunday)) ?></h2>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_schedule">
            <input type="hidden" name="employee_id" value="<?= $selectedEmp ?>">
            <input type="hidden" name="week_date" value="<?= e($selectedDate) ?>">
            
            <div class="schedule-grid">
                <?php 
                $days = [t('day_sunday'), t('day_monday'), t('day_tuesday'), t('day_wednesday'), t('day_thursday'), t('day_friday'), t('day_saturday')];
                for ($i = 0; $i < 7; $i++): 
                    $currentDate = $week[$i];
                    $data = $existingSchedules[$currentDate] ?? null;
                    $startVal = $data ? $data['start_time'] : '';
                    $endVal = $data ? $data['end_time'] : '';
                    $isOff = $data ? $data['is_off'] : 0;
                ?>
                <div class="day-card <?= $isOff ? 'disabled-card' : '' ?>">
                    <h4><?= $days[$i] ?><br><small style="color:gray;"><?= $currentDate ?></small></h4>
                    <input type="hidden" name="dates[<?= $i ?>]" value="<?= $currentDate ?>">
                    <div class="form-group" style="margin-bottom: 5px;">
                        <label style="font-size: 0.8rem;"><?= t('clock_in') ?></label>
                        <input type="time" name="starts[<?= $i ?>]" value="<?= e($startVal) ?>" <?= $isOff ? 'disabled' : '' ?>>
                    </div>
                    <div class="form-group" style="margin-bottom: 5px;">
                        <label style="font-size: 0.8rem;"><?= t('clock_out') ?></label>
                        <input type="time" name="ends[<?= $i ?>]" value="<?= e($endVal) ?>" <?= $isOff ? 'disabled' : '' ?>>
                    </div>
                    <div class="off-check">
                        <label><input type="checkbox" class="off-toggle" name="offs[<?= $i ?>]" value="1" <?= $isOff ? 'checked' : '' ?>> <?= t('day_off') ?></label>
                    </div>
                </div>
                <?php endfor; ?>
            </div>
            <div style="margin-top: 20px; text-align: right;">
                <button type="submit" class="btn btn-success" style="padding: 10px 30px;">💾 <?= t('save_weekly_schedule') ?></button>
            </div>
        </form>
    </div>
</div>
<script>
    // UX: Si marcan "Día OFF", deshabilitar y limpiar las horas de esa tarjeta
    document.querySelectorAll('.off-toggle').forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            let card = this.closest('.day-card');
            let inputs = card.querySelectorAll('input[type="time"]');
            inputs.forEach(input => {
                input.disabled = this.checked;
                if (this.checked) input.value = '';
            });
            card.style.opacity = this.checked ? '0.6' : '1';
        });
        
        // Estado inicial
        if(checkbox.checked) {
            checkbox.closest('.day-card').style.opacity = '0.6';
        }
    });
</script>
</body>
</html>