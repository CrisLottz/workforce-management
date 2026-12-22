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

$settings = function (string $app): void {
    setConfig($app, 'REQUIRE_LOCATION', 'true');
};

exit(runAgainstApp(dirname(__DIR__), $settings, function (string $base, string $app): void {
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
}));
