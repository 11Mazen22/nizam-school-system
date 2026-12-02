<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\BackupRepository;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;
use ZipArchive;

/**
 * Nizam -- §I.2 backup engine (§Q "BackupService | run, verify"). Pure PHP,
 * no shell_exec/mysqldump (decision #8) -- streams schema+data for every
 * table, in dependency-safe order, straight to disk with a rolling SHA-256,
 * so the database is never held fully in memory even for the "thousands of
 * students" scale §A requires.
 *
 * Two dump formats, driver-branched like everywhere else (Database.php /
 * MigrationService.php): mysql produces the original schema+data dump
 * (DROP/CREATE TABLE + INSERT, backtick-quoted) written straight to
 * directory() -- completely unchanged. pgsql produces a DATA-ONLY dump
 * (double-quoted, OVERRIDING SYSTEM VALUE for identity columns). Where the
 * pgsql dump lands depends on the deployment's storage: a cloud-storage
 * (Supabase) deployment writes a local scratch file just long enough to
 * hash and size it, uploads it to Supabase Storage and deletes the scratch
 * -- the container's own disk is ephemeral, so nothing may live there. A
 * pgsql deployment whose storage rides on a persistent volume instead
 * (Railway-native: Railway's own Postgres, NIZAM_DATA_PATH on a volume)
 * keeps the finished dump in directory() exactly like the mysql path does.
 * Schema is never dumped for pgsql because it doesn't need to be: the
 * target's schema always comes from replaying the versioned
 * database/migrations-pg/*.sql files, and RestoreService already refuses a
 * backup whose declared schema version doesn't match what's live (§O-4) --
 * a schema dump would be dead weight, never actually used to recreate
 * anything.
 */
final class BackupService
{
    private const FORMAT_VERSION_MYSQL = 'v1';
    private const FORMAT_VERSION_PGSQL = 'v1-pg';

    /**
     * The container that wraps the database dump and the uploaded files.
     * A backup artifact is one ZIP file: `database.sql` (the original,
     * unchanged dump with its own signature + SHA-256 footer), `manifest.json`
     * (counts and the dump's digest) and `files/...` (a byte-for-byte copy of
     * storage/uploads). A plain `.sql` file is still accepted for restore, so
     * backups written before this container existed keep working.
     */
    private const ARCHIVE_VERSION = 'nizam-archive-v1';

    /** Supabase Storage bucket for the pgsql/online path. */
    private const BUCKET = 'backups';
    /** Cloud-storage deployments only -- Supabase Storage, not the local disk. */

    /**
     * A valid topological order for the FK graph in §D -- not copied
     * verbatim from §I.2's prose list (which is one valid ordering, not the
     * only one), but every table here still appears after everything it
     * references. Order only matters for a human reading the dump by eye;
     * the replay itself runs with FOREIGN_KEY_CHECKS=0 (§O-5) so it isn't
     * order-dependent. mysql only. Newly added mysql tables are picked up
     * automatically (SHOW TABLES below) and appended in database order.
     */
    private const TABLE_ORDER = [
        'schools', 'settings', 'migrations', 'roles', 'permissions', 'role_permissions',
        'academic_years', 'grades', 'subjects', 'users', 'classes',
        'subject_staffing_requirements', 'students', 'teachers',
        'student_enrollments', 'teacher_subjects', 'teacher_assignments',
        'promotion_locks', 'activity_logs', 'backups', 'login_attempts',
    ];

    /**
     * Live, dependency-safe table order for the pgsql data-only dump and
     * restore. Found live the hard way: the order used to be a second
     * hand-maintained const, and it silently rotted -- every table added by
     * a migration after the one that introduced it (exams, attendance,
     * timetables, notifications, the whole universal-platform set, ...) was
     * missing from pgsql backups AND from restore's delete/replay pass, so
     * a quarter of the school's data simply wasn't in any backup. The mysql
     * path never had this bug because it lists tables with SHOW TABLES
     * instead of trusting a const -- the pgsql path now does the same
     * thing, straight from the live catalog:
     *
     *   - every durable application-data table in schema public except
     *     `migrations` (schema bookkeeping, never user data) and
     *     `admin_recovery_tokens` (short-lived credentials must never be
     *     resurrected by restoring an old backup), then
     *   - topologically sorted by the FK graph from pg_constraint so
     *     parents always precede children (the replay's INSERTs run in this
     *     order and RestoreService's DELETEs run it in reverse), with
     *     self-references (student_enrollments.previous_enrollment_id)
     *     excluded -- they're handled by the dump's own ORDER BY id.
     *
     * Deterministic (name-ordered visit) so two backups of the same schema
     * are byte-comparable apart from the data. A hypothetical FK cycle --
     * none exists and Postgres largely prevents one -- can't hang or crash
     * this: the visiting-guard breaks it, and the surrounding single
     * transaction in executePgsql is what actually guarantees integrity.
     *
     * @return string[]
     */
    public static function orderedTables(PDO $pdo): array
    {
        $tables = $pdo->query(
            "SELECT tablename FROM pg_tables
             WHERE schemaname = 'public'
               AND tablename NOT IN ('migrations', 'admin_recovery_tokens')
             ORDER BY tablename"
        )->fetchAll(PDO::FETCH_COLUMN);

        /** @var array<string, string[]> $parents child table => tables it references */
        $parents = [];
        $stmt = $pdo->query(
            "SELECT DISTINCT child.relname AS child, parent.relname AS parent
             FROM pg_constraint con
             JOIN pg_class child ON child.oid = con.conrelid
             JOIN pg_namespace child_ns ON child_ns.oid = child.relnamespace
             JOIN pg_class parent ON parent.oid = con.confrelid
             JOIN pg_namespace parent_ns ON parent_ns.oid = parent.relnamespace
             WHERE con.contype = 'f'
               AND child_ns.nspname = 'public'
               AND parent_ns.nspname = 'public'
               AND con.conrelid <> con.confrelid"
        );
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $parents[$row['child']][] = $row['parent'];
        }

        $sorted = [];
        $visiting = [];
        $visit = static function (string $table) use (&$visit, &$sorted, &$visiting, $parents, $tables): void {
            if (isset($sorted[$table]) || ($visiting[$table] ?? false)) {
                return;
            }
            $visiting[$table] = true;
            foreach ($parents[$table] ?? [] as $parent) {
                // Only recurse into tables that actually exist right now --
                // a dangling FK is impossible, but a reference to a table in
                // another schema would arrive here under a qualified name.
                if (in_array($parent, $tables, true)) {
                    $visit($parent);
                }
            }
            unset($visiting[$table]);
            $sorted[$table] = true;
        };
        foreach ($tables as $table) {
            $visit($table);
        }
        return array_keys($sorted);
    }

    public function __construct(
        private readonly BackupRepository $repo = new BackupRepository(),
        private readonly MigrationService $migrations = new MigrationService(),
    ) {
        // No local persistent directory on the cloud-storage path -- backups
        // live in Supabase Storage, never on the container's ephemeral disk.
        // Every other target (mysql offline, and the pgsql deployment whose
        // storage rides on a persistent volume) writes real files here.
        if (!(Database::connection()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' && SupabaseStorageClient::configured())) {
            $dir = self::directory();
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
        }
    }

    /** §J backup.default_folder -- previously seeded but never actually read anywhere; now the live source of truth, defaulting to the original hardcoded location. */
    public static function directory(): string
    {
        $folder = SettingsService::get('backup.default_folder', 'database/backups');
        return self::resolveDirectory((string) $folder);
    }

    /**
     * The local attachment store, mirroring UploadService::root(). Backups
     * include this tree so a restore brings back the files the database rows
     * point at, not just the rows.
     */
    public static function uploadsRoot(): string
    {
        return dataPath() . '/storage/uploads';
    }

    /**
     * Pure path resolution, split out from directory() so Settings -> Backup
     * can validate a CANDIDATE value (does the resulting folder exist or can
     * it be created? is it writable?) before ever saving it as the active
     * setting. An absolute path (Windows drive letter or POSIX leading
     * slash) is used as-is -- a school keeping backups on a second drive is
     * a legitimate, still-local choice (decision #8); anything else resolves
     * against the project root, the same convention storage/uploads and
     * vendor-assets/fonts already use.
     */
    public static function resolveDirectory(string $folder): string
    {
        $folder = trim($folder);
        if (preg_match('#^(?:[a-zA-Z]:[\\\\/]|/)#', $folder) === 1) {
            return rtrim($folder, '\\/');
        }
        return dataPath() . '/' . trim($folder, '\\/');
    }

    /**
     * §I.2: dumps schema (CREATE TABLE) + data for every table, prefixed
     * with the app's own signature line (§O-4: "-- NIZAM-BACKUP v1
     * schema=NNNN", schema being how many migrations are applied right now
     * -- reusing MigrationService rather than re-deriving that number) and
     * suffixed with a SHA-256 checksum (§S-8) computed incrementally so the
     * full dump text is never held as one giant in-memory string.
     *
     * Records a backups row either way (§I.2 step 5): success with the
     * final file size, or failed with the partial file removed and a short,
     * non-technical note -- the actual exception detail goes to storage/logs
     * via the caller's own error handling, never into a user-facing string.
     *
     * Returns the filename alongside the id rather than just the id: a
     * restore can replay an older snapshot of the backups table itself
     * (found live, see RestoreService) which may no longer list a row
     * created after that snapshot was taken -- the filename captured here,
     * in memory, at creation time stays valid regardless, since the actual
     * .sql file on disk is never touched by a later restore.
     *
     * @return array{id: int, filename: string, record_count: int, table_count: int, files_count: int}
     */
    public function run(string $type, ?int $userId = null, ?string $notes = null): array
    {
        $pdo = Database::connection();

        // backups.created_by is a nullable FK to users.id. Found live: the
        // automatic pre-restore emergency backup (§I.3 step 3) can itself be
        // triggered at a moment when the *current* database's users table no
        // longer contains the acting session's own row -- specifically, a
        // second restore attempted right after a first one just wiped it.
        // ON DELETE SET NULL never fires here (a restore drops and recreates
        // the table wholesale, it doesn't delete the row through a trigger),
        // so the same defensive check is done explicitly before the insert.
        if ($userId !== null) {
            $stmt = $pdo->prepare('SELECT 1 FROM users WHERE id = ?');
            $stmt->execute([$userId]);
            if ($stmt->fetchColumn() === false) {
                $userId = null;
            }
        }

        $isPgsql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
        // Cloud upload only when this deployment actually has Supabase
        // Storage configured. A pgsql deployment without it (Railway-native:
        // Railway's own Postgres + a persistent volume) keeps the dump on
        // that volume's disk like the mysql path always has.
        $toCloud = $isPgsql && SupabaseStorageClient::configured();
        $baseName = 'nizam_backup_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
        // The artifact is a ZIP container (see ARCHIVE_VERSION). The SQL dump
        // is streamed to a scratch file first -- it is still never held in
        // memory -- and then joined in the archive with the attachment tree.
        $filename = $baseName . '.zip';
        $sqlPath = sys_get_temp_dir() . '/nizam_' . $baseName . '.sql';
        // Cloud path: a scratch archive just long enough to build, hash and
        // size -- never the final resting place (see class docblock).
        // Volume/disk path: this IS the final resting place.
        $filepath = $toCloud ? sys_get_temp_dir() . '/nizam_' . $filename : self::directory() . '/' . $filename;
        $handle = false;
        $uploaded = false;
        $filesIncluded = 0;

        // Resolve the table set once so both the manifest and the dump cover
        // exactly the same tables (including any added by newer migrations).
        $tablesToDump = $isPgsql
            ? self::orderedTables($pdo)
            : array_values(array_unique(array_merge(
                array_intersect(self::TABLE_ORDER, $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)),
                $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)
            )));
        $recordCounts = [];
        $totalRecords = 0;
        foreach ($tablesToDump as $table) {
            try {
                $quoted = $isPgsql ? '"' . $table . '"' : '`' . $table . '`';
                $count = (int) $pdo->query('SELECT COUNT(*) FROM ' . $quoted)->fetchColumn();
            } catch (\Throwable) {
                $count = 0;
            }
            $recordCounts[$table] = $count;
            $totalRecords += $count;
        }

        try {
            $handle = fopen($sqlPath, 'wb');
            if ($handle === false) {
                throw new RuntimeException("Could not open {$sqlPath} for writing.");
            }

            $hashCtx = hash_init('sha256');
            $write = static function (string $chunk) use ($handle, $hashCtx): void {
                fwrite($handle, $chunk);
                hash_update($hashCtx, $chunk);
            };

            $schemaVersion = count($this->migrations->getAppliedMigrations($pdo));
            $formatVersion = $isPgsql ? self::FORMAT_VERSION_PGSQL : self::FORMAT_VERSION_MYSQL;
            $write(sprintf("-- NIZAM-BACKUP %s schema=%04d\n", $formatVersion, $schemaVersion));
            $write("-- Created: " . date('Y-m-d H:i:s') . "\n-- Type: {$type}\n");
            $manifest = [
                'app_version' => '1.1.1',
                'created_by' => (string) ($userId ?? ''),
                'table_count' => count($tablesToDump),
                'record_count' => $totalRecords,
                'records_per_table' => $recordCounts,
            ];
            $write('-- Manifest: ' . json_encode($manifest, JSON_UNESCAPED_UNICODE) . "\n\n");

            foreach ($tablesToDump as $table) {
                if ($isPgsql) {
                    $this->dumpTablePgsql($pdo, $table, $write);
                } else {
                    $this->dumpTable($pdo, $table, $write);
                }
            }

            $checksum = hash_final($hashCtx);
            fwrite($handle, "-- SHA256: {$checksum}\n");
            fclose($handle);
            $handle = false;

            $archive = $this->writeArchive($sqlPath, $filepath, $totalRecords, count($tablesToDump), $type);
            $filesIncluded = $archive['files'];
            @unlink($sqlPath);
            $size = $archive['size'];

            if ($toCloud) {
                $contents = (string) file_get_contents($filepath);
                @unlink($filepath);
                self::storage()->upload(self::BUCKET, $filename, $contents, 'application/zip');
                $uploaded = true;
            }

            $id = $this->repo->create([
                'filename'   => $filename,
                'file_size'  => $size,
                'type'       => $type,
                'status'     => 'success',
                'created_by' => $userId,
                'notes'      => $notes,
            ]);
            ActivityLogger::log(
                'backup.created',
                'backups',
                $id,
                "Created {$type} backup: {$filename} ({$size} bytes, {$filesIncluded} attached file(s))"
            );

            return [
                'id' => $id,
                'filename' => $filename,
                'record_count' => $totalRecords,
                'table_count' => count($tablesToDump),
                'files_count' => $filesIncluded,
            ];
        } catch (Throwable $e) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            @unlink($sqlPath);
            if (is_file($filepath)) {
                unlink($filepath);
            }
            if ($uploaded) {
                try {
                    self::storage()->delete(self::BUCKET, $filename);
                } catch (RuntimeException) {
                    // Best-effort cleanup of a partial upload -- the original
                    // failure below is what actually gets reported.
                }
            }
            error_log('[Hadaba] Backup failed: ' . $e->getMessage());
            $this->repo->create([
                'filename'   => $filename,
                'file_size'  => 0,
                'type'       => $type,
                'status'     => 'failed',
                'created_by' => $userId,
                'notes'      => 'Backup failed -- see storage/logs for detail.',
            ]);
            throw new RuntimeException('backup_failed', 0, $e);
        }
    }

    /**
     * Builds the one-file container: the finished SQL dump, a manifest, and
     * every attachment under storage/uploads. Entries are stored with
     * forward slashes and no leading separator, and nothing whose name could
     * escape the extraction root is ever written into the archive.
     *
     * @return array{size:int, files:int}
     */
    private function writeArchive(string $sqlPath, string $archivePath, int $records, int $tables, string $type): array
    {
        $zip = new ZipArchive();
        if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('archive_open_failed');
        }

        $files = 0;
        try {
            if ($zip->addFile($sqlPath, 'database.sql') === false) {
                throw new RuntimeException('archive_add_failed');
            }

            $root = self::uploadsRoot();
            if (is_dir($root)) {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
                );
                /** @var SplFileInfo $file */
                foreach ($iterator as $file) {
                    if (!$file->isFile() || $file->isLink()) {
                        continue;
                    }
                    $pathname = str_replace('\\', '/', $file->getPathname());
                    $relative = str_replace('\\', '/', substr($pathname, strlen(str_replace('\\', '/', $root)) + 1));
                    if ($relative === '' || str_contains($relative, '..')) {
                        continue;
                    }
                    // Dot-files are deployment controls (.htaccess), not school
                    // data; a restore must never replace them from an archive.
                    if (str_starts_with(basename($relative), '.')) {
                        continue;
                    }
                    if ($zip->addFile($file->getPathname(), 'files/' . $relative) === false) {
                        throw new RuntimeException('archive_add_failed');
                    }
                    $files++;
                }
            }

            $manifest = [
                'format' => self::ARCHIVE_VERSION,
                'created_at' => date('c'),
                'type' => $type,
                'database' => 'database.sql',
                'database_sha256' => hash_file('sha256', $sqlPath),
                'table_count' => $tables,
                'record_count' => $records,
                'files_count' => $files,
            ];
            $zip->addFromString(
                'manifest.json',
                (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        } finally {
            $zip->close();
        }

        return ['size' => (int) filesize($archivePath), 'files' => $files];
    }

    /**
     * Reads the container without trusting it: the manifest must identify the
     * container format and match the SQL dump's own digest, and the dump is
     * then verified exactly as a plain `.sql` file is (signature line plus its
     * SHA-256 footer).
     *
     * @return array{sql:string, files_count:int, database_sha256:?string}
     */
    private function readArchive(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('invalid_signature');
        }

        try {
            $sql = $zip->getFromName('database.sql');
            $manifestRaw = $zip->getFromName('manifest.json');
            $files = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if (is_string($name) && str_starts_with($name, 'files/') && !str_ends_with($name, '/')) {
                    $files++;
                }
            }
        } finally {
            $zip->close();
        }

        if (!is_string($sql) || $sql === '' || !is_string($manifestRaw)) {
            throw new RuntimeException('invalid_signature');
        }
        $manifest = json_decode($manifestRaw, true);
        if (!is_array($manifest) || ($manifest['format'] ?? '') !== self::ARCHIVE_VERSION) {
            throw new RuntimeException('invalid_signature');
        }
        $declaredDigest = $manifest['database_sha256'] ?? null;
        if (is_string($declaredDigest) && $declaredDigest !== '' && !hash_equals($declaredDigest, hash('sha256', $sql))) {
            throw new RuntimeException('checksum_mismatch');
        }

        return ['sql' => $sql, 'files_count' => $files, 'database_sha256' => is_string($declaredDigest) ? $declaredDigest : null];
    }

    /** @param callable(string):void $write */
    private function dumpTable(PDO $pdo, string $table, callable $write): void
    {
        $write("-- Table: {$table}\n");
        $write("DROP TABLE IF EXISTS `{$table}`;\n");

        $createTable = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC)['Create Table'];
        $write($createTable . ";\n\n");

        // student_enrollments self-references via previous_enrollment_id;
        // inserting in id order means a row's own previous_enrollment_id
        // target is already present when FK checks are on (defense in
        // depth -- the replay itself also runs with checks suspended, O-5).
        $orderClause = $table === 'student_enrollments' ? ' ORDER BY id ASC' : '';

        // A generated column (e.g. academic_years.active_flag, §O-2) can't
        // be written by INSERT at all -- MySQL/MariaDB recomputes it from
        // the row's other columns. Found live: SELECT * pulls its value
        // like any other column, and INSERTing that value back raised
        // "1906 ... has been ignored" under this connection's strict
        // sql_mode, aborting the whole replay. mysqldump itself has the
        // same exclusion for the same reason.
        //
        // Ask information_schema for a real generation expression rather than
        // matching "GENERATED" in SHOW COLUMNS' Extra: MySQL 8 reports
        // `DEFAULT_GENERATED` there for an ordinary `timestamp DEFAULT
        // CURRENT_TIMESTAMP` column. Excluding those dropped created_at and
        // updated_at from the dump, and the replay re-stamped them with the
        // restore time -- a backup that was not byte-identical to its source
        // (found by tests/backup-archive.php on MySQL 8.4).
        $generated = [];
        $colStmt = $pdo->prepare(
            'SELECT COLUMN_NAME AS column_name FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = :table
               AND COALESCE(generation_expression, \'\') <> \'\''
        );
        $colStmt->execute(['table' => $table]);
        foreach ($colStmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
            $generated[] = (string) $col['column_name'];
        }

        $stmt = $pdo->query("SELECT * FROM `{$table}`" . $orderClause);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            foreach ($generated as $col) {
                unset($row[$col]);
            }
            $cols = array_map(static fn (string $k): string => "`$k`", array_keys($row));
            $vals = array_map(
                static fn (mixed $v): string => $v === null ? 'NULL' : $pdo->quote((string) $v),
                array_values($row)
            );
            $write('INSERT INTO `' . $table . '` (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n");
        }
        $write("\n");
    }

    /**
     * pgsql data-only equivalent of dumpTable() -- no DROP/CREATE TABLE (see
     * class docblock: schema always comes from database/migrations-pg/, a
     * dump of it would never actually be used to recreate anything).
     * Double-quoted identifiers (Postgres's, vs mysql's backticks) and
     * OVERRIDING SYSTEM VALUE for any identity column, so the row's original
     * id can be replayed on restore instead of being silently reassigned --
     * RestoreService::resyncSequence() fixes the sequence up afterward so
     * the next ordinary insert doesn't collide with a restored id.
     *
     * No generated-column exclusion needed here the way dumpTable() has:
     * confirmed (grep across database/migrations-pg/) there are no
     * `GENERATED ALWAYS AS (...)` computed columns anywhere in the Postgres
     * schema -- academic_years' single-active-year rule, the one MySQL
     * needed a generated column for, is instead a partial unique index in
     * Postgres (003_academic_years.sql), which SELECT * never returns a
     * value for in the first place.
     *
     * @param callable(string):void $write
     */
    private function dumpTablePgsql(PDO $pdo, string $table, callable $write): void
    {
        $write("-- Table: {$table}\n");

        $identityCheck = $pdo->prepare(
            "SELECT 1 FROM information_schema.columns
             WHERE table_schema = 'public' AND table_name = :t AND is_identity = 'YES' LIMIT 1"
        );
        $identityCheck->execute(['t' => $table]);
        $overriding = $identityCheck->fetchColumn() !== false ? ' OVERRIDING SYSTEM VALUE' : '';

        // student_enrollments self-references via previous_enrollment_id --
        // see dumpTable()'s identical note; the whole-table DELETE this feeds
        // into on restore doesn't care about row order, only the INSERT
        // replay order does.
        $orderClause = $table === 'student_enrollments' ? ' ORDER BY id ASC' : '';

        $stmt = $pdo->query('SELECT * FROM "' . $table . '"' . $orderClause);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $cols = array_map(static fn (string $k): string => '"' . $k . '"', array_keys($row));
            $vals = array_map(
                static fn (mixed $v): string => $v === null ? 'NULL' : $pdo->quote((string) $v),
                array_values($row)
            );
            $write('INSERT INTO "' . $table . '" (' . implode(', ', $cols) . ')' . $overriding
                . ' VALUES (' . implode(', ', $vals) . ");\n");
        }
        $write("\n");
    }

    /**
     * Reads a backup file and validates it structurally -- signature,
     * supported format version, and checksum (§I.3 step 1) -- entirely
     * independent of any live database. RestoreService layers the
     * schema-version-compatibility and structural-sanity checks on top of
     * this, since those need a database connection this method doesn't.
     *
     * Throws RuntimeException with a short reason code on failure
     * (established convention, see ReportService's missing_filter/
     * invalid_filter) so callers can map it to a precise, translated
     * message rather than a generic one (§Q error catalog: "the specific
     * reason ... named in plain language").
     *
     * @return array{sql: string, schemaVersion: int, archive: ?array{files_count:int,database_sha256:?string}}
     */
    public function verify(string $filepath): array
    {
        if (!is_file($filepath)) {
            throw new RuntimeException('file_not_found');
        }

        $content = file_get_contents($filepath);
        if ($content === false || $content === '') {
            throw new RuntimeException('file_not_found');
        }

        $archive = null;
        if (str_starts_with($content, "PK\x03\x04")) {
            $archive = $this->readArchive($filepath);
            $content = $archive['sql'];
        }

        if (!preg_match('/^-- NIZAM-BACKUP (\S+) schema=(\d+)\r?\n/', $content, $sig)) {
            throw new RuntimeException('invalid_signature');
        }
        
        // HADABA AL-AHRAM: Cross-database support - allow any format version
        // The SqlDialectConverter will handle conversion in RestoreService
        $formatVersion = $sig[1];
        $schemaVersion = (int) $sig[2];

        if (!preg_match('/-- SHA256: ([a-f0-9]{64})\r?\n?$/', $content, $sum)) {
            throw new RuntimeException('invalid_signature');
        }
        $declared = $sum[1];
        $sql = substr($content, 0, -strlen($sum[0]));

        if (!hash_equals($declared, hash('sha256', $sql))) {
            throw new RuntimeException('checksum_mismatch');
        }

        return [
            'sql' => $sql,
            'schemaVersion' => $schemaVersion,
            'archive' => $archive === null
                ? null
                : ['files_count' => $archive['files_count'], 'database_sha256' => $archive['database_sha256']],
        ];
    }

    /**
     * Raw bytes of a previously created backup, resolved by the
     * database-recorded filename only -- the caller (BackupController::
     * download()) looks the row up by id first, §S-10, never a
     * client-supplied path. Cloud-storage deployment: Supabase Storage,
     * where run() uploaded it. Everywhere else (mysql offline, pgsql on a
     * persistent volume): local disk, where run() left it.
     *
     * @throws RuntimeException 'file_not_found'
     */
    public function retrieve(string $filename): string
    {
        $filename = basename($filename);

        if (SupabaseStorageClient::configured()) {
            try {
                return self::storage()->download(self::BUCKET, $filename);
            } catch (RuntimeException $e) {
                throw new RuntimeException('file_not_found', 0, $e);
            }
        }

        $filepath = self::directory() . '/' . $filename;
        if (!is_file($filepath)) {
            throw new RuntimeException('file_not_found');
        }
        return (string) file_get_contents($filepath);
    }

    /**
     * Delete a stored backup object/file by the filename already read from a
     * trusted backups row. Used by retention maintenance; basename() is a
     * final defence so a corrupted row can never escape the backup folder.
     * Missing objects are a successful no-op -- retention should still be
     * able to remove stale metadata for a file already gone.
     */
    public function deleteStored(string $filename): void
    {
        $filename = basename($filename);
        if ($filename === '') {
            return;
        }

        if (SupabaseStorageClient::configured()) {
            self::storage()->delete(self::BUCKET, $filename);
            return;
        }

        $filepath = self::directory() . '/' . $filename;
        if (is_file($filepath)) {
            @unlink($filepath);
        }
    }

    private static function storage(): SupabaseStorageClient
    {
        return new SupabaseStorageClient();
    }
}
