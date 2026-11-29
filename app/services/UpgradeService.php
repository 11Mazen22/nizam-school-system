<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;
use RuntimeException;

/**
 * REQ-24.3 / REQ-R.4 -- a safe upgrade is a preview plus a backup, never a
 * blind schema change.
 *
 * The administrator must be able to see exactly which migrations are pending
 * before anything runs, and a completed backup must exist before the first
 * statement executes. This service is the one place that ordering is
 * enforced: `apply()` calls the injected backup first and only calls
 * `MigrationService::run()` when the backup returned a stored artefact. A
 * backup that throws therefore aborts the upgrade with the schema untouched.
 */
final class UpgradeService
{
    public function __construct(
        private readonly MigrationService $migrations = new MigrationService(),
    ) {
    }

    /** The directory that matches the live driver. */
    public function migrationsDir(): string
    {
        $driver = \App\Database::connection()->getAttribute(\PDO::ATTR_DRIVER_NAME);

        return dirname(__DIR__, 2) . ($driver === 'pgsql' ? '/database/migrations-pg' : '/database/migrations');
    }

    /** Pending migrations for the live schema. @return list<string> */
    public function pendingCurrent(): array
    {
        return $this->pending(\App\Database::connection(), $this->migrationsDir());
    }

    /** Applied migrations for the live schema. @return list<string> */
    public function appliedCurrent(): array
    {
        return $this->applied(\App\Database::connection());
    }

    /** The latest applied migration on the live schema. */
    public function currentMigration(): ?string
    {
        return $this->current(\App\Database::connection());
    }

    /** Total migration files shipped for the live driver. */
    public function totalFiles(): int
    {
        return count(glob(rtrim($this->migrationsDir(), '/\\') . '/*.sql') ?: []);
    }

    /**
     * Apply to the live schema after a stored backup.
     *
     * @param callable():array $backup
     * @return array{pending: list<string>, backup: ?array, applied: list<string>, alreadyApplied: list<string>, failure: ?array}
     */
    public function applyCurrent(callable $backup): array
    {
        return $this->apply(\App\Database::connection(), $this->migrationsDir(), $backup);
    }

    /**
     * Pending migration filenames, read without writing anything.
     *
     * @return list<string>
     */
    public function pending(PDO $pdo, string $migrationsDir): array
    {
        $files = glob(rtrim($migrationsDir, '/\\') . '/*.sql') ?: [];
        sort($files, SORT_STRING);
        $all = array_map('basename', $files);

        try {
            $applied = $this->migrations->getAppliedMigrations($pdo);
        } catch (PDOException) {
            // No migrations table yet: every file is pending. The preview must
            // not create the table it is describing.
            return $all;
        }

        return array_values(array_diff($all, $applied));
    }

    /** Applied migration filenames, oldest first; an uninstalled schema is empty. */
    public function applied(PDO $pdo): array
    {
        try {
            return $this->migrations->getAppliedMigrations($pdo);
        } catch (PDOException) {
            return [];
        }
    }

    /** The most recent applied migration, or null on an uninstalled schema. */
    public function current(PDO $pdo): ?string
    {
        $applied = $this->applied($pdo);

        return $applied === [] ? null : (string) end($applied);
    }

    /**
     * Preview, back up, then migrate -- in that order.
     *
     * @param callable():array $backup Must persist a restorable backup and
     *                                 return a description; throwing aborts the
     *                                 upgrade before any migration runs.
     * @return array{pending: list<string>, backup: ?array, applied: list<string>, alreadyApplied: list<string>, failure: ?array}
     */
    public function apply(PDO $pdo, string $migrationsDir, callable $backup): array
    {
        $pending = $this->pending($pdo, $migrationsDir);
        if ($pending === []) {
            return [
                'pending' => [],
                'backup' => null,
                'applied' => [],
                'alreadyApplied' => $this->applied($pdo),
                'failure' => null,
            ];
        }

        $backupResult = $backup();
        if (!is_array($backupResult) || ($backupResult['filename'] ?? '') === '') {
            throw new RuntimeException('upgrade_backup_missing');
        }

        $result = $this->migrations->run($pdo, $migrationsDir);

        return [
            'pending' => $pending,
            'backup' => $backupResult,
            'applied' => $result['applied'],
            'alreadyApplied' => $result['alreadyApplied'],
            'failure' => $result['failure'],
        ];
    }
}
