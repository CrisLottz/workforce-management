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
 * They may come in any order, except that punches of the same second must come in the order recorded.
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

/** A time as the forms send it ('HH:MM', or 'HH:MM:SS'), as 'HH:MM'; null if it isn't one. */
function normalizeClockTime(string $time): ?string
{
    return preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', trim($time), $m) ? "$m[1]:$m[2]" : null;
}

/** 'HH:MM' on a 12-hour clock: '17:05' is '5:05 PM'. */
function formatClockTime(string $time): string
{
    [$hour, $minute] = array_map('intval', explode(':', $time));
    return sprintf('%d:%02d %s', ($hour % 12) ?: 12, $minute, $hour < 12 ? 'AM' : 'PM');
}

/** Whether a shift from $start to $end ('HH:MM') ends the next day. */
function isOvernightShift(string $start, string $end): bool
{
    return $end < $start;
}

/** The days of the week (Sunday first) that holds $date ('YYYY-MM-DD'); null if $date isn't a real date. */
function weekOf(string $date): ?array
{
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$day || $day->format('Y-m-d') !== $date) {
        return null;
    }
    $sunday = $day->modify('-' . $day->format('w') . ' days');
    return array_map(static fn (int $i): string => $sunday->modify("+$i days")->format('Y-m-d'), range(0, 6));
}

/**
 * Checks a week from the scheduler's form (issue #19): $week is weekOf() for the week shown, and
 * $dates, $starts, $ends and $offs are the form's arrays, indexed 0 (Sunday) to 6.
 *
 * Returns [$days, $error]. $days maps each date of the week to ['off' => true], to a shift
 * ['off' => false, 'start' => 'HH:MM', 'end' => 'HH:MM'], or to null for a day left blank (no shift).
 * A shift that ends before it starts is overnight; no shift may last over $maxShiftMinutes. $error is
 * null, or [translation key, date] for the first problem, and then nothing should be saved.
 */
function parseWeekSchedule(array $week, array $dates, array $starts, array $ends, array $offs, int $maxShiftMinutes = MAX_SHIFT_MINUTES): array
{
    $days = [];
    foreach ($week as $i => $date) {
        if (($dates[$i] ?? null) !== $date) {
            return [[], ['schedule_wrong_week', $date]];
        }
        if (!empty($offs[$i])) {
            $days[$date] = ['off' => true];
            continue;
        }
        $start = trim((string) ($starts[$i] ?? ''));
        $end = trim((string) ($ends[$i] ?? ''));
        if ($start === '' && $end === '') {
            $days[$date] = null;
            continue;
        }
        if ($start === '' || $end === '') {
            return [[], ['schedule_needs_both', $date]];
        }
        $start = normalizeClockTime($start);
        $end = normalizeClockTime($end);
        if ($start === null || $end === null) {
            return [[], ['schedule_bad_time', $date]];
        }
        $minutes = static fn (string $t): int => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
        $length = ($minutes($end) - $minutes($start) + 24 * 60) % (24 * 60);
        if ($length === 0) {
            return [[], ['schedule_zero_length', $date]];
        }
        if ($length > $maxShiftMinutes) {
            return [[], ['schedule_too_long', $date]];
        }
        $days[$date] = ['off' => false, 'start' => $start, 'end' => $end];
    }
    if (count($dates) !== count($week)) {
        return [[], ['schedule_wrong_week', $week[0]]];
    }
    return [$days, null];
}

/** A php.ini size ('2M', '512K', '1G', '8388608') in bytes; PHP_INT_MAX when it means no limit (0 or -1). */
function iniBytes(string $value): int
{
    $value = trim($value);
    $number = (int) $value;
    if ($number <= 0) {
        return PHP_INT_MAX;
    }
    $unit = strtoupper(substr($value, -1));
    return $number * match ($unit) {
        'K' => 1024,
        'M' => 1024 ** 2,
        'G' => 1024 ** 3,
        default => 1,
    };
}

/** Bytes as the messages show a size limit: 5 MB, 1.5 MB, 512 KB. */
function formatMegabytes(int $bytes): string
{
    if ($bytes < 1024 * 1024) {
        return max(1, (int) round($bytes / 1024)) . ' KB';
    }
    return rtrim(rtrim(number_format($bytes / 1024 / 1024, 1, '.', ''), '0'), '.') . ' MB';
}

/**
 * The message (a translation key) for a PHP upload error code (issue #29); null for UPLOAD_ERR_OK.
 * The keys about size take the limit as their %s.
 */
function uploadErrorKey(int $error): ?string
{
    return match ($error) {
        UPLOAD_ERR_OK => null,
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'photo_too_large',
        UPLOAD_ERR_PARTIAL => 'photo_partial',
        UPLOAD_ERR_NO_FILE => 'photo_required',
        default => 'photo_upload_error', // no temporary folder, can't write, an extension stopped it
    };
}

/**
 * The browser's location as sent by the punch form (issue #17): latitude and longitude must be numbers
 * in range, or the location is dropped (null). An accuracy that isn't a number ≥ 0 is dropped alone.
 * Returns ['latitude' => string, 'longitude' => string, 'accuracy' => ?string] with plain decimal numbers.
 */
function cleanLocation(string $latitude, string $longitude, string $accuracy): ?array
{
    $number = static function (string $value, float $min, float $max): ?float {
        $value = trim($value);
        if (!is_numeric($value)) {
            return null;
        }
        $float = (float) $value;
        return is_finite($float) && $float >= $min && $float <= $max ? $float : null;
    };
    $lat = $number($latitude, -90, 90);
    $lon = $number($longitude, -180, 180);
    if ($lat === null || $lon === null) {
        return null;
    }
    $acc = $number($accuracy, 0, PHP_FLOAT_MAX);
    $plain = static fn (float $f, int $decimals): string => rtrim(rtrim(number_format($f, $decimals, '.', ''), '0'), '.');
    return ['latitude' => $plain($lat, 7), 'longitude' => $plain($lon, 7), 'accuracy' => $acc === null ? null : $plain($acc, 1)];
}

/**
 * A place's coordinates as people paste them, like "39.7392, -104.9903" from Google Maps, with or
 * without parentheses. Returns the same array as cleanLocation(), or null.
 */
function parseCoordinates(string $text): ?array
{
    $parts = preg_split('/\s*[,;]\s*|\s+/', trim($text, " \t\r\n()"));
    return $parts !== false && count($parts) === 2 ? cleanLocation($parts[0], $parts[1], '') : null;
}

/** Meters between two points on Earth, in a straight line over its surface (haversine). */
function distanceMeters(float $latA, float $lonA, float $latB, float $lonB): float
{
    $a = sin(deg2rad($latB - $latA) / 2) ** 2
        + cos(deg2rad($latA)) * cos(deg2rad($latB)) * sin(deg2rad($lonB - $lonA) / 2) ** 2;
    return 2 * 6371000 * asin(min(1.0, sqrt($a)));
}

/**
 * Measures a punch against the allowed places (issue #42). It is outside when it is beyond the radius
 * of every place by more than the location's own accuracy, because a phone indoors can be tens of
 * meters off. That margin stops at $maxMargin: a "± 5 km" location must not count as being everywhere.
 * Returns the place it is in, or the nearest one, or null when there are no places to check.
 *
 * @param array{latitude: string, longitude: string, accuracy: ?string} $location from cleanLocation()
 * @param list<array{name: string, latitude: float|string, longitude: float|string, radius_m: int|string}> $places
 * @return ?array{place: string, distance: int, outside: bool}
 */
function checkPlaces(array $location, array $places, float $maxMargin): ?array
{
    $margin = min((float) ($location['accuracy'] ?? 0), $maxMargin);
    $best = null;
    $bestBeyond = INF;
    foreach ($places as $place) {
        $distance = distanceMeters((float) $location['latitude'], (float) $location['longitude'], (float) $place['latitude'], (float) $place['longitude']);
        $beyond = $distance - (int) $place['radius_m']; // meters past its edge; negative inside
        if ($beyond < $bestBeyond) {
            $bestBeyond = $beyond;
            $best = ['place' => $place['name'], 'distance' => (int) round($distance), 'outside' => $beyond > $margin];
        }
    }
    return $best;
}

/** A distance as people read it: "850 m", "2.3 km", "48 km". */
function formatDistance(int $meters): string
{
    return $meters < 1000 ? "$meters m" : number_format($meters / 1000, $meters < 9950 ? 1 : 0, '.', '') . ' km';
}

/**
 * An error whose message was written for the person using the app, in their language: a validation
 * problem such as a missing field or a refused photo (issue #24). Only these are shown as they are; any
 * other exception is logged and the page shows a generic message instead.
 */
class UserFacingException extends RuntimeException
{
}
