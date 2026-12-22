<?php
/**
 * Upgrade test: an install made before the schema migrations, with the first tables, the default
 * accounts old versions seeded, a punch and a shift, must keep its data, run every migration, and
 * make the accounts still on a published default password choose a new one.
 *
 * Usage: php tests/upgrade.php
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

/**
 * The database exactly as installs made before the schema migrations (issue #10) have it. Frozen on
 * purpose: it stands for installs already out there, so it must never follow later schema changes.
 */
function createLegacyDatabase(string $app, string $today): void
{
    @mkdir("$app/data", 0775, true);
    @mkdir("$app/uploads", 0775, true);
    file_put_contents("$app/uploads/photo_legacy.png", base64_decode(PNG_1X1));

    $pdo = new PDO("sqlite:$app/data/attendance.sqlite");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE admin_users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL, created_at TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE attendance_records (id INTEGER PRIMARY KEY AUTOINCREMENT, full_name TEXT NOT NULL,
        record_type TEXT NOT NULL CHECK(record_type IN ('entrada','salida')), record_date TEXT NOT NULL,
        record_time TEXT NOT NULL, recorded_at TEXT NOT NULL, timezone TEXT NOT NULL, latitude TEXT,
        longitude TEXT, accuracy TEXT, photo_path TEXT NOT NULL, created_at TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE employees (id INTEGER PRIMARY KEY AUTOINCREMENT, full_name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, created_at TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE schedules (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_name TEXT NOT NULL,
        schedule_date TEXT NOT NULL, start_time TEXT, end_time TEXT, is_off INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL, UNIQUE(employee_name, schedule_date))");
    $pdo->exec("CREATE TABLE scheduler_users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL, created_at TEXT NOT NULL)");

    $created = '2026-06-01 09:00:00';
    $pdo->prepare("INSERT INTO admin_users (username, password_hash, created_at) VALUES ('admin', ?, ?)")
        ->execute([password_hash('Admin123*', PASSWORD_DEFAULT), $created]);
    $employee = $pdo->prepare("INSERT INTO employees (full_name, email, password_hash, created_at) VALUES (?, ?, ?, ?)");
    $employee->execute(['John Doe', 'john@example.com', password_hash('password123', PASSWORD_DEFAULT), $created]);
    $employee->execute(['Jane Doe', 'jane@example.com', password_hash('password123', PASSWORD_DEFAULT), $created]);
    // Two people with one name: their punch and shift can't be told apart, so they stay unlinked.
    $employee->execute(['Sam Lee', 'sam.one@example.com', password_hash('a long one', PASSWORD_DEFAULT), $created]);
    $employee->execute(['Sam Lee', 'sam.two@example.com', password_hash('a long two', PASSWORD_DEFAULT), $created]);
    $pdo->prepare("INSERT INTO scheduler_users (email, password_hash, created_at) VALUES ('scheduler@example.com', ?, ?)")
        ->execute([password_hash('password123', PASSWORD_DEFAULT), $created]);

    $pdo->prepare("INSERT INTO attendance_records (full_name, record_type, record_date, record_time, recorded_at,
        timezone, latitude, longitude, accuracy, photo_path, created_at)
        VALUES ('John Doe', 'entrada', ?, '08:02:00', ?, 'America/Denver', '39.7392', '-104.9903', '15',
        'uploads/photo_legacy.png', ?)")->execute([$today, "$today 08:02:00", "$today 08:02:00"]);
    // A punch of an employee deleted before the upgrade (old versions deleted the row), and one of a Sam Lee.
    foreach (['Former Worker' => '07:55:00', 'Sam Lee' => '09:10:00'] as $name => $time) {
        $pdo->prepare("INSERT INTO attendance_records (full_name, record_type, record_date, record_time, recorded_at,
            timezone, photo_path, created_at) VALUES (?, 'entrada', ?, ?, ?, 'America/Denver', 'uploads/photo_legacy.png', ?)")
            ->execute([$name, $today, $time, "$today $time", "$today $time"]);
    }
    $pdo->prepare("INSERT INTO schedules (employee_name, schedule_date, start_time, end_time, is_off, created_at)
        VALUES ('John Doe', ?, '08:00', '16:00', 0, ?)")->execute([$today, $created]);
    $pdo->prepare("INSERT INTO schedules (employee_name, schedule_date, start_time, end_time, is_off, created_at)
        VALUES ('Sam Lee', ?, '10:00', '18:00', 0, ?)")->execute([$today, $created]);
    // A day the old save stored blank (no times, not a day off), which showed as "5:00 PM - 5:00 PM".
    $pdo->prepare("INSERT INTO schedules (employee_name, schedule_date, start_time, end_time, is_off, created_at)
        VALUES ('Jane Doe', ?, NULL, NULL, 0, ?)")->execute([$today, $created]);
}

$root = dirname(__DIR__);
$today = appToday($root);

exit(runAgainstApp($root, fn (string $app) => createLegacyDatabase($app, $today), function (string $base, string $app) use ($today): void {
    $admin = new Client($base);

    step('the administrator on the default password must choose a new one', function () use ($base, $admin) {
        $admin->get('/admin/login.php')->expectStatus(200)->expectText('name="username"');
        $admin->post('/admin/login.php', ['username' => 'admin', 'password' => 'Admin123*'])->expectRedirect('dashboard.php');
        $admin->get('/admin/dashboard.php')->expectRedirect('password.php');
        choosePassword($admin, '/admin/password.php', 'Admin123*', 'upgraded admin passphrase', 'dashboard.php');
        $admin->get('/admin/dashboard.php')->expectStatus(200)->expectText('John Doe')->expectText('photo.php?id=');
        (new Client($base))->get('/admin/setup.php')->expectRedirect('login.php');
    });

    step('an employee on the default password keeps their punch and shift', function () use ($base) {
        $john = new Client($base);
        $john->get('/empleado.php');
        $john->post('/empleado.php', ['action' => 'login', 'email' => 'john@example.com', 'password' => 'password123'])
            ->expectRedirect('empleado.php');
        $john->get('/empleado.php')->expectRedirect('password.php');
        choosePassword($john, '/password.php', 'password123', 'upgraded john passphrase', 'empleado.php');
        $john->get('/empleado.php')->expectStatus(200)->expectText('8:00 AM - 4:00 PM')->expectText('class="photo-thumb"');
    });

    step('the scheduler on the default password must choose a new one', function () use ($base) {
        $scheduler = new Client($base);
        $scheduler->get('/scheduler/login.php');
        $scheduler->post('/scheduler/login.php', ['email' => 'scheduler@example.com', 'password' => 'password123'])
            ->expectRedirect('index.php');
        $scheduler->get('/scheduler/index.php')->expectRedirect('password.php');
        choosePassword($scheduler, '/scheduler/password.php', 'password123', 'upgraded scheduler passphrase', 'index.php');
        $scheduler->get('/scheduler/index.php')->expectStatus(200)->expectText('Jane Doe');
    });

    step('older punches belong to their employee, or stay by name when that is ambiguous', function () use ($admin, $today) {
        $dashboard = $admin->get("/admin/dashboard.php?date=$today")->expectText('Former Worker — history without an account')
            ->expectText('Sam Lee — history without an account')->expectText('Sam Lee (sam.one@example.com)');
        $rows = fn (string $employee) => substr_count(
            $admin->get("/admin/dashboard.php?date=$today&employee=" . urlencode($employee))->body, 'value="delete_record"');
        preg_match('/<option value="(\d+)"[^>]*>John Doe<\/option>/', $dashboard->body, $john);
        if (!$john || $rows($john[1]) !== 1 || $rows('name:Former Worker') !== 1 || $rows('name:Sam Lee') !== 1 || $rows('') !== 3) {
            throw new Failure('the employee filter does not find the migrated punches');
        }
    });

    step('every migration ran once, and the data is still there', function () use ($app) {
        $pdo = new PDO("sqlite:$app/data/attendance.sqlite");
        $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
        if ($version < 4) {
            throw new Failure("user_version is $version after the upgrade");
        }
        $counts = [];
        foreach (['admin_users', 'employees', 'scheduler_users', 'attendance_records', 'schedules'] as $table) {
            $counts[$table] = (int) $pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
        }
        // Left out: Sam Lee's shift (a shift needs one employee, and two have that name) and Jane's blank day.
        if ($counts !== ['admin_users' => 1, 'employees' => 4, 'scheduler_users' => 1, 'attendance_records' => 3, 'schedules' => 1]) {
            throw new Failure('rows changed in the upgrade: ' . json_encode($counts));
        }
        $linked = $pdo->query("SELECT full_name, employee_id IS NOT NULL FROM attendance_records ORDER BY full_name")->fetchAll(PDO::FETCH_KEY_PAIR);
        if ($linked !== ['Former Worker' => 0, 'John Doe' => 1, 'Sam Lee' => 0]) {
            throw new Failure('punches linked wrongly: ' . json_encode($linked));
        }
        $flagged = (int) $pdo->query("SELECT COUNT(*) FROM employees WHERE must_change_password = 1")->fetchColumn();
        if ($flagged !== 0) {
            throw new Failure("$flagged employee(s) flagged though nobody but John signed in");
        }
        echo "     (schema version $version)\n";
    });
}));
