<?php

declare(strict_types=1);

/**
 * Nizam -- school-local edge gateway CLI (migration 122).
 *
 * The gateway is this same codebase on school hardware with its own local
 * database. This tool links that installation to the cloud and keeps the
 * controlled replica current:
 *
 *   php database/gateway.php provision --cloud=https://DOMAIN --username=admin --password=...
 *       Register this installation as a 'gateway' device (one-time token,
 *       stored only in config/gateway.php), then build the replica from the
 *       cloud change log. Run database/migrate.php first.
 *
 *   php database/gateway.php sync [--loop=60] [--force-reference]
 *       One bridge pass (reference -> pull -> relay), or a daemon loop.
 *       Schedule it (cron / Task Scheduler) or keep --loop running.
 *
 *   php database/gateway.php status
 *       Link, cursors and local queue counts. The token is never printed.
 *
 *   php database/gateway.php revoke
 *       Revoke the cloud device registration and disable the link.
 *
 * See docs/gateway-architecture.md for the network/DNS/TLS design and the
 * offline operating levels this gateway serves.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Database;
use App\Services\GatewayBridgeService;

$root = dirname(__DIR__);
$configFile = dataPath() . '/config/gateway.php';

$command = $argv[1] ?? 'help';
$options = [];
foreach (array_slice($argv, 2) as $arg) {
    if (preg_match('/^--([^=]+)=(.*)$/', $arg, $m)) {
        $options[$m[1]] = $m[2];
    } elseif (str_starts_with($arg, '--')) {
        $options[substr($arg, 2)] = true;
    }
}

function out(string $line): void
{
    echo $line . "\n";
}

function fail(string $line): never
{
    fwrite(STDERR, $line . "\n");
    exit(1);
}

function uuidv4(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/** @return array{0:int, 1:?array<string,mixed>} */
function cloudCall(string $url, string $method, array $json = [], ?string $bearer = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($bearer !== null) {
        $headers[] = 'Authorization: Bearer ' . $bearer;
    }
    if ($json !== []) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_UNICODE));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$status, is_string($body) ? json_decode($body, true) : null];
}

function maskToken(string $token): string
{
    return substr($token, 0, 4) . '…' . substr($token, -4);
}

/** @param array<string,mixed> $link */
function writeLink(string $configFile, array $link): void
{
    $php = "<?php\n// Nizam gateway link -- SECRET. Holds the one-time bearer token; never commit.\nreturn " . var_export($link, true) . ";\n";
    if (file_put_contents($configFile, $php) === false) {
        fail("Could not write {$configFile}");
    }
}

switch ($command) {
    case 'provision':
        if (GatewayBridgeService::enabled()) {
            fail('This installation is already linked. Run revoke first if you mean to re-provision.');
        }
        $cloud = rtrim((string) ($options['cloud'] ?? ''), '/');
        $username = (string) ($options['username'] ?? '');
        $password = (string) ($options['password'] ?? '');
        if ($cloud === '' || $username === '') {
            fail('Usage: provision --cloud=https://DOMAIN --username=ADMIN [--password=...] [--name=...]');
        }
        if ($password === '') {
            echo 'Password: ';
            $password = trim((string) fgets(STDIN));
        }
        $pdo = Database::connection();
        try {
            $pdo->query('SELECT 1 FROM sync_gateway_state WHERE id = 1')->fetchColumn();
        } catch (PDOException) {
            fail('Migration 122 is not applied. Run: php database/migrate.php');
        }
        $deviceUid = uuidv4();
        $name = (string) ($options['name'] ?? 'School gateway');
        [$status, $body] = cloudCall($cloud . '/api/v1/auth/login', 'POST', [
            'username' => $username,
            'password' => $password,
            'device_uid' => $deviceUid,
            'device_name' => $name,
            'platform' => 'gateway',
        ]);
        if ($status !== 200 || empty($body['ok']) || empty($body['token'])) {
            fail('Cloud login failed: ' . ($body['error'] ?? "HTTP {$status}"));
        }
        if (($body['user']['school_id'] ?? null) === null) {
            fail('The provisioning member has no school; a gateway replicates exactly one school.');
        }
        writeLink($configFile, [
            'enabled' => true,
            'cloud_url' => $cloud,
            'device_uid' => $deviceUid,
            'token' => (string) $body['token'],
            'school_id' => (int) $body['user']['school_id'],
            'name' => $name,
        ]);
        out('Linked to ' . $cloud . ' as device ' . $deviceUid . ' (token ' . maskToken((string) $body['token']) . ')');
        $summary = (new GatewayBridgeService())->syncOnce(true);
        out('Initial replica pass: ' . json_encode($summary, JSON_UNESCAPED_UNICODE));
        if ($summary['error'] !== null) {
            fail('Initial sync failed -- the link is saved; fix the error and run: php database/gateway.php sync');
        }
        out('Gateway provisioned. Keep it current with: php database/gateway.php sync --loop=60');
        break;

    case 'sync':
        if (!GatewayBridgeService::enabled()) {
            fail('Not linked. Run provision first.');
        }
        $bridge = new GatewayBridgeService();
        $loop = isset($options['loop']) ? max(5, (int) $options['loop']) : 0;
        do {
            $summary = $bridge->syncOnce(!empty($options['force-reference']));
            out(date('Y-m-d H:i:s') . ' ' . json_encode($summary, JSON_UNESCAPED_UNICODE));
            if ($loop > 0) {
                sleep($loop);
            }
        } while ($loop > 0);
        break;

    case 'status':
        $link = GatewayBridgeService::link();
        if ($link === null) {
            out('Gateway link: disabled (no config/gateway.php or enabled=false).');
        } else {
            out('Gateway link: ' . $link['cloud_url'] . ' school #' . $link['school_id']
                . ' device ' . $link['device_uid'] . ' token ' . maskToken((string) $link['token']));
            $bridge = new GatewayBridgeService();
            out('State: ' . json_encode($bridge->state(), JSON_UNESCAPED_UNICODE));
        }
        $pdo = Database::connection();
        $pending = (int) $pdo->query('SELECT COUNT(*) FROM sync_operations WHERE relayed_at IS NULL')->fetchColumn();
        $operations = (int) $pdo->query('SELECT COUNT(*) FROM sync_operations')->fetchColumn();
        $changes = (int) $pdo->query('SELECT COALESCE(MAX(seq), 0) FROM sync_changes')->fetchColumn();
        out("Local: {$operations} operations ({$pending} awaiting relay), local change log at seq {$changes}");
        break;

    case 'revoke':
        $link = GatewayBridgeService::link();
        if ($link === null) {
            fail('No active link to revoke.');
        }
        [$status, $body] = cloudCall(
            rtrim((string) $link['cloud_url'], '/') . '/api/v1/auth/logout',
            'POST',
            [],
            (string) $link['token']
        );
        if ($status === 200 && !empty($body['ok'])) {
            out('Cloud device registration revoked.');
        } else {
            out('Cloud revoke unreachable or refused (HTTP ' . $status . '); disabling the local link anyway.');
        }
        $link['enabled'] = false;
        $link['token'] = '';
        writeLink($configFile, $link);
        out('Local link disabled. The replica remains readable offline; nothing further syncs.');
        break;

    default:
        out('Nizam gateway CLI. Commands: provision, sync [--loop=N] [--force-reference], status, revoke.');
        out('See docs/gateway-architecture.md.');
        exit($command === 'help' ? 0 : 1);
}