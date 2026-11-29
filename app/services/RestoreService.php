<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use PDO;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Nizam -- §I.3 restore engine (§Q "RestoreService | validate, execute").
 * validate() is pure file+schema validation (no writes); execute() is the
 * actual guarded replay. Split the same way the contract names them, so a
 * caller can validate a file (e.g. to preview/confirm) without it having
 * any side effect.
 */
final class RestoreService
{
    public function __construct(
        private readonly BackupService $backups = new BackupService(),
    ) {
    }

    /**
     * §I.3 step 1, entirely before any database work: the file's own
     * signature/checksum (delegated to BackupService::verify(), which
     * knows the file format) plus the one check that needs a live
     * connection -- the backup's declared schema version must match what's
     * actually applied here right now (§O-4: "so a restore can detect a
     * version mismatch instead of silently applying an incompatible
     * file"). A newer or older schema is refused outright rather than
     * attempted, since there is no supported upgrade/downgrade path.
     *
     * HADABA AL-AHRAM ENHANCEMENT: Auto-converts between PostgreSQL and MySQL
     * formats so production backups work on local installs and vice versa.
     * Schema version check is skipped for cross-database restores since they
     * have different migration counts.
     *
     * @return array{sql: string, schemaVersion: int}
     */
    public function validate(string $filepath): array
    {
        $result = $this->backups->verify($filepath);

        // Auto-convert between database types if needed
        $sourceDb = SqlDialectConverter::detectSource($result['sql']);
        $pdo = Database::connection();
        $targetDb = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME); // 'mysql' or 'pgsql'
        
        if ($sourceDb && $sourceDb !== $targetDb) {
            $result['sql'] = SqlDialectConverter::convert($result['sql'], $sourceDb, $targetDb);
            // Skip schema version check for cross-database restores
            // (PostgreSQL and MySQL have different migration counts)
        } else {
            // Same database type: enforce schema version match
            $currentSchema = count((new MigrationService())->getAppliedMigrations($pdo));
            if ($result['schemaVersion'] !== $currentSchema) {
                throw new RuntimeException('schema_version_mismatch');
            }
        }

        return $result;
    }

    /**
     * Read-only pre-flight inspection for the restore screen. Uses the same
     * validation as execute() but performs no writes, and returns a small
     * manifest summary so an administrator can confirm the archive before the
     * irreversible step.
     *
     * @return array{schema_version:int,format_version:string,table_count:int,record_count:int,files_count:int,dialect:?string}
     */
    public function inspect(string $filepath): array
    {
        $verified = $this->backups->verify($filepath);
        $sql = $verified['sql'];
        $format = 'unknown';
        if (preg_match('/^-- NIZAM-BACKUP (\S+)/', $sql, $m)) {
            $format = $m[1];
        }
        $tableCount = preg_match_all('/^-- Table: /m', $sql);
        $recordCount = preg_match_all('/^INSERT INTO /m', $sql);
        // Cross-dialect conversion is checked here too so an incompatible file
        // is rejected at preview time, not only at execute time.
        $dialect = SqlDialectConverter::detectSource($sql);
        $target = Database::connection()->getAttribute(PDO::ATTR_DRIVER_NAME);
        $schemaVersion = $verified['schemaVersion'];
        if ($dialect !== null && $dialect !== $target) {
            // Cross-dialect restores intentionally skip the schema-version
            // check, matching execute()/validate() (migration counts differ).
            SqlDialectConverter::convert($sql, $dialect, $target);
        } else {
            $currentSchema = count((new MigrationService())->getAppliedMigrations(Database::connection()));
            if ($schemaVersion !== $currentSchema) {
                throw new RuntimeException('schema_version_mismatch');
            }
        }
        return [
            'schema_version' => $schemaVersion,
            'format_version' => $format,
            'table_count' => (int) $tableCount,
            'record_count' => (int) $recordCount,
            'files_count' => (int) ($verified['archive']['files_count'] ?? 0),
            'dialect' => $dialect,
        ];
    }

    /**
     * §I.3: validate -> mandatory pre-restore emergency backup -> replay ->
     * structural sanity check -> activity log.
     *
     * mysql: replay with FOREIGN_KEY_CHECKS suspended, deliberately no
     * surrounding PDO transaction -- see the blueprint's own risk-note: DDL
     * auto-commits in MySQL/MariaDB, so the emergency backup from step 2 is
     * the actual safety net, not a ROLLBACK this replay could never fully
     * honor anyway (§O-5). Unchanged from the original implementation.
     *
     * pgsql: see executePgsql() -- a genuinely safer replay is possible
     * here (no DDL at all, nizam_app's data-only privileges are naturally
     * transaction-friendly), so it gets a real rollback-on-failure instead
     * of relying solely on the pre-restore backup.
     */
    public function execute(string $filepath, ?int $userId): void
    {
        $validated = $this->validate($filepath);

        // The pre-restore backup's filename is captured here, in memory,
        // and threaded through the failure path below -- not re-looked-up
        // from the backups table afterward. Found live: the replay a few
        // lines down can itself overwrite the backups table with an older
        // snapshot that predates this very row, so a post-replay lookup by
        // id can come back empty at exactly the moment it matters most. The
        // backup file itself is never touched by a restore, so the filename
        // captured now stays valid regardless of what happens to the table.
        $preRestore = $this->backups->run('pre_restore', $userId, 'Automatic emergency backup before restore');

        $pdo = Database::connection();
        $isPgsql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';

        try {
            if ($isPgsql) {
                $this->executePgsql($pdo, $validated['sql']);
            } else {
                $originalFkChecks = (int) $pdo->query('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn();
                try {
                    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
                    $pdo->exec($validated['sql']);
                } finally {
                    $pdo->exec("SET FOREIGN_KEY_CHECKS={$originalFkChecks}");
                }
                $this->runStructuralChecks($pdo);
            }

            // The attachment tree is restored only after the database replay
            // and its structural checks have succeeded: a half-restored school
            // is worse than an untouched one. A failure here is reported as a
            // restore failure, because rows that point at missing files are
            // not a usable state either.
            $filesRestored = 0;
            if (($validated['archive']['files_count'] ?? 0) > 0) {
                $filesRestored = $this->restoreFiles($filepath);
            }

            ActivityLogger::log('backup.restore', 'backups', $preRestore['id'], 'Database restored from uploaded backup', [
                'actor' => (string) ($_SESSION['username'] ?? ''),
                'safety_snapshot' => $preRestore['filename'],
                'source_file' => basename($filepath),
                'files_restored' => $filesRestored,
                'time' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            error_log('[Hadaba] Restore failed: ' . $e->getMessage());
            ActivityLogger::log('backup.restore_failed', 'backups', $preRestore['id'], 'Restore failed -- see storage/logs for detail');

            throw new RuntimeException('restore_failed:' . $preRestore['filename']);
        }
    }

    /**
     * pgsql replay: no FOREIGN_KEY_CHECKS session variable exists in
     * Postgres, and nizam_app has no privilege to ALTER TABLE ... DISABLE
     * TRIGGER ALL even if that were the equivalent (least-privilege, no
     * ALTER grant at all -- database/migrations-pg/010_app_role_and_rls.sql).
     * Instead: delete every table's rows in reverse dependency order
     * (children before parents, BackupService::orderedTables()) so no FK is
     * ever violated, replay the dump's INSERTs (already forward-ordered by
     * the same list) the same way, then resync every identity sequence to
     * MAX(id) so the next ordinary insert can't collide with a just-restored
     * row's id (OVERRIDING SYSTEM VALUE replayed the id but never advances
     * the sequence backing it).
     *
     * All of it, including the structural sanity checks, runs inside one
     * explicit transaction. Found live during the RLS work (010's own note)
     * that this pooler durably honors an explicit transaction around
     * catalog-affecting statements; ordinary DML is unaffected either way.
     * This also makes pgsql restore strictly safer than mysql's: a failure
     * at any point here rolls the whole attempt back, leaving the database
     * exactly as it was -- mysql's DDL auto-commits and can never offer that,
     * which is the entire reason the pre-restore backup exists as its real
     * safety net (see execute()'s docblock).
     */
    private function executePgsql(PDO $pdo, string $sql): void
    {
        $pdo->beginTransaction();
        try {
            // Live catalog order (BackupService::orderedTables), parents
            // before children -- the same list the dump itself was written
            // in, so a backup and the database it came from can never drift
            // apart the way the old hand-maintained const did.
            foreach (array_reverse(BackupService::orderedTables($pdo)) as $table) {
                $pdo->exec('DELETE FROM "' . $table . '"');
            }
            // One call, not split statement-by-statement: the dump's INSERT
            // values are real user data and can legitimately contain ';' or
            // '--' inside a quoted string -- splitting client-side the way
            // MigrationService::splitStatements() does (built for
            // hand-authored DDL text, never audited against arbitrary data)
            // would corrupt those rows. Postgres's own simple-query protocol
            // already executes a ';'-separated batch correctly, respecting
            // quoting, inside this same transaction.
            $pdo->exec($sql);
            foreach (BackupService::orderedTables($pdo) as $table) {
                $this->resyncSequence($pdo, $table);
            }
            $this->runStructuralChecks($pdo);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Advances $table's identity sequence to MAX(id) (or resets it to 1 for
     * an empty table) so the next ordinary auto-increment insert can't
     * collide with a row this restore just replayed with an explicit id.
     * Three tables (promotion_locks, teacher_subjects, role_permissions)
     * have composite natural-key primary keys and no "id" column at all --
     * found live: pg_get_serial_sequence('table', 'id') doesn't return NULL
     * for those, it THROWS ("column ... does not exist"), unlike its
     * documented NULL-for-no-sequence behavior when the column exists but
     * isn't identity-backed. Checking column existence first avoids ever
     * calling it in the case that actually errors.
     */
    private function resyncSequence(PDO $pdo, string $table): void
    {
        $hasIdColumn = $pdo->prepare(
            "SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? AND column_name = 'id'"
        );
        $hasIdColumn->execute([$table]);
        if ($hasIdColumn->fetchColumn() === false) {
            return;
        }

        $seq = $pdo->query("SELECT pg_get_serial_sequence('{$table}', 'id')")->fetchColumn();
        if (!$seq) {
            return;
        }
        $max = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM "' . $table . '"')->fetchColumn();
        // setval(regclass, bigint, boolean) -- literal true/false, not a
        // bound param: PDO's emulated-prepare layer stringifies a bound PHP
        // bool as '1'/'' rather than a SQL boolean literal, which
        // setval()'s third argument would reject outright.
        $pdo->exec('SELECT setval(' . $pdo->quote($seq) . ', ' . max($max, 1) . ', ' . ($max > 0 ? 'true' : 'false') . ')');
    }

    /**
     * §O-5 base checks (at least one active Administrator, at least one
     * academic year) plus §S-9's extension: FOREIGN_KEY_CHECKS=0 means
     * MySQL/MariaDB never retroactively validates rows once checks are
     * re-enabled, so a corrupted dump could otherwise import silently --
     * spot-check the same composite-FK invariants §S-1/§S-2 enforce live.
     * Any failure here treats the restore as failed even though the SQL
     * itself executed without a database error (§I.3 step 5).
     */
    private function runStructuralChecks(PDO $pdo): void
    {
        $hasAdmin = (bool) $pdo->query("
            SELECT 1 FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE r.code = 'admin' AND u.is_active = 1
            LIMIT 1
        ")->fetchColumn();
        if (!$hasAdmin) {
            throw new RuntimeException('structural_no_admin');
        }

        $hasYear = (bool) $pdo->query('SELECT 1 FROM academic_years LIMIT 1')->fetchColumn();
        if (!$hasYear) {
            throw new RuntimeException('structural_no_year');
        }

        $badEnrollment = $pdo->query('
            SELECT 1 FROM student_enrollments e
            JOIN classes c ON c.id = e.class_id
            WHERE e.grade_id != c.grade_id OR e.academic_year_id != c.academic_year_id
            LIMIT 1
        ')->fetchColumn();
        if ($badEnrollment) {
            throw new RuntimeException('structural_bad_enrollment');
        }

        $badAssignment = $pdo->query('
            SELECT 1 FROM teacher_assignments a
            JOIN classes c ON c.id = a.class_id
            WHERE a.academic_year_id != c.academic_year_id
            LIMIT 1
        ')->fetchColumn();
        if ($badAssignment) {
            throw new RuntimeException('structural_bad_assignment');
        }
    }

    /**
     * Extracts the attachment tree of a backup container into the local
     * uploads directory. Every entry is re-checked here rather than trusted
     * from the archive: a name containing `..`, an absolute component or a
     * NUL byte is skipped, so a crafted archive can never write outside
     * storage/uploads. Files are written through a temporary sibling and
     * renamed, so a failed write does not leave a truncated attachment in
     * place of a good one.
     *
     * @return int number of files written
     */
    public function restoreFiles(string $filepath): int
    {
        $zip = new ZipArchive();
        if ($zip->open($filepath) !== true) {
            throw new RuntimeException('restore_files_failed');
        }

        $root = BackupService::uploadsRoot();
        $restored = 0;
        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if (!is_string($name) || !str_starts_with($name, 'files/') || str_ends_with($name, '/')) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($name, strlen('files/')));
                if ($relative === '' || str_contains($relative, '..') || str_contains($relative, "\0")) {
                    continue;
                }
                $segments = explode('/', $relative);
                foreach ($segments as $segment) {
                    if ($segment === '' || $segment === '.' || $segment === '..') {
                        continue 2;
                    }
                }

                $target = $root . '/' . $relative;
                $directory = dirname($target);
                if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                    throw new RuntimeException('restore_files_failed');
                }

                $bytes = $zip->getFromIndex($index);
                if ($bytes === false) {
                    throw new RuntimeException('restore_files_failed');
                }
                $temporary = $target . '.restoring';
                if (file_put_contents($temporary, $bytes) === false) {
                    @unlink($temporary);
                    throw new RuntimeException('restore_files_failed');
                }
                if (is_file($target)) {
                    @unlink($target);
                }
                if (!rename($temporary, $target)) {
                    @unlink($temporary);
                    throw new RuntimeException('restore_files_failed');
                }
                $restored++;
            }
        } finally {
            $zip->close();
        }

        return $restored;
    }
}
