<?php
/**
 * Settings test: runs the app with the settings in includes/config.php changed from their defaults,
 * and checks each one does what the README says. Like the smoke test, it works on a throwaway copy.
 *
 * Usage: php tests/settings.php
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

/** Sets a define() of the copy's includes/config.php to a new PHP value. */
function setConfig(string $app, string $name, string $value): void
{
    $file = "$app/includes/config.php";
    $config = file_get_contents($file);
    $changed = preg_replace("/define\\('$name', [^)]*\\);/", "define('$name', $value);", $config, 1, $count);
    if ($count !== 1) {
        throw new Failure("includes/config.php has no define('$name', ...)");
    }
    file_put_contents($file, $changed);
}

$root = dirname(__DIR__);
$failed = 0;

echo "== REQUIRE_LOCATION = true\n";
$failed |= runAgainstApp($root, fn (string $app) => setConfig($app, 'REQUIRE_LOCATION', 'true'), function (string $base, string $app): void {
    $photo = photoUpload();
    $worker = new Client($base);

    step('setup: an administrator and an employee', function () use ($base, $worker) {
        $admin = new Client($base);
        $admin->get('/admin/setup.php');
        $admin->post('/admin/setup.php', ['username' => 'admin', 'password' => 'settings admin pass', 'confirm_password' => 'settings admin pass'])
            ->expectRedirect('dashboard.php');
        $admin->get('/admin/dashboard.php');
        $password = temporaryPasswordOn($admin->post('/admin/dashboard.php', [
            'action' => 'add_employee', 'emp_name' => 'Field Worker', 'emp_email' => 'field@example.com',
        ]));
        $worker->get('/empleado.php');
        $worker->post('/empleado.php', ['action' => 'login', 'email' => 'field@example.com', 'password' => $password])->expectRedirect('empleado.php');
        choosePassword($worker, '/password.php', $password, 'field worker passphrase', 'empleado.php');
    });

    step('REQUIRE_LOCATION: the button waits for the location, and a punch without one is refused', function () use ($worker, $photo) {
        $worker->get('/empleado.php')->expectText('data-require-location="1"')->expectText('type="submit" disabled');
        $worker->post('/empleado.php', ['record_type' => 'entrada'], $photo)->expectStatus(200)->expectText('Your location is required');
        $worker->post('/empleado.php', ['record_type' => 'entrada', 'latitude' => '91', 'longitude' => '10'], $photo)
            ->expectStatus(200)->expectText('Your location is required');
        $worker->post('/empleado.php', ['record_type' => 'entrada', 'latitude' => '39.7392', 'longitude' => '-104.9903', 'accuracy' => '8'], $photo)
            ->expectRedirect('empleado.php');
        $worker->get('/empleado.php')->expectText('Clock-in recorded successfully.')->expectText('± 8 m');
    });
});

echo "\n== GEOFENCE_REFUSE = true\n";
$failed |= runAgainstApp($root, fn (string $app) => setConfig($app, 'GEOFENCE_REFUSE', 'true'), function (string $base, string $app): void {
    $photo = photoUpload();
    $admin = new Client($base);
    $worker = new Client($base);
    $punch = fn (string $type, array $location) => $worker->post('/empleado.php', ['record_type' => $type] + $location, $photo);
    $at = fn (string $latitude, string $accuracy = '10') => ['latitude' => $latitude, 'longitude' => '-104.9903', 'accuracy' => $accuracy];

    step('setup: an administrator and an employee', function () use ($admin, $worker) {
        $admin->get('/admin/setup.php');
        $admin->post('/admin/setup.php', ['username' => 'admin', 'password' => 'settings admin pass', 'confirm_password' => 'settings admin pass'])
            ->expectRedirect('dashboard.php');
        $admin->get('/admin/dashboard.php');
        $password = temporaryPasswordOn($admin->post('/admin/dashboard.php', [
            'action' => 'add_employee', 'emp_name' => 'Field Worker', 'emp_email' => 'field@example.com',
        ]));
        $worker->get('/empleado.php');
        $worker->post('/empleado.php', ['action' => 'login', 'email' => 'field@example.com', 'password' => $password])->expectRedirect('empleado.php');
        choosePassword($worker, '/password.php', $password, 'field worker passphrase', 'empleado.php');
    });

    step('GEOFENCE_REFUSE: without places nothing is refused', function () use ($worker, $punch) {
        $worker->get('/empleado.php')->expectText('data-require-location="0"');
        $punch('entrada', [])->expectRedirect('empleado.php');
    });

    step('GEOFENCE_REFUSE: with a place, a punch outside it or without a location is refused', function () use ($admin, $worker, $punch, $at, $app) {
        $admin->get('/admin/dashboard.php');
        $admin->post('/admin/dashboard.php', ['action' => 'add_place', 'place_name' => 'Main office', 'place_coordinates' => '39.7392, -104.9903', 'place_radius' => '150'])
            ->expectRedirect('dashboard.php');
        $admin->get('/admin/dashboard.php')->expectText('or without a location, is refused');
        $worker->get('/empleado.php')->expectText('data-require-location="1"')->expectText('type="submit" disabled');
        $punch('salida', [])->expectStatus(200)->expectText('Your location is required');
        $punch('salida', $at('39.7592'))->expectStatus(200)->expectText('2.2 km from Main office. Nothing was saved');
        $punch('salida', $at('39.7592', '5000'))->expectStatus(200)->expectText('Nothing was saved');
        $photos = count(glob("$app/uploads/*") ?: []);
        if ($photos !== 1) {
            throw new Failure("$photos photos kept, expected only the first punch's");
        }
        $punch('salida', $at('39.7395'))->expectRedirect('empleado.php');
        $worker->get('/empleado.php')->expectText('Clock-out recorded successfully.');
    });
});

// A database that can't be opened: the path is a folder. The error must not reach the page (issue #24).
$brokenDatabase = function (string $app): void {
    mkdir("$app/data/attendance.sqlite", 0775, true);
};
$leaks = ['SQLSTATE', 'PDOException', 'attendance.sqlite', 'includes', 'db.php', 'wfm-test']; // the link back is the page's own URL

echo "\n== APP_DEBUG = false (the default), with a database that can't be opened\n";
$failed |= runAgainstApp($root, $brokenDatabase, function (string $base) use ($leaks): void {
    step('an unexpected error shows a generic message, without SQL or paths', function () use ($base, $leaks) {
        $page = (new Client($base))->get('/admin/login.php')->expectStatus(500)->expectText('Something went wrong')
            ->expectText('Try again');
        foreach ($leaks as $leak) {
            $page->expectNoText($leak);
        }
        $page->header('content-security-policy') !== '' || throw new Failure('the error page lost the security headers');
    });
}, '/Unexpected PDOException: .*unable to open database/');

echo "\n== APP_DEBUG = true, with the same database\n";
$failed |= runAgainstApp($root, function (string $app) use ($brokenDatabase): void {
    $brokenDatabase($app);
    setConfig($app, 'APP_DEBUG', 'true');
}, function (string $base): void {
    step('APP_DEBUG shows the details on the page', function () use ($base) {
        (new Client($base))->get('/admin/login.php')->expectStatus(500)->expectText('Something went wrong')
            ->expectText('PDOException')->expectText('unable to open database');
    });
}, '/Unexpected PDOException/');

exit($failed);
