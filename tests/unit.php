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

if ($failures > 0) {
    echo "\n$failures unit check(s) failed.\n";
    exit(1);
}
echo "\nAll unit checks passed.\n";
