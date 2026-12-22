<?php
/**
 * Smoke test: walks through the main flow of each role on a fresh install.
 *
 * It copies the app to a temporary folder (your own data/ and uploads/ are never read or touched),
 * serves the copy's public/ folder with PHP's built-in server and signs in as each role with the
 * seeded accounts.
 * It fails on the first broken step, and when PHP logged any warning, notice or deprecation.
 *
 * Usage: php tests/smoke.php
 */

declare(strict_types=1);

const SKIP = ['.git', '.github', 'data', 'uploads', 'docs', 'tests'];

// A 1×1 PNG, enough for the photo check (finfo reads the real type).
const PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

final class Failure extends RuntimeException {}

/** A browser with its own cookies, so each role keeps its own session. */
final class Client
{
    /** @var array<string,string> */
    private array $cookies = [];

    /** The CSRF token of the last form this client loaded; post() sends it unless told otherwise. */
    private string $token = '';

    public function __construct(private string $base) {}

    public function cookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function setCookie(string $name, string $value): void
    {
        $this->cookies[$name] = $value;
    }

    public function get(string $path): Response
    {
        return $this->send('GET', $path);
    }

    /**
     * @param array<string,string> $fields
     * @param array<string,array{name:string,type:string,data:string}> $files
     */
    public function post(string $path, array $fields, array $files = []): Response
    {
        if (!array_key_exists('csrf_token', $fields)) {
            if ($this->token === '') {
                throw new Failure("POST $path: load a form first, to get its token");
            }
            $fields = ['csrf_token' => $this->token] + $fields;
        }
        if (!$files) {
            return $this->send('POST', $path, http_build_query($fields), 'application/x-www-form-urlencoded');
        }
        $boundary = '----smoke' . bin2hex(random_bytes(8));
        $body = '';
        foreach ($fields as $name => $value) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        foreach ($files as $name => $file) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"; filename=\"{$file['name']}\"\r\n"
                . "Content-Type: {$file['type']}\r\n\r\n{$file['data']}\r\n";
        }
        $body .= "--$boundary--\r\n";
        return $this->send('POST', $path, $body, "multipart/form-data; boundary=$boundary");
    }

    private function send(string $method, string $path, ?string $body = null, ?string $type = null): Response
    {
        $headers = ['Accept-Language: en'];
        if ($this->cookies) {
            $pairs = [];
            foreach ($this->cookies as $name => $value) {
                $pairs[] = "$name=$value";
            }
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        if ($type !== null) {
            $headers[] = "Content-Type: $type";
        }
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body ?? '',
            'follow_location' => 0,
            'ignore_errors' => true,
            'timeout' => 15,
        ]]);
        $content = @file_get_contents($this->base . $path, false, $context);
        if ($content === false) {
            throw new Failure("$method $path: no answer from the server");
        }
        $raw = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);

        if (preg_match('/name="csrf_token" value="([0-9a-f]+)"/', $content, $token)) {
            $this->token = $token[1];
        }

        $status = (int) (explode(' ', $raw[0] ?? '')[1] ?? 0);
        $headers = [];
        foreach (array_slice($raw, 1) as $line) {
            [$name, $value] = array_map('trim', explode(':', $line, 2) + [1 => '']);
            $name = strtolower($name);
            if ($name === 'set-cookie') {
                [$pair] = explode(';', $value, 2);
                [$cookie, $cookieValue] = explode('=', $pair, 2) + [1 => ''];
                if ($cookieValue === '' || $cookieValue === 'deleted') {
                    unset($this->cookies[$cookie]);
                } else {
                    $this->cookies[$cookie] = $cookieValue;
                }
            }
            $headers[$name][] = $value;
        }
        return new Response($method . ' ' . $path, $status, $headers, $content);
    }
}

final class Response
{
    /** @param array<string,list<string>> $headers */
    public function __construct(
        public string $request,
        public int $status,
        public array $headers,
        public string $body,
    ) {}

    public function header(string $name): string
    {
        $values = $this->headers[strtolower($name)] ?? [];
        return (string) end($values);
    }

    public function expectStatus(int $status): self
    {
        if ($this->status !== $status) {
            throw new Failure("{$this->request}: expected HTTP $status, got {$this->status}");
        }
        return $this;
    }

    public function expectRedirect(string $to): self
    {
        $this->expectStatus(302);
        $location = $this->header('location');
        if (!str_ends_with(parse_url($location, PHP_URL_PATH) ?? '', $to)) {
            throw new Failure("{$this->request}: expected a redirect to $to, got '$location'");
        }
        return $this;
    }

    public function expectText(string $text): self
    {
        if (!str_contains($this->body, $text)) {
            throw new Failure("{$this->request}: expected the page to contain '$text'");
        }
        return $this;
    }

    public function expectNoText(string $text): self
    {
        if (str_contains($this->body, $text)) {
            throw new Failure("{$this->request}: expected the page not to contain '$text'");
        }
        return $this;
    }
}

function step(string $name, callable $fn): void
{
    $fn();
    echo "ok   $name\n";
}

function copyApp(string $from, string $to): void
{
    mkdir($to, 0775, true);
    foreach (scandir($from) as $entry) {
        if ($entry === '.' || $entry === '..' || in_array($entry, SKIP, true)) {
            continue;
        }
        $source = "$from/$entry";
        if (is_dir($source)) {
            $items = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            mkdir("$to/$entry", 0775, true);
            foreach ($items as $item) {
                $target = "$to/$entry/" . $items->getSubPathname();
                $item->isDir() ? @mkdir($target, 0775, true) : copy($item->getPathname(), $target);
            }
        } else {
            copy($source, "$to/$entry");
        }
    }
}

function removeTree(string $path): void
{
    if (!file_exists($path)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($path);
}

function freePort(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $name = stream_socket_get_name($socket, false);
    fclose($socket);
    return (int) substr($name, strrpos($name, ':') + 1);
}

$root = dirname(__DIR__);
$work = sys_get_temp_dir() . '/wfm-smoke-' . bin2hex(random_bytes(4));
$app = "$work/app";
$errorLog = "$work/php-errors.log";
mkdir("$work/sessions", 0775, true);
copyApp($root, $app);

$port = freePort();
$base = "http://127.0.0.1:$port";
$server = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$app/public",
        '-d', 'error_reporting=' . E_ALL, '-d', 'display_errors=0', '-d', 'log_errors=1',
        '-d', "error_log=$errorLog", '-d', "session.save_path=$work/sessions"],
    [0 => ['pipe', 'r'], 1 => ['file', "$work/server.log", 'w'], 2 => ['file', "$work/server.log", 'a']],
    $pipes,
    $app
);

$exit = 0;
try {
    $deadline = microtime(true) + 10;
    while (!($probe = @fsockopen('127.0.0.1', $port)) && microtime(true) < $deadline) {
        usleep(100_000);
    }
    if (!$probe) {
        throw new Failure('the built-in server did not start');
    }
    fclose($probe);

    // "Today" in the app's own timezone, as the app computes it.
    preg_match("/'APP_TIMEZONE',\s*'([^']+)'/", (string) file_get_contents("$root/includes/config.php"), $zone);
    $today = (new DateTime('now', new DateTimeZone($zone[1] ?? 'UTC')))->format('Y-m-d');
    $photo = ['photo' => ['name' => 'photo.png', 'type' => 'image/png', 'data' => base64_decode(PNG_1X1)]];

    $employee = new Client($base);
    $scheduler = new Client($base);
    $admin = new Client($base);

    step('the portal loads', function () use ($employee) {
        $employee->get('/')->expectStatus(200)->expectText('Workforce Management');
    });

    step('an employee signs in', function () use ($employee) {
        $employee->get('/empleado.php')->expectStatus(200);
        $employee->post('/empleado.php', ['action' => 'login', 'email' => 'john@example.com', 'password' => 'password123'])
            ->expectRedirect('empleado.php');
        $employee->get('/empleado.php')->expectStatus(200)->expectText('John Doe');
    });

    step('a wrong password is refused', function () use ($base) {
        $guest = new Client($base);
        $guest->get('/empleado.php');
        $guest->post('/empleado.php', ['action' => 'login', 'email' => 'john@example.com', 'password' => 'wrong'])
            ->expectStatus(200)->expectText('Invalid credentials.');
    });

    step('the employee clocks in with a photo', function () use ($employee, $photo) {
        $employee->post('/empleado.php', [
            'record_type' => 'entrada', 'latitude' => '39.7392', 'longitude' => '-104.9903', 'accuracy' => '12',
        ], $photo)->expectStatus(200)->expectText('Clock-in recorded successfully.');
    });

    step('each employee sees only their own punches', function () use ($base, $employee) {
        $employee->get('/empleado.php')->expectText('My Records Today')->expectText('class="photo-thumb"');
        $jane = new Client($base);
        $jane->get('/empleado.php');
        $jane->post('/empleado.php', ['action' => 'login', 'email' => 'jane@example.com', 'password' => 'password123'])
            ->expectRedirect('empleado.php');
        $jane->get('/empleado.php')->expectText('Jane Doe')->expectNoText('John Doe')->expectNoText('class="photo-thumb"')
            ->expectNoText('maps.google.com')->expectText('No records for today.');
    });

    step('the scheduler signs in and saves a shift', function () use ($scheduler) {
        $scheduler->get('/scheduler/login.php')->expectStatus(200);
        $scheduler->post('/scheduler/login.php', ['email' => 'scheduler@example.com', 'password' => 'password123'])
            ->expectRedirect('index.php');
        $page = $scheduler->get('/scheduler/index.php')->expectStatus(200)->expectText('John Doe');
        preg_match('/name="dates\[0\]" value="([0-9-]+)"/', $page->body, $sunday);
        if (!$sunday) {
            throw new Failure('the scheduler grid has no dates');
        }
        $scheduler->post('/scheduler/index.php', [
            'action' => 'save_schedule', 'employee_name' => 'John Doe',
            'dates[0]' => $sunday[1], 'starts[0]' => '09:00', 'ends[0]' => '17:00',
        ])->expectStatus(200)->expectText('updated successfully');
    });

    step('the employee sees today\'s shift', function () use ($scheduler, $employee, $today) {
        $scheduler->post('/scheduler/index.php', [
            'action' => 'save_schedule', 'employee_name' => 'John Doe',
            'dates[0]' => $today, 'starts[0]' => '09:00', 'ends[0]' => '17:00',
        ])->expectStatus(200);
        $employee->get('/empleado.php')->expectStatus(200)->expectText('9:00 AM - 5:00 PM');
    });

    step('the administrator signs in and sees the punch', function () use ($admin) {
        $admin->get('/admin/login.php')->expectStatus(200);
        $admin->post('/admin/login.php', ['username' => 'admin', 'password' => 'Admin123*'])
            ->expectRedirect('dashboard.php');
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
        if (!preg_match('/photo\.php\?id=(\d+)/', $admin->get('/admin/dashboard.php')->body, $id)) {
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
        $jane->get('/empleado.php');
        $jane->post('/empleado.php', ['action' => 'login', 'email' => 'jane@example.com', 'password' => 'password123'])
            ->expectRedirect('empleado.php');
        $jane->get($url)->expectStatus(404);
        (new Client($base))->get($url)->expectStatus(404);
        $admin->get('/photo.php?id=999999')->expectStatus(404);
    });

    step('deletes ask for confirmation in every language', function () use ($admin) {
        foreach (['en' => 'this employee&#039;s access', 'es' => 'eliminar el acceso de este empleado'] as $lang => $question) {
            $admin->get("/admin/dashboard.php?lang=$lang")
                ->expectText('data-confirm="')
                ->expectText($question)
                ->expectNoText('onclick="return confirm(');
        }
        $admin->get('/admin/dashboard.php?lang=en');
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
        $login = ['action' => 'login', 'email' => 'john@example.com', 'password' => 'password123'];
        $guest->post('/empleado.php', ['csrf_token' => ''] + $login)->expectStatus(400)->expectText('This form expired');
        $guest->post('/empleado.php', ['csrf_token' => str_repeat('0', 64)] + $login)->expectStatus(400);
        $guest->get('/empleado.php')->expectText('name="password"');
    });

    step('deletes only happen as a POST with the token', function () use ($admin, $app) {
        $page = $admin->get('/admin/dashboard.php')->expectStatus(200);
        if (!preg_match('/jane@example\.com<\/td>.*?name="id" value="(\d+)"/s', $page->body, $jane)) {
            throw new Failure('no delete form next to jane@example.com');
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
        $admin->get('/admin/dashboard.php')->expectNoText('value="delete_record"');
    });

    step('an employee deleted while signed in is signed out at their next request', function () use ($base, $admin, $photo) {
        $admin->get('/admin/dashboard.php');
        $admin->post('/admin/dashboard.php', [
            'action' => 'add_employee', 'emp_name' => 'Temp Worker',
            'emp_email' => 'temp.worker@example.com', 'emp_password' => 'temporary-pass-1',
        ])->expectStatus(200)->expectText('Temp Worker');

        $temp = new Client($base);
        $temp->get('/empleado.php');
        $temp->post('/empleado.php', ['action' => 'login', 'email' => 'temp.worker@example.com', 'password' => 'temporary-pass-1'])
            ->expectRedirect('empleado.php');
        $temp->get('/empleado.php')->expectText('Temp Worker')->expectText('?logout=1');

        $page = $admin->get('/admin/dashboard.php');
        if (!preg_match('/temp\.worker@example\.com<\/td>.*?name="id" value="(\d+)"/s', $page->body, $id)) {
            throw new Failure('no delete form next to temp.worker@example.com');
        }
        $admin->post('/admin/dashboard.php', ['action' => 'delete_employee', 'id' => $id[1]])->expectRedirect('dashboard.php');

        $temp->post('/empleado.php', ['record_type' => 'entrada'], $photo)
            ->expectStatus(200)->expectText('name="password"')->expectNoText('recorded successfully');
        $temp->get('/empleado.php')->expectNoText('?logout=1');
        $admin->get('/admin/dashboard.php')->expectNoText('Temp Worker');
    });

    step('pages that need a session send guests to their login', function () use ($base) {
        $guest = new Client($base);
        $guest->get('/admin/dashboard.php')->expectRedirect('login.php');
        $guest->get('/admin/export.php')->expectRedirect('login.php');
        $guest->get('/scheduler/index.php')->expectRedirect('login.php');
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
        $victim->post('/empleado.php', ['action' => 'login', 'email' => 'john@example.com', 'password' => 'password123'])
            ->expectRedirect('empleado.php');
        if ($victim->cookie('PHPSESSID') === $before) {
            throw new Failure('signing in kept the same session ID');
        }
    });

    step('logging out of one role keeps the others signed in', function () use ($base) {
        $both = new Client($base);
        $both->get('/empleado.php');
        $both->post('/empleado.php', ['action' => 'login', 'email' => 'john@example.com', 'password' => 'password123'])
            ->expectRedirect('empleado.php');
        $both->get('/admin/login.php');
        $both->post('/admin/login.php', ['username' => 'admin', 'password' => 'Admin123*'])->expectRedirect('dashboard.php');
        $both->get('/admin/logout.php')->expectRedirect('login.php');
        $both->get('/admin/dashboard.php')->expectRedirect('login.php');
        $both->get('/empleado.php')->expectStatus(200)->expectText('?logout=1');
        $both->get('/empleado.php?logout=1')->expectRedirect('empleado.php');
        $both->get('/empleado.php')->expectNoText('?logout=1')->expectText('name="password"');
    });

    $logged = is_file($errorLog) ? trim((string) file_get_contents($errorLog)) : '';
    if ($logged !== '') {
        throw new Failure('PHP logged warnings or notices');
    }
    echo "ok   PHP logged no warnings or notices\n";
    echo "\nAll smoke checks passed.\n";
} catch (Failure $failure) {
    echo "FAIL {$failure->getMessage()}\n";
    if (is_file($errorLog) && trim((string) file_get_contents($errorLog)) !== '') {
        echo "\nPHP error log:\n" . file_get_contents($errorLog);
    }
    $exit = 1;
} finally {
    proc_terminate($server);
    proc_close($server);
    usleep(200_000);
    removeTree($work);
}

exit($exit);
