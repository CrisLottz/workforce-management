<?php
/**
 * Unit checks for the pure helpers in includes/helpers.php (no server, no database).
 *
 * Usage: php tests/unit.php
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';

$failures = 0;

function same(mixed $expected, mixed $actual, string $what): void
{
    global $failures;
    if ($expected === $actual) {
        echo "ok   $what\n";
        return;
    }
    $failures++;
    echo "FAIL $what: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
}

// csvCell(): formulas are neutralised, numbers and plain text are kept as they are.
same("'=HYPERLINK(\"http://example.com\",\"x\")", csvCell('=HYPERLINK("http://example.com","x")'), 'csvCell: a formula gets an apostrophe');
same("'+1+1", csvCell('+1+1'), 'csvCell: a leading + that is not a number');
same("'@SUM(A1)", csvCell('@SUM(A1)'), 'csvCell: a leading @');
same("'-2+3", csvCell('-2+3'), 'csvCell: a leading - that is not a number');
same("'\tcmd", csvCell("\tcmd"), 'csvCell: a leading tab');
same('-104.9903', csvCell('-104.9903'), 'csvCell: a negative longitude stays a number');
same('+12', csvCell('+12'), 'csvCell: a signed number stays a number');
same('Jane Doe', csvCell('Jane Doe'), 'csvCell: plain text is unchanged');
same('', csvCell(null), 'csvCell: null becomes an empty cell');

// passwordProblem(): the rules of a new password, as translation keys.
same(null, passwordProblem('a long enough one', 'a long enough one'), 'passwordProblem: a fine password');
same('password_too_short', passwordProblem('short', 'short'), 'passwordProblem: under 8 characters');
same(null, passwordProblem('ñandú-ñu', 'ñandú-ñu'), 'passwordProblem: 8 characters, counted as characters, not bytes');
same('password_too_long', passwordProblem(str_repeat('a', 73), str_repeat('a', 73)), 'passwordProblem: over 72 bytes');
same('password_known_default', passwordProblem('password123', 'password123'), 'passwordProblem: a published default');
same('password_known_default', passwordProblem('Admin123*', 'Admin123*'), 'passwordProblem: the old admin default');
same('password_mismatch', passwordProblem('a long enough one', 'a long enough two'), 'passwordProblem: the two differ');

// temporaryPassword(): 12 characters from the unambiguous alphabet, different each time.
$first = temporaryPassword();
same(1, preg_match('/^[abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789]{12}$/', $first), 'temporaryPassword: 12 unambiguous characters');
same(false, $first === temporaryPassword(), 'temporaryPassword: a new one each time');

// normalizeEmail(): trimmed and lower case, accents included.
same('jane@example.com', normalizeEmail('  Jane@Example.COM '), 'normalizeEmail: trim and lower case');
same('josé@example.com', normalizeEmail('JOSÉ@example.com'), 'normalizeEmail: multibyte lower case');

// dailySummary(): pairs each clock-in with the next clock-out, per employee and day.
$punch = fn (string $key, string $type, string $at) => ['key' => $key, 'name' => ucfirst($key), 'type' => $type,
    'date' => substr($at, 0, 10), 'time' => substr($at, 11), 'at' => $at, 'tz' => 'America/Denver'];
$pick = fn (array $rows, string $key, string $date) => array_values(array_filter($rows,
    fn ($r) => $r['key'] === $key && $r['date'] === $date))[0] ?? null;

// The day from the issue, given newest first as the dashboard reads it: two pairs, 8h 12m.
$day = dailySummary([
    $punch('ana', 'salida', '2026-03-02 17:02:00'), $punch('ana', 'entrada', '2026-03-02 13:15:00'),
    $punch('ana', 'salida', '2026-03-02 12:31:00'), $punch('ana', 'entrada', '2026-03-02 08:06:00'),
]);
same(1, count($day), 'dailySummary: one row for one employee and day');
same(['08:06:00', '17:02:00', 492, null, 0, 4], [$day[0]['first_in'], $day[0]['last_out'], $day[0]['minutes'],
    $day[0]['open'], $day[0]['unmatched_out'], $day[0]['count']], 'dailySummary: a lunch break is not lost');
same('08h 12m', formatMinutes($day[0]['minutes']), 'formatMinutes: hours and minutes');

// Back from lunch and not out yet: the morning counts, and the shift is open.
$open = dailySummary([
    $punch('ana', 'entrada', '2026-03-02 08:00:00'), $punch('ana', 'salida', '2026-03-02 12:00:00'),
    $punch('ana', 'entrada', '2026-03-02 13:00:00'),
]);
same([240, '13:00:00', '12:00:00'], [$open[0]['minutes'], $open[0]['open'], $open[0]['last_out']], 'dailySummary: an open shift');

// A night shift belongs to the day it started.
$night = dailySummary([$punch('ana', 'entrada', '2026-03-02 22:00:00'), $punch('ana', 'salida', '2026-03-03 06:00:00')]);
same(1, count($night), 'dailySummary: an overnight shift is one row');
same(['2026-03-02', 480, '2026-03-03', null], [$night[0]['date'], $night[0]['minutes'], $night[0]['last_out_date'],
    $night[0]['open']], 'dailySummary: an overnight shift is closed by the next day\'s clock-out');

// A forgotten clock-out: two days later is not one 49-hour shift.
$forgot = dailySummary([$punch('ana', 'entrada', '2026-03-02 08:00:00'), $punch('ana', 'salida', '2026-03-04 09:00:00')]);
same(['08:00:00', 0], [$pick($forgot, 'ana', '2026-03-02')['open'], $pick($forgot, 'ana', '2026-03-02')['minutes']],
    'dailySummary: a clock-in past the cap stays open');
same(1, $pick($forgot, 'ana', '2026-03-04')['unmatched_out'], 'dailySummary: a clock-out past the cap is unmatched');
same(16 * 60, dailySummary([$punch('ana', 'entrada', '2026-03-02 06:00:00'),
    $punch('ana', 'salida', '2026-03-02 22:00:00')])[0]['minutes'], 'dailySummary: exactly 16 hours still pairs');

// Employees and days never mix, and the rows come newest day first, then by name.
$mixed = dailySummary([
    $punch('ben', 'entrada', '2026-03-02 09:00:00'), $punch('ana', 'entrada', '2026-03-02 08:00:00'),
    $punch('ben', 'salida', '2026-03-02 10:00:00'), $punch('ana', 'salida', '2026-03-02 12:00:00'),
    $punch('ana', 'entrada', '2026-03-03 08:00:00'), $punch('ana', 'salida', '2026-03-03 08:30:00'),
]);
same([['ana', '2026-03-03', 30], ['ana', '2026-03-02', 240], ['ben', '2026-03-02', 60]],
    array_map(fn ($r) => [$r['key'], $r['date'], $r['minutes']], $mixed), 'dailySummary: per employee and per day');

// The night the clocks go forward in Denver (2026-03-08, 02:00 → 03:00) lasts an hour less.
same(420, dailySummary([$punch('ana', 'entrada', '2026-03-07 22:00:00'),
    $punch('ana', 'salida', '2026-03-08 06:00:00')])[0]['minutes'], 'dailySummary: a daylight-saving night');

// A clock-out with nothing open, and a second clock-in that replaces a forgotten one.
same(1, dailySummary([$punch('ana', 'salida', '2026-03-02 17:00:00')])[0]['unmatched_out'], 'dailySummary: a clock-out alone');
same([60, '09:00:00'], (fn ($r) => [$r['minutes'], $r['first_in']])(dailySummary([$punch('ana', 'entrada', '2026-03-02 09:00:00'),
    $punch('ana', 'entrada', '2026-03-02 10:00:00'), $punch('ana', 'salida', '2026-03-02 11:00:00')])[0]),
    'dailySummary: the latest clock-in is the one a clock-out closes');

// nextPunchType(): a clock-out only while a clock-in is open, and not past the cap.
$now = 1_800_000_000;
same('entrada', nextPunchType(null, null, $now), 'nextPunchType: the first punch is a clock-in');
same('salida', nextPunchType('entrada', $now - 3600, $now), 'nextPunchType: an open clock-in wants a clock-out');
same('entrada', nextPunchType('salida', $now - 60, $now), 'nextPunchType: after a clock-out comes a clock-in');
same('salida', nextPunchType('entrada', $now - 16 * 3600, $now), 'nextPunchType: a night shift 16 hours long is still open');
same('entrada', nextPunchType('entrada', $now - 16 * 3600 - 60, $now), 'nextPunchType: a clock-in past the cap was a missed clock-out');

// Times and weeks for the scheduler (issue #19).
same('09:05', normalizeClockTime('09:05:00'), 'normalizeClockTime: seconds are dropped');
same(null, normalizeClockTime('25:00'), 'normalizeClockTime: no hour 25');
same(null, normalizeClockTime('9am'), 'normalizeClockTime: not HH:MM');
same(['5:05 PM', '12:00 AM', '12:30 PM', '9:00 AM'], array_map('formatClockTime', ['17:05', '00:00', '12:30', '09:00']),
    'formatClockTime: a 12-hour clock');
same(true, isOvernightShift('22:00', '06:00'), 'isOvernightShift: an end before the start');
same(['2026-03-01', '2026-03-07'], (fn ($w) => [$w[0], $w[6]])(weekOf('2026-03-04')), 'weekOf: Sunday to Saturday');
same('2026-12-27', weekOf('2026-12-27')[0], 'weekOf: a Sunday starts its own week');
same(null, weekOf('2026-02-30'), 'weekOf: not a real date');
same(null, weekOf('not-a-date'), 'weekOf: not a date at all');

$week = weekOf('2026-03-04');
$blank = array_fill(0, 7, '');
$form = fn (array $starts, array $ends, array $offs = []) => parseWeekSchedule($week, $week, $starts + $blank, $ends + $blank, $offs);
[$days, $error] = $form([1 => '09:00', 2 => '22:00'], [1 => '17:00', 2 => '06:00'], [3 => '1']);
same(null, $error, 'parseWeekSchedule: a valid week');
same([null, ['off' => false, 'start' => '09:00', 'end' => '17:00'], ['off' => false, 'start' => '22:00', 'end' => '06:00'], ['off' => true]],
    array_slice(array_values($days), 0, 4), 'parseWeekSchedule: blank, a shift, an overnight shift, a day off');
same(['schedule_needs_both', '2026-03-02'], $form([1 => '09:00'], [])[1], 'parseWeekSchedule: a start with no end');
same(['schedule_bad_time', '2026-03-02'], $form([1 => '9am'], [1 => '17:00'])[1], 'parseWeekSchedule: not a time');
same(['schedule_zero_length', '2026-03-02'], $form([1 => '09:00'], [1 => '09:00'])[1], 'parseWeekSchedule: no length');
same(['schedule_too_long', '2026-03-02'], $form([1 => '20:00'], [1 => '14:00'])[1], 'parseWeekSchedule: 18 hours');
same(null, $form([1 => '06:00'], [1 => '22:00'])[1], 'parseWeekSchedule: exactly 16 hours');
same('schedule_wrong_week', parseWeekSchedule($week, weekOf('2026-03-11'), $blank, $blank, [])[1][0], 'parseWeekSchedule: another week');
same('schedule_wrong_week', parseWeekSchedule($week, array_slice($week, 0, 6), $blank, $blank, [])[1][0], 'parseWeekSchedule: a missing day');
same([], $form([1 => '09:00', 2 => '09:00'], [1 => '17:00'])[0], 'parseWeekSchedule: one bad day returns no days to save');

// Upload limits and errors (issue #29).
same([2097152, 524288, 1073741824, 8388608, PHP_INT_MAX, PHP_INT_MAX], array_map('iniBytes', ['2M', '512k', '1G', '8388608', '0', '-1']),
    'iniBytes: php.ini sizes');
same(['5 MB', '1.5 MB', '512 KB', '1 MB'], array_map('formatMegabytes', [5242880, 1572864, 524288, 1048576]), 'formatMegabytes');
same([null, 'photo_too_large', 'photo_too_large', 'photo_partial', 'photo_required', 'photo_upload_error', 'photo_upload_error'],
    array_map('uploadErrorKey', [UPLOAD_ERR_OK, UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE, UPLOAD_ERR_PARTIAL, UPLOAD_ERR_NO_FILE,
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE]), 'uploadErrorKey: each PHP upload error');

// cleanLocation(): numbers in range, or no location (issue #17).
same(['latitude' => '39.7392', 'longitude' => '-104.9903', 'accuracy' => '12'], cleanLocation('39.7392', '-104.9903', '12'), 'cleanLocation: a real location');
same(['latitude' => '-90', 'longitude' => '180', 'accuracy' => null], cleanLocation('-90', '180', ''), 'cleanLocation: the edges, no accuracy');
same(null, cleanLocation('95', '10', '5'), 'cleanLocation: a latitude out of range');
same(null, cleanLocation('10', '-181', '5'), 'cleanLocation: a longitude out of range');
same(null, cleanLocation('', '', ''), 'cleanLocation: none sent');
same(null, cleanLocation('1e999', '10', '5'), 'cleanLocation: not a finite number');
same(null, cleanLocation('39.7,1', '10', '5'), 'cleanLocation: not a number');
same('12.3', cleanLocation('1', '2', '12.345')['accuracy'], 'cleanLocation: accuracy to a tenth of a meter');
same(null, cleanLocation('1', '2', '-3')['accuracy'], 'cleanLocation: a negative accuracy is dropped alone');
same('0.0000001', cleanLocation('0.00000012', '2', '1')['latitude'], 'cleanLocation: plain decimals, never 1.2E-7');

// parseCoordinates(): a place's coordinates as people paste them (issue #42).
$denver = ['latitude' => '39.7392', 'longitude' => '-104.9903', 'accuracy' => null];
foreach (['39.7392, -104.9903', '(39.7392, -104.9903)', ' 39.7392 -104.9903 ', '39.7392;-104.9903'] as $pasted) {
    same($denver, parseCoordinates($pasted), "parseCoordinates: '$pasted'");
}
foreach (['', '39.7392', '95, 10', '39,7392, -104,9903', 'https://maps.example.com', '1, 2, 3'] as $wrong) {
    same(null, parseCoordinates($wrong), "parseCoordinates: refuses '$wrong'");
}

// distanceMeters(): known distances, on the haversine's sphere.
same(0.0, distanceMeters(39.7392, -104.9903, 39.7392, -104.9903), 'distanceMeters: the same point');
same(111195.0, round(distanceMeters(0, 0, 1, 0)), 'distanceMeters: one degree of latitude');
same(55597.0, round(distanceMeters(60, 0, 60, 1), -0) + 0.0, 'distanceMeters: a degree of longitude shrinks with latitude');
same(222.0, round(distanceMeters(0, 179.999, 0, -179.999)), 'distanceMeters: across the 180th meridian');
same(20015087.0, round(distanceMeters(0, 0, 0, 180)), 'distanceMeters: the far side of the Earth');

// checkPlaces(): inside, outside, and how much the accuracy may excuse. 0.001 degrees of latitude is 111 m.
$office = ['name' => 'Office', 'latitude' => 10.0, 'longitude' => 20.0, 'radius_m' => 150];
$depot = ['name' => 'Depot', 'latitude' => 10.1, 'longitude' => 20.0, 'radius_m' => 1000];
$at = fn (string $latitude, ?string $accuracy = null) => ['latitude' => $latitude, 'longitude' => '20', 'accuracy' => $accuracy];
same(null, checkPlaces($at('10'), [], 100), 'checkPlaces: no places, nothing to check');
same(['place' => 'Office', 'distance' => 111, 'outside' => false], checkPlaces($at('10.001'), [$office, $depot], 100), 'checkPlaces: inside');
same(['place' => 'Office', 'distance' => 222, 'outside' => true], checkPlaces($at('10.002', '10'), [$office, $depot], 100), 'checkPlaces: outside, precisely');
same(false, checkPlaces($at('10.002', '80'), [$office], 100)['outside'], 'checkPlaces: 72 m past the edge, but ± 80 m');
same(true, checkPlaces($at('10.01', '5000'), [$office], 100)['outside'], 'checkPlaces: ± 5 km does not excuse 1.1 km');
same(['place' => 'Depot', 'distance' => 890, 'outside' => false], checkPlaces($at('10.108'), [$office, $depot], 100), 'checkPlaces: the place it is in, whatever the order');

// formatDistance()
same(['0 m', '999 m', '1.0 km', '2.3 km', '9.9 km', '10 km', '48 km'], array_map('formatDistance', [0, 999, 1000, 2345, 9949, 9950, 48210]), 'formatDistance: meters, then kilometers');

if ($failures > 0) {
    echo "\n$failures unit check(s) failed.\n";
    exit(1);
}
echo "\nAll unit checks passed.\n";
