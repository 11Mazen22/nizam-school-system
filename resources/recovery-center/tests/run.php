<?php

declare(strict_types=1);

/**
 * Nizam Admin Recovery Center -- standalone contract tests.
 *
 *   php tests/run.php
 *
 * The suite is self-contained: it creates a disposable database, installs the
 * same schema file a school would install, and exercises the engine through
 * its public API. It never reads the school's own database, and it always
 * drops the database it created.
 *
 * Database credentials, in order of precedence:
 *   RC_TEST_DB_HOST / RC_TEST_DB_PORT / RC_TEST_DB_USER / RC_TEST_DB_PASSWORD
 *   the main application's config/config.php, when this kit sits inside the
 *   project tree (tests only -- the tool itself never reads that file)
 *   127.0.0.1:3306, user root, empty password
 *
 * Exit codes: 0 all checks passed, 1 a check failed, 2 blocked (no database).
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use NizamRecovery\Engine\KeyFormat;
use NizamRecovery\Engine\PasswordPolicy;
use NizamRecovery\Engine\RecoveryEngine;
use NizamRecovery\Support\Config;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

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

function rcSection(string $title): void
{
    echo "\n" . $title . "\n" . str_repeat('-', max(20, strlen($title))) . "\n";
}

/** @return array{host:string,port:int,user:string,password:string} */
function rcDbTarget(): array
{
    $host = (string) (getenv('RC_TEST_DB_HOST') ?: '');
    $port = (int) (getenv('RC_TEST_DB_PORT') ?: 0);
    $user = (string) (getenv('RC_TEST_DB_USER') ?: '');
    $password = getenv('RC_TEST_DB_PASSWORD');

    if ($host === '' || $port === 0 || $user === '') {
        $appConfig = dirname(__DIR__, 3) . '/config/config.php';
        if (is_file($appConfig)) {
            $config = require $appConfig;
            if (is_array($config) && ($config['driver'] ?? 'mysql') !== 'pgsql') {
                $host = $host ?: (string) ($config['host'] ?? '127.0.0.1');
                $port = $port ?: (int) ($config['port'] ?? 3306);
                $user = $user ?: (string) ($config['username'] ?? 'root');
                if (!is_string($password)) {
                    $password = (string) ($config['password'] ?? '');
                }
            }
        }
    }

    return [
        'host' => $host !== '' ? $host : '127.0.0.1',
        'port' => $port !== 0 ? $port : 3306,
        'user' => $user !== '' ? $user : 'root',
        'password' => is_string($password) ? $password : '',
    ];
}

$target = rcDbTarget();
$dbName = 'nizam_rc_test_' . bin2hex(random_bytes(4));

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_TIMEOUT => 5,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'",
];

try {
    $admin = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $target['host'], $target['port']),
        $target['user'],
        $target['password'],
        $options
    );
} catch (Throwable $error) {
    fwrite(STDERR, "BLOCKED: cannot reach MySQL at {$target['host']}:{$target['port']} -- {$error->getMessage()}\n");
    fwrite(STDERR, "Set RC_TEST_DB_HOST / RC_TEST_DB_PORT / RC_TEST_DB_USER / RC_TEST_DB_PASSWORD.\n");
    exit(2);
}

$admin->exec(
    'CREATE DATABASE `' . $dbName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
);

$cleanup = static function () use ($admin, $dbName): void {
    try {
        $admin->exec('DROP DATABASE IF EXISTS `' . $dbName . '`');
    } catch (Throwable) {
        // Best effort: the name is unique to this run.
    }
};
register_shutdown_function($cleanup);

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $target['host'], $target['port'], $dbName),
    $target['user'],
    $target['password'],
    $options
);

echo 'Nizam Admin Recovery Center ' . RC_VERSION . " -- contract tests\n";
echo str_repeat('=', 66) . "\n";
echo "Disposable database: {$dbName} on {$target['host']}:{$target['port']}\n";

// ---------------------------------------------------------------------------
// Fixture: the same minimal account shape the tool documents, then the real
// schema file the school installs. This proves the shipped SQL is complete.
// ---------------------------------------------------------------------------
$pdo->exec(
    'CREATE TABLE roles (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        code VARCHAR(40) NOT NULL,
        name VARCHAR(120) NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_roles_code (code)
     ) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
);

$pdo->exec(
    'CREATE TABLE users (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        username VARCHAR(60) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        full_name VARCHAR(160) NOT NULL,
        role_id INT UNSIGNED NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        failed_attempts INT UNSIGNED NOT NULL DEFAULT 0,
        locked_until DATETIME NULL,
        session_epoch INT UNSIGNED NOT NULL DEFAULT 0,
        must_change_password TINYINT(1) NOT NULL DEFAULT 0,
        PRIMARY KEY (id),
        UNIQUE KEY uq_users_username (username),
        KEY idx_users_role (role_id),
        CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id)
     ) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
);

$schemaSql = (string) file_get_contents(RC_ROOT . '/setup/install-recovery-schema.sql');
foreach (explode(';', $schemaSql) as $statement) {
    $statement = trim((string) preg_replace('/^\s*--.*$/m', '', $statement));
    if ($statement === '') {
        continue;
    }
    $pdo->exec($statement);
}

$roles = [
    'admin' => 'Administrator',
    'owner' => 'System owner',
    'principal' => 'Principal',
    'director' => 'Director',
    'teacher' => 'Teacher',
    'staff' => 'Staff',
];
$roleIds = [];
$insertRole = $pdo->prepare('INSERT INTO roles (code, name) VALUES (:code, :name)');
foreach ($roles as $code => $name) {
    $insertRole->execute(['code' => $code, 'name' => $name]);
    $roleIds[$code] = (int) $pdo->lastInsertId();
}

$oldPasswords = [
    'manager1' => 'OldPassword!2025',
    'manager2' => 'SecondOld-Pass-2025',
    'principal1' => 'Principal-Old-2025',
];
$insertUser = $pdo->prepare(
    'INSERT INTO users (username, password_hash, full_name, role_id, is_active, must_change_password)
     VALUES (:username, :hash, :full_name, :role, :active, 1)'
);
$insertUser->execute([
    'username' => 'manager1',
    'hash' => password_hash($oldPasswords['manager1'], PASSWORD_DEFAULT),
    'full_name' => 'Mona Manager',
    'role' => $roleIds['admin'],
    'active' => 1,
]);
$insertUser->execute([
    'username' => 'manager2',
    'hash' => password_hash($oldPasswords['manager2'], PASSWORD_DEFAULT),
    'full_name' => 'Hassan Owner',
    'role' => $roleIds['owner'],
    'active' => 1,
]);
$insertUser->execute([
    'username' => 'teacher1',
    'hash' => password_hash('Teacher-Old-2025', PASSWORD_DEFAULT),
    'full_name' => 'Tarek Teacher',
    'role' => $roleIds['teacher'],
    'active' => 1,
]);
$insertUser->execute([
    'username' => 'disabled1',
    'hash' => password_hash('Disabled-Old-2025', PASSWORD_DEFAULT),
    'full_name' => 'Dina Disabled',
    'role' => $roleIds['admin'],
    'active' => 0,
]);
$insertUser->execute([
    'username' => 'principal1',
    'hash' => password_hash($oldPasswords['principal1'], PASSWORD_DEFAULT),
    'full_name' => 'Pola Principal',
    'role' => $roleIds['principal'],
    'active' => 1,
]);
$userId = static function (string $username) use ($pdo): int {
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = :username');
    $stmt->execute(['username' => $username]);
    return (int) $stmt->fetchColumn();
};

$config = Config::fromArray([
    'db' => [
        'driver' => 'mysql',
        'host' => $target['host'],
        'port' => $target['port'],
        'database' => $dbName,
        'username' => $target['user'],
        'password' => $target['password'],
    ],
    'security' => [
        'allowed_roles' => ['admin', 'owner', 'principal', 'director'],
        'max_attempts' => 5,
        'window_minutes' => 15,
        'pepper' => 'contract-test-pepper',
    ],
    'tool_version' => RC_VERSION,
]);

$engine = new RecoveryEngine($pdo, $config);

/** Insert a card directly, bypassing the role gate, to test the gate itself. */
$insertCard = static function (int $user, string $key, ?string $expiresAt = null) use ($pdo): void {
    $normalized = KeyFormat::normalize($key);
    $stmt = $pdo->prepare(
        'INSERT INTO user_recovery_keys
            (user_id, key_prefix, key_digest, key_hash, active_slot, expires_at, delivered_at)
         VALUES (:user, :prefix, :digest, :hash, 1, :expires, NULL)'
    );
    $stmt->execute([
        'user' => $user,
        'prefix' => KeyFormat::prefix($normalized),
        'digest' => hash('sha256', $normalized),
        'hash' => password_hash($normalized, PASSWORD_DEFAULT),
        'expires' => $expiresAt,
    ]);
};

/** @return array<string,mixed>|null */
$userRow = static function (string $username) use ($pdo): ?array {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = :username');
    $stmt->execute(['username' => $username]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
};

/** Assert a plaintext value appears in no recovery table cell. */
$plaintextLeak = static function (string $secret) use ($pdo): array {
    $leaks = [];
    foreach (['user_recovery_keys', 'recovery_events', 'recovery_attempts'] as $table) {
        $columns = $pdo->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll();
        foreach ($columns as $column) {
            $type = strtolower((string) $column['Type']);
            if (!str_contains($type, 'char') && !str_contains($type, 'text')) {
                continue;
            }
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM `' . $table . '` WHERE `' . $column['Field'] . '` = :secret'
            );
            $stmt->execute(['secret' => $secret]);
            if ((int) $stmt->fetchColumn() > 0) {
                $leaks[] = $table . '.' . $column['Field'];
            }
        }
    }
    return $leaks;
};

// ---------------------------------------------------------------------------
rcSection('Schema and format');

rcCheck($engine->schemaReady(), 'The shipped setup SQL installs a complete, readable schema');
rcCheck(
    $engine->allowedRoles() === ['admin', 'owner', 'principal', 'director'],
    'Only the configured administrator roles are recoverable'
);

$keys = [];
for ($i = 0; $i < 200; $i++) {
    $keys[] = KeyFormat::generate();
}
rcCheck(count(array_unique($keys)) === 200, '200 generated cards are unique');
rcCheck(
    (bool) preg_match('/^NZM(-[0-9A-Z]{4}){7}-[0-9A-Z]$/', $keys[0]),
    'Card shape is NZM-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-C',
    $keys[0]
);
rcCheck(KeyFormat::PAYLOAD_LENGTH === 28, 'Payload is 28 characters (140 bits)');
$wellFormed = true;
foreach ($keys as $key) {
    $wellFormed = $wellFormed && KeyFormat::isWellFormed(KeyFormat::normalize($key));
}
rcCheck($wellFormed, 'Every generated card passes its checksum');

$sample = $keys[0];
$normalizedSample = KeyFormat::normalize($sample);
rcCheck(
    KeyFormat::normalize(strtolower(str_replace('-', ' ', $sample))) === $normalizedSample,
    'Lowercase, spaced and dash-free input normalise identically'
);
rcCheck(
    KeyFormat::normalize(strtr($sample, ['0' => 'O', '1' => 'I', 'V' => 'U'])) === $normalizedSample,
    'Look-alike letters O/I/U are forgiven'
);
$broken = substr($normalizedSample, 0, -1)
    . (substr($normalizedSample, -1) === '0' ? '1' : '0');
rcCheck(!KeyFormat::isWellFormed($broken), 'A single wrong checksum character is rejected');
rcCheck(!KeyFormat::isWellFormed(substr($normalizedSample, 0, -1)), 'A short card is rejected');
rcCheck(!KeyFormat::isWellFormed($normalizedSample . '0'), 'An over-long card is rejected');

// ---------------------------------------------------------------------------
rcSection('Issuing cards');

$managerId = $userId('manager1');
$issued = $engine->issue($managerId);
rcCheck($issued['status'] === RecoveryEngine::OK, 'A card is issued to an administrator');
$firstKey = (string) ($issued['key'] ?? '');
rcCheck(KeyFormat::isWellFormed(KeyFormat::normalize($firstKey)), 'The issued card is well formed');
rcCheck(
    ($issued['key_prefix'] ?? '') === KeyFormat::prefix(KeyFormat::normalize($firstKey)),
    'The stored prefix matches the printed card'
);

$status = $engine->status($managerId);
rcCheck($status !== null && $status['delivered_at'] === null, 'A new card starts undelivered');
$pending = $engine->undelivered(-1);
rcCheck(
    array_filter($pending, static fn (array $row): bool => $row['user_id'] === $managerId) !== [],
    'The undelivered list names the new card'
);
$engine->markDelivered($managerId);
rcCheck(
    array_filter($engine->undelivered(0), static fn (array $row): bool => $row['user_id'] === $managerId) === [],
    'Confirming delivery removes it from the undelivered list'
);

rcCheck(
    $engine->issue($userId('teacher1'))['status'] === RecoveryEngine::NOT_ELIGIBLE,
    'A card is refused for a role outside the administrator set'
);
rcCheck(
    $engine->issue($userId('disabled1'))['status'] === RecoveryEngine::INACTIVE,
    'A card is refused for a disabled account'
);

$second = $engine->issue($managerId);
$secondKey = (string) ($second['key'] ?? '');
rcCheck($second['status'] === RecoveryEngine::OK && $secondKey !== $firstKey, 'Reissuing mints a different card');
rcCheck(
    $engine->verify($firstKey, '10.1.0.1')['status'] === RecoveryEngine::INVALID,
    'Reissuing revokes the previous card in the same transaction'
);

// ---------------------------------------------------------------------------
rcSection('Verifying a card');

$verified = $engine->verify($secondKey, '10.1.0.2');
rcCheck(
    $verified['status'] === RecoveryEngine::OK && $verified['username'] === 'manager1',
    'A valid card resolves to its own account'
);
rcCheck(
    $engine->verify(strtolower(str_replace('-', ' ', $secondKey)), '10.1.0.2')['status'] === RecoveryEngine::OK,
    'The same card works when typed with lowercase and spaces'
);
$forged = KeyFormat::generate();
rcCheck(
    $engine->verify($forged, '10.1.0.2')['status'] === RecoveryEngine::INVALID,
    'A well-formed card that was never issued is rejected'
);
rcCheck(
    $engine->verify('not-a-card', '10.1.0.2')['status'] === RecoveryEngine::INVALID,
    'Malformed input is rejected before touching the database'
);
$engine->verify($secondKey, '10.1.0.2');
rcCheck(
    (int) $engine->status($managerId)['use_count'] === 0,
    'Verifying (the username lookup path) does not consume the card'
);

// ---------------------------------------------------------------------------
rcSection('Password policy inside the reset');

$tooShort = $engine->reset($secondKey, 'short', 'short', '10.2.0.1');
rcCheck(
    $tooShort['status'] === 'policy' && $tooShort['error'] === PasswordPolicy::ERR_TOO_SHORT,
    'A short password is refused with the too-short code'
);
$mismatch = $engine->reset($secondKey, 'Green-Harbor-2026', 'Green-Harbor-2027', '10.2.0.2');
rcCheck(
    $mismatch['status'] === 'policy' && $mismatch['error'] === PasswordPolicy::ERR_MISMATCH,
    'A mismatched confirmation is refused'
);
$common = $engine->reset($secondKey, 'password1234', 'password1234', '10.2.0.3');
rcCheck(
    $common['status'] === 'policy' && $common['error'] === PasswordPolicy::ERR_COMMON,
    'A common password is refused'
);
$identity = $engine->reset($secondKey, 'Manager1-Long-2026', 'Manager1-Long-2026', '10.2.0.4');
rcCheck(
    $identity['status'] === 'policy' && $identity['error'] === PasswordPolicy::ERR_IDENTITY,
    'A password containing the username is refused'
);
$reused = $engine->reset($secondKey, $oldPasswords['manager1'], $oldPasswords['manager1'], '10.2.0.5');
rcCheck(
    $reused['status'] === 'policy' && $reused['error'] === PasswordPolicy::ERR_REUSED,
    'Reusing the current password is refused'
);
rcCheck(
    $engine->verify($secondKey, '10.2.0.6')['status'] === RecoveryEngine::OK,
    'A refused password leaves the card active (the policy branch rolled back)'
);
$before = $userRow('manager1');
rcCheck(
    password_verify($oldPasswords['manager1'], (string) $before['password_hash']),
    'A refused password leaves the account password unchanged'
);

// ---------------------------------------------------------------------------
rcSection('The atomic reset');

$newPassword = 'Green-Harbor-2026';
$reset = $engine->reset($secondKey, $newPassword, $newPassword, '10.3.0.1');
rcCheck($reset['status'] === RecoveryEngine::OK, 'The reset succeeds');
$after = $userRow('manager1');
rcCheck(
    password_verify($newPassword, (string) $after['password_hash']),
    'The stored hash verifies with the new password (the real login call)'
);
rcCheck(
    !password_verify($oldPasswords['manager1'], (string) $after['password_hash']),
    'The old password no longer verifies'
);
rcCheck((int) $after['failed_attempts'] === 0, 'The failed-login counter is cleared');
rcCheck($after['locked_until'] === null, 'A lockout is cleared');
rcCheck((int) $after['must_change_password'] === 0, 'The forced-change flag is cleared');
rcCheck((int) $after['session_epoch'] === 1, 'Every existing session is invalidated (epoch +1)');

$consumed = $pdo->prepare(
    'SELECT active_slot, revoked_at, last_used_at, use_count, key_digest
     FROM user_recovery_keys WHERE key_digest = :digest'
);
$consumed->execute(['digest' => hash('sha256', KeyFormat::normalize($secondKey))]);
$consumedRow = $consumed->fetch();
rcCheck($consumedRow !== false && $consumedRow['active_slot'] === null, 'The used card is no longer active');
rcCheck($consumedRow !== false && $consumedRow['revoked_at'] !== null, 'The used card is marked revoked');
rcCheck($consumedRow !== false && (int) $consumedRow['use_count'] === 1, 'The used card records one use');

$active = $pdo->prepare(
    'SELECT key_digest, key_prefix FROM user_recovery_keys WHERE user_id = :user AND active_slot = 1'
);
$active->execute(['user' => $managerId]);
$activeRows = $active->fetchAll();
rcCheck(count($activeRows) === 1, 'Exactly one replacement card is active');
$replacementKey = (string) ($reset['new_key'] ?? '');
rcCheck(
    $replacementKey !== '' && KeyFormat::isWellFormed(KeyFormat::normalize($replacementKey)),
    'The replacement card is well formed'
);
rcCheck(
    $replacementKey !== $secondKey
        && hash('sha256', KeyFormat::normalize($replacementKey)) !== (string) ($consumedRow['key_digest'] ?? ''),
    'The replacement is a different credential'
);
rcCheck(
    $engine->verify($replacementKey, '10.3.0.2')['status'] === RecoveryEngine::OK,
    'The replacement card works'
);

rcCheck($plaintextLeak($secondKey) === [], 'The used card is stored nowhere in plaintext');
rcCheck(
    $plaintextLeak(KeyFormat::normalize($replacementKey)) === [],
    'The replacement card is stored nowhere in plaintext'
);
rcCheck(
    $plaintextLeak($newPassword) === [],
    'The new password is stored nowhere in plaintext'
);

$audit = $pdo->query(
    "SELECT event_type, reference, ip_hash FROM recovery_events ORDER BY id"
)->fetchAll();
$eventTypes = array_column($audit, 'event_type');
rcCheck(in_array('center.card_verified', $eventTypes, true), 'The audit trail records the verification');
rcCheck(in_array('center.reset_ok', $eventTypes, true), 'The audit trail records the successful reset');
$badReference = array_filter($audit, static fn (array $row): bool => strlen((string) $row['reference']) !== 32);
rcCheck($badReference === [], 'Every audit row carries a 32-character request reference');
$rawIp = $pdo->query(
    "SELECT COUNT(*) FROM recovery_events WHERE ip_hash = '10.3.0.1' OR ip_hash LIKE '%10.3.0.1%'"
)->fetchColumn();
rcCheck((int) $rawIp === 0, 'The audit trail stores a keyed hash, never the raw address');

// ---------------------------------------------------------------------------
rcSection('Replay and races');

rcCheck(
    $engine->verify($secondKey, '10.4.0.1')['status'] === RecoveryEngine::INVALID,
    'Replaying the consumed card is rejected'
);
$replay = $engine->reset($secondKey, 'Replay-Attempt-2026', 'Replay-Attempt-2026', '10.4.0.2');
rcCheck($replay['status'] === RecoveryEngine::INVALID, 'Replaying the consumed card cannot reset again');
rcCheck(
    password_verify($newPassword, (string) $userRow('manager1')['password_hash']),
    'The replay did not change the password set by the legitimate reset'
);

// Two browser windows verify the same card, then both try to reset.
$ownerId = $userId('manager2');
$raceKey = (string) $engine->issue($ownerId)['key'];
$engine->verify($raceKey, '10.5.0.1');
$engine->verify($raceKey, '10.5.0.2');
$winner = $engine->reset($raceKey, 'Winner-Password-2026', 'Winner-Password-2026', '10.5.0.3');
$loser = $engine->reset($raceKey, 'Loser-Password-2026', 'Loser-Password-2026', '10.5.0.4');
rcCheck($winner['status'] === RecoveryEngine::OK, 'The first of two racing resets wins');
rcCheck($loser['status'] === RecoveryEngine::INVALID, 'The second racing reset is refused');
rcCheck(
    password_verify('Winner-Password-2026', (string) $userRow('manager2')['password_hash'])
        && !password_verify('Loser-Password-2026', (string) $userRow('manager2')['password_hash']),
    'Only the winning password is in effect'
);
$ownerActive = $pdo->prepare('SELECT COUNT(*) FROM user_recovery_keys WHERE user_id = :user AND active_slot = 1');
$ownerActive->execute(['user' => $ownerId]);
rcCheck((int) $ownerActive->fetchColumn() === 1, 'The race minted exactly one replacement card');

// A lock on the account row makes the reset fail closed, not half-applied.
$lockUser = $userId('principal1');
$lockKey = (string) $engine->issue($lockUser)['key'];
$lockHashBefore = (string) $userRow('principal1')['password_hash'];
$other = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $target['host'], $target['port'], $dbName),
    $target['user'],
    $target['password'],
    $options
);
$other->beginTransaction();
$other->query('SELECT id FROM users WHERE id = ' . $lockUser . ' FOR UPDATE')->fetchAll();
$pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
$blocked = $engine->reset($lockKey, 'Locked-Out-Password-26', 'Locked-Out-Password-26', '10.6.0.1');
$other->rollBack();
$pdo->exec('SET SESSION innodb_lock_wait_timeout = 50');
rcCheck($blocked['status'] === RecoveryEngine::STORAGE_ERROR, 'A lock timeout is reported as a storage error');
rcCheck(
    (string) $userRow('principal1')['password_hash'] === $lockHashBefore,
    'The lock timeout left the password unchanged'
);
rcCheck(
    $engine->verify($lockKey, '10.6.0.2')['status'] === RecoveryEngine::OK,
    'The lock timeout left the card active (the transaction rolled back)'
);
$engine->revoke($lockUser);

// ---------------------------------------------------------------------------
rcSection('Role, state and expiry gates');

$teacherId = $userId('teacher1');
$teacherKey = KeyFormat::generate();
$insertCard($teacherId, $teacherKey);
$teacherVerify = $engine->verify($teacherKey, '10.7.0.1');
rcCheck(
    $teacherVerify['status'] === RecoveryEngine::NOT_ELIGIBLE,
    'A valid card for a non-administrator role is refused'
);
$teacherHash = (string) $userRow('teacher1')['password_hash'];
$teacherReset = $engine->reset($teacherKey, 'Teacher-New-Pass-26', 'Teacher-New-Pass-26', '10.7.0.2');
rcCheck($teacherReset['status'] !== RecoveryEngine::OK, 'A non-administrator card cannot reset a password');
rcCheck((string) $userRow('teacher1')['password_hash'] === $teacherHash, 'The refused role reset changed nothing');

$disabledId = $userId('disabled1');
$disabledKey = KeyFormat::generate();
$insertCard($disabledId, $disabledKey);
rcCheck(
    $engine->verify($disabledKey, '10.7.0.3')['status'] === RecoveryEngine::INACTIVE,
    'A valid card for a disabled account reports the account is inactive'
);

$principalId = $userId('principal1');
$expiredKey = KeyFormat::generate();
$insertCard($principalId, $expiredKey, date('Y-m-d H:i:s', time() - 3600));
rcCheck(
    $engine->verify($expiredKey, '10.7.0.4')['status'] === RecoveryEngine::INVALID,
    'An expired card is rejected'
);

$revokeKey = (string) $engine->issue($principalId)['key'];
rcCheck($engine->revoke($principalId), 'An active card can be revoked');
rcCheck(!$engine->revoke($principalId), 'Revoking again reports there was nothing to revoke');
rcCheck(
    $engine->verify($revokeKey, '10.7.0.5')['status'] === RecoveryEngine::INVALID,
    'A revoked card is rejected'
);
rcCheck($engine->status($principalId) === null, 'A revoked account has no active card');

// ---------------------------------------------------------------------------
rcSection('Throttling');

$throttleIp = '10.8.0.1';
$answers = [];
for ($i = 0; $i < 5; $i++) {
    $answers[] = $engine->verify(KeyFormat::generate(), $throttleIp)['status'];
}
rcCheck(
    $answers === array_fill(0, 5, RecoveryEngine::INVALID),
    'The first five wrong cards are answered as invalid'
);
$sixth = $engine->verify(KeyFormat::generate(), $throttleIp);
rcCheck($sixth['status'] === RecoveryEngine::THROTTLED, 'The sixth attempt is throttled');
rcCheck(
    isset($sixth['retry_after']) && $sixth['retry_after'] > 0 && $sixth['retry_after'] <= 900,
    'The cooldown is a positive number of seconds inside the window'
);
$knownGood = (string) $engine->issue($userId('manager1'))['key'];
rcCheck(
    $engine->verify($knownGood, $throttleIp)['status'] === RecoveryEngine::THROTTLED,
    'Even a correct card is refused during the cooldown'
);
rcCheck(
    $engine->verify($knownGood, '10.8.0.2')['status'] === RecoveryEngine::OK,
    'A different address has its own budget'
);

$throttleRows = $pdo->prepare('SELECT ip_hash FROM recovery_attempts WHERE succeeded = 0');
$throttleRows->execute();
$hashes = array_column($throttleRows->fetchAll(), 'ip_hash');
rcCheck(
    $hashes !== [] && !in_array($throttleIp, $hashes, true) && !in_array(hash('sha256', $throttleIp), $hashes, true),
    'Attempt rows are keyed hashes, not the raw address'
);
$hashMatches = array_filter(
    $hashes,
    static fn (string $hash): bool => hash_equals(
        hash_hmac('sha256', $throttleIp, 'contract-test-pepper'),
        $hash
    )
);
rcCheck($hashMatches !== [], 'The throttle hash uses the configured pepper');

// ---------------------------------------------------------------------------
rcSection('Storage and privilege hygiene');

$schemaText = (string) file_get_contents(RC_ROOT . '/setup/install-recovery-schema.sql');
rcCheck(
    preg_match('/\bDROP\s+TABLE\b|\bTRUNCATE\b|\bDELETE\s+FROM\s+users\b/i', $schemaText) !== 1,
    'The schema installer never drops, truncates or deletes account rows'
);

$grants = (string) file_get_contents(RC_ROOT . '/setup/grants-mysql.sql');
$grantSqlOnly = (string) preg_replace('/^\s*--.*$/m', '', $grants);
rcCheck(
    stripos($grantSqlOnly, 'ALL PRIVILEGES') === false && preg_match('/GRANT\s+ALL\b/i', $grantSqlOnly) !== 1,
    'The documented grants never use ALL PRIVILEGES'
);
rcCheck(
    preg_match("/GRANT\s+SELECT\s*\(\s*id,\s*username,\s*password_hash/i", $grantSqlOnly) === 1,
    'The recovery account is granted only named user columns'
);
rcCheck(
    preg_match("/GRANT\s+SELECT,\s*INSERT\s+ON\s+`%DATABASE%`\.`recovery_events`/", $grantSqlOnly) === 1
        && preg_match("/GRANT\s+[^;]*DELETE[^;]*recovery_events/", $grantSqlOnly) !== 1,
    'The audit trail is append-only for the tool'
);

$bootstrap = (string) file_get_contents(RC_APP . '/bootstrap.php');
rcCheck(
    str_contains($bootstrap, 'hostIsLoopback'),
    'The runtime refuses a request whose Host is not a loopback name'
);
$http = (string) file_get_contents(RC_APP . '/Support/Http.php');
rcCheck(
    str_contains($http, "script-src 'self'") && str_contains($http, "default-src 'none'"),
    'Responses carry a restrictive Content-Security-Policy'
);

// ---------------------------------------------------------------------------
echo "\n" . str_repeat('=', 66) . "\n";
printf("%d passed, %d failed\n", $passed, $failed);
if ($failed === 0) {
    echo "Recovery Center contract: PASS\n";
    exit(0);
}
echo "Recovery Center contract: FAIL\n";
exit(1);
