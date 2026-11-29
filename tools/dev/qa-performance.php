<?php

declare(strict_types=1);

/**
 * Measures the hot screens the way the school experiences them.
 *
 *   php tools/dev/qa-performance.php --base=http://127.0.0.1:8098
 *
 * Requires the QA environment (tools/dev/qa-environment.php) to be running.
 * It measures, for each screen:
 *   - wall-clock time over six sequential requests (median and p95);
 *   - the number of SQL statements the request issued, read from the server's
 *     general log rather than guessed from source;
 *   - the response size, so a fast page that silently rendered an error shell
 *     cannot look good.
 *
 * The thresholds are engineering targets for the documented deployment (one
 * school LAN, a small number of concurrent staff):
 *   - p95 <= 1000 ms per hot screen;
 *   - at most 80 SQL statements per screen (a page above that is N+1-shaped).
 * They are deliberately blunt, printed with every run, and a failure exits 1.
 * They are not ministerial policy and are not presented as one.
 */

$args = [];
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--([a-z-]+)=(.*)$/', $argument, $match) === 1) {
        $args[$match[1]] = $match[2];
    }
}

$base = rtrim($args['base'] ?? 'http://127.0.0.1:8098', '/');
$password = $args['password'] ?? 'QaPass!2026';
$user = $args['user'] ?? 'qa_admin';

$dbHost = getenv('NIZAM_DB_HOST') ?: '127.0.0.1';
$dbPort = (int) (getenv('NIZAM_DB_PORT') ?: 3319);
$dbUser = getenv('NIZAM_DB_USER') ?: 'root';
$dbPass = getenv('NIZAM_DB_PASSWORD') ?: '';
$dbName = getenv('NIZAM_DB_NAME') ?: 'nizam_qa';

$p95LimitMs = 1000;
$queryLimit = 80;
$screens = [
    ['name' => 'dashboard', 'path' => '/dashboard'],
    ['name' => 'student-profile', 'path' => '/students/1'],
    ['name' => 'exam-score-sheet', 'path' => '/exams/1/scores'],
    ['name' => 'students-list', 'path' => '/students'],
    ['name' => 'finance', 'path' => '/finance'],
];

final class MeasuredHttp
{
    private string $jar;

    public function __construct(private readonly string $base)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'nizam-perf-') ?: sys_get_temp_dir() . '/nizam-perf.cookie';
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    /** @return array{status:int, body:string, seconds:float} */
    public function request(string $method, string $path, array $fields = []): array
    {
        $handle = curl_init($this->base . $path);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_TIMEOUT => 60,
        ]);
        if ($method === 'POST') {
            curl_setopt($handle, CURLOPT_POST, true);
            curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($fields));
        }
        $body = (string) curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $seconds = (float) curl_getinfo($handle, CURLINFO_TOTAL_TIME);
        curl_close($handle);

        return ['status' => $status, 'body' => $body, 'seconds' => $seconds];
    }
}

function out(string $line = ''): void
{
    fwrite(STDOUT, $line . "\n");
}

function percentile(array $values, float $percentile): float
{
    sort($values);
    $index = (int) ceil(($percentile / 100) * count($values)) - 1;

    return $values[max(0, min(count($values) - 1, $index))];
}

$client = new MeasuredHttp($base);
$login = $client->request('GET', '/login');
if ($login['status'] !== 200) {
    fwrite(STDERR, "Login page is not reachable at {$base}/login (status {$login['status']}).\n");
    exit(2);
}
if (preg_match('/name="_csrf_token" value="([^"]+)"/', $login['body'], $token) !== 1) {
    fwrite(STDERR, "No CSRF token on the login page.\n");
    exit(2);
}
$signIn = $client->request('POST', '/login', [
    'username' => $user,
    'password' => $password,
    '_csrf_token' => $token[1],
]);
if ($signIn['status'] !== 302) {
    fwrite(STDERR, "Login failed (status {$signIn['status']}).\n");
    exit(2);
}

$pdo = new PDO(
    "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4",
    $dbUser,
    $dbPass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$pdo->exec("SET GLOBAL log_output = 'TABLE'");

out('Nizam performance measurement');
out(str_repeat('=', 78));
out(sprintf('Base: %s   Database: %s@%s:%d/%s', $base, $dbUser, $dbHost, $dbPort, $dbName));
out(sprintf('Thresholds: p95 <= %d ms, SQL statements <= %d', $p95LimitMs, $queryLimit));
out('');

$failed = 0;
$rows = [];

foreach ($screens as $screen) {
    // Warm the request once outside the measurement window: the first hit
    // after login pays for session and settings reads that every subsequent
    // request shares.
    $warm = $client->request('GET', $screen['path']);
    if ($warm['status'] !== 200) {
        out(sprintf('  FAIL  %s: expected 200, got %d', $screen['name'], $warm['status']));
        $failed++;
        continue;
    }

    $times = [];
    $bytes = strlen($warm['body']);
    for ($i = 0; $i < 6; $i++) {
        $response = $client->request('GET', $screen['path']);
        $times[] = $response['seconds'] * 1000;
        if ($response['status'] !== 200) {
            $failed++;
        }
    }

    // One measured request with the server's general log on, so the statement
    // count is what the database actually received.
    $pdo->exec('TRUNCATE TABLE mysql.general_log');
    $pdo->exec('SET GLOBAL general_log = ON');
    $client->request('GET', $screen['path']);
    $pdo->exec('SET GLOBAL general_log = OFF');
    $count = (int) $pdo->query("SELECT COUNT(*) FROM mysql.general_log WHERE command_type IN ('Query', 'Execute')")->fetchColumn();
    // The COUNT itself is logged after it runs, so it is not part of the
    // request's window; nothing else touches this database between OFF and
    // the read.

    $median = percentile($times, 50);
    $p95 = percentile($times, 95);
    $overTime = $p95 > $p95LimitMs;
    $overQueries = $count > $queryLimit;
    $rows[] = [
        'screen' => $screen['name'],
        'path' => $screen['path'],
        'median_ms' => round($median, 1),
        'p95_ms' => round($p95, 1),
        'queries' => $count,
        'bytes' => $bytes,
        'pass' => !$overTime && !$overQueries,
    ];
    out(sprintf(
        '  %-4s %-18s median %7.1f ms   p95 %7.1f ms   %3d statements   %6.0f KB',
        (!$overTime && !$overQueries) ? 'ok' : 'FAIL',
        $screen['name'],
        $median,
        $p95,
        $count,
        $bytes / 1024
    ));
    if ($overTime || $overQueries) {
        $failed++;
    }
}

out('');
out(sprintf('%d screen(s) measured, %d outside the threshold.', count($rows), $failed));

$reportPath = dirname(__DIR__, 2) . '/storage/qa/performance-report.json';
@mkdir(dirname($reportPath), 0775, true);
file_put_contents($reportPath, json_encode([
    'measured_at' => date('c'),
    'base' => $base,
    'thresholds' => ['p95_ms' => $p95LimitMs, 'queries' => $queryLimit],
    'screens' => $rows,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
out('Report: ' . $reportPath);

if ($failed > 0) {
    out('FAIL: at least one screen is outside the documented threshold.');
    exit(1);
}
out('PASS: every hot screen is inside the documented threshold.');
exit(0);
