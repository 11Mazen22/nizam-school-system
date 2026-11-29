<?php

declare(strict_types=1);

/**
 * One side of a two-process concurrency test (see tests/concurrency.php).
 *
 *   php tests/helpers/concurrency-worker.php <mode> <argument> <start-at-epoch-float>
 *
 * The process connects with its own PDO handle, waits for the shared start
 * instant, then performs exactly one statement. It prints one line:
 *   OK <affected-rows>      the statement ran
 *   ERR <sql-error-number>  the server refused it
 *   NOOP                    it connected but was told to do nothing
 */

use App\Database;

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$mode = $argv[1] ?? '';
$argument = $argv[2] ?? '';
$startAt = (float) ($argv[3] ?? 0);

$pdo = Database::connection();

// Spin to the shared instant: both processes must issue their statement in
// the same small window, or the test proves only that they ran one after the
// other.
$deadline = microtime(true) + 5.0;
while (microtime(true) < $startAt && microtime(true) < $deadline) {
    usleep(200);
}

try {
    if ($mode === 'insert-setting') {
        $statement = $pdo->prepare('INSERT INTO settings (setting_key, value, value_type, updated_at) VALUES (:k, :v, :t, NOW())');
        $statement->execute(['k' => $argument, 'v' => 'probe', 't' => 'string']);
        fwrite(STDOUT, "OK " . $statement->rowCount() . "\n");
        exit(0);
    }

    if ($mode === 'claim-request') {
        // The guarded transition a service uses: only a row still in `new`
        // can become `assigned`. Two officers pressing the button at the same
        // moment must produce one winner, never two.
        $statement = $pdo->prepare("UPDATE front_office_requests SET status = 'assigned', updated_at = NOW() WHERE id = :id AND status = 'new'");
        $statement->execute(['id' => (int) $argument]);
        fwrite(STDOUT, "OK " . $statement->rowCount() . "\n");
        exit(0);
    }

    fwrite(STDOUT, "NOOP\n");
    exit(0);
} catch (PDOException $e) {
    $number = $e->errorInfo[1] ?? 0;
    fwrite(STDOUT, 'ERR ' . $number . "\n");
    exit(0);
}
