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

