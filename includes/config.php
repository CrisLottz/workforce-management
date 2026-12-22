<?php
define('APP_NAME', 'TimeTrack Pro PHP');
define('APP_TIMEZONE', 'America/Denver'); // Change this to your local timezone

// Location of a punch (issue #17). With false, a punch without the browser's location is saved and
// flagged "No location"; with true, it is refused, and the button waits for the location.
define('REQUIRE_LOCATION', false);
// A location whose accuracy is worse than this many meters is flagged as approximate.
define('POOR_ACCURACY_METERS', 100);

// Allowed places (issue #42), managed on the dashboard. With no places, punches aren't checked. With
// false, a punch outside every place is saved and flagged with the distance; with true, it is refused,
// clock-outs included, and so is a punch without a location (or blocking it would skip the check).
define('GEOFENCE_REFUSE', false);

// Error details (issue #24). With false, an unexpected error shows a generic message and its details go
// only to the server's error log. Set it to true on a development machine to see them on the page too.
// Never leave it on where others can reach the app: the details include SQL and server paths.
define('APP_DEBUG', false);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

define('BASE_PATH', dirname(__DIR__));
define('DATA_PATH', BASE_PATH . '/data');
define('UPLOAD_PATH', BASE_PATH . '/uploads');
define('DB_PATH', DATA_PATH . '/attendance.sqlite');

if (!is_dir(DATA_PATH)) {
    mkdir(DATA_PATH, 0775, true);
}

if (!is_dir(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0775, true);
}

date_default_timezone_set(APP_TIMEZONE);

require_once __DIR__ . '/security.php';
sendSecurityHeaders();

// The one place the session starts (issue #18). Its cookie can't be read by scripts (HttpOnly), isn't
// sent with other sites' form posts (SameSite=Lax) and travels only over HTTPS when the app is served
// that way. Strict mode makes PHP refuse a session ID it didn't create itself, so nobody can plant one.
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
