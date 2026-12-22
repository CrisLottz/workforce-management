<?php
/**
 * Smoke test: walks through the main flow of each role on a fresh install.
 *
 * A fresh install has no accounts: the test creates the administrator on the setup page, the
 * administrator adds the employees and the scheduler, and each of them replaces the temporary
 * password at the first sign-in. It runs on a throwaway copy of the app (see tests/lib.php), so your
 * own data/ and uploads/ are never read or touched.
 *
 * Usage: php tests/smoke.php
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

const ADMIN_PASSWORD = 'smoke admin passphrase';
const JOHN_PASSWORD = 'john chooses this one';
const JANE_PASSWORD = 'jane chooses this one';
const SCHEDULER_PASSWORD = 'the scheduler picks this';
const TEMP_WORKER_PASSWORD = 'temp worker passphrase';

/** The value of the option labelled $label in a <select> on $page. */
function optionValue(Response $page, string $label): string
{
    if (!preg_match('/<option value="([^"]+)"[^>]*>' . preg_quote(htmlspecialchars($label, ENT_QUOTES), '/') . '<\/option>/', $page->body, $match)) {
        throw new Failure("no option labelled '$label'");
    }
    return html_entity_decode($match[1], ENT_QUOTES);
}

/**
 * Saves a week the way the scheduler's form does: every day of the week is sent, with what the page
 * shows, except the days in $changes (date => ['HH:MM', 'HH:MM'], 'off', or null for a blank day).
 */
function saveWeek(Client $scheduler, string $employeeId, string $weekDate, array $changes): Response
{
    $page = $scheduler->get('/scheduler/index.php?' . http_build_query(['employee_id' => $employeeId, 'week_date' => $weekDate]));
    $form = ['action' => 'save_schedule', 'employee_id' => $employeeId, 'week_date' => $weekDate];
    for ($i = 0; $i < 7; $i++) {
        if (!preg_match('/name="dates\[' . $i . '\]" value="([0-9-]+)"/', $page->body, $date)) {
            throw new Failure("the scheduler grid has no day $i");
        }
        preg_match('/name="starts\[' . $i . '\]" value="([^"]*)"/', $page->body, $start);
        preg_match('/name="ends\[' . $i . '\]" value="([^"]*)"/', $page->body, $end);
        $day = array_key_exists($date[1], $changes) ? $changes[$date[1]]
            : (preg_match('/name="offs\[' . $i . '\]" value="1" checked/', $page->body) ? 'off' : [$start[1] ?? '', $end[1] ?? '']);
        $form["dates[$i]"] = $date[1];
        $form["starts[$i]"] = is_array($day) ? $day[0] : '';
        $form["ends[$i]"] = is_array($day) ? $day[1] : '';
        if ($day === 'off') {
            $form["offs[$i]"] = '1';
        }
    }
    return $scheduler->post('/scheduler/index.php', $form);
}

/** Signs an employee in and checks the panel opens (after the password page, when one is due). */
function employeeSignIn(Client $client, string $email, string $password): Response
{
    $client->get('/empleado.php');
    return $client->post('/empleado.php', ['action' => 'login', 'email' => $email, 'password' => $password]);
}

exit(runAgainstApp(dirname(__DIR__), null, function (string $base, string $app): void {
    $today = appToday(dirname(__DIR__));
    $photo = photoUpload();

    $admin = new Client($base);
    $employee = new Client($base); // John
    $scheduler = new Client($base);
    $temporary = new ArrayObject(); // the temporary passwords the dashboard showed

    step('the portal loads', function () use ($base) {
        (new Client($base))->get('/')->expectStatus(200)->expectText('Workforce Management');
    });

    step('a fresh install has no default accounts and opens on the setup', function () use ($base) {
        $guest = new Client($base);
        employeeSignIn($guest, 'john@example.com', 'password123')->expectStatus(200)->expectText('Invalid credentials.');
        $guest->get('/admin/')->expectRedirect('dashboard.php');
        $guest->get('/admin/dashboard.php')->expectRedirect('login.php');
        $guest->get('/admin/login.php')->expectRedirect('setup.php');
    });

    step('the setup creates the administrator, then closes', function () use ($base, $admin) {
        $admin->get('/admin/setup.php')->expectStatus(200)->expectText('Create the administrator account');
        $setup = fn (string $password, string $confirmation) => $admin->post('/admin/setup.php', [
            'username' => 'admin', 'password' => $password, 'confirm_password' => $confirmation,
        ]);
        $setup('short', 'short')->expectStatus(200)->expectText('at least 8 characters');
        $setup('Admin123*', 'Admin123*')->expectStatus(200)->expectText('published as a default');
        $setup(ADMIN_PASSWORD, ADMIN_PASSWORD . 'x')->expectStatus(200)->expectText('don&#039;t match');
        $setup(ADMIN_PASSWORD, ADMIN_PASSWORD)->expectRedirect('dashboard.php');
        $admin->get('/admin/dashboard.php')->expectStatus(200)->expectText('Administrator created.');
        (new Client($base))->get('/admin/setup.php')->expectRedirect('login.php');
        (new Client($base))->get('/admin/login.php')->expectStatus(200)->expectText('name="username"');
    });

    step('the administrator adds employees and a scheduler with temporary passwords', function () use ($admin, $temporary) {
        $admin->get('/admin/dashboard.php')->expectNoText('name="emp_password"');
        $add = fn (string $name, string $email) => $admin->post('/admin/dashboard.php', [
            'action' => 'add_employee', 'emp_name' => $name, 'emp_email' => $email,
        ]);
        $temporary['john'] = temporaryPasswordOn($add('John Doe', 'john@example.com')->expectText('Employee &#039;John Doe&#039; created.'));
        $temporary['jane'] = temporaryPasswordOn($add('Jane Doe', '  Jane@Example.COM '));
        $admin->get('/admin/dashboard.php')->expectText('jane@example.com')->expectNoText('Jane@Example.COM');
        $add('John Again', 'JOHN@example.com')->expectText('already registered')->expectNoText('<code>');
        $add('Nobody', 'not-an-email')->expectText('look like an email');
        $temporary['scheduler'] = temporaryPasswordOn($admin->post('/admin/dashboard.php', [
            'action' => 'add_scheduler', 'sched_email' => 'scheduler@example.com',
        ])->expectText('Scheduler account scheduler@example.com created.'));
    });

    step('a temporary password must be replaced at the first sign-in', function () use ($employee, $temporary) {
        employeeSignIn($employee, 'JOHN@Example.com', $temporary['john'])->expectRedirect('empleado.php');
        $employee->get('/empleado.php')->expectRedirect('password.php');
        $employee->get('/password.php')->expectStatus(200)->expectText('Choose your password');
        $change = fn (string $current, string $new) => $employee->post('/password.php', [
            'current_password' => $current, 'new_password' => $new, 'confirm_password' => $new,
        ]);
        $change('wrong', JOHN_PASSWORD)->expectStatus(200)->expectText('current password isn&#039;t right');
        $change($temporary['john'], 'password123')->expectStatus(200)->expectText('published as a default');
        $change($temporary['john'], $temporary['john'])->expectStatus(200)->expectText('must be different');
        choosePassword($employee, '/password.php', $temporary['john'], JOHN_PASSWORD, 'empleado.php');
        $employee->get('/empleado.php')->expectStatus(200)->expectText('Your password was changed.')->expectText('John Doe');
    });

    step('a replaced temporary password and a wrong password are refused', function () use ($base, $temporary) {
        employeeSignIn(new Client($base), 'john@example.com', $temporary['john'])->expectStatus(200)->expectText('Invalid credentials.');
        employeeSignIn(new Client($base), 'john@example.com', 'wrong')->expectStatus(200)->expectText('Invalid credentials.');
    });

    step('the employee clocks in with a photo', function () use ($employee, $photo) {
        $employee->post('/empleado.php', [
            'record_type' => 'entrada', 'latitude' => '39.7392', 'longitude' => '-104.9903', 'accuracy' => '12',
        ], $photo)->expectRedirect('empleado.php');
        $employee->get('/empleado.php')->expectText('Clock-in recorded successfully.');
    });

    step('each employee sees only their own punches', function () use ($base, $employee, $temporary) {
        $employee->get('/empleado.php')->expectText('My Records Today')->expectText('class="photo-thumb"');
        $jane = new Client($base);
        employeeSignIn($jane, 'jane@example.com', $temporary['jane'])->expectRedirect('empleado.php');
        choosePassword($jane, '/password.php', $temporary['jane'], JANE_PASSWORD, 'empleado.php');
        $jane->get('/empleado.php')->expectText('Jane Doe')->expectNoText('John Doe')->expectNoText('class="photo-thumb"')
            ->expectNoText('maps.google.com')->expectText('No records for today.');
    });

    step('the scheduler signs in, chooses a password and saves a shift', function () use ($scheduler, $temporary) {
        $scheduler->get('/scheduler/login.php')->expectStatus(200);
        $scheduler->post('/scheduler/login.php', ['email' => 'Scheduler@Example.com', 'password' => $temporary['scheduler']])
            ->expectRedirect('index.php');
        $scheduler->get('/scheduler/index.php')->expectRedirect('password.php');
        choosePassword($scheduler, '/scheduler/password.php', $temporary['scheduler'], SCHEDULER_PASSWORD, 'index.php');
        $page = $scheduler->get('/scheduler/index.php')->expectStatus(200)->expectText('John Doe');
        preg_match('/name="dates\[0\]" value="([0-9-]+)"/', $page->body, $sunday);
        if (!$sunday) {
            throw new Failure('the scheduler grid has no dates');
        }
        saveWeek($scheduler, optionValue($page, 'John Doe'), $sunday[1], [$sunday[1] => ['09:00', '17:00']])
            ->expectRedirect('index.php');
        $scheduler->get('/scheduler/index.php')->expectText('updated successfully');
    });

    step('the employee sees today\'s shift', function () use ($scheduler, $employee, $today) {
        saveWeek($scheduler, optionValue($scheduler->get('/scheduler/index.php'), 'John Doe'), $today, [$today => ['09:00', '17:00']])
            ->expectRedirect('index.php');
        $employee->get('/empleado.php')->expectStatus(200)->expectText('9:00 AM - 5:00 PM');
    });

    step('the scheduler saves a whole week or nothing, and a blank day has no shift', function () use ($scheduler, $employee, $today) {
        $john = optionValue($scheduler->get('/scheduler/index.php'), 'John Doe');
        $week = array_map(fn (int $i) => date('Y-m-d', strtotime("$today -" . date('w', strtotime($today)) . " days +$i days")), range(0, 6));
        $other = $week[0] === $today ? $week[1] : $week[0];
        // One bad day refuses the week: the good day sent with it isn't saved either.
        foreach ([[['09:00', ''], 'needs a start and an end'], [['25:00', '17:00'], 'valid time'], [['09:00', '09:00'], 'same time'],
                  [['20:00', '14:00'], 'longer than 16 hours']] as [$bad, $message]) {
            saveWeek($scheduler, $john, $today, [$today => $bad, $other => ['07:00', '11:00']])->expectStatus(200)
                ->expectText($message)->expectText('value="07:00"');
        }
        $scheduler->get("/scheduler/index.php?employee_id=$john&week_date=$today")->expectNoText('value="07:00"');
        $employee->get('/empleado.php')->expectText('9:00 AM - 5:00 PM');

        // Days of another week, an unknown employee, and a week_date that isn't a date.
        $form = ['action' => 'save_schedule', 'employee_id' => $john, 'week_date' => $today];
        foreach (range(0, 6) as $i) {
            $form["dates[$i]"] = date('Y-m-d', strtotime("$week[0] +" . ($i + 7) . ' days'));
            $form["starts[$i]"] = $form["ends[$i]"] = '';
        }
        $scheduler->post('/scheduler/index.php', $form)->expectStatus(200)->expectText('match the week shown');
        $scheduler->post('/scheduler/index.php', ['employee_id' => '999999'] + $form)->expectStatus(200)->expectText('no longer has access');
        $scheduler->get('/scheduler/index.php?week_date=not-a-date')->expectStatus(200)->expectText("value=\"$week[0]\"")
            ->expectNoText('1970-01-0');

        // An overnight shift, then a blank day: no shift, never "5:00 PM - 5:00 PM".
        saveWeek($scheduler, $john, $today, [$today => ['22:00', '06:00']])->expectRedirect('index.php');
        $employee->get('/empleado.php')->expectText('10:00 PM - 6:00 AM')->expectText('(+1)');
        saveWeek($scheduler, $john, $today, [$today => null])->expectRedirect('index.php');
        $employee->get('/empleado.php')->expectText('You have no schedule assigned for today.')->expectNoText(' PM - ');
        saveWeek($scheduler, $john, $today, [$today => 'off']);
        $employee->get('/empleado.php')->expectText('Day off');
        saveWeek($scheduler, $john, $today, [$today => ['09:00', '17:00']]);
        $employee->get('/empleado.php')->expectText('9:00 AM - 5:00 PM');
    });

    step('two employees with the same name stay apart', function () use ($base, $admin, $scheduler, $photo, $today) {
        $admin->get('/admin/dashboard.php');
        $password = temporaryPasswordOn($admin->post('/admin/dashboard.php', [
            'action' => 'add_employee', 'emp_name' => 'John Doe', 'emp_email' => 'john.second@example.com',
        ]));
        $second = new Client($base);
        employeeSignIn($second, 'john.second@example.com', $password)->expectRedirect('empleado.php');
        choosePassword($second, '/password.php', $password, 'the second john passphrase', 'empleado.php');
        // The other John's punch, photo and shift are not this one's.
        $second->get('/empleado.php')->expectText('No records for today.')->expectNoText('class="photo-thumb"')
            ->expectNoText('9:00 AM - 5:00 PM');
        if (!preg_match('/photo\.php\?id=(\d+)/', $admin->get('/admin/dashboard.php')->body, $id)) {
            throw new Failure('the dashboard has no photo link');
        }
        $second->get("/photo.php?id={$id[1]}")->expectStatus(404);

        // Pickers tell them apart by email, and each filter shows only its own punches.
        $schedulerPage = $scheduler->get('/scheduler/index.php')->expectText('John Doe (john@example.com)')
            ->expectText('John Doe (john.second@example.com)');
        $second->post('/empleado.php', ['record_type' => 'entrada'], $photo)->expectRedirect('empleado.php');
        $dashboard = $admin->get('/admin/dashboard.php');
        $first = optionValue($dashboard, 'John Doe (john@example.com)');
        $other = optionValue($dashboard, 'John Doe (john.second@example.com)');
        $count = fn (string $id) => substr_count($admin->get("/admin/dashboard.php?date=$today&employee=$id")->body, 'value="delete_record"');
        if ($count($first) !== 1 || $count($other) !== 1 || $count('') !== 2) {
            throw new Failure('the employee filter mixes up the two John Does');
        }
        $csv = $admin->get("/admin/export.php?date=$today&employee=$other")->expectStatus(200);
        if (substr_count($csv->body, "\n") !== 2) {
            throw new Failure("the export for one John Doe has the wrong rows:\n{$csv->body}");
        }
        $admin->get('/admin/dashboard.php')
            ->expectText('<div class="stat-number">2</div><div class="stat-label">Present today');
        saveWeek($scheduler, optionValue($schedulerPage, 'John Doe (john.second@example.com)'), $today, [$today => ['13:00', '21:00']])
            ->expectRedirect('index.php');
        $scheduler->get('/scheduler/index.php')->expectText('Weekly schedules for John Doe (john.second@example.com) updated');
        $second->get('/empleado.php')->expectText('1:00 PM - 9:00 PM')->expectNoText('9:00 AM - 5:00 PM');
    });

    step('the daily summary adds up breaks and pairs a night shift across midnight', function () use ($admin, $app) {
        // Punches with set times can't come through the clock-in form, so they go straight into the database.
        $pdo = new PDO("sqlite:$app/data/attendance.sqlite");
        $john = (int) $pdo->query("SELECT id FROM employees WHERE email = 'john@example.com'")->fetchColumn();
        $insert = $pdo->prepare("INSERT INTO attendance_records (employee_id, full_name, record_type, record_date, record_time,
            recorded_at, timezone, photo_path, created_at) VALUES (?, 'John Doe', ?, ?, ?, ?, 'America/Denver', 'uploads/none.png', ?)");
        foreach ([['entrada', '2026-03-02 08:06:00'], ['salida', '2026-03-02 12:31:00'], ['entrada', '2026-03-02 13:15:00'],
                  ['salida', '2026-03-02 17:02:00'], ['entrada', '2026-03-03 22:00:00'], ['salida', '2026-03-04 06:00:00'],
                  ['entrada', '2026-03-05 09:00:00'], ['entrada', '2026-03-06 10:00:00'], ['salida', '2026-03-06 10:00:00']] as [$type, $at]) {
            $insert->execute([$john, $type, substr($at, 0, 10), substr($at, 11), $at, $at]);
        }
        $admin->get("/admin/dashboard.php?date=2026-03-02&employee=$john")->expectText('08:06:00')->expectText('17:02:00')
            ->expectText('08h 12m')->expectText('<div class="stat-number">8.2h</div>');
        $admin->get("/admin/dashboard.php?date=2026-03-03&employee=$john")->expectText('22:00:00')->expectText('06:00:00 <small')
            ->expectText('08h 00m');
        $admin->get("/admin/dashboard.php?date=2026-03-04&employee=$john")->expectNoText('without a clock-in');
        $admin->get("/admin/dashboard.php?date=2026-03-05&employee=$john")->expectText('Open since 09:00:00')
            ->expectText('1 record<')->expectNoText('1 records');
        // In and out within the same second is a finished shift of 0 minutes (issue #53).
        $admin->get("/admin/dashboard.php?date=2026-03-06&employee=$john")->expectText('00h 00m')
            ->expectNoText('Open since')->expectNoText('without a clock-in');
        // Types and counts read in the page's language; the stored value stays entrada / salida (issue #6).
        $admin->get("/admin/dashboard.php?date=2026-03-02&employee=$john")->expectText('4 records')
            ->expectText('badge-entrada">Clock In<')->expectText('badge-salida">Clock Out<')->expectNoText('>ENTRADA<');
        $admin->get("/admin/dashboard.php?date=2026-03-02&employee=$john&lang=es")->expectText('4 registros')
            ->expectText('badge-entrada">Entrada<')->expectText('badge-salida">Salida<');
        $admin->get("/admin/dashboard.php?date=2026-03-05&employee=$john")->expectText('1 registro<');
        $admin->get('/admin/dashboard.php?lang=en');
        $admin->get("/admin/dashboard.php?date=2026-03-02&employee=$john&type=entrada&lang=es")->expectText('08h 12m')
            ->expectText('Tiempo trabajado');
        $admin->get('/admin/dashboard.php?lang=en');
    });

    step('a long day is paged 50 records at a time, and the export streams all of them', function () use ($admin, $app) {
        $pdo = new PDO("sqlite:$app/data/attendance.sqlite");
        $john = (int) $pdo->query("SELECT id FROM employees WHERE email = 'john@example.com'")->fetchColumn();
        $insert = $pdo->prepare("INSERT INTO attendance_records (employee_id, full_name, record_type, record_date, record_time,
            recorded_at, timezone, photo_path, created_at) VALUES (?, 'John Doe', ?, '2026-04-01', ?, ?, 'America/Denver', 'uploads/none.png', ?)");
        $pdo->beginTransaction();
        for ($i = 0; $i < 120; $i++) {
            $time = sprintf('%02d:%02d:00', 6 + intdiv($i, 60), $i % 60);
            $insert->execute([$john, $i % 2 ? 'salida' : 'entrada', $time, "2026-04-01 $time", "2026-04-01 $time"]);
        }
        $pdo->commit();

        $rows = fn (Response $page) => substr_count($page->body, 'value="delete_record"');
        $first = $admin->get('/admin/dashboard.php?date=2026-04-01')->expectText('Showing 1–50 of 120 records')
            ->expectText('loading="lazy"')->expectText('page=2')->expectNoText('← Previous')
            ->expectText('<div class="stat-number">1</div><div class="stat-label">Total filtered');
        if ($rows($first) !== 50 || !str_contains($first->body, '07:59:00')) {
            throw new Failure('page 1 should hold the 50 newest punches');
        }
        $third = $admin->get('/admin/dashboard.php?date=2026-04-01&employee=&type=&page=3')
            ->expectText('Showing 101–120 of 120 records')->expectText('← Previous')->expectNoText('Next →');
        if ($rows($third) !== 20 || !str_contains($third->body, '06:00:00')) {
            throw new Failure('page 3 should hold the 20 oldest punches');
        }
        $admin->get('/admin/dashboard.php?date=2026-04-01&type=entrada')->expectText('of 60 records');
        if ($rows($admin->get('/admin/dashboard.php?date=2026-04-01&page=99')) !== 20) {
            throw new Failure('a page past the end should show the last page');
        }
        $csv = $admin->get('/admin/export.php?date=2026-04-01')->expectStatus(200);
        if (substr_count(trim($csv->body), "\n") !== 120) {
            throw new Failure('the export should hold a header and 120 rows');
        }
        // A delete from page 2 comes back to page 2.
        $second = $admin->get('/admin/dashboard.php?date=2026-04-01&page=2');
        preg_match('/value="delete_record">\s*<input type="hidden" name="id" value="(\d+)"/', $second->body, $id);
        $back = $admin->post('/admin/dashboard.php?date=2026-04-01&employee=&type=&page=2', ['action' => 'delete_record', 'id' => $id[1]])
            ->expectRedirect('dashboard.php');
        if (!str_contains($back->header('location'), 'page=2')) {
            throw new Failure('the delete lost the page: ' . $back->header('location'));
        }
        $admin->get('/admin/dashboard.php?date=2026-04-01&page=2')->expectText('Showing 51–100 of 119 records');
    });

    step('the administrator signs in again and sees the punch', function () use ($base, $admin) {
        $again = new Client($base);
        $again->get('/admin/login.php')->expectStatus(200);
        $again->post('/admin/login.php', ['username' => 'ADMIN', 'password' => ADMIN_PASSWORD])->expectRedirect('dashboard.php');
        $again->get('/admin/dashboard.php')->expectStatus(200)->expectText('John Doe');
        $admin->get('/admin/dashboard.php')->expectStatus(200)->expectText('John Doe');
    });

    step('the database, the photos and the code are not served', function () use ($base, $app) {
        // PHP's built-in server answers a path outside public/ with public/index.php (Apache and Nginx
        // answer 404), so the check is that the file's own bytes never come back.
        $guest = new Client($base);
        $photo = (string) (glob("$app/uploads/*")[0] ?? '');
        $private = [
            '/data/attendance.sqlite' => "$app/data/attendance.sqlite",
            '/includes/config.php' => "$app/includes/config.php",
            '/uploads/' . basename($photo) => $photo,
            '/../data/attendance.sqlite' => "$app/data/attendance.sqlite",
        ];
        foreach ($private as $path => $file) {
            $answer = $guest->get($path);
            if ($answer->status === 200 && $answer->body === (string) file_get_contents($file)) {
                throw new Failure("$path served the private file");
            }
            if (str_starts_with($answer->body, 'SQLite format 3') || str_contains($answer->body, "define('APP_TIMEZONE'")) {
                throw new Failure("$path served private content");
            }
        }
    });

    step('a photo is served only to the admin and to the employee who took it', function () use ($base, $admin, $employee) {
        $john = optionValue($admin->get('/admin/dashboard.php'), 'John Doe (john@example.com)');
        if (!preg_match('/photo\.php\?id=(\d+)/', $admin->get("/admin/dashboard.php?employee=$john")->body, $id)) {
            throw new Failure('the dashboard has no photo link');
        }
        $url = "/photo.php?id={$id[1]}";
        foreach ([$admin, $employee] as $viewer) {
            $image = $viewer->get($url)->expectStatus(200);
            if ($image->header('content-type') !== 'image/png' || $image->header('x-content-type-options') !== 'nosniff') {
                throw new Failure("$url: expected a nosniff image/png");
            }
        }
        $jane = new Client($base);
        employeeSignIn($jane, 'jane@example.com', JANE_PASSWORD)->expectRedirect('empleado.php');
        $jane->get($url)->expectStatus(404);
        (new Client($base))->get($url)->expectStatus(404);
        $admin->get('/photo.php?id=999999')->expectStatus(404);
    });

    step('deletes and resets ask for confirmation in every language', function () use ($admin) {
        foreach (['en' => 'this employee&#039;s access', 'es' => 'eliminar el acceso de este empleado'] as $lang => $question) {
            $admin->get("/admin/dashboard.php?lang=$lang")
                ->expectText('data-confirm="')
                ->expectText($question)
                ->expectNoText('onclick="return confirm(');
        }
        $admin->get('/admin/dashboard.php?lang=en')->expectText('Give John Doe a new temporary password?');
        $admin->get('/assets/app.js')->expectStatus(200)->expectText("getAttribute('data-confirm')");
    });

    step('the CSV export answers with the punch', function () use ($admin) {
        $csv = $admin->get('/admin/export.php')->expectStatus(200)->expectText('John Doe');
        if (!str_starts_with($csv->header('content-type'), 'text/csv')) {
            throw new Failure('the export is not text/csv');
        }
    });

    step('a POST without the form token, or with another one, changes nothing', function () use ($base) {
        $guest = new Client($base);
        $guest->get('/empleado.php');
        $login = ['action' => 'login', 'email' => 'john@example.com', 'password' => JOHN_PASSWORD];
        $guest->post('/empleado.php', ['csrf_token' => ''] + $login)->expectStatus(400)->expectText('This form expired');
        $guest->post('/empleado.php', ['csrf_token' => str_repeat('0', 64)] + $login)->expectStatus(400);
        $guest->get('/empleado.php')->expectText('name="password"');
    });

    step('deletes only happen as a POST with the token', function () use ($admin, $app) {
        $page = $admin->get('/admin/dashboard.php')->expectStatus(200);
        if (!preg_match('/jane@example\.com<\/td>.*?name="id" value="(\d+)"/s', $page->body, $jane)) {
            throw new Failure('no forms next to jane@example.com');
        }
        $admin->get("/admin/dashboard.php?delete_emp={$jane[1]}")->expectStatus(200);
        $admin->get('/admin/dashboard.php')->expectText('jane@example.com');
        $admin->post('/admin/dashboard.php?date=', ['action' => 'delete_employee', 'id' => $jane[1], 'csrf_token' => ''])->expectStatus(400);
        $admin->get('/admin/dashboard.php')->expectText('jane@example.com');
        $admin->post('/admin/dashboard.php', ['action' => 'delete_employee', 'id' => $jane[1]])->expectRedirect('dashboard.php');
        $admin->get('/admin/dashboard.php')->expectNoText('jane@example.com');

        if (!preg_match('/value="delete_record">\s*<input type="hidden" name="id" value="(\d+)"/', $page->body, $record)) {
            throw new Failure('no delete form for the punch');
        }
        $photos = count(glob("$app/uploads/*"));
        $admin->get("/admin/dashboard.php?delete={$record[1]}")->expectStatus(200);
        if (count(glob("$app/uploads/*")) !== $photos) {
            throw new Failure('a GET link deleted the punch photo');
        }
        $admin->post('/admin/dashboard.php?type=entrada', ['action' => 'delete_record', 'id' => $record[1]])
            ->expectRedirect('dashboard.php');
        if (count(glob("$app/uploads/*")) !== $photos - 1) {
            throw new Failure('deleting the punch left its photo behind');
        }
        if (substr_count($admin->get('/admin/dashboard.php')->body, 'value="delete_record"') !== substr_count($page->body, 'value="delete_record"') - 1) {
            throw new Failure('the punch is still listed after its delete');
        }
    });

    step('an employee deleted while signed in is signed out at their next request', function () use ($base, $admin, $photo) {
        $admin->get('/admin/dashboard.php');
        $password = temporaryPasswordOn($admin->post('/admin/dashboard.php', [
            'action' => 'add_employee', 'emp_name' => 'Temp Worker', 'emp_email' => 'temp.worker@example.com',
        ])->expectStatus(200)->expectText('Temp Worker'));

        $temp = new Client($base);
        employeeSignIn($temp, 'temp.worker@example.com', $password)->expectRedirect('empleado.php');
        choosePassword($temp, '/password.php', $password, TEMP_WORKER_PASSWORD, 'empleado.php');
        $temp->get('/empleado.php')->expectText('Temp Worker')->expectText('?logout=1');

        $page = $admin->get('/admin/dashboard.php');
        if (!preg_match('/temp\.worker@example\.com<\/td>.*?name="id" value="(\d+)"/s', $page->body, $id)) {
            throw new Failure('no forms next to temp.worker@example.com');
        }
        $admin->post('/admin/dashboard.php', ['action' => 'delete_employee', 'id' => $id[1]])->expectRedirect('dashboard.php');

        $temp->post('/empleado.php', ['record_type' => 'entrada'], $photo)
            ->expectStatus(200)->expectText('name="password"')->expectNoText('recorded successfully');
        $temp->get('/empleado.php')->expectNoText('?logout=1');
        $admin->get('/admin/dashboard.php')->expectNoText('Temp Worker');
    });

    step('removing access keeps the history, and adding the email again brings it back', function () use ($base, $admin, $photo, $today) {
        $admin->get('/admin/dashboard.php');
        $password = temporaryPasswordOn($admin->post('/admin/dashboard.php', [
            'action' => 'add_employee', 'emp_name' => 'Rehire Test', 'emp_email' => 'rehire@example.com',
        ]));
        $worker = new Client($base);
        employeeSignIn($worker, 'rehire@example.com', $password)->expectRedirect('empleado.php');
        choosePassword($worker, '/password.php', $password, 'rehire test passphrase', 'empleado.php');
        $worker->post('/empleado.php', ['record_type' => 'entrada'], $photo)->expectRedirect('empleado.php');

        $page = $admin->get('/admin/dashboard.php');
        if (!preg_match('/rehire@example\.com<\/td>.*?name="id" value="(\d+)"/s', $page->body, $id)) {
            throw new Failure('no forms next to rehire@example.com');
        }
        $admin->post('/admin/dashboard.php', ['action' => 'delete_employee', 'id' => $id[1]])->expectRedirect('dashboard.php');
        $after = $admin->get("/admin/dashboard.php?date=$today")->expectNoText('rehire@example.com</td>')
            ->expectText('Rehire Test — access removed');
        if (!preg_match('/<td>Rehire Test<\/td>/', $after->body)) {
            throw new Failure('the punch of a removed employee lost its name');
        }
        $worker->get('/empleado.php')->expectText('name="password"');
        employeeSignIn(new Client($base), 'rehire@example.com', 'rehire test passphrase')->expectText('Invalid credentials.');

        $again = temporaryPasswordOn($admin->post('/admin/dashboard.php', [
            'action' => 'add_employee', 'emp_name' => 'Rehire Test', 'emp_email' => 'Rehire@Example.com',
        ])->expectText('reactivated'));
        $back = new Client($base);
        employeeSignIn($back, 'rehire@example.com', $again)->expectRedirect('empleado.php');
        choosePassword($back, '/password.php', $again, 'rehire test again', 'empleado.php');
        $back->get('/empleado.php')->expectText('class="photo-thumb"')->expectNoText('No records for today.');
        $admin->get('/admin/dashboard.php')->expectText('rehire@example.com</td>')->expectNoText('access removed');
    });

    step('a photo PHP refuses is explained, and the limit is the one PHP allows', function () use ($employee) {
        // The test server runs with upload_max_filesize=1M (tests/lib.php), below the app's 5 MB.
        $page = $employee->get('/empleado.php')->expectText('up to 1 MB.')->expectText('data-max-bytes="1048576"');
        preg_match('/name="record_type" value="(\w+)"/', $page->body, $next); // the punch the panel offers
        $big = ['photo' => ['name' => 'big.png', 'type' => 'image/png',
            'data' => base64_decode(PNG_1X1) . str_repeat("\0", 1536 * 1024)]];
        $employee->post('/empleado.php', ['record_type' => $next[1]], $big)->expectStatus(200)
            ->expectText('The photo is larger than 1 MB')->expectNoText('You must upload a valid photo');
        $employee->post('/empleado.php', ['record_type' => $next[1]])->expectStatus(200)->expectText('You must upload a valid photo');
        $text = ['photo' => ['name' => 'note.png', 'type' => 'image/png', 'data' => 'not an image']];
        $employee->post('/empleado.php', ['record_type' => $next[1]], $text)->expectStatus(200)->expectText('Only JPG, PNG or WEBP images are allowed.');
    });

    step('only the next punch is accepted, once, and a refresh repeats nothing', function () use ($base, $admin, $photo, $app) {
        $admin->get('/admin/dashboard.php');
        $password = temporaryPasswordOn($admin->post('/admin/dashboard.php', [
            'action' => 'add_employee', 'emp_name' => 'Punch Test', 'emp_email' => 'punch.test@example.com',
        ]));
        $worker = new Client($base);
        employeeSignIn($worker, 'punch.test@example.com', $password)->expectRedirect('empleado.php');
        choosePassword($worker, '/password.php', $password, 'punch test passphrase', 'empleado.php');
        $punches = function () use ($app): int {
            $pdo = new PDO("sqlite:$app/data/attendance.sqlite");
            return (int) $pdo->query("SELECT COUNT(*) FROM attendance_records r JOIN employees e ON e.id = r.employee_id
                WHERE e.email = 'punch.test@example.com'")->fetchColumn();
        };
        $photos = fn () => count(glob("$app/uploads/*"));

        $worker->get('/empleado.php')->expectText('name="record_type" value="entrada"')->expectNoText('value="salida"')
            ->expectText('data-submit-once');
        $before = $photos();
        $worker->post('/empleado.php', ['record_type' => 'salida'], $photo)->expectStatus(200)
            ->expectText('You haven&#039;t clocked in');
        $worker->post('/empleado.php', ['record_type' => 'entrada'], $photo)->expectRedirect('empleado.php');
        $worker->get('/empleado.php')->expectText('Clock-in recorded successfully.')->expectText('name="record_type" value="salida"')
            ->expectNoText('value="entrada"');
        $worker->get('/empleado.php')->expectNoText('Clock-in recorded successfully.');
        $worker->post('/empleado.php', ['record_type' => 'entrada'], $photo)->expectStatus(200)->expectText('already clocked in');
        if ($punches() !== 1 || $photos() !== $before + 1) {
            throw new Failure('a refused punch was saved, or left its photo behind');
        }
        $worker->post('/empleado.php', ['record_type' => 'salida'], $photo)->expectRedirect('empleado.php');
        $worker->get('/empleado.php')->expectText('Clock-out recorded successfully.')->expectText('value="entrada"');
        $worker->post('/empleado.php', ['record_type' => 'salida'], $photo)->expectText('You haven&#039;t clocked in');
        if ($punches() !== 2) {
            throw new Failure('expected exactly 2 punches, got ' . $punches());
        }
    });

    step('a location must be numbers in range, and a missing or rough one is flagged', function () use ($base, $admin, $photo, $app) {
        $worker = new Client($base);
        employeeSignIn($worker, 'punch.test@example.com', 'punch test passphrase')->expectRedirect('empleado.php');
        $worker->get('/empleado.php')->expectText('data-require-location="0"')->expectNoText('<script>');
        $worker->post('/empleado.php', ['record_type' => 'entrada', 'latitude' => '95', 'longitude' => '-104.99', 'accuracy' => '10'], $photo)
            ->expectRedirect('empleado.php');
        $worker->post('/empleado.php', ['record_type' => 'salida', 'latitude' => '39.7392', 'longitude' => '-104.9903', 'accuracy' => 'far'], $photo)
            ->expectRedirect('empleado.php');
        $worker->post('/empleado.php', ['record_type' => 'entrada', 'latitude' => ' 39.74 ', 'longitude' => '-104.99', 'accuracy' => '450'], $photo)
            ->expectRedirect('empleado.php');
        $pdo = new PDO("sqlite:$app/data/attendance.sqlite");
        $stored = $pdo->query("SELECT r.latitude, r.longitude, r.accuracy FROM attendance_records r JOIN employees e ON e.id = r.employee_id
            WHERE e.email = 'punch.test@example.com' ORDER BY r.id DESC LIMIT 3")->fetchAll(PDO::FETCH_NUM);
        if ($stored !== [['39.74', '-104.99', '450'], ['39.7392', '-104.9903', null], [null, null, null]]) {
            throw new Failure('locations stored wrongly: ' . json_encode($stored));
        }
        $dashboard = $admin->get('/admin/dashboard.php?employee=' . optionValue($admin->get('/admin/dashboard.php'), 'Punch Test'));
        $dashboard->expectText('± 450 m')->expectText('Approximate')->expectText('No location')->expectText('rel="noopener noreferrer"');
        $worker->get('/empleado.php')->expectText('± 450 m')->expectText('No location');
    });

    step('with allowed places, a punch outside them is saved and flagged with its distance', function () use ($base, $admin, $photo, $app) {
        $dashboard = '/admin/dashboard.php';
        $add = fn (array $place) => $admin->post($dashboard, ['action' => 'add_place'] + $place);
        $admin->get($dashboard)->expectText('No places yet, so punches aren');
        $office = ['place_name' => 'Main <office>', 'place_coordinates' => '39.7392, -104.9903', 'place_radius' => '150'];
        $add(['place_coordinates' => '139, 10'] + $office)->expectStatus(200)->expectText('valid coordinates')->expectText('value="Main &lt;office&gt;"');
        $add(['place_radius' => '5'] + $office)->expectStatus(200)->expectText('between 20 and 50000');
        $add(['place_name' => ' '] + $office)->expectStatus(200)->expectText('Give the place a name');
        $add($office)->expectRedirect('dashboard.php');
        $admin->get($dashboard)->expectText('Main &lt;office&gt;')->expectText('saved and flagged')->expectNoText('Main <office>');

        $worker = new Client($base);
        employeeSignIn($worker, 'punch.test@example.com', 'punch test passphrase')->expectRedirect('empleado.php');
        $worker->get('/empleado.php')->expectText('data-require-location="0"');
        $punch = function (string $type, string $latitude, string $accuracy) use ($worker, $photo): Response {
            $worker->post('/empleado.php', ['record_type' => $type, 'latitude' => $latitude, 'longitude' => '-104.9903', 'accuracy' => $accuracy], $photo)->expectRedirect('empleado.php');
            return $worker->get('/empleado.php');
        };
        $punch('salida', '39.7402', '10')->expectText('Clock-out recorded successfully.')->expectNoText('Outside');
        $punch('entrada', '39.7592', '10')->expectText('outside the allowed places: 2.2 km from Main &lt;office&gt;')->expectText('Outside · 2.2 km');
        $punch('salida', '', '')->expectNoText('It was marked as outside'); // no location: "No location", as before

        $pdo = new PDO("sqlite:$app/data/attendance.sqlite");
        $stored = $pdo->query("SELECT place_name, place_distance_m, outside_area FROM attendance_records ORDER BY id DESC LIMIT 3")->fetchAll(PDO::FETCH_NUM);
        if ($stored !== [[null, null, null], ['Main <office>', 2224, 1], ['Main <office>', 111, 0]]) {
            throw new Failure('stored wrongly: ' . json_encode($stored));
        }
        $admin->get("$dashboard?area=outside")->expectText('Outside · 2.2 km')->expectText('Showing 1–1 of 1 record');
        $csv = $admin->get('/admin/export.php?area=outside')->body;
        if (substr_count(trim($csv), "\n") !== 1 || !str_contains($csv, ',2224,outside') || !str_contains($csv, 'Timezone,Place,"Distance (m)",Area')) {
            throw new Failure('the export of outside punches is wrong: ' . $csv);
        }

        // Deleting the place stops the checks and leaves what was recorded.
        $id = (string) $pdo->query("SELECT id FROM places")->fetchColumn();
        $admin->get($dashboard);
        $admin->post($dashboard, ['action' => 'delete_place', 'id' => $id])->expectRedirect('dashboard.php');
        $admin->get("$dashboard?area=outside")->expectText('No places yet, so punches aren')->expectText('Outside · 2.2 km');
        $punch('entrada', '10', '10')->expectNoText('It was marked as outside');
    });

    step('every page sends the security headers and runs no inline script', function () use ($base, $admin, $employee, $scheduler) {
        $pages = [
            [new Client($base), '/'], [new Client($base), '/empleado.php'], [new Client($base), '/admin/login.php'],
            [new Client($base), '/scheduler/login.php'], [$employee, '/empleado.php'], [$employee, '/password.php'],
            [$admin, '/admin/dashboard.php'], [$admin, '/admin/password.php'], [$scheduler, '/scheduler/index.php'],
            [$scheduler, '/scheduler/password.php'],
        ];
        foreach ($pages as [$client, $path]) {
            $page = $client->get($path)->expectStatus(200);
            $csp = $page->header('content-security-policy');
            foreach (["script-src 'self'", "frame-ancestors 'none'", "form-action 'self'", "object-src 'none'"] as $rule) {
                if (!str_contains($csp, $rule)) {
                    throw new Failure("$path: the Content-Security-Policy lacks $rule");
                }
            }
            if (str_contains($csp, "script-src 'self' 'unsafe-inline'")) {
                throw new Failure("$path: the policy allows inline scripts");
            }
            foreach (['x-frame-options' => 'DENY', 'x-content-type-options' => 'nosniff', 'referrer-policy' => 'same-origin'] as $name => $value) {
                if ($page->header($name) !== $value) {
                    throw new Failure("$path: expected $name: $value, got '{$page->header($name)}'");
                }
            }
            // The policy would block these, so a page that still had one would silently break.
            if (preg_match('/<script(?![^>]*\bsrc=)[^>]*>/i', $page->body, $inline) || preg_match('/<[^>]+\son[a-z]+\s*=/i', $page->body, $inline)) {
                throw new Failure("$path: inline script left: $inline[0]");
            }
        }
        $scheduler->get('/scheduler/index.php')->expectText('data-autosubmit')->expectText('assets/scheduler.js')
            ->expectText('Scheduler: scheduler@example.com')->expectNoText('<style>');
        $scheduler->get('/scheduler/index.php?lang=es')->expectText('Planificador: scheduler@example.com');
        $scheduler->get('/scheduler/index.php?lang=en');
        foreach (['/', '/empleado.php'] as $path) {
            (new Client($base))->get($path)->expectNoText('<style>');
        }
        $employee->get('/empleado.php')->expectNoText(' style="');
        $scheduler->get('/assets/scheduler.js')->expectStatus(200)->expectText('off-toggle');
    });

    step('a reset gives a new temporary password and the old one stops working', function () use ($base, $admin, $scheduler) {
        $page = $admin->get('/admin/dashboard.php');
        if (!preg_match('/value="reset_scheduler_password">\s*<input type="hidden" name="id" value="(\d+)"/', $page->body, $id)) {
            throw new Failure('no reset form for the scheduler');
        }
        $password = temporaryPasswordOn($admin->post('/admin/dashboard.php', ['action' => 'reset_scheduler_password', 'id' => $id[1]])
            ->expectText('New temporary password for scheduler@example.com.'));

        $scheduler->get('/scheduler/index.php')->expectRedirect('password.php');
        $again = new Client($base);
        $again->get('/scheduler/login.php');
        $again->post('/scheduler/login.php', ['email' => 'scheduler@example.com', 'password' => SCHEDULER_PASSWORD])
            ->expectStatus(200)->expectText('Incorrect credentials.');
        $again->post('/scheduler/login.php', ['email' => 'scheduler@example.com', 'password' => $password])->expectRedirect('index.php');
        $again->get('/scheduler/index.php')->expectRedirect('password.php');
    });

    step('deleting a scheduler account ends its session', function () use ($admin, $scheduler) {
        $page = $admin->get('/admin/dashboard.php');
        if (!preg_match('/value="delete_scheduler">\s*<input type="hidden" name="id" value="(\d+)"/', $page->body, $id)) {
            throw new Failure('no delete form for the scheduler');
        }
        $admin->post('/admin/dashboard.php', ['action' => 'delete_scheduler', 'id' => $id[1]])->expectRedirect('dashboard.php');
        $admin->get('/admin/dashboard.php')->expectText('No scheduler accounts yet.');
        $scheduler->get('/scheduler/index.php')->expectRedirect('login.php');
        $scheduler->get('/scheduler/password.php')->expectRedirect('login.php');
    });

    step('five wrong passwords hold that account back, and only that one', function () use ($base, $admin) {
        $admin->get('/admin/dashboard.php');
        $password = temporaryPasswordOn($admin->post('/admin/dashboard.php', [
            'action' => 'add_employee', 'emp_name' => 'Lock Test', 'emp_email' => 'lock.test@example.com',
        ]));
        $guest = new Client($base);
        for ($i = 1; $i <= 5; $i++) {
            employeeSignIn($guest, 'lock.test@example.com', "wrong $i")->expectStatus(200)->expectText('Invalid credentials.');
        }
        employeeSignIn($guest, 'LOCK.test@example.com', $password)->expectStatus(200)
            ->expectText('Too many failed attempts. Try again in 15 minutes.');
        employeeSignIn(new Client($base), 'john@example.com', JOHN_PASSWORD)->expectRedirect('empleado.php');
    });

    step('failed administrator sign-ins are held back and reported', function () use ($base, $admin) {
        $guest = new Client($base);
        $guest->get('/admin/login.php');
        for ($i = 1; $i <= 5; $i++) {
            $guest->post('/admin/login.php', ['username' => 'nobody', 'password' => "guess $i"])
                ->expectStatus(200)->expectText('Incorrect username or password.');
        }
        $guest->post('/admin/login.php', ['username' => 'Nobody', 'password' => 'guess 6'])
            ->expectStatus(200)->expectText('Too many failed attempts');
        $admin->get('/admin/dashboard.php')->expectText('5 failed administrator sign-ins in the last 24 hours');
    });

    step('pages that need a session send guests to their login', function () use ($base) {
        $guest = new Client($base);
        $guest->get('/admin/dashboard.php')->expectRedirect('login.php');
        $guest->get('/admin/export.php')->expectRedirect('login.php');
        $guest->get('/admin/password.php')->expectRedirect('login.php');
        $guest->get('/scheduler/index.php')->expectRedirect('login.php');
        $guest->get('/password.php')->expectRedirect('empleado.php');
    });

    step('each role logs out', function () use ($employee, $scheduler, $admin) {
        $employee->get('/empleado.php?logout=1')->expectRedirect('empleado.php');
        $scheduler->get('/scheduler/logout.php')->expectRedirect('login.php');
        $admin->get('/admin/logout.php')->expectRedirect('login.php');
        $admin->get('/admin/dashboard.php')->expectRedirect('login.php');
    });

    step('the session cookie is HttpOnly and SameSite=Lax', function () use ($base) {
        $page = (new Client($base))->get('/empleado.php');
        $cookie = implode("\n", $page->headers['set-cookie'] ?? []);
        if (!preg_match('/^PHPSESSID=.*;\s*HttpOnly/mi', $cookie) || !preg_match('/^PHPSESSID=.*;\s*SameSite=Lax/mi', $cookie)) {
            throw new Failure("session cookie without HttpOnly or SameSite=Lax: $cookie");
        }
    });

    step('a planted session ID is refused, and signing in gets a new one', function () use ($base) {
        $victim = new Client($base);
        $victim->setCookie('PHPSESSID', 'planted0000000000000000000000001');
        $victim->get('/empleado.php');
        if ($victim->cookie('PHPSESSID') === 'planted0000000000000000000000001') {
            throw new Failure('the server accepted a session ID it never created');
        }
        $before = $victim->cookie('PHPSESSID');
        $victim->post('/empleado.php', ['action' => 'login', 'email' => 'john@example.com', 'password' => JOHN_PASSWORD])
            ->expectRedirect('empleado.php');
        if ($victim->cookie('PHPSESSID') === $before) {
            throw new Failure('signing in kept the same session ID');
        }
    });

    step('logging out of one role keeps the others signed in', function () use ($base) {
        $both = new Client($base);
        employeeSignIn($both, 'john@example.com', JOHN_PASSWORD)->expectRedirect('empleado.php');
        $both->get('/admin/login.php');
        $both->post('/admin/login.php', ['username' => 'admin', 'password' => ADMIN_PASSWORD])->expectRedirect('dashboard.php');
        $both->get('/admin/logout.php')->expectRedirect('login.php');
        $both->get('/admin/dashboard.php')->expectRedirect('login.php');
        $both->get('/empleado.php')->expectStatus(200)->expectText('?logout=1');
        $both->get('/empleado.php?logout=1')->expectRedirect('empleado.php');
        $both->get('/empleado.php')->expectNoText('?logout=1')->expectText('name="password"');
    });

    step('twenty failures from one address hold the whole address back', function () use ($base) {
        // Last on purpose: from here on, every sign-in from this test's address is refused.
        $guest = new Client($base);
        for ($i = 1; $i <= 25; $i++) {
            if (str_contains(employeeSignIn($guest, "guess-$i@example.com", 'wrong')->body, 'Too many failed attempts')) {
                break;
            }
        }
        if ($i > 25) {
            throw new Failure('25 failures from one address were never held back');
        }
        employeeSignIn(new Client($base), 'john@example.com', JOHN_PASSWORD)->expectStatus(200)->expectText('Too many failed attempts');
    });
}));
