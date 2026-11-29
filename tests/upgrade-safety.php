<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-24.3 / REQ-R.4 -- upgrade safety.
 *
 * Proves, against the real schema:
 *  - a preview names every pending file and writes nothing;
 *  - a backup that fails aborts the upgrade before the first statement;
 *  - a successful upgrade stores the backup first, then applies, and the
 *    backup callable runs while the new table still does not exist;
 *  - a second run is a no-op that asks for no second backup.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\UpgradeService;

$pdo = Database::connection();
$service = new UpgradeService();
$fixture = 'zyx_upgrade_fixture_' . bin2hex(random_bytes(3));
$migrationName = '999_upgrade_fixture.sql';
$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nizam-upgrade-' . bin2hex(random_bytes(4));
mkdir($dir, 0770, true);
file_put_contents(
    $dir . DIRECTORY_SEPARATOR . $migrationName,
    "CREATE TABLE {$fixture} (\n  id INT NOT NULL PRIMARY KEY\n);\n"
);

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
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . "\n");
}

function tableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
    $stmt->execute(['t' => $table]);

    return (int) $stmt->fetchColumn() > 0;
}

function migrationRecorded(PDO $pdo, string $name): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM migrations WHERE migration = :m');
    $stmt->execute(['m' => $name]);

    return (int) $stmt->fetchColumn() > 0;
}

fwrite(STDOUT, "Upgrade safety (REQ-24.3 / REQ-R.4)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

try {
    // --- preview ---------------------------------------------------------
    $pending = $service->pending($pdo, $dir);
    check($pending === [$migrationName], 'The preview names the pending migration', implode(',', $pending));
    check(!tableExists($pdo, $fixture), 'The preview wrote no schema change');
    check(!migrationRecorded($pdo, $migrationName), 'The preview recorded no migration');
    check($service->current($pdo) !== null, 'The applied version is readable');

    // --- a failed backup aborts -----------------------------------------
    $backupCalled = false;
    $aborted = false;
    try {
        $service->apply($pdo, $dir, static function () use (&$backupCalled): array {
            $backupCalled = true;
            throw new RuntimeException('backup storage unavailable');
        });
    } catch (RuntimeException $e) {
        $aborted = $e->getMessage() === 'backup storage unavailable';
    }
    check($backupCalled, 'The backup is attempted before any migration');
    check($aborted, 'A failing backup aborts the upgrade');
    check(!tableExists($pdo, $fixture), 'A failing backup leaves the schema untouched');
    check(!migrationRecorded($pdo, $migrationName), 'A failing backup records no migration');

    // --- a backup with no stored artefact also aborts -------------------
    $missingArtefact = false;
    try {
        $service->apply($pdo, $dir, static fn (): array => []);
    } catch (RuntimeException $e) {
        $missingArtefact = $e->getMessage() === 'upgrade_backup_missing';
    }
    check($missingArtefact, 'A backup that stored nothing aborts the upgrade');
    check(!tableExists($pdo, $fixture), 'A backup with no artefact leaves the schema untouched');
    check(!migrationRecorded($pdo, $migrationName), 'A backup with no artefact records no migration');

    // --- a successful upgrade -------------------------------------------
    $existedDuringBackup = null;
    $result = $service->apply($pdo, $dir, static function () use ($pdo, $fixture, &$existedDuringBackup): array {
        $existedDuringBackup = tableExists($pdo, $fixture);

        return ['id' => 1, 'filename' => 'fixture-backup.zip', 'record_count' => 1, 'table_count' => 1, 'files_count' => 0];
    });
    check($existedDuringBackup === false, 'The backup runs while the new table does not yet exist');
    check($result['backup']['filename'] === 'fixture-backup.zip', 'The stored backup is reported with the result');
    check(in_array($migrationName, $result['applied'], true), 'The pending migration is applied');
    check(tableExists($pdo, $fixture), 'The migration created its table');
    check(migrationRecorded($pdo, $migrationName), 'The migration is recorded as applied');
    check($service->pending($pdo, $dir) === [], 'Nothing is pending after the upgrade');

    // --- an up-to-date schema asks for no backup ------------------------
    $secondBackup = false;
    $second = $service->apply($pdo, $dir, static function () use (&$secondBackup): array {
        $secondBackup = true;

        return ['filename' => 'unexpected.zip'];
    });
    check($second['pending'] === [] && $second['applied'] === [], 'A second upgrade is a no-op');
    check(!$secondBackup, 'An up-to-date schema stores no redundant backup');
} catch (Throwable $e) {
    fwrite(STDOUT, '  FAIL  unexpected: ' . $e->getMessage() . "\n");
    $failed++;
} finally {
    try {
        $pdo->exec("DROP TABLE IF EXISTS {$fixture}");
        $stmt = $pdo->prepare('DELETE FROM migrations WHERE migration = :m');
        $stmt->execute(['m' => $migrationName]);
    } catch (Throwable) {
        // Cleanup is best-effort; the test's own verdict is already recorded.
    }
    @unlink($dir . DIRECTORY_SEPARATOR . $migrationName);
    @rmdir($dir);
}

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Upgrade safety: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
