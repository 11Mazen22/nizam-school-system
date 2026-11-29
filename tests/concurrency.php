<?php

declare(strict_types=1);

/**
 * Two-process concurrency proof (REQ-27.6).
 *
 *   php tests/concurrency.php
 *
 * A single process cannot prove serialisation: two PDO handles in one process
 * still talk to the server one statement at a time. This test therefore starts
 * two real PHP processes, points them at the same database, and has both issue
 * their statement in the same instant.
 *
 * What it asserts:
 *  1. Duplicate insert: two workers insert the same unique setting key at the
 *     same moment. Exactly one succeeds; the other is refused with 1062. No
 *     second row exists.
 *  2. Lost update: two workers claim the same `new` front-office request with
 *     the guarded `UPDATE ... WHERE status = 'new'`. The affected-row counts
 *     sum to exactly one, so one officer's screen cannot silently overwrite
 *     the other's decision.
 *  3. Cleanup: every row this test created is removed, and removing it is
 *     itself asserted, so a failed run cannot leave probe data in the school's
 *     database.
 *
 * It writes only two prefixed probe rows and deletes them in `finally`.
 */

use App\Database;

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

$passed = 0;
$failed = 0;

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");

        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n");
}

/**
 * Runs two workers at the same instant and returns their stdout lines.
 *
 * @return list<string>
 */
function race(string $mode, string $argument, string $phpBinary): array
{
    $worker = __DIR__ . '/helpers/concurrency-worker.php';
    $startAt = microtime(true) + 0.7;
    $processes = [];
    foreach ([0, 1] as $index) {
        $command = escapeshellarg($phpBinary) . ' ' . escapeshellarg($worker) . ' '
            . escapeshellarg($mode) . ' ' . escapeshellarg($argument) . ' ' . sprintf('%.6F', $startAt);
        $descriptor = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptor, $pipes, dirname(__DIR__));
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start concurrency worker ' . $index);
        }
        $processes[] = [$process, $pipes];
    }

    $lines = [];
    foreach ($processes as [$process, $pipes]) {
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $lines[] = trim((string) $stdout);
    }

    return $lines;
}

$pdo = Database::connection();
$phpBinary = PHP_BINARY;
$settingKey = 'concurrency.probe.' . bin2hex(random_bytes(4));
$reference = 'CONC-' . strtoupper(bin2hex(random_bytes(4)));
$requestId = 0;

fwrite(STDOUT, "Duplicate insert under a race\n");
try {
    $lines = race('insert-setting', $settingKey, $phpBinary);
    $ok = 0;
    $refused = 0;
    foreach ($lines as $line) {
        if (str_starts_with($line, 'OK')) {
            $ok++;
        } elseif ($line === 'ERR 1062') {
            $refused++;
        }
    }
    check($ok === 1, 'Exactly one of the two simultaneous inserts succeeds', implode(' | ', $lines));
    check($refused === 1, 'The loser receives a duplicate-key error (1062)', implode(' | ', $lines));
    $count = (int) $pdo->query("SELECT COUNT(*) FROM settings WHERE setting_key = " . $pdo->quote($settingKey))->fetchColumn();
    check($count === 1, 'The table holds exactly one row for the key', 'count=' . $count);

    fwrite(STDOUT, "\nLost update under a race\n");
    $insert = $pdo->prepare(
        "INSERT INTO front_office_requests (reference, channel, category, subject, requester_name, priority, status, created_at, updated_at)
         VALUES (:r, 'counter', 'general', 'Concurrency probe', 'Concurrency Test', 'normal', 'new', NOW(), NOW())"
    );
    $insert->execute(['r' => $reference]);
    $requestId = (int) $pdo->lastInsertId();

    $lines = race('claim-request', (string) $requestId, $phpBinary);
    $affected = 0;
    foreach ($lines as $line) {
        if (preg_match('/^OK (\d+)$/', $line, $match) === 1) {
            $affected += (int) $match[1];
        }
    }
    check($affected === 1, 'The two claims affect exactly one row in total', implode(' | ', $lines));
    check(
        (string) $pdo->query("SELECT status FROM front_office_requests WHERE id = {$requestId}")->fetchColumn() === 'assigned',
        'The request ends in the claimed state'
    );
} catch (Throwable $e) {
    check(false, 'Concurrency probe completed', $e->getMessage());
} finally {
    $pdo->prepare('DELETE FROM settings WHERE setting_key = :k')->execute(['k' => $settingKey]);
    if ($requestId > 0) {
        $pdo->prepare('DELETE FROM front_office_requests WHERE id = :id')->execute(['id' => $requestId]);
    }
    check(
        (int) $pdo->query("SELECT COUNT(*) FROM settings WHERE setting_key = " . $pdo->quote($settingKey))->fetchColumn() === 0,
        'The probe setting is removed'
    );
    check(
        (int) $pdo->query("SELECT COUNT(*) FROM front_office_requests WHERE reference = " . $pdo->quote($reference))->fetchColumn() === 0,
        'The probe request is removed'
    );
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
