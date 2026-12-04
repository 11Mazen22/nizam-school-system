<?php

declare(strict_types=1);

/**
 * School-assisted recovery requests (migration 119).
 *
 *   php tests/recovery-requests.php
 *
 * Runs the real service against a disposable, fully migrated MySQL database:
 * submission (with no account-existence disclosure), identity verification,
 * the independence rule, code issuance, redemption, rejection and the public
 * rate limit. Exit codes: 0 passed, 1 failed, 2 blocked (no MySQL available).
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

$database = 'nizam_rr_it_' . bin2hex(random_bytes(4));
$admin->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
register_shutdown_function(static function () use ($admin, $database): void {
    try {
        $admin->exec('DROP DATABASE IF EXISTS `' . $database . '`');
    } catch (Throwable) {
    }
});

// The application's Database singleton reads dataPath()/config/config.php, so
// point it at a temporary config that names only the disposable database.
$dataDir = sys_get_temp_dir() . '/nizam-rr-' . bin2hex(random_bytes(4));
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
use App\Repositories\UserRepository;
use App\Services\AccountActivationService;
use App\Services\MigrationService;
use App\Services\RecoveryRequestService;

$passed = 0;
$failed = 0;

function rrCheck(bool $condition, string $label, string $detail = ''): void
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

echo "School-assisted recovery requests\n" . str_repeat('=', 60) . "\n";

$pdo = Database::connection();
$migration = (new MigrationService())->run($pdo, $root . '/database/migrations');
rrCheck($migration['failure'] === null, 'The full MySQL migration set applies', $migration['failure']['migration'] ?? '');
if ($migration['failure'] !== null) {
    printf("\n%d passed, %d failed\n", $passed, $failed);
    exit(1);
}

$roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'admin'")->fetchColumn();
if ($roleId === 0) {
    $pdo->exec("INSERT INTO roles (code, name_en, name_ar) VALUES ('admin', 'Administrator', 'مدير النظام')");
    $roleId = (int) $pdo->lastInsertId();
}
rrCheck($roleId > 0, 'A role exists for the test accounts');

$hash = password_hash('Nizam-Str0ng!2026', PASSWORD_BCRYPT);
$insertUser = static function (string $username, string $name) use ($pdo, $roleId, $hash): int {
    $stmt = $pdo->prepare(
        'INSERT INTO users (username, password_hash, full_name, role_id, is_active, activated_at)
         VALUES (:username, :hash, :name, :role, 1, :activated)'
    );
    $stmt->execute([
        'username' => $username,
        'hash' => $hash,
        'name' => $name,
        'role' => $roleId,
        'activated' => date('Y-m-d H:i:s'),
    ]);

    return (int) $pdo->lastInsertId();
};

$requesterId = $insertUser('rr_learner', 'Recovery Requester');
$officerId = $insertUser('rr_officer', 'Recovery Officer');
$approverId = $insertUser('rr_approver', 'Recovery Approver');

$service = new RecoveryRequestService();

// ------------------------------------------------------------- submission
$unknown = $service->submit('no-such-account', 'Unknown Person', 'Office window 2', 'Locked out', '10.0.0.1');
rrCheck($unknown['status'] === 'ok', 'An unknown identifier still files a request', (string) $unknown['status']);
rrCheck(
    (bool) preg_match('/^RCV-[0-9A-Z]{6}$/', (string) ($unknown['reference'] ?? '')),
    'The public reference has the documented shape',
    (string) ($unknown['reference'] ?? '')
);
$unknownRow = $pdo->query("SELECT * FROM account_recovery_requests WHERE reference = " . $pdo->quote((string) $unknown['reference']))->fetch();
rrCheck($unknownRow !== false && $unknownRow['user_id'] === null, 'An unknown identifier attaches no account');
rrCheck($unknownRow !== false && $unknownRow['status'] === 'pending', 'A new request starts pending');

$known = $service->submit('rr_learner', 'Recovery Requester', 'Class 10-A', '', '10.0.0.2');
rrCheck($known['status'] === 'ok', 'A known username files a request', (string) $known['status']);
$knownRow = $pdo->query("SELECT * FROM account_recovery_requests WHERE reference = " . $pdo->quote((string) $known['reference']))->fetch();
rrCheck((int) ($knownRow['user_id'] ?? 0) === $requesterId, 'A known username resolves the account');

$repeat = $service->submit('rr_learner', '', '', '', '10.0.0.2');
rrCheck(
    $repeat['status'] === 'ok' && ($repeat['existing'] ?? false) === true && $repeat['reference'] === $known['reference'],
    'A second request from the same account reuses the open one'
);

// ----------------------------------------------------------- verification
$notVerified = $service->approve((int) $knownRow['id'], $approverId);
rrCheck($notVerified['status'] === 'not_verified', 'A pending request cannot be approved before verification', $notVerified['status']);

$unresolved = $service->verify((int) $unknownRow['id'], $officerId, '', 'Saw the student ID');
rrCheck($unresolved['status'] === 'unresolved', 'Verification refuses to guess an account', $unresolved['status']);

$verified = $service->verify((int) $knownRow['id'], $officerId, '', 'Student ID 4471 checked at the office');
rrCheck($verified['status'] === 'ok', 'An officer records identity verification', (string) $verified['status']);

$verifiedRow = $pdo->query('SELECT * FROM account_recovery_requests WHERE id = ' . (int) $knownRow['id'])->fetch();
rrCheck((int) $verifiedRow['verified_by'] === $officerId, 'The verifying officer is recorded');
rrCheck((string) $verifiedRow['verification_note'] !== '', 'The verification note is stored');

// ------------------------------------------------------------ indepedence
$sameOfficer = $service->approve((int) $knownRow['id'], $officerId);
rrCheck(
    $sameOfficer['status'] === 'needs_independent_approver',
    'The officer who verified cannot also approve',
    $sameOfficer['status']
);
$noActor = $service->approve((int) $knownRow['id'], null);
rrCheck($noActor['status'] === 'needs_independent_approver', 'Approval requires an accountable officer');

// ---------------------------------------------------------------- issuance
$approved = $service->approve((int) $knownRow['id'], $approverId);
rrCheck($approved['status'] === 'ok', 'A second officer approves and a code is issued', $approved['status'] ?? '');
rrCheck(
    (bool) preg_match('/^NZR(-[0-9A-Z]{4}){5}$/', (string) ($approved['code'] ?? '')),
    'The issued credential is a recovery-shaped one-time code',
    (string) ($approved['code'] ?? '')
);

$approvedRow = $pdo->query('SELECT * FROM account_recovery_requests WHERE id = ' . (int) $knownRow['id'])->fetch();
rrCheck((string) $approvedRow['status'] === 'approved', 'The request records approval');
rrCheck((int) $approvedRow['approved_by'] === $approverId, 'The approving officer is recorded');
rrCheck($approvedRow['open_slot'] === null, 'An approved request leaves the open slot');

$secretLeak = $pdo->query(
    'SELECT COUNT(*) FROM account_activation_tokens
      WHERE code_digest = ' . $pdo->quote((string) $approved['code']) . '
         OR code_hash = ' . $pdo->quote((string) $approved['code'])
)->fetchColumn();
rrCheck((int) $secretLeak === 0, 'The plaintext code is never stored');

$doubleApprove = $service->approve((int) $knownRow['id'], $approverId);
rrCheck($doubleApprove['status'] === 'not_verified', 'An approved request cannot be approved twice', $doubleApprove['status']);

// --------------------------------------------------------------- redemption
$redeemed = (new AccountActivationService())->redeem(
    (string) $approved['code'],
    'Q7-mango-Train-42',
    'Q7-mango-Train-42',
    '10.0.0.3'
);
rrCheck($redeemed['status'] === 'ok', 'The holder redeems the code and chooses a password', (string) $redeemed['status']);
rrCheck((string) ($redeemed['purpose'] ?? '') === AccountActivationService::PURPOSE_RECOVERY, 'The token carries the recovery purpose');

$afterRedemption = (new \App\Repositories\RecoveryRequestRepository())->find((int) $knownRow['id']);
rrCheck(
    RecoveryRequestService::deriveStatus($afterRedemption) === 'redeemed',
    'The queue derives the completed state from the consumed code'
);

$queue = $service->queue();
$queueStatuses = array_column($queue, 'effective_status', 'reference');
rrCheck(($queueStatuses[(string) $unknown['reference']] ?? '') === 'pending', 'An unresolved request stays in the queue');
rrCheck(!isset($queueStatuses[(string) $known['reference']]) || $queueStatuses[(string) $known['reference']] === 'redeemed', 'A completed request is not queued as pending');

// --------------------------------------------------------------- rejection
$rejectable = $service->submit('rr_learner', '', '', 'Second attempt', '10.0.0.4');
$rejectableRow = $pdo->query('SELECT * FROM account_recovery_requests WHERE reference = ' . $pdo->quote((string) $rejectable['reference']))->fetch();
$noReason = $service->reject((int) $rejectableRow['id'], $officerId, '  ');
rrCheck($noReason['status'] === 'reason_required', 'Rejection requires a recorded reason', $noReason['status']);
$rejected = $service->reject((int) $rejectableRow['id'], $officerId, 'Could not confirm identity');
rrCheck($rejected['status'] === 'ok', 'An officer rejects a request', (string) $rejected['status']);
$rejectedRow = $pdo->query('SELECT * FROM account_recovery_requests WHERE id = ' . (int) $rejectableRow['id'])->fetch();
rrCheck((string) $rejectedRow['status'] === 'rejected', 'The rejection is recorded');
rrCheck((string) $rejectedRow['rejection_reason'] === 'Could not confirm identity', 'The rejection reason is stored');
rrCheck((int) $pdo->query('SELECT COUNT(*) FROM account_activation_tokens WHERE user_id = ' . $requesterId . " AND purpose = 'recovery' AND active_slot = 1")->fetchColumn() === 0, 'Rejection leaves no active recovery code');

// --------------------------------------------------------------- throughput
$throttled = null;
for ($i = 0; $i < RecoveryRequestService::MAX_REQUESTS_PER_WINDOW; $i++) {
    $throttled = $service->submit('unknown-' . $i, '', '', '', '10.9.9.9');
}
$blocked = $service->submit('unknown-final', '', '', '', '10.9.9.9');
rrCheck($blocked['status'] === 'throttled', 'The public form throttles one source address', (string) $blocked['status']);

// ------------------------------------------------------------------- audit
$auditActions = $pdo->query(
    "SELECT action FROM activity_logs WHERE entity_type = 'recovery_requests' ORDER BY id"
)->fetchAll(PDO::FETCH_COLUMN);
foreach (['recovery.request_submitted', 'recovery.request_verified', 'recovery.request_approved', 'recovery.request_rejected'] as $action) {
    rrCheck(in_array($action, $auditActions, true), 'Audit records ' . $action);
}

echo "\n" . str_repeat('=', 60) . "\n";
printf("%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
