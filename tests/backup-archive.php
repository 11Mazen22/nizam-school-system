<?php

declare(strict_types=1);

/**
 * Backup container, isolated restore and attachment recovery (REQ-25.2 /
 * REQ-25.3 / REQ-28.H).
 *
 *   php tests/backup-archive.php
 *
 * What this proves, with real files and real SQL:
 *
 *  1. A backup is a single `.zip` artifact holding `database.sql`,
 *     `manifest.json` and every attachment under storage/uploads.
 *  2. The dump inside the container is checksum-verified; a modified dump is
 *     refused (`checksum_mismatch`), not restored.
 *  3. The dump replays into a brand-new, empty database (an isolated
 *     environment), and every durable table in that database is
 *     content-identical to the source -- not merely the same row count.
 *  4. Attachments are recoverable through the production restore path:
 *     delete the file, restore it from the archive, compare its SHA-256.
 *  5. A plain `.sql` file written by an older install still verifies.
 *
 * It creates and drops one probe database, one probe attachment and one
 * backup file; nothing else is touched.
 */

use App\Database;
use App\Services\BackupService;
use App\Services\RestoreService;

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

/**
 * Order-independent, engine-neutral digest of a whole table's content.
 * Serialising each row keeps binary columns intact where JSON would not.
 *
 * @return array{rows:int,digest:string}
 */
function tableDigest(PDO $pdo, string $table, string $driver): array
{
    $quoted = $driver === 'pgsql' ? '"' . $table . '"' : '`' . $table . '`';
    $rows = $pdo->query('SELECT * FROM ' . $quoted)->fetchAll(PDO::FETCH_ASSOC);
    $encoded = [];
    foreach ($rows as $row) {
        ksort($row);
        $encoded[] = serialize($row);
    }
    sort($encoded, SORT_STRING);

    return ['rows' => count($rows), 'digest' => hash('sha256', implode("\n", $encoded))];
}

$pdo = Database::connection();
$config = require dataPath() . '/config/config.php';
$backups = new BackupService();
$restore = new RestoreService();

$probeDir = 'backup-probe';
$probeRelative = $probeDir . '/probe-' . bin2hex(random_bytes(5)) . '.bin';
$probeBytes = random_bytes(2048) . "\x00binary tail\x00";
$probeAbsolute = BackupService::uploadsRoot() . '/' . $probeRelative;
$archivePath = '';
$archiveFilename = '';
$probeDatabase = 'nizam_restore_probe_' . strtolower(bin2hex(random_bytes(4)));
$legacyPath = sys_get_temp_dir() . '/nizam-legacy-' . bin2hex(random_bytes(4)) . '.sql';

/**
 * Volatile tables whose rows change as a side effect of taking a backup or
 * running a test. Every other table must match the archive exactly.
 */
$volatileTables = [
    'backups', 'activity_logs', 'login_attempts', 'request_replays',
    'sessions', 'notifications', 'jobs', 'failed_jobs', 'cache', 'cache_locks',
    'admin_recovery_tokens',
];

fwrite(STDOUT, "Backup container\n");
try {
    if (!is_dir(dirname($probeAbsolute))) {
        mkdir(dirname($probeAbsolute), 0775, true);
    }
    file_put_contents($probeAbsolute, $probeBytes);
    check(is_file($probeAbsolute), 'A probe attachment exists before the backup');

    $backupStarted = hrtime(true);
    $backup = $backups->run('manual', null, 'Backup archive test');
    $backupSeconds = (hrtime(true) - $backupStarted) / 1e9;
    $archiveFilename = (string) $backup['filename'];
    $archivePath = BackupService::directory() . '/' . $archiveFilename;

    check(str_ends_with($archiveFilename, '.zip'), 'The backup is a .zip container', $archiveFilename);
    check(is_file($archivePath) && filesize($archivePath) > 1000, 'The container exists on disk');
    check(($backup['files_count'] ?? 0) >= 1, 'The backup reports at least one attached file', (string) ($backup['files_count'] ?? -1));

    $zip = new ZipArchive();
    check($zip->open($archivePath) === true, 'The container opens as a ZIP archive');
    check($zip->locateName('database.sql') !== false, 'The container holds database.sql');
    check($zip->locateName('manifest.json') !== false, 'The container holds manifest.json');
    check($zip->locateName('files/' . $probeRelative) !== false, 'The probe attachment is inside the container');
    $manifestRaw = (string) $zip->getFromName('manifest.json');
    $manifest = json_decode($manifestRaw, true);
    check(is_array($manifest) && ($manifest['format'] ?? '') === 'nizam-archive-v1', 'The manifest names the container format');
    check((int) ($manifest['files_count'] ?? 0) >= 1, 'The manifest counts the attached files');
    $sqlWithFooter = (string) $zip->getFromName('database.sql');
    $zip->close();

    $verified = $backups->verify($archivePath);
    check((string) ($verified['archive']['files_count'] ?? -1) >= 1, 'verify() reads the archive manifest');
    check(str_starts_with($verified['sql'], '-- NIZAM-BACKUP '), 'verify() returns the dump text');

    // A modified dump inside an otherwise valid container must be refused.
    $tamperedPath = sys_get_temp_dir() . '/nizam-tampered-' . bin2hex(random_bytes(4)) . '.zip';
    $tampered = new ZipArchive();
    $tampered->open($tamperedPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $altered = str_replace('-- Type: manual', '-- Type: manual (altered)', $sqlWithFooter);
    $tampered->addFromString('database.sql', $altered);
    $tampered->addFromString('manifest.json', $manifestRaw);
    $tampered->close();
    $refused = 'accepted';
    try {
        $backups->verify($tamperedPath);
    } catch (RuntimeException $e) {
        $refused = $e->getMessage();
    }
    @unlink($tamperedPath);
    check(in_array($refused, ['checksum_mismatch', 'invalid_signature'], true), 'A modified dump is refused', $refused);

    // A legacy plain .sql file still verifies.
    file_put_contents($legacyPath, $sqlWithFooter);
    $legacy = $backups->verify($legacyPath);
    check(($legacy['archive'] ?? null) === null, 'A plain .sql backup is still accepted');
    check(str_contains($legacy['sql'], '-- NIZAM-BACKUP '), 'The legacy file yields its dump text');

    fwrite(STDOUT, "\nIsolated restore\n");
    $adminPdo = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=%s', $config['host'], $config['port'], $config['charset']),
        $config['username'],
        $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $adminPdo->exec('DROP DATABASE IF EXISTS `' . $probeDatabase . '`');
    $adminPdo->exec('CREATE DATABASE `' . $probeDatabase . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    check(true, 'An empty isolated database is created');

    $probePdo = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $config['host'], $config['port'], $probeDatabase, $config['charset']),
        $config['username'],
        $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $probePdo->exec('SET FOREIGN_KEY_CHECKS=0');
    $restoreStarted = hrtime(true);
    $probePdo->exec($verified['sql']);
    $restoreSeconds = (hrtime(true) - $restoreStarted) / 1e9;
    $probePdo->exec('SET FOREIGN_KEY_CHECKS=1');
    check(true, 'The dump replays into the isolated database without error');

    $sourceTables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $probeTables = $probePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    sort($sourceTables);
    sort($probeTables);
    check($sourceTables === $probeTables, 'The isolated database has the same tables', implode(',', array_diff($sourceTables, $probeTables)));

    $mismatches = [];
    $compared = 0;
    foreach ($sourceTables as $table) {
        if (in_array($table, $volatileTables, true)) {
            continue;
        }
        $source = tableDigest($pdo, $table, 'mysql');
        $isolated = tableDigest($probePdo, $table, 'mysql');
        $compared++;
        if ($source !== $isolated) {
            $mismatches[] = $table . ' (' . $source['rows'] . ' vs ' . $isolated['rows'] . ')';
        }
    }
    check($compared > 20, 'A representative set of tables was compared', (string) $compared);
    check($mismatches === [], 'Every durable table matches the source byte-for-byte', implode('; ', array_slice($mismatches, 0, 5)));

    // REQ-T.3: an RTO is a measurement, not a wish. Record the wall-clock cost
    // of producing the archive and of replaying it into an empty database on
    // this host, with the size of the database beside it so the number can be
    // re-read as the school grows.
    $sizeRow = $pdo->query(
        "SELECT ROUND(SUM(data_length + index_length) / 1048576, 2)
           FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"
    )->fetchColumn();
    $measured = sprintf(
        'Measured on this host: backup %.2fs, replay %.2fs, %d tables, %s MB',
        $backupSeconds,
        $restoreSeconds,
        count($sourceTables),
        (string) $sizeRow
    );
    fwrite(STDOUT, "  info  {$measured}\n");
    check($backupSeconds > 0 && $backupSeconds < 600, 'The backup completes inside the drill ceiling', sprintf('%.2fs', $backupSeconds));
    check($restoreSeconds > 0 && $restoreSeconds < 600, 'The replay completes inside the drill ceiling', sprintf('%.2fs', $restoreSeconds));

    fwrite(STDOUT, "\nAttachment recovery\n");
    // Delete the attachment, then bring it back through the production
    // restore path -- the same code a real restore runs.
    unlink($probeAbsolute);
    check(!is_file($probeAbsolute), 'The attachment is removed before recovery');
    $restoredFiles = $restore->restoreFiles($archivePath);
    check($restoredFiles >= 1, 'The restore path writes the archived files', (string) $restoredFiles);
    check(is_file($probeAbsolute), 'The probe attachment is back on disk');
    check(
        is_file($probeAbsolute) && hash_file('sha256', $probeAbsolute) === hash('sha256', $probeBytes),
        'The recovered attachment is byte-identical'
    );
} catch (Throwable $e) {
    check(false, 'Backup archive test completed', $e->getMessage());
} finally {
    if (is_file($legacyPath)) {
        @unlink($legacyPath);
    }
    if ($archivePath !== '' && is_file($archivePath)) {
        @unlink($archivePath);
    }
    if (isset($probeDatabase)) {
        try {
            $cleanup = new PDO(
                sprintf('mysql:host=%s;port=%d;charset=%s', $config['host'], $config['port'], $config['charset']),
                $config['username'],
                $config['password'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            $cleanup->exec('DROP DATABASE IF EXISTS `' . $probeDatabase . '`');
        } catch (Throwable) {
            // The assertions above already report a failure; leaving a probe
            // database behind is visible in the next run's DROP IF EXISTS.
        }
    }
    if (is_file($probeAbsolute)) {
        @unlink($probeAbsolute);
    }
    if (is_dir(dirname($probeAbsolute))) {
        @rmdir(dirname($probeAbsolute));
    }
    if ($archiveFilename !== '') {
        $pdo = Database::connection();
        $pdo->prepare('DELETE FROM backups WHERE filename = :f')->execute(['f' => $archiveFilename]);
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
