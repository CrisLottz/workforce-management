<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/lang.php';

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// ---------------------------------------------------------------------------
// Signing in and out (issue #18)
// The three roles share one PHP session, each under its own keys, so one browser can be signed in as
// an employee and as an administrator at once. Signing in gets a fresh session ID, so an ID someone
// planted before is worthless; signing out removes only that role's keys.
// ---------------------------------------------------------------------------
const ROLE_SESSION_KEYS = [
    'employee' => ['employee_id'],
    'scheduler' => ['scheduler_id'],
    'admin' => ['admin_user_id'],
];

function signIn(string $role, array $values): void
{
    session_regenerate_id(true);
    foreach (ROLE_SESSION_KEYS[$role] as $key) {
        $_SESSION[$key] = $values[$key];
    }
}

function signOut(string $role): void
{
    foreach (ROLE_SESSION_KEYS[$role] as $key) {
        unset($_SESSION[$key]);
    }

    $anotherRoleLeft = false;
    foreach (ROLE_SESSION_KEYS as $keys) {
        foreach ($keys as $key) {
            $anotherRoleLeft = $anotherRoleLeft || isset($_SESSION[$key]);
        }
    }
    if (!$anotherRoleLeft) {
        // Nobody is signed in any more: keep only the language, and start over with a new form token.
        $_SESSION = array_intersect_key($_SESSION, ['lang' => true]);
    }
    session_regenerate_id(true);
}

// ---------------------------------------------------------------------------
// Who is signed in (issue #13)
// A session only remembers an account's id. Every request loads that account from the database, so
// deleting an account ends its open sessions at their next request, and a renamed account shows its
// new name at once.
// ---------------------------------------------------------------------------
// $table and $columns come only from the three functions below, never from a request.
function currentAccount(string $role, string $table, string $columns): ?array
{
    $key = ROLE_SESSION_KEYS[$role][0];
    if (empty($_SESSION[$key])) {
        return null;
    }
    $stmt = db()->prepare("SELECT $columns FROM $table WHERE id = ?");
    $stmt->execute([(int) $_SESSION[$key]]);
    $account = $stmt->fetch() ?: null;
    if ($account === null) {
        signOut($role); // the account was deleted while signed in
    }
    return $account;
}

function currentEmployee(): ?array
{
    return currentAccount('employee', 'employees', 'id, full_name, email');
}

function currentScheduler(): ?array
{
    return currentAccount('scheduler', 'scheduler_users', 'id, email');
}

function currentAdmin(): ?array
{
    return currentAccount('admin', 'admin_users', 'id, username');
}

function isAdminLoggedIn(): bool
{
    return currentAdmin() !== null;
}

function requireAdmin(): array
{
    $admin = currentAdmin();
    if ($admin === null) {
        header('Location: login.php');
        exit;
    }
    return $admin;
}

function requireScheduler(): array
{
    $scheduler = currentScheduler();
    if ($scheduler === null) {
        header('Location: login.php');
        exit;
    }
    return $scheduler;
}

// ---------------------------------------------------------------------------
// CSRF protection (issue #11)
// Every form carries the session's token in a hidden field, and every POST is checked against it
// at the end of this file, so a form can't forget it and another site can't post as the user.
// ---------------------------------------------------------------------------
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function rejectPostWithoutValidToken(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (is_string($sent) && $sent !== '' && hash_equals(csrfToken(), $sent)) {
        return;
    }

    // A request bigger than PHP's post_max_size arrives with no fields at all, token included.
    $tooLarge = empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    http_response_code($tooLarge ? 413 : 400);
    $message = $tooLarge ? t('request_too_large') : t('csrf_failed');
    $back = strtok($_SERVER['REQUEST_URI'] ?? '/', '#');
    echo '<!DOCTYPE html><html lang="' . e(currentLang()) . '"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0"><title>' . e(t('app_name')) . '</title></head>'
        . '<body style="font-family:system-ui,sans-serif;max-width:32rem;margin:4rem auto;padding:0 1rem;color:#1e293b">'
        . '<p>' . e($message) . '</p><p><a href="' . e($back) . '">' . e(t('reload_form')) . '</a></p></body></html>';
    exit;
}

function appNow(): DateTime
{
    return new DateTime('now', new DateTimeZone(APP_TIMEZONE));
}

function appDate(): string
{
    return appNow()->format('Y-m-d');
}

function appTime(): string
{
    return appNow()->format('H:i:s');
}

function saveUploadedPhoto(array $file): string
{
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException(t('photo_required'));
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException(t('photo_upload_error'));
    }

    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new RuntimeException(t('photo_size_limit'));
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        throw new RuntimeException(t('photo_format'));
    }

    $filename = 'photo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    $destination = UPLOAD_PATH . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException(t('photo_save_error'));
    }

    return 'uploads/' . $filename;
}

function getEmployees(): array
{
    $stmt = db()->query("SELECT DISTINCT full_name FROM attendance_records ORDER BY full_name ASC");
    return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
}

function getFilteredRecords(?string $date, ?string $employee, ?string $type): array
{
    $sql = "SELECT * FROM attendance_records WHERE 1=1";
    $params = [];

    if (!empty($date)) {
        $sql .= " AND record_date = ?";
        $params[] = $date;
    }
    if (!empty($employee)) {
        $sql .= " AND full_name = ?";
        $params[] = $employee;
    }
    if (!empty($type)) {
        $sql .= " AND record_type = ?";
        $params[] = $type;
    }

    $sql .= " ORDER BY recorded_at DESC";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getSummaryByEmployee(array $records): array
{
    $summary = [];

    foreach ($records as $record) {
        $name = $record['full_name'];
        if (!isset($summary[$name])) {
            $summary[$name] = [
                'name' => $name,
                'entrada' => null,
                'salida' => null,
                'duration' => '--',
                'count' => 0
            ];
        }

        $summary[$name]['count']++;
        if ($record['record_type'] === 'entrada' && $summary[$name]['entrada'] === null) {
            $summary[$name]['entrada'] = $record['record_time'];
            $summary[$name]['entrada_at'] = $record['recorded_at'];
        }
        if ($record['record_type'] === 'salida' && $summary[$name]['salida'] === null) {
            $summary[$name]['salida'] = $record['record_time'];
            $summary[$name]['salida_at'] = $record['recorded_at'];
        }
    }

    foreach ($summary as &$item) {
        if (!empty($item['entrada_at']) && !empty($item['salida_at'])) {
            $start = new DateTime($item['entrada_at']);
            $end = new DateTime($item['salida_at']);
            if ($end >= $start) {
                $diff = $start->diff($end);
                $item['duration'] = sprintf('%02dh %02dm', ($diff->days * 24) + $diff->h, $diff->i);
            }
        }
    }

    return array_values($summary);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    rejectPostWithoutValidToken();
}
