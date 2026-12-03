<?php

declare(strict_types=1);

/**
 * Create the first platform operator from a trusted server shell.
 *
 *   php bin/create-platform-admin.php --list
 *   php bin/create-platform-admin.php --username operator --name "Platform Operator"
 *   NIZAM_PLATFORM_ADMIN_PASSWORD='...' php bin/create-platform-admin.php ...
 *
 * A platform operator is deliberately not a school administrator: the account
 * is created with school_id NULL and the `platform_admin` role, which holds
 * only platform.manage and platform.schools.view. It cannot open a student,
 * a result or an invoice. Creating one from the shell (rather than the web)
 * keeps the power to appoint platform operators behind server access.
 *
 * The password is never accepted as a command-line argument, so it does not
 * end up in shell history or process listings. Supply it through
 * NIZAM_PLATFORM_ADMIN_PASSWORD for automation, or let the script prompt.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Database;
use App\Services\TenantContext;

if (!TenantContext::multiSchoolEnabled()) {
    fwrite(STDERR, "Shared multi-school operation is disabled on this installation.\n");
    fwrite(STDERR, "Set NIZAM_MULTI_SCHOOL=1 only after the cross-tenant query audit for\n");
    fwrite(STDERR, "this deployment is complete; see docs/product/platform-evolution.md.\n");
    exit(1);
}

function platformCliText(string $value): string
{
    return trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));
}

function platformCliHelp(): void
{
    fwrite(STDOUT, "Platform operator accounts\n\n");
    fwrite(STDOUT, "Usage:\n");
    fwrite(STDOUT, "  php bin/create-platform-admin.php --list\n");
    fwrite(STDOUT, "  php bin/create-platform-admin.php --username <name> --name \"<full name>\"\n\n");
    fwrite(STDOUT, "Options:\n");
    fwrite(STDOUT, "  --username <name>   New account username (letters, digits, . _ -)\n");
    fwrite(STDOUT, "  --name <full name>  Display name\n");
    fwrite(STDOUT, "  --email <address>   Optional e-mail\n");
    fwrite(STDOUT, "  --help              Show this help\n\n");
    fwrite(STDOUT, "The password is read from NIZAM_PLATFORM_ADMIN_PASSWORD or prompted.\n");
    fwrite(STDOUT, "It must be at least 12 characters and is never printed back.\n");
}

/** @return list<array<string,mixed>> */
function platformOperators(): array
{
    return Database::connection()->query(
        "SELECT u.id, u.username, u.full_name, u.email, u.is_active, u.last_login_at
         FROM users u JOIN roles r ON r.id = u.role_id
         WHERE r.code = 'platform_admin' AND u.is_platform_admin = 1
         ORDER BY u.id ASC"
    )->fetchAll() ?: [];
}

function readHiddenPassword(string $prompt): string
{
    fwrite(STDOUT, $prompt);
    $canHide = DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec');
    if ($canHide) {
        @shell_exec('stty -echo 2>/dev/null');
    }
    $value = fgets(STDIN);
    if ($canHide) {
        @shell_exec('stty echo 2>/dev/null');
        fwrite(STDOUT, "\n");
    }

    return $value === false ? '' : rtrim($value, "\r\n");
}

try {
    $args = array_values(array_slice($argv ?? [], 1));
    $options = [];
    for ($i = 0; $i < count($args); $i++) {
        $arg = $args[$i];
        if ($arg === '--help' || $arg === '-h') {
            platformCliHelp();
            exit(0);
        }
        if ($arg === '--list') {
            $options['list'] = true;
            continue;
        }
        if (in_array($arg, ['--username', '--name', '--email'], true)) {
            $options[substr($arg, 2)] = (string) ($args[++$i] ?? '');
            continue;
        }
        fwrite(STDERR, "Unknown option: {$arg}\n");
        platformCliHelp();
        exit(1);
    }

    if (!empty($options['list'])) {
        $operators = platformOperators();
        if ($operators === []) {
            fwrite(STDOUT, "No platform operator exists yet.\n");
            exit(1);
        }
        fwrite(STDOUT, "Platform operators:\n");
        foreach ($operators as $operator) {
            fwrite(STDOUT, sprintf(
                "  #%d  %s  (%s)  %s\n",
                (int) $operator['id'],
                platformCliText((string) $operator['full_name']),
                platformCliText((string) $operator['username']),
                (int) $operator['is_active'] === 1 ? 'active' : 'disabled'
            ));
        }
        exit(0);
    }

    $username = trim((string) ($options['username'] ?? ''));
    $fullName = trim((string) ($options['name'] ?? ''));
    $email = trim((string) ($options['email'] ?? ''));

    if ($username === '' || $fullName === '') {
        fwrite(STDERR, "--username and --name are required.\n\n");
        platformCliHelp();
        exit(1);
    }
    if (preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username) !== 1) {
        fwrite(STDERR, "The username must be 3-50 letters, digits, dots, underscores or hyphens.\n");
        exit(1);
    }
    if (mb_strlen($fullName, 'UTF-8') > 150) {
        fwrite(STDERR, "The display name must be 150 characters or fewer.\n");
        exit(1);
    }
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        fwrite(STDERR, "That e-mail address is not valid.\n");
        exit(1);
    }

    $pdo = Database::connection();
    $roleId = $pdo->query("SELECT id FROM roles WHERE code = 'platform_admin' LIMIT 1")->fetchColumn();
    if ($roleId === false) {
        fwrite(STDERR, "The platform_admin role is missing. Apply migration 116 first.\n");
        exit(1);
    }

    $exists = $pdo->prepare('SELECT 1 FROM users WHERE username = :username LIMIT 1');
    $exists->execute(['username' => $username]);
    if ($exists->fetchColumn() !== false) {
        fwrite(STDERR, "That username already exists. Nothing was changed.\n");
        exit(1);
    }

    $password = (string) (getenv('NIZAM_PLATFORM_ADMIN_PASSWORD') ?: '');
    if ($password === '') {
        $password = readHiddenPassword('Password (at least 12 characters): ');
        $confirm = readHiddenPassword('Confirm password: ');
        if (!hash_equals($password, $confirm)) {
            fwrite(STDERR, "The passwords did not match. Nothing was changed.\n");
            exit(1);
        }
    }
    if (strlen($password) < 12) {
        fwrite(STDERR, "The password must be at least 12 characters. Nothing was changed.\n");
        exit(1);
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO users (school_id, username, password_hash, full_name, email, role_id,
                                is_active, is_platform_admin, must_change_password)
             VALUES (NULL, :username, :hash, :name, :email, :role, 1, 1, 1)'
        );
        $stmt->execute([
            'username' => $username,
            'hash' => password_hash($password, PASSWORD_DEFAULT),
            'name' => $fullName,
            'email' => $email === '' ? null : $email,
            'role' => (int) $roleId,
        ]);
        $id = (int) $pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO platform_audit_events (actor_user_id, action, school_id, detail, happened_at)
             VALUES (NULL, :action, NULL, :detail, :now)'
        )->execute([
            'action' => 'platform.operator.created',
            'detail' => 'Created platform operator ' . $username,
            'now' => date('Y-m-d H:i:s'),
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    fwrite(STDOUT, "\nPlatform operator created.\n");
    fwrite(STDOUT, 'Account ID: ' . $id . "\n");
    fwrite(STDOUT, 'Username:   ' . platformCliText($username) . "\n");
    fwrite(STDOUT, "The account must change its password at first sign-in.\n");
    fwrite(STDOUT, "Open /platform after signing in.\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "The platform operator could not be created.\n");
    fwrite(STDERR, 'Technical detail: ' . $e->getMessage() . "\n");
    exit(1);
}
