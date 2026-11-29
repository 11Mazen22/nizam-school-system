<?php

declare(strict_types=1);

/**
 * Readiness check for the standalone Recovery Center.
 *
 *   php setup/verify.php          human-readable
 *   php setup/verify.php --json   machine-readable (exit code still applies)
 *
 * It never changes an account and never prints a password. The audit test runs
 * inside a transaction and is rolled back.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use NizamRecovery\Engine\KeyFormat;
use NizamRecovery\Engine\RecoveryEngine;
use NizamRecovery\Support\Config;
use NizamRecovery\Support\Db;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$json = in_array('--json', $argv, true);
$config = Config::load();
$checks = [];

/** @param callable():array{0:bool,1:string} $test */
function rc_check(array &$checks, string $name, callable $test): void
{
    try {
        [$ok, $detail] = $test();
        $checks[] = ['name' => $name, 'ok' => (bool) $ok, 'detail' => (string) $detail];
    } catch (Throwable $error) {
        $checks[] = ['name' => $name, 'ok' => false, 'detail' => $error->getMessage()];
    }
}

rc_check($checks, 'PHP version', static function (): array {
    return [PHP_VERSION_ID >= 80100, PHP_VERSION];
});

foreach (['pdo', 'openssl', 'mbstring'] as $extension) {
    rc_check($checks, 'Extension ' . $extension, static function () use ($extension): array {
        return [extension_loaded($extension), extension_loaded($extension) ? 'loaded' : 'missing'];
    });
}

rc_check($checks, 'Configuration file', static function () use ($config): array {
    if (!$config->isConfigured()) {
        return [false, 'config/config.php is missing or incomplete'];
    }
    $path = RC_ROOT . '/config/config.php';
    $perms = @fileperms($path);
    $detail = 'restricted database user: ' . $config->string('db.username');
    if (DIRECTORY_SEPARATOR === '/' && $perms !== false && (($perms & 0o077) !== 0)) {
        $detail .= ' (file permissions are wider than 0600)';
    }
    return [true, $detail];
});

$pdo = null;
rc_check($checks, 'Database connection', static function () use ($config, &$pdo): array {
    $pdo = Db::connect($config);
    $pdo->query('SELECT 1')->fetchColumn();
    return [true, $config->string('db.host') . ':' . $config->string('db.port') . '/' . $config->string('db.database')];
});

if ($pdo instanceof PDO) {
    rc_check($checks, 'Recovery schema', static function () use ($pdo, $config): array {
        $engine = new RecoveryEngine($pdo, $config);
        return [$engine->schemaReady(), $engine->schemaReady() ? 'tables and columns present' : 'run setup/install.php'];
    });

    rc_check($checks, 'Recoverable administrator accounts', static function () use ($pdo, $config): array {
        $engine = new RecoveryEngine($pdo, $config);
        $accounts = $engine->listRecoverableAccounts();
        return [$accounts !== [], count($accounts) . ' account(s) in roles: ' . implode(', ', $engine->allowedRoles())];
    });

    rc_check($checks, 'Audit trail writable', static function () use ($pdo): array {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO recovery_events
                    (event_type, user_id, key_prefix, success, ip_hash, reference, tool_version, created_at)
                 VALUES (:type, NULL, NULL, :ok, NULL, :ref, :version, :at)'
            );
            $stmt->execute([
                'type' => 'verify.self_check',
                'ok' => 1,
                'ref' => bin2hex(random_bytes(16)),
                'version' => RC_VERSION,
                'at' => Db::timestamp($pdo, time()),
            ]);
            $pdo->rollBack();
            return [true, 'insert + rollback succeeded'];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    });

    rc_check($checks, 'Least privilege: unrelated user columns', static function () use ($pdo, $config): array {
        if (in_array(strtolower($config->string('db.username')), ['root', 'postgres', 'admin'], true)) {
            return [false, 'the configured account is not the restricted recovery account'];
        }
        $driver = Db::driver($pdo);
        $hasColumn = static function (string $column) use ($pdo, $driver, $config): bool {
            if ($driver === 'pgsql') {
                $stmt = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = :schema AND table_name = :table AND column_name = :column');
                $stmt->execute(['schema' => 'public', 'table' => 'users', 'column' => $column]);
            } else {
                $stmt = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = :schema AND TABLE_NAME = :table AND COLUMN_NAME = :column');
                $stmt->execute(['schema' => $config->string('db.database'), 'table' => 'users', 'column' => $column]);
            }
            return $stmt->fetchColumn() !== false;
        };

        $proved = 0;
        $notes = [];

        if ($hasColumn('username')) {
            try {
                $pdo->exec('UPDATE users SET username = username WHERE 1 = 0');
                $notes[] = 'UPDATE username was allowed (too broad)';
            } catch (Throwable) {
                $proved++;
                $notes[] = 'UPDATE username denied';
            }
        }

        if ($hasColumn('mfa_secret')) {
            try {
                $pdo->query('SELECT mfa_secret FROM users LIMIT 1')->fetchColumn();
                $notes[] = 'SELECT mfa_secret was allowed (too broad)';
            } catch (Throwable) {
                $proved++;
                $notes[] = 'SELECT mfa_secret denied';
            }
        }

        return [$proved > 0 && !str_contains(implode(' ', $notes), 'too broad'), implode('; ', $notes)];
    });

    rc_check($checks, 'Card format round-trip', static function (): array {
        $key = KeyFormat::generate();
        $normalized = KeyFormat::normalize($key);
        $ok = KeyFormat::isWellFormed($normalized);
        $broken = substr($normalized, 0, -1) . (substr($normalized, -1) === '0' ? '1' : '0');
        return [$ok && !KeyFormat::isWellFormed($broken), 'generate, normalize, checksum'];
    });

    rc_check($checks, 'Password hashing compatibility', static function (): array {
        $hash = password_hash('SelfCheck-Phrase-2026', PASSWORD_DEFAULT);
        return [password_verify('SelfCheck-Phrase-2026', $hash), 'password_hash/password_verify'];
    });
}

$failed = array_values(array_filter($checks, static fn (array $check): bool => !$check['ok']));

if ($json) {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'ok' => $failed === [],
        'version' => RC_VERSION,
        'checks' => $checks,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    echo PHP_EOL;
    exit($failed === [] ? 0 : 1);
}

echo 'Nizam Admin Recovery Center ' . RC_VERSION . ' -- readiness check' . PHP_EOL;
echo str_repeat('=', 60) . PHP_EOL;
foreach ($checks as $check) {
    printf("[%s] %-42s %s\n", $check['ok'] ? 'PASS' : 'FAIL', $check['name'], $check['detail']);
}
echo str_repeat('-', 60) . PHP_EOL;
if ($failed === []) {
    echo 'The Recovery Center is ready.' . PHP_EOL;
    echo 'Issue the first card with: php bin/provision.php issue <username>' . PHP_EOL;
    exit(0);
}

echo count($failed) . ' check(s) failed. Fix them before using the center.' . PHP_EOL;
exit(1);
