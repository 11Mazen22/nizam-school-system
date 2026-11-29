<?php

declare(strict_types=1);

/**
 * Nizam Admin Recovery Center -- one-time owner setup.
 *
 * Run with the bundled PHP binary:
 *
 *   runtime\php\php.exe setup\install.php
 *
 * It does four things and nothing else:
 *   1. asks for the school database address and a database administrator;
 *   2. creates the recovery tables if the application migrations have not;
 *   3. creates a restricted `nizam_recovery` login with only the privileges
 *      the center needs;
 *   4. writes config/config.php and checks the result.
 *
 * For automation, every answer can come from the environment:
 *   RC_DB_DRIVER, RC_DB_HOST, RC_DB_PORT, RC_DB_NAME,
 *   RC_DB_ADMIN_USER, RC_DB_ADMIN_PASSWORD,
 *   RC_RECOVERY_USER, RC_RECOVERY_PASSWORD, RC_SITE_CODE,
 *   RC_SCHOOL_NAME, RC_SUPPORT_PHONE, RC_SUPPORT_EMAIL, RC_LOGIN_URL,
 *   RC_SKIP_GRANTS=1 (the DBA already ran the grants SQL).
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use NizamRecovery\Engine\KeyFormat;
use NizamRecovery\Engine\PasswordPolicy;
use NizamRecovery\Engine\RecoveryEngine;
use NizamRecovery\Support\Config;
use NizamRecovery\Support\Db;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$nonInteractive = in_array('--non-interactive', $argv, true);

function rc_prompt(string $label, string $default = '', bool $secret = false): string
{
    global $nonInteractive;
    if ($nonInteractive) {
        return $default;
    }
    $suffix = $default !== '' ? ' [' . ($secret ? 'unchanged' : $default) . ']' : '';
    fwrite(STDOUT, $label . $suffix . ': ');
    $line = fgets(STDIN);
    if ($line === false) {
        return $default;
    }
    $line = rtrim($line, "\r\n");
    return $line === '' ? $default : $line;
}

function rc_env(string $name, string $default = ''): string
{
    $value = getenv($name);
    return is_string($value) && $value !== '' ? $value : $default;
}

function rc_line(string $text = ''): void
{
    fwrite(STDOUT, $text . PHP_EOL);
}

function rc_generate_password(int $length = 28): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    $max = strlen($alphabet) - 1;
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, $max)];
    }
    return $out;
}

function rc_run_sql_file(PDO $pdo, string $file): void
{
    $sql = (string) file_get_contents($file);
    // The installer files contain only simple statements: no stored
    // procedure bodies and no semicolons inside string literals.
    foreach (explode(';', $sql) as $statement) {
        $statement = trim($statement);
        if ($statement === '' || str_starts_with($statement, '--')) {
            // A block of comments followed by SQL is kept by trimming comment
            // lines only; a pure comment block is skipped.
            $statement = trim((string) preg_replace('/^\s*--.*$/m', '', $statement));
            if ($statement === '') {
                continue;
            }
        }
        $pdo->exec($statement);
    }
}

function rc_mysql_grants(PDO $pdo, string $database, string $user, string $password): void
{
    if (!preg_match('/^[A-Za-z0-9_]{1,32}$/', $user)) {
        throw new RuntimeException('Recovery user name may contain only letters, digits and underscore');
    }
    $quotedPassword = $pdo->quote($password);
    $columns = 'id, username, password_hash, full_name, role_id, is_active, failed_attempts, '
        . 'locked_until, session_epoch, must_change_password';
    $updatable = 'password_hash, failed_attempts, locked_until, must_change_password, session_epoch';

    foreach (['127.0.0.1', 'localhost'] as $host) {
        $account = "'" . $user . "'@'" . $host . "'";
        $pdo->exec('CREATE USER IF NOT EXISTS ' . $account . ' IDENTIFIED BY ' . $quotedPassword);
        try {
            $pdo->exec('ALTER USER ' . $account . ' IDENTIFIED BY ' . $quotedPassword);
        } catch (Throwable) {
            // MariaDB 10.1 and MySQL 5.6 spelling.
            $pdo->exec('SET PASSWORD FOR ' . $account . ' = PASSWORD(' . $quotedPassword . ')');
        }
        $pdo->exec('GRANT SELECT (' . $columns . ') ON `' . $database . '`.`users` TO ' . $account);
        $pdo->exec('GRANT UPDATE (' . $updatable . ') ON `' . $database . '`.`users` TO ' . $account);
        $pdo->exec('GRANT SELECT ON `' . $database . '`.`roles` TO ' . $account);
        $pdo->exec('GRANT SELECT, INSERT, UPDATE ON `' . $database . '`.`user_recovery_keys` TO ' . $account);
        $pdo->exec('GRANT SELECT, INSERT ON `' . $database . '`.`recovery_events` TO ' . $account);
        $pdo->exec('GRANT SELECT, INSERT, DELETE ON `' . $database . '`.`recovery_attempts` TO ' . $account);
    }
}

function rc_pgsql_grants(PDO $pdo, string $database, string $user, string $password): void
{
    if (!preg_match('/^[A-Za-z0-9_]{1,32}$/', $user)) {
        throw new RuntimeException('Recovery user name may contain only letters, digits and underscore');
    }
    $role = '"' . $user . '"';
    $exists = $pdo->prepare('SELECT 1 FROM pg_roles WHERE rolname = :name');
    $exists->execute(['name' => $user]);
    $quotedPassword = $pdo->quote($password);
    if ($exists->fetchColumn() === false) {
        $pdo->exec('CREATE ROLE ' . $role . ' LOGIN PASSWORD ' . $quotedPassword);
    } else {
        $pdo->exec('ALTER ROLE ' . $role . ' LOGIN PASSWORD ' . $quotedPassword);
    }

    $columns = 'id, username, password_hash, full_name, role_id, is_active, failed_attempts, '
        . 'locked_until, session_epoch, must_change_password';
    $updatable = 'password_hash, failed_attempts, locked_until, must_change_password, session_epoch';

    $pdo->exec('GRANT CONNECT ON DATABASE "' . str_replace('"', '""', $database) . '" TO ' . $role);
    $pdo->exec('GRANT USAGE ON SCHEMA public TO ' . $role);
    $pdo->exec('GRANT SELECT (' . $columns . ') ON public.users TO ' . $role);
    $pdo->exec('GRANT UPDATE (' . $updatable . ') ON public.users TO ' . $role);
    $pdo->exec('GRANT SELECT ON public.roles TO ' . $role);
    $pdo->exec('GRANT SELECT, INSERT, UPDATE ON public.user_recovery_keys TO ' . $role);
    $pdo->exec('GRANT SELECT, INSERT ON public.recovery_events TO ' . $role);
    $pdo->exec('GRANT SELECT, INSERT, DELETE ON public.recovery_attempts TO ' . $role);
    $pdo->exec('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO ' . $role);

    foreach (['user_recovery_keys', 'recovery_events', 'recovery_attempts'] as $table) {
        $pdo->exec('ALTER TABLE public.' . $table . ' ENABLE ROW LEVEL SECURITY');
        $pdo->exec('DROP POLICY IF EXISTS nizam_recovery_access ON public.' . $table);
        $pdo->exec(
            'CREATE POLICY nizam_recovery_access ON public.' . $table .
            ' FOR ALL TO ' . $role . ' USING (true) WITH CHECK (true)'
        );
    }
}

// ---------------------------------------------------------------------------
rc_line('Nizam Admin Recovery Center ' . RC_VERSION . ' -- setup');
rc_line(str_repeat('=', 58));

$existing = Config::load();
$defaults = $existing->all();

$driver = strtolower(rc_env('RC_DB_DRIVER', rc_prompt('Database type (mysql/pgsql)', (string) ($defaults['db']['driver'] ?? 'mysql'))));
$driver = in_array($driver, ['mysql', 'pgsql'], true) ? $driver : 'mysql';
$host = rc_env('RC_DB_HOST', rc_prompt('Database host', (string) ($defaults['db']['host'] ?? '127.0.0.1')));
$port = (int) rc_env('RC_DB_PORT', rc_prompt('Database port', (string) ($defaults['db']['port'] ?? ($driver === 'pgsql' ? 5432 : 3306))));
$database = rc_env('RC_DB_NAME', rc_prompt('Database name', (string) ($defaults['db']['database'] ?? 'nizam')));
$recoveryUser = rc_env('RC_RECOVERY_USER', rc_prompt('Restricted recovery user', (string) ($defaults['db']['username'] ?? 'nizam_recovery')));
$recoveryPassword = rc_env('RC_RECOVERY_PASSWORD', rc_prompt('Restricted recovery password (blank = generate one)', '', true));
if ($recoveryPassword === '') {
    $recoveryPassword = rc_generate_password();
    rc_line('Generated a random password for ' . $recoveryUser . ' (written to config/config.php).');
}

$siteCode = rc_env('RC_SITE_CODE', rc_prompt('Site code shown on the card (optional)', (string) ($defaults['site_code'] ?? '')));
$schoolName = rc_env('RC_SCHOOL_NAME', rc_prompt('School name', (string) ($defaults['school_name'] ?? '')));
$supportPhone = rc_env('RC_SUPPORT_PHONE', rc_prompt('Support phone (optional)', (string) ($defaults['support']['phone'] ?? '')));
$supportEmail = rc_env('RC_SUPPORT_EMAIL', rc_prompt('Support email (optional)', (string) ($defaults['support']['email'] ?? '')));
$loginUrl = rc_env('RC_LOGIN_URL', rc_prompt('School sign-in URL (optional)', (string) ($defaults['app']['login_url'] ?? '')));

$skipGrants = rc_env('RC_SKIP_GRANTS', '0') === '1';
$adminUser = rc_env('RC_DB_ADMIN_USER', '');
$adminPassword = rc_env('RC_DB_ADMIN_PASSWORD', '');

if (!$skipGrants && $adminUser === '') {
    $adminUser = rc_prompt('Database administrator user (to create the restricted account)', 'root');
    $adminPassword = rc_prompt('Database administrator password (blank if none)', '', true);
}

$config = [
    'db' => [
        'driver' => $driver,
        'host' => $host,
        'port' => $port,
        'database' => $database,
        'username' => $recoveryUser,
        'password' => $recoveryPassword,
    ],
    'site_code' => $siteCode,
    'school_name' => $schoolName,
    'support' => ['phone' => $supportPhone, 'email' => $supportEmail],
    'app' => ['login_url' => $loginUrl],
    'security' => [
        'allowed_roles' => $defaults['security']['allowed_roles'] ?? ['admin', 'owner', 'principal', 'director'],
        'max_attempts' => 5,
        'window_minutes' => 15,
        'pepper' => (string) ($defaults['security']['pepper'] ?? '') ?: bin2hex(random_bytes(32)),
    ],
    'tool_version' => RC_VERSION,
];

/**
 * @param array<string,mixed> $config
 */
function rc_dsn(array $config, string $user, string $password): PDO
{
    $db = $config['db'];
    if ($db['driver'] === 'pgsql') {
        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $db['host'], $db['port'], $db['database']);
        return new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => true,
            PDO::ATTR_TIMEOUT => 8,
        ]);
    }

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['database']);
    return new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 8,
    ]);
}

try {
    if (!$skipGrants) {
        rc_line('Connecting as the database administrator...');
        $adminPdo = rc_dsn($config, $adminUser, $adminPassword);

        rc_line('Ensuring the recovery schema...');
        $schemaFile = __DIR__ . ($driver === 'pgsql' ? '/install-recovery-schema-pg.sql' : '/install-recovery-schema.sql');
        rc_run_sql_file($adminPdo, $schemaFile);

        rc_line('Creating the restricted database account and grants...');
        if ($driver === 'pgsql') {
            rc_pgsql_grants($adminPdo, $database, $recoveryUser, $recoveryPassword);
        } else {
            rc_mysql_grants($adminPdo, $database, $recoveryUser, $recoveryPassword);
        }
    } else {
        rc_line('Skipping schema and grants (RC_SKIP_GRANTS=1).');
    }

    rc_line('Testing the restricted account...');
    $testPdo = rc_dsn($config, $recoveryUser, $recoveryPassword);
    $engine = new RecoveryEngine($testPdo, Config::fromArray($config));
    if (!$engine->schemaReady()) {
        throw new RuntimeException('The recovery tables are not readable with the restricted account.');
    }

    $configPath = RC_ROOT . '/config/config.php';
    $php = "<?php\n\n// Generated by setup/install.php on " . date('Y-m-d H:i:s') . ".\n"
        . "// This file contains the restricted database password. Protect it.\n\n"
        . 'return ' . var_export($config, true) . ";\n";
    if (file_put_contents($configPath, $php, LOCK_EX) === false) {
        throw new RuntimeException('Could not write ' . $configPath);
    }
    @chmod($configPath, 0600);

    rc_line('');
    rc_line('Configuration written to config/config.php');
    rc_line('Restricted user: ' . $recoveryUser . ' (never root, never the application account)');
    rc_line('Next: run setup/verify.php, then start RecoveryCenter.cmd.');
    rc_line('');
    rc_line('Issue the first card with:');
    rc_line('  php bin/provision.php issue <username>');
    rc_line('');
    rc_line('Keep the printed code private. It is shown only once.');
    exit(0);
} catch (Throwable $error) {
    rc_line('');
    rc_line('SETUP FAILED: ' . $error->getMessage());
    rc_line('Nothing in the school accounts was changed.');
    rc_line('If grants were already created by your database administrator, re-run with RC_SKIP_GRANTS=1.');
    exit(1);
}
