<?php

declare(strict_types=1);

/**
 * Member-held recovery codes (migration 120).
 *
 *   php tests/recovery-codes.php
 *
 * Runs the real service against a disposable, fully migrated MySQL database:
 * a ten-code set, uniqueness, hash-only storage, single-use redemption,
 * replay refusal, replacement and account binding.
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

$database = 'nizam_rc_it_' . bin2hex(random_bytes(4));
$admin->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
register_shutdown_function(static function () use ($admin, $database): void {
    try {
        $admin->exec('DROP DATABASE IF EXISTS `' . $database . '`');
    } catch (Throwable) {
    }
});

$dataDir = sys_get_temp_dir() . '/nizam-rc-' . bin2hex(random_bytes(4));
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
use App\Services\MigrationService;
use App\Services\RecoveryCodeService;

$passed = 0;
$failed = 0;

function rcCheck(bool $condition, string $label, string $detail = ''): void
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

echo "Member recovery codes\n" . str_repeat('=', 60) . "\n";

$pdo = Database::connection();
$migration = (new MigrationService())->run($pdo, $root . '/database/migrations');
rcCheck($migration['failure'] === null, 'The full MySQL migration set applies', $migration['failure']['migration'] ?? '');
if ($migration['failure'] !== null) {
    printf("\n%d passed, %d failed\n", $passed, $failed);
    exit(1);
}
rcCheck(
    (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'account_recovery_codes'")->fetchColumn() === 1,
    'Migration 120 creates account_recovery_codes'
);

$roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'student'")->fetchColumn();
if ($roleId === 0) {
    $pdo->exec("INSERT INTO roles (code, name_en, name_ar) VALUES ('student', 'Student', 'طالب')");
    $roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'student'")->fetchColumn();
}

$insert = $pdo->prepare(
    'INSERT INTO users (username, password_hash, full_name, role_id, is_active, activated_at, school_id)
     VALUES (:username, :hash, :name, :role, 1, :at, 1)'
);
$insert->execute([
    'username' => 'rc_member',
    'hash' => password_hash('Nizam-Str0ng!2026', PASSWORD_BCRYPT),
    'name' => 'Recovery Member',
    'role' => $roleId,
    'at' => date('Y-m-d H:i:s'),
]);
$userId = (int) $pdo->lastInsertId();
$insert->execute([
    'username' => 'rc_other',
    'hash' => password_hash('Nizam-Str0ng!2026', PASSWORD_BCRYPT),
    'name' => 'Other Member',
    'role' => $roleId,
    'at' => date('Y-m-d H:i:s'),
]);
$otherId = (int) $pdo->lastInsertId();

$service = new RecoveryCodeService();

$set = $service->issue($userId, $userId);
rcCheck($set['status'] === 'ok', 'A set is issued', (string) $set['status']);
rcCheck(count($set['codes']) === RecoveryCodeService::SET_SIZE, 'The set holds ten codes', (string) count($set['codes']));
rcCheck(count(array_unique($set['codes'])) === 10, 'Every code is different');
rcCheck((bool) preg_match('/^NZC(-[0-9A-Z]{4}){4}$/', $set['codes'][0]), 'The code has the documented shape', $set['codes'][0]);
rcCheck($service->activeCount($userId) === 10, 'Ten codes are usable');

$stored = $pdo->query('SELECT * FROM account_recovery_codes WHERE user_id = ' . $userId . ' LIMIT 1')->fetch();
$digest = is_array($stored) ? (string) $stored['code_digest'] : '';
rcCheck(strlen($digest) === 64 && preg_match('/^[0-9a-f]{64}$/', $digest) === 1, 'Only a lookup digest is stored');
rcCheck(
    $stored !== false && !in_array($set['codes'][0], array_map('strval', $stored), true),
    'The plaintext code is not stored in any column'
);
rcCheck(
    $pdo->query("SHOW COLUMNS FROM account_recovery_codes LIKE 'code_hash'")->fetch() === false,
    'No redundant password hash column is kept'
);

$first = $set['codes'][0];
$used = $service->consume($first, '10.0.0.5');
rcCheck($used['status'] === 'ok' && (int) $used['user_id'] === $userId, 'A code is spent for its own account', (string) $used['status']);
rcCheck($service->activeCount($userId) === 9, 'The count drops to nine');

$replay = $service->consume($first, '10.0.0.5');
rcCheck($replay['status'] === 'invalid', 'The same code cannot be spent twice', (string) $replay['status']);

$garbage = $service->consume('NZC-0000-0000-0000-0000', '10.0.0.5');
rcCheck($garbage['status'] === 'invalid', 'An unknown code is refused', (string) $garbage['status']);

$second = $set['codes'][1];
$replacement = $service->issue($userId, $userId);
rcCheck($replacement['status'] === 'ok' && count($replacement['codes']) === 10, 'A replacement set is issued');
$old = $service->consume($second, '10.0.0.5');
rcCheck($old['status'] === 'invalid', 'Codes from the replaced set no longer work', (string) $old['status']);
rcCheck($service->activeCount($userId) === 10, 'Only the new set is usable');

$newCode = $replacement['codes'][2];
$misuse = $service->consume($newCode, '10.0.0.5');
rcCheck((int) $misuse['user_id'] === $userId, 'The redeemed code resolves only its own account');
rcCheck(
    (int) $pdo->query('SELECT COUNT(*) FROM account_recovery_codes WHERE user_id = ' . $otherId)->fetchColumn() === 0,
    'No code was created for the other account'
);
rcCheck($service->lastIssuedAt($userId) !== null, 'The generation time is recorded');

// Expiry: a saved set is useful for a year, then it stops working without
// being consumed (so the row still shows the honest history of an unused code).
$expiring = $service->issue($userId, $userId);
rcCheck($expiring['status'] === 'ok' && $expiring['expires_at'] !== '', 'Issuing a set returns its expiry time');
rcCheck($service->expiresAt($userId) !== null, 'The usable set reports when it expires');
$pdo->exec(
    "UPDATE account_recovery_codes SET expires_at = '2000-01-01 00:00:00'
      WHERE user_id = {$userId} AND used_at IS NULL AND revoked_at IS NULL"
);
rcCheck($service->activeCount($userId) === 0, 'An expired set is no longer counted as usable');
$expired = $service->consume($expiring['codes'][0], '10.6.6.6');
rcCheck($expired['status'] === 'invalid', 'An expired code is refused', (string) $expired['status']);
rcCheck(
    (int) $pdo->query(
        "SELECT COUNT(*) FROM account_recovery_codes
          WHERE user_id = {$userId} AND used_at IS NULL AND revoked_at IS NULL"
    )->fetchColumn() === RecoveryCodeService::SET_SIZE,
    'Refusing an expired code does not consume it'
);

// Throttling is per IP and counts only guesses against this endpoint.
$fresh = $service->issue($userId, $userId);
$limit = (int) ($pdo->query("SELECT value FROM settings WHERE setting_key = 'security.login_max_attempts'")->fetchColumn() ?: 5);
$limit = max(1, $limit);
$throttleIp = '10.5.5.5';
for ($attempt = 0; $attempt < $limit; $attempt++) {
    $service->consume('NZC-0000-0000-0000-0000', $throttleIp);
}
$throttled = $service->consume($fresh['codes'][0], $throttleIp);
rcCheck($throttled['status'] === 'throttled', 'Repeated guesses throttle the next attempt from that IP', (string) $throttled['status']);
$elsewhere = $service->consume($fresh['codes'][0], '10.5.5.6');
rcCheck($elsewhere['status'] === 'ok', 'The throttle is per IP and leaves the code usable elsewhere', (string) $elsewhere['status']);

// Concurrency: two separate processes race for the same code. The single
// conditional UPDATE must let exactly one win.
$race = $service->issue($userId, $userId);
$raceCode = $race['codes'][0];
$raceScript = $dataDir . '/consume-once.php';
file_put_contents($raceScript, <<<'PHP'
<?php
declare(strict_types=1);
$root = $argv[1];
$code = $argv[2];
$ip = $argv[3];
$barrier = (float) $argv[4];
require $root . '/app/bootstrap.php';
restore_exception_handler();
while (microtime(true) < $barrier) {
    usleep(500);
}
$result = (new App\Services\RecoveryCodeService())->consume($code, $ip);
echo $result['status'];
PHP);
$barrier = microtime(true) + 1.5;
$racers = [];
foreach ([1, 2] as $number) {
    $process = proc_open(
        [PHP_BINARY, $raceScript, $root, $raceCode, '10.7.7.' . $number, (string) $barrier],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $root
    );
    if (is_resource($process)) {
        $racers[] = [$process, $pipes];
    }
}
$results = [];
foreach ($racers as [$process, $pipes]) {
    $output = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $results[] = trim($output);
}
sort($results);
rcCheck($results === ['invalid', 'ok'], 'Exactly one of two simultaneous redemptions wins', implode(', ', $results));
rcCheck($service->activeCount($userId) === RecoveryCodeService::SET_SIZE - 1, 'The race spends the code exactly once');

// A recovery reset must end every other session. The controller relies on
// replacePassword() advancing users.session_epoch; RoleGuardMiddleware refuses
// any session carrying an older epoch.
$epochBefore = (int) $pdo->query("SELECT session_epoch FROM users WHERE id = {$userId}")->fetchColumn();
$epochAfter = (new App\Repositories\UserRepository())->replacePassword(
    $userId,
    password_hash('Nizam-RC-New!2026', PASSWORD_BCRYPT),
    false
);
rcCheck($epochAfter === $epochBefore + 1, 'A recovery password reset advances session_epoch so old sessions are refused');

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
