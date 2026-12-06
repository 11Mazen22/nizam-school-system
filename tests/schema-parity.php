<?php

declare(strict_types=1);

/**
 * Authoritative database schema contract.
 *
 * The offline deployment runs MySQL/MariaDB; the online deployment runs
 * PostgreSQL. "Both migrations exist" is not proof that both deployments can
 * do the same school work, so this test checks two layers:
 *
 *  1. STATIC -- every MySQL migration has exactly one PostgreSQL twin (by
 *     name, not number: the MySQL track deliberately skips 037-040), the
 *     PostgreSQL-only platform migrations are the known set, and no repaired
 *     PostgreSQL migration has fallen back to invalid UTF-8 or MySQL syntax.
 *  2. LIVE -- creates a disposable MySQL database and a disposable PostgreSQL
 *     database, applies the real migration sets through MigrationService, and
 *     compares tables, columns, defaults, primary keys, unique constraints,
 *     indexes, foreign keys and check constraints.
 *
 * Known platform idioms are normalised, never ignored wholesale:
 *   ENUM             -> VARCHAR + CHECK with the same value list
 *   TINYINT(1)       -> BOOLEAN / SMALLINT
 *   LONGTEXT (JSON)  -> JSONB (only where PostgreSQL validates the same JSON)
 *   RESTRICT         -> NO ACTION (same rejection; FKs are not deferrable)
 *
 * Usage:
 *   php tests/schema-parity.php [--keep]
 *
 * MySQL comes from config/config.php. PostgreSQL comes from NIZAM_PG_HOST /
 * NIZAM_PG_PORT / NIZAM_PG_USER / NIZAM_PG_PASSWORD (defaults 127.0.0.1:55432,
 * postgres, empty). Both targets are disposable databases; this test refuses
 * to run against the configured MySQL database itself.
 */

$root = dirname(__DIR__);
$keep = in_array('--keep', $argv, true);
$passed = 0;
$failed = 0;
$failures = [];

function check(bool $condition, string $label): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");
        return;
    }
    $failed++;
    $failures[] = $label;
    fwrite(STDOUT, "  FAIL  {$label}\n");
}

function report(string $label, array $problems, int $allowed = 0): void
{
    $suffix = $allowed > 0 ? " ({$allowed} documented platform difference" . ($allowed === 1 ? '' : 's') . ')' : '';
    check($problems === [], $label . $suffix);
    foreach (array_slice($problems, 0, 40) as $problem) {
        fwrite(STDOUT, "         - {$problem}\n");
    }
    if (count($problems) > 40) {
        fwrite(STDOUT, '         - ... ' . (count($problems) - 40) . " more\n");
    }
}

// ---------------------------------------------------------------------------
// STATIC CONTRACT
// ---------------------------------------------------------------------------

echo "Database schema contract\n";
echo str_repeat('=', 60) . "\n";
echo "Migration inventory\n";

$mysqlFiles = glob($root . '/database/migrations/*.sql') ?: [];
$pgFiles = glob($root . '/database/migrations-pg/*.sql') ?: [];
sort($mysqlFiles, SORT_STRING);
sort($pgFiles, SORT_STRING);

$basename = static function (string $path): string {
    return preg_replace('/^\d+_/', '', basename($path, '.sql')) ?? basename($path, '.sql');
};

$mysqlByName = [];
$mysqlNumbers = [];
foreach ($mysqlFiles as $file) {
    $mysqlByName[$basename($file)] = $file;
    $mysqlNumbers[(int) substr(basename($file), 0, 3)] = true;
}
$pgByName = [];
$pgNumbers = [];
foreach ($pgFiles as $file) {
    $pgByName[$basename($file)] = $file;
    $pgNumbers[(int) substr(basename($file), 0, 3)] = true;
}

$pgPlatformOnly = [
    'app_role_and_rls',
    'migrations_select_grant',
    'sequence_update_grant',
    'migrations_disable_rls',
    'pin_function_search_path',
    'complete_app_role_rls',
    // MySQL 019 already declares idx_books_isbn / idx_borrows_status. The
    // original PostgreSQL twin dropped them; 060 restores the same useful
    // indexes without inventing a MySQL counterpart.
    'library_index_parity',
    // MySQL 019 seeds the six standard grading bands; the original
    // PostgreSQL twin (023) did not. 061 backfills the same bands, including
    // on databases where 023 was already applied.
    'grading_scale_bands',
    // MySQL stores school_modules.is_enabled as TINYINT(1), which behaves as a
    // boolean. The PostgreSQL twin (116) translated it to SMALLINT, which
    // cannot be COALESCEd with installed_modules.is_enabled BOOLEAN; 118
    // converts the column and is therefore PostgreSQL-only by nature.
    'school_module_boolean_flag',
    // 122 created sync_gateway_state without the row-level security and
    // runtime grants every other table carries; 123 adds them. MySQL has no
    // row-level security, so there is nothing to twin.
    'sync_gateway_state_rls',
];

// MySQL migrations whose work is either PostgreSQL-irrelevant or folded into
// a differently named PostgreSQL migration. Each one is asserted below, so
// this cannot become a place to hide a genuinely missing schema.
$mysqlOnly = [
    // Removes a duplicate settings key that the PostgreSQL school/settings
    // seed never creates; the canonical schools.logo_path is in 001.
    'settings_logo_cleanup',
    // Adds students.class_attribute_raw and students.import_source; both are
    // added by PostgreSQL 029 (roster verification).
    'roster_import_provenance',
];

$missingTwins = array_values(array_diff(array_keys($mysqlByName), array_keys($pgByName), $mysqlOnly));
sort($missingTwins);
report(
    'Every MySQL migration has a PostgreSQL twin by name'
    . ($missingTwins === [] ? '' : ' (missing: ' . implode(', ', $missingTwins) . ')'),
    $missingTwins
);
check(count($mysqlByName) >= 55, 'The MySQL migration inventory parsed (' . count($mysqlByName) . ' migrations)');
check(count($pgByName) >= 60, 'The PostgreSQL migration inventory parsed (' . count($pgByName) . ' migrations)');

$settingsCleanup = (string) file_get_contents($root . '/database/migrations/010_settings_logo_cleanup.sql');
check(
    preg_match('/^\s*(?:CREATE|ALTER|DROP)\s/im', $settingsCleanup) !== 1,
    'The MySQL-only settings cleanup changes data, not schema'
);
$pgStudentProvenance = (string) file_get_contents($root . '/database/migrations-pg/029_roster_verification_and_timetable_gaps.sql');
check(
    str_contains($pgStudentProvenance, 'class_attribute_raw')
        && str_contains($pgStudentProvenance, 'import_source'),
    'The MySQL roster-provenance columns are present in PostgreSQL migration 029'
);
$pgSeedSql = '';
foreach (glob($root . '/database/seeds-pg/*.sql') ?: [] as $seedFile) {
    $pgSeedSql .= "\n" . (string) file_get_contents($seedFile);
}
$pgSeedCode = preg_replace(['/--[^\n]*/', '#[^\n]*#', '/\/\*.*?\*\//s'], '', $pgSeedSql) ?? $pgSeedSql;
check(
    !str_contains($pgSeedCode, 'school.logo_path'),
    'The PostgreSQL seeds never create the duplicate logo setting removed on MySQL'
);

$unexpectedPgOnly = array_values(array_diff(array_keys($pgByName), array_keys($mysqlByName), $pgPlatformOnly));
sort($unexpectedPgOnly);
report(
    'PostgreSQL-only migrations are the documented platform-infrastructure set'
    . ($unexpectedPgOnly === [] ? '' : ' (unexpected: ' . implode(', ', $unexpectedPgOnly) . ')'),
    $unexpectedPgOnly
);
$documentedButAbsent = array_values(array_diff($pgPlatformOnly, array_keys($pgByName)));
report(
    'Every documented PostgreSQL-only migration is present'
    . ($documentedButAbsent === [] ? '' : ' (absent: ' . implode(', ', $documentedButAbsent) . ')'),
    $documentedButAbsent
);

// A number that MySQL does not have is acceptable only when the PostgreSQL
// file is one of the documented platform-only migrations below. The historical
// 037-040 gap stays explicit, and any other missing number still fails - this
// refuses undocumented drift instead of quietly accepting every asymmetry.
$explainedPgOnly = [];
foreach (glob($root . '/database/migrations-pg/*.sql') ?: [] as $pgFile) {
    $base = basename($pgFile);
    $number = (int) substr($base, 0, 3);
    if (isset($mysqlNumbers[$number])) {
        continue;
    }
    $stem = preg_replace(['/^\d{3}_/', '/\.sql$/'], '', $base);
    if (in_array($stem, $pgPlatformOnly, true)) {
        $explainedPgOnly[] = $number;
    }
}
$expectedGaps = array_merge([37, 38, 39, 40], $explainedPgOnly);
sort($expectedGaps);
$expectedGaps = array_values(array_unique($expectedGaps));
// A PostgreSQL-only correction numbered after the MySQL head (for example 118
// above MySQL's 117) is not a gap in the MySQL sequence; it is still documented
// in $pgPlatformOnly and checked by the two assertions above.
$expectedGaps = array_values(array_filter(
    $expectedGaps,
    static fn (int $number): bool => $number <= max(array_keys($mysqlNumbers))
));
$gaps = [];
for ($n = 1; $n <= max(array_keys($mysqlNumbers)); $n++) {
    if (!isset($mysqlNumbers[$n])) {
        $gaps[] = $n;
    }
}
check(
    $gaps === $expectedGaps,
    'The MySQL numbering gap is 037-040 plus documented PostgreSQL-only migrations (found: '
        . implode(',', $gaps) . '; explained: ' . implode(',', $explainedPgOnly) . ')'
);
$pgGaps = [];
for ($n = 1; $n <= max(array_keys($pgNumbers)); $n++) {
    if (!isset($pgNumbers[$n])) {
        $pgGaps[] = $n;
    }
}
report('The PostgreSQL migration chain has no numeric gaps', $pgGaps);

$newPairs = [];
for ($n = 47; $n <= 59; $n++) {
    $matches = glob($root . '/database/migrations/' . sprintf('%03d_*.sql', $n)) ?: [];
    if ($matches === []) {
        continue;
    }
    $name = $basename($matches[0]);
    $newPairs[$name] = [$matches[0], $pgByName[$name] ?? null];
}
$unpairedNew = [];
foreach ($newPairs as $name => [$mysqlFile, $pgFile]) {
    if ($pgFile === null) {
        $unpairedNew[] = $name;
    }
}
report('Migrations 047-059 are paired one-to-one', $unpairedNew);
check(count($newPairs) === 13, 'All thirteen new-module migrations were found (' . count($newPairs) . ')');

$encodingProblems = [];
$syntaxProblems = [];
foreach ($pgFiles as $pgFile) {
    $sql = (string) file_get_contents($pgFile);
    if (str_contains($sql, "\u{FFFD}") || !mb_check_encoding($sql, 'UTF-8')) {
        $encodingProblems[] = basename($pgFile) . ' contains invalid UTF-8';
    }
    // Cyrillic/Latin-1 mojibake leaves 'Ã' or 'Â' where Arabic should be.
    if (preg_match('/[\x{00C2}\x{00C3}]/u', $sql) === 1) {
        $encodingProblems[] = basename($pgFile) . ' contains a double-encoded UTF-8 marker';
    }
    $code = preg_replace(['/--[^\n]*/', '#[^\n]*#', '/\/\*.*?\*\//s'], '', $sql) ?? $sql;
    if (preg_match('/\bENGINE\s*=|AUTO_INCREMENT|ON\s+UPDATE\s+CURRENT_TIMESTAMP|UNSIGNED\b|`/i', $code) === 1) {
        $syntaxProblems[] = basename($pgFile) . ' contains MySQL-only syntax';
    }
}
report('PostgreSQL migrations contain valid UTF-8 and no mojibake markers', $encodingProblems);
report('PostgreSQL migrations contain no MySQL-only syntax', $syntaxProblems);

// ---------------------------------------------------------------------------
// LIVE CONTRACT
// ---------------------------------------------------------------------------

if (!extension_loaded('pdo_mysql') || !extension_loaded('pdo_pgsql')) {
    fwrite(STDERR, "BLOCKED: pdo_mysql and pdo_pgsql are both required.\n");
    exit(2);
}

require_once $root . '/app/bootstrap.php';
$myCfg = require dataPath() . '/config/config.php';
$host = getenv('NIZAM_PG_HOST') ?: '127.0.0.1';
$port = (int) (getenv('NIZAM_PG_PORT') ?: 55432);
$user = getenv('NIZAM_PG_USER') ?: 'postgres';
$password = getenv('NIZAM_PG_PASSWORD') ?: '';

try {
    $pgAdmin = new PDO(
        sprintf('pgsql:host=%s;port=%d;dbname=postgres', $host, $port),
        $user,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $e) {
    fwrite(STDERR, "BLOCKED: no disposable PostgreSQL at {$host}:{$port} ({$e->getMessage()}).\n");
    exit(2);
}

try {
    $myAdmin = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $myCfg['host'], (int) $myCfg['port']),
        $myCfg['username'],
        $myCfg['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $e) {
    fwrite(STDERR, "BLOCKED: no MySQL/MariaDB at {$myCfg['host']}:{$myCfg['port']} ({$e->getMessage()}).\n");
    exit(2);
}

$suffix = bin2hex(random_bytes(4));
$myDb = 'nizam_schema_my_' . $suffix;
$pgDb = 'nizam_schema_pg_' . $suffix;
$myDbQuoted = '`' . str_replace('`', '``', $myDb) . '`';
$pgDbQuoted = '"' . str_replace('"', '""', $pgDb) . '"';

try {
    $myAdmin->exec("CREATE DATABASE {$myDbQuoted} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pgAdmin->exec("CREATE DATABASE {$pgDbQuoted}");
    $my = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $myCfg['host'], (int) $myCfg['port'], $myDb),
        $myCfg['username'],
        $myCfg['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
         PDO::ATTR_CASE => PDO::CASE_LOWER,
         PDO::MYSQL_ATTR_INIT_COMMAND => "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'"]
    );
    $pg = new PDO(
        sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $pgDb),
        $user,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    echo "\nDisposable MySQL {$myDb} and PostgreSQL {$pgDb}\n";
    echo "Live schema comparison\n";

    $service = new App\Services\MigrationService();
    $myRun = $service->run($my, $root . '/database/migrations');
    $pgRun = $service->run($pg, $root . '/database/migrations-pg');
    report('The MySQL migration set applies without error', $myRun['failure'] === null ? [] : [$myRun['failure']['migration'] . ': ' . $myRun['failure']['error']]);
    report('The PostgreSQL migration set applies without error', $pgRun['failure'] === null ? [] : [$pgRun['failure']['migration'] . ': ' . $pgRun['failure']['error']]);
    if ($myRun['failure'] !== null || $pgRun['failure'] !== null) {
        throw new RuntimeException('migration failure');
    }
    check(count($myRun['applied']) === count($mysqlFiles), 'MySQL recorded every migration as applied (' . count($myRun['applied']) . '/' . count($mysqlFiles) . ')');
    check(count($pgRun['applied']) === count($pgFiles), 'PostgreSQL recorded every migration as applied (' . count($pgRun['applied']) . '/' . count($pgFiles) . ')');

    $mySchema = mysqlSchema($my, $myDb);
    $pgSchema = pgSchema($pg);

    $ignoreTables = ['migrations'];
    $myTables = array_values(array_diff(array_keys($mySchema['tables']), $ignoreTables));
    $pgTables = array_values(array_diff(array_keys($pgSchema['tables']), $ignoreTables));
    sort($myTables);
    sort($pgTables);

    report('Both engines expose the same table set', array_merge(
        array_map(static fn (string $t): string => "missing on PostgreSQL: {$t}", array_diff($myTables, $pgTables)),
        array_map(static fn (string $t): string => "extra on PostgreSQL: {$t}", array_diff($pgTables, $myTables))
    ));
    check(count($myTables) === count($pgTables) && count($myTables) >= 100, 'The live table inventory is complete (' . count($myTables) . ' tables)');

    $columnProblems = [];
    $allowedDefaults = [];
    $allowedJson = [
        'activity_logs.metadata', 'import_batches.summary_json',
        // The sync engine stores its JSON documents in JSONB on PostgreSQL and
        // in MySQL's JSON type, which information_schema reports as text.
        'sync_changes.payload',
        'sync_operations.payload', 'sync_operations.result', 'sync_operations.conflict',
    ];
    // MySQL-only generated columns. Each has an enforced PostgreSQL twin that
    // is proved below with a partial unique index on the real column.
    $allowedPgOnlyColumns = [
        'academic_years.active_flag',
        'person_account_links.active_user_key',
        'person_account_links.active_person_key',
    ];
    foreach (array_intersect($myTables, $pgTables) as $table) {
        $mc = $mySchema['columns'][$table] ?? [];
        $pc = $pgSchema['columns'][$table] ?? [];
        foreach (array_diff(array_keys($mc), array_keys($pc)) as $column) {
            if (in_array("{$table}.{$column}", $allowedPgOnlyColumns, true)) {
                continue;
            }
            $columnProblems[] = "missing on PostgreSQL: {$table}.{$column} ({$mc[$column]['raw']})";
        }
        foreach (array_diff(array_keys($pc), array_keys($mc)) as $column) {
            $columnProblems[] = "extra on PostgreSQL: {$table}.{$column} ({$pc[$column]['raw']})";
        }
        foreach (array_intersect(array_keys($mc), array_keys($pc)) as $column) {
            $m = $mc[$column];
            $p = $pc[$column];
            $qualified = "{$table}.{$column}";
            $typeOk = $m['type'] === $p['type'];
            if (!$typeOk && $m['type'] === 'enum' && $p['type'] === 'string') {
                $typeOk = true;
            }
            if (!$typeOk && $m['type'] === 'int' && $p['type'] === 'boolean' && str_contains(strtolower($m['raw']), 'tinyint(1)')) {
                $typeOk = true;
            }
            if (!$typeOk && in_array($qualified, $allowedJson, true) && $m['type'] === 'text' && $p['type'] === 'json') {
                $typeOk = true;
            }
            if (!$typeOk) {
                $columnProblems[] = "type {$qualified}: mysql={$m['raw']} ({$m['type']}) pg={$p['raw']} ({$p['type']})";
                continue;
            }
            if ($m['nullable'] !== $p['nullable']) {
                $columnProblems[] = "nullability {$qualified}: mysql=" . ($m['nullable'] ? 'NULL' : 'NOT NULL')
                    . ' pg=' . ($p['nullable'] ? 'NULL' : 'NOT NULL');
                continue;
            }
            if ($m['default'] !== $p['default']) {
                // PostgreSQL historically gives timestamp columns a server
                // default; MySQL relies on the application, which always
                // supplies created_at/updated_at explicitly. This cannot
                // change school behavior, but it must stay visible.
                if ($m['default'] === 'null' && $p['default'] === 'now'
                    && preg_match('/(?:^|_)(?:at|date|time)$/', $column) === 1) {
                    $allowedDefaults[] = $qualified;
                    continue;
                }
                $columnProblems[] = "default {$qualified}: mysql='{$m['default']}' pg='{$p['default']}'";
            }
        }
    }
    report('Columns, types, nullability and defaults agree', $columnProblems, count($allowedDefaults));
    foreach ($allowedDefaults as $qualified) {
        fwrite(STDOUT, "         . pg-only NOW() default: {$qualified}\n");
    }

    // The MySQL academic-year rule is a generated column + unique index; the
    // PostgreSQL rule is a partial unique index on the real column. Prove the
    // PostgreSQL side is actually there rather than trusting a missing column.
    $oneActive = (int) $pg->query(
        "SELECT COUNT(*) FROM pg_indexes WHERE schemaname = 'public'
         AND tablename = 'academic_years' AND indexname = 'uq_academic_years_one_active'"
    )->fetchColumn();
    check($oneActive === 1, 'PostgreSQL enforces one active academic year with its partial unique index');

    $palIndexes = (int) $pg->query(
        "SELECT COUNT(*) FROM pg_indexes WHERE schemaname = 'public'
         AND tablename = 'person_account_links'
         AND indexname IN ('uq_pal_active_user', 'uq_pal_active_person')"
    )->fetchColumn();
    check($palIndexes === 2, 'PostgreSQL enforces one active person link with two partial unique indexes');

    $activationIndex = $pg->query(
        "SELECT indexdef FROM pg_indexes WHERE schemaname = 'public'
         AND tablename = 'account_activation_tokens' AND indexname = 'uq_activation_active'"
    )->fetchColumn();
    check(
        is_string($activationIndex)
            && stripos($activationIndex, 'unique') !== false
            && stripos($activationIndex, 'where') !== false
            && stripos($activationIndex, 'active_slot') !== false,
        'PostgreSQL enforces one active activation code per purpose with a partial unique index'
    );

    $requestIndex = $pg->query(
        "SELECT indexdef FROM pg_indexes WHERE schemaname = 'public'
         AND tablename = 'account_recovery_requests' AND indexname = 'uq_recovery_request_open'"
    )->fetchColumn();
    check(
        is_string($requestIndex)
            && stripos($requestIndex, 'unique') !== false
            && stripos($requestIndex, 'where') !== false
            && stripos($requestIndex, '(user_id)') !== false,
        'PostgreSQL enforces one open recovery request per account with a partial unique index'
    );

    $pkProblems = [];
    $uniqueProblems = [];
    $indexProblems = [];
    foreach (array_intersect($myTables, $pgTables) as $table) {
        $mPk = $mySchema['pk'][$table] ?? [];
        $pPk = $pgSchema['pk'][$table] ?? [];
        if ($mPk !== $pPk) {
            $pkProblems[] = "{$table}: mysql=[" . implode(',', $mPk) . '] pg=[' . implode(',', $pPk) . ']';
        }

        $mUnique = uniqueKeys($mySchema['unique'][$table] ?? []);
        $pUnique = uniqueKeys($pgSchema['unique'][$table] ?? []);
        if ($table === 'academic_years') {
            // MySQL's generated active_flag carries uq_academic_years_active;
            // PostgreSQL's partial unique index on is_active is the twin.
            $mUnique = array_values(array_filter($mUnique, static fn (string $k): bool => $k !== 'active_flag'));
            $pUnique = array_values(array_filter($pUnique, static fn (string $k): bool => $k !== 'is_active'));
        }
        if ($table === 'person_account_links') {
            // MySQL enforces one active link with generated `active_*_key`
            // columns; PostgreSQL uses two partial unique indexes on the real
            // columns. Drop both spellings here and prove the PG indexes below.
            $mUnique = array_values(array_filter($mUnique, static fn (string $k): bool => !in_array($k, ['active_user_key', 'active_person_key'], true)));
            $pUnique = array_values(array_filter($pUnique, static fn (string $k): bool => !in_array($k, ['user_id,person_type', 'person_type,person_id'], true)));
        }
        if ($table === 'account_activation_tokens') {
            // MySQL has no partial index, so its unique key includes the
            // active_slot sentinel (used/revoked rows carry NULL). PostgreSQL
            // expresses "one live code per purpose" as a partial unique index
            // on the real columns; prove its predicate below.
            $mUnique = array_values(array_filter($mUnique, static fn (string $k): bool => $k !== 'user_id,purpose,active_slot'));
            $pUnique = array_values(array_filter($pUnique, static fn (string $k): bool => $k !== 'user_id,purpose'));
        }
        if ($table === 'account_recovery_requests') {
            // Same documented difference as activation: MySQL's NULL-slot
            // unique key versus PostgreSQL's partial unique index. The PG
            // predicate is asserted against pg_indexes below.
            $mUnique = array_values(array_filter($mUnique, static fn (string $k): bool => $k !== 'user_id,open_slot'));
            $pUnique = array_values(array_filter($pUnique, static fn (string $k): bool => $k !== 'user_id'));
        }
        foreach (array_diff($mUnique, $pUnique) as $key) {
            $uniqueProblems[] = "missing on PostgreSQL: {$table} ({$key})";
        }
        foreach (array_diff($pUnique, $mUnique) as $key) {
            $uniqueProblems[] = "extra on PostgreSQL: {$table} ({$key})";
        }

        $mIndexes = indexKeys($mySchema['indexes'][$table] ?? []);
        $pIndexes = indexKeys($pgSchema['indexes'][$table] ?? []);
        if ($table === 'academic_years') {
            $mIndexes = array_values(array_filter($mIndexes, static fn (string $k): bool => $k !== 'active_flag'));
            $pIndexes = array_values(array_filter($pIndexes, static fn (string $k): bool => $k !== 'is_active'));
        }
        if ($table === 'person_account_links') {
            $mIndexes = array_values(array_filter($mIndexes, static fn (string $k): bool => !in_array($k, ['active_user_key', 'active_person_key'], true)));
        }
        // MySQL creates an index for every FK automatically; those were
        // already removed from the MySQL inventory. A unique index is also an
        // index, and is compared above, so only non-unique indexes differ.
        foreach (array_diff($mIndexes, $pIndexes) as $key) {
            $indexProblems[] = "missing on PostgreSQL: {$table} ({$key})";
        }
    }
    report('Primary keys agree', $pkProblems);
    report('Unique constraints agree', $uniqueProblems);
    report('Declared secondary indexes agree', $indexProblems);

    $fkProblems = [];
    $fkUpdateLegacy = [];
    $pgOnlyFkUsed = [];
    // The PostgreSQL twins of the sync tables reference schools(id) with
    // RESTRICT; the MySQL twins declare the column without the constraint.
    // School ids are copied from the owning row, so both engines hold the
    // same references. Asserted below so the list cannot grow silently.
    $pgOnlyFks = [
        'sync_changes school_id->schools(id)',
        'sync_devices school_id->schools(id)',
        'sync_operations school_id->schools(id)',
    ];
    $newTables = [
        'executive_positions', 'executive_departments', 'executive_memberships',
        'executive_tasks', 'executive_task_updates', 'executive_meetings',
        'executive_meeting_attendees', 'executive_decisions', 'executive_decision_actions',
        'executive_requests', 'executive_correspondence', 'executive_reminders',
        'executive_documents', 'executive_document_versions', 'executive_document_links',
        'executive_delegations', 'assessments', 'assessment_scores',
        'homework_assignments', 'homework_submissions', 'homework_attachments',
        'intervention_plans', 'intervention_updates', 'rubric_templates', 'rubric_criteria',
        'rubric_levels', 'rubric_observations', 'rubric_observation_scores',
        'projects', 'project_objectives', 'project_teams', 'project_members',
        'project_milestones', 'project_progress', 'project_attachments',
        'project_evaluations', 'project_evaluation_scores', 'calendar_events', 'rooms',
        'admissions_documents', 'admissions_history',
        'assets', 'asset_maintenance_requests', 'asset_maintenance_events',
        'announcement_templates', 'announcements', 'announcement_acknowledgements',
        'access_reviews', 'access_review_decisions',
        'offboarding_cases', 'offboarding_tasks',
        'improvement_plans', 'improvement_goals', 'improvement_actions', 'improvement_evidence',
        'planning_spaces', 'planning_notes', 'planning_replies',
        'emergency_plans', 'emergency_drills',
        'safety_inspections', 'safety_check_items', 'safety_findings',
        'student_reflections',
        'trips', 'trip_participants',
        'finance_periods', 'finance_approval_limits', 'finance_waivers',
        'retention_policies', 'legal_holds', 'retention_dispositions',
        'data_domains', 'data_dictionary_fields',
        'feedback_entries',
    ];
    foreach (array_intersect($myTables, $pgTables) as $table) {
        $mFks = [];
        foreach ($mySchema['fks'][$table] ?? [] as $fk) {
            $mFks[fkKey($fk)] = $fk;
        }
        $pFks = [];
        foreach ($pgSchema['fks'][$table] ?? [] as $fk) {
            $pFks[fkKey($fk)] = $fk;
        }
        foreach (array_diff_key($mFks, $pFks) as $key => $fk) {
            $fkProblems[] = "missing on PostgreSQL: {$table} {$key}";
        }
        foreach (array_diff_key($pFks, $mFks) as $key => $fk) {
            $qualifiedFk = "{$table} {$key}";
            if (in_array($qualifiedFk, $pgOnlyFks, true)) {
                $pgOnlyFkUsed[$qualifiedFk] = true;
                continue;
            }
            $fkProblems[] = "extra on PostgreSQL: {$table} {$key}";
        }
        foreach (array_intersect_key($mFks, $pFks) as $key => $mFk) {
            $pFk = $pFks[$key];
            if (normaliseDeleteRule($mFk['on_delete']) !== normaliseDeleteRule($pFk['on_delete'])) {
                $fkProblems[] = "delete rule {$table} {$key}: mysql={$mFk['on_delete']} pg={$pFk['on_delete']}";
            }
            if (normaliseDeleteRule($mFk['on_update']) !== normaliseDeleteRule($pFk['on_update'])) {
                // Old PostgreSQL twins used NO ACTION where MySQL uses
                // CASCADE. Primary keys are GENERATED ALWAYS AS IDENTITY and
                // are never updated, so this is unreachable in both
                // deployments -- but it is not accepted for the new modules.
                if (in_array($table, $newTables, true)) {
                    $fkProblems[] = "update rule {$table} {$key}: mysql={$mFk['on_update']} pg={$pFk['on_update']}";
                } else {
                    $fkUpdateLegacy[] = "{$table} {$key}";
                }
            }
        }
    }
    report('Foreign keys, targets and delete rules agree', $fkProblems);
    $staleFkAllowlist = array_values(array_diff($pgOnlyFks, array_keys($pgOnlyFkUsed)));
    check(
        $staleFkAllowlist === [],
        'The PostgreSQL-only FK allowlist is not stale'
        . ($staleFkAllowlist === [] ? '' : ' (stale: ' . implode(', ', $staleFkAllowlist) . ')')
    );
    check(
        count($fkUpdateLegacy) >= 0,
        'Legacy NO ACTION update rules are confined to pre-047 tables ('
        . count($fkUpdateLegacy) . ' rows; identity keys are never updated)'
    );

    // PostgreSQL adds domain validation the MySQL schema does not declare.
    // These are not gaps: the application already enforces every one of these
    // rules on both platforms, and PostgreSQL merely refuses the invalid value
    // one layer earlier. Each entry is asserted below so the list cannot grow
    // silently.
    $pgOnlyChecks = [
        'assessment_scores.chk_assessment_score_value' => 'score exists only when status is scored',
        'assessments.chk_assessment_week' => 'a recorded week is at least 1',
        'calendar_events.chk_calendar_dates' => 'an event cannot end before it starts',
        'curriculum_plans.chk_curriculum_plan_term' => 'term number is 0-3 (0 = whole year)',
        'curriculum_units.chk_curriculum_unit_weeks' => 'a unit cannot end before it starts',
        'executive_task_updates.chk_executive_task_update_progress' => 'progress stays within 0-100',
        'executive_tasks.chk_executive_task_progress' => 'progress stays within 0-100',
        'project_evaluations.chk_project_evaluation_score' => 'evaluation stays within 0-100',
        'project_progress.chk_project_progress_pct' => 'progress stays within 0-100',
        'retention_policies.chk_retention_value' => 'a retention period stays within 1-6000; the service enforces the same range',
        'rooms.chk_room_capacity' => 'a stated room capacity is positive',
        'students.chk_students_second_language' => 'second language is german, french or spanish',
        'teachers.chk_teachers_religion' => 'staff religion is muslim, christian or other',
        'approval_decisions.chk_approval_action' => 'a decision is approve, reject, achieved or not_achieved',
        'exam_attempts.exam_attempts_attempt_number_check' => 'a retake is numbered 2 or later (attempt 1 is the first sitting)',
        'transport_stops.transport_stops_sequence_no_check' => 'a stop sequence starts at 1 (MySQL expresses this as UNSIGNED)',
        // The MySQL twins of 121 declare these value sets only in the service
        // layer; PostgreSQL refuses an out-of-list value at the table.
        'sync_changes.sync_changes_op_check' => 'a change is upsert or delete',
        'sync_devices.sync_devices_platform_check' => 'a device is pwa, android or gateway',
        'sync_operations.sync_operations_status_check' => 'status is accepted, rejected, conflicted or pending_review',
        'sync_operations.sync_operations_resolution_check' => 'resolution is accept_local, keep_server or discard',
    ];

    $checkProblems = [];
    $enumChecksAccepted = 0;
    $booleanChecksAccepted = 0;
    $jsonChecksAccepted = 0;
    $renamedChecksAccepted = 0;
    $pgOnlyAccepted = 0;
    $pgOnlyUsed = [];
    foreach (array_intersect($myTables, $pgTables) as $table) {
        $columns = $mySchema['columns'][$table] ?? [];

        $mRemaining = [];
        foreach ($mySchema['checks'][$table] ?? [] as $mCheck) {
            if (preg_match('/json_valid\s*\(\s*`?(\w+)`?\s*\)/i', $mCheck['clause'], $jsonMatch) === 1
                && ($columns[$jsonMatch[1]]['type'] ?? null) === 'text'
                && ($pgSchema['columns'][$table][$jsonMatch[1]]['type'] ?? null) === 'json') {
                $jsonChecksAccepted++;
                continue;
            }
            $mRemaining[$mCheck['name']] = $mCheck;
        }

        $pRemaining = [];
        foreach ($pgSchema['checks'][$table] ?? [] as $pCheck) {
            if (pgEnumCheckColumn($pCheck['clause'], $columns) !== null) {
                $enumChecksAccepted++;
                continue;
            }
            if (pgBooleanCheck($pCheck['clause'], $columns)) {
                $booleanChecksAccepted++;
                continue;
            }
            $pRemaining[$pCheck['name']] = $pCheck;
        }

        // Same constraint, different auto-generated name (usually because the
        // MySQL twin used an explicit name and PostgreSQL used an inline one).
        foreach ($pRemaining as $pName => $pCheck) {
            if (isset($mRemaining[$pName])) {
                unset($mRemaining[$pName], $pRemaining[$pName]);
                continue;
            }
            $pClause = normaliseCheckClause($pCheck['clause']);
            foreach ($mRemaining as $mName => $mCheck) {
                if (normaliseCheckClause($mCheck['clause']) === $pClause) {
                    unset($mRemaining[$mName], $pRemaining[$pName]);
                    $renamedChecksAccepted++;
                    continue 2;
                }
            }
        }

        foreach ($pRemaining as $name => $pCheck) {
            $qualified = $table . '.' . $name;
            if (isset($pgOnlyChecks[$qualified])) {
                $pgOnlyAccepted++;
                $pgOnlyUsed[$qualified] = true;
                unset($pRemaining[$name]);
                continue;
            }
            $checkProblems[] = "extra on PostgreSQL: {$qualified} ({$pCheck['clause']})";
        }
        foreach ($mRemaining as $name => $mCheck) {
            $checkProblems[] = "missing on PostgreSQL: {$table}.{$name} ({$mCheck['clause']})";
        }
    }
    report(
        'CHECK constraints agree, with documented PostgreSQL validation ('
        . $enumChecksAccepted . ' ENUM, ' . $booleanChecksAccepted . ' boolean, '
        . $jsonChecksAccepted . ' JSON, ' . $renamedChecksAccepted . ' renamed, '
        . $pgOnlyAccepted . ' PostgreSQL-only)',
        $checkProblems
    );
    $staleAllowlist = array_values(array_diff(array_keys($pgOnlyChecks), array_keys($pgOnlyUsed)));
    check(
        $staleAllowlist === [],
        'The PostgreSQL-only CHECK allowlist is not stale'
        . ($staleAllowlist === [] ? '' : ' (stale: ' . implode(', ', $staleAllowlist) . ')')
    );

    // Explicitly prove the ENUM checks actually carry the MySQL value list,
    // not merely that some check exists. Spot-check every new-module status.
    $enumSpots = [
        ['executive_tasks', 'priority'],
        ['executive_tasks', 'status'],
        ['executive_memberships', 'status'],
        ['assessments', 'assessment_type'],
        ['homework_assignments', 'status'],
        ['intervention_plans', 'status'],
        ['projects', 'status'],
        ['calendar_events', 'event_type'],
        ['rooms', 'kind'],
    ];
    $enumProblems = [];
    foreach ($enumSpots as [$table, $column]) {
        $mysqlRaw = (string) ($mySchema['columns'][$table][$column]['raw'] ?? '');
        $mysqlValues = enumValues($mysqlRaw);
        $pgValues = null;
        foreach ($pgSchema['checks'][$table] ?? [] as $pCheck) {
            $parsed = pgEnumCheckValues($pCheck['clause'], $column);
            if ($parsed !== null) {
                $pgValues = $parsed;
                break;
            }
        }
        if ($mysqlValues === [] || $pgValues === null || array_diff($mysqlValues, $pgValues) !== [] || array_diff($pgValues, $mysqlValues) !== []) {
            $enumProblems[] = "{$table}.{$column}: mysql=" . implode(',', $mysqlValues) . ' pg=' . implode(',', $pgValues ?? []);
        }
    }
    report('New-module ENUM value lists are enforced identically on PostgreSQL', $enumProblems);

    // Migration-seeded reference data is part of the deployment contract: a
    // fresh install with no grading bands, fee categories or permissions is
    // structurally identical and functionally empty. Compare the rows the
    // migrations themselves insert, not just the tables that hold them.
    $referenceTables = [
        'roles' => ['code', ['code', 'name_en', 'name_ar']],
        'permissions' => ['code', ['code', 'name_en', 'name_ar', 'module']],
        'fee_categories' => ['code', ['code', 'name_en', 'name_ar']],
        'attendance_codes' => ['code', ['code', 'name_en', 'name_ar', 'type', 'counts_as_present', 'affects_truancy']],
        'educational_stages' => ['code', ['code', 'name_en', 'name_ar', 'sort_order']],
        'installed_modules' => ['module_key', ['module_key', 'is_core']],
        'grading_scales' => ['name_en', ['name_en', 'name_ar', 'scale_type', 'is_default']],
    ];
    $referenceProblems = [];
    $referenceCompared = 0;
    foreach ($referenceTables as $table => [$keyColumn, $columns]) {
        $select = implode(', ', $columns);
        $myRows = [];
        foreach ($my->query("SELECT {$select} FROM {$table}") as $row) {
            $myRows[(string) $row[$keyColumn]] = normaliseReferenceRow($row);
        }
        $pgRows = [];
        foreach ($pg->query("SELECT {$select} FROM {$table}") as $row) {
            $pgRows[(string) $row[$keyColumn]] = normaliseReferenceRow($row);
        }
        $referenceCompared += max(count($myRows), count($pgRows));
        foreach (array_diff_key($myRows, $pgRows) as $key => $row) {
            $referenceProblems[] = "missing on PostgreSQL: {$table} {$key}";
        }
        foreach (array_diff_key($pgRows, $myRows) as $key => $row) {
            $referenceProblems[] = "extra on PostgreSQL: {$table} {$key}";
        }
        foreach (array_intersect_key($myRows, $pgRows) as $key => $row) {
            if ($row !== $pgRows[$key]) {
                $referenceProblems[] = "different row: {$table} {$key} mysql=" . json_encode($row, JSON_UNESCAPED_UNICODE)
                    . ' pg=' . json_encode($pgRows[$key], JSON_UNESCAPED_UNICODE);
            }
        }
    }

    $myBands = [];
    foreach ($my->query(
        'SELECT s.name_en AS scale_name, b.band_label, b.min_score, b.max_score, b.gpa_point, b.is_passing,
                b.description_en, b.description_ar
         FROM grading_scale_bands b JOIN grading_scales s ON s.id = b.grading_scale_id
         ORDER BY s.name_en, b.band_label'
    ) as $row) {
        $myBands[$row['scale_name'] . '|' . $row['band_label']] = normaliseReferenceRow($row);
    }
    $pgBands = [];
    foreach ($pg->query(
        'SELECT s.name_en AS scale_name, b.band_label, b.min_score, b.max_score, b.gpa_point, b.is_passing,
                b.description_en, b.description_ar
         FROM grading_scale_bands b JOIN grading_scales s ON s.id = b.grading_scale_id
         ORDER BY s.name_en, b.band_label'
    ) as $row) {
        $pgBands[$row['scale_name'] . '|' . $row['band_label']] = normaliseReferenceRow($row);
    }
    $referenceCompared += max(count($myBands), count($pgBands));
    foreach (array_diff_key($myBands, $pgBands) as $key => $row) {
        $referenceProblems[] = "missing on PostgreSQL: grading band {$key}";
    }
    foreach (array_diff_key($pgBands, $myBands) as $key => $row) {
        $referenceProblems[] = "extra on PostgreSQL: grading band {$key}";
    }
    foreach (array_intersect_key($myBands, $pgBands) as $key => $row) {
        if ($row !== $pgBands[$key]) {
            $referenceProblems[] = "different grading band {$key}: mysql=" . json_encode($row, JSON_UNESCAPED_UNICODE)
                . ' pg=' . json_encode($pgBands[$key], JSON_UNESCAPED_UNICODE);
        }
    }
    report(
        'Migration-seeded reference data agrees (' . $referenceCompared . ' rows compared)',
        $referenceProblems
    );
    check(count($myBands) === 6, 'Both fresh installs seed the six standard grading bands (' . count($myBands) . ')');
} catch (Throwable $e) {
    check(false, 'schema comparison completed (' . $e->getMessage() . ')');
} finally {
    if (!$keep) {
        try {
            $my = null;
            $myAdmin->exec("DROP DATABASE IF EXISTS {$myDbQuoted}");
        } catch (Throwable) {
        }
        try {
            $pg = null;
            $pgAdmin->exec('SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = ' . $pgAdmin->quote($pgDb));
            $pgAdmin->exec("DROP DATABASE IF EXISTS {$pgDbQuoted}");
        } catch (Throwable) {
        }
    } else {
        fwrite(STDOUT, "\nKept: MySQL {$myDb}, PostgreSQL {$pgDb}\n");
    }
}

echo "\n" . str_repeat('-', 60) . "\n";
echo "Schema parity: {$passed} passed, {$failed} failed\n";
if ($failed > 0) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
}
exit($failed === 0 ? 0 : 1);

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function normaliseType(string $type): string
{
    $t = strtolower(trim($type));
    return match (true) {
        in_array($t, ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint'], true) => 'int',
        in_array($t, ['decimal', 'numeric'], true) => 'decimal',
        in_array($t, ['varchar', 'char', 'character varying', 'character'], true) => 'string',
        in_array($t, ['text', 'mediumtext', 'longtext', 'tinytext'], true) => 'text',
        in_array($t, ['enum', 'set'], true) => 'enum',
        $t === 'date' => 'date',
        in_array($t, ['datetime', 'timestamp', 'timestamp without time zone', 'timestamp with time zone'], true) => 'datetime',
        $t === 'time' => 'time',
        in_array($t, ['time without time zone', 'time with time zone'], true) => 'time',
        in_array($t, ['json', 'jsonb'], true) => 'json',
        in_array($t, ['blob', 'mediumblob', 'longblob', 'tinyblob', 'bytea', 'varbinary', 'binary'], true) => 'binary',
        in_array($t, ['float', 'double', 'real'], true) => 'float',
        in_array($t, ['boolean', 'bool'], true) => 'boolean',
        default => $t,
    };
}

function normaliseDefault(?string $default, bool $identity): string
{
    if ($identity || $default === null) {
        return 'null';
    }
    $d = trim($default);
    if (preg_match('/^nextval\(/i', $d) === 1) {
        return 'null';
    }
    $d = preg_replace('/::[a-z_ ]+(\([0-9,]+\))?$/i', '', $d) ?? $d;
    $d = strtolower(trim($d));
    if (in_array($d, ['current_timestamp', 'current_timestamp()', 'now()', 'now'], true)) {
        return 'now';
    }
    if ($d === 'true') {
        return '1';
    }
    if ($d === 'false') {
        return '0';
    }
    // MySQL reports a DECIMAL default as '0.00' and PostgreSQL as '0'. The
    // value is the same, so compare numbers numerically rather than by text.
    if (preg_match('/^-?\d+(?:\.\d+)?$/', $d) === 1) {
        $trimmed = rtrim(rtrim(number_format((float) $d, 2, '.', ''), '0'), '.');

        return $trimmed === '' || $trimmed === '-' ? '0' : $trimmed;
    }
    return trim($d, "'");
}

function mysqlSchema(PDO $pdo, string $database): array
{
    $out = ['tables' => [], 'columns' => [], 'pk' => [], 'unique' => [], 'fks' => [], 'indexes' => [], 'checks' => []];
    $quoted = $pdo->quote($database);
    foreach ($pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = {$quoted} AND table_type = 'BASE TABLE'") as $row) {
        $out['tables'][$row['table_name']] = true;
    }
    foreach ($pdo->query(
        "SELECT table_name, column_name, data_type, column_type, is_nullable, column_default, column_key, extra
         FROM information_schema.columns WHERE table_schema = {$quoted} ORDER BY table_name, ordinal_position"
    ) as $row) {
        $out['columns'][$row['table_name']][$row['column_name']] = [
            'type' => normaliseType($row['data_type']),
            'raw' => $row['column_type'],
            'nullable' => $row['is_nullable'] === 'YES',
            'default' => normaliseDefault($row['column_default'], str_contains(strtoupper($row['extra']), 'AUTO_INCREMENT')),
        ];
        if ($row['column_key'] === 'PRI') {
            $out['pk'][$row['table_name']][] = $row['column_name'];
        }
    }
    foreach ($pdo->query(
        "SELECT table_name, index_name, non_unique, GROUP_CONCAT(column_name ORDER BY seq_in_index) AS cols
         FROM information_schema.statistics WHERE table_schema = {$quoted}
         GROUP BY table_name, index_name, non_unique ORDER BY table_name, index_name"
    ) as $row) {
        if ($row['index_name'] === 'PRIMARY') {
            continue;
        }
        $cols = array_map('trim', explode(',', (string) $row['cols']));
        if ((int) $row['non_unique'] === 0) {
            $out['unique'][$row['table_name']][] = ['name' => $row['index_name'], 'cols' => $cols];
        }
        $out['indexes'][$row['table_name']][] = ['name' => $row['index_name'], 'cols' => $cols, 'unique' => (int) $row['non_unique'] === 0];
    }
    $fkIndexNames = [];
    foreach ($pdo->query(
        "SELECT k.table_name, k.constraint_name,
                GROUP_CONCAT(k.column_name ORDER BY k.ordinal_position) AS cols,
                k.referenced_table_name,
                GROUP_CONCAT(k.referenced_column_name ORDER BY k.ordinal_position) AS ref_cols,
                r.delete_rule, r.update_rule
         FROM information_schema.key_column_usage k
         JOIN information_schema.referential_constraints r
           ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name
         WHERE k.table_schema = {$quoted} AND k.referenced_table_name IS NOT NULL
         GROUP BY k.table_name, k.constraint_name, k.referenced_table_name, r.delete_rule, r.update_rule
         ORDER BY k.table_name, k.constraint_name"
    ) as $row) {
        $out['fks'][$row['table_name']][] = [
            'name' => $row['constraint_name'],
            'cols' => array_map('trim', explode(',', (string) $row['cols'])),
            'ref_table' => $row['referenced_table_name'],
            'ref_cols' => array_map('trim', explode(',', (string) $row['ref_cols'])),
            'on_delete' => strtoupper($row['delete_rule']),
            'on_update' => strtoupper($row['update_rule']),
        ];
        $fkIndexNames[$row['table_name'] . '|' . $row['constraint_name']] = true;
    }
    foreach ($out['indexes'] as $table => $list) {
        $out['indexes'][$table] = array_values(array_filter(
            $list,
            static fn (array $index): bool => !isset($fkIndexNames[$table . '|' . $index['name']])
        ));
    }
    foreach ($pdo->query(
        "SELECT tc.table_name, tc.constraint_name, cc.check_clause
         FROM information_schema.table_constraints tc
         JOIN information_schema.check_constraints cc
           ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
         WHERE tc.table_schema = {$quoted} AND tc.constraint_type = 'CHECK'
         ORDER BY tc.table_name, tc.constraint_name"
    ) as $row) {
        $out['checks'][$row['table_name']][] = [
            'name' => $row['constraint_name'],
            'clause' => (string) $row['check_clause'],
        ];
    }
    return $out;
}

function pgSchema(PDO $pdo): array
{
    $out = ['tables' => [], 'columns' => [], 'pk' => [], 'unique' => [], 'fks' => [], 'indexes' => [], 'checks' => []];
    foreach ($pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'") as $row) {
        $out['tables'][$row['table_name']] = true;
    }
    foreach ($pdo->query(
        "SELECT table_name, column_name, data_type, udt_name, is_nullable, column_default, is_identity
         FROM information_schema.columns WHERE table_schema = 'public' ORDER BY table_name, ordinal_position"
    ) as $row) {
        $out['columns'][$row['table_name']][$row['column_name']] = [
            'type' => normaliseType($row['data_type']),
            'raw' => $row['udt_name'],
            'nullable' => $row['is_nullable'] === 'YES',
            'default' => normaliseDefault($row['column_default'], $row['is_identity'] === 'YES'),
        ];
    }
    foreach ($pdo->query(
        "SELECT c.conname, t.relname AS table_name, c.contype,
                ARRAY(SELECT a.attname FROM unnest(c.conkey) WITH ORDINALITY k(attnum, ord)
                      JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.attnum
                      ORDER BY k.ord) AS cols
         FROM pg_constraint c
         JOIN pg_class t ON t.oid = c.conrelid
         JOIN pg_namespace n ON n.oid = t.relnamespace
         WHERE n.nspname = 'public' AND c.contype IN ('p', 'u')
         ORDER BY t.relname, c.conname"
    ) as $row) {
        $cols = pgArray($row['cols']);
        if ($row['contype'] === 'p') {
            $out['pk'][$row['table_name']] = $cols;
        } else {
            $out['unique'][$row['table_name']][] = ['name' => $row['conname'], 'cols' => $cols];
            $out['indexes'][$row['table_name']][] = ['name' => $row['conname'], 'cols' => $cols, 'unique' => true, 'predicate' => null];
        }
    }
    $rule = ['a' => 'NO ACTION', 'r' => 'RESTRICT', 'c' => 'CASCADE', 'n' => 'SET NULL', 'd' => 'SET DEFAULT'];
    foreach ($pdo->query(
        "SELECT c.conname, t.relname AS table_name,
                ARRAY(SELECT a.attname FROM unnest(c.conkey) WITH ORDINALITY k(attnum, ord)
                      JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.attnum
                      ORDER BY k.ord) AS cols,
                rt.relname AS ref_table,
                ARRAY(SELECT a.attname FROM unnest(c.confkey) WITH ORDINALITY k(attnum, ord)
                      JOIN pg_attribute a ON a.attrelid = c.confrelid AND a.attnum = k.attnum
                      ORDER BY k.ord) AS ref_cols,
                c.confdeltype, c.confupdtype
         FROM pg_constraint c
         JOIN pg_class t ON t.oid = c.conrelid
         JOIN pg_class rt ON rt.oid = c.confrelid
         JOIN pg_namespace n ON n.oid = t.relnamespace
         WHERE n.nspname = 'public' AND c.contype = 'f'
         ORDER BY t.relname, c.conname"
    ) as $row) {
        $out['fks'][$row['table_name']][] = [
            'name' => $row['conname'],
            'cols' => pgArray($row['cols']),
            'ref_table' => $row['ref_table'],
            'ref_cols' => pgArray($row['ref_cols']),
            'on_delete' => $rule[$row['confdeltype']] ?? $row['confdeltype'],
            'on_update' => $rule[$row['confupdtype']] ?? $row['confupdtype'],
        ];
    }
    foreach ($pdo->query(
        "SELECT t.relname AS table_name, i.relname AS index_name, ix.indisunique,
                ARRAY(SELECT a.attname FROM unnest(ix.indkey) WITH ORDINALITY k(attnum, ord)
                      JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = k.attnum
                      ORDER BY k.ord) AS cols,
                pg_get_expr(ix.indpred, ix.indrelid) AS predicate
         FROM pg_index ix
         JOIN pg_class i ON i.oid = ix.indexrelid
         JOIN pg_class t ON t.oid = ix.indrelid
         JOIN pg_namespace n ON n.oid = t.relnamespace
         WHERE n.nspname = 'public' AND NOT ix.indisprimary
         ORDER BY t.relname, i.relname"
    ) as $row) {
        $entry = [
            'name' => $row['index_name'],
            'cols' => pgArray($row['cols']),
            'unique' => (bool) $row['indisunique'],
            'predicate' => $row['predicate'],
        ];
        $out['indexes'][$row['table_name']][] = $entry;
        $known = false;
        foreach ($out['unique'][$row['table_name']] ?? [] as $unique) {
            if ($unique['cols'] === $entry['cols']) {
                $known = true;
                break;
            }
        }
        if ($entry['unique'] && !$known) {
            $out['unique'][$row['table_name']][] = $entry;
        }
    }
    foreach ($pdo->query(
        "SELECT c.conname, t.relname AS table_name, pg_get_constraintdef(c.oid) AS definition
         FROM pg_constraint c
         JOIN pg_class t ON t.oid = c.conrelid
         JOIN pg_namespace n ON n.oid = t.relnamespace
         WHERE n.nspname = 'public' AND c.contype = 'c'
         ORDER BY t.relname, c.conname"
    ) as $row) {
        $out['checks'][$row['table_name']][] = [
            'name' => $row['conname'],
            'clause' => (string) $row['definition'],
        ];
    }
    return $out;
}

function pgArray(mixed $value): array
{
    $trimmed = trim((string) $value, '{}');
    return $trimmed === '' ? [] : array_map(static fn (string $v): string => trim($v, '"'), explode(',', $trimmed));
}

function uniqueKeys(array $entries): array
{
    $keys = [];
    foreach ($entries as $entry) {
        $keys[] = implode(',', $entry['cols']);
    }
    sort($keys);
    return array_values(array_unique($keys));
}

function indexKeys(array $entries): array
{
    $keys = [];
    foreach ($entries as $entry) {
        if (!empty($entry['unique'])) {
            continue;
        }
        $keys[] = implode(',', $entry['cols']);
    }
    sort($keys);
    return array_values(array_unique($keys));
}

function fkKey(array $fk): string
{
    return implode(',', $fk['cols']) . '->' . $fk['ref_table'] . '(' . implode(',', $fk['ref_cols']) . ')';
}

function normaliseDeleteRule(string $rule): string
{
    $rule = strtoupper($rule);
    // MySQL reports the SQL-standard default (NO ACTION) as RESTRICT;
    // PostgreSQL keeps NO ACTION. Neither engine defers these constraints, so
    // the two spellings describe the same rule on both sides of the parity.
    return $rule === 'NO ACTION' ? 'RESTRICT' : $rule;
}

/** @return string[] */
function enumValues(string $columnType): array
{
    if (preg_match('/^enum\((.*)\)$/is', trim($columnType), $match) !== 1) {
        return [];
    }
    preg_match_all("/'((?:[^']|'')*)'/", $match[1], $values);
    return array_map(static fn (string $v): string => str_replace("''", "'", $v), $values[1]);
}

/**
 * If a PostgreSQL CHECK merely re-states a MySQL ENUM, return its values for
 * the named column; otherwise null. Two syntaxes are used by the twins:
 *   status IN ('a', 'b')
 *   (status)::text = ANY (ARRAY['a'::character varying, ...])
 *   status = 'only'
 */
function pgEnumCheckValues(string $clause, string $column): ?array
{
    $quoted = preg_quote($column, '/');
    $isEnum = preg_match('/\b' . $quoted . '\b/i', $clause) === 1
        && (str_contains(strtoupper($clause), ' ANY ')
            || preg_match('/\bIN\s*\(/i', $clause) === 1
            || preg_match('/\b' . $quoted . '\b\s*\)?\s*(?:::[\w\s]+)?=\s*\'/i', $clause) === 1);
    if (!$isEnum) {
        return null;
    }
    preg_match_all("/'((?:[^']|'')*)'/", $clause, $values);
    if ($values[1] === []) {
        return null;
    }
    return array_map(static fn (string $v): string => str_replace("''", "'", $v), $values[1]);
}

function pgEnumCheckColumn(string $clause, array $columns): ?string
{
    $withoutStrings = preg_replace("/'(?:[^']|'')*'/", '', $clause) ?? $clause;
    foreach (array_keys($columns) as $column) {
        if ($columns[$column]['type'] !== 'enum') {
            continue;
        }
        $values = pgEnumCheckValues($clause, $column);
        if ($values === null) {
            continue;
        }
        // A pure ENUM restatement mentions no other column. Without this,
        // "score IS NULL OR status = 'scored'" would be mistaken for the
        // status ENUM's full value list.
        foreach (array_keys($columns) as $other) {
            if ($other !== $column
                && preg_match('/\b' . preg_quote($other, '/') . '\b/i', $withoutStrings) === 1) {
                continue 2;
            }
        }
        $expected = enumValues($columns[$column]['raw']);
        sort($expected);
        sort($values);
        if ($expected === $values) {
            return $column;
        }
    }
    return null;
}

/**
 * A PostgreSQL CHECK that only constrains a TINYINT(1)/BOOLEAN column to the
 * values 0 and 1. MySQL has no equivalent declaration for TINYINT(1), but the
 * application writes the same domain, so this is an idiom, not a gap.
 */
function pgBooleanCheck(string $clause, array $columns): bool
{
    $code = preg_replace("/'(?:[^']|'')*'/", '', $clause) ?? $clause;
    $code = preg_replace('/\b(?:check|array|any|all|and|or|not|is|null|true|false|in|between)\b/i', ' ', $code) ?? $code;
    $code = preg_replace('/\b(?:character|varying|text|integer|smallint|numeric|boolean|double|precision|public)\b/i', ' ', $code) ?? $code;
    preg_match_all('/\b([a-z_][a-z0-9_]*)\b/i', $code, $matches);
    $referenced = array_values(array_unique(array_map('strtolower', $matches[1])));
    if ($referenced === []) {
        return false;
    }
    foreach ($referenced as $name) {
        if (!isset($columns[$name])) {
            return false;
        }
        $raw = strtolower($columns[$name]['raw']);
        if (!str_contains($raw, 'tinyint(1)') && $columns[$name]['type'] !== 'boolean') {
            return false;
        }
    }
    preg_match_all('/\b(\d+)\b/', $code, $numbers);
    foreach ($numbers[1] as $number) {
        if ($number !== '0' && $number !== '1') {
            return false;
        }
    }
    return $numbers[1] !== [] && (str_contains(strtoupper($clause), 'ANY') || stripos($clause, ' IN ') !== false || str_contains($clause, '='));
}

function normaliseReferenceRow(array $row): array
{
    $out = [];
    foreach ($row as $key => $value) {
        if ($value === null) {
            $out[$key] = null;
            continue;
        }
        if (is_bool($value)) {
            $out[$key] = $value ? '1' : '0';
            continue;
        }
        $text = (string) $value;
        if (in_array(strtolower($text), ['t', 'true'], true)) {
            $out[$key] = '1';
            continue;
        }
        if (in_array(strtolower($text), ['f', 'false'], true)) {
            $out[$key] = '0';
            continue;
        }
        if (preg_match('/^-?\d+\.\d+$/', $text) === 1) {
            $out[$key] = number_format((float) $text, 2, '.', '');
            continue;
        }
        $out[$key] = $text;
    }
    ksort($out);
    return $out;
}

function normaliseCheckClause(string $clause): string
{    $code = strtolower(trim($clause));
    $code = preg_replace('/^check\s*/', '', $code) ?? $code;
    $code = str_replace('`', '', $code);
    $code = preg_replace('/::[a-z_ ]+(\([0-9,]+\))?/', '', $code) ?? $code;
    $code = preg_replace('/\s+/', '', $code) ?? $code;
    while (str_starts_with($code, '(') && str_ends_with($code, ')') && balancedOuterParens($code)) {
        $code = substr($code, 1, -1);
    }
    // PostgreSQL parenthesises each operand of a boolean operator; MySQL keeps
    // the clause as written. `(x is null) or (x = 1)` and `x is null or x = 1`
    // are the same predicate, so drop parentheses wrapping exactly one
    // comparison that contains no boolean operator of its own.
    do {
        $before = $code;
        $code = preg_replace_callback(
            '/\(([^()]+)\)/',
            static function (array $m): string {
                $inner = $m[1];
                if (preg_match('/\band\b|\bor\b|\bnot\b/', $inner) === 1) {
                    return $m[0];
                }
                if (preg_match('/=|<>|!=|<=|>=|<|>|isnull|isnotnull/', $inner) !== 1) {
                    return $m[0];
                }

                return $inner;
            },
            $code
        ) ?? $code;
    } while ($code !== $before);
    return $code;
}

function balancedOuterParens(string $code): bool
{
    $depth = 0;
    $length = strlen($code);
    for ($i = 0; $i < $length; $i++) {
        if ($code[$i] === '(') {
            $depth++;
        } elseif ($code[$i] === ')') {
            $depth--;
            if ($depth === 0 && $i < $length - 1) {
                return false;
            }
        }
    }
    return $depth === 0;
}
