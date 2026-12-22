<?php
// Serves a punch photo only to who may see it: an administrator, or the employee who took it (issue #7).
// The photos live in uploads/, outside the web root, so this page is the only way to reach them.
require_once __DIR__ . '/../includes/functions.php';

$stmt = db()->prepare("SELECT employee_id, photo_path FROM attendance_records WHERE id = ?");
$stmt->execute([(int) ($_GET['id'] ?? 0)]);
$record = $stmt->fetch();

$employee = currentEmployee();
$mayView = $record && (currentAdmin() !== null
    || ($employee !== null && (int) $record['employee_id'] === (int) $employee['id']));

// basename(): whatever the database says, the file can only come from uploads/.
$file = $record ? UPLOAD_PATH . '/' . basename((string) $record['photo_path']) : '';
$type = is_file($file) ? (new finfo(FILEINFO_MIME_TYPE))->file($file) : '';

// The same 404 whether the record doesn't exist or isn't yours, so ids can't be probed.
if (!$mayView || !in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $type);
header('Content-Length: ' . filesize($file));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($file);
