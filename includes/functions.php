<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lang.php';

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function isAdminLoggedIn(): bool
{
    return !empty($_SESSION['admin_user_id']);
}

function requireAdmin(): void
{
    if (!isAdminLoggedIn()) {
        header('Location: login.php');
        exit;
    }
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
