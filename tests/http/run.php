<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * HTTP-level regression suite.
 *
 * Every other test in tests/ calls repository and service classes directly.
 * None of them exercises the request pipeline: routing, session boot, CSRF,
 * role guards, module gates, controller validation, flash messages and
 * redirects. That is the layer where a module can be "implemented and
 * tested" and still be unusable in a browser.
 *
 * This suite boots the real application under PHP's built-in server against a
 * throwaway MySQL database and a throwaway data path (NIZAM_DATA_PATH), then
 * talks to it with a cookie jar exactly like a browser would. Nothing in the
 * real school database is read, written or deleted.
 *
 * It reports BLOCKED (exit 2) rather than PASS when the environment cannot
 * support it, so a skipped run can never be mistaken for a green one.
 */

$root = dirname(__DIR__, 2);
// This suite owns a disposable database and exercises the platform console,
// so it enables the shared-platform gate explicitly.
putenv('NIZAM_MULTI_SCHOOL=1');
require $root . '/app/bootstrap.php';
restore_exception_handler();

function http_out(string $line = ''): void
{
    fwrite(STDOUT, $line . "\n");
}

$passed = 0;
$failed = 0;
$skipped = 0;
$failures = [];

function ok(bool $condition, string $label): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        http_out('  ok    ' . $label);
        return;
    }
    $failed++;
    $failures[] = $label;
    http_out('  FAIL  ' . $label);
}

function same(mixed $expected, mixed $actual, string $label): void
{
    $match = $expected === $actual;
    ok($match, $match ? $label : $label . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
}

function skipped(string $label): void
{
    global $skipped;
    $skipped++;
    http_out('  SKIP  ' . $label);
}

/**
 * A single simulated browser: one cookie jar, no redirect following.
 */
final class Browser
{
    /** @var array<string,string> */
    private array $cookies = [];

    public function __construct(private readonly string $base, private readonly string $label)
    {
    }

    public function label(): string
    {
        return $this->label;
    }

    /** @return array{status:int, location:?string, body:string, headers:array<int,string>} */
    public function get(string $path, array $headers = []): array
    {
        return $this->send('GET', $path, null, $headers);
    }

    /** @return array{status:int, location:?string, body:string, headers:array<int,string>} */
    public function post(string $path, array $data, array $headers = []): array
    {
        return $this->send('POST', $path, http_build_query($data), $headers);
    }

    /** Multipart POST, for file uploads (roster CSV import). */
    public function upload(string $path, string $field, string $filename, string $contents, array $data = []): array
    {
        $boundary = '----nizam' . bin2hex(random_bytes(8));
        $body = '';
        foreach ($data as $key => $value) {
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"{$key}\"\r\n\r\n";
            $body .= $value . "\r\n";
        }
        $body .= "--{$boundary}\r\n";
        $body .= "Content-Disposition: form-data; name=\"{$field}\"; filename=\"{$filename}\"\r\n";
        $body .= "Content-Type: text/csv\r\n\r\n";
        $body .= $contents . "\r\n";
        $body .= "--{$boundary}--\r\n";

        return $this->send('POST', $path, $body, ['Content-Type: multipart/form-data; boundary=' . $boundary]);
    }

    public function cookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    /** First CSRF token rendered on a page, in either attribute order. */
    public function csrf(string $html): ?string
    {
        if (preg_match('/<input[^>]*name="([^"]*csrf[^"]*)"[^>]*value="([^"]+)"/i', $html, $m)) {
            return $m[2];
        }
        if (preg_match('/<input[^>]*value="([^"]+)"[^>]*name="([^"]*csrf[^"]*)"/i', $html, $m)) {
            return $m[1];
        }
        return null;
    }

    /** @return array{status:int, location:?string, body:string, headers:array<int,string>} */
    private function send(string $method, string $path, ?string $body, array $headers): array
    {
        $lines = ['Host: ' . substr($this->base, strlen('http://')), 'Connection: close', 'User-Agent: NizamHttpSuite/1.0'];
        foreach ($headers as $header) {
            $lines[] = $header;
        }
        if ($this->cookies !== []) {
            $pairs = [];
            foreach ($this->cookies as $name => $value) {
                $pairs[] = $name . '=' . $value;
            }
            $lines[] = 'Cookie: ' . implode('; ', $pairs);
        }
        $hasContentType = false;
        foreach ($headers as $header) {
            if (stripos($header, 'Content-Type:') === 0) {
                $hasContentType = true;
            }
        }
        if ($body !== null && !$hasContentType) {
            $lines[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        $context = stream_context_create(['http' => [
            'method'          => $method,
            'header'          => implode("\r\n", $lines),
            'content'         => $body ?? '',
            'follow_location' => 0,
            'max_redirects'   => 0,
            'ignore_errors'   => true,
            'timeout'         => 20,
            'protocol_version' => 1.0,
        ]]);

        $rawHeaders = [];
        $responseBody = @file_get_contents($this->base . $path, false, $context);
        $rawHeaders = $http_response_header ?? [];
        if ($responseBody === false && $rawHeaders === []) {
            throw new RuntimeException("No HTTP response for {$method} {$path} -- server not reachable");
        }

        $status = 0;
        if (isset($rawHeaders[0]) && preg_match('#^HTTP/\S+\s+(\d{3})#', $rawHeaders[0], $m)) {
            $status = (int) $m[1];
        }

        $location = null;
        foreach ($rawHeaders as $header) {
            if (stripos($header, 'Location:') === 0) {
                $location = trim(substr($header, strlen('Location:')));
            }
            if (stripos($header, 'Set-Cookie:') === 0) {
                $pair = explode(';', substr($header, strlen('Set-Cookie:')), 2)[0];
                $parts = explode('=', trim($pair), 2);
                if (count($parts) === 2 && $parts[0] !== '') {
                    $this->cookies[$parts[0]] = $parts[1];
                }
            }
        }

        return ['status' => $status, 'location' => $location, 'body' => $responseBody === false ? '' : $responseBody, 'headers' => $rawHeaders];
    }
}

function removeTree(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    $items = scandir($path) ?: [];
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $child = $path . DIRECTORY_SEPARATOR . $item;
        if (is_dir($child)) {
            removeTree($child);
        } else {
            @unlink($child);
        }
    }
    @rmdir($path);
}

// --------------------------------------------------------------- environment

$basePdo = App\Database::connection();
$driver = $basePdo->getAttribute(PDO::ATTR_DRIVER_NAME);
if ($driver !== 'mysql') {
    fwrite(STDERR, "BLOCKED: the HTTP suite currently requires MySQL/MariaDB (driver is {$driver}).\n");
    exit(2);
}

// --keep preserves the throwaway database and data path instead of dropping
// them, so the exact build the assertions ran against can be opened in a
// browser for visual review. Without the flag the behaviour is unchanged.
$keep = in_array('--keep', $argv ?? [], true);

$suffix = bin2hex(random_bytes(4));
$database = 'nizam_http_test_' . $suffix;
$tempPath = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'nizam-http-' . $suffix;
$serverProcess = null;
$serverLog = $tempPath . DIRECTORY_SEPARATOR . 'server.err';
$serverLogTail = '';

try {
    foreach (['config', 'storage/logs', 'storage/uploads'] as $dir) {
        if (!mkdir($tempPath . DIRECTORY_SEPARATOR . $dir, 0777, true) && !is_dir($tempPath . DIRECTORY_SEPARATOR . $dir)) {
            throw new RuntimeException('Could not create temporary data directory');
        }
    }

    $sourceConfig = require dataPath() . '/config/config.php';
    $testConfig = $sourceConfig;
    $testConfig['database'] = $database;
    $configDump = "<?php\n// Generated by tests/http/run.php for a throwaway database. Not committed.\nreturn " . var_export($testConfig, true) . ";\n";
    file_put_contents($tempPath . DIRECTORY_SEPARATOR . 'config/config.php', $configDump);

    $basePdo->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $testConfig['host'],
        $testConfig['port'],
        $database,
        $testConfig['charset'] ?? 'utf8mb4'
    );
    $pdo = new PDO($dsn, $testConfig['username'], $testConfig['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    http_out('Nizam HTTP pipeline suite');
    http_out(str_repeat('=', 60));
    http_out('Database: ' . $database . ' (temporary, dropped on exit)');
    http_out();

    $migration = new \App\Services\MigrationService();
    $result = $migration->run($pdo, $root . '/database/migrations');
    if ($result['failure'] !== null) {
        fwrite(STDERR, "BLOCKED: migration {$result['failure']['migration']} failed: {$result['failure']['error']}\n");
        exit(2);
    }
    http_out('Applied ' . count($result['applied']) . ' migrations.');

    $seeds = new \App\Services\SeedService();
    $seedResult = $seeds->run($pdo, $root . '/database/seeds');
    if ($seedResult['failure'] !== null) {
        fwrite(STDERR, "BLOCKED: seed {$seedResult['failure']['seed']} failed: {$seedResult['failure']['error']}\n");
        exit(2);
    }
    http_out('Ran ' . count($seedResult['ran']) . ' seed files.');

    $adminRoleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'admin'")->fetchColumn();
    if ($adminRoleId === 0) {
        fwrite(STDERR, "BLOCKED: no 'admin' role after seeding.\n");
        exit(2);
    }

    $hash = password_hash('HttpSuite!2026', PASSWORD_BCRYPT);
    $insertUser = $pdo->prepare(
        'INSERT INTO users (school_id, username, password_hash, full_name, role_id, is_active) VALUES (1, :u, :h, :n, :r, 1)'
    );
    $insertUser->execute(['u' => 'http_admin', 'h' => $hash, 'n' => 'HTTP Admin', 'r' => $adminRoleId]);

    // A role with no permissions at all: proves the guard denies by default
    // rather than relying on a particular seeded role's template.
    $pdo->exec("INSERT INTO roles (code, name_en, name_ar) VALUES ('http_limited', 'Limited', 'محدود')");
    $limitedRoleId = (int) $pdo->lastInsertId();
    $insertUser->execute(['u' => 'http_limited', 'h' => $hash, 'n' => 'HTTP Limited', 'r' => $limitedRoleId]);

    http_out('Seeded 2 users (admin + zero-permission role).');
    http_out();

    // Static route-contract audit: every handler named in public/index.php
    // must exist and must accept exactly one argument (Request). The router
    // never passes route parameters positionally -- they live on the Request.
    // Found live: 22 handlers referenced methods that did not exist or took
    // positional $id parameters, which took out the entire library, transport,
    // admissions-workflow, guardian-link and HR-decision surface with 500s.
    $routerSource = (string) file_get_contents($root . '/public/index.php');
    preg_match_all('/\[\s*([A-Za-z0-9_\\\\]+)::class,\s*.([A-Za-z0-9_]+).\s*\]/', $routerSource, $handlerMatches, PREG_SET_ORDER);
    ok(count($handlerMatches) >= 150, 'Route table parsed (' . count($handlerMatches) . ' handlers)');
    $contractProblems = [];
    foreach ($handlerMatches as $handlerMatch) {
        $handlerClass = str_starts_with($handlerMatch[1], 'App\\') ? $handlerMatch[1] : 'App\\Controllers\\' . $handlerMatch[1];
        if (!class_exists($handlerClass) || !method_exists($handlerClass, $handlerMatch[2])) {
            $contractProblems[] = $handlerMatch[1] . '::' . $handlerMatch[2] . ' does not exist';
            continue;
        }
        if ((new ReflectionMethod($handlerClass, $handlerMatch[2]))->getNumberOfParameters() !== 1) {
            $contractProblems[] = $handlerMatch[1] . '::' . $handlerMatch[2] . ' does not accept exactly (Request)';
        }
    }
    foreach ($contractProblems as $contractProblem) {
        http_out('        ' . $contractProblem);
    }
    same([], $contractProblems, 'Every route handler exists and accepts (Request)');

    // ------------------------------------------------------------- server
    $port = 0;
    $env = getenv();
    $env['NIZAM_DATA_PATH'] = $tempPath;
    for ($attempt = 0; $attempt < 15; $attempt++) {
        $candidate = random_int(18200, 19400);
        $descriptors = [
            0 => ['file', $tempPath . '/server.in', 'a'],
            1 => ['file', $tempPath . '/server.out', 'a'],
            2 => ['file', $serverLog, 'a'],
        ];
        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $candidate, '-t', $root . '/public', $root . '/public/index.php'],
            $descriptors,
            $pipes,
            $root,
            $env
        );
        if (!is_resource($process)) {
            continue;
        }
        $ready = false;
        $deadline = microtime(true) + 10.0;
        while (microtime(true) < $deadline) {
            $probe = @file_get_contents(
                'http://127.0.0.1:' . $candidate . '/healthz',
                false,
                stream_context_create(['http' => ['timeout' => 1, 'ignore_errors' => true, 'protocol_version' => 1.0]])
            );
            if ($probe === 'ok') {
                $ready = true;
                break;
            }
            usleep(120000);
        }
        if ($ready) {
            $port = $candidate;
            $serverProcess = $process;
            break;
        }
        proc_terminate($process);
        proc_close($process);
    }

    if ($port === 0 || !is_resource($serverProcess)) {
        fwrite(STDERR, "BLOCKED: could not start the PHP built-in server.\n");
        fwrite(STDERR, (string) @file_get_contents($serverLog));
        exit(2);
    }

    http_out('Server: http://127.0.0.1:' . $port);
    http_out();

    $base = 'http://127.0.0.1:' . $port;
    $password = 'HttpSuite!2026';

    // -------------------------------------------------------- anonymous
    http_out('Anonymous visitor');
    $anon = new Browser($base, 'anon');

    $health = $anon->get('/healthz');
    same(200, $health['status'], 'GET /healthz answers 200');
    same('ok', trim($health['body']), 'GET /healthz body is "ok"');

    $home = $anon->get('/');
    same(302, $home['status'], 'GET / redirects');
    ok(str_contains((string) $home['location'], '/login'), 'GET / redirects to /login');

    $loginPage = $anon->get('/login');
    same(200, $loginPage['status'], 'GET /login renders');
    ok(count(array_filter($loginPage['headers'], static fn (string $header): bool => stripos($header, 'Cache-Control:') === 0 && stripos($header, 'no-store') !== false)) === 1, 'Login page cannot be cached');
    $token = $anon->csrf($loginPage['body']);
    ok($token !== null && strlen($token) >= 32, 'Login form carries a CSRF token');

    $headers = array_map('strtolower', $loginPage['headers']);
    ok(in_array('x-frame-options: sameorigin', $headers, true), 'Security headers are present on the login page');
    $cspHeader = current(array_filter($loginPage['headers'], static fn (string $header): bool => stripos($header, 'Content-Security-Policy:') === 0)) ?: '';
    ok(str_contains($cspHeader, "script-src 'self'") && !str_contains($cspHeader, "script-src 'self' 'unsafe-inline'"), 'CSP rejects inline JavaScript');
    ok(str_contains($cspHeader, "base-uri 'self'") && str_contains($cspHeader, "form-action 'self'") && str_contains($cspHeader, "object-src 'none'"), 'CSP restricts base URLs, form targets, and plugins');

    $dash = $anon->get('/dashboard');
    same(302, $dash['status'], 'Unauthenticated GET /dashboard is not rendered');
    ok(str_contains((string) $dash['location'], '/login'), 'Unauthenticated GET /dashboard redirects to /login');

    $students = $anon->get('/students');
    same(302, $students['status'], 'Unauthenticated GET /students redirects to /login');

    $portal = $anon->get('/portal');
    same(302, $portal['status'], 'Unauthenticated GET /portal is not rendered');
    ok(str_contains((string) $portal['location'], '/login'), 'Unauthenticated GET /portal redirects to /login');

    // School-assisted recovery: the request form is reachable without a
    // session (the person cannot sign in) but the officer queue is not.
    $requestForm = $anon->get('/recover/request');
    same(200, $requestForm['status'], 'GET /recover/request renders for an anonymous visitor');
    ok(str_contains($requestForm['body'], 'action="/recover/request"'), 'The recovery request form posts to the documented route');
    ok(count(array_filter($requestForm['headers'], static fn (string $header): bool => stripos($header, 'Cache-Control:') === 0 && stripos($header, 'no-store') !== false)) === 1, 'The recovery request page cannot be cached');

    $queueAnon = $anon->get('/recovery-queue');
    same(302, $queueAnon['status'], 'Unauthenticated GET /recovery-queue is not rendered');
    ok(str_contains((string) $queueAnon['location'], '/login'), 'Unauthenticated GET /recovery-queue redirects to /login');

    $requestCsrf = $anon->csrf($requestForm['body']);
    $filed = $anon->post('/recover/request', [
        'identifier' => 'no-such-account-http',
        'requester_name' => 'Anonymous HTTP Tester',
        'contact_note' => 'Office window 1',
        'reason' => 'Locked out',
        '_csrf_token' => (string) $requestCsrf,
    ]);
    same(200, $filed['status'], 'A recovery request is accepted from an anonymous visitor');
    ok((bool) preg_match('/RCV-[0-9A-Z]{6}/', $filed['body']), 'The confirmation page shows a public reference');
    ok(!str_contains($filed['body'], 'no-such-account-http'), 'The confirmation page does not echo the claimed identifier');
    $recoveryReference = (string) (preg_match('/RCV-[0-9A-Z]{6}/', $filed['body'], $rm) === 1 ? $rm[0] : '');

    $missing = $anon->get('/no-such-route');
    same(404, $missing['status'], 'Unknown route returns a real 404');

    $noToken = $anon->post('/login', ['username' => 'http_admin', 'password' => $password]);
    same(419, $noToken['status'], 'POST /login without a CSRF token is rejected (419)');

    $badToken = $anon->post('/login', ['username' => 'http_admin', 'password' => $password, '_csrf_token' => str_repeat('a', 64)]);
    same(419, $badToken['status'], 'POST /login with a forged CSRF token is rejected (419)');

    $wrong = $anon->post('/login', ['username' => 'http_admin', 'password' => 'not-the-password', '_csrf_token' => (string) $token]);
    same(200, $wrong['status'], 'Wrong password re-renders the login form');
    same(302, $anon->get('/dashboard')['status'], 'Wrong password does not establish a session');

    // ------------------------------------------------------------- admin
    http_out();
    http_out('Administrator session');

    $admin = new Browser($base, 'admin');
    $loginForm = $admin->get('/login');
    $adminToken = $admin->csrf($loginForm['body']);
    ok($adminToken !== null, 'Admin got a CSRF token');
    $cookieBeforeLogin = $admin->cookie('nizam_session');

    $signIn = $admin->post('/login', ['username' => 'http_admin', 'password' => $password, '_csrf_token' => (string) $adminToken]);
    same(302, $signIn['status'], 'Valid credentials redirect');
    ok(str_contains((string) $signIn['location'], '/dashboard'), 'Valid credentials redirect to /dashboard');

    $cookieAfterLogin = $admin->cookie('nizam_session');
    ok($cookieBeforeLogin !== null && $cookieAfterLogin !== null && $cookieBeforeLogin !== $cookieAfterLogin, 'Session ID is regenerated at login (fixation defence)');

    same(200, $admin->get('/dashboard')['status'], 'Admin can load /dashboard');
    same(200, $admin->get('/students')['status'], 'Admin can load /students (students.view granted)');
    same(200, $admin->get('/settings/profile')['status'], 'Admin can load /settings/profile');

    // The recovery officer queue: restricted to users.manage and holding the
    // request an anonymous visitor filed a moment ago.
    $queuePage = $admin->get('/recovery-queue');
    same(200, $queuePage['status'], 'Admin can load /recovery-queue (users.manage)');
    ok(str_contains($queuePage['body'], '/recovery-queue/'), 'The recovery queue renders its own screen with its actions');
    ok($recoveryReference === '' || str_contains($queuePage['body'], $recoveryReference), 'The anonymous request appears in the officer queue');

    // The three academic-configuration screens from the previous slice,
    // reached through the real router and permission chain rather than
    // through their controller methods.
    same(200, $admin->get('/settings/structure')['status'], 'Admin can load /settings/structure');
    same(200, $admin->get('/settings/terms')['status'], 'Admin can load /settings/terms');
    same(200, $admin->get('/settings/grading')['status'], 'Admin can load /settings/grading');

    $structurePage = $admin->get('/settings/structure');
    $structureToken = $admin->csrf($structurePage['body']);
    ok($structureToken !== null, 'Structure form carries a CSRF token');

    $stagesBefore = (int) $pdo->query('SELECT COUNT(*) FROM educational_stages')->fetchColumn();

    $stageNoToken = $admin->post('/settings/structure/stages', [
        'code' => 'HTTPTEST', 'name_en' => 'HTTP Test Stage', 'name_ar' => 'مرحلة اختبار', 'sort_order' => '90',
    ]);
    same(419, $stageNoToken['status'], 'POST that writes data without a CSRF token is rejected (419)');
    same($stagesBefore, (int) $pdo->query('SELECT COUNT(*) FROM educational_stages')->fetchColumn(), 'Rejected POST wrote nothing');

    $stagePayload = [
        'code' => 'HTTPTEST', 'name_en' => 'HTTP Test Stage', 'name_ar' => 'مرحلة اختبار',
        'sort_order' => '90', '_csrf_token' => (string) $structureToken,
    ];
    $stageCreated = $admin->post('/settings/structure/stages', $stagePayload);
    same(302, $stageCreated['status'], 'Authenticated POST with a valid CSRF token is accepted');
    ok(str_contains((string) $stageCreated['location'], '/settings/structure'), 'Successful write redirects back to the screen (PRG)');
    same($stagesBefore + 1, (int) $pdo->query('SELECT COUNT(*) FROM educational_stages')->fetchColumn(), 'Accepted POST persisted exactly one stage');

    $duplicate = $admin->post('/settings/structure/stages', $stagePayload);
    same(302, $duplicate['status'], 'Duplicate stage code is rejected by redirecting with an error');
    same($stagesBefore + 1, (int) $pdo->query('SELECT COUNT(*) FROM educational_stages')->fetchColumn(), 'Duplicate stage code created no second row');

    $invalid = $admin->post('/settings/structure/stages', [
        'code' => '', 'name_en' => '', 'name_ar' => '', 'sort_order' => '0',
        '_csrf_token' => (string) $structureToken,
    ]);
    same(302, $invalid['status'], 'Invalid stage is rejected by redirecting with an error');
    same($stagesBefore + 1, (int) $pdo->query('SELECT COUNT(*) FROM educational_stages')->fetchColumn(), 'Invalid stage created no row');

    // --- Role governance ----------------------------------------------------
    // The screen that replaces the old two-value admin/staff dropdown. It must
    // render the whole catalogue, accept a new stable role, copy a permission
    // profile, and refuse to let anyone strip the administrator.
    http_out();
    http_out('Role and permission governance');
    $rolesPage = $admin->get('/settings/roles');
    same(200, $rolesPage['status'], 'Admin can load /settings/roles');
    $rolesBody = (string) $rolesPage['body'];
    $rolesToken = $admin->csrf($rolesBody);
    $arLabels = require $root . '/lang/ar.php';
    ok($rolesToken !== null, 'Role form carries a CSRF token');
    ok(str_contains($rolesBody, $arLabels['roles.title']), 'Roles screen renders its governance heading');
    ok(substr_count($rolesBody, 'name="permissions[]"') >= 81, 'Roles screen renders every permission checkbox');
    ok(str_contains($rolesBody, $arLabels['permission.module.timetable']), 'Permission module groups render human labels, not raw keys');
    ok(str_contains($rolesBody, $arLabels['permission.module.privacy']), 'The privacy module group renders its Arabic label');
    ok(!str_contains($rolesBody, 'permission.module.'), 'No unresolved permission-module translation key is printed');

    $rolesBefore = (int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn();
    $adminRoleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'admin'")->fetchColumn();
    // Copy-from copies the source role's profile. The administrator does not
    // hold every permission in the catalogue: reflections.write belongs to the
    // learner alone (migration 113), so the expected profile is the admin's.
    $adminPermissionCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM role_permissions WHERE role_id = ' . $adminRoleId
    )->fetchColumn();
    ok(
        $adminPermissionCount > 0
        && $adminPermissionCount < (int) $pdo->query('SELECT COUNT(*) FROM permissions')->fetchColumn(),
        'The administrator profile is a real subset of the catalogue'
    );
    same(0, (int) $pdo->query(
        "SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id
          WHERE rp.role_id = {$adminRoleId} AND p.code LIKE 'platform.%'"
    )->fetchColumn(), 'A fresh administrator holds no platform permission');

    $newRole = $admin->post('/settings/roles', [
        'code' => 'http_role', 'name_en' => 'HTTP Role', 'name_ar' => 'دور اختبار',
        'copy_role_id' => (string) $adminRoleId, '_csrf_token' => (string) $rolesToken,
    ]);
    same(302, $newRole['status'], 'Creating a role redirects to it');
    same($rolesBefore + 1, (int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn(), 'Role creation persisted exactly one role');
    $httpRoleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'http_role'")->fetchColumn();
    ok($httpRoleId > 0, 'Created role is addressable by its stable code');
    same($adminPermissionCount, (int) $pdo->query('SELECT COUNT(*) FROM role_permissions WHERE role_id = ' . $httpRoleId)->fetchColumn(), 'Copy-from seeded the source profile');
    same(
        0,
        (int) $pdo->query(
            'SELECT COUNT(*) FROM role_permissions src
              WHERE src.role_id = ' . $adminRoleId . '
                AND NOT EXISTS (SELECT 1 FROM role_permissions copy
                                 WHERE copy.role_id = ' . $httpRoleId . '
                                   AND copy.permission_id = src.permission_id)'
        )->fetchColumn(),
        'Copy-from copied every permission the source role holds'
    );

    $duplicateRole = $admin->post('/settings/roles', [
        'code' => 'http_role', 'name_en' => 'Duplicate', 'name_ar' => 'مكرر',
        'copy_role_id' => '0', '_csrf_token' => (string) $rolesToken,
    ]);
    same(302, $duplicateRole['status'], 'Duplicate role code redirects with an error');
    same($rolesBefore + 1, (int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn(), 'Duplicate role code created no row');

    $invalidRole = $admin->post('/settings/roles', [
        'code' => 'Bad Code', 'name_en' => 'Invalid', 'name_ar' => 'غير صالح',
        'copy_role_id' => '0', '_csrf_token' => (string) $rolesToken,
    ]);
    same(302, $invalidRole['status'], 'Invalid role code redirects with an error');
    same($rolesBefore + 1, (int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn(), 'Invalid role code created no row');

    $firstPermission = (int) $pdo->query('SELECT id FROM permissions ORDER BY id LIMIT 1')->fetchColumn();
    same(302, $admin->post('/settings/roles/' . $httpRoleId, [
        'name_en' => 'HTTP Role Renamed', 'name_ar' => 'دور اختبار معدّل',
        'permissions' => [(string) $firstPermission], '_csrf_token' => (string) $rolesToken,
    ])['status'], 'Updating a role redirects');
    same(1, (int) $pdo->query('SELECT COUNT(*) FROM role_permissions WHERE role_id = ' . $httpRoleId)->fetchColumn(), 'Role update replaced the permission profile exactly');
    same('HTTP Role Renamed', (string) $pdo->query('SELECT name_en FROM roles WHERE id = ' . $httpRoleId)->fetchColumn(), 'Role update persisted the new name');

    // The administrator is the recovery authority: a narrowed submission is
    // upgraded back to the full catalogue rather than obeyed.
    $admin->post('/settings/roles/' . $adminRoleId, [
        'name_en' => 'Administrator', 'name_ar' => 'مسؤول النظام',
        'permissions' => [(string) $firstPermission], '_csrf_token' => (string) $rolesToken,
    ]);
    same($adminPermissionCount, (int) $pdo->query('SELECT COUNT(*) FROM role_permissions WHERE role_id = ' . $adminRoleId)->fetchColumn(), 'Administrator cannot be stripped of its catalogue through the UI');

    $pdo->exec("DELETE FROM roles WHERE code = 'http_role'");
    same($rolesBefore, (int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn(), 'Role fixture was removed after the check');

    // Every module landing page, as the administrator. This is the assertion
    // that catches "the route exists but the role was never granted its
    // permission" -- a fresh install failed six of these before migration 021.
    http_out();
    http_out('Module landing pages (administrator)');
    $landingPages = [
        '/academic-years', '/grades', '/subjects', '/classes', '/teachers',
        '/students', '/assignments', '/attendance', '/exams', '/timetable',
        '/admissions', '/guardians', '/finance', '/hr', '/transport', '/library',
        '/welfare/discipline', '/welfare/health', '/reports', '/activity-log', '/data-quality', '/metrics',
        '/users', '/settings/modules', '/settings/localization', '/settings/academic',
        '/settings/security', '/settings/upgrade', '/settings/backup', '/backups', '/notifications',
        '/privacy', '/sources',
    ];
    foreach ($landingPages as $path) {
        same(200, $admin->get($path)['status'], 'Admin can load ' . $path);
    }
    same(200, $admin->get('/privacy/consents/new')['status'], 'Admin can open the consent form');
    same(200, $admin->get('/privacy/requests/new')['status'], 'Admin can open the data-subject request form');
    same(302, $anon->get('/data-quality')['status'], 'The data quality report requires authentication');

    $activeYearId = (int) $pdo->query('SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1')->fetchColumn();
    $excelExport = $admin->get('/reports/religion/export/excel?year=' . $activeYearId);
    same(200, $excelExport['status'], 'Excel report export responds');
    ok(str_starts_with($excelExport['body'], 'PK'), 'Excel report export is a real XLSX archive');
    ok(count(array_filter($excelExport['headers'], static fn (string $header): bool => stripos($header, 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') === 0)) === 1, 'Excel export has the XLSX content type');
    $pdfExport = $admin->get('/reports/religion/export/pdf?year=' . $activeYearId);
    same(200, $pdfExport['status'], 'PDF report export responds');
    ok(str_starts_with($pdfExport['body'], '%PDF'), 'PDF report export has a valid PDF signature');
    same(404, $admin->get('/reports/religion/export/exe?year=' . $activeYearId)['status'], 'Unsupported report export format is rejected');

    // --------------------------------------------------- write paths (admin)
    // One create -> validate -> edit chain per module, driven through the real
    // routes. The admissions conversion is the chain's spine: it produces the
    // actual student that finance, transport and library then operate on, so
    // nothing here is inserted behind the application's back.
    http_out();
    http_out('Write paths (administrator)');

    $formToken = $admin->csrf($admin->get('/grades')['body']);
    ok($formToken !== null, 'Write forms carry a session CSRF token');
    $formToken = (string) $formToken;

    $count = static fn (string $table): int => (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    $scalar = static function (string $sql) use ($pdo): string {
        $value = $pdo->query($sql)->fetchColumn();
        return $value === false ? '' : (string) $value;
    };

    // REQ-26.2 -- generic imports are dry-run first: the preview stores
    // nothing, a refused row blocks commit, and a clean review stores the
    // batch it displayed.
    http_out();
    http_out('Import dry run (REQ-26.2)');
    $gradeImportToken = (string) $admin->csrf($admin->get('/grades')['body']);
    $dryCsv = "Name (English),Name (Arabic),Sort Order\nHTTP DryRun Grade,صف دراي,90\n";
    $dryPreview = $admin->upload('/import/grades/preview', 'import_file', 'grades.csv', $dryCsv, ['_csrf_token' => $gradeImportToken]);
    same(200, $dryPreview['status'], 'A valid import opens its dry run');
    ok(str_contains($dryPreview['body'], 'HTTP DryRun Grade'), 'The dry run lists the row it would create');
    same(0, (int) $scalar("SELECT COUNT(*) FROM grades WHERE name_en = 'HTTP DryRun Grade'"), 'The dry run stored nothing');
    ok((bool) preg_match('/name="token" value="([a-f0-9]+)"/', (string) $dryPreview['body'], $dryToken), 'A clean dry run offers a commit token');
    $dryCommit = $admin->post('/import/grades/commit', [
        'token' => $dryToken[1] ?? '',
        '_csrf_token' => (string) $admin->csrf($dryPreview['body']),
    ]);
    same(302, $dryCommit['status'], 'Committing the reviewed import redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM grades WHERE name_en = 'HTTP DryRun Grade'"), 'Committing the reviewed import stores its row');

    $badCsv = "Name (English),Name (Arabic),Sort Order\nHTTP Refused Grade,,91\n";
    $badPreview = $admin->upload('/import/grades/preview', 'import_file', 'grades.csv', $badCsv, ['_csrf_token' => $gradeImportToken]);
    same(200, $badPreview['status'], 'An invalid import still opens its dry run');
    ok(!str_contains($badPreview['body'], 'name="token"'), 'A refused row blocks the commit form');
    same(0, (int) $scalar("SELECT COUNT(*) FROM grades WHERE name_en = 'HTTP Refused Grade'"), 'A refused dry run stored nothing');

    // Grades (create + edit)
    $before = $count('grades');
    same(302, $admin->post('/grades', ['name_en' => 'HTTP Grade', 'name_ar' => 'صف اختبار', 'sort_order' => '95', '_csrf_token' => $formToken])['status'], 'POST /grades redirects');

    same($before + 1, $count('grades'), 'POST /grades persisted one grade');
    same(302, $admin->post('/grades', ['name_en' => '', 'name_ar' => '', 'sort_order' => '0', '_csrf_token' => $formToken])['status'], 'Invalid grade is rejected');
    same($before + 1, $count('grades'), 'Invalid grade created no row');
    $gradeId = (int) $scalar("SELECT id FROM grades WHERE name_en = 'HTTP Grade' LIMIT 1");
    ok($gradeId > 0, 'Created grade is retrievable');
    same(302, $admin->post('/grades/' . $gradeId, ['name_en' => 'HTTP Grade Edited', 'name_ar' => 'صف اختبار', 'sort_order' => '95', '_csrf_token' => $formToken])['status'], 'Edit grade redirects');
    same('HTTP Grade Edited', $scalar("SELECT name_en FROM grades WHERE id = {$gradeId}"), 'Edit grade persisted');

    // ---------------------------------------------- offline queue replay
    http_out();
    http_out('Offline queue replay (idempotency)');

    $tokenResponse = $admin->get('/csrf-token', ['Accept: application/json']);
    same(200, $tokenResponse['status'], 'GET /csrf-token returns 200 for a signed-in user');
    $tokenBody = json_decode($tokenResponse['body'], true);
    ok(is_array($tokenBody) && isset($tokenBody['token']) && strlen((string) $tokenBody['token']) === 64, 'GET /csrf-token returns a 64-character token');
    same(302, $anon->get('/csrf-token')['status'], 'GET /csrf-token redirects an anonymous request');

    $queueId = 'queue-' . bin2hex(random_bytes(10));
    $queuedGrade = 'Queued Grade ' . bin2hex(random_bytes(3));
    $queuedPayload = ['name_en' => $queuedGrade, 'name_ar' => $queuedGrade, 'sort_order' => '96', '_csrf_token' => $formToken];

    same(302, $admin->post('/grades', $queuedPayload, ['X-Nizam-Queue-Id: ' . $queueId])['status'], 'First offline submission is processed normally');
    same(204, $admin->post('/grades', $queuedPayload, ['X-Nizam-Queue-Id: ' . $queueId])['status'], 'Replay with the same queue id is suppressed (204)');
    same(1, (int) $scalar("SELECT COUNT(*) FROM grades WHERE name_en = '{$queuedGrade}'"), 'Replay did not create a duplicate grade');

    $offlineScreen = $admin->get('/settings/offline');
    same(200, $offlineScreen['status'], 'GET /settings/offline renders the pending-sends screen');
    ok(strpos($offlineScreen['body'], 'data-queue-list') !== false, 'Pending-sends screen exposes the local queue list');
    same(302, $anon->get('/settings/offline')['status'], 'GET /settings/offline requires authentication');

    // Every screen must show exactly one page title: the shared hero or the
    // view's own header, never both.
    foreach (['/dashboard', '/students', '/finance', '/guardians', '/timetable', '/reports', '/exams'] as $screen) {
        same(1, substr_count($admin->get($screen)['body'], '<h1'), $screen . ' renders exactly one page title');
    }
    ok(strpos($admin->get('/activity-log')['body'], 'n-hero-compact') !== false, 'Shared layout hero renders on a screen that does not build its own header');

    // Every module and settings screen must use the one shared header
    // component, and none may still carry a bespoke page head.
    $heroScreens = [
        '/students', '/students/archived', '/students/create', '/teachers', '/teachers/archived',
        '/teachers/create', '/guardians', '/guardians/create', '/finance', '/finance/invoices',
        '/finance/invoices/create', '/finance/structures', '/exams', '/exams/ranking',
        '/attendance', '/timetable', '/reports', '/library', '/library/create', '/library/borrows',
        '/transport', '/transport/create', '/hr', '/hr/leaves', '/academic-years',
        '/academic-years/create', '/admissions', '/admissions/create', '/assignments',
        '/assignments/workload', '/assignments/archived', '/classes', '/subjects', '/subjects/create',
        '/users', '/notifications', '/backups', '/welfare/health', '/welfare/discipline',
        '/settings/profile', '/settings/security', '/settings/academic', '/settings/localization',
        '/settings/modules', '/settings/structure', '/settings/backup', '/settings/offline',
    ];
    foreach ($heroScreens as $screen) {
        $body = $admin->get($screen)['body'];
        same(1, substr_count($body, '<h1'), $screen . ' uses the shared hero (one title)');
        ok(strpos($body, 'n-hero-compact') !== false, $screen . ' renders the shared hero');
        same(0, substr_count($body, 'class="n-page-head"'), $screen . ' carries no legacy page head');
        same(0, substr_count($body, 'n-grades-header"'), $screen . ' carries no legacy module header');
        // REQ-20.3: every screen says what it is for, even when the view adds
        // no copy of its own.
        ok(strpos($body, 'n-hero-sub') !== false, $screen . ' states what the screen is for');
    }
    // A screen whose view adds no subtitle of its own must still be given the
    // generated context line (module group + working year). /grades sets
    // $pageSubtitleHtml, so it is not the right subject for this assertion.
    ok(strpos($admin->get('/settings/academic')['body'], 'data-screen-context') !== false,
        'A screen without hand-written copy still names its module and working year');

    // Both languages must render the same screens with the same structure and
    // the correct direction. The Arabic build is the primary one, so a screen
    // that only holds together in English is a regression, not a nice-to-have.
    foreach (['ar', 'en'] as $locale) {
        $admin->get('/lang?to=' . $locale);
        $expectedDir = 'dir="' . ($locale === 'ar' ? 'rtl' : 'ltr') . '"';
        foreach ($heroScreens as $screen) {
            $body = $admin->get($screen)['body'];
            ok(strpos($body, $expectedDir) !== false, $screen . ' (' . $locale . ') declares ' . $expectedDir);
            same(1, substr_count($body, '<h1'), $screen . ' (' . $locale . ') has exactly one title');
            same(0, preg_match('/\b(Fatal error|Warning:|Notice:|Undefined variable|Undefined array key)\b/', $body), $screen . ' (' . $locale . ') renders without PHP diagnostics');
            ok(strpos($body, 'n-hero-compact') !== false, $screen . ' (' . $locale . ') keeps the shared hero');
            ok(strpos($body, 'n-hero-sub') !== false, $screen . ' (' . $locale . ') states what the screen is for');
        }
    }
    $admin->get('/lang?to=en');

    // Weekly assessment schedule (official A1-A9 distribution lives here).
    $assessmentPage = $admin->get('/assessments');
    same(200, $assessmentPage['status'], 'GET /assessments renders the weekly assessment schedule');
    same(1, substr_count($assessmentPage['body'], '<h1'), '/assessments renders exactly one page title');
    ok(strpos($assessmentPage['body'], 'n-hero-compact') !== false, '/assessments uses the shared hero');
    same(302, $anon->get('/assessments')['status'], 'GET /assessments requires authentication');

    // --- student roster CSV import ----------------------------------------
    $rosterClass = (string) $scalar('SELECT name FROM classes WHERE is_active = 1 ORDER BY id LIMIT 1');
    if ($rosterClass === '') {
        // Roster validation needs a real class in the active year; the class
        // management assertions run later in this suite, so seed one here.
        $seedGrade = (int) $scalar('SELECT id FROM grades ORDER BY id LIMIT 1');
        $seedYear = (int) $scalar('SELECT id FROM academic_years ORDER BY id LIMIT 1');
        $pdo->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$seedGrade}, {$seedYear}, 'HTTP Class', 1)");
        $rosterClass = 'HTTP Class';
    }
    $template = $admin->get('/students/import/roster/template');
    same(200, $template['status'], 'Roster template downloads');
    ok(str_contains($template['body'], 'Full Name') && str_contains($template['body'], 'Class Name'), 'Template carries the documented headers');

    $importScreen = $admin->get('/students/import/roster');
    same(200, $importScreen['status'], 'Roster import screen renders');

    $rosterCsv = "Full Name,Class Name,Gender (M/F),Date of Birth (YYYY-MM-DD),Religion,Class Attribute,Notes\n";
    $rosterCsv .= "HTTP Roster Student,{$rosterClass},M,2009-09-01,muslim,مسلم,\n";
    $rosterCsv .= "HTTP Unknown Class Student,ZZ9,M,2009-09-01,muslim,مسلم,\n";

    $preview = $admin->upload('/students/import/roster/preview', 'roster_file', 'roster.csv', $rosterCsv, [
        '_csrf_token' => (string) $admin->csrf($importScreen['body']),
    ]);
    same(200, $preview['status'], 'Roster upload reaches the preview');
    ok(substr_count($preview['body'], 'badge text-bg-success') === 1, 'Preview marks exactly one valid row');
    ok(str_contains($preview['body'], 'HTTP Roster Student') && str_contains($preview['body'], 'HTTP Unknown Class Student'), 'Preview lists every uploaded row');
    ok(str_contains($preview['body'], 'badge text-bg-danger'), 'Preview flags the row with an unknown class');

    $token = null;
    if (preg_match('/name="token" value="([a-f0-9]+)"/', $preview['body'], $m) === 1) {
        $token = $m[1];
    }
    ok($token !== null, 'Preview carries a commit token');

    $commit = $admin->post('/students/import/roster/commit', [
        'token' => (string) $token,
        '_csrf_token' => (string) $admin->csrf($preview['body']),
    ]);
    same(302, $commit['status'], 'Roster commit redirects to the student list');
    same(1, (int) $scalar("SELECT COUNT(*) FROM students WHERE full_name = 'HTTP Roster Student'"), 'Commit created the valid row');
    same(0, (int) $scalar("SELECT COUNT(*) FROM students WHERE full_name = 'HTTP Unknown Class Student'"), 'Commit skipped the invalid row');
    same(0, (int) $scalar("SELECT COUNT(*) FROM students WHERE full_name = 'HTTP Roster Student' AND class_attribute_raw IS NULL"), 'Commit kept the printed class attribute');

    // Remove the imported student (and the seeded class when this block had to
    // create one) so the later student/class assertions see a clean slate.
    $pdo->exec("DELETE e FROM student_enrollments e JOIN students s ON s.id = e.student_id WHERE s.full_name = 'HTTP Roster Student'");
    $pdo->exec("DELETE FROM students WHERE full_name = 'HTTP Roster Student'");
    if ($rosterClass === 'HTTP Class') {
        $pdo->exec("DELETE FROM classes WHERE name = 'HTTP Class'");
    }

    // --- admin recovery ---------------------------------------------------
    // A shell-issued code must reset an existing admin password, work exactly
    // once, and be reachable from the login screen on a completed install.
    $recoveryEnv = $env;
    $runRecoveryCli = static function (array $arguments) use ($root, $recoveryEnv): array {
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open(
            array_merge([PHP_BINARY, $root . '/bin/recover-admin.php'], $arguments),
            $descriptors,
            $pipes,
            $root,
            $recoveryEnv
        );
        if (!is_resource($process)) {
            return ['status' => -1, 'output' => '', 'error' => ''];
        }
        fclose($pipes[0]);
        $output = (string) stream_get_contents($pipes[1]);
        $error = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        return ['status' => $status, 'output' => $output, 'error' => $error];
    };
    $issueRecoveryCode = static function (string $username) use ($root, $recoveryEnv): string {
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open(
            [PHP_BINARY, $root . '/bin/recover-admin.php', $username],
            $descriptors,
            $pipes,
            $root,
            $recoveryEnv
        );
        if (!is_resource($process)) {
            return '';
        }
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return preg_match('/[A-Z2-9]{4}(?:-[A-Z2-9]{4}){4}/', $output, $m) === 1 ? $m[0] : '';
    };

    $recoverPage = $anon->get('/setup/recover-admin');
    same(200, $recoverPage['status'], 'Recovery screen is reachable when users already exist');
    ok(count(array_filter($recoverPage['headers'], static fn (string $header): bool => stripos($header, 'Cache-Control:') === 0 && stripos($header, 'no-store') !== false)) === 1, 'Recovery screen cannot be cached');
    ok(strpos($recoverPage['body'], '/setup/recover-admin/reset') !== false, 'Recovery screen offers the token form');
    ok(strpos($recoverPage['body'], 'n-rec-tier-primary') !== false && strpos($recoverPage['body'], 'href="/recover"') !== false, 'Recovery screen presents the Recovery Card path first');

    $discovery = $runRecoveryCli([]);
    same(0, $discovery['status'], 'Recovery CLI can discover accounts without a remembered username');
    ok(str_contains($discovery['output'], 'Username: http_admin'), 'Username-free recovery lists the administrator identity');

    $recoveryCode = $issueRecoveryCode('http_admin');
    ok($recoveryCode !== '', 'CLI issues a one-time recovery code');
    same(1, (int) $scalar('SELECT COUNT(*) FROM admin_recovery_tokens'), 'Recovery code is stored in the shared database');
    ok(!is_file($tempPath . '/recovery-token.json'), 'Recovery no longer depends on a CLI/web token file');

    // Simulate the exact state recovery must repair: account lockout plus an
    // IP-wide throttle caused by trying several forgotten usernames.
    $pdo->exec("UPDATE users SET failed_attempts = 5, locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE username = 'http_admin'");
    $failedAttempt = $pdo->prepare('INSERT INTO login_attempts (username, ip_address, success) VALUES (:u, :ip, 0)');
    for ($attempt = 0; $attempt < 24; $attempt++) {
        $failedAttempt->execute(['u' => 'forgotten_' . $attempt, 'ip' => '127.0.0.1']);
    }

    $newPassword = 'Recovered-Test-2026';
    $recoveryCsrf = (string) $anon->csrf($recoverPage['body']);
    $reset = $anon->post('/setup/recover-admin/reset', [
        // Server normalization accepts copy/paste variations independent of JS.
        'token' => strtolower(str_replace('-', ' ', $recoveryCode)),
        'password' => $newPassword,
        'password_confirm' => $newPassword,
        '_csrf_token' => $recoveryCsrf,
    ]);
    same(302, $reset['status'], 'Recovery reset is accepted');
    ok(str_contains((string) $reset['location'], '/login'), 'Recovery reset lands on the sign-in page');
    same(0, (int) $scalar("SELECT failed_attempts FROM users WHERE username = 'http_admin'"), 'Recovery clears account failed-attempt state');
    same(0, (int) $scalar("SELECT COUNT(*) FROM login_attempts WHERE ip_address = '127.0.0.1' AND success = 0"), 'Recovery clears the browser IP throttle');
    same(0, (int) $scalar('SELECT COUNT(*) FROM admin_recovery_tokens'), 'Successful reset consumes the code atomically');

    $recoveredLanding = $anon->get('/login');
    ok(strpos($recoveredLanding['body'], 'value="http_admin"') !== false, 'Sign-in pre-fills the recovered username');
    $recoveredCopy = strpos($recoveredLanding['body'], 'data-nz-copy="http_admin"') !== false
        || strpos($recoveredLanding['body'], 'data-copy-text="http_admin"') !== false;
    ok($recoveredCopy, 'Recovered username can be copied from the success notice');
    ok(strpos($recoveredLanding['body'], ':username') === false, 'Recovery success notice renders the actual username');

    $reuseClient = new Browser($base, 'reuse');
    $reusePage = $reuseClient->get('/setup/recover-admin');
    same(200, $reuseClient->post('/setup/recover-admin/reset', [
        'token' => $recoveryCode,
        'password' => 'Another-Pass-2026',
        'password_confirm' => 'Another-Pass-2026',
        '_csrf_token' => $reuseClient->csrf($reusePage['body']),
    ])['status'], 'A used recovery code is rejected');

    $recovered = new Browser($base, 'recovered');
    $recoveredLogin = $recovered->get('/login');
    $recoveredSignIn = $recovered->post('/login', [
        'username' => 'http_admin',
        'password' => $newPassword,
        '_csrf_token' => $recovered->csrf($recoveredLogin['body']),
    ]);
    same(302, $recoveredSignIn['status'], 'The recovered password signs in');
    ok(str_contains((string) $recoveredSignIn['location'], '/dashboard'), 'Recovered sign-in reaches the dashboard');

    // A temporary account-state problem must not burn a valid code. This is
    // the regression for the old consume-first implementation: it deleted the
    // credential before it knew the password update could succeed.
    $heldCode = $issueRecoveryCode('http_admin');
    $holdClient = new Browser($base, 'held-code');
    $holdPage = $holdClient->get('/setup/recover-admin');
    $pdo->exec("UPDATE users SET is_active = 0 WHERE username = 'http_admin'");
    $heldRejected = $holdClient->post('/setup/recover-admin/reset', [
        'token' => $heldCode,
        'password' => 'Held-Code-2026',
        'password_confirm' => 'Held-Code-2026',
        '_csrf_token' => $holdClient->csrf($holdPage['body']),
    ]);
    same(200, $heldRejected['status'], 'Recovery reports a temporarily unavailable account');
    same(1, (int) $scalar('SELECT COUNT(*) FROM admin_recovery_tokens'), 'Failed account update does not consume the valid code');
    $pdo->exec("UPDATE users SET is_active = 1 WHERE username = 'http_admin'");
    same(302, $holdClient->post('/setup/recover-admin/reset', [
        'token' => $heldCode,
        'password' => 'Held-Code-2026',
        'password_confirm' => 'Held-Code-2026',
        '_csrf_token' => $holdClient->csrf($heldRejected['body']),
    ])['status'], 'The same unexpired code works after the account is re-enabled');
    same(0, (int) $scalar('SELECT COUNT(*) FROM admin_recovery_tokens'), 'Deferred successful reset consumes the held code');

    // Put the original password back so later assertions keep working.
    $restoreClient = new Browser($base, 'restore');
    $restorePage = $restoreClient->get('/setup/recover-admin');
    same(302, $restoreClient->post('/setup/recover-admin/reset', [
        'token' => $issueRecoveryCode('http_admin'),
        'password' => $password,
        'password_confirm' => $password,
        '_csrf_token' => $restoreClient->csrf($restorePage['body']),
    ])['status'], 'Recovery restores the original password');

    // Recovery rotates session_epoch, which signs out every existing session by
    // design. Re-authenticate before the write-path assertions instead of
    // reusing the browser whose session the reset just invalidated.
    $admin = new Browser($base, 'admin-after-recovery');
    $adminLoginPage = $admin->get('/login');
    $adminRelogin = $admin->post('/login', [
        'username' => 'http_admin',
        'password' => $password,
        '_csrf_token' => $admin->csrf($adminLoginPage['body']),
    ]);
    same(302, $adminRelogin['status'], 'Administrator can sign in again after a recovery reset');
    $formToken = (string) $admin->csrf($admin->get('/grades')['body']);

    // Member-held recovery codes: the self-service path added in migration 120.
    $rcPassword = 'Member-RC-2026!';
    $rcRole = (int) $scalar("SELECT id FROM roles WHERE code = 'student' LIMIT 1");
    $pdo->prepare(
        'INSERT INTO users (school_id, username, password_hash, full_name, role_id, is_active, activated_at)
         VALUES (1, ?, ?, ?, ?, 1, NOW())'
    )->execute(['http_rc_member', password_hash($rcPassword, PASSWORD_BCRYPT), 'HTTP RC Member', $rcRole]);
    $rcUserId = (int) $scalar("SELECT id FROM users WHERE username = 'http_rc_member'");
    $rcIssueScript = $tempPath . DIRECTORY_SEPARATOR . 'issue-member-codes.php';
    file_put_contents($rcIssueScript, <<<'PHP'
<?php
require $argv[1] . '/app/bootstrap.php';
restore_exception_handler();
$id = (int) $argv[2];
$set = (new App\Services\RecoveryCodeService())->issue($id, $id);
echo $set['status'] === 'ok' ? implode("\n", $set['codes']) : '';
PHP);
    $rcProcess = proc_open(
        [PHP_BINARY, $rcIssueScript, $root, (string) $rcUserId],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $rcPipes,
        $root,
        $env
    );
    $rcOutput = is_resource($rcProcess) ? (string) stream_get_contents($rcPipes[1]) : '';
    if (is_resource($rcProcess)) {
        fclose($rcPipes[1]);
        fclose($rcPipes[2]);
        proc_close($rcProcess);
    }
    $rcSet = ['status' => 'ok', 'codes' => array_values(array_filter(array_map('trim', explode("\n", $rcOutput))))];
    ok($rcSet['status'] === 'ok' && count($rcSet['codes']) === 10, 'A member can be issued ten recovery codes');

    $memberSession = new Browser($base, 'rc-member-session');
    $memberLoginPage = $memberSession->get('/login');
    same(302, $memberSession->post('/login', [
        'username' => 'http_rc_member',
        'password' => $rcPassword,
        '_csrf_token' => (string) $memberSession->csrf($memberLoginPage['body']),
    ])['status'], 'The recovery-code member can sign in before a reset');
    same(200, $memberSession->get('/security')['status'], 'The member can open the Security & Recovery center');

    $rcClient = new Browser($base, 'rc-recover');
    $rcPage = $rcClient->get('/recover/code');
    same(200, $rcPage['status'], 'GET /recover/code renders for an anonymous visitor');
    $rcCsrf = (string) $rcClient->csrf($rcPage['body']);

    // A direct reset with no verified code in this session must change nothing.
    $direct = $rcClient->post('/recover/code/reset', [
        'password' => 'Hijack-Pass-2026!',
        'password_confirm' => 'Hijack-Pass-2026!',
        '_csrf_token' => $rcCsrf,
    ]);
    same(200, $direct['status'], 'Direct /recover/code/reset without a verified code is refused');
    ok(
        password_verify($rcPassword, $scalar("SELECT password_hash FROM users WHERE id = {$rcUserId}")),
        'Direct reset leaves the member password unchanged'
    );

    $rcVerify = $rcClient->post('/recover/code', [
        'code' => $rcSet['codes'][0],
        '_csrf_token' => $rcCsrf,
    ]);
    same(200, $rcVerify['status'], 'A valid recovery code is accepted');
    ok(str_contains($rcVerify['body'], 'name="password"'), 'A valid code reveals the new-password step');

    $rcNewPassword = 'Q7v!Lk2#Pz9@Wm';
    $rcReset = $rcClient->post('/recover/code/reset', [
        'password' => $rcNewPassword,
        'password_confirm' => $rcNewPassword,
        '_csrf_token' => (string) $rcClient->csrf($rcVerify['body']),
    ]);
    same(200, $rcReset['status'], 'The verified member chooses a new password');
    preg_match_all('/NZC(?:-[0-9A-Z]{4}){4}/', $rcReset['body'], $rcCodes);
    same(10, count(array_unique($rcCodes[0])), 'The reset returns a fresh set of ten recovery codes');

    same(302, $memberSession->get('/dashboard')['status'], 'The old session is refused after a recovery reset');

    $rcLoginNew = new Browser($base, 'rc-member-new-password');
    $rcLoginPage = $rcLoginNew->get('/login');
    $rcSignIn = $rcLoginNew->post('/login', [
        'username' => 'http_rc_member',
        'password' => $rcNewPassword,
        '_csrf_token' => (string) $rcLoginNew->csrf($rcLoginPage['body']),
    ]);
    same(302, $rcSignIn['status'], 'The recovered member signs in with the new password');
    ok(str_contains((string) $rcSignIn['location'], '/dashboard'), 'The recovered member reaches the dashboard');

    $rcReplay = new Browser($base, 'rc-replay');
    $rcReplayPage = $rcReplay->get('/recover/code');
    $rcReplayStep = $rcReplay->post('/recover/code', [
        'code' => $rcSet['codes'][0],
        '_csrf_token' => (string) $rcReplay->csrf($rcReplayPage['body']),
    ]);
    same(200, $rcReplayStep['status'], 'A spent recovery code is refused');
    ok(!str_contains($rcReplayStep['body'], 'name="password"'), 'A spent code never reaches the password step');

    // Subjects (create + duplicate rejection)
    $before = $count('subjects');
    same(302, $admin->post('/subjects', ['code' => 'HTTP-S1', 'name_en' => 'HTTP Subject', 'name_ar' => 'مادة اختبار', '_csrf_token' => $formToken])['status'], 'POST /subjects redirects');
    same($before + 1, $count('subjects'), 'POST /subjects persisted one subject');
    same(200, $admin->post('/subjects', ['code' => '', 'name_en' => '', 'name_ar' => '', '_csrf_token' => $formToken])['status'], 'Invalid subject re-renders the form');
    same($before + 1, $count('subjects'), 'Invalid subject created no row');
    same(200, $admin->post('/subjects', ['code' => 'HTTP-S1', 'name_en' => 'Duplicate', 'name_ar' => 'مكرر', '_csrf_token' => $formToken])['status'], 'Duplicate subject code re-renders the form');
    same($before + 1, $count('subjects'), 'Duplicate subject code created no row');
    $subjectId = (int) $scalar("SELECT id FROM subjects WHERE code = 'HTTP-S1' LIMIT 1");

    // Teachers (create)
    $before = $count('teachers');
    same(302, $admin->post('/teachers', ['full_name' => 'HTTP Teacher', 'phone' => '0100000000', 'email' => 'http.teacher@example.com', 'religion' => 'christian', '_csrf_token' => $formToken])['status'], 'POST /teachers redirects');
    same($before + 1, $count('teachers'), 'POST /teachers persisted one teacher');
    same(200, $admin->post('/teachers', ['full_name' => '', 'phone' => '', 'email' => '', '_csrf_token' => $formToken])['status'], 'Invalid teacher re-renders the form');
    same($before + 1, $count('teachers'), 'Invalid teacher created no row');
    $teacherId = (int) $scalar("SELECT id FROM teachers WHERE full_name = 'HTTP Teacher' LIMIT 1");
    ok($teacherId > 0, 'Created teacher is retrievable');
    same('christian', $scalar("SELECT religion FROM teachers WHERE id = {$teacherId}"), 'Teacher religion is stored when recorded');
    ok(str_contains($admin->get('/teachers?religion=christian')['body'], 'HTTP Teacher'), 'Teacher religion filter finds the matching teacher');
    ok(!str_contains($admin->get('/teachers?religion=muslim')['body'], 'HTTP Teacher'), 'Teacher religion filter excludes other religions');

    // Classes (create + duplicate + edit)
    $before = $count('classes');
    same(302, $admin->post('/classes', ['grade_id' => (string) $gradeId, 'name' => 'HTTP Class', 'capacity' => '30', '_csrf_token' => $formToken])['status'], 'POST /classes redirects');
    same($before + 1, $count('classes'), 'POST /classes persisted one class');
    same(302, $admin->post('/classes', ['grade_id' => (string) $gradeId, 'name' => 'HTTP Class', 'capacity' => '30', '_csrf_token' => $formToken])['status'], 'Duplicate class name is rejected');
    same($before + 1, $count('classes'), 'Duplicate class name created no row');
    $classId = (int) $scalar("SELECT id FROM classes WHERE name = 'HTTP Class' LIMIT 1");
    same(302, $admin->post('/classes/' . $classId, ['name' => 'HTTP Class Edited', 'capacity' => '28', '_csrf_token' => $formToken])['status'], 'Edit class redirects');
    same('HTTP Class Edited', $scalar("SELECT name FROM classes WHERE id = {$classId}"), 'Edit class persisted');

    // Admissions: create -> offer -> convert, which yields the student the
    // remaining modules need.
    $before = $count('admissions_applications');
    $applicationPayload = [
        'applicant_name' => 'HTTP Applicant', 'gender' => 'm', 'date_of_birth' => '2015-03-01',
        'grade_id' => (string) $gradeId, 'guardian_name' => 'HTTP Applicant Guardian',
        'guardian_phone' => '0111111111', 'guardian_email' => '', 'guardian_relationship' => 'father',
        'status' => 'inquiry', '_csrf_token' => $formToken,
    ];
    same(302, $admin->post('/admissions', $applicationPayload)['status'], 'POST /admissions redirects');
    same($before + 1, $count('admissions_applications'), 'POST /admissions persisted one application');
    $applicationId = (int) $scalar("SELECT id FROM admissions_applications WHERE applicant_name = 'HTTP Applicant' LIMIT 1");
    $missingName = $applicationPayload;
    $missingName['applicant_name'] = '';
    same(302, $admin->post('/admissions', $missingName)['status'], 'Application without a name is rejected');
    same($before + 1, $count('admissions_applications'), 'Rejected application created no row');

    // An offer is refused while the paperwork is missing: the school cannot
    // offer a place it would be unable to enrol.
    same(302, $admin->post('/admissions/' . $applicationId . '/status', ['status' => 'offer', '_csrf_token' => $formToken])['status'], 'Application status update redirects');
    same('inquiry', $scalar("SELECT status FROM admissions_applications WHERE id = {$applicationId}"), 'An offer without documents leaves the application where it was');
    same(0, (int) $scalar("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$applicationId}"), 'A refused offer writes no trail row');

    $admissionShow = $admin->get('/admissions/' . $applicationId);
    same(200, $admissionShow['status'], 'The admission detail screen renders');
    ok(str_contains($admissionShow['body'], 'id="documents"'), 'The detail screen carries the document checklist');
    ok(str_contains($admissionShow['body'], 'admissions.documents_title') === false, 'The checklist labels are translated, not raw keys');
    $admissionToken = (string) $admin->csrf($admissionShow['body']);
    same(1, substr_count($admissionShow['body'], '<h1'), 'The admission screen renders exactly one page title');

    foreach (['birth_certificate', 'identity', 'photo', 'previous_school', 'medical', 'report_card', 'other'] as $docKind) {
        same(302, $admin->post('/admissions/' . $applicationId . '/documents', [
            '_csrf_token' => $admissionToken,
            'kind' => $docKind,
        ])['status'], 'Recording the ' . $docKind . ' document redirects');
    }
    same(7, (int) $scalar("SELECT COUNT(*) FROM admissions_documents WHERE application_id = {$applicationId} AND is_received = 1"), 'Every document kind is recorded as received');
    same(7, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'admissions.document' AND entity_id = {$applicationId}"), 'Each document is audited');

    same(302, $admin->post('/admissions/' . $applicationId . '/documents', [
        '_csrf_token' => $admissionToken,
        'kind' => 'not_a_document',
    ])['status'], 'An unknown document kind redirects');
    same(7, (int) $scalar("SELECT COUNT(*) FROM admissions_documents WHERE application_id = {$applicationId}"), 'An unknown kind adds no checklist line');

    same(302, $admin->post('/admissions/' . $applicationId . '/status', ['status' => 'review', 'notes' => 'Papers complete', '_csrf_token' => $formToken])['status'], 'Moving to review redirects');
    same('review', $scalar("SELECT status FROM admissions_applications WHERE id = {$applicationId}"), 'The application moves to review');
    same(1, (int) $scalar("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$applicationId} AND to_status = 'review'"), 'The stage move is written to the trail');

    same(302, $admin->post('/admissions/' . $applicationId . '/decide', [
        '_csrf_token' => $admissionToken,
        'decision' => 'offer',
        'decision_notes' => 'Accepted after interview',
    ])['status'], 'Recording an offer redirects');
    same('offer', $scalar("SELECT status FROM admissions_applications WHERE id = {$applicationId}"), 'The decision moves the application to offer');
    same(1, (int) $scalar("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$applicationId} AND to_status = 'offer'"), 'The decision is written to the trail');

    $waitingPage = $admin->get('/admissions/waiting');
    same(200, $waitingPage['status'], 'The waiting queue renders');
    same(302, $anon->get('/admissions/waiting')['status'], 'The waiting queue requires authentication');
    same(0, (int) $scalar("SELECT COUNT(*) FROM assessments WHERE title LIKE '%Admissions%'"), 'Working an admission never writes an assessment row');
    same(419, $anon->post('/admissions/' . $applicationId . '/stage', [])['status'], 'An anonymous stage move is rejected before it reaches the controller');
    same(419, $anon->post('/admissions/' . $applicationId . '/documents', [])['status'], 'An anonymous document upload is rejected before it reaches the controller');

    $conversion = $admin->post('/admissions/' . $applicationId . '/convert', ['class_id' => (string) $classId, '_csrf_token' => $formToken]);
    same(302, $conversion['status'], 'Conversion redirects');
    ok((bool) preg_match('#^/students/(\d+)#', (string) $conversion['location'], $converted), 'Conversion redirects to the new student');
    $studentId = isset($converted[1]) ? (int) $converted[1] : 0;
    ok($studentId > 0, 'Conversion produced a student id');
    same('enrolled', $scalar("SELECT status FROM admissions_applications WHERE id = {$applicationId}"), 'Application is marked enrolled after conversion');

    // REQ-28.A: the admission chain ends at a real profile, and the profile is
    // the authoritative record of the enrollment that conversion created.
    $convertedProfile = $admin->get('/students/' . $studentId);
    same(200, $convertedProfile['status'], 'The converted learner opens in the profile');
    ok(str_contains($convertedProfile['body'], 'HTTP Applicant'), 'The profile names the converted applicant');
    same($classId, (int) $scalar("SELECT class_id FROM student_enrollments WHERE student_id = {$studentId} AND academic_year_id = {$activeYearId}"),
        'The profile enrollment holds the class chosen at conversion');
    same((int) $scalar("SELECT grade_id FROM admissions_applications WHERE id = {$applicationId}"),
        (int) $scalar("SELECT grade_id FROM student_enrollments WHERE student_id = {$studentId} AND academic_year_id = {$activeYearId}"),
        'The profile enrollment keeps the application grade');

    // --- roster verification (027) ----------------------------------------
    http_out();
    http_out('Roster verification');
    $verificationList = $admin->get('/students/verification');
    same(200, $verificationList['status'], 'GET /students/verification renders');
    ok(str_contains($verificationList['body'], 'HTTP Class Edited'), 'The class list includes the active class');
    same(302, $anon->get('/students/verification')['status'], 'GET /students/verification requires authentication');

    $verificationPage = $admin->get('/students/verification/' . $classId);
    same(200, $verificationPage['status'], 'GET /students/verification/{id} renders the class');
    ok(str_contains($verificationPage['body'], 'HTTP Applicant'), 'The class screen lists its student');
    $verificationToken = (string) $admin->csrf($verificationPage['body']);

    $saveRoster = $admin->post('/students/verification/' . $classId, [
        'name' => [(string) $studentId => 'HTTP Applicant'],
        'attribute' => [(string) $studentId => 'مسلم'],
        '_csrf_token' => $verificationToken,
    ]);
    same(302, $saveRoster['status'], 'Saving a roster correction redirects');
    same('مسلم', $scalar("SELECT class_attribute_raw FROM students WHERE id = {$studentId}"), 'The printed attribute is stored verbatim');
    same('printed', $scalar("SELECT class_attribute_source FROM students WHERE id = {$studentId}"), 'A corrected value is marked as printed');
    same('muslim', $scalar("SELECT religion FROM students WHERE id = {$studentId}"), 'An unambiguous religion is derived');

    same(302, $admin->post('/students/verification/' . $classId . '/confirm', [
        'note' => 'checked in the HTTP suite',
        '_csrf_token' => $verificationToken,
    ])['status'], 'Signing a roster off redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM roster_verifications WHERE class_id = {$classId}"), 'The sign-off is stored');
    same(64, strlen($scalar("SELECT fingerprint FROM roster_verifications WHERE class_id = {$classId}")), 'The sign-off stores a SHA-256 fingerprint');

    $admin->post('/students/verification/' . $classId, [
        'name' => [(string) $studentId => 'HTTP Applicant'],
        'attribute' => [(string) $studentId => 'مسيحي'],
        '_csrf_token' => $verificationToken,
    ]);
    same(0, (int) $scalar("SELECT COUNT(*) FROM roster_verifications WHERE class_id = {$classId}"), 'Editing the roster invalidates the sign-off');
    same('christian', $scalar("SELECT religion FROM students WHERE id = {$studentId}"), 'Changing the attribute updates the derived religion');

    $admin->post('/students/verification/' . $classId, [
        'name' => [(string) $studentId => 'HTTP Applicant'],
        'attribute' => [(string) $studentId => 'م - ن'],
        '_csrf_token' => $verificationToken,
    ]);
    same('م - ن', $scalar("SELECT class_attribute_raw FROM students WHERE id = {$studentId}"), 'Shorthand is stored verbatim');
    same('christian', $scalar("SELECT religion FROM students WHERE id = {$studentId}"), 'Shorthand never overwrites the religion');

    same(302, $admin->post('/students/verification/' . $classId . '/reopen', ['_csrf_token' => $verificationToken])['status'], 'Reopening verification redirects');

    // --- timetable gaps (027) ---------------------------------------------
    http_out();
    http_out('Timetable gaps');
    $pdo->exec("DELETE FROM timetable_gaps WHERE academic_year_id = {$activeYearId} AND class_id = {$classId} AND day_of_week = 2 AND period_number = 8");
    $pdo->prepare(
        "INSERT INTO timetable_gaps (academic_year_id, class_id, day_of_week, period_number, subject_id, subject_raw, printed_teacher, reason, status)
         VALUES (:year, :class, 2, 8, :subject, 'اختبار', NULL, 'no_teacher', 'open')"
    )->execute(['year' => $activeYearId, 'class' => $classId, 'subject' => $subjectId]);
    $gapId = (int) $pdo->lastInsertId();

    $gapPage = $admin->get('/timetable/gaps');
    same(200, $gapPage['status'], 'GET /timetable/gaps renders');
    ok(str_contains($gapPage['body'], 'اختبار'), 'The gap screen shows the printed subject');
    same(302, $anon->get('/timetable/gaps')['status'], 'GET /timetable/gaps requires authentication');

    same(302, $admin->post('/timetable/gaps/' . $gapId . '/resolve', [
        'teacher_id' => (string) $teacherId,
        'subject_id' => (string) $subjectId,
        '_csrf_token' => $formToken,
    ])['status'], 'Resolving a gap redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM timetables WHERE academic_year_id = {$activeYearId} AND class_id = {$classId} AND day_of_week = 2 AND period_number = 8"), 'Resolving a gap creates the lesson');
    same('resolved', $scalar("SELECT status FROM timetable_gaps WHERE id = {$gapId}"), 'The gap is marked resolved');
    same(1, (int) $scalar("SELECT COUNT(*) FROM teacher_assignments WHERE teacher_id = {$teacherId} AND subject_id = {$subjectId} AND class_id = {$classId} AND academic_year_id = {$activeYearId}"), 'The lesson creates the missing assignment');

    same(302, $admin->post('/timetable/gaps/' . $gapId . '/reopen', ['_csrf_token' => $formToken])['status'], 'Reopening a gap redirects');
    same(0, (int) $scalar("SELECT COUNT(*) FROM timetables WHERE academic_year_id = {$activeYearId} AND class_id = {$classId} AND day_of_week = 2 AND period_number = 8"), 'Reopening removes the lesson it created');
    same('open', $scalar("SELECT status FROM timetable_gaps WHERE id = {$gapId}"), 'The gap returns to open');

    $pdo->exec("DELETE FROM timetable_gaps WHERE id = {$gapId}");
    $pdo->exec("DELETE FROM teacher_assignments WHERE teacher_id = {$teacherId} AND subject_id = {$subjectId} AND class_id = {$classId} AND academic_year_id = {$activeYearId}");

    // --- printed clash resolution (044) -----------------------------------
    http_out();
    http_out('Printed clash resolution');
    $pdo->exec("DELETE FROM timetable_resolutions WHERE academic_year_id = {$activeYearId} AND class_id = {$classId} AND day_of_week = 3 AND period_number = 8");
    $pdo->exec("DELETE FROM timetables WHERE academic_year_id = {$activeYearId} AND class_id = {$classId} AND day_of_week = 3 AND period_number = 8");
    $pdo->prepare(
        "INSERT INTO timetables
            (academic_year_id, class_id, day_of_week, period_number, subject_id, teacher_id, printed_teacher, origin, import_source)
         VALUES (:year, :class, 3, 8, :subject, NULL, 'HTTP Printed Clash', 'imported', 'http-test')"
    )->execute(['year' => $activeYearId, 'class' => $classId, 'subject' => $subjectId]);
    $clashId = (int) $pdo->lastInsertId();

    $clashPage = $admin->get('/timetable/clashes');
    same(200, $clashPage['status'], 'GET /timetable/clashes renders');
    ok(str_contains($clashPage['body'], 'HTTP Printed Clash'), 'The clash board shows the printed teacher');
    same(302, $anon->get('/timetable/clashes')['status'], 'GET /timetable/clashes requires authentication');
    $clashToken = $admin->csrf($clashPage['body']);

    same(302, $admin->post('/timetable/clashes/' . $clashId . '/resolve', [
        'teacher_id' => '999999',
        '_csrf_token' => $clashToken,
    ])['status'], 'A rejected clash resolution redirects');
    same(0, (int) $scalar("SELECT COUNT(*) FROM timetables WHERE id = {$clashId} AND teacher_id IS NOT NULL"), 'An invalid teacher leaves the clash unresolved');

    same(302, $admin->post('/timetable/clashes/' . $clashId . '/resolve', [
        'teacher_id' => (string) $teacherId,
        'note' => 'HTTP resolution',
        '_csrf_token' => $clashToken,
    ])['status'], 'Resolving a printed clash redirects');
    same((int) $teacherId, (int) $scalar("SELECT teacher_id FROM timetables WHERE id = {$clashId}"), 'The clash gets a real free teacher');
    same('HTTP Printed Clash', $scalar("SELECT printed_teacher FROM timetables WHERE id = {$clashId}"), 'The printed teacher stays as evidence');
    same('manual', $scalar("SELECT origin FROM timetables WHERE id = {$clashId}"), 'A resolution is recorded as a human decision');
    same(1, (int) $scalar("SELECT COUNT(*) FROM timetable_resolutions WHERE timetable_id = {$clashId} AND resolved_teacher_id = {$teacherId}"), 'The resolution is recorded in history');
    same(1, (int) $scalar("SELECT COUNT(*) FROM teacher_assignments WHERE teacher_id = {$teacherId} AND subject_id = {$subjectId} AND class_id = {$classId} AND academic_year_id = {$activeYearId}"), 'The resolution creates the missing teaching assignment');

    $pdo->exec("DELETE FROM timetable_resolutions WHERE timetable_id = {$clashId}");
    $pdo->exec("DELETE FROM timetables WHERE id = {$clashId}");
    $pdo->exec("DELETE FROM teacher_assignments WHERE teacher_id = {$teacherId} AND subject_id = {$subjectId} AND class_id = {$classId} AND academic_year_id = {$activeYearId}");

    // REQ-11.3 -- publishing is a controlled, withdrawable state.
    $pdo->prepare(
        "INSERT INTO timetables (academic_year_id, class_id, day_of_week, period_number, subject_id, teacher_id)
         VALUES (:year, :class, 5, 8, :subject, :teacher)"
    )->execute(['year' => $activeYearId, 'class' => $classId, 'subject' => $subjectId, 'teacher' => $teacherId]);
    $publishSlotId = (int) $pdo->lastInsertId();
    $timetablePage = $admin->get('/timetable');
    same(200, $timetablePage['status'], 'GET /timetable renders the publication panel');
    ok(str_contains($timetablePage['body'], 'Timetable never published'), 'A fresh year reads as never published');
    $publishToken = $admin->csrf($timetablePage['body']);
    same(302, $admin->post('/timetable/publish', ['note' => 'HTTP issue', '_csrf_token' => $publishToken])['status'], 'POST /timetable/publish redirects');
    same(1, (int) $scalar("SELECT version FROM timetable_publications WHERE academic_year_id = {$activeYearId}"), 'Publishing records version 1');
    same(1, (int) $scalar("SELECT COUNT(*) FROM timetable_publication_events WHERE academic_year_id = {$activeYearId} AND action = 'published'"), 'Publishing is in the event log');
    same(302, $admin->post('/timetable/withdraw', ['note' => '', '_csrf_token' => $publishToken])['status'], 'Withdrawal without a reason redirects');
    same(0, (int) $scalar("SELECT COUNT(*) FROM timetable_publications WHERE academic_year_id = {$activeYearId} AND withdrawn_at IS NOT NULL"), 'Withdrawal without a reason changes nothing');
    same(302, $admin->post('/timetable/withdraw', ['note' => 'HTTP superseded', '_csrf_token' => $publishToken])['status'], 'POST /timetable/withdraw redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM timetable_publications WHERE academic_year_id = {$activeYearId} AND withdrawn_at IS NOT NULL"), 'Withdrawal is recorded');
    same(1, (int) $scalar("SELECT COUNT(*) FROM timetable_publication_events WHERE academic_year_id = {$activeYearId} AND action = 'withdrawn'"), 'Withdrawal is in the event log');
    $pdo->exec("DELETE FROM timetable_publication_events WHERE academic_year_id = {$activeYearId}");
    $pdo->exec("DELETE FROM timetable_publications WHERE academic_year_id = {$activeYearId}");
    $pdo->exec("DELETE FROM timetables WHERE id = {$publishSlotId}");

    // --- dynamic gap reason filters ---------------------------------------
    $pdo->exec("DELETE FROM timetable_gaps WHERE academic_year_id = {$activeYearId} AND class_id = {$classId} AND day_of_week IN (2,4) AND period_number = 8");
    $pdo->prepare(
        "INSERT INTO timetable_gaps (academic_year_id, class_id, day_of_week, period_number, subject_id, subject_raw, reason, status)
         VALUES (:year, :class, 2, 8, :subject, 'Open fixture', 'no_teacher', 'open')"
    )->execute(['year' => $activeYearId, 'class' => $classId, 'subject' => $subjectId]);
    $pdo->prepare(
        "INSERT INTO timetable_gaps (academic_year_id, class_id, day_of_week, period_number, subject_id, subject_raw, reason, status)
         VALUES (:year, :class, 4, 8, :subject, 'Resolved fixture', 'teacher_conflict', 'resolved')"
    )->execute(['year' => $activeYearId, 'class' => $classId, 'subject' => $subjectId]);

    $openReasons = $admin->get('/timetable/gaps');
    ok(str_contains($openReasons['body'], 'option value="no_teacher"'), 'An open reason stays in the filter');
    ok(!str_contains($openReasons['body'], 'option value="teacher_conflict"'), 'A reason with no open rows is hidden');
    $resolvedReasons = $admin->get('/timetable/gaps?status=resolved');
    ok(str_contains($resolvedReasons['body'], 'option value="teacher_conflict"'), 'The same reason returns when resolved history is selected');
    $pdo->exec("DELETE FROM timetable_gaps WHERE academic_year_id = {$activeYearId} AND class_id = {$classId} AND day_of_week IN (2,4) AND period_number = 8");

    // --- printed-name mapping ---------------------------------------------
    $staffPage = $admin->get('/timetable/staff');
    same(200, $staffPage['status'], 'GET /timetable/staff renders');
    same(302, $admin->post('/timetable/staff/rename', [
        'teacher_id' => (string) $teacherId,
        'full_name' => 'HTTP Teacher Full',
        'printed_name' => 'HTTP Teacher',
        '_csrf_token' => $formToken,
    ])['status'], 'Renaming a printed teacher redirects');
    same('HTTP Teacher Full', $scalar("SELECT full_name FROM teachers WHERE id = {$teacherId}"), 'The staff record takes the real full name');
    same(1, (int) $scalar("SELECT COUNT(*) FROM teacher_aliases WHERE teacher_id = {$teacherId} AND alias = 'HTTP Teacher'"), 'The printed name is kept as an alias');

    // Guardians (create + edit + link to the converted student)
    $before = $count('guardians');
    same(302, $admin->post('/guardians', ['full_name' => 'HTTP Guardian Record', 'phone' => '0122222222', 'email' => 'guardian@example.com', 'national_id' => '', 'relationship_type' => 'father', 'occupation' => '', 'address' => '', 'notes' => '', '_csrf_token' => $formToken])['status'], 'POST /guardians redirects');
    same($before + 1, $count('guardians'), 'POST /guardians persisted one guardian');
    same(302, $admin->post('/guardians', ['full_name' => '', 'phone' => '', '_csrf_token' => $formToken])['status'], 'Guardian without name/phone is rejected');
    same($before + 1, $count('guardians'), 'Rejected guardian created no row');
    $guardianId = (int) $scalar("SELECT id FROM guardians WHERE full_name = 'HTTP Guardian Record' LIMIT 1");
    same(302, $admin->post('/guardians/' . $guardianId, ['full_name' => 'HTTP Guardian Edited', 'phone' => '0122222222', 'relationship_type' => 'father', 'occupation' => 'Engineer', '_csrf_token' => $formToken])['status'], 'Edit guardian redirects');
    same('Engineer', $scalar("SELECT occupation FROM guardians WHERE id = {$guardianId}"), 'Edit guardian persisted');
    same(302, $admin->post('/students/' . $studentId . '/guardians/link', ['guardian_id' => (string) $guardianId, 'relationship' => 'father', 'is_primary' => '1', '_csrf_token' => $formToken])['status'], 'Guardian link redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM student_guardians WHERE student_id = {$studentId} AND guardian_id = {$guardianId}"), 'Guardian link persisted');

    // Finance: invoice + partial payment + refused overpayment
    $before = $count('student_invoices');
    same(302, $admin->post('/finance/invoices', ['student_id' => (string) $studentId, 'title' => 'HTTP Tuition', 'total_amount' => '1000', 'discount_amount' => '0', 'due_date' => '2026-12-31', 'notes' => '', '_csrf_token' => $formToken])['status'], 'POST /finance/invoices redirects');
    same($before + 1, $count('student_invoices'), 'POST /finance/invoices persisted one invoice');
    $invoiceId = (int) $scalar("SELECT id FROM student_invoices WHERE title = 'HTTP Tuition' ORDER BY id DESC LIMIT 1");
    same(302, $admin->post('/finance/invoices', ['student_id' => (string) $studentId, 'title' => 'HTTP Bad Invoice', 'total_amount' => '0', 'discount_amount' => '0', '_csrf_token' => $formToken])['status'], 'Invoice without an amount is rejected');
    same($before + 1, $count('student_invoices'), 'Rejected invoice created no row');

    same(302, $admin->post('/finance/invoices/' . $invoiceId . '/payments', ['amount' => '250', 'payment_date' => date('Y-m-d'), 'payment_method' => 'cash', 'reference_number' => '', 'notes' => '', '_csrf_token' => $formToken])['status'], 'Payment redirects');
    same('250.00', number_format((float) $scalar("SELECT paid_amount FROM student_invoices WHERE id = {$invoiceId}"), 2), 'Payment updated the invoice balance');
    same('partial', $scalar("SELECT status FROM student_invoices WHERE id = {$invoiceId}"), 'Partial payment set the invoice status');
    $paymentsBefore = $count('invoice_payments');
    same(302, $admin->post('/finance/invoices/' . $invoiceId . '/payments', ['amount' => '9999', 'payment_date' => date('Y-m-d'), 'payment_method' => 'cash', '_csrf_token' => $formToken])['status'], 'Overpayment is refused without a server error');
    same($paymentsBefore, $count('invoice_payments'), 'Refused overpayment stored no receipt');

    // Finance governance: periods, approval limits, waivers and segregation of duties.
    same(200, $admin->get('/finance/governance')['status'], 'GET /finance/governance renders');
    $periodsBefore = $count('finance_periods');
    same(302, $admin->post('/finance/periods', [
        '_csrf_token' => $formToken,
        'label' => 'HTTP reversed period',
        'starts_on' => date('Y-m-d', strtotime('-10 days')),
        'ends_on' => date('Y-m-d', strtotime('-40 days')),
    ])['status'], 'A period that ends before it starts is refused with a redirect');
    same($periodsBefore, $count('finance_periods'), 'The refused period created no row');
    same(302, $admin->post('/finance/periods', [
        '_csrf_token' => $formToken,
        'label' => 'HTTP closed month',
        'starts_on' => date('Y-m-d', strtotime('-60 days')),
        'ends_on' => date('Y-m-d', strtotime('-30 days')),
    ])['status'], 'POST /finance/periods opens a period');
    $httpPeriodId = (int) $scalar("SELECT id FROM finance_periods WHERE label = 'HTTP closed month' ORDER BY id DESC LIMIT 1");
    ok($httpPeriodId > 0, 'The period is stored');
    same('open', (string) $scalar("SELECT status FROM finance_periods WHERE id = {$httpPeriodId}"), 'A new period is open');

    same(302, $admin->post('/finance/invoices/' . $invoiceId . '/waivers', [
        '_csrf_token' => $formToken,
        'amount' => '40',
        'reason' => 'HTTP documented hardship request.',
    ])['status'], 'POST /finance/invoices/{id}/waivers requests a waiver');
    $httpWaiverId = (int) $scalar("SELECT id FROM finance_waivers WHERE invoice_id = {$invoiceId} ORDER BY id DESC LIMIT 1");
    ok($httpWaiverId > 0, 'The waiver is stored');
    same('pending', (string) $scalar("SELECT status FROM finance_waivers WHERE id = {$httpWaiverId}"), 'A requested waiver is pending, not applied');
    same('0.00', number_format((float) $scalar("SELECT discount_amount FROM student_invoices WHERE id = {$invoiceId}"), 2), 'Requesting a waiver leaves the discount unchanged');
    same(302, $admin->post('/finance/waivers/' . $httpWaiverId . '/approve', ['_csrf_token' => $formToken])['status'], 'The requester cannot approve their own waiver');
    same('pending', (string) $scalar("SELECT status FROM finance_waivers WHERE id = {$httpWaiverId}"), 'The self-approval left the waiver pending');

    $approverRoleId = (int) $scalar("SELECT id FROM roles WHERE code = 'principal'");
    ok($approverRoleId > 0, 'The principal role exists for the second approver');
    $approverUsername = 'http-fin-approver-' . strtolower(bin2hex(random_bytes(3)));
    $pdo->prepare(
        'INSERT INTO users (school_id, username, password_hash, full_name, role_id, is_active, created_at, updated_at)
         VALUES (1, ?, ?, ?, ?, 1, NOW(), NOW())'
    )->execute([$approverUsername, password_hash($password, PASSWORD_DEFAULT), 'HTTP Finance Approver', $approverRoleId]);
    $httpApproverId = (int) $pdo->lastInsertId();

    $approver = new Browser($base, 'finance-approver');
    $approverLogin = $approver->get('/login');
    $approver->post('/login', [
        'username' => $approverUsername,
        'password' => $password,
        '_csrf_token' => (string) $approver->csrf($approverLogin['body']),
    ]);
    $approverInvoice = $approver->get('/finance/invoices/' . $invoiceId);
    same(200, $approverInvoice['status'], 'The second approver can open the invoice');
    $approverToken = (string) $approver->csrf($approverInvoice['body']);
    same(302, $approver->post('/finance/waivers/' . $httpWaiverId . '/approve', ['_csrf_token' => $approverToken])['status'], 'An approver with no recorded limit is refused');
    same('pending', (string) $scalar("SELECT status FROM finance_waivers WHERE id = {$httpWaiverId}"), 'No limit means no approval');
    same(302, $admin->post('/finance/limits', [
        '_csrf_token' => $formToken,
        'user_id' => (string) $httpApproverId,
        'max_amount' => '100',
    ])['status'], 'POST /finance/limits records the approver limit');
    same('100.00', number_format((float) $scalar("SELECT max_amount FROM finance_approval_limits WHERE user_id = {$httpApproverId}"), 2), 'The limit is stored');
    same(302, $approver->post('/finance/waivers/' . $httpWaiverId . '/approve', [
        '_csrf_token' => $approverToken,
        'note' => 'Approved by the HTTP second officer.',
    ])['status'], 'A separate approver within their limit approves the waiver');
    same('approved', (string) $scalar("SELECT status FROM finance_waivers WHERE id = {$httpWaiverId}"), 'The waiver is approved');
    same((string) $httpApproverId, (string) $scalar("SELECT decided_by FROM finance_waivers WHERE id = {$httpWaiverId}"), 'The deciding officer is recorded');
    same('40.00', number_format((float) $scalar("SELECT discount_amount FROM student_invoices WHERE id = {$invoiceId}"), 2), 'The approved waiver is applied to the invoice');

    same(302, $admin->post('/finance/periods/' . $httpPeriodId . '/close', [
        '_csrf_token' => $formToken,
        'reason' => 'HTTP month-end completed and reviewed.',
    ])['status'], 'POST /finance/periods/{id}/close closes the period');
    same('closed', (string) $scalar("SELECT status FROM finance_periods WHERE id = {$httpPeriodId}"), 'The period is closed');
    $paymentsInLock = $count('invoice_payments');
    same(302, $admin->post('/finance/invoices/' . $invoiceId . '/payments', [
        '_csrf_token' => $formToken,
        'amount' => '10',
        'payment_date' => date('Y-m-d', strtotime('-45 days')),
        'payment_method' => 'cash',
    ])['status'], 'A payment dated inside a closed period is refused with a redirect');
    same($paymentsInLock, $count('invoice_payments'), 'The locked payment stored no receipt');

    $discountInvoices = $count('student_invoices');
    same(302, $admin->post('/finance/invoices', [
        '_csrf_token' => $formToken,
        'student_id' => (string) $studentId,
        'title' => 'HTTP Discount Without Limit',
        'total_amount' => '500',
        'discount_amount' => '25',
        'due_date' => date('Y-m-d', strtotime('+30 days')),
    ])['status'], 'A discount entered without an approver limit is refused with a redirect');
    same($discountInvoices, $count('student_invoices'), 'The refused discount invoice was not stored');

    // Records retention, legal hold and disposal.
    same(200, $admin->get('/records/retention')['status'], 'GET /records/retention renders');
    $policiesBefore = $count('retention_policies');
    same(302, $admin->post('/records/retention/policies', [
        '_csrf_token' => $formToken,
        'domain' => 'students',
        'label' => 'Student records',
        'retention_value' => '10',
        'retention_unit' => 'years',
        'basis' => 'Attempted protected-class policy.',
    ])['status'], 'A protected record class cannot be given a disposal policy');
    same($policiesBefore, $count('retention_policies'), 'The refused protected-class policy created no row');
    same(302, $admin->post('/records/retention/policies', [
        '_csrf_token' => $formToken,
        'domain' => 'notifications',
        'label' => 'Notification log',
        'retention_value' => '12',
        'retention_unit' => 'months',
        'basis' => '',
    ])['status'], 'A policy without a written basis is refused');
    same($policiesBefore, $count('retention_policies'), 'The basis-less policy created no row');
    same(302, $admin->post('/records/retention/policies', [
        '_csrf_token' => $formToken,
        'domain' => 'notifications',
        'label' => 'Notification log',
        'retention_value' => '12',
        'retention_unit' => 'months',
        'basis' => 'HTTP suite school decision SD-HTTP-1.',
    ])['status'], 'POST /records/retention/policies records a policy');
    $httpPolicyId = (int) $scalar("SELECT id FROM retention_policies WHERE domain = 'notifications' ORDER BY id DESC LIMIT 1");
    same('active', (string) $scalar("SELECT status FROM retention_policies WHERE id = {$httpPolicyId}"), 'The policy is active');
    same('12', (string) $scalar("SELECT retention_value FROM retention_policies WHERE id = {$httpPolicyId}"), 'The school-stated period is stored');
    same($policiesBefore + 1, $count('retention_policies'), 'Exactly one policy was stored');
    same(302, $admin->post('/records/retention/policies', [
        '_csrf_token' => $formToken,
        'domain' => 'notifications',
        'label' => 'Second notification log',
        'retention_value' => '6',
        'retention_unit' => 'months',
        'basis' => 'A second basis that must be refused.',
    ])['status'], 'A duplicate policy for the same class is refused');
    same($policiesBefore + 1, $count('retention_policies'), 'The duplicate policy created no row');

    same(302, $admin->post('/records/retention/holds', [
        '_csrf_token' => $formToken,
        'domain' => 'notifications',
        'reason' => 'HTTP suite hold for a live dispute.',
        'authority_reference' => 'HTTP letter 1/2026',
    ])['status'], 'POST /records/retention/holds places a legal hold');
    $httpHoldId = (int) $scalar("SELECT id FROM legal_holds WHERE domain = 'notifications' ORDER BY id DESC LIMIT 1");
    same('active', (string) $scalar("SELECT status FROM legal_holds WHERE id = {$httpHoldId}"), 'The hold is active');
    $dispositionsBefore = $count('retention_dispositions');
    same(302, $admin->post('/records/retention/policies/' . $httpPolicyId . '/dispositions', ['_csrf_token' => $formToken])['status'], 'A disposal under an active hold is refused');
    same($dispositionsBefore, $count('retention_dispositions'), 'The refused disposal was not prepared');
    same(302, $admin->post('/records/retention/holds/' . $httpHoldId . '/release', [
        '_csrf_token' => $formToken,
        'reason' => 'HTTP suite dispute resolved.',
    ])['status'], 'POST /records/retention/holds/{id}/release releases the hold');
    same('released', (string) $scalar("SELECT status FROM legal_holds WHERE id = {$httpHoldId}"), 'The hold is released');

    $retentionUser = (int) $scalar('SELECT id FROM users ORDER BY id LIMIT 1');
    $pdo->prepare(
        'INSERT INTO notifications (user_id, title_en, title_ar, body_en, body_ar, created_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$retentionUser, 'HTTP retention row', 'سجل احتفاظ', 'Synthetic', 'تجريبي', date('Y-m-d H:i:s', strtotime('-400 days'))]);
    $retentionCutoff = date('Y-m-d', strtotime('-12 months'));
    $retentionEligible = (int) $scalar('SELECT COUNT(*) FROM notifications WHERE created_at < ' . $pdo->quote($retentionCutoff));
    ok($retentionEligible >= 1, 'An expired notification is eligible under the school policy');
    same(302, $admin->post('/records/retention/policies/' . $httpPolicyId . '/dispositions', ['_csrf_token' => $formToken])['status'], 'POST /records/retention/policies/{id}/dispositions prepares a disposal');
    $httpDispositionId = (int) $scalar("SELECT id FROM retention_dispositions WHERE policy_id = {$httpPolicyId} ORDER BY id DESC LIMIT 1");
    same('pending', (string) $scalar("SELECT status FROM retention_dispositions WHERE id = {$httpDispositionId}"), 'The disposal is pending, not executed');
    same($retentionCutoff, (string) $scalar("SELECT cutoff_date FROM retention_dispositions WHERE id = {$httpDispositionId}"), 'The cutoff comes from the school period');
    same((string) $retentionEligible, (string) $scalar("SELECT eligible_count FROM retention_dispositions WHERE id = {$httpDispositionId}"), 'The eligible count is measured');
    same(302, $admin->post('/records/dispositions/' . $httpDispositionId . '/approve', ['_csrf_token' => $formToken])['status'], 'The preparing officer cannot approve their own disposal');
    same('pending', (string) $scalar("SELECT status FROM retention_dispositions WHERE id = {$httpDispositionId}"), 'The self-approval left the disposal pending');
    same(302, $approver->post('/records/dispositions/' . $httpDispositionId . '/approve', [
        '_csrf_token' => $approverToken,
        'note' => 'HTTP suite reviewed the cutoff and count.',
    ])['status'], 'A separate officer approves the disposal');
    same('completed', (string) $scalar("SELECT status FROM retention_dispositions WHERE id = {$httpDispositionId}"), 'The disposal is completed');
    same((string) $retentionEligible, (string) $scalar("SELECT disposed_count FROM retention_dispositions WHERE id = {$httpDispositionId}"), 'The disposed count is recorded');
    same('0', (string) $scalar('SELECT COUNT(*) FROM notifications WHERE created_at < ' . $pdo->quote($retentionCutoff)), 'Every expired row was removed');

    // Data ownership and the field-level dictionary.
    same(200, $admin->get('/data-governance')['status'], 'GET /data-governance renders');
    $dataOwner = (int) $scalar('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1');
    $domainsBefore = $count('data_domains');
    same(302, $admin->post('/data-governance/domains', [
        '_csrf_token' => $formToken,
        'code' => '9bad-code',
        'name_en' => 'Student records',
        'name_ar' => 'سجلات الطلاب',
        'purpose' => 'Everything the school holds about a learner.',
        'owner_user_id' => (string) $dataOwner,
        'sensitivity' => 'confidential',
    ])['status'], 'A domain code that does not start with a letter is refused');
    same($domainsBefore, $count('data_domains'), 'The refused code created no domain');
    same(302, $admin->post('/data-governance/domains', [
        '_csrf_token' => $formToken,
        'code' => 'student_records',
        'name_en' => 'Student records',
        'name_ar' => 'سجلات الطلاب',
        'purpose' => 'Everything the school holds about a learner.',
        'owner_user_id' => (string) $dataOwner,
        'sensitivity' => 'secret',
    ])['status'], 'An unknown sensitivity class is refused');
    same($domainsBefore, $count('data_domains'), 'The refused sensitivity created no domain');
    same(302, $admin->post('/data-governance/domains', [
        '_csrf_token' => $formToken,
        'code' => 'student_records',
        'name_en' => 'Student records',
        'name_ar' => 'سجلات الطلاب',
        'purpose' => 'Everything the school holds about a learner and family.',
        'owner_user_id' => (string) $dataOwner,
        'sensitivity' => 'restricted',
    ])['status'], 'POST /data-governance/domains records a domain');
    $httpDomainId = (int) $scalar("SELECT id FROM data_domains WHERE code = 'student_records' ORDER BY id DESC LIMIT 1");
    same('active', (string) $scalar("SELECT status FROM data_domains WHERE id = {$httpDomainId}"), 'The domain is active');
    same((string) $dataOwner, (string) $scalar("SELECT owner_user_id FROM data_domains WHERE id = {$httpDomainId}"), 'The school-named owner is stored');
    same(302, $admin->post('/data-governance/domains', [
        '_csrf_token' => $formToken,
        'code' => 'student_records',
        'name_en' => 'Duplicate records',
        'name_ar' => 'سجلات مكررة',
        'purpose' => 'A duplicate that must be refused.',
        'owner_user_id' => (string) $dataOwner,
        'sensitivity' => 'internal',
    ])['status'], 'A duplicate domain code is refused');
    same($domainsBefore + 1, $count('data_domains'), 'The duplicate created no domain');

    $fieldsBefore = $count('data_dictionary_fields');
    same(302, $admin->post('/data-governance/fields', [
        '_csrf_token' => $formToken,
        'domain_id' => (string) $httpDomainId,
        'table_name' => 'students',
        'column_name' => 'no_such_column',
        'meaning_en' => 'A meaning that is long enough.',
        'meaning_ar' => 'معنى طويل بما يكفي للاختبار.',
        'sensitivity' => 'confidential',
    ])['status'], 'A column that does not exist is refused');
    same($fieldsBefore, $count('data_dictionary_fields'), 'The unknown column created no dictionary row');
    same(302, $admin->post('/data-governance/fields', [
        '_csrf_token' => $formToken,
        'domain_id' => (string) $httpDomainId,
        'table_name' => 'students',
        'column_name' => 'full_name',
        'meaning_en' => 'No',
        'meaning_ar' => 'قصير',
        'sensitivity' => 'confidential',
    ])['status'], 'A field without a bilingual meaning is refused');
    same($fieldsBefore, $count('data_dictionary_fields'), 'The meaningless field created no row');
    same(302, $admin->post('/data-governance/fields', [
        '_csrf_token' => $formToken,
        'domain_id' => (string) $httpDomainId,
        'table_name' => 'students',
        'column_name' => 'full_name',
        'meaning_en' => 'The learner full name on official records.',
        'meaning_ar' => 'الاسم الكامل للطالب في السجلات الرسمية.',
        'sensitivity' => 'confidential',
    ])['status'], 'POST /data-governance/fields documents a real column');
    $httpFieldId = (int) $scalar("SELECT id FROM data_dictionary_fields WHERE table_name = 'students' AND column_name = 'full_name' ORDER BY id DESC LIMIT 1");
    ok($httpFieldId > 0, 'The documented field is stored');
    same('confidential', (string) $scalar("SELECT sensitivity FROM data_dictionary_fields WHERE id = {$httpFieldId}"), 'The field sensitivity is stored');
    same(302, $admin->post('/data-governance/fields', [
        '_csrf_token' => $formToken,
        'domain_id' => (string) $httpDomainId,
        'table_name' => 'students',
        'column_name' => 'full_name',
        'meaning_en' => 'Another meaning for the same column.',
        'meaning_ar' => 'معنى آخر لنفس العمود هنا.',
        'sensitivity' => 'internal',
    ])['status'], 'The same column cannot be documented twice');
    same($fieldsBefore + 1, $count('data_dictionary_fields'), 'The duplicate field created no row');
    same(302, $admin->post('/data-governance/fields/' . $httpFieldId, [
        '_csrf_token' => $formToken,
        'meaning_en' => 'The learner name used across the school.',
        'meaning_ar' => 'اسم الطالب المستخدم في المدرسة.',
        'sensitivity' => 'restricted',
        'owner_user_id' => (string) $dataOwner,
        'notes' => 'HTTP suite review.',
    ])['status'], 'POST /data-governance/fields/{id} updates a documented field');
    same('restricted', (string) $scalar("SELECT sensitivity FROM data_dictionary_fields WHERE id = {$httpFieldId}"), 'The updated sensitivity is stored');
    same((string) $dataOwner, (string) $scalar("SELECT owner_user_id FROM data_dictionary_fields WHERE id = {$httpFieldId}"), 'The field owner is stored');

    same(302, $admin->post('/data-governance/domains/' . $httpDomainId . '/retire', [
        '_csrf_token' => $formToken,
        'reason' => 'The records office took over this domain.',
    ])['status'], 'POST /data-governance/domains/{id}/retire retires the domain');
    same('retired', (string) $scalar("SELECT status FROM data_domains WHERE id = {$httpDomainId}"), 'The domain is retired');
    same($fieldsBefore + 1, $count('data_dictionary_fields'), 'Retiring a domain leaves its documented fields untouched');
    same(302, $admin->post('/data-governance/fields', [
        '_csrf_token' => $formToken,
        'domain_id' => (string) $httpDomainId,
        'table_name' => 'students',
        'column_name' => 'date_of_birth',
        'meaning_en' => 'The learner date of birth for age checks.',
        'meaning_ar' => 'تاريخ ميلاد الطالب لفحص العمر.',
        'sensitivity' => 'restricted',
    ])['status'], 'A retired domain cannot receive a new field');
    same($fieldsBefore + 1, $count('data_dictionary_fields'), 'The refused field created no row');

    // Help and feedback channel.
    same(200, $admin->get('/help')['status'], 'GET /help renders');
    $feedbackBefore = $count('feedback_entries');
    same(302, $admin->post('/help/feedback', [
        '_csrf_token' => $formToken,
        'category' => 'complaint',
        'subject' => 'A valid subject line',
        'message' => 'A message long enough to be accepted by the help form.',
    ])['status'], 'An unknown feedback type is refused');
    same($feedbackBefore, $count('feedback_entries'), 'The refused type created no row');
    same(302, $admin->post('/help/feedback', [
        '_csrf_token' => $formToken,
        'category' => 'bug',
        'subject' => 'A valid subject line',
        'message' => 'Too short',
    ])['status'], 'A too-short feedback message is refused');
    same($feedbackBefore, $count('feedback_entries'), 'The short message created no row');
    same(302, $admin->post('/help/feedback', [
        '_csrf_token' => $formToken,
        'category' => 'bug',
        'subject' => 'HTTP invoice total mismatch',
        'message' => 'The HTTP suite submits a real problem report with enough detail.',
        'page_path' => '/finance/invoices/1',
    ])['status'], 'POST /help/feedback submits feedback');
    $httpFeedbackId = (int) $scalar("SELECT id FROM feedback_entries WHERE subject = 'HTTP invoice total mismatch' ORDER BY id DESC LIMIT 1");
    ok($httpFeedbackId > 0, 'The feedback entry is stored');
    same('new', (string) $scalar("SELECT status FROM feedback_entries WHERE id = {$httpFeedbackId}"), 'The new feedback is in the new state');
    same('/finance/invoices/1', (string) $scalar("SELECT page_path FROM feedback_entries WHERE id = {$httpFeedbackId}"), 'The page context is stored');
    same(200, $admin->get('/help/feedback')['status'], 'GET /help/feedback renders for a help manager');
    same(302, $admin->post('/help/feedback/' . $httpFeedbackId . '/review', [
        '_csrf_token' => $formToken,
        'note' => 'HTTP suite reproduced the report.',
    ])['status'], 'POST /help/feedback/{id}/review reviews the entry');
    same('reviewed', (string) $scalar("SELECT status FROM feedback_entries WHERE id = {$httpFeedbackId}"), 'The entry is reviewed');
    same(302, $admin->post('/help/feedback/' . $httpFeedbackId . '/close', [
        '_csrf_token' => $formToken,
        'note' => '',
    ])['status'], 'Closing without a written response is refused');
    same('reviewed', (string) $scalar("SELECT status FROM feedback_entries WHERE id = {$httpFeedbackId}"), 'The refused closure left the entry reviewed');
    same(302, $admin->post('/help/feedback/' . $httpFeedbackId . '/close', [
        '_csrf_token' => $formToken,
        'note' => 'The HTTP suite corrected the total and confirmed the fix.',
    ])['status'], 'POST /help/feedback/{id}/close closes the entry with a response');
    same('closed', (string) $scalar("SELECT status FROM feedback_entries WHERE id = {$httpFeedbackId}"), 'The entry is closed');
    same('The HTTP suite corrected the total and confirmed the fix.', (string) $scalar("SELECT response_note FROM feedback_entries WHERE id = {$httpFeedbackId}"), 'The written response is stored');

    // Transport: route + assignment
    $before = $count('transport_routes');
    same(302, $admin->post('/transport', ['route_name' => 'HTTP Route', 'vehicle_number' => 'V-HTTP', 'driver_name' => 'HTTP Driver', 'driver_phone' => '0100000000', 'capacity' => '2', 'fee_amount' => '100', '_csrf_token' => $formToken])['status'], 'POST /transport redirects');
    same($before + 1, $count('transport_routes'), 'POST /transport persisted one route');
    $routeId = (int) $scalar("SELECT id FROM transport_routes WHERE route_name = 'HTTP Route' LIMIT 1");
    same(302, $admin->post('/transport', ['route_name' => '', 'vehicle_number' => '', 'driver_name' => '', 'driver_phone' => '', '_csrf_token' => $formToken])['status'], 'Invalid route is rejected');
    same($before + 1, $count('transport_routes'), 'Rejected route created no row');
    same(302, $admin->post('/transport/' . $routeId . '/assign', ['student_id' => (string) $studentId, 'pickup_point' => 'Stop A', 'dropoff_point' => 'Stop B', '_csrf_token' => $formToken])['status'], 'Transport assignment redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM student_transport WHERE route_id = {$routeId} AND student_id = {$studentId}"), 'Transport assignment persisted');

    // Transport stops (REQ-12.5): ordered, reusable, and never silently dropped.
    same(302, $admin->post('/transport/' . $routeId . '/stops', [
        'name' => 'HTTP Stop One', 'sequence_no' => '1', 'pickup_time' => '07:15', 'dropoff_time' => '14:30',
        'fee_amount' => '', '_csrf_token' => $formToken,
    ])['status'], 'POST a transport stop redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM transport_stops WHERE route_id = {$routeId} AND name = 'HTTP Stop One'"), 'The stop is stored');
    same('1', $scalar("SELECT sequence_no FROM transport_stops WHERE route_id = {$routeId} AND name = 'HTTP Stop One'"), 'The stop keeps its boarding order');
    same('07:15:00', $scalar("SELECT pickup_time FROM transport_stops WHERE route_id = {$routeId} AND name = 'HTTP Stop One'"), 'The stop keeps a real pickup time');
    $stopId = (int) $scalar("SELECT id FROM transport_stops WHERE route_id = {$routeId} AND name = 'HTTP Stop One' LIMIT 1");

    same(302, $admin->post('/transport/' . $routeId . '/stops', [
        'name' => 'HTTP Stop Two', 'sequence_no' => '2', '_csrf_token' => $formToken,
    ])['status'], 'A second stop is added');
    same(302, $admin->post('/transport/' . $routeId . '/stops', [
        'name' => 'HTTP Stop One', 'sequence_no' => '3', '_csrf_token' => $formToken,
    ])['status'], 'A duplicate stop name is rejected');
    same(2, (int) $scalar("SELECT COUNT(*) FROM transport_stops WHERE route_id = {$routeId}"), 'The duplicate created no row');
    $stopTwo = (int) $scalar("SELECT id FROM transport_stops WHERE route_id = {$routeId} AND name = 'HTTP Stop Two' LIMIT 1");

    same(302, $admin->post('/transport/' . $routeId . '/assign', [
        'student_id' => (string) $studentId, 'stop_id' => (string) $stopId,
        'pickup_point' => '', 'dropoff_point' => '', '_csrf_token' => $formToken,
    ])['status'], 'A learner is assigned at a stop');
    same((string) $stopId, $scalar("SELECT stop_id FROM student_transport WHERE route_id = {$routeId} AND student_id = {$studentId}"), 'The assignment records the stop');
    same('HTTP Stop One', $scalar("SELECT pickup_point FROM student_transport WHERE route_id = {$routeId} AND student_id = {$studentId}"), 'The pickup point defaults to the stop name');

    $passengerPage = $admin->get('/transport/' . $routeId);
    same(200, $passengerPage['status'], 'The route page renders');
    ok(str_contains($passengerPage['body'], 'HTTP Stop One'), 'The route page shows the boarding stop');
    ok(str_contains($passengerPage['body'], 'Route stops, in boarding order'), 'The route page shows the ordered stop panel');

    same(302, $admin->post('/transport/stops/' . $stopId . '/deactivate', ['_csrf_token' => $formToken])['status'], 'Withdrawing a stop redirects');
    same('1', $scalar("SELECT is_active FROM transport_stops WHERE id = {$stopId}"), 'A stop with a passenger is not withdrawn');

    same(302, $admin->post('/transport/' . $routeId . '/stops/reorder', [
        'sequence' => [(string) $stopId => '2', (string) $stopTwo => '1'],
        '_csrf_token' => $formToken,
    ])['status'], 'Reordering stops redirects');
    same('1', $scalar("SELECT sequence_no FROM transport_stops WHERE id = {$stopTwo}"), 'The reordered stop takes the requested order');
    same('2', $scalar("SELECT sequence_no FROM transport_stops WHERE id = {$stopId}"), 'The other stop follows');

    same(302, $admin->post('/transport/' . $routeId . '/assign', [
        'student_id' => (string) $studentId, 'stop_id' => (string) $stopTwo,
        'pickup_point' => '', 'dropoff_point' => '', '_csrf_token' => $formToken,
    ])['status'], 'The learner is moved to the other stop');
    same(302, $admin->post('/transport/stops/' . $stopId . '/deactivate', ['_csrf_token' => $formToken])['status'], 'A free stop can be withdrawn');
    same('0', $scalar("SELECT is_active FROM transport_stops WHERE id = {$stopId}"), 'The withdrawn stop is inactive');
    same(302, $admin->post('/transport/stops/' . $stopId . '/reactivate', ['_csrf_token' => $formToken])['status'], 'A withdrawn stop can be restored');
    same('1', $scalar("SELECT is_active FROM transport_stops WHERE id = {$stopId}"), 'The restored stop is active again');

    // Library: book + borrow + exhausted stock + return + double return
    $before = $count('library_books');
    same(302, $admin->post('/library', ['isbn' => '', 'title' => 'HTTP Book', 'author' => 'HTTP Author', 'category' => 'General', 'total_copies' => '1', 'shelf_location' => 'A1', '_csrf_token' => $formToken])['status'], 'POST /library redirects');
    same($before + 1, $count('library_books'), 'POST /library persisted one book');
    $bookId = (int) $scalar("SELECT id FROM library_books WHERE title = 'HTTP Book' LIMIT 1");
    same('1', $scalar("SELECT available_copies FROM library_books WHERE id = {$bookId}"), 'New book starts with its full stock');
    same(302, $admin->post('/library', ['title' => '', 'author' => '', '_csrf_token' => $formToken])['status'], 'Book without title/author is rejected');
    same($before + 1, $count('library_books'), 'Rejected book created no row');

    $borrowsBefore = $count('library_borrows');
    same(302, $admin->post('/library/borrow', ['book_id' => (string) $bookId, 'borrower_type' => 'student', 'student_id' => (string) $studentId, 'due_date' => '2026-12-31', '_csrf_token' => $formToken])['status'], 'Borrow redirects');
    same($borrowsBefore + 1, $count('library_borrows'), 'Borrow persisted one loan');
    same('0', $scalar("SELECT available_copies FROM library_books WHERE id = {$bookId}"), 'Borrow decremented availability');
    $borrowId = (int) $scalar("SELECT id FROM library_borrows WHERE book_id = {$bookId} ORDER BY id DESC LIMIT 1");
    same(302, $admin->post('/library/borrow', ['book_id' => (string) $bookId, 'borrower_type' => 'student', 'student_id' => (string) $studentId, '_csrf_token' => $formToken])['status'], 'Borrowing an exhausted title is refused without a server error');
    same($borrowsBefore + 1, $count('library_borrows'), 'Refused borrow stored no loan');
    same(302, $admin->post('/library/borrows/' . $borrowId . '/return', ['_csrf_token' => $formToken])['status'], 'Return redirects');
    same('1', $scalar("SELECT available_copies FROM library_books WHERE id = {$bookId}"), 'Return restored availability');
    $admin->post('/library/borrows/' . $borrowId . '/return', ['_csrf_token' => $formToken]);
    same('1', $scalar("SELECT available_copies FROM library_books WHERE id = {$bookId}"), 'Double return did not inflate stock');

    // HR: leave request + decision + department
    $before = $count('staff_leaves');
    same(302, $admin->post('/hr/leaves', ['teacher_id' => (string) $teacherId, 'leave_type' => 'annual', 'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'reason' => 'HTTP leave', '_csrf_token' => $formToken])['status'], 'POST /hr/leaves redirects');
    same($before + 1, $count('staff_leaves'), 'POST /hr/leaves persisted one request');
    $leaveId = (int) $scalar("SELECT id FROM staff_leaves WHERE reason = 'HTTP leave' LIMIT 1");
    same(302, $admin->post('/hr/leaves', ['teacher_id' => (string) $teacherId, 'start_date' => '', 'end_date' => '', 'reason' => '', '_csrf_token' => $formToken])['status'], 'Leave without dates/reason is rejected');
    same($before + 1, $count('staff_leaves'), 'Rejected leave created no row');
    same(2.0, (float) $scalar('SELECT days_count FROM staff_leaves WHERE id = ' . $leaveId), 'A leave snapshots its inclusive day count');
    // REQ-K.2 -- no entitlement is invented, so the first approval is refused.
    same(302, $admin->post('/hr/leaves/' . $leaveId . '/action', ['status' => 'approved', 'action_notes' => 'ok', '_csrf_token' => $formToken])['status'], 'Leave decision redirects');
    same('pending', $scalar("SELECT status FROM staff_leaves WHERE id = {$leaveId}"), 'Approval without an entitlement is refused');
    same(302, $admin->post('/hr/entitlements', ['teacher_id' => (string) $teacherId, 'leave_type' => 'annual', 'entitled_days' => '5', '_csrf_token' => $formToken])['status'], 'POST /hr/entitlements redirects');
    same('5.00', number_format((float) $scalar("SELECT entitled_days FROM staff_leave_entitlements WHERE teacher_id = {$teacherId} AND leave_type = 'annual'"), 2, '.', ''), 'The school entitlement is stored');
    same(302, $admin->post('/hr/leaves/' . $leaveId . '/action', ['status' => 'approved', 'action_notes' => 'ok', '_csrf_token' => $formToken])['status'], 'Leave approval redirects');
    same('approved', $scalar("SELECT status FROM staff_leaves WHERE id = {$leaveId}"), 'Leave decision persisted');
    same('2.00', number_format((float) $scalar("SELECT COALESCE(SUM(days_count),0) FROM staff_leaves WHERE teacher_id = {$teacherId} AND leave_type = 'annual' AND status = 'approved'"), 2, '.', ''), 'The approved leave draws the balance');
    $admin->post('/hr/leaves/' . $leaveId . '/action', ['status' => 'rejected', '_csrf_token' => $formToken]);
    same('approved', $scalar("SELECT status FROM staff_leaves WHERE id = {$leaveId}"), 'A decided leave cannot be re-decided');
    $departmentsBefore = $count('staff_departments');
    same(302, $admin->post('/hr/departments', ['code' => 'HTTPD', 'name_en' => 'HTTP Dept', 'name_ar' => 'قسم اختبار', '_csrf_token' => $formToken])['status'], 'POST /hr/departments redirects');
    same($departmentsBefore + 1, $count('staff_departments'), 'POST /hr/departments persisted one department');

    // Users: provisioned only from an authoritative person record, with a
    // one-time activation code instead of an administrator-chosen password.
    $before = $count('users');
    $provision = $admin->post('/users', [
        'person' => 'teacher:' . $teacherId,
        'role_code' => 'teacher',
        'username' => 'http_created',
        'email' => 'http.created@example.com',
        '_csrf_token' => $formToken,
    ]);
    same(200, $provision['status'], 'Provisioning a person renders the one-time code');
    ok(strpos($provision['body'], 'NZA-') !== false, 'The activation code is shown exactly once');
    same($before + 1, $count('users'), 'POST /users persisted one pending account');
    same('1', $scalar("SELECT activated_at IS NULL FROM users WHERE username = 'http_created'"), 'A provisioned account starts pending');
    same(1, (int) $scalar("SELECT COUNT(*) FROM person_account_links WHERE person_type = 'teacher' AND person_id = {$teacherId} AND unlinked_at IS NULL"), 'Provisioning creates the explicit identity link');

    same(302, $admin->post('/users', [
        'person' => 'teacher:' . $teacherId,
        'role_code' => 'teacher',
        'username' => 'http_second',
        '_csrf_token' => $formToken,
    ])['status'], 'The same person cannot be provisioned twice');
    same($before + 1, $count('users'), 'Duplicate person created no row');

    same(302, $admin->post('/users', [
        'person' => 'student:' . $studentId,
        'role_code' => 'student',
        'username' => 'http_created',
        '_csrf_token' => $formToken,
    ])['status'], 'A duplicate username is rejected');
    same($before + 1, $count('users'), 'Duplicate username created no row');

    same(302, $admin->post('/users', [
        'person' => 'teacher:999999',
        'role_code' => 'teacher',
        'username' => 'http_missing',
        '_csrf_token' => $formToken,
    ])['status'], 'A missing person record is rejected');
    same($before + 1, $count('users'), 'Missing person created no row');

    same(302, $admin->post('/users', [
        'person' => 'student:' . $studentId,
        'role_code' => 'teacher',
        'username' => 'http_wrong_role',
        '_csrf_token' => $formToken,
    ])['status'], 'A role that does not match the person is rejected');
    same($before + 1, $count('users'), 'Role/person mismatch created no row');

    same(302, $admin->post('/users', [
        'person' => '',
        'role_code' => 'staff',
        'username' => 'http_no_person',
        '_csrf_token' => $formToken,
    ])['status'], 'An account without a person record is rejected');
    same($before + 1, $count('users'), 'No person record created no row');

    ok(!str_contains($admin->get('/users')['body'], 'name="password"'), 'The account form has no password field an administrator could fill');

    // End-to-end activation: the one-time code shown once to the administrator
    // is redeemed by the account holder, who chooses the password. No e-mail is
    // involved, so this is also the offline hand-over path.
    preg_match('/(NZA(?:-[0-9A-HJKMNP-TV-Z]{4}){5})/', $provision['body'], $codeMatch);
    $activationCode = $codeMatch[1] ?? '';
    ok($activationCode !== '', 'The provisioning page shows the full one-time code once');

    $activate = new Browser($base, 'activate');
    $activatePage = $activate->get('/activate');
    same(200, $activatePage['status'], 'GET /activate renders for an anonymous visitor');
    $activateToken = $activate->csrf($activatePage['body']);
    ok($activateToken !== null, 'The activation form carries a CSRF token');

    $codeStep = $activate->post('/activate', ['code' => $activationCode, '_csrf_token' => (string) $activateToken]);
    same(200, $codeStep['status'], 'A valid activation code advances to the password step');
    ok(str_contains($codeStep['body'], 'http_created'), 'The password step names the account being activated');
    ok(!str_contains($codeStep['body'], 'activation_pending_code'), 'The raw code is never echoed back into the page');

    $chosen = 'Quiet-Harbor-7788!';
    $completed = $activate->post('/activate/password', [
        'password' => $chosen,
        'password_confirm' => $chosen,
        '_csrf_token' => (string) $activate->csrf($codeStep['body']),
    ]);
    same(200, $completed['status'], 'Choosing a password completes activation');
    ok(!str_contains($completed['body'], 'alert-danger'), 'No error is shown after a valid activation');
    same('0', $scalar("SELECT activated_at IS NULL FROM users WHERE username = 'http_created'"), 'The account is activated in the database');
    ok(password_verify($chosen, $scalar("SELECT password_hash FROM users WHERE username = 'http_created'")), 'The stored hash matches the password the person chose');
    same('0', $scalar("SELECT must_change_password FROM users WHERE username = 'http_created'"), 'The account is not forced to change the password it just chose');

    $replay = new Browser($base, 'activate-replay');
    $replayPage = $replay->get('/activate');
    $replayStep = $replay->post('/activate', ['code' => $activationCode, '_csrf_token' => (string) $replay->csrf($replayPage['body'])]);
    same(200, $replayStep['status'], 'A used code returns to the code step');
    ok(str_contains($replayStep['body'], 'name="code"') && !str_contains($replayStep['body'], 'name="password_confirm"'), 'A spent code cannot reach the password step again');

    $activatedLogin = new Browser($base, 'activated-login');
    $activatedForm = $activatedLogin->get('/login');
    $activatedSignIn = $activatedLogin->post('/login', [
        'username' => 'http_created',
        'password' => $chosen,
        '_csrf_token' => (string) $activatedLogin->csrf($activatedForm['body']),
    ]);
    same(302, $activatedSignIn['status'], 'The person can sign in with the password they chose');
    same(200, $activatedLogin->get('/dashboard')['status'], 'The activated account reaches the dashboard');

    // Render the conditional unread-notification action. This path previously
    // referenced CsrfMiddleware before importing it and only crashed when an
    // unread row actually existed.
    $httpAdminId = (int) $scalar("SELECT id FROM users WHERE username = 'http_admin' LIMIT 1");
    $unreadBefore = (int) $scalar("SELECT COUNT(*) FROM notifications WHERE user_id = {$httpAdminId} AND is_read = 0");
    $insertNotification = $pdo->prepare(
        'INSERT INTO notifications (user_id, category, priority, title_en, title_ar, body_en, body_ar, link, is_read)
         VALUES (:user, :category, :priority, :title_en, :title_ar, :body_en, :body_ar, :link, 0)'
    );
    $insertNotification->execute([
        'user' => $httpAdminId,
        'category' => 'system',
        'priority' => 'normal',
        'title_en' => 'HTTP unread notification',
        'title_ar' => 'إشعار اختبار غير مقروء',
        'body_en' => 'Browser pipeline notification',
        'body_ar' => 'إشعار لاختبار مسار المتصفح',
        'link' => '/notifications',
    ]);
    same($unreadBefore + 1, (int) $scalar("SELECT COUNT(*) FROM notifications WHERE user_id = {$httpAdminId} AND is_read = 0"), 'Unread notification is stored for the signed-in administrator');
    $notificationPage = $admin->get('/notifications');
    same(200, $notificationPage['status'], 'Notifications renders with an unread item');
    ok(strpos($notificationPage['body'], 'HTTP unread notification') !== false, 'Unread notification appears in the inbox');
    ok(strpos($notificationPage['body'], '/notifications/read-all') !== false, 'Unread notifications render the protected mark-all action');

    // Per-user notification preferences: the screen renders, an unchecked
    // switch is stored as an explicit "off", and system notices are never
    // offered as something a person can silence.
    $prefsPage = $admin->get('/notifications/preferences');
    same(200, $prefsPage['status'], 'Notification preferences render');
    ok(strpos($prefsPage['body'], 'prefs[academic]') !== false, 'Preferences offer an academic switch');
    ok(strpos($prefsPage['body'], 'prefs[welfare]') !== false, 'Preferences offer a welfare switch');
    ok(strpos($prefsPage['body'], 'prefs[system]') === false, 'System notices are not offered as a switch');
    $prefsToken = (string) $admin->csrf($prefsPage['body']);
    same(302, $admin->post('/notifications/preferences', [
        '_csrf_token' => $prefsToken,
        'prefs' => ['welfare' => '1'],
    ])['status'], 'Saving notification preferences redirects');
    same(0, (int) $scalar("SELECT is_enabled FROM notification_preferences WHERE user_id = {$httpAdminId} AND category = 'academic'"), 'The unchecked academic switch is stored as off');
    same(1, (int) $scalar("SELECT is_enabled FROM notification_preferences WHERE user_id = {$httpAdminId} AND category = 'welfare'"), 'The checked welfare switch is stored as on');
    same(2, (int) $scalar("SELECT COUNT(*) FROM notification_preferences WHERE user_id = {$httpAdminId}"), 'One preference row per controllable category, no system row');
    same(419, $anon->post('/notifications/preferences', [])['status'], 'Notification preferences reject an anonymous write');
    same(302, $admin->post('/notifications/preferences', [
        '_csrf_token' => $prefsToken,
        'prefs' => ['academic' => '1', 'welfare' => '1'],
    ])['status'], 'Re-enabling academic redirects');
    same(1, (int) $scalar("SELECT is_enabled FROM notification_preferences WHERE user_id = {$httpAdminId} AND category = 'academic'"), 'The academic switch is restored');

    // Academic years last: creating one must not disturb anything above that
    // depends on the active year.
    $before = $count('academic_years');
    same(302, $admin->post('/academic-years', ['label' => '2099/2100', 'start_date' => '2099-09-01', 'end_date' => '2100-06-30', '_csrf_token' => $formToken])['status'], 'POST /academic-years redirects');
    same($before + 1, $count('academic_years'), 'POST /academic-years persisted one year');
    same(200, $admin->post('/academic-years', ['label' => '', 'start_date' => 'not-a-date', 'end_date' => '', '_csrf_token' => $formToken])['status'], 'Invalid academic year re-renders the form');
    same($before + 1, $count('academic_years'), 'Invalid academic year created no row');

    // Students: the ordinary create/edit path (the conversion path above
    // already produced one student, so this exercises the form itself).
    $before = $count('students');
    same(302, $admin->post('/students', [
        'full_name' => 'HTTP Direct Student', 'gender' => 'f', 'date_of_birth' => '2014-05-10',
        'religion' => 'muslim', 'phone' => '0101111111', 'guardian_phone' => '0101111112',
        'address' => 'HTTP Address', 'notes' => '', 'grade_id' => (string) $gradeId,
        'class_id' => (string) $classId, '_csrf_token' => $formToken,
    ])['status'], 'POST /students redirects');
    same($before + 1, $count('students'), 'POST /students persisted one student');
    $directStudentId = (int) $scalar("SELECT id FROM students WHERE full_name = 'HTTP Direct Student' LIMIT 1");
    ok($directStudentId > 0, 'Created student is retrievable');

    // REQ-6.4: the same name and a second identifier is refused until the
    // officer acknowledges the match, and a name alone is never evidence.
    $duplicatePayload = [
        'full_name' => 'HTTP Duplicate Learner', 'gender' => 'm', 'date_of_birth' => '2013-02-03',
        'religion' => 'muslim', 'phone' => '0102222222', 'guardian_phone' => '0102222223',
        'address' => 'HTTP Address', 'notes' => '', 'grade_id' => (string) $gradeId,
        'class_id' => (string) $classId, '_csrf_token' => $formToken,
    ];
    same(302, $admin->post('/students', $duplicatePayload)['status'], 'A first learner with that identity is created');
    $afterFirstDuplicateAttempt = $count('students');
    $refused = $admin->post('/students', $duplicatePayload);
    same(200, $refused['status'], 'A duplicate learner re-renders the form instead of redirecting');
    same($afterFirstDuplicateAttempt, $count('students'), 'A refused duplicate created no student row');
    ok(str_contains($refused['body'], 'HTTP Duplicate Learner'), 'The refusal names the matching existing record');
    same(302, $admin->post('/students', $duplicatePayload + ['duplicate_ack' => '1'])['status'],
        'An acknowledged duplicate is accepted');
    same($afterFirstDuplicateAttempt + 1, $count('students'), 'The acknowledged duplicate created exactly one row');
    $nameOnly = $duplicatePayload;
    $nameOnly['date_of_birth'] = '2013-02-04';
    same(302, $admin->post('/students', $nameOnly)['status'], 'The same name with another birth date is not treated as a duplicate');
    $beforeInvalidStudent = $count('students');
    same(200, $admin->post('/students', [
        'full_name' => '', 'gender' => 'x', 'date_of_birth' => '', 'religion' => '',
        'grade_id' => (string) $gradeId, '_csrf_token' => $formToken,
    ])['status'], 'Invalid student re-renders the form');
    same($beforeInvalidStudent, $count('students'), 'Invalid student created no row');
    same(302, $admin->post('/students/' . $directStudentId, [
        'full_name' => 'HTTP Direct Student Edited', 'gender' => 'f', 'date_of_birth' => '2014-05-10',
        'religion' => 'muslim', 'phone' => '0101111111', 'guardian_phone' => '0101111112',
        'class_id' => (string) $classId, '_csrf_token' => $formToken,
    ])['status'], 'Edit student redirects');
    same('HTTP Direct Student Edited', $scalar("SELECT full_name FROM students WHERE id = {$directStudentId}"), 'Edit student persisted');
    ok(str_contains($admin->get('/students?religion=muslim')['body'], 'HTTP Direct Student Edited'), 'Student religion filter finds the matching student');
    ok(!str_contains($admin->get('/students?religion=christian')['body'], 'HTTP Direct Student Edited'), 'Student religion filter excludes other religions');

    // Stored and reflected content is data, never markup. A name that looks
    // like a script tag must be escaped everywhere it is printed, and a query
    // value must not be able to change the meaning of the SQL around it.
    $xssName = '<script>alert(1)</script> HTTP XSS';
    same(302, $admin->post('/students', [
        'full_name' => $xssName, 'gender' => 'm', 'date_of_birth' => '2014-06-11',
        'religion' => 'muslim', 'phone' => '0101111113', 'guardian_phone' => '0101111114',
        'address' => 'HTTP Address', 'notes' => '', 'grade_id' => (string) $gradeId,
        'class_id' => (string) $classId, '_csrf_token' => $formToken,
    ])['status'], 'A name containing markup is accepted as text');
    $xssStudentId = (int) $scalar("SELECT id FROM students WHERE full_name = " . $pdo->quote($xssName));
    ok($xssStudentId > 0, 'The markup-bearing name is stored as a literal string');
    $xssList = $admin->get('/students')['body'];
    ok(!str_contains($xssList, '<script>alert(1)</script>'), 'A stored name is not emitted as a script tag on the list');
    ok(str_contains($xssList, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'A stored name is HTML-escaped on the list');
    $xssProfile = $admin->get('/students/' . $xssStudentId)['body'];
    ok(!str_contains($xssProfile, '<script>alert(1)</script>'), 'A stored name is not emitted as a script tag on the profile');
    $xssSearch = $admin->get('/students?q=' . urlencode('"><script>alert(2)</script>'))['body'];
    ok(!str_contains($xssSearch, '<script>alert(2)</script>'), 'A search term is not reflected as executable markup');
    $quotingResponse = $admin->get('/students?q=' . urlencode("' OR '1'='1"));
    same(200, $quotingResponse['status'], 'A quoted search term still renders a normal page');
    $quoting = $quotingResponse['body'];
    ok(!str_contains($quoting, 'HTTP Direct Student Edited'), 'A quoted search term is matched as data, not as SQL syntax');
    ok(!preg_match('/\b(SQLSTATE|SQL syntax|PDOException)\b/', $quoting), 'A quoted search term produces no database error text');

    $attendanceSheet = $admin->get('/attendance?class_id=' . $classId);
    same(200, $attendanceSheet['status'], 'Populated attendance sheet renders');
    ok(strpos($attendanceSheet['body'], 'data-attendance-mark-all="present"') !== false, 'Attendance bulk controls render for a populated class');
    same(0, preg_match('/\b(Fatal error|Warning:|Notice:|Undefined variable|Undefined array key)\b/', $attendanceSheet['body']), 'Populated attendance sheet has no PHP diagnostics');

    // Exams (create + edit)
    $before = $count('exams');
    same(302, $admin->post('/exams', ['name_en' => 'HTTP Exam', 'name_ar' => 'امتحان اختبار', 'term' => '1', 'max_score' => '100', 'weight' => '100', '_csrf_token' => $formToken])['status'], 'POST /exams redirects');
    same($before + 1, $count('exams'), 'POST /exams persisted one exam');
    $examId = (int) $scalar("SELECT id FROM exams WHERE name_en = 'HTTP Exam' LIMIT 1");
    same(302, $admin->post('/exams', ['name_en' => '', 'name_ar' => '', 'term' => '1', 'max_score' => '100', 'weight' => '100', '_csrf_token' => $formToken])['status'], 'Exam without a name is rejected');
    same($before + 1, $count('exams'), 'Rejected exam created no row');
    same(302, $admin->post('/exams/' . $examId . '/update', ['name_en' => 'HTTP Exam Edited', 'name_ar' => 'امتحان اختبار', 'term' => '1', 'max_score' => '100', 'weight' => '100', '_csrf_token' => $formToken])['status'], 'Edit exam redirects');
    same('HTTP Exam Edited', $scalar("SELECT name_en FROM exams WHERE id = {$examId}"), 'Edit exam persisted');

    // Attendance sheet for the converted student
    $before = $count('attendance_records');
    same(302, $admin->post('/attendance', [
        'class_id' => (string) $classId, 'date' => '2026-11-02',
        'statuses' => [(string) $studentId => 'present'], 'notes' => [(string) $studentId => ''],
        '_csrf_token' => $formToken,
    ])['status'], 'POST /attendance redirects');
    same($before + 1, $count('attendance_records'), 'POST /attendance persisted one mark');
    same(302, $admin->post('/attendance', ['class_id' => '0', 'date' => '2026-11-02', '_csrf_token' => $formToken])['status'], 'Attendance without a class is rejected');
    same($before + 1, $count('attendance_records'), 'Rejected attendance created no row');

    // Teaching assignment
    $before = $count('teacher_assignments');
    same(302, $admin->post('/assignments', ['teacher_id' => (string) $teacherId, 'subject_id' => (string) $subjectId, 'class_id' => (string) $classId, 'weekly_periods' => '3', '_csrf_token' => $formToken])['status'], 'POST /assignments redirects');
    same($before + 1, $count('teacher_assignments'), 'POST /assignments persisted one assignment');
    same(200, $admin->post('/assignments', ['teacher_id' => '0', 'subject_id' => '0', 'class_id' => '0', 'weekly_periods' => '0', '_csrf_token' => $formToken])['status'], 'Invalid assignment re-renders the form');
    same($before + 1, $count('teacher_assignments'), 'Rejected assignment created no row');

    // --- Excel score import: template, validated preview, transactional commit
    // Placed after the assignment because the template is built from the
    // class's real subject assignments, not from invented sample rows.
    http_out();
    http_out('Excel score import');
    $template = $admin->get('/exams/' . $examId . '/scores/import/template?class_id=' . $classId);
    same(200, $template['status'], 'GET the real class score template');
    ok(str_starts_with($template['body'], 'PK'), 'The template is a real xlsx workbook');
    $templatePath = sys_get_temp_dir() . '/nizam-http-template.xlsx';
    file_put_contents($templatePath, $template['body']);
    $workbook = PhpOffice\PhpSpreadsheet\IOFactory::load($templatePath);
    $workbook->getSheet(0)->setCellValue('D2', 73.5);
    $filledPath = sys_get_temp_dir() . '/nizam-http-filled.xlsx';
    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($workbook))->save($filledPath);
    $prepared = (string) file_get_contents($filledPath);

    $importForm = $admin->get('/exams/' . $examId . '/scores/import?class_id=' . $classId);
    same(200, $importForm['status'], 'GET the score import form');
    same(302, $anon->get('/exams/' . $examId . '/scores/import?class_id=' . $classId)['status'], 'The import form requires authentication');

    $preview = $admin->upload('/exams/' . $examId . '/scores/import/preview', 'scores_file', 'scores.xlsx', $prepared, [
        'class_id' => (string) $classId, '_csrf_token' => $formToken,
    ]);
    same(200, $preview['status'], 'Uploading a workbook renders the validation preview');
    ok(str_contains($preview['body'], 'Ready to save: 1'), 'The real roster row is ready to save');
    preg_match('/name="token" value="([^"]+)"/', $preview['body'], $importTokenMatch);
    $importToken = $importTokenMatch[1] ?? '';
    ok($importToken !== '', 'The preview stages a commit token');
    same(0, (int) $scalar("SELECT COUNT(*) FROM exam_scores WHERE exam_id = {$examId}"), 'The preview writes no marks');

    $commit = $admin->post('/exams/' . $examId . '/scores/import/commit', [
        'token' => $importToken, '_csrf_token' => $formToken,
    ]);
    same(302, $commit['status'], 'Confirming the import redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM exam_scores WHERE exam_id = {$examId}"), 'The confirmed import writes exactly one mark');
    same('import', $scalar("SELECT source FROM exam_scores WHERE exam_id = {$examId} LIMIT 1"), 'The mark records its imported provenance');
    same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'exam.scores_imported' AND entity_id = {$examId}"), 'The import is recorded in the activity log');

    $pdo->exec("DELETE FROM exam_scores WHERE exam_id = {$examId}");
    $pdo->exec("DELETE FROM activity_logs WHERE action = 'exam.scores_imported' AND entity_id = {$examId}");
    @unlink($templatePath);
    @unlink($filledPath);

    // --- REQ-5.5: retakes are appended, never overwritten, and the rule decides
    http_out();
    http_out('Examination retakes');
    same(302, $admin->post('/exams/' . $examId . '/scores', [
        'class_id' => (string) $classId,
        'subject_id' => (string) $subjectId,
        'scores' => [(string) $studentId => ['subject_id' => (string) $subjectId, 'score' => '70', 'notes' => 'First sitting']],
        '_csrf_token' => $formToken,
    ])['status'], 'The score sheet saves the first sitting');
    same('70.00', number_format((float) $scalar("SELECT base_score FROM exam_scores WHERE exam_id = {$examId} AND student_id = {$studentId} AND subject_id = {$subjectId}"), 2, '.', ''), 'The first sitting is recorded');
    same(0, (int) $scalar("SELECT COUNT(*) FROM exam_attempts WHERE exam_id = {$examId}"), 'No retake exists after the first sitting');

    $retakePage = $admin->get('/exams/' . $examId . '/attempts?class_id=' . $classId . '&subject_id=' . $subjectId);
    same(200, $retakePage['status'], 'GET the retakes screen');
    ok(str_contains($retakePage['body'], 'First sitting'), 'The retakes screen explains the first sitting in English');
    same(302, $anon->get('/exams/' . $examId . '/attempts?class_id=' . $classId)['status'], 'The retakes screen requires authentication');

    same(302, $admin->post('/exams/' . $examId . '/attempts', [
        'class_id' => (string) $classId, 'subject_id' => (string) $subjectId,
        'student_id' => (string) $studentId, 'score' => '90', 'notes' => 'Retake',
        '_csrf_token' => $formToken,
    ])['status'], 'Recording a retake redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM exam_attempts WHERE exam_id = {$examId} AND student_id = {$studentId} AND subject_id = {$subjectId}"), 'The retake is stored as its own attempt');
    same('2', $scalar("SELECT attempt_number FROM exam_attempts WHERE exam_id = {$examId} AND student_id = {$studentId} AND subject_id = {$subjectId}"), 'The retake is attempt 2');
    same('70.00', number_format((float) $scalar("SELECT base_score FROM exam_scores WHERE exam_id = {$examId} AND student_id = {$studentId} AND subject_id = {$subjectId}"), 2, '.', ''), 'The retake leaves the first sitting intact');
    same('90.00', number_format((float) $scalar("SELECT score FROM exam_scores WHERE exam_id = {$examId} AND student_id = {$studentId} AND subject_id = {$subjectId}"), 2, '.', ''), 'The highest result is reported by default');

    same(302, $admin->post('/exams/' . $examId . '/attempts', [
        'class_id' => (string) $classId, 'subject_id' => (string) $subjectId,
        'student_id' => (string) $studentId, 'score' => '55', 'notes' => 'Third sitting',
        '_csrf_token' => $formToken,
    ])['status'], 'A second retake redirects');
    same(2, (int) $scalar("SELECT COUNT(*) FROM exam_attempts WHERE exam_id = {$examId} AND student_id = {$studentId} AND subject_id = {$subjectId}"), 'Both retakes are kept');
    same('90.00', number_format((float) $scalar("SELECT score FROM exam_scores WHERE exam_id = {$examId} AND student_id = {$studentId} AND subject_id = {$subjectId}"), 2, '.', ''), 'A lower retake does not replace the highest result');

    same(302, $admin->post('/exams/retake-rule', ['rule' => 'latest', '_csrf_token' => $formToken])['status'], 'Changing the retake rule redirects');
    same('55.00', number_format((float) $scalar("SELECT score FROM exam_scores WHERE exam_id = {$examId} AND student_id = {$studentId} AND subject_id = {$subjectId}"), 2, '.', ''), 'The latest rule reports the most recent sitting');
    same(302, $admin->post('/exams/retake-rule', ['rule' => 'invalid', '_csrf_token' => $formToken])['status'], 'An invalid rule is rejected');
    // The assertion reads the throwaway database the requests actually wrote to;
    // SettingsService in the harness process would be bound to the dev database.
    same('latest', $scalar("SELECT value FROM settings WHERE setting_key = 'exam.retake_rule'"), 'An invalid rule changes nothing');
    same(302, $admin->post('/exams/retake-rule', ['rule' => 'highest', '_csrf_token' => $formToken])['status'], 'The rule can be restored');

    $pdo->exec("DELETE FROM exam_attempts WHERE exam_id = {$examId}");
    $pdo->exec("DELETE FROM exam_score_corrections WHERE exam_id = {$examId}");
    $pdo->exec("DELETE FROM exam_scores WHERE exam_id = {$examId}");

    $timetablePage = $admin->get('/timetable?class_id=' . $classId);
    same(200, $timetablePage['status'], 'Selected-class timetable renders');
    ok(strpos($timetablePage['body'], 'id="addSlotModal"') !== false, 'Timetable renders its add-slot dialog');
    ok(strpos($timetablePage['body'], '/assets/js/timetable.js') !== false, 'Timetable behavior is loaded from CSP-safe external JavaScript');

    // Timetable slot. Deliberately after the assignment: addSlot() refuses a
    // teacher/subject/class tuple that has no teaching assignment, so a slot
    // posted first is correctly rejected (the ordering is the prerequisite).
    $before = $count('timetables');
    same(302, $admin->post('/timetable', ['class_id' => (string) $classId, 'day_of_week' => '2', 'period_number' => '1', 'subject_id' => (string) $subjectId, 'teacher_id' => (string) $teacherId, '_csrf_token' => $formToken])['status'], 'POST /timetable redirects');
    same($before + 1, $count('timetables'), 'POST /timetable persisted one slot');
    same(302, $admin->post('/timetable', ['class_id' => '0', 'day_of_week' => '9', 'period_number' => '0', 'subject_id' => '0', 'teacher_id' => '0', '_csrf_token' => $formToken])['status'], 'Invalid timetable slot is rejected');
    same($before + 1, $count('timetables'), 'Rejected timetable slot created no row');
    same(302, $admin->post('/timetable', ['class_id' => (string) $classId, 'day_of_week' => '2', 'period_number' => '1', 'subject_id' => (string) $subjectId, 'teacher_id' => (string) $teacherId, '_csrf_token' => $formToken])['status'], 'A duplicate class slot is rejected by redirect');
    same($before + 1, $count('timetables'), 'A duplicate class slot created no second row');

    // Welfare: discipline and health
    $before = $count('disciplinary_records');
    same(302, $admin->post('/welfare/discipline', ['student_id' => (string) $studentId, 'incident_date' => '2026-11-03', 'type' => 'infraction', 'severity' => 'low', 'title' => 'HTTP Incident', 'description' => 'HTTP description', 'action_taken' => '', '_csrf_token' => $formToken])['status'], 'POST /welfare/discipline redirects');
    same($before + 1, $count('disciplinary_records'), 'POST /welfare/discipline persisted one record');
    same(302, $admin->post('/welfare/discipline', ['student_id' => '0', 'incident_date' => '2026-11-03', 'title' => '', 'description' => '', '_csrf_token' => $formToken])['status'], 'Discipline record without a student is rejected');
    same($before + 1, $count('disciplinary_records'), 'Rejected discipline record created no row');

    // REQ-E.2 -- the incident detail and its legal next stage.
    $incidentId = (int) $scalar('SELECT id FROM disciplinary_records ORDER BY id DESC LIMIT 1');
    same('reported', (string) $scalar('SELECT status FROM disciplinary_records WHERE id = ' . $incidentId), 'A new incident starts at reported');
    same(200, $admin->get('/welfare/discipline/' . $incidentId)['status'], 'The incident detail page loads');
    same(302, $admin->post('/welfare/discipline/' . $incidentId . '/transition', ['to' => 'resolved', 'note' => 'skip', '_csrf_token' => $formToken])['status'], 'An illegal stage jump is refused');
    same('reported', (string) $scalar('SELECT status FROM disciplinary_records WHERE id = ' . $incidentId), 'A refused jump changes nothing');
    same(302, $admin->post('/welfare/discipline/' . $incidentId . '/transition', ['to' => 'assessed', 'note' => 'HTTP assessment note.', '_csrf_token' => $formToken])['status'], 'A legal transition is accepted');
    same('assessed', (string) $scalar('SELECT status FROM disciplinary_records WHERE id = ' . $incidentId), 'The incident moved to assessed');
    same(1, (int) $scalar('SELECT COUNT(*) FROM disciplinary_incident_events WHERE record_id = ' . $incidentId . " AND to_status = 'assessed'"), 'The transition is in the append-only history');

    $before = $count('health_records');
    same(302, $admin->post('/welfare/health', ['student_id' => (string) $studentId, 'record_type' => 'clinic_visit', 'date_logged' => '2026-11-03', 'title' => 'HTTP Visit', 'details' => 'HTTP details', '_csrf_token' => $formToken])['status'], 'POST /welfare/health redirects');
    same($before + 1, $count('health_records'), 'POST /welfare/health persisted one record');
    same(302, $admin->post('/welfare/health', ['student_id' => '0', 'record_type' => 'clinic_visit', 'date_logged' => '2026-11-03', 'title' => '', 'details' => '', '_csrf_token' => $formToken])['status'], 'Health record without a student is rejected');
    same($before + 1, $count('health_records'), 'Rejected health record created no row');

    // REQ-32.8 -- a medical entry is evidence: it is voided with a reason,
    // never erased. The row, its content and the officer stay in the trail.
    $healthId = (int) $scalar("SELECT id FROM health_records WHERE title = 'HTTP Visit' ORDER BY id DESC LIMIT 1");
    ok($healthId > 0, 'The medical entry has an id');
    same(302, $admin->post('/welfare/health/' . $healthId . '/void', ['reason' => '', '_csrf_token' => $formToken])['status'], 'Voiding without a reason redirects');
    same('active', (string) $scalar('SELECT status FROM health_records WHERE id = ' . $healthId), 'An unexplained void changes nothing');
    same(302, $admin->post('/welfare/health/' . $healthId . '/void', ['reason' => 'Entered against the wrong learner', '_csrf_token' => $formToken])['status'], 'A reasoned void redirects');
    same('voided', (string) $scalar('SELECT status FROM health_records WHERE id = ' . $healthId), 'The medical entry is voided');
    same($before + 1, $count('health_records'), 'Voiding keeps the row instead of deleting it');
    same('Entered against the wrong learner', (string) $scalar('SELECT void_reason FROM health_records WHERE id = ' . $healthId), 'The void carries its written reason');
    ok((int) $scalar('SELECT voided_by FROM health_records WHERE id = ' . $healthId) > 0, 'The void names the officer');
    same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'welfare.health.void' AND entity_id = {$healthId}"), 'The void is in the audit log');
    $healthRegister = $admin->get('/welfare/health');
    ok(!str_contains($healthRegister['body'], 'HTTP Visit'), 'A voided entry leaves the active register');

    // A second, live entry so the profile gate is proven against real data.
    same(302, $admin->post('/welfare/health', ['student_id' => (string) $studentId, 'record_type' => 'allergy', 'date_logged' => '2026-11-04', 'title' => 'HTTP Active Allergy', 'details' => 'Active medical detail', '_csrf_token' => $formToken])['status'], 'A live medical entry is recorded for the profile check');

    // Settings: profile, localization, academic rules, security
    same(302, $admin->post('/settings/profile', ['name' => 'HTTP School', 'name_ar' => 'مدرسة اختبار', 'address' => '', 'phone' => '', 'email' => '', 'website' => '', 'country' => 'EG', 'region' => '', 'timezone' => 'Africa/Cairo', 'currency' => 'EGP', 'school_week' => '0,1,2,3,4', 'school_type' => 'language_school', 'school_structure' => 'k12_combined', 'footer_text' => 'HTTP footer', 'tax_number' => '', 'affiliation_code' => '', '_csrf_token' => $formToken])['status'], 'POST /settings/profile redirects');
    same('HTTP School', $scalar('SELECT name FROM schools ORDER BY id LIMIT 1'), 'Profile save persisted the school name');
    $profileAudit = (string) $scalar("SELECT metadata FROM activity_logs WHERE action = 'settings.update' AND description = 'School profile updated' ORDER BY id DESC LIMIT 1");
    // Decode instead of matching raw JSON text: MySQL stores JSON in binary form
    // and renders it back with a space after every colon and comma, while
    // MariaDB keeps the exact bytes. The fact being asserted is the structure.
    $profileAuditData = json_decode($profileAudit, true);
    ok(
        is_array($profileAuditData)
        && ($profileAuditData['area'] ?? null) === 'profile'
        && is_array($profileAuditData['changes'] ?? null)
        && array_key_exists('name', $profileAuditData['changes'])
        && array_key_exists('old', $profileAuditData['changes']['name'])
        && array_key_exists('new', $profileAuditData['changes']['name'])
        && $profileAuditData['changes']['name']['new'] === 'HTTP School'
        && ($profileAuditData['actor'] ?? '') !== '',
        'Profile save logged actor, old/new values and area as JSON metadata'
    );
    same(200, $admin->post('/settings/profile', ['name' => '', 'name_ar' => '', '_csrf_token' => $formToken])['status'], 'Invalid profile re-renders the form');
    same('HTTP School', $scalar('SELECT name FROM schools ORDER BY id LIMIT 1'), 'Rejected profile changed nothing');

    same(302, $admin->post('/settings/localization', ['default_language' => 'en', '_csrf_token' => $formToken])['status'], 'POST /settings/localization redirects');
    same('en', $scalar("SELECT value FROM settings WHERE setting_key = 'app.default_language'"), 'Localization save persisted');
    same(302, $admin->post('/settings/localization', ['default_language' => 'xx', '_csrf_token' => $formToken])['status'], 'Invalid language is rejected');
    same('en', $scalar("SELECT value FROM settings WHERE setting_key = 'app.default_language'"), 'Rejected language changed nothing');

    // New sessions must start in the DB-backed default language, not a
    // hardcoded session fallback.
    $langSession = new Browser($base, 'new-language-session');
    $langToken = $langSession->csrf($langSession->get('/login')['body']);
    $langSession->post('/login', ['username' => 'http_admin', 'password' => $password, '_csrf_token' => (string) $langToken]);
    ok(str_contains($langSession->get('/dashboard')['body'], 'dir="ltr"'), 'New session starts in the saved default language');

    // Navbar switch persists to the DB so the next sign-in stays in that language.
    $admin->get('/lang?to=ar');
    same('ar', $scalar("SELECT value FROM settings WHERE setting_key = 'app.default_language'"), 'Navbar language toggle persists to the database');
    $admin->get('/lang?to=en');

    // The newly registered privacy permission module must render its human
    // label in English too, not only the Arabic label asserted earlier.
    $enLabels = require $root . '/lang/en.php';
    $enRoles = $admin->get('/settings/roles');
    ok(str_contains((string) $enRoles['body'], $enLabels['permission.module.privacy']), 'The privacy module group renders its English label');

    same(302, $admin->post('/settings/academic', ['expected_weekly_capacity' => '24', 'student_id_pattern' => 'STU-{year}-{seq:5}', 'teacher_id_pattern' => 'TCH-{seq:5}', '_csrf_token' => $formToken])['status'], 'POST /settings/academic redirects');
    same('24', $scalar("SELECT value FROM settings WHERE setting_key = 'academic.expected_weekly_capacity'"), 'Academic rules save persisted');
    same(200, $admin->post('/settings/academic', ['expected_weekly_capacity' => '999', 'student_id_pattern' => 'NO-SEQ', 'teacher_id_pattern' => 'NO-SEQ', '_csrf_token' => $formToken])['status'], 'Out-of-range academic rules re-render the form');

    same(302, $admin->post('/settings/security', ['login_max_attempts' => '5', 'lockout_minutes' => '15', 'session_timeout_minutes' => '60', '_csrf_token' => $formToken])['status'], 'POST /settings/security redirects');
    same('60', $scalar("SELECT value FROM settings WHERE setting_key = 'security.session_timeout_minutes'"), 'Security save persisted');
    same(200, $admin->post('/settings/security', ['login_max_attempts' => '2', 'lockout_minutes' => '15', 'session_timeout_minutes' => '60', '_csrf_token' => $formToken])['status'], 'Out-of-range security value re-renders the form');

    // Module toggling, including the core-module refusal
    $libraryKey = $scalar("SELECT module_key FROM installed_modules WHERE module_key = 'library' LIMIT 1");
    if ($libraryKey !== '') {
        same(302, $admin->post('/settings/modules/' . $libraryKey . '/toggle', ['enable' => '0', '_csrf_token' => $formToken])['status'], 'Module toggle redirects');
        same('0', $scalar("SELECT is_enabled FROM school_modules WHERE school_id = 1 AND module_key = 'library'"), 'Module toggle disabled the module for this school');
        same('1', $scalar("SELECT is_enabled FROM installed_modules WHERE module_key = 'library'"), 'The platform catalog default is not rewritten by a school toggle');
        $admin->post('/settings/modules/' . $libraryKey . '/toggle', ['enable' => '1', '_csrf_token' => $formToken]);
        same('1', $scalar("SELECT is_enabled FROM school_modules WHERE school_id = 1 AND module_key = 'library'"), 'Module toggle re-enabled the module');
    } else {
        skipped('Module toggle (no library row in installed_modules)');
    }
    $coreKey = $scalar('SELECT module_key FROM installed_modules WHERE is_core = 1 LIMIT 1');
    if ($coreKey !== '') {
        $admin->post('/settings/modules/' . $coreKey . '/toggle', ['enable' => '0', '_csrf_token' => $formToken]);
        same('1', $scalar("SELECT is_enabled FROM school_modules WHERE school_id = 1 AND module_key = '{$coreKey}'"), 'A core module cannot be disabled');
    } else {
        skipped('Core-module refusal (no core module row)');
    }

    // The role workspaces legitimately redirect when the signed-in user has no
    // teacher/child link, so they are not asserted to be 200. They must not
    // crash (500) and must not be permission-denied (403) for an administrator.
    http_out();
    http_out('Role workspaces (administrator)');
    foreach (['/portal/teacher', '/portal/family', '/portal/student'] as $portal) {
        $response = $admin->get($portal);
        ok($response['status'] !== 500, $portal . ' does not crash');
        ok($response['status'] !== 403, $portal . ' is not permission-denied for admin');
    }

    // The two office workspaces read the same records through PortalService.
    // They are gated by their own permissions, not by `welfare.view` or
    // `exams.manage`, because both actions are wider than the underlying
    // record-level permission.
    $hubPage = $admin->get('/portal');
    same(200, $hubPage['status'], 'The workspace hub renders for an administrator');
    ok(str_contains($hubPage['body'], '/student-affairs'), 'The hub links the Student Affairs workspace it is authorised to open');
    $affairsPage = $admin->get('/student-affairs');
    same(200, $affairsPage['status'], 'The Student Affairs workspace renders');
    ok(str_contains($affairsPage['body'], 'Student Affairs'), 'The Student Affairs workspace identifies itself');
    $examAdminPage = $admin->get('/exams/administration');
    same(200, $examAdminPage['status'], 'Examination Administration renders');
    ok(str_contains($examAdminPage['body'], 'Coverage'), 'Examination Administration reports coverage');
    same(1, (int) $scalar("SELECT COUNT(*) FROM permissions WHERE code = 'affairs.view'"), 'The affairs.view permission exists');
    same(1, (int) $scalar("SELECT COUNT(*) FROM permissions WHERE code = 'exams.publish'"), 'The exams.publish permission exists');
    same(0, (int) $scalar("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.code = 'teacher' AND p.code = 'exams.publish'"), 'A teacher cannot publish results school-wide by default');

    // The family portal shows the child's outstanding fees, computed from the
    // same invoices the office bills, with cancelled invoices excluded. The
    // suite builds its own guardian, child, and invoices so the figure is
    // known exactly rather than inherited from whatever else is in the build.
    $feeGuardianId = (int) $scalar("SELECT id FROM guardians WHERE full_name = 'HTTP Portal Guardian' LIMIT 1");
    if ($feeGuardianId === 0) {
        $pdo->exec("INSERT INTO guardians (full_name, phone, relationship_type, created_at, updated_at)
                    VALUES ('HTTP Portal Guardian', '0100000099', 'father', NOW(), NOW())");
        $feeGuardianId = (int) $pdo->lastInsertId();
    }
    $pdo->exec("DELETE FROM student_guardians WHERE guardian_id = {$feeGuardianId}");
    $pdo->exec("DELETE FROM student_invoices WHERE student_id = {$studentId}");
    $pdo->exec("INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, is_emergency, can_pickup, receives_reports, verified_at, verification_reference, created_at)
                VALUES ({$studentId}, {$feeGuardianId}, 'father', 1, 1, 1, 1, NOW(), 'HTTP portal fixture', NOW())");

    $pdo->exec("INSERT INTO student_invoices (invoice_number, student_id, academic_year_id, title, total_amount, discount_amount, paid_amount, status, due_date, created_at, updated_at)
                VALUES ('HTTP-PORTAL-1', {$studentId}, {$activeYearId}, 'Portal tuition', 1000, 0, 400, 'partial', '2026-12-01', NOW(), NOW()),
                       ('HTTP-PORTAL-2', {$studentId}, {$activeYearId}, 'Portal cancelled', 500, 0, 0, 'cancelled', '2026-12-01', NOW(), NOW())");

    $familyWithFees = $admin->get('/portal/family?guardian_id=' . $feeGuardianId . '&student_id=' . $studentId);
    same(200, $familyWithFees['status'], 'The family portal renders for a guardian with a child');
    ok(str_contains($familyWithFees['body'], 'Portal tuition'), 'The family portal lists the child\'s invoice');
    ok(str_contains($familyWithFees['body'], '600.00'), 'The family portal shows the amount still owed');
    ok(str_contains($familyWithFees['body'], 'Portal cancelled'), 'A cancelled invoice is still visible to the family');
    ok(str_contains($familyWithFees['body'], 'Homework and submissions'), 'The family portal integrates the child\'s homework');
    ok(str_contains($familyWithFees['body'], 'Projects'), 'The family portal integrates the child\'s projects');
    ok(str_contains($familyWithFees['body'], 'Upcoming school and learning dates'), 'The family portal integrates the child\'s calendar');

    // Ordinary portal identities are hard-scoped. Query parameters may switch
    // the administrator's preview, but can never switch a parent, student or
    // teacher into somebody else's record.
    $parentRoleId = (int) $scalar("SELECT id FROM roles WHERE code = 'parent' LIMIT 1");
    $studentRoleId = (int) $scalar("SELECT id FROM roles WHERE code = 'student' LIMIT 1");
    $teacherRoleId = (int) $scalar("SELECT id FROM roles WHERE code = 'teacher' LIMIT 1");
    $insertUser->execute(['u' => 'http_parent_portal', 'h' => $hash, 'n' => 'HTTP Parent Portal', 'r' => $parentRoleId]);
    $parentUserId = (int) $pdo->lastInsertId();
    $pdo->exec("UPDATE guardians SET user_id = {$parentUserId} WHERE id = {$feeGuardianId}");

    $studentCode = (string) $scalar("SELECT student_code FROM students WHERE id = {$studentId}");
    $insertUser->execute(['u' => $studentCode, 'h' => $hash, 'n' => 'HTTP Student Portal', 'r' => $studentRoleId]);
    $studentPortalUserId = (int) $pdo->lastInsertId();

    $teacherCode = (string) $scalar("SELECT teacher_code FROM teachers WHERE id = {$teacherId}");
    $insertUser->execute(['u' => $teacherCode, 'h' => $hash, 'n' => 'HTTP Teacher Portal', 'r' => $teacherRoleId]);
    $teacherPortalUserId = (int) $pdo->lastInsertId();

    $otherStudentId = (int) $scalar("SELECT id FROM students WHERE id <> {$studentId} ORDER BY id LIMIT 1");
    $otherStudentName = (string) $scalar("SELECT full_name FROM students WHERE id = {$otherStudentId}");
    $otherGuardianId = (int) $scalar("SELECT id FROM guardians WHERE id <> {$feeGuardianId} ORDER BY id LIMIT 1");
    $otherTeacherId = (int) $scalar("SELECT id FROM teachers WHERE id <> {$teacherId} ORDER BY id LIMIT 1");
    $otherTeacherName = (string) $scalar("SELECT full_name FROM teachers WHERE id = {$otherTeacherId}");

    $parentPortal = new Browser($base, 'parent-portal');
    $parentLogin = $parentPortal->get('/login');
    $parentPortal->post('/login', ['username' => 'http_parent_portal', 'password' => $password, '_csrf_token' => (string) $parentPortal->csrf($parentLogin['body'])]);
    $parentView = $parentPortal->get('/portal/family?guardian_id=' . $otherGuardianId . '&student_id=' . $otherStudentId);
    same(200, $parentView['status'], 'A linked parent can open the family portal');
    ok(str_contains($parentView['body'], 'HTTP Applicant'), 'The family portal keeps the linked child when a foreign child id is requested');
    ok($otherStudentName === '' || !str_contains($parentView['body'], $otherStudentName), 'The family portal does not expose an unrelated child');
    ok(!str_contains($parentView['body'], 'name="guardian_id"'), 'An ordinary parent is not given the administrator identity switcher');

    // REQ-P.9: the Baccalaureate explanation is a school policy toggle. Off by
    // default, so the family portal shows no readiness section; switched on, a
    // verified guardian of a Baccalaureate learner sees the same explanation as
    // the staff screen, with staff notes withheld. The setting is restored.
    $bacFamilyGradeId = (int) $scalar("SELECT id FROM grades ORDER BY sort_order LIMIT 1 OFFSET 1");
    $pdo->exec("INSERT INTO classes (grade_id, academic_year_id, name, pathway_ar, is_active) VALUES ({$bacFamilyGradeId}, {$activeYearId}, 'HTTP Family BAC', 'مسار الطب - فيزياء', 1)");
    $bacFamilyClassId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status) VALUES ('HTTP-BAC-FAM', 'HTTP Family Baccalaureate', 'f', '2010-03-09', 'muslim', 'active')");
    $bacFamilyStudentId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status, academic_track, created_at) VALUES ({$bacFamilyStudentId}, {$activeYearId}, {$bacFamilyGradeId}, {$bacFamilyClassId}, '2026-09-01', 'active', 'BACCALAUREATE', NOW())");
    $pdo->exec("INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, verified_at, verified_by, verification_reference, created_at) VALUES ({$bacFamilyStudentId}, {$feeGuardianId}, 'father', 0, NOW(), {$parentUserId}, 'HTTP-P9', NOW())");

    $readinessBefore = $scalar("SELECT value FROM settings WHERE setting_key = 'academic.guardian_readiness_visible' LIMIT 1");
    $pdo->exec("DELETE FROM settings WHERE setting_key = 'academic.guardian_readiness_visible'");
    $familyOff = $parentPortal->get('/portal/family?student_id=' . $bacFamilyStudentId);
    same(200, $familyOff['status'], 'The family portal renders a Baccalaureate child');
    ok(!str_contains($familyOff['body'], 'family-readiness-title'), 'Readiness stays hidden while the school policy is off');

    $pdo->exec("INSERT INTO settings (setting_key, value, value_type) VALUES ('academic.guardian_readiness_visible', '1', 'bool')");
    $familyOn = $parentPortal->get('/portal/family?student_id=' . $bacFamilyStudentId);
    same(200, $familyOn['status'], 'The family portal still renders with the policy on');
    ok(str_contains($familyOn['body'], 'family-readiness-title'), 'Switching the policy on shows the Baccalaureate explanation to the guardian');
    ok(str_contains($familyOn['body'], 'HTTP Family Baccalaureate'), 'The visible explanation belongs to the guardian\'s own child');
    ok(!str_contains($familyOn['body'], '/students/' . $bacFamilyStudentId . '/exceptions'), 'The guardian view renders no staff-only learner link');

    // The same partial is used by staff screens, where the Article 10 link is
    // legitimate. A staff-capable account opening the family portal must still
    // see the guardian projection: permission alone must not leak a staff link
    // into a family screen.
    $familyAsAdmin = $admin->get('/portal/family?guardian_id=' . $feeGuardianId . '&student_id=' . $bacFamilyStudentId);
    same(200, $familyAsAdmin['status'], 'A staff viewer can open the family portal');
    ok(str_contains($familyAsAdmin['body'], 'family-readiness-title'), 'The staff viewer sees the readiness section under the same policy');
    ok(!str_contains($familyAsAdmin['body'], '/students/' . $bacFamilyStudentId . '/exceptions'), 'The family portal withholds the staff-only Article 10 link even from a permitted viewer');
    ok(!str_contains($familyAsAdmin['body'], 'Evidence sources'), 'The family portal withholds the staff evidence block');

    $pdo->exec("DELETE FROM settings WHERE setting_key = 'academic.guardian_readiness_visible'");
    if ($readinessBefore !== null && $readinessBefore !== '') {
        $pdo->prepare("INSERT INTO settings (setting_key, value, value_type) VALUES ('academic.guardian_readiness_visible', ?, 'bool')")->execute([$readinessBefore]);
    }
    $familyRestored = $parentPortal->get('/portal/family?student_id=' . $bacFamilyStudentId);
    ok(!str_contains($familyRestored['body'], 'family-readiness-title'), 'Removing the policy hides the explanation again');

    // The Baccalaureate screen itself must render, not merely answer 200 with
    // a fatal appended after the headers (the $data/EXTR_SKIP defect).
    $trackChange = $admin->get('/students/' . $bacFamilyStudentId . '/track-change');
    same(200, $trackChange['status'], 'The track-change screen renders');
    ok(!str_contains($trackChange['body'], 'n-error-page'), 'The track-change screen contains no error page');
    ok(str_contains($trackChange['body'], 'track_change-history') || str_contains($trackChange['body'], 'Track-change history'), 'The track-change screen renders its history section');

    $pdo->exec("DELETE FROM student_guardians WHERE student_id = {$bacFamilyStudentId}");
    $pdo->exec("DELETE FROM student_enrollments WHERE student_id = {$bacFamilyStudentId}");
    $pdo->exec("DELETE FROM students WHERE id = {$bacFamilyStudentId}");
    $pdo->exec("DELETE FROM classes WHERE id = {$bacFamilyClassId}");

    $studentPortal = new Browser($base, 'student-portal');
    $studentLogin = $studentPortal->get('/login');
    $studentPortal->post('/login', ['username' => $studentCode, 'password' => $password, '_csrf_token' => (string) $studentPortal->csrf($studentLogin['body'])]);
    $studentView = $studentPortal->get('/portal/student?student_id=' . $otherStudentId);
    same(200, $studentView['status'], 'A code-linked student can open the student workspace');
    ok(str_contains($studentView['body'], 'HTTP Applicant'), 'The student workspace resolves the signed-in student code');
    ok($otherStudentName === '' || !str_contains($studentView['body'], $otherStudentName), 'A student cannot switch to another learner by query string');
    ok(!str_contains($studentView['body'], 'name="student_id"'), 'An ordinary student is not given the administrator identity switcher');
    ok(str_contains($studentView['body'], 'Homework and submissions') && str_contains($studentView['body'], 'Upcoming school and learning dates'), 'The student workspace integrates work and calendar data');
    same(200, $studentPortal->get('/announcements')['status'], 'A learner can read school announcements');
    same(200, $studentPortal->get('/notifications')['status'], 'A learner can open their notifications');
    ok(str_contains($studentView['body'], 'My academic year'), 'The student workspace shows the learner their own academic year');
    ok(str_contains($studentView['body'], 'Attendance detail'), 'The student workspace shows attendance history');
    same(0, preg_match('/\b(Fatal error|Warning:|Notice:|Undefined variable|Undefined array key)\b/', $studentView['body']), 'The student workspace renders without PHP diagnostics');

    // A learner hands in their own homework through the real portal route.
    $portalClassId = (int) $scalar(
        "SELECT class_id FROM student_enrollments
          WHERE student_id = {$studentId} AND class_id IS NOT NULL AND status IN ('active','repeated')
          ORDER BY id DESC LIMIT 1"
    );
    $portalYearId = (int) $scalar(
        "SELECT academic_year_id FROM student_enrollments
          WHERE student_id = {$studentId} AND class_id IS NOT NULL AND status IN ('active','repeated')
          ORDER BY id DESC LIMIT 1"
    );
    $portalSubjectId = (int) $scalar('SELECT id FROM subjects WHERE is_active = 1 ORDER BY id LIMIT 1');
    ok($portalClassId > 0 && $portalYearId > 0 && $portalSubjectId > 0, 'The portal learner has a class, a year and a subject for homework');
    if ($portalClassId > 0 && $portalYearId > 0 && $portalSubjectId > 0) {
        $pdo->prepare(
            "INSERT INTO homework_assignments
                (academic_year_id, class_id, subject_id, title, instructions, homework_type,
                 assigned_on, due_on, status, max_score, created_by, created_at, updated_at)
             VALUES (?, ?, ?, 'HTTP portal hand-in', 'Probe', 'written', ?, ?, 'published', 10, ?, NOW(), NOW())"
        )->execute([
            $portalYearId,
            $portalClassId,
            $portalSubjectId,
            date('Y-m-d', strtotime('-2 days')),
            date('Y-m-d'),
            $httpAdminId,
        ]);
        $portalHomeworkId = (int) $pdo->lastInsertId();

        $studentHomeworkPage = $studentPortal->get('/portal/student');
        ok(str_contains($studentHomeworkPage['body'], '/portal/homework/' . $portalHomeworkId . '/submit'),
            'A learner sees a hand-in control for their own published homework');
        $studentHomeworkToken = (string) $studentPortal->csrf($studentHomeworkPage['body']);

        $handIn = $studentPortal->post('/portal/homework/' . $portalHomeworkId . '/submit', [
            '_csrf_token' => $studentHomeworkToken,
            'note' => 'HTTP portal submission',
        ]);
        same(302, $handIn['status'], 'Handing in homework redirects back to the workspace');
        same('submitted', (string) $scalar("SELECT status FROM homework_submissions WHERE assignment_id = {$portalHomeworkId} AND student_id = {$studentId}"),
            'The learner hand-in is recorded as submitted');
        same(date('Y-m-d'), (string) $scalar("SELECT submitted_on FROM homework_submissions WHERE assignment_id = {$portalHomeworkId} AND student_id = {$studentId}"),
            'The hand-in records the day it was submitted');
        same(1, (int) $scalar("SELECT COUNT(*) FROM homework_submissions
                    WHERE assignment_id = {$portalHomeworkId} AND student_id = {$studentId}
                      AND score IS NULL AND feedback IS NULL"),
            'A learner hand-in writes no score and no feedback');

        $pdo->exec("UPDATE homework_submissions SET status = 'missing'
                    WHERE assignment_id = {$portalHomeworkId} AND student_id = {$studentId}");
        $studentPortal->post('/portal/homework/' . $portalHomeworkId . '/submit', [
            '_csrf_token' => $studentHomeworkToken,
            'note' => 'Trying again',
        ]);
        same('missing', (string) $scalar("SELECT status FROM homework_submissions WHERE assignment_id = {$portalHomeworkId} AND student_id = {$studentId}"),
            'A learner cannot overwrite a teacher decision of missing');
        $studentPortal->post('/portal/homework/99999999/submit', [
            '_csrf_token' => $studentHomeworkToken,
            'note' => 'Ghost',
        ]);
        same(0, (int) $scalar("SELECT COUNT(*) FROM homework_submissions WHERE assignment_id = 99999999"),
            'A forged assignment id writes nothing');
    }

    $teacherPortal = new Browser($base, 'teacher-portal');
    $teacherLogin = $teacherPortal->get('/login');
    $teacherPortal->post('/login', ['username' => $teacherCode, 'password' => $password, '_csrf_token' => (string) $teacherPortal->csrf($teacherLogin['body'])]);
    $teacherView = $teacherPortal->get('/portal/teacher?teacher_id=' . $otherTeacherId);
    same(200, $teacherView['status'], 'A code-linked teacher can open the teacher workspace');
    ok(str_contains($teacherView['body'], 'HTTP Teacher Full'), 'The teacher workspace resolves the signed-in teacher code');
    ok($otherTeacherName === '' || !str_contains($teacherView['body'], $otherTeacherName), 'A teacher cannot switch to another teacher by query string');
    ok(!str_contains($teacherView['body'], 'name="teacher_id"'), 'An ordinary teacher is not given the administrator identity switcher');
    $firstClassId = (int) $scalar('SELECT id FROM classes ORDER BY id LIMIT 1');
    same(200, $teacherPortal->get('/assessments?class_id=' . $firstClassId)['status'], 'A teacher can open the assessment workspace');
    same(200, $teacherPortal->get('/rubrics')['status'], 'A teacher can open classroom rubrics');
    same(200, $teacherPortal->get('/projects')['status'], 'A teacher can open projects');

    // Direct object access: a portal identity cannot reach an office record
    // by putting another learner's id, or any id at all, in the URL.
    same(403, $parentPortal->get('/students/' . $otherStudentId)['status'], 'A linked parent cannot open an office student profile');
    same(403, $parentPortal->get('/students/' . $studentId)['status'], 'A linked parent cannot bypass the family portal for the office profile');
    same(403, $parentPortal->get('/attendance')['status'], 'A linked parent cannot open the school attendance register');
    same(403, $parentPortal->get('/finance')['status'], 'A linked parent cannot open the office finance register');
    same(403, $parentPortal->get('/executive/documents/1')['status'], 'A linked parent cannot open an Executive document by id');
    same(403, $studentPortal->get('/students/' . $otherStudentId)['status'], 'A learner cannot open another learner\'s office profile');
    same(403, $studentPortal->get('/portal/family')['status'], 'A learner cannot open the family portal');
    same(403, $studentPortal->get('/portal/teacher')['status'], 'A learner cannot open a teacher workspace');
    same(403, $teacherPortal->get('/portal/family')['status'], 'A teacher cannot open the family portal');
    same(403, $teacherPortal->get('/finance')['status'], 'A teacher cannot open the office finance register');

    $pdo->exec("UPDATE guardians SET user_id = NULL WHERE id = {$feeGuardianId}");
    $pdo->exec("DELETE FROM users WHERE id IN ({$parentUserId}, {$studentPortalUserId}, {$teacherPortalUserId})");

    $pdo->exec("DELETE FROM student_invoices WHERE invoice_number LIKE 'HTTP-PORTAL-%'");
    $pdo->exec("DELETE FROM student_guardians WHERE guardian_id = {$feeGuardianId}");
    $pdo->exec("DELETE FROM guardians WHERE id = {$feeGuardianId}");

    // --------------------------------------------------------- module gate
    http_out();
    http_out('Module gate');
    $hasModules = (bool) $pdo->query("SHOW TABLES LIKE 'installed_modules'")->fetchColumn();
    $libraryModule = $hasModules ? $pdo->query("SELECT id, is_core FROM installed_modules WHERE module_key = 'library' LIMIT 1")->fetch() : false;
    if ($libraryModule !== false && (int) $libraryModule['is_core'] === 0) {
        // Module activation is per school: the school's row is what the gate
        // reads, while installed_modules remains the platform catalog default.
        $pdo->exec("INSERT INTO school_modules (school_id, module_key, is_enabled, updated_at)
                    VALUES (1, 'library', 0, NOW())
                    ON DUPLICATE KEY UPDATE is_enabled = 0");
        $gated = $admin->get('/library');
        same(302, $gated['status'], 'Disabled module does not render');
        ok(str_contains((string) $gated['location'], '/dashboard'), 'Disabled module redirects to the dashboard');
        $pdo->exec("UPDATE school_modules SET is_enabled = 1 WHERE school_id = 1 AND module_key = 'library'");
        same(200, $admin->get('/library')['status'], 'Re-enabled module renders again');
    } else {
        skipped('Module gate (no non-core library row in installed_modules)');
    }

    // ------------------------------------------------------------ locale
    http_out();
    http_out('Locale switch and open-redirect guard');

    $sameOrigin = $admin->get('/lang?to=en', ['Referer: ' . $base . '/students']);
    same(302, $sameOrigin['status'], 'Locale switch redirects');
    same('/students', $sameOrigin['location'], 'Locale switch returns to the same-origin path that referred it');

    $foreign = $admin->get('/lang?to=en', ['Referer: https://evil.example/phish']);
    same('/login', $foreign['location'], 'Locale switch refuses a foreign Referer host (open-redirect guard)');

    // ----------------------------------------------------------- security
    http_out();
    http_out('Security headers and session cookie');

    // A first visit, not a reused jar: the cookie is only issued when the
    // session is created, so an earlier page load would legitimately omit it.
    $pristine = new Browser($base, 'pristine');
    $securePage = $pristine->get('/login');
    $responseHeaders = array_map('strtolower', $securePage['headers']);
    $hasHeader = static function (string $name) use ($responseHeaders): bool {
        foreach ($responseHeaders as $header) {
            if (str_starts_with($header, strtolower($name) . ':')) {
                return true;
            }
        }
        return false;
    };
    $headerValue = static function (string $name) use ($responseHeaders): string {
        foreach ($responseHeaders as $header) {
            if (str_starts_with($header, strtolower($name) . ':')) {
                return trim(substr($header, strlen($name) + 1));
            }
        }
        return '';
    };
    ok($hasHeader('Content-Security-Policy'), 'Every response carries a Content-Security-Policy');
    ok(str_contains($headerValue('content-security-policy'), "script-src 'self'"), 'The policy allows scripts only from the application itself');
    ok(!str_contains($headerValue('content-security-policy'), "script-src 'unsafe-inline'"), 'The script policy does not allow inline script');
    ok(str_contains($headerValue('content-security-policy'), "object-src 'none'"), 'The policy forbids plugin objects');
    same('nosniff', strtolower($headerValue('x-content-type-options')), 'MIME sniffing is disabled');
    same('sameorigin', strtolower($headerValue('x-frame-options')), 'Framing is restricted to the same origin');
    same('same-origin', strtolower($headerValue('referrer-policy')), 'The referrer is not sent cross-origin');
    ok(str_contains($headerValue('permissions-policy'), 'microphone=()'), 'Unused browser capabilities are denied');
    $cookie = '';
    foreach ($securePage['headers'] as $header) {
        if (stripos($header, 'Set-Cookie:') === 0) {
            $cookie = $header;
        }
    }
    ok($cookie !== '', 'A session cookie is issued');
    ok(stripos($cookie, 'HttpOnly') !== false, 'The session cookie is HttpOnly');
    ok(stripos($cookie, 'SameSite=Lax') !== false, 'The session cookie is SameSite=Lax');

    // ------------------------------------------------------- authorization
    http_out();
    http_out('Zero-permission role (deny by default)');

    $limited = new Browser($base, 'limited');
    $limitedToken = $limited->csrf($limited->get('/login')['body']);
    $limitedSignIn = $limited->post('/login', ['username' => 'http_limited', 'password' => $password, '_csrf_token' => (string) $limitedToken]);
    same(302, $limitedSignIn['status'], 'Limited user can sign in');

    same(200, $limited->get('/dashboard')['status'], 'Limited user can load a route that only requires authentication');
    same(403, $limited->get('/students')['status'], 'Limited user is denied /students (students.view)');
    same(403, $limited->get('/settings/profile')['status'], 'Limited user is denied /settings/profile (settings.manage)');
    same(403, $limited->get('/finance')['status'], 'Limited user is denied /finance (finance.view)');
    same(403, $limited->get('/settings/structure')['status'], 'Limited user is denied the academic configuration screens');
    same(403, $limited->get('/settings/roles')['status'], 'Limited user is denied role governance (settings.manage)');
    same(403, $limited->get('/settings/upgrade')['status'], 'Limited user is denied the upgrade screen (settings.manage)');
    same(403, $limited->get('/baccalaureate')['status'], 'Limited user is denied /baccalaureate (exams.view)');

    $limitedDashboard = $limited->get('/dashboard');
    $limitedCsrf = $limited->csrf($limitedDashboard['body']);
    if ($limitedCsrf === null) {
        skipped('Per-module permission denial (no CSRF token rendered on the dashboard shell)');
    } else {
        // One write endpoint per module. A valid token gets the request past
        // CSRF, so a 403 here is authorization and nothing else.
        $denials = [
            ['/grades', ['name_en' => 'Forbidden Grade', 'name_ar' => 'ممنوع', 'sort_order' => '9'], 'grades'],
            ['/subjects', ['code' => 'FORBID', 'name_en' => 'Forbidden Subject', 'name_ar' => 'ممنوع'], 'subjects'],
            ['/teachers', ['full_name' => 'Forbidden Teacher', 'phone' => '0100000000'], 'teachers'],
            ['/classes', ['grade_id' => (string) $gradeId, 'name' => 'Forbidden Class', 'capacity' => '20'], 'classes'],
            ['/admissions', ['applicant_name' => 'Forbidden Applicant', 'gender' => 'm', 'date_of_birth' => '2015-01-01', 'grade_id' => (string) $gradeId, 'guardian_name' => 'X', 'guardian_phone' => '0100000000'], 'admissions_applications'],
            ['/admissions/' . $applicationId . '/stage', ['status' => 'rejected', 'note' => 'Forbidden'], 'admissions_history'],
            ['/admissions/' . $applicationId . '/documents', ['kind' => 'medical'], 'admissions_documents'],
            ['/guardians', ['full_name' => 'Forbidden Guardian', 'phone' => '0100000000'], 'guardians'],
            ['/finance/invoices', ['student_id' => (string) $studentId, 'title' => 'Forbidden Invoice', 'total_amount' => '10', 'discount_amount' => '0'], 'student_invoices'],
            ['/hr/leaves', ['teacher_id' => (string) $teacherId, 'leave_type' => 'annual', 'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'reason' => 'Forbidden'], 'staff_leaves'],
            ['/transport', ['route_name' => 'Forbidden Route', 'vehicle_number' => 'X', 'driver_name' => 'X', 'driver_phone' => '0100000000'], 'transport_routes'],
            ['/library', ['title' => 'Forbidden Book', 'author' => 'X'], 'library_books'],
            ['/users', ['username' => 'forbidden_user', 'password' => 'Str0ng!Pass2026', 'full_name' => 'Forbidden User', 'role_code' => 'staff'], 'users'],
            ['/academic-years', ['label' => '2098/2099', 'start_date' => '2098-09-01', 'end_date' => '2099-06-30'], 'academic_years'],
            ['/students', ['full_name' => 'Forbidden Student', 'gender' => 'm', 'date_of_birth' => '2014-01-01', 'religion' => 'muslim', 'grade_id' => (string) $gradeId], 'students'],
            ['/exams', ['name_en' => 'Forbidden Exam', 'name_ar' => 'ممنوع', 'term' => '1', 'max_score' => '100', 'weight' => '100'], 'exams'],
            ['/attendance', ['class_id' => (string) $classId, 'date' => '2026-11-02', 'statuses' => [(string) $studentId => 'present']], 'attendance_records'],
            ['/timetable', ['class_id' => (string) $classId, 'day_of_week' => '2', 'period_number' => '2', 'subject_id' => (string) $subjectId, 'teacher_id' => (string) $teacherId], 'timetables'],
            ['/assignments', ['teacher_id' => (string) $teacherId, 'subject_id' => (string) $subjectId, 'class_id' => (string) $classId, 'weekly_periods' => '2'], 'teacher_assignments'],
            ['/welfare/discipline', ['student_id' => (string) $studentId, 'incident_date' => '2026-11-03', 'title' => 'Forbidden', 'description' => 'Forbidden'], 'disciplinary_records'],
            ['/welfare/health', ['student_id' => (string) $studentId, 'record_type' => 'clinic_visit', 'date_logged' => '2026-11-03', 'title' => 'Forbidden', 'details' => 'Forbidden'], 'health_records'],
        ];
        foreach ($denials as [$path, $payload, $table]) {
            $payload['_csrf_token'] = $limitedCsrf;
            $before = $count($table);
            same(403, $limited->post($path, $payload)['status'], 'Limited user is denied POST ' . $path);
            same($before, $count($table), 'Denied POST ' . $path . ' persisted nothing');
        }

        // Settings and module toggling update rather than insert, so counting
        // rows would prove nothing: assert the value itself did not change.
        same(403, $limited->post('/settings/profile', ['name' => 'Forbidden School', 'name_ar' => 'ممنوع', '_csrf_token' => $limitedCsrf])['status'], 'Limited user is denied POST /settings/profile');
        ok($scalar('SELECT name FROM schools ORDER BY id LIMIT 1') !== 'Forbidden School', 'Denied profile save changed nothing');

        if ($libraryKey !== '') {
            same(403, $limited->post('/settings/modules/' . $libraryKey . '/toggle', ['enable' => '1', '_csrf_token' => $limitedCsrf])['status'], 'Limited user is denied POST /settings/modules/{key}/toggle');
            same('1', $scalar("SELECT is_enabled FROM installed_modules WHERE module_key = 'library'"), 'Denied module toggle changed nothing');
        }
    }

    // -------------------------------------- health records are a distinct gate
    // REQ-8.4 / REQ-F.1: health is minimum-data and restricted. A teacher holds
    // welfare.view for behaviour and support plans; that must not unlock a
    // child's medical record. The health officer can read it; the teacher cannot.
    http_out();
    http_out('Health records are gated separately from welfare');

    $teacherRoleId = (int) $scalar("SELECT id FROM roles WHERE code = 'teacher'");
    $healthRoleId = (int) $scalar("SELECT id FROM roles WHERE code = 'health_officer'");
    ok($teacherRoleId > 0 && $healthRoleId > 0, 'The teacher and health officer roles exist');
    $teacherUsername = 'http-teacher-' . strtolower(bin2hex(random_bytes(3)));
    $healthUsername = 'http-health-' . strtolower(bin2hex(random_bytes(3)));
    $insertBoundaryUser = $pdo->prepare(
        'INSERT INTO users (school_id, username, password_hash, full_name, role_id, is_active, created_at, updated_at)
         VALUES (1, ?, ?, ?, ?, 1, NOW(), NOW())'
    );
    $insertBoundaryUser->execute([$teacherUsername, password_hash($password, PASSWORD_DEFAULT), 'HTTP Teacher', $teacherRoleId]);
    $insertBoundaryUser->execute([$healthUsername, password_hash($password, PASSWORD_DEFAULT), 'HTTP Health Officer', $healthRoleId]);

    $teacher = new Browser($base, 'teacher-boundary');
    $teacherToken = $teacher->csrf($teacher->get('/login')['body']);
    same(302, $teacher->post('/login', ['username' => $teacherUsername, 'password' => $password, '_csrf_token' => (string) $teacherToken])['status'], 'The teacher can sign in');
    same(200, $teacher->get('/welfare/discipline')['status'], 'The teacher can open the discipline area (welfare.view)');
    same(403, $teacher->get('/welfare/health')['status'], 'The teacher is denied the health register (health.view)');
    $profileStudent = (int) $scalar("SELECT student_id FROM health_records WHERE title = 'HTTP Active Allergy' ORDER BY id DESC LIMIT 1");
    ok($profileStudent > 0, 'A learner with a medical entry is available for the profile check');
    $teacherProfile = $teacher->get('/students/' . $profileStudent);
    same(200, $teacherProfile['status'], 'The teacher can still open the learner profile (students.view)');
    ok(!str_contains($teacherProfile['body'], 'HTTP Active Allergy'), 'The profile does not render a medical title to a teacher without health.view');
    ok(!str_contains($teacherProfile['body'], 'Active medical detail'), 'The profile does not render medical details to a teacher without health.view');

    $officer = new Browser($base, 'health-officer-boundary');
    $officerToken = $officer->csrf($officer->get('/login')['body']);
    same(302, $officer->post('/login', ['username' => $healthUsername, 'password' => $password, '_csrf_token' => (string) $officerToken])['status'], 'The health officer can sign in');
    same(200, $officer->get('/welfare/health')['status'], 'The health officer can open the health register (health.view)');
    $officerProfile = $officer->get('/students/' . $profileStudent);
    same(200, $officerProfile['status'], 'The health officer can open the same learner profile');
    ok(str_contains($officerProfile['body'], 'HTTP Active Allergy'), 'The health officer sees the medical entry on the profile');

    // ------------------------------------- adversarial access on new surfaces
    // Article 6/9/10 opened three new learner-scoped routes. Each one must be
    // closed to a guardian session and to an anonymous visitor, and must not
    // become an object-reference hole: a guardian guessing another learner's
    // id gets the same denial as an existing child.
    http_out();
    http_out('Adversarial access: track change, inclusion and Article 10 case file');

    $guardianRoleId = (int) $scalar("SELECT id FROM roles WHERE code = 'parent'");
    ok($guardianRoleId > 0, 'The parent/guardian role exists');
    $guardianUsername = 'http-guardian-' . strtolower(bin2hex(random_bytes(3)));
    $insertBoundaryUser->execute([$guardianUsername, password_hash($password, PASSWORD_DEFAULT), 'HTTP Guardian User', $guardianRoleId]);
    $guardianUserId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO guardians (full_name, phone, relationship_type, created_at, updated_at)
                 VALUES ('HTTP Boundary Guardian', '0109999999', 'father', NOW(), NOW())");
    $boundaryGuardianId = (int) $pdo->lastInsertId();
    $pdo->exec("UPDATE guardians SET user_id = {$guardianUserId} WHERE id = {$boundaryGuardianId}");
    $pdo->exec("INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, is_emergency, can_pickup, receives_reports, created_at)
                 VALUES ({$studentId}, {$boundaryGuardianId}, 'father', 1, 0, 0, 1, NOW())");

    $guardian = new Browser($base, 'guardian-boundary');
    $guardianToken = $guardian->csrf($guardian->get('/login')['body']);
    same(302, $guardian->post('/login', ['username' => $guardianUsername, 'password' => $password, '_csrf_token' => (string) $guardianToken])['status'], 'The guardian can sign in');
    same(403, $guardian->get('/students/' . $studentId . '/exceptions')['status'], 'A guardian is denied the Article 10 case file');
    same(403, $guardian->get('/students/999999/exceptions')['status'], 'A guardian cannot probe another learner case file by id');
    same(403, $guardian->get('/students/' . $studentId . '/track-change')['status'], 'A guardian is denied the track-change screen');
    same(403, $guardian->get('/students/999999/track-change')['status'], 'A guardian cannot probe another learner track change');
    $csrfless = $guardian->post('/students/' . $studentId . '/inclusion', ['inclusion_category' => 'blind']);
    ok(in_array($csrfless['status'], [403, 419], true), 'A CSRF-less inclusion POST is refused (' . $csrfless['status'] . ')');
    same(0, (int) $scalar("SELECT COUNT(*) FROM student_track_changes WHERE student_id = {$studentId}"), 'No track change was written by the refused requests');
    same('none', (string) $scalar("SELECT inclusion_category FROM students WHERE id = {$studentId}"), 'The refused request did not change the inclusion category');

    $anonymous = new Browser($base, 'anonymous-boundary');
    same(302, $anonymous->get('/students/' . $studentId . '/exceptions')['status'], 'An anonymous visitor is redirected to sign in');
    same(403, $teacher->get('/finance')['status'], 'The teacher is denied the finance module');

    // ----------------------------------------------------- backup round-trip
    // A child process is essential here: this parent bootstrapped against the
    // real development config before creating the throwaway database, while
    // the child receives NIZAM_DATA_PATH and therefore exercises services
    // against the exact same isolated database as the HTTP server.
    http_out();
    http_out('Backup and restore integrity');
    $roundtripEnv = $env;
    $roundtripEnv['NIZAM_HTTP_TEST'] = '1';
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $roundtripProcess = proc_open(
        [PHP_BINARY, $root . '/tests/http/backup-roundtrip.php'],
        $descriptors,
        $roundtripPipes,
        $root,
        $roundtripEnv
    );
    $roundtripStatus = -1;
    $roundtripOutput = '';
    $roundtripError = '';
    if (is_resource($roundtripProcess)) {
        fclose($roundtripPipes[0]);
        $roundtripOutput = (string) stream_get_contents($roundtripPipes[1]);
        $roundtripError = (string) stream_get_contents($roundtripPipes[2]);
        fclose($roundtripPipes[1]);
        fclose($roundtripPipes[2]);
        $roundtripStatus = proc_close($roundtripProcess);
    }
    same(0, $roundtripStatus, 'Backup/restore child process completes' . ($roundtripError !== '' ? ': ' . trim($roundtripError) : ''));
    ok(str_contains($roundtripOutput, 'PASS: backup and restore round-trip'), 'Backup checksum, tamper rejection, and restore assertions pass');
    ok((int) $scalar("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'admin' AND u.is_active = 1") > 0, 'Restored database retains an active administrator');

    // -------------------------------------------------------- live search
    // Seed a known, disposable data set after the restore round-trip: two
    // students with distinguishable names, a 25-row backup history whose
    // matching row sits on page 2, and mark/report fixtures for the
    // server-side filters. This block is the only test that mutates these
    // tables deliberately, and only in the throwaway database.
    http_out();
    http_out('Live search: full-history and server-side filtering');

    $fixtureClass = $pdo->query('SELECT id, grade_id, academic_year_id FROM classes ORDER BY id LIMIT 1')->fetch();
    if ($fixtureClass === false) {
        fwrite(STDERR, "BLOCKED: live-search fixtures need one class.\n");
        exit(2);
    }
    $classId = (int) $fixtureClass['id'];
    $fixtureYear = (int) $fixtureClass['academic_year_id'];
    $fixtureGrade = (int) $fixtureClass['grade_id'];

    $pdo->exec("DELETE FROM attendance_records WHERE student_id IN (SELECT id FROM students WHERE student_code LIKE 'QA-LIVE-%')");
    $pdo->exec("DELETE FROM exam_scores WHERE student_id IN (SELECT id FROM students WHERE student_code LIKE 'QA-LIVE-%')");
    $pdo->exec("DELETE FROM student_enrollments WHERE student_id IN (SELECT id FROM students WHERE student_code LIKE 'QA-LIVE-%')");
    $pdo->exec("DELETE FROM students WHERE student_code LIKE 'QA-LIVE-%'");
    $pdo->exec('DELETE FROM backups');

    $insertStudent = $pdo->prepare(
        'INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
         VALUES (:code, :name, :gender, :dob, :religion, \'active\')'
    );
    $insertStudent->execute(['code' => 'QA-LIVE-0001', 'name' => 'Live Search Alpha', 'gender' => 'm', 'dob' => '2012-01-01', 'religion' => 'muslim']);
    $alphaId = (int) $pdo->lastInsertId();
    $insertStudent->execute(['code' => 'QA-LIVE-0002', 'name' => 'Live Search Beta', 'gender' => 'f', 'dob' => '2012-02-02', 'religion' => 'christian']);
    $betaId = (int) $pdo->lastInsertId();

    $insertEnrollment = $pdo->prepare(
        "INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
         VALUES (?, ?, ?, ?, '2026-09-01', 'active')"
    );
    $insertEnrollment->execute([$alphaId, $fixtureYear, $fixtureGrade, $classId]);
    $insertEnrollment->execute([$betaId, $fixtureYear, $fixtureGrade, $classId]);
    // Forty matching rows make two complete 20-row filtered pages for the
    // browser pagination check. A partial last page can shorten the document
    // and force the browser to clamp scrollY even when the application
    // correctly restores it.
    for ($fixture = 1; $fixture <= 40; $fixture++) {
        $insertStudent->execute([
            'code' => sprintf('QA-LIVE-PAGE-%02d', $fixture),
            'name' => sprintf('Pagination Student %02d', $fixture),
            'gender' => $fixture % 2 === 0 ? 'f' : 'm',
            'dob' => '2012-03-03',
            'religion' => 'muslim',
        ]);
        $insertEnrollment->execute([(int) $pdo->lastInsertId(), $fixtureYear, $fixtureGrade, $classId]);
    }

    $insertAttendance = $pdo->prepare(
        "INSERT INTO attendance_records (academic_year_id, class_id, student_id, record_date, status)
         VALUES (?, ?, ?, '2026-11-03', ?)"
    );
    $insertAttendance->execute([$fixtureYear, $classId, $alphaId, 'present']);
    $insertAttendance->execute([$fixtureYear, $classId, $betaId, 'late']);

    if ($examId > 0 && $subjectId > 0) {
        $insertScore = $pdo->prepare('INSERT INTO exam_scores (exam_id, student_id, subject_id, score) VALUES (?, ?, ?, ?)');
        $insertScore->execute([$examId, $alphaId, $subjectId, 88.00]);
        $insertScore->execute([$examId, $betaId, $subjectId, 72.00]);
    }

    $insertBackup = $pdo->prepare(
        "INSERT INTO backups (filename, file_size, type, status, created_by, notes, created_at)
         VALUES (?, ?, 'auto', 'success', NULL, 'Nightly fixture', ?)"
    );
    for ($night = 1; $night <= 24; $night++) {
        $insertBackup->execute([
            sprintf('nightly-backup-2026-01-%02d.sql', $night),
            1024 * $night,
            sprintf('2026-01-%02d 02:00:00', $night),
        ]);
    }
    $pdo->prepare(
        "INSERT INTO backups (filename, file_size, type, status, created_by, notes, created_at)
         VALUES ('needle-backup-2026-02-01.sql', 4096, 'manual', 'success', NULL, 'Only reachable through search', '2020-01-01 02:00:00')"
    )->execute();

    $studentSearch = $admin->get('/students?q=Live+Search+Alpha');
    same(200, $studentSearch['status'], 'Student search responds');
    ok(str_contains($studentSearch['body'], 'Live Search Alpha') && !str_contains($studentSearch['body'], 'Live Search Beta'), 'Student search filters on the server');
    $studentSearchLower = $admin->get('/students?q=live+search+alpha');
    ok(str_contains($studentSearchLower['body'], 'Live Search Alpha'), 'Student search is case-insensitive on the server');

    $backupPage = $admin->get('/backups');
    ok(!str_contains($backupPage['body'], 'needle-backup-2026-02-01.sql'), 'Backup page 1 does not contain the older matching row');
    $backupSearch = $admin->get('/backups?q=needle');
    same(200, $backupSearch['status'], 'Backup search responds');
    ok(str_contains($backupSearch['body'], 'needle-backup-2026-02-01.sql'), 'Backup search reaches a row that lives on a later pagination page');
    ok(str_contains($backupSearch['body'], 'value="needle"'), 'Backup search keeps the term in the field');
    $backupNoMatch = $admin->get('/backups?q=zzz-no-such-backup');
    ok(str_contains($backupNoMatch['body'], 'n-empty') && !str_contains($backupNoMatch['body'], 'needle-backup-2026-02-01.sql'), 'Backup search shows an explicit no-match state');
    $backupPaged = $admin->get('/backups?q=nightly');
    ok(str_contains($backupPaged['body'], 'page=2') && str_contains($backupPaged['body'], 'q=nightly'), 'Filtered backup pagination keeps the search term');

    $attendanceUrl = '/attendance/report?class_id=' . $classId . '&from=2026-11-01&to=2026-11-30';
    $attendanceAll = $admin->get($attendanceUrl);
    ok(str_contains($attendanceAll['body'], 'Live Search Alpha') && str_contains($attendanceAll['body'], 'Live Search Beta'), 'Attendance report lists the class rows');
    $attendanceFiltered = $admin->get($attendanceUrl . '&q=Alpha');
    ok(str_contains($attendanceFiltered['body'], 'Live Search Alpha') && !str_contains($attendanceFiltered['body'], 'Live Search Beta'), 'Attendance report filters on the server by q');
    $attendanceNoMatch = $admin->get($attendanceUrl . '&q=zzz-no-such-student');
    ok(str_contains($attendanceNoMatch['body'], 'n-empty') && !str_contains($attendanceNoMatch['body'], 'Live Search Alpha'), 'Attendance report shows an explicit no-match state');

    if ($examId > 0 && $subjectId > 0) {
        $rankingAll = $admin->get('/exams/ranking?class_id=' . $classId);
        ok(str_contains($rankingAll['body'], 'Live Search Alpha') && str_contains($rankingAll['body'], 'Live Search Beta'), 'Class ranking lists the scored students');
        $rankingFiltered = $admin->get('/exams/ranking?class_id=' . $classId . '&q=Beta');
        ok(str_contains($rankingFiltered['body'], 'Live Search Beta') && !str_contains($rankingFiltered['body'], 'Live Search Alpha'), 'Class ranking filters on the server by q');
    }

    $activeYear = (int) $scalar('SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1');
    $religionReport = $admin->get('/reports/religion?year=' . $activeYear);
    ok(str_contains($religionReport['body'], 'id="report-table"'), 'Religion report renders its table');
    $religionNoMatch = $admin->get('/reports/religion?year=' . $activeYear . '&q=zzz-no-such-cell');
    ok(!str_contains($religionNoMatch['body'], 'id="report-table"'), 'Report search filters the table on the server');
    ok(str_contains($religionNoMatch['body'], 'name="q"'), 'Report search keeps its field available after a no-match term');

    // ------------------------------------------------------- Document engine
    // The engine is verified through the real router, the real permission
    // chain and the real data: the same records the pages show, rendered into
    // independent documents and genuinely checked as PDF/XLSX/PNG/ZIP.
    http_out();
    http_out('Document engine');

    $studentsPage = $admin->get('/students');
    ok(str_contains($studentsPage['body'], 'data-document-export') && str_contains($studentsPage['body'], 'data-doc-key="students"'), 'Student register renders the shared export menu');
    ok(!str_contains($studentsPage['body'], 'data-print-report'), 'Student register carries no legacy print hook');

    $timetableView = $admin->get('/timetable?class_id=' . $classId);
    ok(str_contains($timetableView['body'], 'data-doc-key="timetable-class"'), 'Class timetable offers its own document export');
    ok(str_contains($timetableView['body'], 'data-doc-bulk="1"'), 'Class timetable offers bulk export of all class timetables');

    $bulkOptions = $admin->get('/documents/students/capabilities');
    same(200, $bulkOptions['status'], 'Bulk options endpoint responds');
    $bulkGroups = json_decode($bulkOptions['body'], true);
    ok(is_array($bulkGroups['bulk']['groups'] ?? null) && $bulkGroups['bulk']['groups'] !== [], 'Bulk options list real export groups');
    ok(($bulkGroups['bulk']['groups'][0]['count'] ?? 0) > 0, 'Bulk options report the real record count of each group');
    ok(count($bulkGroups['formats'] ?? []) === 5, 'Capabilities offer every download format to the menu');
    ok(($bulkGroups['print']['key'] ?? '') === 'print', 'Capabilities describe the direct print action');

    $docPage = $admin->get('/documents/timetable-class?class_id=' . $classId);
    same(200, $docPage['status'], 'Class timetable document renders over HTTP');
    ok(str_contains($docPage['body'], 'doc-page'), 'The document renders its own A4 pages');
    ok((bool) preg_match('/صفحة 1|page 1 of/iu', $docPage['body']), 'The document numbers its own pages');
    ok(!str_contains($docPage['body'], 'nizam-sidebar') && !str_contains($docPage['body'], 'data-document-export'), 'The document contains no application chrome');
    ok(!str_contains($docPage['body'], '/assets/js/app.js'), 'The document loads no application script');

    $studentsDoc = $admin->get('/documents/students?q=Live+Search+Alpha');
    same(200, $studentsDoc['status'], 'Student register document renders');
    ok(str_contains($studentsDoc['body'], 'Live Search Alpha') && !str_contains($studentsDoc['body'], 'Live Search Beta'), 'The document respects the on-screen filter');

    $pdfExport = $admin->get('/documents/students/export/pdf?q=Live+Search+Alpha');
    same(200, $pdfExport['status'], 'Student register PDF export responds');
    ok(str_starts_with($pdfExport['body'], '%PDF-'), 'Student register export is a real PDF');
    ok(strlen($pdfExport['body']) > 5000, 'The PDF has real content');
    ok(str_contains(implode("\n", $pdfExport['headers']), 'application/pdf'), 'The PDF is served with the PDF content type');

    $xlsxExport = $admin->get('/documents/students/export/xlsx?q=Live+Search+Alpha');
    same(200, $xlsxExport['status'], 'Student register Excel export responds');
    ok(str_starts_with($xlsxExport['body'], "PK"), 'Excel export is a real xlsx archive, not a renamed CSV');

    $xlsxPath = $tempPath . '/document-check.xlsx';
    file_put_contents($xlsxPath, $xlsxExport['body']);
    $workbook = new ZipArchive();
    $openedXlsx = $workbook->open($xlsxPath) === true;
    ok($openedXlsx, 'The xlsx opens as a valid OOXML package');
    if ($openedXlsx) {
        $workbookXml = (string) $workbook->getFromName('xl/workbook.xml');
        $sheetXml = (string) $workbook->getFromName('xl/worksheets/sheet1.xml');
        $sharedXml = (string) $workbook->getFromName('xl/sharedStrings.xml');
        ok(str_contains($workbookXml . $sheetXml . $sharedXml, 'Live Search Alpha'), 'The workbook contains the exported records');
        ok($workbook->getFromName('xl/styles.xml') !== false, 'The workbook carries its stylesheet (formatting, not a data dump)');
        $workbook->close();
    }

    $pngExport = $admin->get('/documents/timetable-class/export/png?class_id=' . $classId . '&scale=2');
    same(200, $pngExport['status'], 'Class timetable PNG export responds');
    ok(str_starts_with($pngExport['body'], "\x89PNG"), 'PNG export is a real image');
    $pngSize = @getimagesizefromstring($pngExport['body']);
    ok(is_array($pngSize) && $pngSize[0] >= 1900 && $pngSize[1] >= 1300, 'The PNG is a full-page render at 2x (' . (is_array($pngSize) ? $pngSize[0] . 'x' . $pngSize[1] : 'no dimensions') . ')');

    $jobStart = $admin->get('/documents/bulk/start?key=timetable-class&class_id=' . $classId . '&group=classes&bulk_format=pdf');
    $job = json_decode($jobStart['body'], true);
    ok(!empty($job['token']) && ($job['total'] ?? 0) > 0, 'Bulk export starts a job with a real document count');
    $steps = 0;
    $lastStep = null;
    while (!empty($job['token']) && $steps < 40) {
        $lastStep = json_decode($admin->get('/documents/bulk/' . $job['token'] . '/step')['body'], true);
        $steps++;
        if (!empty($lastStep['complete'])) {
            break;
        }
    }
    ok(($lastStep['done'] ?? 0) === ($job['total'] ?? -1), 'Bulk export reports every document as completed');
    ok(($lastStep['failed'] ?? 1) === 0, 'No document failed inside the bulk run');

    $zipDownload = $admin->get('/documents/bulk/' . $job['token'] . '/download');
    same(200, $zipDownload['status'], 'Bulk archive downloads');
    ok(str_starts_with($zipDownload['body'], "PK"), 'Bulk export produces a real ZIP archive');
    $zipPath = $tempPath . '/document-check.zip';
    file_put_contents($zipPath, $zipDownload['body']);
    $archive = new ZipArchive();
    if ($archive->open($zipPath) === true) {
        $names = [];
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $names[] = (string) $archive->getNameIndex($i);
        }
        $archive->close();
        $pdfEntries = array_values(array_filter($names, static fn (string $name): bool => str_ends_with($name, '.pdf')));
        ok(count($pdfEntries) === ($job['total'] ?? 0), 'The archive contains one document per exported entity');
        ok(count($names) === count($pdfEntries) + 2, 'The archive also carries its README and manifest');
        ok(str_contains(implode(' ', $names), 'README.txt') && str_contains(implode(' ', $names), 'manifest.csv'), 'The archive documents itself');
        ok(str_contains(implode(' ', $pdfEntries), 'NIZAM_Export'), 'The archive is organised in a named export folder');
    } else {
        ok(false, 'The bulk ZIP opens as a valid archive');
    }

    $reportCard = $admin->get('/exams/report-card/' . $alphaId);
    same(200, $reportCard['status'], 'Report card is served by the document engine');
    ok(str_starts_with($reportCard['body'], '%PDF-'), 'Report card is a real PDF');

    same(302, $anon->get('/documents/students/export/pdf')['status'], 'An unauthenticated export is refused');
    same(302, $anon->get('/documents/students')['status'], 'An unauthenticated document view is refused');

    // The browser pass proves what the HTTP assertions cannot: typing with no
    // Enter, a partial region update (no navigation), URL synchronisation,
    // refresh restoration and no-match states on the real rendered screens.
    http_out();
    http_out('Live search in a real browser');
    $browserArgs = [
        'node',
        $root . '/tests/live-search-browser.js',
        '--base=' . $base,
        '--user=http_admin',
        '--password=' . $password,
        '--class=' . $classId,
    ];
    $browserDescriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $browserProcess = proc_open($browserArgs, $browserDescriptors, $browserPipes, $root, $env);
    $browserStatus = -1;
    $browserOutput = '';
    $browserError = '';
    if (is_resource($browserProcess)) {
        fclose($browserPipes[0]);
        $browserOutput = (string) stream_get_contents($browserPipes[1]);
        $browserError = (string) stream_get_contents($browserPipes[2]);
        fclose($browserPipes[1]);
        fclose($browserPipes[2]);
        $browserStatus = proc_close($browserProcess);
    }
    if ($browserOutput !== '') {
        http_out(rtrim($browserOutput));
    }
    if ($browserError !== '') {
        http_out(rtrim($browserError));
    }
    same(0, $browserStatus, 'The browser pass enforces no-Enter typing, URL refresh and no-match states');

    // ------------------------------------------------------- Executive Office
    // The module is exercised through the real router, permission middleware,
    // CSRF protection and private-file controller, not by calling services.
    http_out();
    http_out('Executive Office: documents and delegated authority');

    same(302, $anon->get('/executive')['status'], 'Unauthenticated GET /executive redirects to login');
    same(200, $admin->get('/executive')['status'], 'Admin can load the Executive overview');
    same(302, $anon->get('/executive/approvals')['status'], 'Unauthenticated GET /executive/approvals redirects to login');
    same(200, $admin->get('/executive/approvals')['status'], 'Admin can load the approval centre');
    $approvalsPage = $admin->get('/executive/approvals');
    // Language-neutral marker: the page is exercised in both locales elsewhere,
    // so this asserts that the approval view itself rendered.
    ok(str_contains($approvalsPage['body'], 'n-exec-queue-summary'), 'The approval centre renders its queue summary');
    ok(str_contains($approvalsPage['body'], 'href="/executive/approvals"'), 'The Executive subnav links to the approval centre');
    same(302, $anon->get('/executive/requests')['status'], 'Unauthenticated GET /executive/requests redirects to login');
    $requestsPage = $admin->get('/executive/requests');
    same(200, $requestsPage['status'], 'Admin can load the administrative request register');
    same(0, preg_match('/\b(Fatal error|Warning:|Notice:|Undefined variable|Undefined array key|SQLSTATE)\b/', $requestsPage['body']), 'Administrative request register renders without PHP or SQL diagnostics');
    same(302, $anon->get('/executive/setup')['status'], 'Unauthenticated GET /executive/setup redirects to login');
    $setupPage = $admin->get('/executive/setup');
    same(200, $setupPage['status'], 'Admin can load the guided setup wizard');
    ok(str_contains($setupPage['body'], 'n-setup-steps'), 'Guided setup renders its stage rail');
    same(200, $admin->get('/executive/setup?step=review')['status'], 'Every guided setup stage is reachable directly');
    same(200, $admin->get('/executive/documents')['status'], 'Admin can load the document register');

    $documentsPage = $admin->get('/executive/documents');
    $docToken = $admin->csrf($documentsPage['body']);
    ok($docToken !== null, 'Executive document form carries a CSRF token');

    $pdfBytes = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    $upload = $admin->upload('/executive/documents', 'file', 'http-executive-policy.pdf', $pdfBytes, [
        'title' => 'HTTP Executive Policy',
        'description' => 'Temporary document created by the HTTP pipeline suite.',
        'category' => 'policy',
        'confidentiality' => 'normal',
        '_csrf_token' => (string) $docToken,
    ]);
    same(302, $upload['status'], 'POST /executive/documents redirects after upload');
    $documentId = (int) $scalar("SELECT id FROM executive_documents WHERE title = 'HTTP Executive Policy' LIMIT 1");
    ok($documentId > 0, 'Uploaded Executive document is retrievable');
    same('active', $scalar("SELECT status FROM executive_documents WHERE id = {$documentId}"), 'Uploaded Executive document is active');
    same(1, (int) $scalar("SELECT COUNT(*) FROM executive_document_versions WHERE document_id = {$documentId}"), 'Uploaded Executive document has one version');
    $storedName = $scalar("SELECT stored_name FROM executive_document_versions WHERE document_id = {$documentId} ORDER BY version_no DESC LIMIT 1");
    ok(str_starts_with($storedName, 'executive_documents/'), 'Executive document bytes use a generated private name');
    ok(is_file($tempPath . '/storage/uploads/' . $storedName), 'Executive document bytes live under the private data path');
    ok(!is_file($root . '/storage/uploads/' . $storedName), 'Executive document bytes did not leak into the repository');

    // Upload safety: the bytes decide the type, the stored name is generated,
    // and a path-looking original name is reduced to a basename.
    $documentsBefore = $count('executive_documents');
    $freshDocToken = (string) $admin->csrf($admin->get('/executive/documents')['body']);
    same(302, $admin->upload('/executive/documents', 'file', 'payload.php', '<?php echo "owned"; ?>', [
        'title' => 'HTTP Refused Executable', 'description' => 'Must never be stored.', 'category' => 'policy',
        'confidentiality' => 'normal', '_csrf_token' => $freshDocToken,
    ])['status'], 'An executable upload is answered, not crashed');
    same($documentsBefore, $count('executive_documents'), 'An executable upload created no document');
    same(302, $admin->upload('/executive/documents', 'file', 'renamed.pdf', '<?php echo "owned"; ?>', [
        'title' => 'HTTP Refused Spoof', 'description' => 'Must never be stored.', 'category' => 'policy',
        'confidentiality' => 'normal', '_csrf_token' => $freshDocToken,
    ])['status'], 'A PDF extension does not make PHP content acceptable');
    same($documentsBefore, $count('executive_documents'), 'A MIME-spoofed upload created no document');

    same(302, $admin->upload('/executive/documents', 'file', 'shell.php', $pdfBytes, [
        'title' => 'HTTP Neutralised Extension', 'description' => 'Valid bytes with an executable name.', 'category' => 'policy',
        'confidentiality' => 'normal', '_csrf_token' => $freshDocToken,
    ])['status'], 'Valid PDF bytes with an executable name are accepted');
    $neutralisedStored = (string) $scalar("SELECT v.stored_name FROM executive_document_versions v JOIN executive_documents d ON d.id = v.document_id WHERE d.title = 'HTTP Neutralised Extension' ORDER BY v.id DESC LIMIT 1");
    ok(str_ends_with($neutralisedStored, '.pdf'), 'The stored extension follows the sniffed type, not the client name [' . $neutralisedStored . ']');
    ok(!str_ends_with($neutralisedStored, '.php'), 'No executable extension is ever written');

    same(302, $admin->upload('/executive/documents', 'file', '../../outside.pdf', $pdfBytes, [
        'title' => 'HTTP Traversal Policy', 'description' => 'A path-like original name.', 'category' => 'policy',
        'confidentiality' => 'normal', '_csrf_token' => $freshDocToken,
    ])['status'], 'A path-like original filename is accepted only as metadata');
    $traversalTitleId = (int) $scalar("SELECT id FROM executive_documents WHERE title = 'HTTP Traversal Policy' ORDER BY id DESC LIMIT 1");
    $traversalStored = (string) $scalar("SELECT stored_name FROM executive_document_versions WHERE document_id = {$traversalTitleId} ORDER BY id DESC LIMIT 1");
    ok(preg_match('#^executive_documents/[a-f0-9]{32}\.pdf$#', $traversalStored) === 1, 'The stored name is generated and cannot contain a path');
    ok(!str_contains($traversalStored, '..'), 'The stored name carries no traversal token');
    ok(!is_file($root . '/outside.pdf') && !is_file($tempPath . '/storage/outside.pdf'), 'No file is written outside the uploads directory');
    same('outside.pdf', (string) $scalar("SELECT original_name FROM executive_document_versions WHERE document_id = {$traversalTitleId} ORDER BY id DESC LIMIT 1"), 'The original name is reduced to its basename');

    $show = $admin->get('/executive/documents/' . $documentId);
    same(200, $show['status'], 'Executive document detail renders');
    ok(str_contains($show['body'], 'HTTP Executive Policy'), 'Executive document detail shows the record title');

    $download = $admin->get('/executive/documents/' . $documentId . '/download');
    same(200, $download['status'], 'Latest Executive document download responds');
    same($pdfBytes, $download['body'], 'Latest Executive download returns the stored bytes');
    $downloadHeaders = implode("\n", $download['headers']);
    ok(stripos($downloadHeaders, 'Content-Type: application/pdf') !== false, 'Executive download uses the stored MIME type');
    ok(stripos($downloadHeaders, 'Content-Disposition: attachment') !== false, 'Executive download is served as an attachment');
    ok(str_contains($downloadHeaders, 'http-executive-policy.pdf'), 'Executive download keeps the original filename');
    same(404, $admin->get('/executive/documents/' . $documentId . '/download?version=99')['status'], 'A missing Executive document version returns 404');

    $versionToken = $admin->csrf($admin->get('/executive/documents/' . $documentId)['body']);
    $csvBytes = "id,name\n1,first\n";
    $versionUpload = $admin->upload('/executive/documents/' . $documentId . '/version', 'file', 'http-executive-update.csv', $csvBytes, [
        '_csrf_token' => (string) $versionToken,
    ]);
    same(302, $versionUpload['status'], 'POST /executive/documents/{id}/version redirects');
    same(2, (int) $scalar("SELECT COUNT(*) FROM executive_document_versions WHERE document_id = {$documentId}"), 'Second Executive document version is recorded');
    same($csvBytes, $admin->get('/executive/documents/' . $documentId . '/download?version=2')['body'], 'Versioned Executive download returns the second version bytes');

    $archiveToken = $admin->csrf($admin->get('/executive/documents/' . $documentId)['body']);
    same(302, $admin->post('/executive/documents/' . $documentId . '/archive', ['_csrf_token' => (string) $archiveToken])['status'], 'POST /executive/documents/{id}/archive redirects');
    same('archived', $scalar("SELECT status FROM executive_documents WHERE id = {$documentId}"), 'Executive document archive status is persisted');
    ok(!str_contains($admin->get('/executive/documents?status=active')['body'], 'HTTP Executive Policy'), 'Archived Executive document is absent from the active register');
    $restoreToken = $admin->csrf($admin->get('/executive/documents/' . $documentId)['body']);
    same(302, $admin->post('/executive/documents/' . $documentId . '/restore', ['_csrf_token' => (string) $restoreToken])['status'], 'POST /executive/documents/{id}/restore redirects');
    same('active', $scalar("SELECT status FROM executive_documents WHERE id = {$documentId}"), 'Executive document restore status is persisted');

    $configPage = $admin->get('/executive/configuration');
    same(200, $configPage['status'], 'Admin can load Executive configuration');
    $configToken = $admin->csrf($configPage['body']);
    $positionId = (int) $scalar('SELECT id FROM executive_positions WHERE is_active = 1 ORDER BY position_rank, id LIMIT 1');
    $adminUserId = (int) $scalar("SELECT id FROM users WHERE username = 'http_admin' LIMIT 1");
    $limitedUserId = (int) $scalar("SELECT id FROM users WHERE username = 'http_limited' LIMIT 1");
    ok($positionId > 0 && $adminUserId > 0 && $limitedUserId > 0, 'Executive delegation fixtures resolve a position and both accounts');

    same(302, $admin->post('/executive/configuration/memberships', [
        'user_id' => (string) $adminUserId,
        'position_id' => (string) $positionId,
        'starts_on' => date('Y-m-d'),
        'status' => 'active',
        'notes' => 'HTTP suite administrator membership',
        '_csrf_token' => (string) $configToken,
    ])['status'], 'Admin Executive membership can be created through configuration');
    same(302, $admin->post('/executive/configuration/memberships', [
        'user_id' => (string) $limitedUserId,
        'position_id' => (string) $positionId,
        'starts_on' => date('Y-m-d'),
        'status' => 'active',
        'notes' => 'HTTP suite delegate membership',
        '_csrf_token' => (string) $configToken,
    ])['status'], 'Delegate Executive membership can be created through configuration');
    $adminMembershipId = (int) $scalar("SELECT id FROM executive_memberships WHERE user_id = {$adminUserId} AND status = 'active' ORDER BY id DESC LIMIT 1");
    $limitedMembershipId = (int) $scalar("SELECT id FROM executive_memberships WHERE user_id = {$limitedUserId} AND status = 'active' ORDER BY id DESC LIMIT 1");
    ok($adminMembershipId > 0 && $limitedMembershipId > 0, 'Both Executive memberships are retrievable');

    // ----------------------------------- Memberships: edit path and activation
    http_out();
    http_out('Executive Office: membership editing and guided activation');

    $editPage = $admin->get('/executive/configuration/memberships/' . $adminMembershipId . '/edit');
    same(200, $editPage['status'], 'Admin can open the membership edit screen');
    ok(str_contains($editPage['body'], 'n-membership-edit'), 'Membership edit screen renders');
    ok(str_contains($editPage['body'], 'name="id" value="' . $adminMembershipId . '"'), 'Membership edit form carries the record id');
    ok(str_contains($editPage['body'], 'name="user_id" value="' . $adminUserId . '"'), 'Membership edit form keeps the appointed account fixed');
    same(302, $admin->get('/executive/configuration/memberships/999999/edit')['status'], 'A missing membership redirects back to configuration');

    $editToken = $admin->csrf($editPage['body']);
    $editStart = date('Y-m-d', strtotime('-30 days'));
    $editEnd = date('Y-m-d', strtotime('+365 days'));
    same(302, $admin->post('/executive/configuration/memberships', [
        'id' => (string) $adminMembershipId,
        'user_id' => (string) $adminUserId,
        'position_id' => (string) $positionId,
        'starts_on' => $editStart,
        'ends_on' => $editEnd,
        'status' => 'active',
        'notes' => 'HTTP suite membership updated',
        '_csrf_token' => (string) $editToken,
    ])['status'], 'POST /executive/configuration/memberships updates an existing row');
    same($editStart . '|' . $editEnd, $scalar("SELECT CONCAT(starts_on, '|', ends_on) FROM executive_memberships WHERE id = {$adminMembershipId}"), 'Membership edit persists the period');
    same('HTTP suite membership updated', $scalar("SELECT notes FROM executive_memberships WHERE id = {$adminMembershipId}"), 'Membership edit persists the notes');
    same(1, (int) $scalar("SELECT COUNT(*) FROM executive_memberships WHERE user_id = {$adminUserId}"), 'Membership edit does not create a second row');

    // The same person cannot hold the same position twice in an overlapping
    // period, and a refused appointment must not change the stored row.
    same(302, $admin->post('/executive/configuration/memberships', [
        'user_id' => (string) $adminUserId,
        'position_id' => (string) $positionId,
        'starts_on' => date('Y-m-d'),
        'status' => 'active',
        'notes' => 'HTTP suite overlapping appointment',
        '_csrf_token' => (string) $editToken,
    ])['status'], 'An overlapping appointment is rejected through the shared form');
    same(1, (int) $scalar("SELECT COUNT(*) FROM executive_memberships WHERE user_id = {$adminUserId}"), 'The rejected appointment created no membership');
    same('HTTP suite membership updated', $scalar("SELECT notes FROM executive_memberships WHERE id = {$adminMembershipId}"), 'A refused appointment left the edited row unchanged');

    // Saving from the guided setup returns to its members stage, and re-saving
    // the unchanged row is not treated as a conflict with itself.
    $setupEditPage = $admin->get('/executive/configuration/memberships/' . $adminMembershipId . '/edit?from=setup');
    same(200, $setupEditPage['status'], 'The guided setup members stage can open the edit screen');
    ok(str_contains($setupEditPage['body'], 'name="redirect" value="setup"'), 'Editing from the wizard carries the return target');
    $setupSave = $admin->post('/executive/configuration/memberships', [
        'id' => (string) $adminMembershipId,
        'user_id' => (string) $adminUserId,
        'position_id' => (string) $positionId,
        'starts_on' => $editStart,
        'ends_on' => $editEnd,
        'status' => 'active',
        'notes' => 'HTTP suite membership updated',
        'redirect' => 'setup',
        '_csrf_token' => (string) $admin->csrf($setupEditPage['body']),
    ]);
    same(302, $setupSave['status'], 'Saving the membership from the wizard redirects');
    same('/executive/setup?step=members', $setupSave['location'], 'Saving the membership from the wizard returns to the members stage');
    same(1, (int) $scalar("SELECT COUNT(*) FROM executive_memberships WHERE user_id = {$adminUserId} AND position_id = {$positionId}"), 'Re-saving an unchanged membership is not a self-overlap');

    // Activation is refused server-side while a mandatory gate is closed.
    $completedAtCount = "SELECT COUNT(*) FROM settings WHERE setting_key = 'executive.setup.completed_at'";
    same(0, (int) $scalar('SELECT COUNT(*) FROM executive_departments WHERE is_active = 1'), 'Precondition: the organisation gate is still closed');
    same(302, $admin->post('/executive/setup/complete', ['_csrf_token' => (string) $configToken])['status'], 'POST /executive/setup/complete redirects');
    same(0, (int) $scalar($completedAtCount), 'Activation is refused while a mandatory gate is closed');
    ok(str_contains($admin->get('/executive/setup?step=review')['body'], 'is-blocked'), 'The review stage names the blocking gate');

    same(302, $admin->post('/executive/configuration/departments', [
        'name_en' => 'HTTP Executive Department',
        'name_ar' => 'إدارة تنفيذية للاختبار',
        'code' => 'http_exec_dept',
        'is_active' => '1',
        '_csrf_token' => (string) $configToken,
    ])['status'], 'Admin can create the department that opens the organisation gate');

    same(302, $admin->post('/executive/setup/complete', ['_csrf_token' => (string) $configToken])['status'], 'Activation POST redirects once the gate passes');
    same(1, (int) $scalar($completedAtCount), 'Activation is persisted once every gate passes');
    same((string) $adminUserId, $scalar("SELECT value FROM settings WHERE setting_key = 'executive.setup.completed_by'"), 'Activation records the activating account');
    ok(str_contains($admin->get('/executive/setup?step=review')['body'], 'n-setup-completed'), 'The wizard reports the activation');

    // The reminder lead time is a stored setting, not a hard-coded constant.
    $settingsToken = $admin->csrf($admin->get('/executive/setup?step=settings')['body']);
    same(302, $admin->post('/executive/setup/settings', ['reminder_days' => '7', '_csrf_token' => (string) $settingsToken])['status'], 'POST /executive/setup/settings saves the reminder lead time');
    same('7', $scalar("SELECT value FROM settings WHERE setting_key = 'executive.reminders.window_days'"), 'The reminder lead time is persisted');
    ok(str_contains($admin->get('/executive/setup?step=settings')['body'], 'name="reminder_days" min="1" max="30" value="7"'), 'The wizard shows the saved lead time');
    $admin->post('/executive/setup/settings', ['reminder_days' => '0', '_csrf_token' => (string) $settingsToken]);
    same('7', $scalar("SELECT value FROM settings WHERE setting_key = 'executive.reminders.window_days'"), 'An out-of-range lead time is refused and the stored value is unchanged');

    // Restore exactly the rows this block wrote. The suite already runs on a
    // throwaway database, but the check must leave no trace either way.
    $pdo->exec("DELETE FROM settings WHERE setting_key IN ('executive.setup.completed_at', 'executive.setup.completed_by', 'executive.reminders.window_days')");
    $pdo->exec("DELETE FROM executive_departments WHERE code = 'http_exec_dept'");
    same(0, (int) $scalar($completedAtCount), 'Activation state is removed after the check');

    $delegationPage = $admin->get('/executive/delegations');
    same(200, $delegationPage['status'], 'Admin can load the delegation register');
    $delegationToken = $admin->csrf($delegationPage['body']);
    same(302, $admin->post('/executive/delegations', [
        'delegator_membership_id' => (string) $adminMembershipId,
        'delegate_membership_id' => (string) $limitedMembershipId,
        'scope' => 'tasks',
        'starts_on' => date('Y-m-d'),
        'ends_on' => date('Y-m-d', strtotime('+14 days')),
        'reason' => 'HTTP suite delegated tasks',
        '_csrf_token' => (string) $delegationToken,
    ])['status'], 'POST /executive/delegations redirects');
    $delegationId = (int) $scalar('SELECT id FROM executive_delegations ORDER BY id DESC LIMIT 1');
    same('active', $scalar("SELECT status FROM executive_delegations WHERE id = {$delegationId}"), 'Delegation is active for today');
    same((string) $adminUserId, $scalar("SELECT approved_by FROM executive_delegations WHERE id = {$delegationId}"), 'Delegation records the approving office holder');
    ok(str_contains($admin->get('/executive/delegations')['body'], 'HTTP Limited'), 'Delegation appears in the register');
    same(302, $admin->post('/executive/delegations/' . $delegationId . '/revoke', [
        'reason' => 'HTTP suite revoked the delegation',
        '_csrf_token' => (string) $delegationToken,
    ])['status'], 'POST /executive/delegations/{id}/revoke redirects');
    same('revoked', $scalar("SELECT status FROM executive_delegations WHERE id = {$delegationId}"), 'Delegation revocation is persisted');

    // ---------------------------- Attaching evidence from the record itself
    // A task and a letter each take their own file in one step, through the
    // real route, permission middleware and CSRF protection.
    http_out();
    http_out('Executive Office: attaching evidence to a task and a letter');

    $taskPage = $admin->get('/executive/tasks/create');
    same(200, $taskPage['status'], 'Admin can open the task creation form');
    $taskToken = $admin->csrf($taskPage['body']);
    same(302, $admin->post('/executive/tasks', [
        'title' => 'HTTP Executive task with evidence',
        'description' => 'Temporary task created by the HTTP pipeline suite.',
        'priority' => 'normal',
        'start_on' => date('Y-m-d'),
        'due_on' => date('Y-m-d', strtotime('+7 days')),
        '_csrf_token' => (string) $taskToken,
    ])['status'], 'POST /executive/tasks redirects to the new task');
    $taskId = (int) $scalar("SELECT id FROM executive_tasks WHERE title = 'HTTP Executive task with evidence' LIMIT 1");
    ok($taskId > 0, 'The Executive task is persisted');

    $taskShow = $admin->get('/executive/tasks/' . $taskId);
    same(200, $taskShow['status'], 'The task detail renders');
    ok(str_contains($taskShow['body'], 'id="documents"'), 'The task offers a documents card');
    ok(str_contains($taskShow['body'], 'action="/executive/tasks/' . $taskId . '/attach"'), 'The task offers an attach form posting to its own route');

    $taskEvidence = "%PDF-1.4\ntask evidence through the browser pipeline\n";
    same(302, $admin->upload('/executive/tasks/' . $taskId . '/attach', 'file', 'task-evidence.pdf', $taskEvidence, [
        'title' => 'HTTP task evidence',
        'category' => 'general',
        'confidentiality' => 'normal',
        '_csrf_token' => (string) $admin->csrf($taskShow['body']),
    ])['status'], 'POST /executive/tasks/{id}/attach redirects');
    $taskDocId = (int) $scalar("SELECT id FROM executive_documents WHERE title = 'HTTP task evidence' LIMIT 1");
    ok($taskDocId > 0, 'Attaching from the task registers an executive document');
    same(1, (int) $scalar("SELECT COUNT(*) FROM executive_document_links WHERE document_id = {$taskDocId} AND entity_type = 'task' AND entity_id = {$taskId}"), 'The document is linked to the task in the same step');
    ok(str_contains($admin->get('/executive/tasks/' . $taskId)['body'], 'HTTP task evidence'), 'The attached document appears on the task afterwards');
    same($taskEvidence, $admin->get('/executive/documents/' . $taskDocId . '/download')['body'], 'The attached document can be downloaded from the register');

    $corrPage = $admin->get('/executive/correspondence');
    same(200, $corrPage['status'], 'Admin can load the correspondence register');
    same(302, $admin->post('/executive/correspondence', [
        'subject' => 'HTTP letter with its own scan',
        'direction' => 'incoming',
        'sender' => 'HTTP external sender',
        'recipient' => 'HTTP school office',
        'doc_date' => date('Y-m-d'),
        'confidentiality' => 'normal',
        'body' => 'Temporary letter created by the HTTP pipeline suite.',
        '_csrf_token' => (string) $admin->csrf($corrPage['body']),
    ])['status'], 'POST /executive/correspondence redirects to the new letter');
    $corrId = (int) $scalar("SELECT id FROM executive_correspondence WHERE subject = 'HTTP letter with its own scan' LIMIT 1");
    ok($corrId > 0, 'The letter is persisted');

    $corrShow = $admin->get('/executive/correspondence/' . $corrId);
    same(200, $corrShow['status'], 'The letter detail renders');
    ok(str_contains($corrShow['body'], 'action="/executive/correspondence/' . $corrId . '/attach"'), 'The letter offers an attach form posting to its own route');
    same(302, $admin->upload('/executive/correspondence/' . $corrId . '/attach', 'file', 'incoming-letter.txt', "Scanned letter body.\n", [
        'title' => 'HTTP letter scan',
        'category' => 'correspondence',
        'confidentiality' => 'normal',
        '_csrf_token' => (string) $admin->csrf($corrShow['body']),
    ])['status'], 'POST /executive/correspondence/{id}/attach redirects');
    $corrDocId = (int) $scalar("SELECT id FROM executive_documents WHERE title = 'HTTP letter scan' LIMIT 1");
    ok($corrDocId > 0, 'Attaching from the letter registers an executive document');
    same(1, (int) $scalar("SELECT COUNT(*) FROM executive_document_links WHERE document_id = {$corrDocId} AND entity_type = 'correspondence' AND entity_id = {$corrId}"), 'The scan is linked to the letter in the same step');
    ok(str_contains($admin->get('/executive/correspondence/' . $corrId)['body'], 'HTTP letter scan'), 'The attached scan appears on the letter afterwards');

    // Dispatch and acknowledgment are dated, one-time facts. The letter's own
    // doc_date is today, so yesterday is refused as a dispatch date.
    $corrToken = (string) $admin->csrf($corrShow['body']);
    same(302, $admin->post('/executive/correspondence/' . $corrId . '/dispatch', [
        '_csrf_token' => $corrToken,
        'dispatched_on' => date('Y-m-d', strtotime('-1 day')),
        'note' => 'Cannot precede the letter.',
    ])['status'], 'A dispatch before the letter date is refused with a redirect');
    same('', (string) $scalar("SELECT dispatched_on FROM executive_correspondence WHERE id = {$corrId}"), 'The refused dispatch date was not stored');
    same(302, $admin->post('/executive/correspondence/' . $corrId . '/acknowledge', [
        '_csrf_token' => $corrToken,
        'acknowledged_on' => date('Y-m-d'),
    ])['status'], 'Acknowledgment before dispatch is refused with a redirect');
    same('', (string) $scalar("SELECT acknowledged_on FROM executive_correspondence WHERE id = {$corrId}"), 'The premature acknowledgment was not stored');
    same(302, $admin->post('/executive/correspondence/' . $corrId . '/dispatch', [
        '_csrf_token' => $corrToken,
        'dispatched_on' => date('Y-m-d'),
        'note' => 'Sent by recorded delivery.',
    ])['status'], 'POST /executive/correspondence/{id}/dispatch records dispatch');
    same(date('Y-m-d'), (string) $scalar("SELECT dispatched_on FROM executive_correspondence WHERE id = {$corrId}"), 'The dispatch date is stored');
    same((string) $adminUserId, (string) $scalar("SELECT dispatched_by FROM executive_correspondence WHERE id = {$corrId}"), 'The dispatching officer is stored');
    same(302, $admin->post('/executive/correspondence/' . $corrId . '/acknowledge', [
        '_csrf_token' => $corrToken,
        'acknowledged_on' => date('Y-m-d'),
        'reference' => 'HTTP-RCPT-9',
        'note' => 'Receipt returned by the directorate.',
    ])['status'], 'POST /executive/correspondence/{id}/acknowledge records acknowledgment');
    same(date('Y-m-d'), (string) $scalar("SELECT acknowledged_on FROM executive_correspondence WHERE id = {$corrId}"), 'The acknowledgment date is stored');
    same('HTTP-RCPT-9', (string) $scalar("SELECT acknowledgment_reference FROM executive_correspondence WHERE id = {$corrId}"), 'The receipt reference is stored');
    ok(str_contains($admin->get('/executive/correspondence/' . $corrId)['body'], 'HTTP-RCPT-9'), 'The receipt reference appears on the letter');
    same(302, $admin->post('/executive/correspondence/' . $corrId . '/dispatch', [
        '_csrf_token' => $corrToken,
        'dispatched_on' => date('Y-m-d'),
    ])['status'], 'A second dispatch is refused with a redirect');
    same(date('Y-m-d'), (string) $scalar("SELECT dispatched_on FROM executive_correspondence WHERE id = {$corrId}"), 'The first dispatch date is unchanged');

    // Attaching is a manage action: the CSRF gate rejects an untokened post
    // before it reaches the controller, and a viewer with the Executive
    // document view permission is still denied the write itself.
    same(419, $anon->post('/executive/tasks/' . $taskId . '/attach', [])['status'], 'An anonymous attach request is rejected before it reaches the controller');
    same(419, $anon->post('/executive/correspondence/' . $corrId . '/attach', [])['status'], 'An anonymous letter attach is rejected before it reaches the controller');


    $executiveLimited = new Browser($base, 'executive-limited');
    $executiveLimitedToken = $executiveLimited->csrf($executiveLimited->get('/login')['body']);
    same(302, $executiveLimited->post('/login', [
        'username' => 'http_limited',
        'password' => $password,
        '_csrf_token' => (string) $executiveLimitedToken,
    ])['status'], 'Limited user can sign in for Executive checks');
    same(403, $executiveLimited->get('/executive')['status'], 'Limited user is denied the Executive overview');
    same(403, $executiveLimited->get('/executive/documents')['status'], 'Limited user is denied the Executive document register');
    same(403, $executiveLimited->get('/executive/delegations')['status'], 'Limited user is denied the Executive delegation register');
    same(403, $executiveLimited->get('/executive/setup')['status'], 'Limited user is denied the guided setup wizard');
    same(403, $executiveLimited->get('/executive/configuration/memberships/' . $adminMembershipId . '/edit')['status'], 'Limited user is denied the membership edit screen');
    // A signed-in account without the document manage permission is stopped by
    // the authority middleware even with a valid CSRF token.
    $limitedCsrfToken = (string) $executiveLimited->csrf($executiveLimited->get('/dashboard')['body']);
    ok($limitedCsrfToken !== '', 'The limited account has a CSRF token to post with');
    same(403, $executiveLimited->post('/executive/tasks/' . $taskId . '/attach', ['_csrf_token' => $limitedCsrfToken])['status'], 'Limited user is denied attaching evidence to a task');
    same(403, $executiveLimited->post('/executive/correspondence/' . $corrId . '/attach', ['_csrf_token' => $limitedCsrfToken])['status'], 'Limited user is denied attaching evidence to a letter');

    // ------------------------------------------- weekly assessment recording
    // The distribution screen is covered above. This block exercises the
    // recording half through the real pipeline: form, validation, duplicate
    // refusal, per-student save, range enforcement and authenticated access.
    http_out();
    http_out('Weekly assessment recording');

    $waClass = $pdo->query('SELECT id, name, grade_id, academic_year_id FROM classes ORDER BY id LIMIT 1')->fetch();
    $waSubjectId = (int) $scalar('SELECT id FROM subjects WHERE is_active = 1 ORDER BY id LIMIT 1');
    $waStudents = [];
    if ($waClass !== false) {
        $waStudents = $pdo->query(
            "SELECT s.id, s.full_name FROM students s
             JOIN student_enrollments e ON e.student_id = s.id
             WHERE e.class_id = " . (int) $waClass['id'] . " AND e.academic_year_id = " . (int) $waClass['academic_year_id'] . "
               AND e.status IN ('active', 'repeated')
             ORDER BY s.id ASC LIMIT 2"
        )->fetchAll();
    }

    if ($waClass === false || $waSubjectId <= 0 || count($waStudents) < 2) {
        skipped('Weekly assessment recording (needs a class, a subject and two enrolled students)');
    } else {
        $waClassId = (int) $waClass['id'];
        $waDate = '2026-11-17';
        $waFirst = (int) $waStudents[0]['id'];
        $waSecond = (int) $waStudents[1]['id'];
        $pdo->prepare('DELETE FROM assessments WHERE class_id = ? AND assessment_date = ?')->execute([$waClassId, $waDate]);

        $waList = $admin->get('/assessments/weekly');
        same(200, $waList['status'], 'GET /assessments/weekly renders');
        same(1, substr_count($waList['body'], '<h1'), '/assessments/weekly has exactly one title');
        same(0, preg_match('/\b(Fatal error|Warning:|Notice:|Undefined variable|Undefined array key)\b/', $waList['body']), '/assessments/weekly renders without PHP diagnostics');
        same(302, $anon->get('/assessments/weekly')['status'], 'GET /assessments/weekly requires authentication');

        $bacList = $admin->get('/baccalaureate');
        same(200, $bacList['status'], 'GET /baccalaureate renders');
        same(1, substr_count($bacList['body'], '<h1'), '/baccalaureate has exactly one title');
        same(0, preg_match('/\b(Fatal error|Warning:|Notice:|Undefined variable|Undefined array key)\b/', $bacList['body']), '/baccalaureate renders without PHP diagnostics');
        same(302, $anon->get('/baccalaureate')['status'], 'GET /baccalaureate requires authentication');
        same(302, $admin->get('/baccalaureate/999999')['status'], 'An unknown readiness student redirects instead of failing');
        $bacShow = $admin->get('/baccalaureate/' . $waFirst);
        same(200, $bacShow['status'], 'GET /baccalaureate/{id} renders one learner readiness page');
        same(1, substr_count($bacShow['body'], '<h1'), 'The readiness page has exactly one title');
        same(0, preg_match('/\b(Fatal error|Warning:|Notice:|Undefined variable|Undefined array key)\b/', $bacShow['body']), 'The readiness page renders without PHP diagnostics');
        ok(str_contains($bacShow['body'], 'Evidence sources'), 'The staff readiness page keeps its evidence-sources block');

        $waCreate = $admin->get('/assessments/weekly/create');
        same(200, $waCreate['status'], 'GET /assessments/weekly/create renders');
        $waToken = (string) $admin->csrf($waCreate['body']);
        ok($waToken !== '', 'The assessment form carries a CSRF token');

        $waPayload = [
            '_csrf_token' => $waToken,
            'class_id' => $waClassId,
            'subject_id' => $waSubjectId,
            'assessment_type' => 'weekly',
            'assessment_date' => $waDate,
            'max_score' => '20',
            'title' => 'HTTP weekly assessment',
        ];
        $waStore = $admin->post('/assessments/weekly', $waPayload);
        same(302, $waStore['status'], 'Creating an assessment redirects');
        $waId = (int) $scalar("SELECT id FROM assessments WHERE class_id = {$waClassId} AND assessment_date = '{$waDate}' LIMIT 1");
        ok($waId > 0, 'The assessment is persisted');
        ok(str_contains((string) $waStore['location'], '/assessments/weekly/' . $waId), 'The redirect opens the new score sheet');

        $waDuplicate = $admin->post('/assessments/weekly', $waPayload);
        same(302, $waDuplicate['status'], 'A duplicate assessment submission redirects');
        same(1, (int) $scalar("SELECT COUNT(*) FROM assessments WHERE class_id = {$waClassId} AND assessment_date = '{$waDate}'"), 'The duplicate is not created');
        ok(str_contains((string) $waDuplicate['location'], '/create'), 'The duplicate returns to the create screen');

        $waSheet = $admin->get('/assessments/weekly/' . $waId);
        same(200, $waSheet['status'], 'The score sheet renders');
        ok(str_contains($waSheet['body'], (string) $waStudents[0]['full_name']), 'The score sheet lists the enrolled students');

        $waSave = $admin->post('/assessments/weekly/' . $waId . '/scores', [
            '_csrf_token' => (string) $admin->csrf($waSheet['body']),
            'status' => [(string) $waFirst => 'scored', (string) $waSecond => 'absent'],
            'score' => [(string) $waFirst => '15'],
            'feedback' => [(string) $waFirst => 'HTTP feedback'],
        ]);
        same(302, $waSave['status'], 'Saving the score sheet redirects');
        same(2, (int) $scalar("SELECT COUNT(*) FROM assessment_scores WHERE assessment_id = {$waId}"), 'Both student outcomes are stored');
        same('15.00', (string) $scalar("SELECT score FROM assessment_scores WHERE assessment_id = {$waId} AND student_id = {$waFirst}"), 'The scored value is stored');
        same('absent', (string) $scalar("SELECT status FROM assessment_scores WHERE assessment_id = {$waId} AND student_id = {$waSecond}"), 'The absence is stored as a decision');

        $waSheetAfter = $admin->get('/assessments/weekly/' . $waId);
        same(200, $waSheetAfter['status'], 'The score sheet reloads after saving');
        ok(str_contains($waSheetAfter['body'], 'HTTP feedback'), 'The saved feedback is shown on the sheet');

        $waBad = $admin->post('/assessments/weekly/' . $waId . '/scores', [
            '_csrf_token' => (string) $admin->csrf($waSheetAfter['body']),
            'status' => [(string) $waFirst => 'scored'],
            'score' => [(string) $waFirst => '99'],
            'feedback' => [(string) $waFirst => ''],
        ]);
        same(302, $waBad['status'], 'An out-of-range score redirects back');
        same('15.00', (string) $scalar("SELECT score FROM assessment_scores WHERE assessment_id = {$waId} AND student_id = {$waFirst}"), 'An out-of-range score is not stored');

        $waProfile = $admin->get('/students/' . $waFirst);
        same(200, $waProfile['status'], 'The student profile renders with assessment results');
        ok(str_contains($waProfile['body'], 'student-assessments-title'), 'The student profile shows the assessment results section');
        ok(str_contains($waProfile['body'], 'HTTP weekly assessment'), 'The student profile lists the recorded assessment');

        $waClassView = $admin->get('/classes/' . $waClassId);
        same(200, $waClassView['status'], 'The class academic overview renders');
        ok(str_contains($waClassView['body'], '/assessments/weekly?class_id=' . $waClassId), 'The class overview links to its recorded assessments');
        same(302, $anon->get('/classes/' . $waClassId)['status'], 'The class overview requires authentication');
        same(302, $admin->get('/classes/999999')['status'], 'An unknown class redirects instead of failing');

        $waYearId = (int) $scalar("SELECT academic_year_id FROM classes WHERE id = {$waClassId}");
        $waYearLabel = (string) $scalar("SELECT label FROM academic_years WHERE id = {$waYearId}");
        ok($waYearLabel !== '' && str_contains($waProfile['body'], $waYearLabel), 'The student assessment card names the academic year it covers');

        $waCatalog = $admin->get('/reports');
        ok(str_contains($waCatalog['body'], '/reports/weekly-assessments'), 'The report catalogue lists the weekly assessment report');

        $waReport = $admin->get('/reports/weekly-assessments?year=' . $waYearId . '&class=' . $waClassId);
        same(200, $waReport['status'], 'The weekly assessment report renders');
        ok(str_contains($waReport['body'], 'Weekly Assessment Coverage'), 'The report carries its title');
        $waSubjectName = (string) $scalar("SELECT name_en FROM subjects WHERE id = {$waSubjectId}");
        ok($waSubjectName !== '' && str_contains($waReport['body'], $waSubjectName), 'The report lists the assessed subject');
        same(302, $anon->get('/reports/weekly-assessments?year=' . $waYearId)['status'], 'The report requires authentication');

        $waReportAll = $admin->get('/reports/weekly-assessments?year=' . $waYearId);
        same(200, $waReportAll['status'], 'The school-wide report renders');
        ok(str_contains($waReportAll['body'], (string) $waClass['name']), 'The school-wide report lists the class');

        $waEdit = $admin->get('/assessments/weekly/' . $waId . '/edit');
        same(200, $waEdit['status'], 'The correction screen renders');
        ok(str_contains($waEdit['body'], 'HTTP weekly assessment'), 'The correction screen shows the current title');

        $waUpdate = $admin->post('/assessments/weekly/' . $waId, [
            '_csrf_token' => (string) $admin->csrf($waEdit['body']),
            'max_score' => '25',
            'title' => 'Corrected HTTP title',
            'learning_outcomes' => '',
            'notes' => 'Fixed after review',
        ]);
        same(302, $waUpdate['status'], 'Correcting an assessment redirects');
        same('25.00', (string) $scalar("SELECT max_score FROM assessments WHERE id = {$waId}"), 'The corrected maximum is stored');
        same('Corrected HTTP title', (string) $scalar("SELECT title FROM assessments WHERE id = {$waId}"), 'The corrected title is stored');
        same('15.00', (string) $scalar("SELECT score FROM assessment_scores WHERE assessment_id = {$waId} AND student_id = {$waFirst}"), 'Correction keeps the recorded scores');

        $waEditAgain = $admin->get('/assessments/weekly/' . $waId . '/edit');
        $waBadMax = $admin->post('/assessments/weekly/' . $waId, [
            '_csrf_token' => (string) $admin->csrf($waEditAgain['body']),
            'max_score' => '5',
            'title' => 'Corrected HTTP title',
        ]);
        same(302, $waBadMax['status'], 'A maximum below a recorded score redirects back');
        same('25.00', (string) $scalar("SELECT max_score FROM assessments WHERE id = {$waId}"), 'A too-low maximum is not stored');

        $waEditAgain = $admin->get('/assessments/weekly/' . $waId . '/edit');
        $waNoReason = $admin->post('/assessments/weekly/' . $waId . '/cancel', [
            '_csrf_token' => (string) $admin->csrf($waEditAgain['body']),
            'reason' => '',
        ]);
        same(302, $waNoReason['status'], 'Cancelling without a reason redirects');
        same('scheduled', (string) $scalar("SELECT status FROM assessments WHERE id = {$waId}"), 'An unexplained cancellation changes nothing');

        $waEditAgain = $admin->get('/assessments/weekly/' . $waId . '/edit');
        $waScoreCount = (int) $scalar("SELECT COUNT(*) FROM assessment_scores WHERE assessment_id = {$waId}");
        ok($waScoreCount > 0, 'The assessment has recorded results before cancellation');
        $waCancel = $admin->post('/assessments/weekly/' . $waId . '/cancel', [
            '_csrf_token' => (string) $admin->csrf($waEditAgain['body']),
            'reason' => 'The class was on a school trip',
        ]);
        same(302, $waCancel['status'], 'A reasoned cancellation redirects to the sheet');
        same('cancelled', (string) $scalar("SELECT status FROM assessments WHERE id = {$waId}"), 'The assessment is cancelled, not deleted');
        same(1, (int) $scalar("SELECT COUNT(*) FROM assessments WHERE id = {$waId}"), 'The assessment row survives cancellation');
        same($waScoreCount, (int) $scalar("SELECT COUNT(*) FROM assessment_scores WHERE assessment_id = {$waId}"), 'Cancelling keeps every recorded result');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'assessment.cancel' AND entity_id = {$waId}"), 'Cancellation is recorded in the audit log');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'assessment.update' AND entity_id = {$waId}"), 'The correction is recorded in the audit log');
        ok((int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'assessment.scores' AND entity_id = {$waId}") >= 1, 'Score changes are recorded in the audit log');

        // ---------------------------------------------------------- homework
        http_out();
        http_out('Homework');

        $hwList = $admin->get('/homework');
        same(200, $hwList['status'], 'The homework list renders');
        ok(str_contains($hwList['body'], 'href="/homework/create"'), 'The homework list links to creation');
        same(302, $anon->get('/homework')['status'], 'The homework list requires authentication');

        $hwCreate = $admin->get('/homework/create');
        same(200, $hwCreate['status'], 'The homework create screen renders');
        ok(str_contains($hwCreate['body'], 'name="title"'), 'The homework form carries a title field');

        $hwPayload = [
            '_csrf_token' => (string) $admin->csrf($hwCreate['body']),
            'class_id' => (string) $waClassId,
            'subject_id' => (string) $waSubjectId,
            'title' => 'HTTP homework reading',
            'homework_type' => 'reading',
            'assigned_on' => date('Y-m-d'),
            'due_on' => date('Y-m-d', strtotime('+3 days')),
            'max_score' => '10',
            'instructions' => 'Read chapter 2.',
            'learning_outcomes' => '',
        ];

        $hwStore = $admin->post('/homework', $hwPayload);
        same(302, $hwStore['status'], 'Creating homework redirects');
        $hwId = (int) $scalar("SELECT id FROM homework_assignments WHERE class_id = {$waClassId} AND title = 'HTTP homework reading' LIMIT 1");
        ok($hwId > 0, 'The homework is persisted');
        ok(str_contains((string) $hwStore['location'], '/homework/' . $hwId), 'The redirect opens the new homework');

        $hwDuplicate = $admin->post('/homework', $hwPayload);
        same(302, $hwDuplicate['status'], 'A duplicate homework submission redirects');
        same(1, (int) $scalar("SELECT COUNT(*) FROM homework_assignments WHERE class_id = {$waClassId} AND title = 'HTTP homework reading'"), 'The duplicate homework is not created');
        ok(str_contains((string) $hwDuplicate['location'], '/create'), 'The duplicate returns to the create screen');

        $hwDraft = $admin->get('/homework/' . $hwId);
        same(200, $hwDraft['status'], 'The homework screen renders');
        ok(str_contains($hwDraft['body'], (string) $waStudents[0]['full_name']), 'The homework screen lists the enrolled students');

        $hwDraftReview = $admin->post('/homework/' . $hwId . '/review', [
            '_csrf_token' => (string) $admin->csrf($hwDraft['body']),
            'status' => [(string) $waFirst => 'submitted'],
            'score' => [(string) $waFirst => '8'],
        ]);
        same(302, $hwDraftReview['status'], 'Reviewing a draft redirects back');
        same(0, (int) $scalar("SELECT COUNT(*) FROM homework_submissions WHERE assignment_id = {$hwId}"), 'A draft records no review');

        $hwPublish = $admin->post('/homework/' . $hwId . '/publish', ['_csrf_token' => (string) $admin->csrf($hwDraft['body'])]);
        same(302, $hwPublish['status'], 'Publishing the homework redirects');
        same('published', (string) $scalar("SELECT status FROM homework_assignments WHERE id = {$hwId}"), 'The homework is published');

        $hwOpen = $admin->get('/homework/' . $hwId);
        same(200, $hwOpen['status'], 'The published homework reloads');
        $hwSave = $admin->post('/homework/' . $hwId . '/review', [
            '_csrf_token' => (string) $admin->csrf($hwOpen['body']),
            'status' => [(string) $waFirst => 'submitted', (string) $waSecond => 'late'],
            'score' => [(string) $waFirst => '8', (string) $waSecond => '6'],
            'feedback' => [(string) $waFirst => 'HTTP homework feedback'],
        ]);
        same(302, $hwSave['status'], 'Saving the homework review redirects');
        same(2, (int) $scalar("SELECT COUNT(*) FROM homework_submissions WHERE assignment_id = {$hwId}"), 'Both homework reviews are stored');
        same('8.00', (string) $scalar("SELECT score FROM homework_submissions WHERE assignment_id = {$hwId} AND student_id = {$waFirst}"), 'The homework score is stored');
        same('late', (string) $scalar("SELECT status FROM homework_submissions WHERE assignment_id = {$hwId} AND student_id = {$waSecond}"), 'The late submission is stored as its own state');

        $hwAfter = $admin->get('/homework/' . $hwId);
        ok(str_contains($hwAfter['body'], 'HTTP homework feedback'), 'The recorded homework feedback is shown');

        // Evidence files: the work itself, attached through a permission-checked
        // route and streamed back by id only.
        ok(str_contains($hwAfter['body'], 'id="evidence"'), 'The homework screen offers an evidence section');
        $hwUpload = $admin->upload(
            '/homework/' . $hwId . '/attachments',
            'file',
            'answers.txt',
            'Line one of the submitted answers.',
            ['_csrf_token' => (string) $admin->csrf($hwAfter['body']), 'student_id' => (string) $waFirst, 'note' => 'Page 1']
        );
        same(302, $hwUpload['status'], 'Uploading homework evidence redirects back to the homework');
        same(1, (int) $scalar("SELECT COUNT(*) FROM homework_attachments WHERE assignment_id = {$hwId}"), 'The evidence file is stored');
        same($waFirst, (int) $scalar("SELECT student_id FROM homework_attachments WHERE assignment_id = {$hwId}"), 'The evidence is matched to the chosen student');

        $hwWithEvidence = $admin->get('/homework/' . $hwId);
        ok(str_contains($hwWithEvidence['body'], 'answers.txt'), 'The uploaded file is listed on the homework');

        $hwAttachmentId = (int) $scalar("SELECT id FROM homework_attachments WHERE assignment_id = {$hwId} ORDER BY id DESC LIMIT 1");
        $hwDownload = $admin->get('/homework/' . $hwId . '/attachments/' . $hwAttachmentId);
        same(200, $hwDownload['status'], 'The stored evidence can be downloaded');
        ok(str_contains($hwDownload['body'], 'Line one of the submitted answers.'), 'The download returns the file that was uploaded');

        same(404, $admin->get('/homework/' . $hwId . '/attachments/999999')['status'], 'An unknown attachment is not served');
        same(302, $anon->get('/homework/' . $hwId . '/attachments/' . $hwAttachmentId)['status'], 'Evidence requires authentication');

        $hwUpload2 = $admin->upload(
            '/homework/' . $hwId . '/attachments',
            'file',
            'answers.txt',
            'Line one of the submitted answers.',
            ['_csrf_token' => (string) $admin->csrf($hwWithEvidence['body']), 'student_id' => (string) $waFirst]
        );
        same(302, $hwUpload2['status'], 'A duplicate upload redirects');
        same(1, (int) $scalar("SELECT COUNT(*) FROM homework_attachments WHERE assignment_id = {$hwId}"), 'The same file is not stored twice');

        $hwRemove = $admin->post('/homework/' . $hwId . '/attachments/' . $hwAttachmentId . '/delete', [
            '_csrf_token' => (string) $admin->csrf($hwWithEvidence['body']),
        ]);
        same(302, $hwRemove['status'], 'Removing evidence redirects');
        same(0, (int) $scalar("SELECT COUNT(*) FROM homework_attachments WHERE assignment_id = {$hwId}"), 'The removed evidence is gone');
        ok((int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action IN ('homework.attachment','homework.attachment_removed') AND entity_id = {$hwId}") >= 2, 'Uploading and removing evidence are both audited');

        $hwProfile = $admin->get('/students/' . $waFirst);
        same(200, $hwProfile['status'], 'The student profile renders with homework');
        ok(str_contains($hwProfile['body'], 'student-homework-title'), 'The student profile shows the homework section');
        ok(str_contains($hwProfile['body'], 'HTTP homework reading'), 'The student profile lists the class homework');

        $hwBad = $admin->post('/homework/' . $hwId . '/review', [
            '_csrf_token' => (string) $admin->csrf($hwAfter['body']),
            'status' => [(string) $waFirst => 'submitted'],
            'score' => [(string) $waFirst => '99'],
            'feedback' => [(string) $waFirst => ''],
        ]);
        same(302, $hwBad['status'], 'A homework score above the maximum redirects back');
        same('8.00', (string) $scalar("SELECT score FROM homework_submissions WHERE assignment_id = {$hwId} AND student_id = {$waFirst}"), 'An out-of-range homework score is not stored');

        $hwFiltered = $admin->get('/homework?class_id=' . $waClassId . '&status=published');
        same(200, $hwFiltered['status'], 'The filtered homework list renders');
        ok(str_contains($hwFiltered['body'], 'HTTP homework reading'), 'The status filter keeps the published homework');

        same(302, $anon->get('/homework/' . $hwId)['status'], 'A homework requires authentication');

        $hwClose = $admin->post('/homework/' . $hwId . '/close', ['_csrf_token' => (string) $admin->csrf($hwAfter['body'])]);
        same(302, $hwClose['status'], 'Closing the homework redirects');
        same('closed', (string) $scalar("SELECT status FROM homework_assignments WHERE id = {$hwId}"), 'The homework is closed');

        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'homework.create' AND entity_id = {$hwId}"), 'Creating the homework is audited');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'homework.publish' AND entity_id = {$hwId}"), 'Publishing the homework is audited');
        ok((int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'homework.review' AND entity_id = {$hwId}") >= 1, 'Recording the homework review is audited');

        // ------------------------------------------------------ interventions
        http_out();
        http_out('Support plans');

        $ivList = $admin->get('/interventions');
        same(200, $ivList['status'], 'The support plan list renders');
        same(302, $anon->get('/interventions')['status'], 'The support plan list requires authentication');

        $ivCreate = $admin->get('/interventions/create?student_id=' . $waFirst);
        same(200, $ivCreate['status'], 'The support plan form renders');
        ok(str_contains($ivCreate['body'], 'selected'), 'The student is preselected from the query string');

        $ivPayload = [
            '_csrf_token' => (string) $admin->csrf($ivCreate['body']),
            'student_id' => (string) $waFirst,
            'subject_id' => (string) $waSubjectId,
            'reason' => 'performance',
            'concern' => 'HTTP assessment average fell below half.',
            'baseline' => '38% average',
            'target' => 'Return to 55% by the end of term.',
            'started_on' => date('Y-m-d'),
            'review_on' => date('Y-m-d', strtotime('+14 days')),
        ];
        $ivStore = $admin->post('/interventions', $ivPayload);
        same(302, $ivStore['status'], 'Opening a support plan redirects');
        $ivId = (int) $scalar("SELECT id FROM intervention_plans WHERE student_id = {$waFirst} AND reason = 'performance' ORDER BY id DESC LIMIT 1");
        ok($ivId > 0, 'The support plan is persisted');

        $ivDup = $admin->post('/interventions', $ivPayload);
        same(302, $ivDup['status'], 'A duplicate open plan redirects');
        same(1, (int) $scalar("SELECT COUNT(*) FROM intervention_plans WHERE student_id = {$waFirst} AND reason = 'performance'"), 'The duplicate plan is not created');
        ok(str_contains((string) $ivDup['location'], '/create'), 'The duplicate returns to the form');

        $ivShow = $admin->get('/interventions/' . $ivId);
        same(200, $ivShow['status'], 'The support plan renders');
        ok(str_contains($ivShow['body'], 'HTTP assessment average fell below half.'), 'The plan shows the recorded concern');
        ok(str_contains($ivShow['body'], (string) $waStudents[0]['full_name']), 'The plan names the student');

        $ivUpdate = $admin->post('/interventions/' . $ivId . '/updates', [
            '_csrf_token' => (string) $admin->csrf($ivShow['body']),
            'note' => 'Weekly check-in with the subject teacher.',
            'progress' => 'on_track',
            'recorded_on' => date('Y-m-d'),
        ]);
        same(302, $ivUpdate['status'], 'Recording a follow-up redirects');
        same('monitoring', (string) $scalar("SELECT status FROM intervention_plans WHERE id = {$ivId}"), 'A recorded follow-up moves the plan under follow-up');
        same(1, (int) $scalar("SELECT COUNT(*) FROM intervention_updates WHERE intervention_id = {$ivId}"), 'The follow-up is stored');

        $ivShow2 = $admin->get('/interventions/' . $ivId);
        ok(str_contains($ivShow2['body'], 'Weekly check-in with the subject teacher.'), 'The follow-up appears in the log');

        // Correction of plan metadata, without touching the follow-up log.
        $ivEdit = $admin->get('/interventions/' . $ivId . '/edit');
        same(200, $ivEdit['status'], 'The plan correction form renders');
        ok(str_contains($ivEdit['body'], 'HTTP assessment average fell below half.'), 'The correction form is prefilled with the concern');

        $ivEditPost = $admin->post('/interventions/' . $ivId, [
            '_csrf_token' => (string) $admin->csrf($ivEdit['body']),
            'concern' => 'HTTP assessment average fell below half for three weeks.',
            'target' => 'Return to 55% by the end of the first term.',
            'review_on' => date('Y-m-d', strtotime('+21 days')),
        ]);
        same(302, $ivEditPost['status'], 'Correcting a plan redirects');
        same('HTTP assessment average fell below half for three weeks.', (string) $scalar("SELECT concern FROM intervention_plans WHERE id = {$ivId}"), 'The corrected concern is stored');
        same('Return to 55% by the end of the first term.', (string) $scalar("SELECT target FROM intervention_plans WHERE id = {$ivId}"), 'The corrected target is stored');
        same(1, (int) $scalar("SELECT COUNT(*) FROM intervention_updates WHERE intervention_id = {$ivId}"), 'Correcting a plan leaves the follow-up log intact');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'intervention.edit' AND entity_id = {$ivId}"), 'Correcting a plan is audited');

        $ivEdited = $admin->get('/interventions/' . $ivId);
        ok(str_contains($ivEdited['body'], 'HTTP assessment average fell below half for three weeks.'), 'The corrected concern is displayed');
        ok(str_contains($ivEdited['body'], 'Weekly check-in with the subject teacher.'), 'The follow-up survives the correction');

        $ivBadEdit = $admin->post('/interventions/' . $ivId, [
            '_csrf_token' => (string) $admin->csrf($ivEdited['body']),
            'concern' => 'bad',
            'target' => 'A real target',
            'review_on' => '',
        ]);
        same(302, $ivBadEdit['status'], 'An invalid correction redirects');
        same('HTTP assessment average fell below half for three weeks.', (string) $scalar("SELECT concern FROM intervention_plans WHERE id = {$ivId}"), 'An invalid correction changes nothing');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'intervention.edit' AND entity_id = {$ivId}"), 'A rejected correction writes no audit entry');
        same(403, $limited->get('/interventions/' . $ivId . '/edit')['status'], 'A user without welfare.manage cannot open the correction form');
        same(419, $anon->post('/interventions/' . $ivId, [])['status'], 'An anonymous correction is rejected before it reaches the controller');

        // ------------------------------------------------- classroom rubrics
        http_out();
        http_out('Classroom rubrics');

        $rbList = $admin->get('/rubrics');
        same(200, $rbList['status'], 'The rubric list renders');
        same(302, $anon->get('/rubrics')['status'], 'The rubric list requires authentication');

        $rbForm = $admin->get('/rubrics/create');
        same(200, $rbForm['status'], 'The rubric form renders');
        ok(str_contains($rbForm['body'], 'criterion_en[]'), 'The rubric form offers criterion rows');

        $rbStore = $admin->post('/rubrics', [
            '_csrf_token' => (string) $admin->csrf($rbForm['body']),
            'name_en' => 'HTTP lesson participation',
            'name_ar' => 'مشاركة الحصة',
            'subject_id' => (string) $waSubjectId,
            'criterion_en' => ['Contributes ideas', 'Listens to others', 'Works independently'],
            'criterion_ar' => ['يطرح أفكاراً', 'يستمع للآخرين', 'يعمل باستقلالية'],
        ]);
        same(302, $rbStore['status'], 'Creating a rubric redirects');
        $rbId = (int) $scalar("SELECT id FROM rubric_templates WHERE name_en = 'HTTP lesson participation' ORDER BY id DESC LIMIT 1");
        ok($rbId > 0, 'The rubric is persisted');
        same(3, (int) $scalar("SELECT COUNT(*) FROM rubric_criteria WHERE rubric_id = {$rbId}"), 'The criteria are stored');
        same(4, (int) $scalar("SELECT COUNT(*) FROM rubric_levels WHERE rubric_id = {$rbId}"), 'The scale is stored');

        $rbObserveForm = $admin->get('/rubrics/observe');
        same(200, $rbObserveForm['status'], 'The observation form renders');
        $rbObserve = $admin->post('/rubrics/observe', [
            '_csrf_token' => (string) $admin->csrf($rbObserveForm['body']),
            'rubric_id' => (string) $rbId,
            'class_id' => (string) $waClassId,
            'subject_id' => (string) $waSubjectId,
            'observed_on' => date('Y-m-d'),
            'notes' => 'HTTP observation of the second lesson.',
        ]);
        same(302, $rbObserve['status'], 'Recording an observation redirects');
        $rbObsId = (int) $scalar("SELECT id FROM rubric_observations WHERE rubric_id = {$rbId} ORDER BY id DESC LIMIT 1");
        ok($rbObsId > 0, 'The observation is persisted');

        $rbSheet = $admin->get('/rubrics/observations/' . $rbObsId);
        same(200, $rbSheet['status'], 'The observation sheet renders');
        ok(str_contains($rbSheet['body'], 'HTTP observation of the second lesson.'), 'The sheet shows the observation notes');
        ok(str_contains($rbSheet['body'], 'levels['), 'The sheet offers per-student level inputs');

        $rbCriterionIds = array_map('intval', array_column(
            $pdo->query("SELECT id FROM rubric_criteria WHERE rubric_id = {$rbId} ORDER BY sort_order")->fetchAll(),
            'id'
        ));
        $rbLevelIds = array_map('intval', array_column(
            $pdo->query("SELECT id FROM rubric_levels WHERE rubric_id = {$rbId} ORDER BY score")->fetchAll(),
            'id'
        ));
        $rbScores = ['_csrf_token' => (string) $admin->csrf($rbSheet['body']), 'levels' => []];
        foreach ($waStudents as $position => $rbStudent) {
            $rbScores['levels'][(string) $rbStudent['id']] = [
                (string) $rbCriterionIds[0] => (string) $rbLevelIds[min(3, $position + 2)],
                (string) $rbCriterionIds[1] => (string) $rbLevelIds[1],
            ];
        }
        $rbSave = $admin->post('/rubrics/observations/' . $rbObsId . '/scores', $rbScores);
        same(302, $rbSave['status'], 'Saving observation scores redirects');
        ok((int) $scalar("SELECT COUNT(*) FROM rubric_observation_scores WHERE observation_id = {$rbObsId}") >= 2, 'The observation scores are stored');

        $rbFinal = $admin->post('/rubrics/observations/' . $rbObsId . '/finalise', ['_csrf_token' => (string) $admin->csrf($admin->get('/rubrics/observations/' . $rbObsId)['body'])]);
        same(302, $rbFinal['status'], 'Finalising an observation redirects');
        same('final', (string) $scalar("SELECT status FROM rubric_observations WHERE id = {$rbObsId}"), 'The observation is final');

        $rbLocked = $admin->post('/rubrics/observations/' . $rbObsId . '/scores', $rbScores);
        same(302, $rbLocked['status'], 'Saving a final observation redirects');
        ok((int) $scalar("SELECT COUNT(*) FROM rubric_observation_scores WHERE observation_id = {$rbObsId}") >= 2, 'A final observation keeps its recorded scores');

        $rbProfile = $admin->get('/students/' . $waFirst);
        same(200, $rbProfile['status'], 'The student profile renders with classroom observations');
        ok(str_contains($rbProfile['body'], 'student-rubrics-title'), 'The student profile shows the classroom-performance card');

        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'rubric.create' AND entity_id = {$rbId}"), 'Creating a rubric is audited');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'rubric.observe' AND entity_id = {$rbObsId}"), 'Recording an observation is audited');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'rubric.finalise' AND entity_id = {$rbObsId}"), 'Finalising the observation is audited');
        same(403, $limited->get('/rubrics')['status'], 'A user without rubrics.view is denied the rubric list');
        same(302, $anon->get('/rubrics/observations/' . $rbObsId)['status'], 'An observation sheet requires authentication');

        $ivClose = $admin->post('/interventions/' . $ivId . '/close', [
            '_csrf_token' => (string) $admin->csrf($ivShow2['body']),
            'outcome' => 'Average returned to 57% in the next assessment.',
            'result' => 'achieved',
            'closed_on' => date('Y-m-d'),
        ]);
        same(302, $ivClose['status'], 'Closing a plan redirects');
        same('achieved', (string) $scalar("SELECT status FROM intervention_plans WHERE id = {$ivId}"), 'The plan records the achieved outcome');

        $ivProfile = $admin->get('/students/' . $waFirst);
        same(200, $ivProfile['status'], 'The student profile renders with support plans');
        ok(str_contains($ivProfile['body'], 'student-interventions-title'), 'The student profile shows the support plan section');

        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'intervention.create' AND entity_id = {$ivId}"), 'Opening the plan is audited');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'intervention.close' AND entity_id = {$ivId}"), 'Closing the plan is audited');
        ok((int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'intervention.update' AND entity_id = {$ivId}") >= 1, 'The follow-up is audited');
        same(302, $anon->get('/interventions/' . $ivId)['status'], 'A support plan requires authentication');
    }

        // ------------------------------------------------------------- projects
        http_out('Projects');

        $prList = $admin->get('/projects');
        same(200, $prList['status'], 'The project list renders');
        same(302, $anon->get('/projects')['status'], 'The project list requires authentication');

        $prForm = $admin->get('/projects/create');
        same(200, $prForm['status'], 'The project form renders');
        ok(str_contains($prForm['body'], 'objective_en[]'), 'The project form offers objective rows');

        $prStore = $admin->post('/projects', [
            '_csrf_token' => (string) $admin->csrf($prForm['body']),
            'title_en' => 'HTTP river project',
            'title_ar' => 'مشروع النهر',
            'project_type' => 'group',
            'class_id' => (string) $waClassId,
            'subject_id' => (string) $waSubjectId,
            'starts_on' => date('Y-m-d', strtotime('-20 days')),
            'due_on' => date('Y-m-d', strtotime('+30 days')),
            'objective_en' => ['Measure the flow', 'Present the findings'],
            'objective_ar' => ['قياس التدفق', 'عرض النتائج'],
            'milestone_en' => ['Fieldwork'],
            'milestone_ar' => ['العمل الميداني'],
            'milestone_due' => [date('Y-m-d', strtotime('+10 days'))],
        ]);
        same(302, $prStore['status'], 'Creating a project redirects');

        $prId = (int) $scalar("SELECT id FROM projects WHERE title_en = 'HTTP river project' ORDER BY id DESC LIMIT 1");
        ok($prId > 0, 'The project is persisted');
        same(2, (int) $scalar("SELECT COUNT(*) FROM project_objectives WHERE project_id = {$prId}"), 'The objectives are stored');
        same(1, (int) $scalar("SELECT COUNT(*) FROM project_milestones WHERE project_id = {$prId}"), 'The milestone is stored');

        $prShow = $admin->get('/projects/' . $prId);
        same(200, $prShow['status'], 'The project screen renders');
        ok(str_contains($prShow['body'], 'HTTP river project'), 'The project screen shows its title');

        $prAdd = $admin->post('/projects/' . $prId . '/members', [
            '_csrf_token' => (string) $admin->csrf($prShow['body']),
            'student_id' => (string) $waFirst,
            'role' => 'Lead',
            'contribution' => 'Ran the fieldwork',
        ]);
        same(302, $prAdd['status'], 'Adding a member redirects');
        same(1, (int) $scalar("SELECT COUNT(*) FROM project_members WHERE project_id = {$prId}"), 'The member is stored');

        $prActivate = $admin->post('/projects/' . $prId . '/activate', [
            '_csrf_token' => (string) $admin->csrf($admin->get('/projects/' . $prId)['body']),
        ]);
        same(302, $prActivate['status'], 'Starting the project redirects');
        same('active', (string) $scalar("SELECT status FROM projects WHERE id = {$prId}"), 'The project is active');

        $prProgress = $admin->post('/projects/' . $prId . '/progress', [
            '_csrf_token' => (string) $admin->csrf($admin->get('/projects/' . $prId)['body']),
            'note' => 'Collected samples at two sites.',
            'progress_pct' => '45',
            'recorded_on' => date('Y-m-d'),
        ]);
        same(302, $prProgress['status'], 'Adding a progress note redirects');
        same(1, (int) $scalar("SELECT COUNT(*) FROM project_progress WHERE project_id = {$prId}"), 'The progress note is stored');

        $prEval = $admin->post('/projects/' . $prId . '/evaluate', [
            '_csrf_token' => (string) $admin->csrf($admin->get('/projects/' . $prId)['body']),
            'student_id' => (string) $waFirst,
            'score' => '86',
            'feedback' => 'Clear method and tidy notes.',
        ]);
        same(302, $prEval['status'], 'Saving an evaluation redirects');
        $prEvalId = (int) $scalar("SELECT id FROM project_evaluations WHERE project_id = {$prId} AND student_id = {$waFirst}");
        ok($prEvalId > 0, 'The evaluation is persisted');

        $prFinal = $admin->post('/projects/' . $prId . '/evaluations/' . $prEvalId . '/finalise', [
            '_csrf_token' => (string) $admin->csrf($admin->get('/projects/' . $prId)['body']),
        ]);
        same(302, $prFinal['status'], 'Finalising the evaluation redirects');
        same('final', (string) $scalar("SELECT status FROM project_evaluations WHERE id = {$prEvalId}"), 'The evaluation is final');

        $prLocked = $admin->post('/projects/' . $prId . '/evaluate', [
            '_csrf_token' => (string) $admin->csrf($admin->get('/projects/' . $prId)['body']),
            'student_id' => (string) $waFirst,
            'score' => '10',
            'feedback' => 'Attempted overwrite',
        ]);
        same(302, $prLocked['status'], 'A refused overwrite redirects');
        same('86.00', (string) $scalar("SELECT score FROM project_evaluations WHERE id = {$prEvalId}"), 'A final evaluation keeps its recorded score');

        $prSubmit = $admin->post('/projects/' . $prId . '/submit', [
            '_csrf_token' => (string) $admin->csrf($admin->get('/projects/' . $prId)['body']),
        ]);
        same(302, $prSubmit['status'], 'Marking submitted redirects');
        same('submitted', (string) $scalar("SELECT status FROM projects WHERE id = {$prId}"), 'The project is submitted');

        $prComplete = $admin->post('/projects/' . $prId . '/complete', [
            '_csrf_token' => (string) $admin->csrf($admin->get('/projects/' . $prId)['body']),
        ]);
        same(302, $prComplete['status'], 'Completing the project redirects');
        same('completed', (string) $scalar("SELECT status FROM projects WHERE id = {$prId}"), 'The project is completed');

        $prProfile = $admin->get('/students/' . $waFirst);
        same(200, $prProfile['status'], 'The student profile renders with projects');
        ok(str_contains($prProfile['body'], 'student-projects-title'), 'The student profile shows the projects card');

        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'project.create' AND entity_id = {$prId}"), 'Creating a project is audited');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'project.evaluate' AND entity_id = {$prId}"), 'Recording an evaluation is audited');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'project.complete' AND entity_id = {$prId}"), 'Completing a project is audited');
        same(0, (int) $scalar("SELECT COUNT(*) FROM assessments WHERE class_id = {$waClassId} AND title LIKE '%river project%'"), 'A project never writes an assessment row');
        same(403, $limited->get('/projects')['status'], 'A user without projects.view is denied the project list');
        same(302, $anon->get('/projects/' . $prId)['status'], 'A project screen requires authentication');
        same(419, $anon->post('/projects/' . $prId . '/complete', [])['status'], 'An anonymous completion is rejected before it reaches the controller');

        // ------------------------------------------------------------- calendar
        http_out('Calendar');

        $calList = $admin->get('/calendar');
        same(200, $calList['status'], 'The calendar renders');
        same(302, $anon->get('/calendar')['status'], 'The calendar requires authentication');
        ok(str_contains($calList['body'], 'n-cal-grid'), 'The month view draws the grid');
        ok(str_contains($calList['body'], 'does not keep its own copy'), 'The aggregate note renders in English');

        foreach (['week', 'day', 'list'] as $calMode) {
            $calView = $admin->get('/calendar?view=' . $calMode . '&anchor=' . date('Y-m-d'));
            same(200, $calView['status'], 'The calendar renders the ' . $calMode . ' view');
        }
        same(200, $admin->get('/calendar?view=nonsense')['status'], 'An unknown calendar view falls back rather than erroring');
        same(200, $admin->get('/calendar?anchor=not-a-date')['status'], 'An invalid anchor falls back to today');
        same(200, $admin->get('/calendar?sources=homework')['status'], 'The calendar accepts a source filter');

        $calForm = $admin->get('/calendar/create');
        same(200, $calForm['status'], 'The calendar entry form renders');
        same(403, $limited->get('/calendar/create')['status'], 'A user without calendar.manage cannot open the entry form');

        $calStore = $admin->post('/calendar', [
            '_csrf_token' => (string) $admin->csrf($calForm['body']),
            'title_en' => 'HTTP foundation day',
            'title_ar' => 'يوم التأسيس',
            'event_type' => 'holiday',
            'starts_on' => date('Y-m-d'),
            'ends_on' => '',
            'audience' => 'all',
            'all_day' => '1',
            'class_id' => '',
            'description_en' => 'Closed for the school anniversary.',
        ]);
        same(302, $calStore['status'], 'Adding a calendar entry redirects');

        $calId = (int) $scalar("SELECT id FROM calendar_events WHERE title_en = 'HTTP foundation day' ORDER BY id DESC LIMIT 1");
        ok($calId > 0, 'The calendar entry is persisted');
        same(1, (int) $scalar("SELECT COUNT(*) FROM calendar_events WHERE id = {$calId}"), 'The entry is stored exactly once');

        $calMonth = $admin->get('/calendar');
        same(200, $calMonth['status'], 'The calendar renders the saved entry without error');
        ok(str_contains($calMonth['body'], 'data-doc-key="calendar"'), 'The calendar offers its printable document');
        $calDoc = $admin->get('/documents/calendar?from=' . date('Y-m-01') . '&to=' . date('Y-m-t'));
        same(200, $calDoc['status'], 'GET /documents/calendar renders the printable calendar');
        ok(str_contains($calDoc['body'], 'HTTP foundation day'), 'The printable calendar carries the authoritative entry');
        $calCsv = $admin->get('/documents/calendar/export/csv?from=' . date('Y-m-01') . '&to=' . date('Y-m-t'));
        same(200, $calCsv['status'], 'The calendar exports to CSV');

        $calEdit = $admin->get('/calendar/' . $calId . '/edit');
        same(200, $calEdit['status'], 'The edit screen renders');
        ok(str_contains($calEdit['body'], 'HTTP foundation day'), 'The edit screen loads the stored entry');

        $calUpdate = $admin->post('/calendar/' . $calId, [
            '_csrf_token' => (string) $admin->csrf($calEdit['body']),
            'title_en' => 'HTTP foundation day (moved)',
            'title_ar' => 'يوم التأسيس',
            'event_type' => 'event',
            'starts_on' => date('Y-m-d'),
            'ends_on' => date('Y-m-d', strtotime('+1 day')),
            'audience' => 'staff',
            'class_id' => '',
        ]);
        same(302, $calUpdate['status'], 'Editing a calendar entry redirects');
        same('event', (string) $scalar("SELECT event_type FROM calendar_events WHERE id = {$calId}"), 'The corrected type is stored');
        same(1, (int) $scalar("SELECT COUNT(*) FROM calendar_events WHERE id = {$calId}"), 'Editing does not duplicate the entry');

        $calBad = $admin->post('/calendar', [
            '_csrf_token' => (string) $admin->csrf($calForm['body']),
            'title_en' => '',
            'title_ar' => 'بدون عنوان',
            'event_type' => 'event',
            'starts_on' => date('Y-m-d'),
        ]);
        same(302, $calBad['status'], 'An invalid entry is refused with a redirect');
        same(0, (int) $scalar("SELECT COUNT(*) FROM calendar_events WHERE title_ar = 'بدون عنوان'"), 'A refused entry is never stored');

        $calDelete = $admin->post('/calendar/' . $calId . '/delete', [
            '_csrf_token' => (string) $admin->csrf($admin->get('/calendar/' . $calId . '/edit')['body']),
        ]);
        same(302, $calDelete['status'], 'Deleting a calendar entry redirects');
        same(0, (int) $scalar("SELECT COUNT(*) FROM calendar_events WHERE id = {$calId}"), 'The entry is deleted');

        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'calendar.create' AND entity_id = {$calId}"), 'Adding an entry is audited');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'calendar.update' AND entity_id = {$calId}"), 'Correcting an entry is audited');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'calendar.delete' AND entity_id = {$calId}"), 'Deleting an entry is audited');
        same(0, (int) $scalar("SELECT COUNT(*) FROM assessments WHERE title LIKE '%foundation day%'"), 'A calendar entry never writes an assessment row');
        same(403, $limited->get('/calendar')['status'], 'A user without calendar.view is denied the calendar');
        same(419, $anon->post('/calendar', [])['status'], 'An anonymous calendar write is rejected before it reaches the controller');

        // ------------------------------------------------ timetable rooms
        http_out('Timetable rooms and coverage');

        $roomList = $admin->get('/timetable/rooms');
        same(200, $roomList['status'], 'The room list renders');
        same(302, $anon->get('/timetable/rooms')['status'], 'The room list requires authentication');
        same(403, $limited->get('/timetable/rooms')['status'], 'A user without timetable.view is denied the room list');
        same(403, $limited->get('/timetable/rooms/create')['status'], 'A user without timetable.rooms cannot open the room form');
        same(403, $limited->get('/timetable/coverage')['status'], 'A user without timetable.view is denied the coverage report');

        $roomForm = $admin->get('/timetable/rooms/create');
        same(200, $roomForm['status'], 'The room form renders');
        $roomToken = (string) $admin->csrf($roomForm['body']);

        $roomsBefore = $count('rooms');
        same(302, $admin->post('/timetable/rooms', [
            '_csrf_token' => $roomToken,
            'code' => 'http-r1',
            'name_en' => 'HTTP Room One',
            'name_ar' => 'قاعة اتش تي تي بي',
            'capacity' => '24',
            'kind' => 'classroom',
            'building' => 'HTTP Block',
            'is_active' => '1',
        ])['status'], 'Adding a room redirects');
        same($roomsBefore + 1, $count('rooms'), 'The room is stored once');
        $httpRoomId = (int) $scalar("SELECT id FROM rooms WHERE code = 'HTTP-R1'");
        ok($httpRoomId > 0, 'The room code is stored upper-case');

        same(302, $admin->post('/timetable/rooms', [
            '_csrf_token' => $roomToken,
            'code' => 'HTTP-R1',
            'name_en' => 'Duplicate room',
            'name_ar' => 'قاعة مكررة',
            'kind' => 'classroom',
        ])['status'], 'A duplicate room code redirects');
        same($roomsBefore + 1, $count('rooms'), 'A duplicate room code stores no second row');

        same(302, $admin->post('/timetable/rooms', [
            '_csrf_token' => $roomToken,
            'code' => '',
            'name_en' => 'No code',
            'name_ar' => 'بدون رمز',
        ])['status'], 'A room without a code is refused by redirect');
        same($roomsBefore + 1, $count('rooms'), 'A refused room stores no row');

        $roomEdit = $admin->get('/timetable/rooms/' . $httpRoomId . '/edit');
        same(200, $roomEdit['status'], 'The room edit screen renders');
        ok(str_contains($roomEdit['body'], 'HTTP Room One'), 'The edit screen loads the stored room');

        same(302, $admin->post('/timetable/rooms/' . $httpRoomId, [
            '_csrf_token' => (string) $admin->csrf($roomEdit['body']),
            'code' => 'HTTP-R1',
            'name_en' => 'HTTP Room One (widened)',
            'name_ar' => 'قاعة اتش تي تي بي',
            'capacity' => '30',
            'kind' => 'classroom',
            'is_active' => '1',
        ])['status'], 'Correcting a room redirects');
        same(30, (int) $scalar("SELECT capacity FROM rooms WHERE id = {$httpRoomId}"), 'The corrected capacity is stored');

        $httpSlotId = (int) $scalar("SELECT id FROM timetables WHERE academic_year_id = {$activeYearId} AND class_id = {$classId} AND day_of_week = 2 AND period_number = 1 LIMIT 1");
        ok($httpSlotId > 0, 'An existing lesson is available to place in a room');

        same(302, $admin->post('/timetable/' . $httpSlotId . '/room', [
            '_csrf_token' => $formToken,
            'class_id' => (string) $classId,
            'room_id' => (string) $httpRoomId,
        ])['status'], 'Placing a lesson in a room redirects');
        same($httpRoomId, (int) $scalar("SELECT room_id FROM timetables WHERE id = {$httpSlotId}"), 'The lesson holds the room');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'timetable.room_assigned' AND entity_id = {$httpSlotId}"), 'Placing a lesson in a room is audited');

        $otherClassRow = $pdo->query("SELECT id FROM classes WHERE academic_year_id = {$activeYearId} AND id <> {$classId} AND is_active = 1 LIMIT 1")->fetch();
        if ($otherClassRow === false) {
            $gradeRow = $pdo->query("SELECT grade_id FROM classes WHERE id = {$classId}")->fetch();
            $pdo->prepare('INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES (:grade, :year, :name, 1)')
                ->execute(['grade' => (int) $gradeRow['grade_id'], 'year' => $activeYearId, 'name' => 'HTTP Room Class']);
            $otherClassId = (int) $pdo->lastInsertId();
            $ownFixture = true;
        } else {
            $otherClassId = (int) $otherClassRow['id'];
            $ownFixture = false;
        }

        if ($otherClassId > 0) {
            $pdo->prepare(
                "INSERT INTO timetables (academic_year_id, class_id, day_of_week, period_number, subject_id, teacher_id, origin)
                 VALUES (:year, :class, 2, 1, :subject, NULL, 'manual')"
            )->execute(['year' => $activeYearId, 'class' => $otherClassId, 'subject' => $subjectId]);
            $otherSlotId = (int) $pdo->lastInsertId();

            same(302, $admin->post('/timetable/' . $otherSlotId . '/room', [
                '_csrf_token' => $formToken,
                'class_id' => (string) $otherClassId,
                'room_id' => (string) $httpRoomId,
            ])['status'], 'Attempting to double-book a room redirects');
            same(0, (int) $scalar("SELECT COUNT(*) FROM timetables WHERE id = {$otherSlotId} AND room_id IS NOT NULL"), 'A double-booked room is refused');

            $pdo->exec("DELETE FROM timetables WHERE id = {$otherSlotId}");
            if ($ownFixture) {
                $pdo->exec("DELETE FROM classes WHERE id = {$otherClassId}");
            }
        } else {
            skipped('Room double-booking over HTTP (no second class in the active year)');
        }

        same(302, $admin->post('/timetable/' . $httpSlotId . '/room', [
            '_csrf_token' => $formToken,
            'class_id' => (string) $classId,
            'room_id' => '',
        ])['status'], 'Taking a lesson out of its room redirects');
        same(0, (int) $scalar("SELECT COUNT(*) FROM timetables WHERE id = {$httpSlotId} AND room_id IS NOT NULL"), 'A cleared room leaves the lesson unplaced');

        $coverage = $admin->get('/timetable/coverage');
        same(200, $coverage['status'], 'The coverage report renders');
        ok(str_contains($coverage['body'], 'n-table-stack'), 'The coverage report draws its table');

        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'timetable.room_created' AND entity_id = {$httpRoomId}"), 'Adding a room is audited');
        same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'timetable.room_updated' AND entity_id = {$httpRoomId}"), 'Correcting a room is audited');
        same(419, $anon->post('/timetable/rooms', [])['status'], 'An anonymous room write is rejected before it reaches the controller');
        same(419, $anon->post('/timetable/' . $httpSlotId . '/room', [])['status'], 'An anonymous room assignment is rejected before it reaches the controller');

        same(302, $admin->post('/timetable/rooms/' . $httpRoomId . '/deactivate', [
            '_csrf_token' => $roomToken,
        ])['status'], 'Deactivating a room redirects');
        same(1, (int) $scalar("SELECT COUNT(*) FROM rooms WHERE id = {$httpRoomId}"), 'A deactivated room keeps its row');
        same(0, (int) $scalar("SELECT is_active FROM rooms WHERE id = {$httpRoomId}"), 'The deactivated room is inactive');

    // ------------------------------------------------------- finance billing
    http_out();
    http_out('Finance applicability and the billing run');

    $billingPage = $admin->get('/finance/billing');
    same(200, $billingPage['status'], 'The billing screen renders');
    same(302, $anon->get('/finance/billing')['status'], 'The billing screen requires authentication');
    same(403, $limited->get('/finance/billing')['status'], 'A user without finance.manage is denied the billing screen');
    same(403, $limited->post('/finance/billing', ['_csrf_token' => $limitedCsrf])['status'], 'A user without finance.manage is denied the billing run');
    same(419, $anon->post('/finance/billing', [])['status'], 'An anonymous billing run is rejected before it reaches the controller');
same(403, $limited->get('/finance/governance')['status'], 'A role without finance.manage is denied the governance screen');
same(419, $anon->post('/records/retention/holds', [])['status'], 'An anonymous legal hold is rejected before it reaches the controller');
same(403, $limited->get('/records/retention')['status'], 'A role without records.manage is denied the retention screen');
same(419, $anon->post('/data-governance/domains', [])['status'], 'An anonymous data domain is rejected before it reaches the controller');
same(403, $limited->get('/data-governance')['status'], 'A role without data.manage is denied the data governance screen');
same(200, $limited->get('/help')['status'], 'The help page is open to every signed-in role');
same(302, $limited->post('/help/feedback', [
    '_csrf_token' => $limitedCsrf,
    'category' => 'question',
    'subject' => 'How do I print a class list',
    'message' => 'I need to know where the printable class list lives in this system.',
])['status'], 'A restricted role can submit feedback through the help channel');
same(403, $limited->get('/help/feedback')['status'], 'A role without help.manage cannot read the help queue');
same(419, $anon->post('/help/feedback', [])['status'], 'An anonymous feedback submission is rejected before it reaches the controller');

    $structuresPage = $admin->get('/finance/structures');
    same(200, $structuresPage['status'], 'The fee structures screen renders');
    $structureToken = (string) $admin->csrf($structuresPage['body']);

    $billingCategoryId = (int) $scalar('SELECT id FROM fee_categories ORDER BY id LIMIT 1');
    ok($billingCategoryId > 0, 'A fee category is available to bill on');

    // The billing fixtures own their whole world: a grade, a class in it, a
    // class in a second grade, and one student. A grade-wide fee filed against
    // a shared grade would bill every child in it, and the assertions would be
    // meaningless.
    $pdo->exec("DELETE FROM fee_structures WHERE name_en LIKE 'HTTP Fee%' OR name_en LIKE 'HTTP Fee Scope%'");
    $pdo->exec("DELETE FROM student_enrollments WHERE student_id IN (SELECT id FROM students WHERE student_code LIKE 'HTTP-FEE-%')");
    $pdo->exec("DELETE FROM students WHERE student_code LIKE 'HTTP-FEE-%'");
    $pdo->exec("DELETE FROM classes WHERE name IN ('HTTP Fee Class', 'HTTP Fee Other')");
    $pdo->exec("DELETE FROM grades WHERE name_en IN ('HTTP Fee Grade', 'HTTP Fee Other Grade')");

    $pdo->exec("INSERT INTO grades (name_en, name_ar, sort_order, is_active) VALUES ('HTTP Fee Grade', 'صف الرسوم', 97, 1)");
    $feeGradeId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO grades (name_en, name_ar, sort_order, is_active) VALUES ('HTTP Fee Other Grade', 'صف آخر', 98, 1)");
    $feeOtherGradeId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$feeGradeId}, {$activeYearId}, 'HTTP Fee Class', 1)");
    $feeClassId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$feeOtherGradeId}, {$activeYearId}, 'HTTP Fee Other', 1)");
    $feeOtherClassId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
                VALUES ('HTTP-FEE-1', 'HTTP Fee Student', 'm', '2012-05-05', 'muslim', 'active')");
    $feeStudentId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
                VALUES ({$feeStudentId}, {$activeYearId}, {$feeGradeId}, {$feeClassId}, '2026-09-01', 'active')");

    $structuresBefore = $count('fee_structures');
    same(302, $admin->post('/finance/structures', [
        '_csrf_token' => $structureToken,
        'grade_id' => (string) $feeGradeId,
        'class_id' => '',
        'student_id' => '',
        'fee_category_id' => (string) $billingCategoryId,
        'name_en' => 'HTTP Fee Grade',
        'name_ar' => 'رسم الصف',
        'amount' => '120',
        'due_date' => '',
    ])['status'], 'Adding a grade-wide fee redirects');
    same($structuresBefore + 1, $count('fee_structures'), 'The fee is stored once');
    $httpGradeFeeId = (int) $scalar("SELECT id FROM fee_structures WHERE name_en = 'HTTP Fee Grade'");
    same('0', (string) $scalar("SELECT COUNT(*) FROM fee_structures WHERE id = {$httpGradeFeeId} AND (class_id IS NOT NULL OR student_id IS NOT NULL)"), 'A grade-wide fee stores no narrowing');

    // The same category narrowed to the class wins over the grade fee.
    same(302, $admin->post('/finance/structures', [
        '_csrf_token' => $structureToken,
        'grade_id' => (string) $feeGradeId,
        'class_id' => (string) $feeClassId,
        'student_id' => '',
        'fee_category_id' => (string) $billingCategoryId,
        'name_en' => 'HTTP Fee Class',
        'name_ar' => 'رسم الشعبة',
        'amount' => '150',
        'due_date' => '',
    ])['status'], 'Adding a class fee redirects');
    $httpClassFeeId = (int) $scalar("SELECT id FROM fee_structures WHERE name_en = 'HTTP Fee Class'");
    same($feeClassId, (int) $scalar("SELECT class_id FROM fee_structures WHERE id = {$httpClassFeeId}"), 'The class fee stores its class');

    // A class in another grade is a mismatched narrowing and must be refused.
    same(302, $admin->post('/finance/structures', [
        '_csrf_token' => $structureToken,
        'grade_id' => (string) $feeGradeId,
        'class_id' => (string) $feeOtherClassId,
        'student_id' => '',
        'fee_category_id' => (string) $billingCategoryId,
        'name_en' => 'HTTP Fee Mismatch',
        'name_ar' => 'تعارض',
        'amount' => '10',
        'due_date' => '',
    ])['status'], 'A mismatched class is refused by redirect');
    same(0, (int) $scalar("SELECT COUNT(*) FROM fee_structures WHERE name_en = 'HTTP Fee Mismatch'"), 'A mismatched narrowing stores no row');

    $reachPage = $admin->get('/finance/structures');
    same(200, $reachPage['status'], 'The structures screen renders after the fees are added');
    ok(str_contains($reachPage['body'], 'HTTP Fee Class'), 'The structures screen lists the new fee');

    // Preview creates nothing; the confirmed press creates exactly one invoice
    // for the one fixture student, and a second press creates none.
    $previewPage = $admin->get('/finance/billing');
    same(200, $previewPage['status'], 'The billing preview renders');
    ok(str_contains($previewPage['body'], 'HTTP Fee Class'), 'The preview lists the winning fee');
    $fixtureInvoices = static fn (): int => (int) $scalar("SELECT COUNT(*) FROM student_invoices WHERE student_id = {$feeStudentId}");
    same(0, $fixtureInvoices(), 'The preview creates no invoice');
    $billingToken = (string) $admin->csrf($previewPage['body']);

    same(302, $admin->post('/finance/billing', ['_csrf_token' => $billingToken])['status'], 'Running the billing redirects');
    same(1, $fixtureInvoices(), 'The run creates one invoice for the one fixture student');
    same($httpClassFeeId, (int) $scalar("SELECT fee_structure_id FROM student_invoices WHERE student_id = {$feeStudentId}"), 'The invoice points back at the winning structure');
    same('150.00', (string) $scalar("SELECT total_amount FROM student_invoices WHERE student_id = {$feeStudentId}"), 'The invoice carries the class amount');
    same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'finance.billing_run'"), 'The run is audited once');

    $afterRun = $admin->get('/finance/billing');
    same(302, $admin->post('/finance/billing', ['_csrf_token' => (string) $admin->csrf($afterRun['body'])])['status'], 'A second run redirects');
    same(1, $fixtureInvoices(), 'A second run bills nothing again');
    same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'finance.billing_run'"), 'An empty run is not audited');
    same(0, (int) $scalar("SELECT COUNT(*) FROM assessments WHERE class_id = {$feeClassId}"), 'A billing run never writes an assessment row');

    // Put the throwaway world back the way it was found.
    $pdo->exec("DELETE FROM student_invoices WHERE student_id = {$feeStudentId}");
    $pdo->exec("DELETE FROM fee_structures WHERE id IN ({$httpGradeFeeId}, {$httpClassFeeId})");
    $pdo->exec("DELETE FROM student_enrollments WHERE student_id = {$feeStudentId}");
    $pdo->exec("DELETE FROM students WHERE id = {$feeStudentId}");
    $pdo->exec("DELETE FROM classes WHERE id IN ({$feeClassId}, {$feeOtherClassId})");
    $pdo->exec("DELETE FROM grades WHERE id IN ({$feeGradeId}, {$feeOtherGradeId})");

    // ------------------------------------- assets, maintenance, announcements
    http_out();
    http_out('Assets and maintenance');

    same(200, $admin->get('/assets')['status'], 'GET /assets renders');
    $assetCreatePage = $admin->get('/assets/create');
    same(200, $assetCreatePage['status'], 'GET /assets/create renders');
    $assetToken = (string) $admin->csrf($assetCreatePage['body']);
    same(302, $admin->post('/assets', [
        'name' => 'HTTP Projector',
        'category' => 'it',
        'serial_no' => 'SN-HTTP-1',
        'condition_state' => 'good',
        '_csrf_token' => $assetToken,
    ])['status'], 'POST /assets registers an asset');
    $httpAssetId = (int) $scalar("SELECT id FROM assets WHERE name = 'HTTP Projector' ORDER BY id DESC LIMIT 1");
    ok($httpAssetId > 0, 'The asset is stored');
    $assetShow = $admin->get('/assets/' . $httpAssetId);
    same(200, $assetShow['status'], 'GET /assets/{id} renders');
    ok(str_contains($assetShow['body'], 'HTTP Projector'), 'The asset page shows the registered name');
    ok(str_contains($assetShow['body'], 'AST-2026-'), 'The asset page shows its generated code');

    same(200, $admin->get('/maintenance')['status'], 'GET /maintenance renders');
    $maintenanceCreate = $admin->get('/maintenance/create');
    same(200, $maintenanceCreate['status'], 'GET /maintenance/create renders');
    $maintenanceToken = (string) $admin->csrf($maintenanceCreate['body']);
    same(302, $admin->post('/maintenance', [
        'asset_id' => (string) $httpAssetId,
        'problem' => 'HTTP suite: the lamp does not light up.',
        'priority' => 'normal',
        '_csrf_token' => $maintenanceToken,
    ])['status'], 'POST /maintenance reports a fault');
    $httpRequestId = (int) $scalar("SELECT id FROM asset_maintenance_requests WHERE asset_id = {$httpAssetId} ORDER BY id DESC LIMIT 1");
    ok($httpRequestId > 0, 'The repair request is stored');
    $httpAdminId = (int) $scalar("SELECT id FROM users WHERE username = 'http_admin' LIMIT 1");
    $requestPage = $admin->get('/maintenance/' . $httpRequestId);
    same(200, $requestPage['status'], 'GET /maintenance/{id} renders');
    $requestToken = (string) $admin->csrf($requestPage['body']);
    same(302, $admin->post('/maintenance/' . $httpRequestId . '/assign', [
        'assignee_id' => (string) $httpAdminId,
        'priority' => 'normal',
        '_csrf_token' => $requestToken,
    ])['status'], 'Assigning a repair redirects');
    same(302, $admin->post('/maintenance/' . $httpRequestId . '/start', ['_csrf_token' => $requestToken])['status'], 'Starting a repair redirects');
    same('in_repair', (string) $scalar("SELECT status FROM assets WHERE id = {$httpAssetId}"), 'Starting the repair takes the asset out of service');
    same(302, $admin->post('/maintenance/' . $httpRequestId . '/resolve', [
        'resolution' => 'HTTP suite: replaced the lamp.',
        'repair_cost' => '10.00',
        '_csrf_token' => $requestToken,
    ])['status'], 'Resolving a repair redirects');
    same(302, $admin->post('/maintenance/' . $httpRequestId . '/verify', ['_csrf_token' => $requestToken])['status'], 'Verifying a repair redirects');
    same('verified', (string) $scalar("SELECT status FROM asset_maintenance_requests WHERE id = {$httpRequestId}"), 'The request ends verified');
    same('in_service', (string) $scalar("SELECT status FROM assets WHERE id = {$httpAssetId}"), 'Verification returns the asset to service');

    $assetShow = $admin->get('/assets/' . $httpAssetId);
    $retireToken = (string) $admin->csrf($assetShow['body']);
    same(302, $admin->post('/assets/' . $httpAssetId . '/retire', [
        'retire_reason' => 'HTTP suite: end of life.',
        '_csrf_token' => $retireToken,
    ])['status'], 'Retiring an asset redirects');
    same('retired', (string) $scalar("SELECT status FROM assets WHERE id = {$httpAssetId}"), 'The asset is retired');

    http_out();
    http_out('Announcements');
    same(200, $admin->get('/announcements')['status'], 'GET /announcements renders');
    $announcementCreate = $admin->get('/announcements/create');
    same(200, $announcementCreate['status'], 'GET /announcements/create renders');
    $announcementToken = (string) $admin->csrf($announcementCreate['body']);
    same(302, $admin->post('/announcements', [
        'title_en' => 'HTTP Sports Day',
        'title_ar' => 'يوم رياضي',
        'body_en' => 'HTTP suite announcement body.',
        'body_ar' => 'نص إعلان اختبار الواجهة.',
        'audience' => 'all',
        'priority' => 'normal',
        '_csrf_token' => $announcementToken,
    ])['status'], 'POST /announcements saves a draft');
    $httpAnnouncementId = (int) $scalar("SELECT id FROM announcements WHERE title_en = 'HTTP Sports Day' ORDER BY id DESC LIMIT 1");
    ok($httpAnnouncementId > 0, 'The announcement is stored');
    $announcementShow = $admin->get('/announcements/' . $httpAnnouncementId);
    same(200, $announcementShow['status'], 'GET /announcements/{id} renders');
    $announcementPageToken = (string) $admin->csrf($announcementShow['body']);
    same(302, $admin->post('/announcements/' . $httpAnnouncementId . '/publish', ['_csrf_token' => $announcementPageToken])['status'], 'Publishing an announcement redirects');
    same('published', (string) $scalar("SELECT status FROM announcements WHERE id = {$httpAnnouncementId}"), 'The announcement is published');
    $announcementShow = $admin->get('/announcements/' . $httpAnnouncementId);
    same(302, $admin->post('/announcements/' . $httpAnnouncementId . '/acknowledge', ['_csrf_token' => (string) $admin->csrf($announcementShow['body'])])['status'], 'Confirming reading redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM announcement_acknowledgements WHERE announcement_id = {$httpAnnouncementId}"), 'The acknowledgement is stored once');

    $templatesPage = $admin->get('/announcements/templates');
    same(200, $templatesPage['status'], 'GET /announcements/templates renders');
    $templateCreate = $admin->get('/announcements/templates/create');
    same(200, $templateCreate['status'], 'GET /announcements/templates/create renders');
    same(302, $admin->post('/announcements/templates', [
        'name_en' => 'HTTP Notice',
        'name_ar' => 'إشعار اختبار',
        'audience' => 'all',
        'title_en' => 'HTTP Notice Title',
        'title_ar' => 'عنوان الإشعار',
        'body_en' => 'HTTP suite template body.',
        'body_ar' => 'نص قالب اختبار الواجهة.',
        '_csrf_token' => (string) $admin->csrf($templateCreate['body']),
    ])['status'], 'POST /announcements/templates creates a template');
    same(1, (int) $scalar("SELECT COUNT(*) FROM announcement_templates WHERE name_en = 'HTTP Notice'"), 'The template is stored');

    // ------------------------------------- access reviews and offboarding
    http_out();
    http_out('Access reviews');
    same(200, $admin->get('/access-reviews')['status'], 'GET /access-reviews renders');
    $reviewCreate = $admin->get('/access-reviews/create');
    same(200, $reviewCreate['status'], 'GET /access-reviews/create renders');
    same(302, $admin->post('/access-reviews', [
        'title' => 'HTTP privileged access review',
        'scope' => 'privileged',
        'notes' => 'Recorded by the HTTP pipeline.',
        '_csrf_token' => (string) $admin->csrf($reviewCreate['body']),
    ])['status'], 'POST /access-reviews starts a review');
    $httpReviewId = (int) $scalar("SELECT id FROM access_reviews WHERE title = 'HTTP privileged access review' ORDER BY id DESC LIMIT 1");
    ok($httpReviewId > 0, 'The review is stored');
    $reviewPage = $admin->get('/access-reviews/' . $httpReviewId);
    same(200, $reviewPage['status'], 'GET /access-reviews/{id} renders');
    $reviewToken = (string) $admin->csrf($reviewPage['body']);
    $reviewAccounts = $pdo->query("SELECT user_id FROM access_review_decisions WHERE review_id = {$httpReviewId} ORDER BY user_id")->fetchAll(\PDO::FETCH_COLUMN);
    ok(count($reviewAccounts) >= 1, 'The review snapshotted at least the administrator account');
    foreach ($reviewAccounts as $reviewUserId) {
        same(302, $admin->post('/access-reviews/' . $httpReviewId . '/decisions/' . (int) $reviewUserId, [
            'decision' => 'keep',
            'reason' => '',
            '_csrf_token' => $reviewToken,
        ])['status'], 'Recording a keep decision redirects');
    }
    same(0, (int) $scalar("SELECT COUNT(*) FROM access_review_decisions WHERE review_id = {$httpReviewId} AND decision = 'pending'"), 'Every reviewed account has a decision');
    same(302, $admin->post('/access-reviews/' . $httpReviewId . '/complete', ['_csrf_token' => $reviewToken])['status'], 'Completing a review redirects');
    same('completed', (string) $scalar("SELECT status FROM access_reviews WHERE id = {$httpReviewId}"), 'The review is completed');
    same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'access_review.completed' AND entity_id = {$httpReviewId}"), 'Completing a review is audited');

    http_out();
    http_out('Offboarding');
    $leaverRole = (int) $scalar("SELECT id FROM roles WHERE code = 'staff' LIMIT 1");
    $pdo->prepare("INSERT INTO users (school_id, username, password_hash, full_name, role_id, is_active) VALUES (1, 'http_leaver', ?, 'HTTP Leaver', ?, 1)")
        ->execute([password_hash('HttpSuite!2026', PASSWORD_BCRYPT), $leaverRole]);
    $leaverId = (int) $scalar("SELECT id FROM users WHERE username = 'http_leaver' LIMIT 1");
    ok($leaverId > 0, 'A leaver account exists for the offboarding run');

    same(200, $admin->get('/offboarding')['status'], 'GET /offboarding renders');
    $offboardingCreate = $admin->get('/offboarding/create');
    same(200, $offboardingCreate['status'], 'GET /offboarding/create renders');
    same(302, $admin->post('/offboarding', [
        'user_id' => (string) $leaverId,
        'last_working_day' => date('Y-m-d'),
        'reason' => 'HTTP pipeline: contract ended.',
        '_csrf_token' => (string) $admin->csrf($offboardingCreate['body']),
    ])['status'], 'POST /offboarding opens a case');
    $httpCaseId = (int) $scalar("SELECT id FROM offboarding_cases WHERE user_id = {$leaverId} AND status = 'open' ORDER BY id DESC LIMIT 1");
    ok($httpCaseId > 0, 'The offboarding case is stored');
    $casePage = $admin->get('/offboarding/' . $httpCaseId);
    same(200, $casePage['status'], 'GET /offboarding/{id} renders');
    $caseToken = (string) $admin->csrf($casePage['body']);
    foreach (['handover', 'assets_returned', 'data_transferred'] as $caseTask) {
        same(302, $admin->post('/offboarding/' . $httpCaseId . '/tasks', [
            'task_key' => $caseTask,
            'done' => '1',
            'note' => 'Done by the HTTP pipeline.',
            '_csrf_token' => $caseToken,
        ])['status'], 'Ticking ' . $caseTask . ' redirects');
    }
    same(3, (int) $scalar("SELECT COUNT(*) FROM offboarding_tasks WHERE case_id = {$httpCaseId} AND is_done = 1 AND task_key NOT IN ('access_suspended','sessions_revoked','mfa_reset')"), 'The three human tasks are done');
    $epochBefore = (int) $scalar("SELECT session_epoch FROM users WHERE id = {$leaverId}");
    same(302, $admin->post('/offboarding/' . $httpCaseId . '/complete', ['_csrf_token' => $caseToken])['status'], 'Completing a case redirects');
    same('completed', (string) $scalar("SELECT status FROM offboarding_cases WHERE id = {$httpCaseId}"), 'The case is completed');
    same(0, (int) $scalar("SELECT is_active FROM users WHERE id = {$leaverId}"), 'Completion disables the account');
    same($epochBefore + 1, (int) $scalar("SELECT session_epoch FROM users WHERE id = {$leaverId}"), 'Completion ends every live session');
    same(1, (int) $scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'offboarding.completed' AND entity_id = {$httpCaseId}"), 'Completing a case is audited');

    http_out();
    http_out('School improvement');
    same(200, $admin->get('/improvement')['status'], 'GET /improvement renders');
    $improvementCreate = $admin->get('/improvement/create');
    same(200, $improvementCreate['status'], 'GET /improvement/create renders');
    same(302, $admin->post('/improvement', [
        '_csrf_token' => (string) $admin->csrf($improvementCreate['body']),
        'title' => 'HTTP improvement plan',
    ])['status'], 'POST /improvement creates a draft');
    $httpPlanId = (int) $scalar("SELECT id FROM improvement_plans WHERE title = 'HTTP improvement plan' ORDER BY id DESC LIMIT 1");
    ok($httpPlanId > 0, 'The improvement plan is stored');
    $httpPlanPage = $admin->get('/improvement/' . $httpPlanId);
    same(200, $httpPlanPage['status'], 'GET /improvement/{id} renders');
    $httpPlanToken = (string) $admin->csrf($httpPlanPage['body']);
    same(302, $admin->post('/improvement/' . $httpPlanId . '/goals', [
        '_csrf_token' => $httpPlanToken,
        'title' => 'Raise attendance',
        'target' => 'From 88% to 94%',
    ])['status'], 'POST a goal redirects');
    $httpGoalId = (int) $scalar("SELECT id FROM improvement_goals WHERE plan_id = {$httpPlanId} ORDER BY id DESC LIMIT 1");
    ok($httpGoalId > 0, 'The goal is stored');
    same(302, $admin->post('/improvement/' . $httpPlanId . '/activate', ['_csrf_token' => $httpPlanToken])['status'], 'Activating the plan redirects');
    same('active', (string) $scalar("SELECT status FROM improvement_plans WHERE id = {$httpPlanId}"), 'The plan is active');
    same(302, $admin->post('/improvement/' . $httpPlanId . '/goals/' . $httpGoalId . '/actions', [
        '_csrf_token' => $httpPlanToken,
        'description' => 'Call absent guardians weekly',
    ])['status'], 'POST an action redirects');
    $httpActionId = (int) $scalar("SELECT id FROM improvement_actions WHERE goal_id = {$httpGoalId} ORDER BY id DESC LIMIT 1");
    ok($httpActionId > 0, 'The action is stored');
    same(302, $admin->post('/improvement/' . $httpPlanId . '/actions/' . $httpActionId . '/start', ['_csrf_token' => $httpPlanToken])['status'], 'Starting an action redirects');
    same(302, $admin->post('/improvement/' . $httpPlanId . '/actions/' . $httpActionId . '/evidence', [
        '_csrf_token' => $httpPlanToken,
        'note' => 'Weekly call log, 14 families reached.',
    ])['status'], 'Adding evidence redirects');
    same(302, $admin->post('/improvement/' . $httpPlanId . '/actions/' . $httpActionId . '/done', ['_csrf_token' => $httpPlanToken])['status'], 'Completing the action redirects');
    same('done', (string) $scalar("SELECT status FROM improvement_actions WHERE id = {$httpActionId}"), 'The action is done');

    http_out('Teacher collaboration');
    same(200, $admin->get('/collaboration')['status'], 'GET /collaboration renders');
    $collabCreate = $admin->get('/collaboration/create');
    same(200, $collabCreate['status'], 'GET /collaboration/create renders');
    same(302, $admin->post('/collaboration', [
        '_csrf_token' => (string) $admin->csrf($collabCreate['body']),
        'code' => 'HTTP-QA',
        'name_en' => 'HTTP planning space',
        'name_ar' => 'مساحة تخطيط الاختبار',
    ])['status'], 'POST /collaboration creates a space');
    $httpSpaceId = (int) $scalar("SELECT id FROM planning_spaces WHERE code = 'HTTP-QA'");
    ok($httpSpaceId > 0, 'The planning space is stored');
    $httpSpacePage = $admin->get('/collaboration/' . $httpSpaceId);
    same(200, $httpSpacePage['status'], 'GET /collaboration/{id} renders');
    $httpSpaceToken = (string) $admin->csrf($httpSpacePage['body']);
    same(302, $admin->post('/collaboration/' . $httpSpaceId . '/notes', [
        '_csrf_token' => $httpSpaceToken,
        'title' => 'HTTP note',
        'body' => 'A full note body for the HTTP test.',
    ])['status'], 'POST a note redirects');
    $httpNoteId = (int) $scalar("SELECT id FROM planning_notes WHERE space_id = {$httpSpaceId} ORDER BY id DESC LIMIT 1");
    ok($httpNoteId > 0, 'The note is stored');
    same(302, $admin->post('/collaboration/' . $httpSpaceId . '/notes/' . $httpNoteId . '/replies', [
        '_csrf_token' => $httpSpaceToken,
        'body' => 'Agreed; I will share the moderation samples.',
    ])['status'], 'POST a reply redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM planning_replies WHERE note_id = {$httpNoteId}"), 'The reply is stored');
    same(302, $admin->post('/collaboration/' . $httpSpaceId . '/notes/' . $httpNoteId . '/pin', ['_csrf_token' => $httpSpaceToken])['status'], 'Pinning a note redirects');
    same(1, (int) $scalar("SELECT is_pinned FROM planning_notes WHERE id = {$httpNoteId}"), 'The note is pinned');
    same(302, $admin->post('/collaboration/' . $httpSpaceId . '/deactivate', ['_csrf_token' => $httpSpaceToken])['status'], 'Archiving a space redirects');
    same(0, (int) $scalar("SELECT is_active FROM planning_spaces WHERE id = {$httpSpaceId}"), 'The space is archived');

    http_out('Emergency plans');
    same(200, $admin->get('/emergency')['status'], 'GET /emergency renders');
    $emergencyCreate = $admin->get('/emergency/create');
    same(200, $emergencyCreate['status'], 'GET /emergency/create renders');
    same(302, $admin->post('/emergency', [
        '_csrf_token' => (string) $admin->csrf($emergencyCreate['body']),
        'title' => 'HTTP evacuation plan',
        'plan_type' => 'evacuation',
        'version' => '1',
        'next_review_on' => date('Y-m-d', strtotime('+180 days')),
    ])['status'], 'POST /emergency saves a draft');
    $httpEmergencyId = (int) $scalar("SELECT id FROM emergency_plans WHERE title = 'HTTP evacuation plan' ORDER BY id DESC LIMIT 1");
    ok($httpEmergencyId > 0, 'The emergency plan is stored');
    $emergencyPage = $admin->get('/emergency/' . $httpEmergencyId);
    same(200, $emergencyPage['status'], 'GET /emergency/{id} renders');
    $emergencyToken = (string) $admin->csrf($emergencyPage['body']);
    same(302, $admin->post('/emergency/' . $httpEmergencyId . '/approve', ['_csrf_token' => $emergencyToken])['status'], 'Approving a plan redirects');
    same('approved', (string) $scalar("SELECT status FROM emergency_plans WHERE id = {$httpEmergencyId}"), 'The plan is approved');
    same(302, $admin->post('/emergency/' . $httpEmergencyId . '/drills', [
        '_csrf_token' => $emergencyToken,
        'drilled_on' => date('Y-m-d'),
        'outcome' => 'completed',
        'participants' => '250',
        'duration_minutes' => '12',
        'findings' => 'All zones cleared in twelve minutes.',
    ])['status'], 'Recording a drill redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM emergency_drills WHERE plan_id = {$httpEmergencyId}"), 'The drill is stored');
    same(302, $admin->post('/emergency/' . $httpEmergencyId . '/retire', [
        '_csrf_token' => $emergencyToken,
        'reason' => 'Superseded by the next revision.',
    ])['status'], 'Retiring a plan redirects');
    same('retired', (string) $scalar("SELECT status FROM emergency_plans WHERE id = {$httpEmergencyId}"), 'The plan is retired');
    same(403, $limited->get('/emergency')['status'], 'A role without emergency permission is denied');
    http_out('Safety inspections');
    same(200, $admin->get('/safety')['status'], 'GET /safety renders');
    $safetyCreate = $admin->get('/safety/create');
    same(200, $safetyCreate['status'], 'GET /safety/create renders');
    same(302, $admin->post('/safety', [
        '_csrf_token' => (string) $admin->csrf($safetyCreate['body']),
        'area' => 'buildings',
        'inspected_on' => date('Y-m-d'),
        'summary' => 'HTTP safety walk of the main building.',
    ])['status'], 'POST /safety opens an inspection');
    $httpInspectionId = (int) $scalar("SELECT id FROM safety_inspections WHERE area = 'buildings' AND summary = 'HTTP safety walk of the main building.' ORDER BY id DESC LIMIT 1");
    ok($httpInspectionId > 0, 'The safety inspection is stored');
    $safetyPage = $admin->get('/safety/' . $httpInspectionId);
    same(200, $safetyPage['status'], 'GET /safety/{id} renders');
    $safetyToken = (string) $admin->csrf($safetyPage['body']);
    same(302, $admin->post('/safety/' . $httpInspectionId . '/checks', [
        '_csrf_token' => $safetyToken,
        'label' => 'Emergency exits unobstructed',
        'result' => 'pass',
    ])['status'], 'Adding a checklist line redirects');
    same(1, (int) $scalar("SELECT COUNT(*) FROM safety_check_items WHERE inspection_id = {$httpInspectionId}"), 'The checklist line is stored');
    same(302, $admin->post('/safety/' . $httpInspectionId . '/findings', [
        '_csrf_token' => $safetyToken,
        'severity' => 'high',
        'description' => 'Fire door is propped open by a chair.',
        'corrective_action' => 'Remove the chair and mark the door.',
    ])['status'], 'Raising a finding redirects');
    $httpFindingId = (int) $scalar("SELECT id FROM safety_findings WHERE inspection_id = {$httpInspectionId} ORDER BY id DESC LIMIT 1");
    ok($httpFindingId > 0, 'The finding is stored');
    same(302, $admin->post('/safety/' . $httpInspectionId . '/findings/' . $httpFindingId . '/correct', [
        '_csrf_token' => $safetyToken,
        'note' => 'Chair removed; door marked keep closed.',
    ])['status'], 'Correcting a finding redirects');
    same('corrected', (string) $scalar("SELECT status FROM safety_findings WHERE id = {$httpFindingId}"), 'The finding is corrected');
    same(302, $admin->post('/safety/' . $httpInspectionId . '/close', ['_csrf_token' => $safetyToken])['status'], 'Closing without verification is a redirect');
    same('open', (string) $scalar("SELECT status FROM safety_inspections WHERE id = {$httpInspectionId}"), 'An unverified finding keeps the inspection open');
    same(403, $limited->get('/safety')['status'], 'A role without safety permission is denied');
    http_out('Trips and consent');
    same(200, $admin->get('/trips')['status'], 'GET /trips renders');
    $tripCreate = $admin->get('/trips/create');
    same(200, $tripCreate['status'], 'GET /trips/create renders');
    $tripToken = (string) $admin->csrf($tripCreate['body']);
    $tripStart = date('Y-m-d\TH:i', strtotime('+20 days 08:00'));
    $tripEnd = date('Y-m-d\TH:i', strtotime('+20 days 14:00'));
    same(302, $admin->post('/trips', [
        '_csrf_token' => $tripToken,
        'title' => 'HTTP trip with reversed times',
        'destination' => 'HTTP museum',
        'starts_at' => $tripEnd,
        'ends_at' => $tripStart,
    ])['status'], 'A trip whose end precedes its start is refused with a redirect');
    same(0, (int) $scalar("SELECT COUNT(*) FROM trips WHERE title = 'HTTP trip with reversed times'"), 'The refused trip was not stored');
    same(302, $admin->post('/trips', [
        '_csrf_token' => $tripToken,
        'title' => 'HTTP Grade 5 museum trip',
        'destination' => 'HTTP National Museum',
        'purpose' => 'A visit created by the HTTP pipeline suite.',
        'starts_at' => $tripStart,
        'ends_at' => $tripEnd,
        'cost_per_student' => '15.00',
    ])['status'], 'POST /trips plans a trip');
    $httpTripId = (int) $scalar("SELECT id FROM trips WHERE title = 'HTTP Grade 5 museum trip' ORDER BY id DESC LIMIT 1");
    ok($httpTripId > 0, 'The trip is stored');
    ok((bool) preg_match('/^TR-\d{4}-\d{4}$/', (string) $scalar("SELECT reference FROM trips WHERE id = {$httpTripId}")), 'The trip has a sequential reference');
    $tripPage = $admin->get('/trips/' . $httpTripId);
    same(200, $tripPage['status'], 'GET /trips/{id} renders');

    $tripCodeA = 'HTTP-TRIP-A-' . strtoupper(bin2hex(random_bytes(2)));
    $tripCodeB = 'HTTP-TRIP-B-' . strtoupper(bin2hex(random_bytes(2)));
    $tripYearId = (int) $scalar('SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1');
    $tripGradeId = (int) $scalar('SELECT id FROM grades ORDER BY id LIMIT 1');
    $tripStudent = $pdo->prepare(
        "INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
         VALUES (?, ?, 'f', '2014-06-01', 'muslim', 'active')"
    );
    $tripEnroll = $pdo->prepare(
        'INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
         VALUES (?, ?, ?, NULL, ?, ?)'
    );
    $tripStudentIds = [];
    foreach ([$tripCodeA, $tripCodeB] as $index => $code) {
        $tripStudent->execute([$code, 'HTTP Trip Learner ' . ($index + 1)]);
        $tripStudentIds[$index] = (int) $pdo->lastInsertId();
        $tripEnroll->execute([$tripStudentIds[$index], $tripYearId, $tripGradeId, date('Y-m-d'), 'active']);
    }
    $pdo->prepare('INSERT INTO guardians (full_name, phone, relationship_type, created_at, updated_at) VALUES (?, ?, ?, ?, ?)')
        ->execute(['HTTP Trip Guardian', '01000000000', 'father', date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
    $tripGuardianId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, created_at) VALUES (?, ?, ?, 1, ?)')
        ->execute([$tripStudentIds[0], $tripGuardianId, 'father', date('Y-m-d H:i:s')]);

    same(302, $admin->post('/trips/' . $httpTripId . '/participants', [
        '_csrf_token' => $tripToken,
        'student_code' => 'NO-SUCH-TRIP-CODE',
    ])['status'], 'Inviting an unknown learner is refused with a redirect');
    same(0, (int) $scalar("SELECT COUNT(*) FROM trip_participants WHERE trip_id = {$httpTripId}"), 'No participant was stored for the unknown learner');
    same(302, $admin->post('/trips/' . $httpTripId . '/participants', [
        '_csrf_token' => $tripToken,
        'student_code' => $tripCodeA,
    ])['status'], 'POST /trips/{id}/participants invites a learner');
    $httpTripParticipant = (int) $scalar("SELECT id FROM trip_participants WHERE trip_id = {$httpTripId} AND student_id = {$tripStudentIds[0]}");
    ok($httpTripParticipant > 0, 'The participant is stored');
    same('invited', (string) $scalar("SELECT status FROM trip_participants WHERE id = {$httpTripParticipant}"), 'A new participant is invited, not consented');

    same(302, $admin->post('/trips/' . $httpTripId . '/participants/' . $httpTripParticipant . '/decide', [
        '_csrf_token' => $tripToken,
        'decision' => 'consented',
    ])['status'], 'A decision without a guardian is refused with a redirect');
    same('invited', (string) $scalar("SELECT status FROM trip_participants WHERE id = {$httpTripParticipant}"), 'The refused decision did not consent the learner');
    same(302, $admin->post('/trips/' . $httpTripId . '/participants/' . $httpTripParticipant . '/decide', [
        '_csrf_token' => $tripToken,
        'decision' => 'consented',
        'guardian_id' => (string) $tripGuardianId,
        'note' => 'Consent recorded by the HTTP pipeline.',
    ])['status'], 'POST /trips/{id}/participants/{pid}/decide records consent');
    same('consented', (string) $scalar("SELECT status FROM trip_participants WHERE id = {$httpTripParticipant}"), 'The learner is consented');
    same((string) $tripGuardianId, (string) $scalar("SELECT guardian_id FROM trip_participants WHERE id = {$httpTripParticipant}"), 'The consenting guardian is recorded');

    same(302, $admin->post('/trips/' . $httpTripId . '/participants', [
        '_csrf_token' => $tripToken,
        'student_code' => $tripCodeB,
    ])['status'], 'A second learner can be invited');
    $httpTripSecond = (int) $scalar("SELECT id FROM trip_participants WHERE trip_id = {$httpTripId} AND student_id = {$tripStudentIds[1]}");
    ok($httpTripSecond > 0, 'The second participant is stored');
    same(302, $admin->post('/trips/' . $httpTripId . '/approve', ['_csrf_token' => $tripToken])['status'], 'POST /trips/{id}/approve approves the trip');
    same('approved', (string) $scalar("SELECT status FROM trips WHERE id = {$httpTripId}"), 'The trip is approved');
    same(302, $admin->post('/trips/' . $httpTripId . '/complete', ['_csrf_token' => $tripToken])['status'], 'Completion with consent outstanding is a redirect');
    same('approved', (string) $scalar("SELECT status FROM trips WHERE id = {$httpTripId}"), 'A pending participant keeps the trip approved, not completed');
    same(302, $admin->post('/trips/' . $httpTripId . '/participants/' . $httpTripSecond . '/withdraw', [
        '_csrf_token' => $tripToken,
        'reason' => 'HTTP family withdrew the learner.',
    ])['status'], 'POST /trips/{id}/participants/{pid}/withdraw records a withdrawal');
    same('withdrawn', (string) $scalar("SELECT status FROM trip_participants WHERE id = {$httpTripSecond}"), 'The second participant is withdrawn');
    same(302, $admin->post('/trips/' . $httpTripId . '/complete', ['_csrf_token' => $tripToken])['status'], 'POST /trips/{id}/complete completes the trip');
    same('completed', (string) $scalar("SELECT status FROM trips WHERE id = {$httpTripId}"), 'The trip is completed once consent is settled');
    same(403, $limited->get('/trips')['status'], 'A role without trips permission is denied');

    http_out('Student reflections');
    same(200, $admin->get('/reflections/shared')['status'], 'GET /reflections/shared renders for a staff reader');
    $reflectionCode = 'HTTP-REF-' . strtoupper(bin2hex(random_bytes(3)));
    $pdo->prepare(
        "INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
         VALUES (?, 'HTTP Reflection Learner', 'f', '2012-05-01', 'other', 'active')"
    )->execute([$reflectionCode]);
    $reflectionStudentId = (int) $pdo->lastInsertId();
    $insertUser->execute(['u' => $reflectionCode, 'h' => $hash, 'n' => 'HTTP Reflection Learner', 'r' => $studentRoleId]);
    $reflectionUserId = (int) $pdo->lastInsertId();
    $reflectionStudent = new Browser($base, 'reflection-student');
    $reflectionLogin = $reflectionStudent->get('/login');
    $reflectionStudent->post('/login', ['username' => $reflectionCode, 'password' => $password, '_csrf_token' => (string) $reflectionStudent->csrf($reflectionLogin['body'])]);
    $reflectionPage = $reflectionStudent->get('/reflections');
    same(200, $reflectionPage['status'], 'GET /reflections renders for the signed-in learner');
    same(302, $reflectionStudent->post('/reflections', [
        '_csrf_token' => (string) $reflectionStudent->csrf($reflectionPage['body']),
        'title' => 'HTTP shared reflection',
        'body' => 'I learned that reading the question twice saves time.',
        'share_with_tutor' => '1',
    ])['status'], 'POST /reflections saves a shared reflection');
    $httpReflectionId = (int) $scalar("SELECT id FROM student_reflections WHERE title = 'HTTP shared reflection' ORDER BY id DESC LIMIT 1");
    ok($httpReflectionId > 0, 'The shared reflection is stored');
    same(1, (int) $scalar("SELECT share_with_tutor FROM student_reflections WHERE id = {$httpReflectionId}"), 'The learner chose to share it');
    same((string) $reflectionStudentId, (string) $scalar("SELECT student_id FROM student_reflections WHERE id = {$httpReflectionId}"), 'The reflection is stored against the signed-in learner');
    same((string) $reflectionUserId, (string) $scalar("SELECT created_by FROM student_reflections WHERE id = {$httpReflectionId}"), 'The reflection names the signed-in account as author');
    $sharedPage = $admin->get('/reflections/shared');
    ok(str_contains($sharedPage['body'], 'HTTP shared reflection'), 'A shared reflection appears to staff');
    same(302, $reflectionStudent->post('/reflections', [
        '_csrf_token' => (string) $reflectionStudent->csrf($reflectionStudent->get('/reflections')['body']),
        'title' => 'HTTP private reflection',
        'body' => 'This one is only for me. I found long division hard today.',
    ])['status'], 'POST /reflections saves a private reflection');
    $httpPrivateId = (int) $scalar("SELECT id FROM student_reflections WHERE title = 'HTTP private reflection' ORDER BY id DESC LIMIT 1");
    ok($httpPrivateId > 0, 'The private reflection is stored');
    same(0, (int) $scalar("SELECT share_with_tutor FROM student_reflections WHERE id = {$httpPrivateId}"), 'Sharing is off unless the learner asks for it');
    $sharedAfter = $admin->get('/reflections/shared');
    ok(!str_contains($sharedAfter['body'], 'HTTP private reflection'), 'A private reflection never appears to staff');
    $minePage = $reflectionStudent->get('/reflections');
    ok(str_contains($minePage['body'], 'HTTP private reflection') && str_contains($minePage['body'], 'HTTP shared reflection'), 'The learner sees both reflections on their own page');
    same(403, $admin->get('/reflections')['status'], 'A staff account without reflections.write is denied the learner page');
    same(403, $limited->get('/reflections/shared')['status'], 'A role without reflections.view is denied the staff list');
    http_out();
    same(403, $limited->get('/improvement')['status'], 'A role without improvement permission is denied');
    same(403, $limited->get('/collaboration')['status'], 'A role without collaboration permission is denied');
    http_out('Denials for the limited role');
    same(403, $limited->get('/assets')['status'], 'A role without assets permission is denied');
    same(403, $limited->get('/announcements')['status'], 'A role without announcements permission is denied');
    same(403, $limited->get('/access-reviews')['status'], 'A role without access-review permission is denied');
    same(403, $limited->get('/offboarding')['status'], 'A role without offboarding permission is denied');

    // ------------------------------------------------------------- logout
    http_out();
    http_out('Logout');

    $adminPage = $admin->get('/dashboard');
    $logoutToken = $admin->csrf($adminPage['body']);
    if ($logoutToken !== null) {
        $logout = $admin->post('/logout', ['_csrf_token' => $logoutToken]);
        same(302, $logout['status'], 'Logout redirects');
        same(302, $admin->get('/dashboard')['status'], 'Session no longer authenticates after logout');
    } else {
        skipped('Logout (no CSRF token on the dashboard shell)');
    }

    $admin->post('/logout', []);
    same(419, $admin->post('/logout', [])['status'], 'Logout without a CSRF token is rejected');
} finally {
    if (is_resource($serverProcess)) {
        proc_terminate($serverProcess);
        usleep(400000);
        proc_close($serverProcess);
    }
    $serverLogTail = (string) @file_get_contents($serverLog);
    if ($keep) {
        http_out();
        http_out('KEEP: database=' . $database);
        http_out('KEEP: data_path=' . $tempPath);
    } else {
        try {
            $basePdo->exec("DROP DATABASE IF EXISTS `{$database}`");
        } catch (Throwable $e) {
            fwrite(STDERR, "Warning: could not drop {$database}: {$e->getMessage()}\n");
        }
        removeTree($tempPath);
    }
}

http_out();
http_out(str_repeat('-', 60));
http_out("HTTP pipeline: {$passed} passed, {$failed} failed, {$skipped} skipped");

if ($failed > 0) {
    http_out();
    http_out('Failed assertions:');
    foreach ($failures as $failure) {
        http_out('  - ' . $failure);
    }
    $errorLines = array_values(array_filter(
        explode("\n", $serverLogTail),
        static fn (string $line): bool => str_contains($line, 'ERROR') || str_contains($line, 'PHP Fatal') || str_contains($line, 'Uncaught')
    ));
    if ($errorLines !== []) {
        http_out();
        http_out('Server errors:');
        foreach (array_slice($errorLines, -8) as $line) {
            http_out('  ' . $line);
        }
    }
    exit(1);
}

http_out('PASS: routing, session regeneration, CSRF rejection, permission denial, module gate, validation, flash redirects, logout');
exit(0);
