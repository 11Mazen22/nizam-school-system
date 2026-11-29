<?php

declare(strict_types=1);

/**
 * Owner command line for the standalone Recovery Center.
 *
 *   php bin/provision.php list
 *   php bin/provision.php issue <username> [--days=365]
 *   php bin/provision.php issue --id=1
 *   php bin/provision.php status <username>
 *   php bin/provision.php revoke <username>
 *   php bin/provision.php undelivered
 *   php bin/provision.php audit [--limit=20]
 *   php bin/provision.php health
 *
 * The plaintext card is printed exactly once, to this terminal. It is never
 * written to a file, a log or the database.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use NizamRecovery\Engine\RecoveryEngine;
use NizamRecovery\Support\Config;
use NizamRecovery\Support\Db;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = Config::load();
if (!$config->isConfigured()) {
    fwrite(STDERR, "The center is not configured. Run setup/install.php first.\n");
    exit(1);
}

try {
    $pdo = Db::connect($config);
    $engine = new RecoveryEngine($pdo, $config);
} catch (Throwable $error) {
    fwrite(STDERR, 'Cannot reach the school database: ' . $error->getMessage() . "\n");
    exit(1);
}

if (!$engine->schemaReady()) {
    fwrite(STDERR, "The recovery schema is incomplete. Run setup/install.php (or the application migrations 065/066).\n");
    exit(1);
}

$args = array_slice($argv, 1);
$command = $args[0] ?? 'list';
$plain = in_array('--plain', $args, true);

/** @return array{id:int,username:string,full_name:string,is_active:mixed,role_code:string}|null */
function rc_user(PDO $pdo, array $args): ?array
{
    $id = null;
    $username = null;
    foreach ($args as $arg) {
        if (preg_match('/^--id=(\d+)$/', $arg, $match)) {
            $id = (int) $match[1];
        } elseif (!str_starts_with($arg, '--') && $arg !== ($args[0] ?? '')) {
            $username = $arg;
        }
    }

    if ($id !== null) {
        $stmt = $pdo->prepare(
            'SELECT u.id, u.username, u.full_name, u.is_active, r.code AS role_code
             FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
    } elseif ($username !== null && $username !== '') {
        $stmt = $pdo->prepare(
            'SELECT u.id, u.username, u.full_name, u.is_active, r.code AS role_code
             FROM users u JOIN roles r ON r.id = u.role_id WHERE u.username = :username LIMIT 1'
        );
        $stmt->execute(['username' => $username]);
    } else {
        return null;
    }

    $row = $stmt->fetch();
    if ($row === false) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'username' => (string) $row['username'],
        'full_name' => (string) $row['full_name'],
        'is_active' => $row['is_active'],
        'role_code' => (string) $row['role_code'],
    ];
}

function rc_flag(array $args, string $name, ?int $default = null): ?int
{
    foreach ($args as $arg) {
        if (preg_match('/^--' . preg_quote($name, '/') . '=(\d+)$/', $arg, $match)) {
            return (int) $match[1];
        }
    }
    return $default;
}

switch ($command) {
    case 'list':
        $accounts = $engine->listRecoverableAccounts();
        if ($accounts === []) {
            echo "No active accounts in the recoverable roles (" . implode(', ', $engine->allowedRoles()) . ").\n";
            break;
        }
        printf("%-4s %-22s %-34s %-12s %s\n", 'ID', 'USERNAME', 'FULL NAME', 'ROLE', 'CARD');
        foreach ($accounts as $account) {
            $status = $engine->status($account['id']);
            $card = $status === null
                ? 'none'
                : $status['key_prefix'] . ' (issued ' . $status['created_at'] . ($status['delivered_at'] === null ? ', undelivered' : '') . ')';
            printf(
                "%-4d %-22s %-34s %-12s %s\n",
                $account['id'],
                $account['username'],
                mb_strimwidth($account['full_name'], 0, 34, '…', 'UTF-8'),
                $account['role_code'],
                $card
            );
        }
        break;

    case 'issue':
    case 'reissue':
        $user = rc_user($pdo, $args);
        if ($user === null) {
            fwrite(STDERR, "Usage: php bin/provision.php issue <username> | --id=N [--days=N]\n");
            exit(2);
        }
        $result = $engine->issue($user['id'], null, rc_flag($args, 'days'));
        if ($result['status'] !== RecoveryEngine::OK) {
            fwrite(STDERR, 'Could not issue a card: ' . $result['status'] . "\n");
            if ($result['status'] === RecoveryEngine::NOT_ELIGIBLE) {
                fwrite(STDERR, 'Allowed roles: ' . implode(', ', $engine->allowedRoles()) . "\n");
            }
            exit(1);
        }
        if ($plain) {
            echo $result['key'] . "\n";
            break;
        }
        echo "Recovery Card issued\n";
        echo "  Account : " . $result['username'] . " (id " . $result['user_id'] . ")\n";
        echo "  Prefix  : " . $result['key_prefix'] . "\n";
        echo "  Expires : " . ($result['expires_at'] ?? 'never') . "\n";
        echo "  Database: " . $config->string('db.host') . ':' . $config->string('db.port') . '/' . $config->string('db.database') . "\n";
        echo "  Site code: " . ($config->string('site_code') !== '' ? $config->string('site_code') : '(not set)') . "\n";
        echo "\n  " . $result['key'] . "\n\n";
        echo "Write this code on the manager's card now. It cannot be shown again.\n";
        echo "The previous card for this account, if any, is revoked.\n";
        break;

    case 'status':
        $user = rc_user($pdo, $args);
        if ($user === null) {
            fwrite(STDERR, "Usage: php bin/provision.php status <username> | --id=N\n");
            exit(2);
        }
        $status = $engine->status($user['id']);
        echo 'Account: ' . $user['username'] . ' (' . $user['role_code'] . ")\n";
        if ($status === null) {
            echo "Card: none\n";
            break;
        }
        echo 'Card prefix : ' . $status['key_prefix'] . "\n";
        echo 'Issued      : ' . $status['created_at'] . "\n";
        echo 'Expires     : ' . ($status['expires_at'] ?? 'never') . "\n";
        echo 'Last used   : ' . ($status['last_used_at'] ?? 'never') . "\n";
        echo 'Use count   : ' . $status['use_count'] . "\n";
        echo 'Delivered   : ' . ($status['delivered_at'] ?? 'not confirmed') . "\n";
        break;

    case 'revoke':
        $user = rc_user($pdo, $args);
        if ($user === null) {
            fwrite(STDERR, "Usage: php bin/provision.php revoke <username> | --id=N\n");
            exit(2);
        }
        echo $engine->revoke($user['id'])
            ? "Revoked the active card for " . $user['username'] . ".\n"
            : "No active card for " . $user['username'] . ".\n";
        break;

    case 'undelivered':
        $rows = $engine->undelivered(0);
        if ($rows === []) {
            echo "No undelivered cards.\n";
            break;
        }
        echo "Cards minted but never confirmed as seen (reissue these):\n";
        foreach ($rows as $row) {
            echo '  ' . $row['username'] . ' (id ' . $row['user_id'] . ') ' . $row['key_prefix'] . ' created ' . $row['created_at'] . "\n";
        }
        echo "\nReissue with: php bin/provision.php issue <username>\n";
        break;

    case 'audit':
        $limit = max(1, min(200, rc_flag($args, 'limit', 20) ?? 20));
        $stmt = $pdo->prepare(
            'SELECT event_type, user_id, key_prefix, success, reference, tool_version, created_at
             FROM recovery_events ORDER BY id DESC LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        if ($rows === []) {
            echo "No recovery events yet.\n";
            break;
        }
        printf("%-19s %-28s %-5s %-6s %-9s %s\n", 'TIME', 'EVENT', 'USER', 'OK', 'PREFIX', 'REFERENCE');
        foreach ($rows as $row) {
            printf(
                "%-19s %-28s %-5s %-6s %-9s %s\n",
                substr((string) $row['created_at'], 0, 19),
                $row['event_type'],
                $row['user_id'] ?? '-',
                $row['success'] ? 'yes' : 'no',
                $row['key_prefix'] ?? '-',
                $row['reference']
            );
        }
        break;

    case 'health':
        echo 'Configuration : config/config.php' . "\n";
        echo 'Database      : ' . $config->string('db.host') . ':' . $config->string('db.port') . '/' . $config->string('db.database') . "\n";
        echo 'Account       : ' . $config->string('db.username') . ' (restricted)' . "\n";
        echo 'Schema        : ' . ($engine->schemaReady() ? 'ready' : 'incomplete') . "\n";
        echo 'Recoverable   : ' . count($engine->listRecoverableAccounts()) . " account(s)\n";
        echo 'Allowed roles : ' . implode(', ', $engine->allowedRoles()) . "\n";
        echo 'Tool version  : ' . RC_VERSION . "\n";
        break;

    default:
        fwrite(STDERR, "Unknown command: {$command}\n");
        fwrite(STDERR, "Commands: list, issue, status, revoke, undelivered, audit, health\n");
        exit(2);
}
