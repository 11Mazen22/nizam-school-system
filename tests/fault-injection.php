<?php

declare(strict_types=1);

/**
 * Fault injection: a failed write must never look like a success (REQ-T.2).
 *
 *   php tests/fault-injection.php
 *
 * Every service write runs through DbTransaction::run(). This test drives that
 * exact wrapper with real constraints on the real database:
 *
 *  1. A unit that writes and then fails throws the real error -- it cannot
 *     return its "success" value.
 *  2. Nothing written by that unit survives, including the earlier writes.
 *  3. When a nested unit fails inside an outer transaction, only the nested
 *     work is undone; the outer unit stays usable and its earlier write still
 *     commits.
 *  4. The connection is still healthy after the refusal, so the failure was a
 *     real, visible one rather than a silently swallowed error.
 *
 * It creates two prefixed probe rows and removes them in `finally`.
 */

use App\Database;
use App\Services\DbTransaction;

require dirname(__DIR__) . '/app/bootstrap.php';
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

$pdo = Database::connection();
$suffix = bin2hex(random_bytes(4));
$roleCode = 'fault_probe_' . $suffix;
$duplicateKey = 'fault.probe.' . $suffix;
$roleId = 0;

fwrite(STDOUT, "Atomic unit: write then fail\n");
try {
    // Seed the duplicate the second write will collide with -- outside the
    // unit under test, so its presence is not something the unit can undo.
    $pdo->prepare("INSERT INTO settings (setting_key, value, value_type) VALUES (:k, 'seed', 'string')")
        ->execute(['k' => $duplicateKey]);

    $thrown = null;
    try {
        DbTransaction::run(function () use ($pdo, $roleCode, $duplicateKey): void {
            $insert = $pdo->prepare('INSERT INTO roles (code, name_en, name_ar) VALUES (:c, :en, :ar)');
            $insert->execute(['c' => $roleCode, 'en' => 'Fault Probe', 'ar' => 'Fault Probe']);
            // The second write violates a real unique index.
            $pdo->prepare("INSERT INTO settings (setting_key, value, value_type) VALUES (:k, 'again', 'string')")
                ->execute(['k' => $duplicateKey]);
        });
    } catch (Throwable $e) {
        $thrown = $e;
    }

    check($thrown !== null, 'The failed unit throws instead of returning success');
    check($thrown instanceof PDOException, 'The caller receives the real database error', $thrown === null ? 'none' : get_class($thrown));
    $roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = " . $pdo->quote($roleCode))->fetchColumn();
    check($roleId === 0, 'The earlier insert from the failed unit is rolled back');

    check(
        (string) $pdo->query("SELECT value FROM settings WHERE setting_key = " . $pdo->quote($duplicateKey))->fetchColumn() === 'seed',
        'The conflicting row is unchanged'
    );
    check((int) $pdo->query('SELECT 1')->fetchColumn() === 1, 'The connection remains usable after the refusal');

    fwrite(STDOUT, "\nNested unit: savepoint isolation\n");
    $outerRoleCode = 'fault_outer_' . $suffix;
    DbTransaction::run(function () use ($pdo, $outerRoleCode, $duplicateKey, $suffix): void {
        $pdo->prepare('INSERT INTO roles (code, name_en, name_ar) VALUES (:c, :en, :ar)')
            ->execute(['c' => $outerRoleCode, 'en' => 'Fault Outer', 'ar' => 'Fault Outer']);

        $nestedThrew = false;
        try {
            DbTransaction::run(function () use ($pdo, $duplicateKey): void {
                $pdo->prepare("INSERT INTO settings (setting_key, value, value_type) VALUES (:k, 'nested', 'string')")
                    ->execute(['k' => $duplicateKey]);
            });
        } catch (Throwable) {
            $nestedThrew = true;
        }
        check($nestedThrew, 'The nested unit reports its own failure');

        // The outer unit must still be usable after the nested rollback.
        $pdo->prepare("INSERT INTO settings (setting_key, value, value_type) VALUES (:k, 'outer', 'string')")
            ->execute(['k' => 'fault.outer.' . $suffix]);
    });

    check(
        (int) $pdo->query("SELECT COUNT(*) FROM roles WHERE code = " . $pdo->quote($outerRoleCode))->fetchColumn() === 1,
        'The outer unit commits its own write'
    );
    check(
        (string) $pdo->query("SELECT value FROM settings WHERE setting_key = 'fault.outer." . $suffix . "'")->fetchColumn() === 'outer',
        'The outer unit commits work performed after the nested failure'
    );
    check(
        (string) $pdo->query("SELECT value FROM settings WHERE setting_key = " . $pdo->quote($duplicateKey))->fetchColumn() === 'seed',
        'The nested unit left no trace'
    );
} catch (Throwable $e) {
    check(false, 'Fault injection completed', $e->getMessage());
} finally {
    $pdo->prepare('DELETE FROM roles WHERE code IN (:a, :b)')->execute(['a' => $roleCode, 'b' => 'fault_outer_' . $suffix]);
    $pdo->prepare('DELETE FROM settings WHERE setting_key IN (:a, :b)')->execute([
        'a' => $duplicateKey,
        'b' => 'fault.outer.' . $suffix,
    ]);
    check(
        (int) $pdo->query("SELECT COUNT(*) FROM roles WHERE code IN (" . $pdo->quote($roleCode) . ',' . $pdo->quote('fault_outer_' . $suffix) . ')')->fetchColumn() === 0,
        'The role probes are removed'
    );
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
