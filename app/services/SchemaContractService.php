<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Nizam -- the PostgreSQL schema deployment contract.
 *
 * `database/migrations-pg/manifest.json` lists every migration, every seed,
 * the new-module tables, the columns those migrations add and the reference
 * rows an installation must have. This class compares that contract with the
 * files that actually shipped (static) and with the database a container is
 * about to serve (live).
 *
 * The point is fail-fast honesty. Counting `*.sql` files proves only that
 * some files exist: deleting a migration and the table it created leaves the
 * count consistent while removing a whole subsystem. The manifest is an
 * explicit expected set, the static check compares it with the directory, and
 * the live check compares it with `migrations`, `information_schema`, RLS and
 * the runtime role's grants. A missing migration, table, column, policy or
 * reference row is a named error, never a silently smaller count.
 */
final class SchemaContractService
{
    public const MANIFEST = 'database/migrations-pg/manifest.json';

    /** @return array<string,mixed> */
    public static function loadManifest(string $root): array
    {
        $path = rtrim($root, '/\\') . '/' . self::MANIFEST;
        if (!is_file($path)) {
            throw new RuntimeException('schema manifest is missing: ' . self::MANIFEST);
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            throw new RuntimeException('schema manifest is not valid JSON: ' . self::MANIFEST);
        }
        foreach (['migrations', 'seeds', 'required_tables'] as $key) {
            if (!isset($decoded[$key]) || !is_array($decoded[$key]) || $decoded[$key] === []) {
                throw new RuntimeException("schema manifest has no usable `{$key}` list");
            }
        }

        return $decoded;
    }

    /** @return list<string> */
    public static function staticErrors(string $root): array
    {
        try {
            $manifest = self::loadManifest($root);
        } catch (RuntimeException $e) {
            return [$e->getMessage()];
        }

        $errors = [];
        $migrationDir = rtrim($root, '/\\') . '/database/migrations-pg';
        $seedDir = rtrim($root, '/\\') . '/database/seeds-pg';
        $expectedMigrations = self::stringList($manifest['migrations']);
        $expectedSeeds = self::stringList($manifest['seeds']);
        $actualMigrations = self::sqlFiles($migrationDir);
        $actualSeeds = self::sqlFiles($seedDir);

        self::compareFileSets('migration', $expectedMigrations, $actualMigrations, $errors);
        self::compareFileSets('seed', $expectedSeeds, $actualSeeds, $errors);

        $numbers = [];
        foreach ($expectedMigrations as $name) {
            if (preg_match('/^(\d{3})_[a-z0-9_]+\.sql$/', $name, $match) !== 1) {
                $errors[] = "migration name is not in NNN_name.sql form: {$name}";
                continue;
            }
            $numbers[] = (int) $match[1];
        }

        // Two files may share a prefix (for example the privacy register and the
        // assessment cancellation both arrived as 104). The runner tracks file
        // names, so a shared prefix is ordered deterministically; what must never
        // happen is a gap, because a deleted migration would then leave the
        // count looking consistent. Check the distinct prefixes are exactly
        // 001..highest.
        $unique = array_values(array_unique($numbers));
        sort($unique, SORT_NUMERIC);
        $highest = $unique === [] ? 0 : (int) end($unique);
        $expectedNumbers = $highest > 0 ? range(1, $highest) : [];
        if ($unique !== $expectedNumbers) {
            $missing = array_values(array_diff($expectedNumbers, $unique));
            $extra = array_values(array_diff($unique, $expectedNumbers));
            $errors[] = 'migration numbering has gaps'
                . ($missing !== [] ? '; missing ' . implode(', ', array_map(static fn (int $n): string => sprintf('%03d', $n), $missing)) : '')
                . ($extra !== [] ? '; out of range ' . implode(', ', array_map(static fn (int $n): string => sprintf('%03d', $n), $extra)) : '');
        }

        foreach ($expectedMigrations as $name) {
            $path = $migrationDir . '/' . $name;
            if (!is_file($path)) {
                continue;
            }
            $sql = (string) file_get_contents($path);
            if (trim($sql) === '') {
                $errors[] = "migration is empty: {$name}";
                continue;
            }
            if (MigrationService::splitStatements($sql) === []) {
                $errors[] = "migration has no executable statements: {$name}";
            }
        }

        $allSql = self::migrationSql($migrationDir, $expectedMigrations);
        $created = self::createdTables($allSql);
        foreach (self::stringList($manifest['required_tables']) as $table) {
            if (!isset($created[$table])) {
                $errors[] = "required table has no CREATE TABLE in the PostgreSQL migrations: {$table}";
            }
        }

        foreach (($manifest['required_columns'] ?? []) as $table => $columns) {
            if (!is_string($table) || !is_array($columns)) {
                $errors[] = 'required_columns must map table names to column lists';
                continue;
            }
            if (!isset($created[$table])) {
                continue;
            }
            foreach (self::stringList($columns) as $column) {
                if (!self::hasColumn($allSql, $table, $column)) {
                    $errors[] = "required column is not added by the PostgreSQL migrations: {$table}.{$column}";
                }
            }
        }

        // A fresh install must receive the six standard bands. The data itself
        // is checked live; this keeps the migration that supplies it from being
        // replaced by an empty placeholder.
        foreach (self::stringList($manifest['required_grading_bands'] ?? []) as $label) {
            if (!str_contains($allSql, "'" . $label . "'")) {
                $errors[] = "the standard grading band {$label} is not seeded by any PostgreSQL migration";
            }
        }

        return $errors;
    }

    /** @return list<string> */
    public static function liveErrors(PDO $pdo, string $root): array
    {
        try {
            $manifest = self::loadManifest($root);
        } catch (RuntimeException $e) {
            return [$e->getMessage()];
        }

        try {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
                return ['the live schema contract only applies to PostgreSQL'];
            }
        } catch (Throwable $e) {
            return ['could not read the database driver: ' . $e->getMessage()];
        }

        $errors = [];
        $expectedMigrations = self::stringList($manifest['migrations']);
        try {
            $applied = array_map('strval', $pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) {
            return ['the migrations bookkeeping table is unreadable: ' . $e->getMessage()];
        }
        self::compareFileSets('applied migration', $expectedMigrations, $applied, $errors);

        $migrationDir = rtrim($root, '/\\') . '/database/migrations-pg';
        $allSql = self::migrationSql($migrationDir, $expectedMigrations);
        $tables = array_keys(self::createdTables($allSql));
        foreach (self::stringList($manifest['required_tables']) as $required) {
            if (!in_array($required, $tables, true)) {
                $tables[] = $required;
            }
        }
        sort($tables, SORT_STRING);

        foreach ($tables as $table) {
            if (!self::validIdentifier($table)) {
                $errors[] = "migration contains an invalid table name: {$table}";
                continue;
            }
            if (!self::tableExists($pdo, $table)) {
                $errors[] = "migration is recorded but its table is missing: {$table}";
            }
        }

        foreach (($manifest['required_columns'] ?? []) as $table => $columns) {
            if (!is_string($table) || !self::validIdentifier($table) || !is_array($columns)) {
                continue;
            }
            foreach (self::stringList($columns) as $column) {
                if (!self::columnExists($pdo, $table, $column)) {
                    $errors[] = "required column is missing: {$table}.{$column}";
                }
            }
        }

        foreach (($manifest['required_min_rows'] ?? []) as $table => $minimum) {
            if (!is_string($table) || !self::validIdentifier($table) || !is_int($minimum)) {
                continue;
            }
            if (!self::tableExists($pdo, $table)) {
                continue;
            }
            try {
                $count = (int) $pdo->query('SELECT COUNT(*) FROM public."' . $table . '"')->fetchColumn();
                if ($count < $minimum) {
                    $errors[] = "reference data is incomplete: {$table} has {$count} row(s), expected at least {$minimum}";
                }
            } catch (Throwable $e) {
                $errors[] = "could not count {$table}: " . $e->getMessage();
            }
        }

        $bands = self::stringList($manifest['required_grading_bands'] ?? []);
        if ($bands !== []) {
            $placeholders = implode(', ', array_fill(0, count($bands), '?'));
            try {
                $stmt = $pdo->prepare(
                    'SELECT COUNT(DISTINCT b.band_label)
                     FROM grading_scale_bands b
                     JOIN grading_scales s ON s.id = b.grading_scale_id
                     WHERE s.is_default = TRUE AND b.band_label IN (' . $placeholders . ')'
                );
                $stmt->execute($bands);
                $found = (int) $stmt->fetchColumn();
                if ($found !== count($bands)) {
                    $errors[] = "the default grading scale has {$found}/" . count($bands) . ' standard bands';
                }
            } catch (Throwable $e) {
                $errors[] = 'could not verify the standard grading bands: ' . $e->getMessage();
            }
        }

        $roleExists = false;
        try {
            $roleExists = (bool) $pdo->query("SELECT 1 FROM pg_roles WHERE rolname = 'nizam_app'")->fetchColumn();
        } catch (Throwable $e) {
            $errors[] = 'could not verify the nizam_app role: ' . $e->getMessage();
        }
        if (!$roleExists) {
            $errors[] = 'the least-privilege runtime role nizam_app does not exist';
        }

        foreach (self::stringList($manifest['required_rls_tables'] ?? []) as $table) {
            if (!self::validIdentifier($table) || !self::tableExists($pdo, $table)) {
                continue;
            }
            try {
                $stmt = $pdo->prepare(
                    'SELECT c.relrowsecurity
                     FROM pg_class c
                     JOIN pg_namespace n ON n.oid = c.relnamespace
                     WHERE n.nspname = \'public\' AND c.relname = :table'
                );
                $stmt->execute(['table' => $table]);
                if (!$stmt->fetchColumn()) {
                    $errors[] = "row-level security is not enabled: {$table}";
                }

                $stmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM pg_policies
                     WHERE schemaname = 'public' AND tablename = :table
                       AND policyname = 'nizam_app_full_access'"
                );
                $stmt->execute(['table' => $table]);
                if ((int) $stmt->fetchColumn() === 0) {
                    $errors[] = "nizam_app RLS policy is missing: {$table}";
                }
            } catch (Throwable $e) {
                $errors[] = "could not verify RLS on {$table}: " . $e->getMessage();
            }
        }

        if ($roleExists) {
            foreach (self::stringList($manifest['required_tables']) as $table) {
                if (!self::validIdentifier($table) || !self::tableExists($pdo, $table)) {
                    continue;
                }
                try {
                    $stmt = $pdo->prepare(
                        "SELECT has_table_privilege('nizam_app', :t1, 'SELECT')
                            AND has_table_privilege('nizam_app', :t2, 'INSERT')
                            AND has_table_privilege('nizam_app', :t3, 'UPDATE')
                            AND has_table_privilege('nizam_app', :t4, 'DELETE')"
                    );
                    $qualified = 'public.' . $table;
                    $stmt->execute(['t1' => $qualified, 't2' => $qualified, 't3' => $qualified, 't4' => $qualified]);
                    if (!$stmt->fetchColumn()) {
                        $errors[] = "nizam_app lacks a runtime grant on: {$table}";
                    }
                } catch (Throwable $e) {
                    $errors[] = "could not verify nizam_app grants on {$table}: " . $e->getMessage();
                }
            }
        }

        return $errors;
    }

    /** @return list<string> */
    private static function sqlFiles(string $directory): array
    {
        $files = array_map('basename', glob(rtrim($directory, '/\\') . '/*.sql') ?: []);
        sort($files, SORT_STRING);

        return array_values($files);
    }

    /**
     * @param list<string> $expected
     * @param list<string> $actual
     * @param list<string> $errors
     */
    private static function compareFileSets(string $label, array $expected, array $actual, array &$errors): void
    {
        $missing = array_values(array_diff($expected, $actual));
        $unexpected = array_values(array_diff($actual, $expected));
        if ($missing !== []) {
            $errors[] = "missing {$label}(s): " . implode(', ', $missing);
        }
        if ($unexpected !== []) {
            $errors[] = "unlisted {$label}(s): " . implode(', ', $unexpected);
        }
    }

    /** @param array<int,mixed> $values @return list<string> */
    private static function stringList(array $values): array
    {
        $list = [];
        foreach ($values as $value) {
            if (is_string($value) && $value !== '') {
                $list[] = $value;
            }
        }

        return $list;
    }

    /** @param list<string> $migrations */
    private static function migrationSql(string $directory, array $migrations): string
    {
        $sql = '';
        foreach ($migrations as $name) {
            $path = rtrim($directory, '/\\') . '/' . $name;
            if (is_file($path)) {
                $sql .= "\n" . (string) file_get_contents($path);
            }
        }

        return $sql;
    }

    /** @return array<string,true> */
    private static function createdTables(string $sql): array
    {
        $tables = [];
        if (preg_match_all(
            '/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:public\.)?([a-z_][a-z0-9_]*)/mi',
            $sql,
            $matches
        )) {
            foreach ($matches[1] as $table) {
                $tables[$table] = true;
            }
        }

        return $tables;
    }

    private static function hasColumn(string $sql, string $table, string $column): bool
    {
        $body = '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:public\.)?'
            . preg_quote($table, '/') . '\s*\((.*?)\)\s*;/is';
        if (preg_match($body, $sql, $match) === 1
            && preg_match('/\b' . preg_quote($column, '/') . '\b/i', $match[1]) === 1) {
            return true;
        }

        $alter = '/ALTER\s+TABLE\s+(?:public\.)?' . preg_quote($table, '/')
            . '\b[^;]*?\bADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?'
            . preg_quote($column, '/') . '\b/is';

        return preg_match($alter, $sql) === 1;
    }

    public static function validIdentifier(string $name): bool
    {
        return preg_match('/^[a-z_][a-z0-9_]*$/', $name) === 1;
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = 'public' AND table_name = :table"
        );
        $stmt->execute(['table' => $table]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private static function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = 'public' AND table_name = :table AND column_name = :column"
        );
        $stmt->execute(['table' => $table, 'column' => $column]);

        return (int) $stmt->fetchColumn() > 0;
    }
}
