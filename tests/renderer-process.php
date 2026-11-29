<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * The document renderer's deadline must be real.
 *
 * A PDF render that never returns used to hang the request (and the whole
 * regression chain) because the timeout killed only the direct child while the
 * Chromium grandchildren kept the stdout pipe open, so `proc_close()` waited
 * forever. This suite proves the replacement:
 *
 *  1. a quick command returns its output and exit code;
 *  2. a failing command reports its non-zero code;
 *  3. a command that starts a long-lived grandchild which inherits the pipe is
 *     stopped at the deadline, the call returns instead of blocking, and the
 *     grandchild is actually dead afterwards.
 *
 * The process work is real; nothing here is mocked.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\Documents\ProcessRunner;

$passed = 0;
$failed = 0;

function runnerCheck(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");
        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . ")\n");
}

function processAlive(int $pid): bool
{
    if ($pid <= 0) {
        return false;
    }
    $output = [];
    @exec('tasklist /FI "PID eq ' . $pid . '" /NH 2>NUL', $output);
    foreach ($output as $line) {
        if (preg_match('/\b' . preg_quote((string) $pid, '/') . '\b/', $line) === 1) {
            return true;
        }
    }

    return false;
}

$root = dirname(__DIR__);
fwrite(STDOUT, "Renderer process runner\n" . str_repeat('=', 60) . "\n");

// 1. A quick command succeeds and its output is captured.
$started = microtime(true);
$quick = ProcessRunner::run([PHP_BINARY, '-r', 'echo "runner-ok";'], $root, 20.0);
runnerCheck($quick['timed_out'] === false, 'A quick command is not reported as timed out');
runnerCheck($quick['code'] === 0, 'A quick command reports exit 0', (string) $quick['code']);
runnerCheck(str_contains($quick['stdout'], 'runner-ok'), 'A quick command returns its stdout');
runnerCheck(microtime(true) - $started < 20.0, 'A quick command returns well inside the deadline');

// 2. A failing command keeps its exit code and stderr.
$failing = ProcessRunner::run([PHP_BINARY, '-r', 'fwrite(STDERR, "runner-err"); exit(7);'], $root, 20.0);
runnerCheck($failing['timed_out'] === false, 'A failing command is not a timeout');
runnerCheck($failing['code'] === 7, 'A failing command keeps its exit code', (string) $failing['code']);
runnerCheck(str_contains($failing['stderr'], 'runner-err'), 'A failing command returns its stderr');

// 3. A hanging tree is killed at the deadline instead of blocking forever.
$workspace = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'nizam-runner-' . bin2hex(random_bytes(4));
mkdir($workspace, 0770, true);
$pidFile = $workspace . DIRECTORY_SEPARATOR . 'grandchild.pid';
$scriptFile = $workspace . DIRECTORY_SEPARATOR . 'hang.php';
file_put_contents($scriptFile, <<<'PHP'
<?php
$pidFile = $argv[1];
$child = proc_open(PHP_BINARY . ' -r ' . escapeshellarg('sleep(120);'), [], $pipes);
$status = proc_get_status($child);
file_put_contents($pidFile, (string) $status['pid']);
sleep(120);
PHP);

$started = microtime(true);
$hung = ProcessRunner::run([PHP_BINARY, $scriptFile, $pidFile], $root, 3.0);
$elapsed = microtime(true) - $started;

runnerCheck($hung['timed_out'] === true, 'A hanging command is reported as timed out');
runnerCheck($elapsed >= 2.5 && $elapsed < 30.0, 'The deadline returns control instead of blocking', round($elapsed, 1) . ' s');
runnerCheck(is_file($pidFile), 'The hanging command started a grandchild');

$grandchild = is_file($pidFile) ? (int) trim((string) file_get_contents($pidFile)) : 0;
$alive = processAlive($grandchild);
if ($alive) {
    // Give the kill a moment to land, then check once more.
    usleep(1_500_000);
    $alive = processAlive($grandchild);
}
runnerCheck($grandchild > 0 && !$alive, 'The whole process tree is dead after the deadline', 'pid ' . $grandchild);

foreach (glob($workspace . '/*') ?: [] as $file) {
    @unlink($file);
}
@rmdir($workspace);

fwrite(STDOUT, "\n" . str_repeat('-', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
if ($failed === 0) {
    fwrite(STDOUT, "PASS: the renderer deadline kills the process tree and returns\n");
}
exit($failed === 0 ? 0 : 1);
