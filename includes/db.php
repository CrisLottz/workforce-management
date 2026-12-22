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
