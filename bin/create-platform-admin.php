<?php

declare(strict_types=1);

/**
 * Create the first platform operator from a trusted server shell.
 *
 *   php bin/create-platform-admin.php --list
 *   php bin/create-platform-admin.php --username operator --name "Platform Operator"
 *
 * A platform operator is deliberately not a school administrator: the account
 * is created with school_id NULL and the `platform_admin` role, which holds
 * only platform.manage and platform.schools.view. It cannot open a student,
 * a result or an invoice. Creating one from the shell (rather than the web)
 * keeps the power to appoint platform operators behind server access.
 *
 * The account starts pending. The shell prints a single-use activation code
 * once; the operator redeems it at /activate and chooses their own password.
 * This script never accepts, prints or stores a password of its own choosing.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Database;
use App\Services\AccountActivationService;
use App\Services\PasswordHasher;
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
    fwrite(STDOUT, "The account starts pending. The script prints a one-time activation code,\n");
    fwrite(STDOUT, "which the operator redeems at /activate to choose their own password.\n");
}

/** @return list<array<string,mixed>> */
function platformOperators(): array
{
    return Database::connection()->query(
        "SELECT u.id, u.username, u.full_name, u.email, u.is_active, u.activated_at, u.last_login_at
         FROM users u JOIN roles r ON r.id = u.role_id
         WHERE r.code = 'platform_admin' AND u.is_platform_admin = 1
         ORDER BY u.id ASC"
    )->fetchAll() ?: [];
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
            $state = (int) $operator['is_active'] !== 1
                ? 'disabled'
                : ($operator['activated_at'] === null ? 'pending activation' : 'active');
            fwrite(STDOUT, sprintf(
                "  #%d  %s  (%s)  %s\n",
                (int) $operator['id'],
                platformCliText((string) $operator['full_name']),
                platformCliText((string) $operator['username']),
                $state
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

    // Migration 117 must exist or the operator would be created with no way
    // to choose a password. Refuse before writing anything.
    if (!AccountActivationService::available()) {
        fwrite(STDERR, "The activation table is missing. Apply migration 117 first. Nothing was changed.\n");
        exit(1);
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO users (school_id, username, password_hash, full_name, email, role_id,
                                is_active, is_platform_admin, must_change_password, activated_at)
             VALUES (NULL, :username, :hash, :name, :email, :role, 1, 1, 0, NULL)'
        );
        $stmt->execute([
            'username' => $username,
            'hash' => PasswordHasher::hash(bin2hex(random_bytes(32))),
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
            'detail' => 'Created pending platform operator ' . $username,
            'now' => date('Y-m-d H:i:s'),
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $code = (new AccountActivationService())->issue($id, null, AccountActivationService::PURPOSE_ACTIVATION);
    if ($code['status'] !== 'ok') {
        fwrite(STDERR, "The operator was created but its activation code could not be issued.\n");
        fwrite(STDERR, "Issue [Account recovery code] from an existing operator before signing in.\n");
        exit(1);
    }

    fwrite(STDOUT, "\nPlatform operator created (pending activation).\n");
    fwrite(STDOUT, 'Account ID: ' . $id . "\n");
    fwrite(STDOUT, 'Username:   ' . platformCliText($username) . "\n");
    fwrite(STDOUT, 'Code:       ' . $code['code'] . "\n");
    fwrite(STDOUT, 'Expires:    ' . $code['expires_at'] . "\n");
    fwrite(STDOUT, "This code is shown once. Give it to the operator; they choose their own password at /activate.\n");
    fwrite(STDOUT, "Open /platform after signing in.\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "The platform operator could not be created.\n");
    fwrite(STDERR, 'Technical detail: ' . $e->getMessage() . "\n");
    exit(1);
}
