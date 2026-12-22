<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/lang.php';
requireAdmin();

$date = $_GET['date'] ?? '';
$employee = $_GET['employee'] ?? '';
$type = $_GET['type'] ?? '';
// Streamed (issue #23): rows are read and written one at a time, so a long history doesn't fill memory.
$records = filteredRecordsStatement($date, $employee, $type);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=attendance_export_' . date('Ymd_His') . '.csv');

$headerRow = [
    t('csv_name'),
    t('csv_type'),
    t('csv_date'),
    t('csv_time'),
    t('csv_latitude'),
    t('csv_longitude'),
    t('csv_accuracy'),
    t('csv_timezone'),
];
$out = fopen('php://output', 'w');
fputcsv($out, $headerRow, ',', '"', '');
foreach ($records as $record) {
    $row = [
        $record['full_name'],
        $record['record_type'],
        $record['record_date'],
        $record['record_time'],
        $record['latitude'],
        $record['longitude'],
        $record['accuracy'],
        $record['timezone'],
    ];

    fputcsv($out, array_map('csvCell', $row), ',', '"', '');
}
fclose($out);
