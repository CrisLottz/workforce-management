<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/lang.php';

// Unexpected errors (issue #24): a database or file-system failure must not show its SQL, table names
// or server paths. Its details go to the error log; the page says only that something went wrong.
function logUnexpectedError(Throwable $error): void
{
    error_log(sprintf("Unexpected %s: %s in %s:%d\n%s", get_class($error), $error->getMessage(),
        $error->getFile(), $error->getLine(), $error->getTraceAsString()));
}

function showUnexpectedError(Throwable $error): void
{
    logUnexpectedError($error);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    $again = strtok($_SERVER['REQUEST_URI'] ?? '/', '#');
    echo '<!DOCTYPE html><html lang="' . e(currentLang()) . '"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0"><title>' . e(t('app_name')) . '</title></head>'
        . '<body style="font-family:system-ui,sans-serif;max-width:40rem;margin:4rem auto;padding:0 1rem;color:#1e293b">'
        . '<p>' . e(t('something_went_wrong')) . '</p><p><a href="' . e($again) . '">' . e(t('try_again_link')) . '</a></p>'
        . (APP_DEBUG ? '<pre style="white-space:pre-wrap;font-size:.8rem">' . e((string) $error) . '</pre>' : '')
        . '</body></html>';
}

set_exception_handler('showUnexpectedError');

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
// $table, $columns and $where come only from the three functions below, never from a request.
function currentAccount(string $role, string $table, string $columns, string $where = ''): ?array
{
    $key = ROLE_SESSION_KEYS[$role][0];
    if (empty($_SESSION[$key])) {
        return null;
    }
    $stmt = db()->prepare("SELECT $columns FROM $table WHERE id = ?$where");
    $stmt->execute([(int) $_SESSION[$key]]);
    $account = $stmt->fetch() ?: null;
    if ($account === null) {
        signOut($role); // the account was deleted, or its access removed, while signed in
    }
    return $account;
}

function currentEmployee(): ?array
{
    // An employee whose access was removed is kept, for their history, but can't be signed in.
    return currentAccount('employee', 'employees', 'id, full_name, email, must_change_password', ' AND active = 1');
}

function currentScheduler(): ?array
{
    return currentAccount('scheduler', 'scheduler_users', 'id, email, must_change_password');
}

function currentAdmin(): ?array
{
    return currentAccount('admin', 'admin_users', 'id, username, must_change_password');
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
    requirePasswordChosen($admin);
    return $admin;
}

function requireScheduler(): array
{
    $scheduler = currentScheduler();
    if ($scheduler === null) {
        header('Location: login.php');
        exit;
    }
    requirePasswordChosen($scheduler);
    return $scheduler;
}

// ---------------------------------------------------------------------------
// Passwords (issue #10)
// An account created or reset by an administrator gets a temporary password, and one still on a
// published default password is flagged at sign-in. Either way, its pages send it to password.php
// (in the role's own folder) until it chooses its own.
// ---------------------------------------------------------------------------
const ACCOUNT_TABLES = [
    'employee' => 'employees',
    'scheduler' => 'scheduler_users',
    'admin' => 'admin_users',
];

function requirePasswordChosen(array $account): void
{
    if (!empty($account['must_change_password'])) {
        header('Location: password.php');
        exit;
    }
}

/**
 * Checks a sign-in's password against the account row (with its password_hash). An account still on a
 * published default password is let in but must choose a new one, and an old hash is upgraded.
 */
function passwordMatches(string $role, array|false $account, string $password): bool
{
    if ($account === false) {
        // The same work as a real check, so an unknown user takes as long as a wrong password.
        password_verify($password, '$2y$12$EsHv7slAbduerSS4J1CHKebyzyTG6nwwR.yOAfBAkRXxwq9/maK7K'); // a hash of a throwaway string
        return false;
    }
    if (!password_verify($password, $account['password_hash'])) {
        return false;
    }
    $table = ACCOUNT_TABLES[$role];
    if (in_array($password, KNOWN_DEFAULT_PASSWORDS, true)) {
        db()->prepare("UPDATE $table SET must_change_password = 1 WHERE id = ?")->execute([$account['id']]);
    }
    if (password_needs_rehash($account['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare("UPDATE $table SET password_hash = ? WHERE id = ?")
            ->execute([password_hash($password, PASSWORD_DEFAULT), $account['id']]);
    }
    return true;
}

// ---------------------------------------------------------------------------
// Sign-in throttling (issue #21)
// Failed sign-ins are counted per account and per address over a sliding window. Past the limit, the
// form refuses further tries, even with the right password, until the oldest failure leaves the
// window. Unknown accounts count too, so the lockout doesn't reveal which ones exist.
// ---------------------------------------------------------------------------
const LOGIN_WINDOW_SECONDS = 15 * 60;
const MAX_FAILURES_PER_ACCOUNT = 5;
// Higher, because people behind one office router or proxy share an address.
const MAX_FAILURES_PER_IP = 20;
// Failures are kept this long, as the log of failed sign-ins.
const LOGIN_FAILURES_KEPT_SECONDS = 30 * 24 * 3600;

/** The client's address. Proxy headers are ignored: anyone can send them. */
function clientIp(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

/** Seconds until $subject (a username or email) may try to sign in again as $role; 0 if it may now. */
function signInWaitSeconds(string $role, string $subject): int
{
    $since = time() - LOGIN_WINDOW_SECONDS;
    $checks = [
        ["SELECT failed_at FROM login_failures WHERE role = ? AND subject = ? AND failed_at > ? ORDER BY failed_at DESC LIMIT " . MAX_FAILURES_PER_ACCOUNT,
            [$role, $subject, $since], MAX_FAILURES_PER_ACCOUNT],
        ["SELECT failed_at FROM login_failures WHERE ip = ? AND failed_at > ? ORDER BY failed_at DESC LIMIT " . MAX_FAILURES_PER_IP,
            [clientIp(), $since], MAX_FAILURES_PER_IP],
    ];
    $wait = 0;
    foreach ($checks as [$sql, $params, $limit]) {
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $times = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (count($times) >= $limit) {
            $wait = max($wait, (int) min($times) + LOGIN_WINDOW_SECONDS - time());
        }
    }
    return max(0, $wait);
}

function recordSignInFailure(string $role, string $subject): void
{
    db()->prepare("INSERT INTO login_failures (role, subject, ip, failed_at) VALUES (?, ?, ?, ?)")
        ->execute([$role, $subject, clientIp(), time()]);
    db()->prepare("DELETE FROM login_failures WHERE failed_at < ?")->execute([time() - LOGIN_FAILURES_KEPT_SECONDS]);
}

function clearSignInFailures(string $role, string $subject): void
{
    db()->prepare("DELETE FROM login_failures WHERE role = ? AND subject = ?")->execute([$role, $subject]);
}

/** The message for a form that must wait, in whole minutes. */
function signInWaitMessage(int $seconds): string
{
    $minutes = max(1, (int) ceil($seconds / 60));
    return sprintf(t($minutes === 1 ? 'too_many_attempts_one' : 'too_many_attempts'), $minutes);
}

/**
 * One sign-in attempt: refuses it while throttled, checks the password, and counts or clears failures.
 * Returns null when the password matched, or the error to show. A refused try isn't counted, so
 * someone hammering the form can't keep the real owner locked out beyond the window.
 */
function attemptSignIn(string $role, string $subject, array|false $account, string $password, string $wrongMessage): ?string
{
    $wait = signInWaitSeconds($role, $subject);
    if ($wait > 0) {
        return signInWaitMessage($wait);
    }
    if (passwordMatches($role, $account, $password)) {
        clearSignInFailures($role, $subject);
        return null;
    }
    recordSignInFailure($role, $subject);
    return $wrongMessage;
}

function setAccountPassword(string $role, int $id, string $password, bool $mustChange): void
{
    $table = ACCOUNT_TABLES[$role];
    db()->prepare("UPDATE $table SET password_hash = ?, must_change_password = ? WHERE id = ?")
        ->execute([password_hash($password, PASSWORD_DEFAULT), $mustChange ? 1 : 0, $id]);
}

// ---------------------------------------------------------------------------
// Flash messages: shown once, on the page a redirect lands on.
// ---------------------------------------------------------------------------
function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function takeFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function flashHtml(): string
{
    $flash = takeFlash();
    if ($flash === null) {
        return '';
    }
    $type = $flash['type'] === 'error' ? 'error' : 'success';
    return '<div class="alert alert-' . $type . '">' . e($flash['message']) . '</div>';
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

function mapUrl(string $latitude, string $longitude): string
{
    return 'https://maps.google.com/?q=' . rawurlencode($latitude . ',' . $longitude);
}

/** The location column of a punch, for the record tables: a map link and its accuracy, or a flag (issue #17). */
function locationCell(array $record): string
{
    if ($record['latitude'] === null || $record['latitude'] === '' || $record['longitude'] === null || $record['longitude'] === '') {
        return '<span class="badge badge-salida">' . e(t('no_location')) . '</span>';
    }
    $html = '<a href="' . e(mapUrl($record['latitude'], $record['longitude'])) . '" target="_blank" rel="noopener noreferrer">' . e(t('view_map')) . '</a>';
    if (is_numeric($record['accuracy'] ?? null)) {
        $meters = (int) round((float) $record['accuracy']);
        $html .= ' <span class="hint">± ' . $meters . ' m</span>';
        if ($meters > POOR_ACCURACY_METERS) {
            $html .= ' <span class="badge badge-salida">' . e(t('location_approximate')) . '</span>';
        }
    }
    // Where it was, against the allowed places of that moment (issue #42). NULL: nothing was checked.
    if (($record['outside_area'] ?? null) !== null) {
        $distance = formatDistance((int) $record['place_distance_m']);
        $html .= (int) $record['outside_area'] === 1
            ? ' <span class="badge badge-salida" title="' . e(sprintf(t('distance_from_place'), $distance, $record['place_name'])) . '">' . e(sprintf(t('outside_area'), $distance)) . '</span>'
            : ' <span class="hint">· ' . e($record['place_name']) . '</span>';
    }
    return $html;
}

/** The places where people may punch, by name (issue #42). None means punches aren't checked. */
function allowedPlaces(): array
{
    return db()->query("SELECT id, name, latitude, longitude, radius_m FROM places ORDER BY name COLLATE NOCASE, id")->fetchAll();
}

/** Whether a punch needs a location: by its own setting, or because the places refuse punches. */
function locationRequired(): bool
{
    return REQUIRE_LOCATION || (GEOFENCE_REFUSE && allowedPlaces() !== []);
}

/** A punch type as people read it: Clock In / Clock Out, Entrada / Salida (issue #6). The stored value stays. */
function recordTypeLabel(string $type): string
{
    return t($type === 'salida' ? 'clock_out' : 'clock_in');
}

/** "1 record", "2 records", in the current language. */
function recordCount(int $count): string
{
    return sprintf(t($count === 1 ? 'record_count_one' : 'record_count'), $count);
}

/** An employee's latest punch, of any day, or null. */
function lastPunch(int $employeeId): ?array
{
    $stmt = db()->prepare("SELECT * FROM attendance_records WHERE employee_id = ? ORDER BY recorded_at DESC, id DESC LIMIT 1");
    $stmt->execute([$employeeId]);
    return $stmt->fetch() ?: null;
}

/** The punch an employee may record next, 'entrada' or 'salida'; see nextPunchType(). */
function expectedPunch(?array $lastPunch): string
{
    $at = $lastPunch === null ? null
        : (new DateTimeImmutable($lastPunch['recorded_at'], new DateTimeZone($lastPunch['timezone'])))->getTimestamp();
    return nextPunchType($lastPunch['record_type'] ?? null, $at, time());
}

// The app's own limit for a punch photo. PHP's upload_max_filesize and post_max_size must allow it too
// (see the README); photoSizeLimit() is the smaller of the three.
const PHOTO_MAX_BYTES = 5 * 1024 * 1024;

/** The largest photo this server accepts: the app's limit, or PHP's when that is lower (issue #29). */
function photoSizeLimit(): int
{
    return min(PHOTO_MAX_BYTES, iniBytes((string) ini_get('upload_max_filesize')), iniBytes((string) ini_get('post_max_size')));
}

function saveUploadedPhoto(array $file): string
{
    // PHP's own verdict first: when it rejects an upload (too large, cut off) there is no temporary file.
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        if (uploadErrorKey($error) === 'photo_upload_error') {
            error_log("Punch photo not received: PHP upload error $error"); // a server problem, for the administrator
        }
        throw new UserFacingException(sprintf(t(uploadErrorKey($error)), formatMegabytes(photoSizeLimit())));
    }

    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new UserFacingException(t('photo_required'));
    }

    if (($file['size'] ?? 0) > photoSizeLimit()) {
        throw new UserFacingException(sprintf(t('photo_too_large'), formatMegabytes(photoSizeLimit())));
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        throw new UserFacingException(t('photo_format'));
    }

    $filename = 'photo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    $destination = UPLOAD_PATH . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new UserFacingException(t('photo_save_error'));
    }

    return 'uploads/' . $filename;
}

/**
 * Employees for a picker: `value`, `label`, plus id, name, email and whether active (issue #20).
 *
 * Without $activeOnly it also lists, for the record filters, employees whose access was removed but
 * who have punches, and the names of older punches that belong to no account (`name:` values). A label
 * adds the email when two employees share a name, and notes a removed access.
 */
function getEmployees(bool $activeOnly = false): array
{
    $sql = $activeOnly
        ? "SELECT id, full_name, email, active FROM employees WHERE active = 1"
        : "SELECT id, full_name, email, active FROM employees e
           WHERE active = 1 OR EXISTS (SELECT 1 FROM attendance_records r WHERE r.employee_id = e.id)";
    $employees = db()->query("$sql ORDER BY full_name ASC, email ASC")->fetchAll();
    $names = array_count_values(array_map('mb_strtolower', array_column($employees, 'full_name')));
    foreach ($employees as &$employee) {
        $label = $employee['full_name'];
        if ($names[mb_strtolower($employee['full_name'])] > 1) {
            $label .= ' (' . $employee['email'] . ')';
        }
        if (!$employee['active']) {
            $label .= ' — ' . t('access_removed_label');
        }
        $employee['value'] = (string) $employee['id'];
        $employee['label'] = $label;
    }
    unset($employee);
    if (!$activeOnly) {
        $unlinked = db()->query("SELECT DISTINCT full_name FROM attendance_records WHERE employee_id IS NULL ORDER BY full_name ASC");
        foreach ($unlinked->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $employees[] = ['id' => null, 'full_name' => $name, 'email' => '', 'active' => 0,
                'value' => 'name:' . $name, 'label' => $name . ' — ' . t('unlinked_history_label')];
        }
    }
    return $employees;
}

/**
 * Punches matching the dashboard's filters, newest first. The name shown is the employee's current one;
 * a punch's own copy of the name is used only when it belongs to no account.
 */
/**
 * The FROM and WHERE of the record filters, with their parameters. $between is [first date, last date].
 * $employee is a value from getEmployees(): an employee id, or `name:` for punches without an account.
 * $area 'outside' keeps only the punches flagged outside the allowed places.
 */
function recordFilter(?string $date, ?string $employee, ?string $type, ?array $between = null, ?string $area = null): array
{
    $sql = " FROM attendance_records r LEFT JOIN employees e ON e.id = r.employee_id WHERE 1=1";
    $params = [];
    if (!empty($date)) {
        $sql .= " AND r.record_date = ?";
        $params[] = $date;
    }
    if ($between !== null) {
        $sql .= " AND r.record_date BETWEEN ? AND ?";
        array_push($params, ...$between);
    }
    if (!empty($employee) && str_starts_with($employee, 'name:')) {
        $sql .= " AND r.employee_id IS NULL AND r.full_name = ?";
        $params[] = substr($employee, 5);
    } elseif (!empty($employee)) {
        $sql .= " AND r.employee_id = ?";
        $params[] = (int) $employee;
    }
    if (!empty($type)) {
        $sql .= " AND r.record_type = ?";
        $params[] = $type;
    }
    if ($area === 'outside') {
        $sql .= " AND r.outside_area = 1";
    }
    return [$sql, $params];
}

/** The filtered punches as a statement that yields rows one at a time, newest first; see recordFilter(). */
function filteredRecordsStatement(?string $date, ?string $employee, ?string $type, ?array $between = null, ?int $limit = null, int $offset = 0, ?string $area = null): PDOStatement
{
    [$from, $params] = recordFilter($date, $employee, $type, $between, $area);
    $sql = "SELECT r.id, r.employee_id, COALESCE(e.full_name, r.full_name) AS full_name, r.record_type,
                r.record_date, r.record_time, r.recorded_at, r.timezone, r.latitude, r.longitude, r.accuracy,
                r.photo_path, r.place_name, r.place_distance_m, r.outside_area" . $from . " ORDER BY r.recorded_at DESC, r.id DESC";
    if ($limit !== null) {
        $sql .= ' LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset);
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function getFilteredRecords(?string $date, ?string $employee, ?string $type, ?array $between = null, ?int $limit = null, int $offset = 0, ?string $area = null): array
{
    return filteredRecordsStatement($date, $employee, $type, $between, $limit, $offset, $area)->fetchAll();
}

/** How many punches, and how many different people, match the filters (issue #23: counted by SQL). */
function countFilteredRecords(?string $date, ?string $employee, ?string $type, ?string $area = null): array
{
    [$from, $params] = recordFilter($date, $employee, $type, null, $area);
    $stmt = db()->prepare("SELECT COUNT(*), COUNT(DISTINCT COALESCE('id:' || r.employee_id, 'name:' || r.full_name))" . $from);
    $stmt->execute($params);
    [$records, $people] = $stmt->fetch(PDO::FETCH_NUM);
    return ['records' => (int) $records, 'people' => (int) $people];
}

/** Who a punch belongs to: its employee id, or its name for history without one. */
function recordOwnerKey(array $record): string
{
    return $record['employee_id'] !== null ? 'id:' . $record['employee_id'] : 'name:' . $record['full_name'];
}

/**
 * The dashboard's daily summary for the date and employee filters (issue #15); see dailySummary().
 * The record-type filter doesn't apply: a summary of only clock-ins would mean nothing. With a date,
 * the day before and after are read too, so a night shift pairs across midnight, and only that date's
 * rows are returned.
 */
function getDailySummary(?string $date, ?string $employee): array
{
    $from = $until = null;
    if (!empty($date) && ($day = DateTimeImmutable::createFromFormat('!Y-m-d', $date))) {
        $from = $day->modify('-1 day')->format('Y-m-d');
        $until = $day->modify('+1 day')->format('Y-m-d');
    }
    $records = getFilteredRecords(null, $employee, null, $from === null ? null : [$from, $until]);
    $punches = array_map(static fn (array $r): array => [
        'key' => recordOwnerKey($r), 'name' => $r['full_name'], 'type' => $r['record_type'],
        'date' => $r['record_date'], 'time' => $r['record_time'], 'at' => $r['recorded_at'], 'tz' => $r['timezone'],
    ], array_reverse($records)); // oldest first, so punches of the same second keep their order (issue #53)
    $rows = dailySummary($punches);
    return $from === null ? $rows : array_values(array_filter($rows, static fn (array $row): bool => $row['date'] === $date));
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    rejectPostWithoutValidToken();
}
