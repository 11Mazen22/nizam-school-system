<?php

declare(strict_types=1);

/**
 * Standalone Recovery Center -- repository contract.
 *
 *   php tests/recovery-center.php
 *
 * Three groups of checks:
 *   1. the packaged tool is complete and cannot bind beyond this computer;
 *   2. the standalone key and password rules behave exactly like the
 *      application's own services, so a card or password works on both sides;
 *   3. the engine works against the real, fully migrated schema (a disposable
 *      database), not only against the kit's own setup file.
 *
 * Exit codes: 0 passed, 1 failed, 2 blocked (no MySQL available).
 */

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/resources/recovery-center/app/bootstrap.php';

use App\Services\MigrationService;
use App\Services\PasswordPolicyService;
use App\Services\RecoveryKeyService;
use NizamRecovery\Engine\KeyFormat;
use NizamRecovery\Engine\PasswordPolicy;
use NizamRecovery\Engine\RecoveryEngine;
use NizamRecovery\Support\Config;

$root = dirname(__DIR__);
$kit = $root . '/resources/recovery-center';

$passed = 0;
$failed = 0;

function centerCheck(bool $condition, string $label, string $detail = ''): void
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

function centerSection(string $title): void
{
    echo "\n" . $title . "\n" . str_repeat('-', max(20, strlen($title))) . "\n";
}

echo "Standalone Recovery Center contract\n" . str_repeat('=', 60) . "\n";

// ---------------------------------------------------------------------------
centerSection('Packaged files');

$required = [
    'VERSION',
    'README.md',
    'README-AR.md',
    'RecoveryCenter.cmd',
    'Stop-RecoveryCenter.cmd',
    'launch.ps1',
    'stop.ps1',
    'app/bootstrap.php',
    'app/index.php',
    'app/router.php',
    'app/assets/app.css',
    'app/assets/app.js',
    'app/assets/favicon.svg',
    'app/data/common-passwords.txt',
    'app/UI/layout.php',
    'app/UI/pages/welcome.php',
    'app/UI/pages/code.php',
    'app/UI/pages/verified.php',
    'app/UI/pages/success.php',
    'app/UI/pages/help.php',
    'app/UI/pages/setup.php',
    'app/UI/pages/error.php',
    'app/lang/ar.php',
    'app/lang/en.php',
    'config/config.example.php',
    'setup/install.php',
    'setup/verify.php',
    'setup/install-recovery-schema.sql',
    'setup/install-recovery-schema-pg.sql',
    'setup/grants-mysql.sql',
    'setup/grants-postgres.sql',
    'setup/configure-recovery.ps1',
    'setup/install-recovery-center.ps1',
    'setup/uninstall-recovery-center.ps1',
    'bin/provision.php',
    'bin/build-recovery-center.php',
    'tests/run.php',
    'documentation/Manager-Quick-Guide.md',
    'documentation/System-Owner-Setup.md',
    'documentation/Technical-Deployment-Guide.md',
    'documentation/Troubleshooting-Guide.md',
];
$missing = array_values(array_filter(
    $required,
    static fn (string $file): bool => !is_file($kit . '/' . $file)
));
centerCheck($missing === [], 'Every packaged file exists', implode(', ', $missing));

$version = trim((string) file_get_contents($kit . '/VERSION'));
centerCheck(
    (bool) preg_match('/^\d+\.\d+\.\d+$/', $version)
        && (string) file_get_contents($kit . '/app/bootstrap.php') !== '',
    'VERSION is a semantic version (' . $version . ')'
);

$languageKeys = static function (string $file): array {
    $map = require $file;
    $keys = array_keys($map);
    sort($keys);
    return $keys;
};
centerCheck(
    $languageKeys($kit . '/app/lang/ar.php') === $languageKeys($kit . '/app/lang/en.php'),
    'Arabic and English have identical translation keys'
);

$configTemplate = (string) file_get_contents($kit . '/config/config.example.php');
centerCheck(
    (bool) preg_match("/'password'\s*=>\s*''/", $configTemplate)
        && stripos($configTemplate, "'username' => 'root'") === false,
    'The shipped config template holds no password and never defaults to root'
);
centerCheck(
    str_contains((string) file_get_contents($root . '/.gitignore'), 'resources/recovery-center/config/config.php'),
    'The real kit configuration is git-ignored'
);

$launcher = (string) file_get_contents($kit . '/launch.ps1');
centerCheck(
    str_contains($launcher, '"127.0.0.1:$port"')
        && !str_contains($launcher, '0.0.0.0')
        && !str_contains($launcher, '[::]'),
    'The launcher binds only to 127.0.0.1'
);
centerCheck(
    str_contains((string) file_get_contents($kit . '/app/bootstrap.php'), 'hostIsLoopback')
        && str_contains((string) file_get_contents($kit . '/app/Support/Config.php'), 'hostIsLoopback'),
    'The runtime rejects a non-loopback Host header (DNS rebinding)'
);

$layout = (string) file_get_contents($kit . '/app/UI/layout.php');
$inlineScripts = [];
foreach (glob($kit . '/app/UI/pages/*.php') ?: [] as $page) {
    $markup = (string) file_get_contents($page);
    if (preg_match('/<script(?![^>]*\bsrc=)/i', $markup) === 1) {
        $inlineScripts[] = basename($page);
    }
}
centerCheck(
    preg_match('/<script(?![^>]*\bsrc=)/i', $layout) !== 1 && $inlineScripts === [],
    'No page needs an inline script (CSP script-src self)',
    implode(', ', $inlineScripts)
);

$externalAssets = [];
foreach (['php', 'css', 'js'] as $extension) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($kit . '/app'));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== $extension) {
            continue;
        }
        $text = (string) file_get_contents($file->getPathname());
        if (preg_match_all('#https?://([^\s"\'<>]+)#i', $text, $matches)) {
            foreach ($matches[1] as $host) {
                if (!preg_match('#^(?:www\.w3\.org|127\.0\.0\.1|localhost)#i', $host)) {
                    $externalAssets[] = substr($file->getFilename() . ' -> ' . $host, 0, 70);
                }
            }
        }
    }
}
centerCheck($externalAssets === [], 'The UI never loads a remote asset', implode(', ', $externalAssets));

$csp = (string) file_get_contents($kit . '/app/Support/Http.php');
centerCheck(
    str_contains($csp, "default-src 'none'") && str_contains($csp, "script-src 'self'"),
    'Responses carry a restrictive CSP'
);
centerCheck(
    str_contains((string) file_get_contents($kit . '/app/Support/Http.php'), "'samesite' => 'Strict'"),
    'The session cookie is Strict SameSite'
);

foreach (['bin/provision.php', 'setup/install.php', 'setup/verify.php', 'tests/run.php'] as $cliFile) {
    $text = (string) file_get_contents($kit . '/' . $cliFile);
    centerCheck(
        str_contains($text, "PHP_SAPI !== 'cli'"),
        basename($cliFile) . ' refuses to run over the web'
    );
}

$hardcodedKey = [];
foreach (['app', 'bin', 'setup', 'config'] as $folder) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($kit . '/' . $folder));
    foreach ($iterator as $file) {
        if (!$file->isFile() || !in_array($file->getExtension(), ['php', 'sql', 'json', 'txt'], true)) {
            continue;
        }
        if (preg_match_all('/NZM(?:-[0-9A-Z]{4}){7}-[0-9A-Z]/', (string) file_get_contents($file->getPathname()), $matches)) {
            foreach ($matches[0] as $match) {
                // The documented placeholder is not a credential.
                if (!str_starts_with($match, 'NZM-XXXX-')) {
                    $hardcodedKey[] = $file->getFilename() . ' -> ' . $match;
                }
            }
        }
    }
}
centerCheck($hardcodedKey === [], 'No real recovery card is hard-coded in the tool', implode(', ', $hardcodedKey));

$schema = (string) file_get_contents($kit . '/setup/install-recovery-schema.sql');
centerCheck(
    preg_match('/\bDROP\s+TABLE\b|\bTRUNCATE\b|\bDELETE\s+FROM\s+users\b/i', $schema) !== 1,
    'The schema installer never destroys account data'
);

// ---------------------------------------------------------------------------
centerSection('Card and password parity with the application');

$sample = [];
for ($i = 0; $i < 300; $i++) {
    $sample[] = KeyFormat::generate();
}
$sample = array_merge($sample, [
    '',
    'NZM',
    'nzm-0000-0000-0000-0000-0000-0000-0000-0',
    'NZM-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-C',
    strtolower(str_replace('-', ' ', $sample[0])),
    strtr($sample[0], ['0' => 'O', '1' => 'I', 'V' => 'U']),
    substr(KeyFormat::normalize($sample[0]), 0, -1),
    KeyFormat::normalize($sample[0]) . '0',
    substr(KeyFormat::normalize($sample[0]), 0, -1) . '!',
    '你好-NZM-0000',
]);

$normalizeMismatch = [];
$wellFormedMismatch = [];
$formatMismatch = [];
foreach ($sample as $candidate) {
    $appNormalized = RecoveryKeyService::normalize($candidate);
    $kitNormalized = KeyFormat::normalize($candidate);
    if ($appNormalized !== $kitNormalized) {
        $normalizeMismatch[] = $candidate;
    }
    if (RecoveryKeyService::isWellFormed($appNormalized) !== KeyFormat::isWellFormed($kitNormalized)) {
        $wellFormedMismatch[] = $candidate;
    }
    if ($appNormalized !== '' && strlen($appNormalized) > 3
        && RecoveryKeyService::format($appNormalized) !== KeyFormat::format($kitNormalized)) {
        $formatMismatch[] = $candidate;
    }
}
centerCheck($normalizeMismatch === [], 'Normalisation is identical to the application', implode(' | ', array_slice($normalizeMismatch, 0, 3)));
centerCheck($wellFormedMismatch === [], 'Accept/reject decisions are identical to the application', implode(' | ', array_slice($wellFormedMismatch, 0, 3)));
centerCheck($formatMismatch === [], 'Printed formatting is identical to the application', implode(' | ', array_slice($formatMismatch, 0, 3)));

$prefix = new ReflectionMethod(RecoveryKeyService::class, 'displayPrefix');
$prefix->setAccessible(true);
centerCheck(
    $prefix->invoke(null, KeyFormat::normalize($sample[0])) === KeyFormat::prefix(KeyFormat::normalize($sample[0])),
    'The stored card prefix is identical on both sides'
);

$passwordCases = [
    ['', '', null, null, null],
    ['short', 'short', null, null, null],
    ['password1234', 'password1234', null, null, null],
    ['admin12345678', 'admin12345678', null, null, null],
    ['abcdefghijkl', 'abcdefghijkl', null, null, null],
    ['aaaaaaaaaaaa', 'aaaaaaaaaaaa', null, null, null],
    ['Green-Harbor-2026', 'Green-Harbor-2026', 'manager1', null, null],
    ['Manager1-Long-2026', 'Manager1-Long-2026', 'manager1', 'Mona Manager', null],
    ['Mona-Long-Pass-2026', 'Mona-Long-Pass-2026', 'manager1', 'Mona Manager', null],
    ['منى-كلمة-طويلة-2026', 'منى-كلمة-طويلة-2026', 'manager1', 'منى محمد', null],
    ['Green-Harbor-2026', 'Green-Harbor-2027', null, null, null],
    [str_repeat('x', 201), str_repeat('x', 201), null, null, null],
];
$passwordMismatch = [];
foreach ($passwordCases as [$password, $confirm, $username, $fullName, $hash]) {
    $app = PasswordPolicyService::validate($password, $confirm, $username, $fullName, $hash);
    $native = PasswordPolicy::validate($password, $confirm, $username, $fullName, $hash);
    if ($app !== $native) {
        $passwordMismatch[] = ($password === '' ? '(empty)' : substr($password, 0, 12)) . ": app={$app} kit={$native}";
    }
}
$reusedHash = password_hash('Green-Harbor-2026', PASSWORD_DEFAULT);
$appReused = PasswordPolicyService::validate('Green-Harbor-2026', 'Green-Harbor-2026', null, null, $reusedHash);
$kitReused = PasswordPolicy::validate('Green-Harbor-2026', 'Green-Harbor-2026', null, null, $reusedHash);
if ($appReused !== $kitReused) {
    $passwordMismatch[] = "reuse: app={$appReused} kit={$kitReused}";
}
centerCheck($passwordMismatch === [], 'Password decisions are identical to the application', implode(' | ', $passwordMismatch));

// ---------------------------------------------------------------------------
centerSection('Migration 066 in both deployments');

$mysqlMigration = $root . '/database/migrations/066_recovery_center.sql';
$pgMigration = $root . '/database/migrations-pg/066_recovery_center.sql';
centerCheck(is_file($mysqlMigration) && is_file($pgMigration), 'Both MySQL and PostgreSQL migrations exist');

$tablesOf = static function (string $file): array {
    preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-z_]+)`?/i', (string) file_get_contents($file), $matches);
    $tables = array_map('strtolower', $matches[1]);
    sort($tables);
    return $tables;
};
$mysqlTables = $tablesOf($mysqlMigration);
$pgTables = $tablesOf($pgMigration);
centerCheck($mysqlTables === ['recovery_attempts', 'recovery_events'], 'The MySQL migration creates both center tables', implode(',', $mysqlTables));
centerCheck($mysqlTables === $pgTables, 'Both deployments create the same tables', implode(',', $pgTables));
centerCheck(
    str_contains((string) file_get_contents($mysqlMigration), 'delivered_at')
        && str_contains((string) file_get_contents($pgMigration), 'delivered_at'),
    'Both deployments add the delivery marker'
);
centerCheck(
    str_contains((string) file_get_contents($mysqlMigration), 'idx_recovery_attempts_window')
        && str_contains((string) file_get_contents($pgMigration), 'idx_recovery_attempts_window'),
    'Both deployments index the throttle window'
);

$manifest = json_decode((string) file_get_contents($root . '/database/migrations-pg/manifest.json'), true);
centerCheck(
    is_array($manifest) && in_array('066_recovery_center.sql', $manifest['migrations'] ?? [], true),
    'The PostgreSQL deployment manifest lists migration 066'
);

// ---------------------------------------------------------------------------
centerSection('The engine on the real, fully migrated schema');

$appConfig = require dataPath() . '/config/config.php';
if (($appConfig['driver'] ?? 'mysql') === 'pgsql') {
    fwrite(STDERR, "BLOCKED: this integration leg uses the offline MySQL track.\n");
    exit(2);
}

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
$drop = static function () use ($admin, $database): void {
    try {
        $admin->exec('DROP DATABASE IF EXISTS `' . $database . '`');
    } catch (Throwable) {
    }
};
register_shutdown_function($drop);

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database),
    $user,
    $password,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'",
    ]
);

$migration = new MigrationService();
$run = $migration->run($pdo, $root . '/database/migrations');
centerCheck($run['failure'] === null, 'The full MySQL migration set applies', $run['failure']['migration'] ?? '');
if ($run['failure'] !== null) {
    echo "\n" . str_repeat('=', 60) . "\n";
    printf("%d passed, %d failed\n", $passed, $failed);
    exit(1);
}

$engine = new RecoveryEngine($pdo, Config::fromArray([
    'db' => ['driver' => 'mysql', 'host' => $host, 'port' => $port, 'database' => $database, 'username' => $user, 'password' => $password],
    'security' => ['allowed_roles' => ['admin', 'owner', 'principal', 'director'], 'max_attempts' => 5, 'window_minutes' => 15, 'pepper' => 'integration-pepper'],
    'tool_version' => RC_VERSION,
]));

centerCheck($engine->schemaReady(), 'The migrated schema satisfies the engine readiness check');

$pdo->exec("INSERT IGNORE INTO roles (code, name_en, name_ar) VALUES ('admin', 'Administrator', 'مدير')");
$roleStmt = $pdo->query("SELECT id FROM roles WHERE code = 'admin' LIMIT 1");
$roleId = (int) $roleStmt->fetchColumn();
$oldHash = password_hash('Real-Schema-Old-2025', PASSWORD_DEFAULT);
$insert = $pdo->prepare(
    'INSERT INTO users (username, password_hash, full_name, role_id, is_active, must_change_password)
     VALUES (:username, :hash, :full_name, :role, 1, 1)'
);
$insert->execute([
    'username' => 'principal',
    'hash' => $oldHash,
    'full_name' => 'Real Schema Admin',
    'role' => $roleId,
]);
$adminId = (int) $pdo->lastInsertId();

$issued = $engine->issue($adminId);
centerCheck($issued['status'] === RecoveryEngine::OK, 'A card is issued against the real schema');
$card = (string) ($issued['key'] ?? '');
centerCheck($engine->verify($card, '127.0.0.1')['status'] === RecoveryEngine::OK, 'The card verifies against the real schema');

$newPassword = 'Green-Harbor-2026';
$reset = $engine->reset($card, $newPassword, $newPassword, '127.0.0.1');
centerCheck($reset['status'] === RecoveryEngine::OK, 'The reset commits against the real schema');

$row = $pdo->prepare(
    'SELECT password_hash, session_epoch, must_change_password, failed_attempts, locked_until
     FROM users WHERE id = :id'
);
$row->execute(['id' => $adminId]);
$account = $row->fetch();
centerCheck(password_verify($newPassword, (string) $account['password_hash']), 'The real users.password_hash verifies the new password');
centerCheck((int) $account['session_epoch'] === 1, 'The real session_epoch column is bumped');
centerCheck((int) $account['must_change_password'] === 0, 'The real forced-change column is cleared');
centerCheck((int) $account['failed_attempts'] === 0 && $account['locked_until'] === null, 'The real lockout columns are cleared');

$active = $pdo->prepare('SELECT COUNT(*) FROM user_recovery_keys WHERE user_id = :id AND active_slot = 1');
$active->execute(['id' => $adminId]);
centerCheck((int) $active->fetchColumn() === 1, 'Exactly one replacement card is active on the real schema');

$replacement = (string) ($reset['new_key'] ?? '');
$leak = $pdo->prepare(
    'SELECT COUNT(*) FROM user_recovery_keys
     WHERE key_hash = :hash OR key_digest = :digest'
);
$leak->execute(['hash' => $replacement, 'digest' => $replacement]);
centerCheck((int) $leak->fetchColumn() === 0, 'The replacement card is not stored as plaintext');

$events = (int) $pdo->query('SELECT COUNT(*) FROM recovery_events')->fetchColumn();
$attempts = (int) $pdo->query('SELECT COUNT(*) FROM recovery_attempts')->fetchColumn();
centerCheck($events >= 2, 'Migration 066 audit table receives rows');
centerCheck($attempts >= 1, 'Migration 066 throttle table receives rows');

// ---------------------------------------------------------------------------
echo "\n" . str_repeat('=', 60) . "\n";
printf("%d passed, %d failed\n", $passed, $failed);
if ($failed === 0) {
    echo "Standalone Recovery Center: PASS\n";
    exit(0);
}
echo "Standalone Recovery Center: FAIL\n";
exit(1);
