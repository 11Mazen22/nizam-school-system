<?php

declare(strict_types=1);

/**
 * Mission center performance probe (mandate §10 of the completion mandate).
 *
 *   php tests/missions-performance.php
 *
 * Measures the projection the way the server executes it, not by guessing
 * from source:
 *  - wall-clock time per forUser() call (median and worst of several runs);
 *  - SQL statements per call, read from the connection's own counter
 *    (SHOW SESSION STATUS LIKE 'Questions'), which is why this probe is
 *    MySQL-specific and reports SKIP elsewhere instead of inventing a number.
 *
 * Limits are engineering targets for the documented deployment (one school,
 * a few hundred learners): p95 <= 500 ms and <= 60 statements per account.
 * They are printed with every run and are not school policy.
 *
 * Exit codes: 0 pass, 1 fail, 2 blocked, 3 skipped (non-MySQL driver).
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\MissionService;

$passed = 0;
$failed = 0;

function perfCheck(bool $ok, string $label): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");

        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}\n");
}

try {
    $pdo = Database::connection();
    $pdo->query('SELECT 1')->fetchColumn();
} catch (Throwable $error) {
    fwrite(STDERR, 'BLOCKED: no database -- ' . $error->getMessage() . "\n");
    exit(2);
}

$driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
if ($driver !== 'mysql') {
    fwrite(STDOUT, "SKIP: statement counting uses MySQL's session status (driver: {$driver}).\n");
    fwrite(STDOUT, "      Wall-clock time is therefore not reported from an unverified counter.\n");
    exit(3);
}

$yearId = (int) ($pdo->query("SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetchColumn() ?: 0);
if ($yearId <= 0) {
    fwrite(STDERR, "BLOCKED: no active academic year.\n");
    exit(2);
}

$permissions = $pdo->query('SELECT code FROM permissions')->fetchAll(PDO::FETCH_COLUMN) ?: [];
$users = $pdo->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id ASC LIMIT 25')->fetchAll(PDO::FETCH_COLUMN) ?: [];
if ($users === []) {
    fwrite(STDERR, "BLOCKED: no active accounts.\n");
    exit(2);
}

/** @return array{0:int,1:float} statements, milliseconds */
function measure(PDO $pdo, MissionService $service, int $userId, int $yearId): array
{
    $read = static function () use ($pdo): int {
        $stmt = $pdo->query("SHOW SESSION STATUS LIKE 'Questions'");
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return (int) ($row['Value'] ?? 0);
    };

    $_SESSION['user_id'] = $userId;
    $_SESSION['permissions'] = $GLOBALS['permissions'];

    $before = $read();
    $start = microtime(true);
    $service->forUser($userId, $yearId);
    $elapsed = (microtime(true) - $start) * 1000;
    $after = $read();

    // Two SHOW statements bracket the run; they are measurement overhead.
    return [max(0, $after - $before - 2), $elapsed];
}

$service = new MissionService();
$limits = ['ms' => 500, 'statements' => 60];
fwrite(STDOUT, sprintf(
    "Mission projection -- %d accounts, year %d. Targets: median <= %d ms, <= %d statements.\n\n",
    count($users),
    $yearId,
    $limits['ms'],
    $limits['statements']
));

$times = [];
$statements = [];
fwrite(STDOUT, "  account  statements     ms\n");
foreach ($users as $userId) {
    $samples = [];
    $statementSamples = [];
    for ($i = 0; $i < 5; $i++) {
        [$count, $ms] = measure($pdo, $service, (int) $userId, $yearId);
        $samples[] = $ms;
        $statementSamples[] = $count;
    }
    sort($samples);
    sort($statementSamples);
    $median = $samples[intdiv(count($samples), 2)];
    $worst = $samples[count($samples) - 1];
    $statements[] = $statementSamples[count($statementSamples) - 1];
    $times[] = $worst;
    fwrite(STDOUT, sprintf("  %7d  %10d  %6.1f (worst %.1f)\n", $userId, $statementSamples[count($statementSamples) - 1], $median, $worst));
}

sort($times);
sort($statements);
$p95 = $times[max(0, (int) ceil(count($times) * 0.95) - 1)];
$maxStatements = $statements[count($statements) - 1];

fwrite(STDOUT, sprintf(
    "\np95 %.1f ms (worst %.1f), max statements %d\n",
    $p95,
    $times[count($times) - 1],
    $maxStatements
));

perfCheck($p95 <= $limits['ms'], "p95 is within {$limits['ms']} ms");
perfCheck($maxStatements <= $limits['statements'], "statement count is within {$limits['statements']} per account");

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed\n");
exit($failed === 0 ? 0 : 1);
