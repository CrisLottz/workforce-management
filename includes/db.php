<?php
require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . DB_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        // Wait up to 5 s for another request's write to finish instead of failing at once.
        $pdo->setAttribute(PDO::ATTR_TIMEOUT, 5);
        initializeDatabase($pdo);
    }

    return $pdo;
}

function initializeDatabase(PDO $pdo): void
{
    // The first tables, as every install has had them. Later changes are migrations (below), so an
    // old database and a new one end up with the same schema. No account is seeded: the first visit
    // to the admin panel creates the administrator (admin/setup.php).

    // 1. Tabla de administradores
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        created_at TEXT NOT NULL
    )");

    // 2. Tabla de registros de asistencia
    $pdo->exec("CREATE TABLE IF NOT EXISTS attendance_records (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        full_name TEXT NOT NULL,
        record_type TEXT NOT NULL CHECK(record_type IN ('entrada','salida')),
        record_date TEXT NOT NULL,
        record_time TEXT NOT NULL,
        recorded_at TEXT NOT NULL,
        timezone TEXT NOT NULL,
        latitude TEXT,
        longitude TEXT,
        accuracy TEXT,
        photo_path TEXT NOT NULL,
        created_at TEXT NOT NULL
    )");

    // 3. Tabla de empleados para autenticación
    $pdo->exec("CREATE TABLE IF NOT EXISTS employees (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        full_name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        created_at TEXT NOT NULL
    )");

    // Weekly schedules: one row per employee and day. The unique key is what lets the scheduler's
    // REPLACE INTO update a day instead of adding a second row for it.
    $pdo->exec("CREATE TABLE IF NOT EXISTS schedules (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        employee_name TEXT NOT NULL,
        schedule_date TEXT NOT NULL,
        start_time TEXT,
        end_time TEXT,
        is_off INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL,
        UNIQUE(employee_name, schedule_date)
    )");

    // Scheduler accounts (the role that assigns shifts)
    $pdo->exec("CREATE TABLE IF NOT EXISTS scheduler_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        created_at TEXT NOT NULL
    )");

    migrateDatabase($pdo);
}

/**
 * Schema changes since the first tables, each applied once and in order. SQLite's user_version holds
 * the number of the last one applied. Add a change at the end with the next number; never edit one
 * that has shipped, because databases out there already ran it.
 *
 * A step is an SQL statement or a function that receives the connection.
 */
function schemaMigrations(): array
{
    return [
        // 1 — issue #10: an account given a temporary password, or still on a published default one,
        // must choose its own at the next sign-in.
        1 => [
            "ALTER TABLE admin_users ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0",
            "ALTER TABLE employees ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0",
            "ALTER TABLE scheduler_users ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0",
        ],
        // 2 — issue #21: failed sign-ins, to slow down password guessing. Also the log of failed
        // administrator sign-ins the dashboard reports.
        2 => [
            "CREATE TABLE login_failures (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                role TEXT NOT NULL,
                subject TEXT NOT NULL,
                ip TEXT NOT NULL,
                failed_at INTEGER NOT NULL
            )",
            "CREATE INDEX login_failures_subject ON login_failures (role, subject, failed_at)",
            "CREATE INDEX login_failures_ip ON login_failures (ip, failed_at)",
        ],
        // 3 — issue #20: punches and shifts belong to an employee id, not to a name, so two people
        // with the same name stay apart and a name can change. Removing an employee's access now
        // deactivates them, so their history stays readable.
        3 => [
            "ALTER TABLE employees ADD COLUMN active INTEGER NOT NULL DEFAULT 1",
            "ALTER TABLE attendance_records ADD COLUMN employee_id INTEGER REFERENCES employees(id)",
            // A punch goes to the employee whose name it carries, when exactly one has that name.
            // The rest (a deleted employee, or a name two people share) keep only the name.
            "UPDATE attendance_records SET employee_id = (
                SELECT e.id FROM employees e WHERE e.full_name = attendance_records.full_name
            ) WHERE (SELECT COUNT(*) FROM employees e WHERE e.full_name = attendance_records.full_name) = 1",
            "CREATE INDEX attendance_records_employee ON attendance_records (employee_id, recorded_at)",
            // SQLite can't change a table's unique key in place, so schedules is rebuilt. A shift for a
            // name no single employee has could never be shown, and is left out.
            "CREATE TABLE schedules_by_id (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                employee_id INTEGER NOT NULL REFERENCES employees(id),
                schedule_date TEXT NOT NULL,
                start_time TEXT,
                end_time TEXT,
                is_off INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL,
                UNIQUE(employee_id, schedule_date)
            )",
            "INSERT INTO schedules_by_id (employee_id, schedule_date, start_time, end_time, is_off, created_at)
                SELECT e.id, s.schedule_date, s.start_time, s.end_time, s.is_off, s.created_at
                FROM schedules s JOIN employees e ON e.full_name = s.employee_name
                WHERE (SELECT COUNT(*) FROM employees e2 WHERE e2.full_name = s.employee_name) = 1",
            "DROP TABLE schedules",
            "ALTER TABLE schedules_by_id RENAME TO schedules",
        ],
        // 4 — issue #19: older versions saved a day left blank as a shift with no times, which the
        // employee saw as "5:00 PM - 5:00 PM". A blank day is no shift.
        4 => [
            "DELETE FROM schedules WHERE is_off = 0 AND (COALESCE(start_time, '') = '' OR COALESCE(end_time, '') = '')",
        ],
        // 5 — issue #42: the places where people may punch, and what each punch was measured against.
        // The result is stored with the punch, so moving or deleting a place never rewrites history.
        // outside_area is NULL when nothing was checked: no places yet, no location, or an older punch.
        5 => [
            "CREATE TABLE places (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                latitude REAL NOT NULL,
                longitude REAL NOT NULL,
                radius_m INTEGER NOT NULL,
                created_at TEXT NOT NULL
            )",
            "ALTER TABLE attendance_records ADD COLUMN place_name TEXT",
            "ALTER TABLE attendance_records ADD COLUMN place_distance_m INTEGER",
            "ALTER TABLE attendance_records ADD COLUMN outside_area INTEGER",
        ],
    ];
}

function migrateDatabase(PDO $pdo): void
{
    $migrations = schemaMigrations();
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() >= max(array_keys($migrations))) {
        return;
    }

    // BEGIN IMMEDIATE takes the write lock first, so two requests can't run the same change twice;
    // the version is read again once the lock is held.
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
        foreach ($migrations as $number => $steps) {
            if ($number <= $version) {
                continue;
            }
            foreach ($steps as $step) {
                $step instanceof Closure ? $step($pdo) : $pdo->exec($step);
            }
            $pdo->exec('PRAGMA user_version = ' . (int) $number);
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}
