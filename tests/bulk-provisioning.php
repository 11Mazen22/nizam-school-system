<?php

declare(strict_types=1);

/**
 * Batch onboarding from the roster.
 *
 *   php tests/bulk-provisioning.php
 *
 * Runs the real service against a disposable, fully migrated MySQL database:
 * eligibility (active, coded, unlinked, unique code), batch size, idempotent
 * batching, role rules, and that a batch code is genuinely single-use.
 * Exit codes: 0 passed, 1 failed, 2 blocked (no MySQL available).
 */

$root = dirname(__DIR__);

$appConfig = require $root . '/config/config.php';
$host = (string) ($appConfig['host'] ?? '127.0.0.1');
$port = (int) ($appConfig['port'] ?? 3306);
$user = (string) ($appConfig['username'] ?? 'root');
$password = (string) ($appConfig['password'] ?? '');

try {
    $admin = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port),
        $user,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $error) {
    fwrite(STDERR, "BLOCKED: cannot reach MySQL at {$host}:{$port} -- {$error->getMessage()}\n");
    exit(2);
}

$database = 'nizam_bulk_it_' . bin2hex(random_bytes(4));
$admin->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
register_shutdown_function(static function () use ($admin, $database): void {
    try {
        $admin->exec('DROP DATABASE IF EXISTS `' . $database . '`');
    } catch (Throwable) {
    }
});

$dataDir = sys_get_temp_dir() . '/nizam-bulk-' . bin2hex(random_bytes(4));
mkdir($dataDir . '/config', 0777, true);
file_put_contents($dataDir . '/config/config.php', "<?php\nreturn " . var_export([
    'host' => $host,
    'port' => $port,
    'database' => $database,
    'username' => $user,
    'password' => $password,
    'charset' => 'utf8mb4',
], true) . ";\n");
putenv('NIZAM_DATA_PATH=' . $dataDir);
$_SERVER['NIZAM_DATA_PATH'] = $dataDir;
register_shutdown_function(static function () use ($dataDir): void {
    @unlink($dataDir . '/config/config.php');
    @rmdir($dataDir . '/config');
    @rmdir($dataDir);
});

require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\AccountActivationService;
use App\Services\BulkAccountProvisioningService;
use App\Services\MigrationService;

$passed = 0;
$failed = 0;

function bpCheck(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  ok    {$label}\n";

        return;
    }
    $failed++;
    echo '  FAIL  ' . $label . ($detail !== '' ? " -- {$detail}" : '') . "\n";
}

echo "Batch onboarding\n" . str_repeat('=', 60) . "\n";

$pdo = Database::connection();
$migration = (new MigrationService())->run($pdo, $root . '/database/migrations');
bpCheck($migration['failure'] === null, 'The full MySQL migration set applies', $migration['failure']['migration'] ?? '');
if ($migration['failure'] !== null) {
    printf("\n%d passed, %d failed\n", $passed, $failed);
    exit(1);
}

// Roles the provisioning policy names.
foreach ([['student', 'Student', 'طالب'], ['teacher', 'Teacher', 'معلم'], ['admin', 'Administrator', 'مدير النظام']] as [$code, $en, $ar]) {
    $exists = (int) $pdo->query('SELECT COUNT(*) FROM roles WHERE code = ' . $pdo->quote($code))->fetchColumn();
    if ($exists === 0) {
        $pdo->prepare('INSERT INTO roles (code, name_en, name_ar) VALUES (?, ?, ?)')->execute([$code, $en, $ar]);
    }
}
$adminRole = (int) $pdo->query("SELECT id FROM roles WHERE code = 'admin'")->fetchColumn();

$pdo->exec("INSERT IGNORE INTO schools (id, name, name_ar) VALUES (1, 'Test School', 'مدرسة اختبار')");

$actor = $pdo->prepare(
    "INSERT INTO users (username, password_hash, full_name, role_id, is_active, activated_at, school_id)
     VALUES ('bulk_admin', :hash, 'Bulk Actor', :role, 1, :at, 1)"
);
$actor->execute([
    'hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT),
    'role' => $adminRole,
    'at' => date('Y-m-d H:i:s'),
]);
$actorId = (int) $pdo->lastInsertId();

// A roster with every state the batch must judge.
$student = $pdo->prepare(
    "INSERT INTO students (student_code, full_name, status, school_id) VALUES (?, ?, ?, 1)"
);
$students = [
    ['S-0001', 'Learner One', 'active'],
    ['S-0002', 'Learner Two', 'active'],
    ['S-0003', 'Learner Three', 'active'],
    ['S-0004', 'Learner Four', 'active'],
    ['S-0005', 'Learner Five', 'active'],
    ['S-0006', 'Learner Archived', 'archived'],
    ['', 'Learner Without Code', 'active'],
];
foreach ($students as [$code, $name, $status]) {
    $student->execute([$code, $name, $status]);
}

$teacher = $pdo->prepare(
    "INSERT INTO teachers (teacher_code, full_name, status, school_id) VALUES (?, ?, 'active', 1)"
);
foreach ([['T-0001', 'Teacher One'], ['T-0002', 'Teacher Two'], ['T-0003', 'Teacher Three']] as [$code, $name]) {
    $teacher->execute([$code, $name]);
}

$service = new BulkAccountProvisioningService();
$coverage = $service->coverage();

bpCheck($coverage['student']['eligible'] === 5, 'Five learners are eligible; the archived and uncoded records are held', (string) $coverage['student']['eligible']);
bpCheck($coverage['student']['missing_code'] === 1, 'A learner without an institutional code is counted', (string) $coverage['student']['missing_code']);
bpCheck($coverage['student']['linked'] === 0, 'No learner is linked yet');
bpCheck($coverage['teacher']['eligible'] === 3, 'All three coded teachers are eligible', (string) $coverage['teacher']['eligible']);

// --------------------------------------------------------------- role rules
$wrongRole = $service->run('student', 'teacher', 5, $actorId);
bpCheck($wrongRole['status'] === 'invalid_role', 'A learner batch cannot be given a staff role', (string) $wrongRole['status']);
$wrongType = $service->run('guardian', 'parent', 5, $actorId);
bpCheck($wrongType['status'] === 'invalid_type', 'A person type outside the policy is refused', (string) $wrongType['status']);

// ------------------------------------------------------------------- batch
$first = $service->run('student', 'student', 3, $actorId);
bpCheck($first['status'] === 'ok', 'A learner batch runs', (string) $first['status']);
bpCheck(count($first['provisioned']) === 3, 'Three accounts are provisioned', (string) count($first['provisioned']));
bpCheck(count($first['failed']) === 0, 'No record was refused in a clean batch', json_encode($first['failed']));
bpCheck($first['remaining'] === 2, 'The remaining eligible learners are reported', (string) $first['remaining']);

$codes = array_column($first['provisioned'], 'code');
bpCheck(count(array_unique($codes)) === count($codes), 'Every issued code is different');
bpCheck(
    (bool) preg_match('/^NZA(-[0-9A-Z]{4}){5}$/', $codes[0]),
    'The code has the activation shape',
    $codes[0]
);
bpCheck(
    (int) $pdo->query("SELECT COUNT(*) FROM account_activation_tokens WHERE used_at IS NULL")->fetchColumn() === 3,
    'Three activation tokens are pending'
);
bpCheck(
    (int) $pdo->query("SELECT COUNT(*) FROM person_account_links WHERE person_type = 'student' AND unlinked_at IS NULL")->fetchColumn() === 3,
    'Every account has one authoritative identity link'
);

// --------------------------------------------------------------- idempotency
$second = $service->run('student', 'student', 3, $actorId);
bpCheck(count($second['provisioned']) === 2, 'The next batch provisions exactly the two that remain', (string) count($second['provisioned']));
$secondCodes = array_column($second['provisioned'], 'code');
bpCheck(array_intersect($codes, $secondCodes) === [], 'No learner is provisioned twice');
bpCheck($service->coverage()['student']['eligible'] === 0, 'Coverage reaches zero when every eligible learner has an account');

$third = $service->run('student', 'student', 3, $actorId);
bpCheck($third['attempted'] === 0 && $third['provisioned'] === [], 'A batch on an exhausted roster creates nothing');

$teacherRun = $service->run('teacher', 'teacher', 5, $actorId);
bpCheck(count($teacherRun['provisioned']) === 3, 'The teacher batch provisions the three coded teachers', (string) count($teacherRun['provisioned']));

// ------------------------------------------------------- single-use behaviour
$activation = new AccountActivationService();
$probe = $codes[0];
$verified = $activation->verify($probe, '10.20.30.40');
bpCheck($verified['status'] === 'ok', 'A batch-issued code verifies', (string) $verified['status']);

$redeemed = $activation->redeem($probe, 'Bulk-Pilot-Pass-2026', 'Bulk-Pilot-Pass-2026', '10.20.30.40');
bpCheck($redeemed['status'] === 'ok', 'The holder redeems it with a password they choose', (string) $redeemed['status']);

$replay = $activation->verify($probe, '10.20.30.40');
bpCheck($replay['status'] === 'invalid', 'The same code cannot be used twice', (string) $replay['status']);

$userId = (int) ($redeemed['user_id'] ?? 0);
bpCheck(
    (int) $pdo->query('SELECT COUNT(*) FROM users WHERE id = ' . $userId . ' AND activated_at IS NOT NULL')->fetchColumn() === 1,
    'Redemption activates the account'
);
bpCheck(
    $pdo->query('SELECT password_hash FROM users WHERE id = ' . $userId)->fetchColumn() !== false,
    'The account carries a real password hash after redemption'
);

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
