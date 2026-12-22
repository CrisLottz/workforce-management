<?php
/**
 * Shared pieces of the HTTP tests: a cookie-keeping client, response checks, and a runner that serves a
 * throwaway copy of the app (never your own data/ or uploads/) with PHP's built-in server.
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

/** "Today" in the app's own timezone, as the app computes it. */
function appToday(string $root): string
{
    preg_match("/'APP_TIMEZONE',\s*'([^']+)'/", (string) file_get_contents("$root/includes/config.php"), $zone);
    return (new DateTime('now', new DateTimeZone($zone[1] ?? 'UTC')))->format('Y-m-d');
}

/** The photo field of a clock-in. */
function photoUpload(): array
{
    return ['photo' => ['name' => 'photo.png', 'type' => 'image/png', 'data' => base64_decode(PNG_1X1)]];
}

/** The temporary password the admin dashboard shows once after creating or resetting an account. */
function temporaryPasswordOn(Response $page): string
{
    if (!preg_match('/<code>([A-Za-z0-9]{12})<\/code>/', $page->body, $match)) {
        throw new Failure("{$page->request}: no temporary password on the page");
    }
    return $match[1];
}

/** Replaces a password on a role's password page and checks it lands on the role's home. */
function choosePassword(Client $client, string $page, string $current, string $new, string $home): void
{
    $client->get($page)->expectStatus(200);
    $client->post($page, ['current_password' => $current, 'new_password' => $new, 'confirm_password' => $new])
        ->expectRedirect($home);
}

/**
 * Copies the app to a temporary folder, lets $prepare($app) set it up (for example with an old
 * database), serves its public/ folder, runs $suite($base, $app) and removes everything afterwards.
 * Fails when a step fails or when PHP logged any warning, notice or deprecation. Returns the exit code.
 * A suite that causes an error on purpose passes $expectedLog, a pattern the log must match; it still
 * fails on PHP's own warnings, notices, deprecations and fatal errors.
 */
function runAgainstApp(string $root, ?callable $prepare, callable $suite, ?string $expectedLog = null): int
{
    $work = sys_get_temp_dir() . '/wfm-test-' . bin2hex(random_bytes(4));
    $app = "$work/app";
    $errorLog = "$work/php-errors.log";
    mkdir("$work/sessions", 0775, true);
    copyApp($root, $app);
    if ($prepare !== null) {
        $prepare($app);
    }

    $port = freePort();
    $base = "http://127.0.0.1:$port";
    $server = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$app/public",
            '-d', 'error_reporting=' . E_ALL, '-d', 'display_errors=0', '-d', 'log_errors=1',
            '-d', "error_log=$errorLog", '-d', "session.save_path=$work/sessions",
            // A known upload limit, below the app's 5 MB, whatever this machine's php.ini says.
            '-d', 'upload_max_filesize=1M', '-d', 'post_max_size=8M'],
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

        $suite($base, $app);

        $log = is_file($errorLog) ? trim((string) file_get_contents($errorLog)) : '';
        if ($expectedLog !== null) {
            if (!preg_match($expectedLog, $log)) {
                throw new Failure("the error log doesn't match $expectedLog");
            }
            if (preg_match('/PHP (Warning|Notice|Deprecated|Fatal error)/', $log)) {
                throw new Failure('PHP logged warnings, notices or fatal errors besides the expected entry');
            }
            echo "ok   the error log holds the expected entry and nothing else from PHP\n";
        } elseif ($log !== '') {
            throw new Failure('PHP logged warnings or notices');
        } else {
            echo "ok   PHP logged no warnings or notices\n";
        }
        echo "\nAll checks passed.\n";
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
    return $exit;
}
