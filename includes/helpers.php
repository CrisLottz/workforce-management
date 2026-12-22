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
