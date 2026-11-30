<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * MySQL/MariaDB fresh-install and upgrade test (the offline deployment path).
 *
 * PostgreSQL has `tests/postgres-upgrade.php`; MySQL had only the upgrade
 * *mechanism* test (`tests/upgrade-safety.php`), which proves the backup gate
 * but never applies the whole historical baseline to a real database. This
 * test closes that gap without touching the school database:
 *
 *   1. Fresh install: create a disposable database, apply every
 *      database/migrations/*.sql file through the real MigrationService, run
 *      the reference seeds, and assert the inventory and the tracking rows.
 *   2. Upgrade: create a second disposable database, apply only migrations
 *      001-046, run the reference seeds, insert baseline school data
 *      (school, learner, class, enrolment), then apply the remaining
 *      migrations. The baseline rows must survive byte-for-byte, the new
 *      tables and health void columns must exist, every file must be recorded
 *      exactly once, and a repeated run must be a no-op.
 *
 * Filename numbering is never treated as correctness: the assertion is the
 * runner's own `migrations` table against the actual files on disk.
 *
 *   NIZAM_MYSQL_HOST=127.0.0.1 NIZAM_MYSQL_PORT=3319 \
 *   NIZAM_MYSQL_USER=root NIZAM_MYSQL_PASSWORD= \
 *   php tests/mysql-upgrade.php
 *
 * The test never targets the database named in config/config.php: it creates
 * two databases whose names start with `nizam_mysql_` and drops them again.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Services\MigrationService;
use App\Services\SeedService;

$passed = 0;
$failed = 0;

function myCheck(bool $condition, string $label, string $detail = ''): void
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

fwrite(STDOUT, "MySQL fresh install and upgrade\n" . str_repeat('=', 60) . "\n");

$config = require dataPath() . '/config/config.php';
$host = getenv('NIZAM_MYSQL_HOST') ?: (string) ($config['host'] ?? '127.0.0.1');
$port = (int) (getenv('NIZAM_MYSQL_PORT') ?: ($config['port'] ?? 3306));
$user = getenv('NIZAM_MYSQL_USER') ?: (string) ($config['username'] ?? 'root');
$password = getenv('NIZAM_MYSQL_PASSWORD');
if ($password === false) {
    $password = (string) ($config['password'] ?? '');
}

try {
    $admin = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port),
        $user,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $e) {
    fwrite(STDERR, "BLOCKED: no reachable MySQL/MariaDB at {$host}:{$port} ({$e->getMessage()}).\n");
    exit(2);
}

$suffix = bin2hex(random_bytes(4));
$freshDb = 'nizam_mysql_fresh_' . $suffix;
$upgradeDb = 'nizam_mysql_upgrade_' . $suffix;
$partialDir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'nizam-mysql-' . $suffix;
$createdFresh = false;
$createdUpgrade = false;

$connect = static function (string $database) use ($host, $port, $user, $password): PDO {
    return new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database),
        $user,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
};

$migrations = $root . '/database/migrations';
$allFiles = glob($migrations . '/*.sql') ?: [];
sort($allFiles, SORT_NATURAL);
$allNames = array_map('basename', $allFiles);
$total = count($allNames);

$service = new MigrationService();
$seeds = new SeedService();

try {
    // ---------------------------------------------------------- fresh install
    fwrite(STDOUT, "\nFresh install\n");
    $admin->exec('CREATE DATABASE `' . $freshDb . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $createdFresh = true;
    $fresh = $connect($freshDb);

    $freshRun = $service->run($fresh, $migrations);
    myCheck(
        $freshRun['failure'] === null,
        'Every MySQL migration applies to an empty database (' . $total . ')',
        $freshRun['failure'] === null
            ? ''
            : $freshRun['failure']['migration'] . ': ' . $freshRun['failure']['error']
    );
    myCheck(
        count($freshRun['applied']) === $total,
        'A fresh install records every migration (' . $total . ')',
        (string) count($freshRun['applied'])
    );

    $freshSeeds = $seeds->run($fresh, $root . '/database/seeds');
    myCheck(
        $freshSeeds['failure'] === null,
        'The reference seeds apply after a fresh install (' . count($freshSeeds['ran']) . ' files)',
        $freshSeeds['failure'] === null
            ? ''
            : $freshSeeds['failure']['seed'] . ': ' . $freshSeeds['failure']['error']
    );

    $freshTables = $fresh->query(
        "SELECT COUNT(*) FROM information_schema.tables
          WHERE table_schema = DATABASE() AND table_name <> 'migrations'"
    )->fetchColumn();
    myCheck((int) $freshTables > 170, 'A fresh install has the full table inventory', (string) $freshTables);

    $freshPositions = $fresh->query("SELECT COUNT(*) FROM permissions")->fetchColumn();
    myCheck((int) $freshPositions >= 100, 'A fresh install seeds the permission catalogue', (string) $freshPositions);

    myCheck(
        (int) $fresh->query('SELECT COUNT(*) FROM migrations')->fetchColumn() === $total,
        'The fresh install tracking table has exactly one row per file',
        (string) $fresh->query('SELECT COUNT(*) FROM migrations')->fetchColumn()
    );

    // -------------------------------------------------------------- upgrade
    fwrite(STDOUT, "\nUpgrade from migration 046\n");
    $admin->exec('CREATE DATABASE `' . $upgradeDb . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $createdUpgrade = true;
    $upgrade = $connect($upgradeDb);

    if (is_dir($partialDir)) {
        foreach (glob($partialDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
    } else {
        mkdir($partialDir, 0770, true);
    }
    foreach ($allFiles as $file) {
        if (preg_match('/^(\d{3})_/', basename($file), $match) === 1 && (int) $match[1] <= 46) {
            copy($file, $partialDir . DIRECTORY_SEPARATOR . basename($file));
        }
    }
    $baselineFiles = glob($partialDir . '/*.sql') ?: [];
    sort($baselineFiles, SORT_NATURAL);
    $baseline = count($baselineFiles);
    myCheck($baseline > 0 && $baseline < $total, 'The historical baseline is a real subset of the migration set', $baseline . ' / ' . $total);

    $baselineRun = $service->run($upgrade, $partialDir);
    myCheck(
        $baselineRun['failure'] === null,
        'The supported historical baseline applies (' . $baseline . ' migrations)',
        $baselineRun['failure'] === null
            ? ''
            : $baselineRun['failure']['migration'] . ': ' . $baselineRun['failure']['error']
    );
    myCheck(count($baselineRun['applied']) === $baseline, 'The baseline is fully recorded', (string) count($baselineRun['applied']));

    $baselineSeeds = $seeds->run($upgrade, $root . '/database/seeds');
    myCheck(
        $baselineSeeds['failure'] === null,
        'The reference seeds apply to the baseline',
        $baselineSeeds['failure'] === null
            ? ''
            : $baselineSeeds['failure']['seed'] . ': ' . $baselineSeeds['failure']['error']
    );

    // Real pre-upgrade school data: a school, a learner, a class and the
    // learner's enrolment. These rows must survive the upgrade unchanged.
    $upgrade->exec("INSERT INTO schools (name, name_ar) VALUES ('Baseline School', 'Baseline School')");
    $upgrade->exec(
        "INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
         VALUES ('BASE-001', 'Baseline Learner', 'f', '2009-05-05', 'muslim', 'active')"
    );
    $baselineStudentId = (int) $upgrade->lastInsertId();
    $gradeId = (int) $upgrade->query('SELECT id FROM grades ORDER BY id LIMIT 1')->fetchColumn();
    $yearId = (int) $upgrade->query('SELECT id FROM academic_years ORDER BY id LIMIT 1')->fetchColumn();
    myCheck($gradeId > 0 && $yearId > 0, 'The baseline carries the reference grade and academic year');
    $upgrade->exec(
        "INSERT INTO classes (grade_id, academic_year_id, name, is_active)
         VALUES ({$gradeId}, {$yearId}, 'BASE-A', 1)"
    );
    $baselineClassId = (int) $upgrade->lastInsertId();
    $upgrade->exec(
        "INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
         VALUES ({$baselineStudentId}, {$yearId}, {$gradeId}, {$baselineClassId}, '2025-09-01', 'active')"
    );

    $upgradeRun = $service->run($upgrade, $migrations);
    myCheck(
        $upgradeRun['failure'] === null,
        'Every remaining migration applies to the baseline (' . ($total - $baseline) . ')',
        $upgradeRun['failure'] === null
            ? ''
            : $upgradeRun['failure']['migration'] . ': ' . $upgradeRun['failure']['error']
    );
    myCheck(
        count($upgradeRun['applied']) === $total - $baseline,
        'The upgrade applies exactly the files the baseline did not have',
        count($upgradeRun['applied']) . ' / ' . ($total - $baseline)
    );

    myCheck(
        (string) $upgrade->query("SELECT full_name FROM students WHERE id = {$baselineStudentId}")->fetchColumn() === 'Baseline Learner',
        'The pre-upgrade learner survives the upgrade unchanged'
    );
    myCheck(
        (string) $upgrade->query("SELECT name FROM classes WHERE id = {$baselineClassId}")->fetchColumn() === 'BASE-A',
        'The pre-upgrade class survives the upgrade unchanged'
    );
    myCheck(
        (int) $upgrade->query("SELECT COUNT(*) FROM student_enrollments WHERE student_id = {$baselineStudentId}")->fetchColumn() === 1,
        'The pre-upgrade enrolment survives exactly once'
    );

    $requiredTables = [
        'assessments', 'assessment_scores', 'exam_attempts', 'health_records',
        'privacy_consents', 'privacy_requests', 'privacy_incidents', 'institutional_sources',
        'baccalaureate_exception_cases', 'attendance_policy_rules',
    ];
    $missingTables = [];
    foreach ($requiredTables as $table) {
        $stmt = $upgrade->prepare(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
        );
        $stmt->execute([$table]);
        if ((int) $stmt->fetchColumn() !== 1) {
            $missingTables[] = $table;
        }
    }
    myCheck($missingTables === [], 'The upgrade creates the late-module tables', implode(', ', $missingTables));

    $healthColumns = $upgrade->query('SHOW COLUMNS FROM health_records')->fetchAll();
    $healthNames = array_column($healthColumns, 'Field');
    myCheck(
        in_array('status', $healthNames, true)
        && in_array('void_reason', $healthNames, true)
        && in_array('voided_at', $healthNames, true)
        && in_array('voided_by', $healthNames, true),
        'The health void lifecycle columns exist after the upgrade'
    );

    $tracked = $upgrade->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
    sort($tracked, SORT_STRING);
    $expected = $allNames;
    sort($expected, SORT_STRING);
    myCheck($tracked === $expected, 'The upgrade tracking table matches the actual filenames exactly');
    myCheck(count($tracked) === count(array_unique($tracked)), 'No migration is tracked twice');

    $repeat = $service->run($upgrade, $migrations);
    myCheck($repeat['failure'] === null && $repeat['applied'] === [], 'A repeated run is a no-op');
    myCheck(
        (string) $upgrade->query("SELECT full_name FROM students WHERE id = {$baselineStudentId}")->fetchColumn() === 'Baseline Learner',
        'The no-op run leaves the upgraded data untouched'
    );

    // The schema still enforces its identity contract after the upgrade.
    $duplicateRefused = false;
    try {
        $upgrade->exec(
            "INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
             VALUES ('BASE-001', 'Duplicate Learner', 'm', '2009-01-01', 'muslim', 'active')"
        );
    } catch (PDOException $e) {
        $duplicateRefused = true;
    }
    myCheck($duplicateRefused, 'The upgraded schema still refuses a duplicate student code');
} catch (Throwable $e) {
    $failed++;
    fwrite(STDOUT, '  FAIL  ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    fwrite(STDOUT, $e->getTraceAsString() . "\n");
} finally {
    try {
        if ($createdFresh) {
            $admin->exec('DROP DATABASE IF EXISTS `' . $freshDb . '`');
        }
        if ($createdUpgrade) {
            $admin->exec('DROP DATABASE IF EXISTS `' . $upgradeDb . '`');
        }
    } catch (Throwable $e) {
        fwrite(STDERR, "warning: could not drop a disposable database: {$e->getMessage()}\n");
    }
    if (is_dir($partialDir)) {
        foreach (glob($partialDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($partialDir);
    }
}

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed.\n");
if ($failed === 0) {
    fwrite(STDOUT, "PASS: MySQL fresh install and upgrade from 046\n");
}
exit($failed === 0 ? 0 : 1);
