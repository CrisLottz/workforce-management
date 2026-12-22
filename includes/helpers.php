<?php
// Pure helpers: no session, no database, nothing at include time, so tests/unit.php can load them alone.

// A CSV cell that starts with = + - @, a tab or a carriage return is read as a formula by Excel and
// LibreOffice, so a name like =HYPERLINK(...) would run when the export is opened (issue #7). Such a
// value gets a leading apostrophe, unless it's a plain number like a negative longitude.
function csvCell(?string $value): string
{
    $value = (string) $value;
    if ($value !== '' && str_contains("=+-@\t\r", $value[0]) && !is_numeric($value)) {
        return "'" . $value;
    }
    return $value;
}

// ---------------------------------------------------------------------------
// Passwords (issue #10)
// ---------------------------------------------------------------------------

// The passwords earlier versions seeded and the README published. An account still using one must
// choose a new password at its next sign-in, and nobody can choose one of them again.
const KNOWN_DEFAULT_PASSWORDS = ['Admin123*', 'password123'];

const PASSWORD_MIN_LENGTH = 8;

// bcrypt, behind password_hash(), ignores everything after the first 72 bytes.
const PASSWORD_MAX_BYTES = 72;

/** Why a new password can't be used, as a translation key, or null when it's fine. */
function passwordProblem(string $password, string $confirmation): ?string
{
    if (mb_strlen($password) < PASSWORD_MIN_LENGTH) {
        return 'password_too_short';
    }
    if (strlen($password) > PASSWORD_MAX_BYTES) {
        return 'password_too_long';
    }
    if (in_array($password, KNOWN_DEFAULT_PASSWORDS, true)) {
        return 'password_known_default';
    }
    if (!hash_equals($password, $confirmation)) {
        return 'password_mismatch';
    }
    return null;
}

// Letters and digits that can't be mistaken for each other when read aloud or copied by hand.
const TEMPORARY_PASSWORD_ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

/** A one-time password for a new or reset account; its owner replaces it at the first sign-in. */
function temporaryPassword(int $length = 12): string
{
    $password = '';
    $last = strlen(TEMPORARY_PASSWORD_ALPHABET) - 1;
    for ($i = 0; $i < $length; $i++) {
        $password .= TEMPORARY_PASSWORD_ALPHABET[random_int(0, $last)];
    }
    return $password;
}

/** An email as the app stores and compares it: trimmed and in lower case. */
function normalizeEmail(string $email): string
{
    return mb_strtolower(trim($email));
}


// A clock-out more than this long after the open clock-in doesn't close it: one of the two was missed.
const MAX_SHIFT_MINUTES = 16 * 60;

/**
 * The daily summary (issue #15): one row per employee and day, from their punches in any order.
 *
 * Each clock-in is paired with the next clock-out of the same employee, if that comes within
 * MAX_SHIFT_MINUTES, and the pairs of a day are added up. A shift belongs to the day it started, so a
 * clock-out after midnight closes the previous day's shift. A clock-in with no clock-out after it
 * leaves its day `open` (a shift in progress, or a forgotten clock-out); a clock-out with no clock-in
 * before it counts in `unmatched_out`.
 *
 * $punches: arrays with `key` (who it belongs to), `name`, `type` ('entrada' or 'salida'), `date` and
 * `time` (as recorded), `at` ('Y-m-d H:i:s' local time) and `tz` (the timezone it was taken in).
 *
 * Returns rows with `key`, `name`, `date`, `first_in`, `last_out`, `last_out_date` (the day of that
 * clock-out, later than `date` for an overnight shift), `minutes`, `open` (the time of the open
 * clock-in, or null), `unmatched_out` and `count`, ordered by date (newest first), then name.
 */
function dailySummary(array $punches, int $maxShiftMinutes = MAX_SHIFT_MINUTES): array
{
    $moment = static fn (array $p): int => (new DateTimeImmutable($p['at'], new DateTimeZone($p['tz'])))->getTimestamp();
    usort($punches, static fn (array $a, array $b): int => [$a['key'], $moment($a)] <=> [$b['key'], $moment($b)]);

    $rows = [];
    $row = static function (array $p, string $date) use (&$rows): string {
        $id = $p['key'] . "\0" . $date;
        $rows[$id] ??= ['key' => $p['key'], 'name' => $p['name'], 'date' => $date, 'first_in' => null,
            'last_out' => null, 'last_out_date' => null, 'minutes' => 0, 'open' => null, 'unmatched_out' => 0, 'count' => 0];
        return $id;
    };

    $open = []; // per employee: the clock-in waiting for its clock-out, and the row it belongs to
    foreach ($punches as $p) {
        $waiting = $open[$p['key']] ?? null;
        if ($p['type'] === 'entrada') {
            $id = $row($p, $p['date']);
            $rows[$id]['count']++;
            $rows[$id]['first_in'] ??= $p['time'];
            $rows[$id]['open'] = $p['time'];
            $open[$p['key']] = ['at' => $moment($p), 'row' => $id];
            continue;
        }
        $minutes = $waiting ? intdiv($moment($p) - $waiting['at'], 60) : null;
        if ($minutes !== null && $minutes <= $maxShiftMinutes) {
            $id = $waiting['row'];
            $rows[$id]['minutes'] += $minutes;
            $rows[$id]['last_out'] = $p['time'];
            $rows[$id]['last_out_date'] = $p['date'];
            $rows[$id]['open'] = null;
        } else {
            $id = $row($p, $p['date']);
            $rows[$id]['unmatched_out']++;
        }
        $rows[$id]['count']++;
        unset($open[$p['key']]);
    }

    $rows = array_values($rows);
    usort($rows, static fn (array $a, array $b): int => [$b['date'], mb_strtolower($a['name'])] <=> [$a['date'], mb_strtolower($b['name'])]);
    return $rows;
}

/** Minutes as the summary shows them: 08h 12m. */
function formatMinutes(int $minutes): string
{
    return sprintf('%02dh %02dm', intdiv($minutes, 60), $minutes % 60);
}

/**
 * The punch an employee may record next (issue #16): a clock-out while a clock-in is open, a clock-in
 * otherwise. A clock-in older than MAX_SHIFT_MINUTES no longer counts as open (its clock-out was
 * missed, as the daily summary reads it), so the employee can start a new shift.
 * $lastType and $lastAt describe the employee's latest punch (null if none); times are Unix timestamps.
 */
function nextPunchType(?string $lastType, ?int $lastAt, int $now, int $maxShiftMinutes = MAX_SHIFT_MINUTES): string
{
    return $lastType === 'entrada' && $lastAt !== null && $now - $lastAt <= $maxShiftMinutes * 60 ? 'salida' : 'entrada';
}
