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

if ($failures > 0) {
    echo "\n$failures unit check(s) failed.\n";
    exit(1);
}
echo "\nAll unit checks passed.\n";
