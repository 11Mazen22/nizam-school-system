<?php

declare(strict_types=1);

/**
 * Gateway bridge acceptance (migration 122 + /api/v1/sync/{reference,entity,relay}).
 *
 * Runs TWO real instances: the cloud (the live dev server/database) and a
 * school-local gateway (a fresh database + its own PHP server + its own data
 * path). The suite provisions the gateway through the real CLI, replicates
 * the school, exercises LAN device sync against the gateway while the bridge
 * is idle, then relays and reconciles -- including permission revocation,
 * conflict resolution propagation and password-reset epoch propagation.
 *
 * Every cloud fixture (fixture role/member, devices, probe attendance,
 * operations) is removed and the change log rewound at the end; the gateway
 * database, data path and server are destroyed.
 *
 * Usage: php tests/gateway-bridge.php [--base=http://127.0.0.1:8093]
 *          [--user=admin] [--password=...] [--gw-port=8094]
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Database;
use App\Services\MigrationService;
use App\Services\PasswordHasher;

$base = 'http://127.0.0.1:8093';
$user = 'admin';
$password = 'HttpSuite!2026';
$gwPort = 8094;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--base=')) $base = rtrim(substr($arg, 7), '/');
    if (str_starts_with($arg, '--user=')) $user = substr($arg, 7);
    if (str_starts_with($arg, '--password=')) $password = substr($arg, 11);
    if (str_starts_with($arg, '--gw-port=')) $gwPort = (int) substr($arg, 10);
}
$gwBase = "http://127.0.0.1:{$gwPort}";
$gwDb = 'nizam_gateway_test';
$gwData = dirname(__DIR__) . '/storage/tmp/gw-data';

$passed = 0;
$failed = 0;
function gwCheck(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  ok    {$label}\n";
    } else {
        $failed++;
        echo '  FAIL  ' . $label . ($detail !== '' ? " -- {$detail}" : '') . "\n";
    }
}

function uuidv4(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/** @return array{0:int, 1:?array<string,mixed>} */
function http(string $method, string $path, array $opts = [], ?string $overrideBase = null): array
{
    global $base;
    $ch = curl_init(($overrideBase ?? $base) . $path);
    $headers = ['Accept: application/json'];
    if (!empty($opts['bearer'])) {
        $headers[] = 'Authorization: Bearer ' . $opts['bearer'];
    }
    if (isset($opts['json'])) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($opts['json'], JSON_UNESCAPED_UNICODE));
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
    return [$status, json_decode((string) $body, true)];
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        is_dir($path) ? rrmdir($path) : @unlink($path);
    }
    @rmdir($dir);
}

$pdo = Database::connection();
$startSeq = (int) $pdo->query('SELECT COALESCE(MAX(seq),0) FROM sync_changes')->fetchColumn();
$server = null;
$gwPdo = null;
$fixtureRoleId = null;
$teacherId = null;
$teacherName = 'gw-test-teacher';
$uidTeacher = uuidv4();
$uidAdmin = uuidv4();
$opIds = [];
$probeDates = ['2099-07-01', '2099-07-02', '2099-07-03'];
$gatewayUid = null;

/** Run the gateway CLI against the gateway data path. @return array{0:int,1:string} */
function gwCli(string $arguments): array
{
    global $gwData;
    putenv('NIZAM_DATA_PATH=' . $gwData);
    $output = [];
    $code = 0;
    exec('"' . PHP_BINARY . '" "' . dirname(__DIR__) . '/database/gateway.php" ' . $arguments . ' 2>&1', $output, $code);
    putenv('NIZAM_DATA_PATH');
    return [$code, implode("\n", $output)];
}

/** One bridge pass; returns the decoded summary. */
function gwSync(bool $forceReference = false): array
{
    [$code, $out] = gwCli('sync' . ($forceReference ? ' --force-reference' : ''));
    $json = substr($out, (int) strpos($out, '{'));
    $summary = json_decode($json, true);
    return is_array($summary) ? $summary : ['error' => "cli_exit={$code}: {$out}"];
}

echo "Gateway bridge acceptance\n" . str_repeat('=', 60) . "\n";

try {
    // ---------------------------------------------------------- setup
    $root = new PDO('mysql:host=127.0.0.1;port=3319', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $root->exec("DROP DATABASE IF EXISTS {$gwDb}");
    $root->exec("CREATE DATABASE {$gwDb} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    rrmdir($gwData);
    mkdir($gwData . '/config', 0777, true);
    mkdir($gwData . '/storage/logs', 0777, true);
    file_put_contents($gwData . '/config/config.php', "<?php\nreturn " . var_export([
        'host' => '127.0.0.1', 'port' => 3319, 'database' => $gwDb,
        'username' => 'root', 'password' => '', 'charset' => 'utf8mb4',
    ], true) . ";\n");
    $gwPdo = new PDO("mysql:host=127.0.0.1;port=3319;dbname={$gwDb};charset=utf8mb4", 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $gwPdo->exec("SET time_zone = '" . (new DateTimeImmutable('now'))->format('P') . "'");
    $migration = (new MigrationService())->run($gwPdo, dirname(__DIR__) . '/database/migrations');
    if ($migration['failure'] !== null) {
        throw new RuntimeException('Gateway migrations failed: ' . json_encode($migration['failure']));
    }

    $server = proc_open(
        '"' . PHP_BINARY . '" -S 127.0.0.1:' . $gwPort . ' -t public public/index.php',
        [0 => ['pipe', 'r'], 1 => ['file', $gwData . '/server.log', 'w'], 2 => ['file', $gwData . '/server.log', 'w']],
        $pipes,
        dirname(__DIR__),
        array_merge(getenv(), ['NIZAM_DATA_PATH' => $gwData])
    );
    if ($server === false) {
        throw new RuntimeException('Could not start the gateway server (port ' . $gwPort . ' busy?)');
    }
    $ready = false;
    for ($i = 0; $i < 30; $i++) {
        $probe = @curl_init($gwBase . '/login');
        curl_setopt_array($probe, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2]);
        curl_exec($probe);
        $code = (int) curl_getinfo($probe, CURLINFO_RESPONSE_CODE);
        curl_close($probe);
        if ($code > 0) {
            $ready = true;
            break;
        }
        usleep(300000);
    }
    if (!$ready) {
        $log = is_file($gwData . '/server.log') ? file_get_contents($gwData . '/server.log') : '(no server.log)';
        copy($gwData . '/server.log', dirname(__DIR__) . '/storage/tmp/gw-server-fail.log');
        throw new RuntimeException('Gateway server did not start. server.log: ' . substr((string) $log, 0, 2000));
    }

    // Cloud fixtures: a dedicated role (copy of teacher grants) and member,
    // so revoking a permission never touches the real teacher role.
    $fixtureRoleId = Database::insert($pdo, 'INSERT INTO roles (code, name_en, name_ar) VALUES (:code, :en, :ar)', [
        'code' => 'gw-test-role', 'en' => 'Gateway Test', 'ar' => 'اختبار البوابة',
    ]);
    $pdo->exec("INSERT INTO role_permissions (role_id, permission_id)
                SELECT {$fixtureRoleId}, permission_id FROM role_permissions
                WHERE role_id = (SELECT id FROM roles WHERE code = 'teacher')");
    $hash = PasswordHasher::hash('GwTest!2026');
    $pdo->exec("INSERT INTO users (username, password_hash, full_name, role_id, school_id, is_active, activated_at)
                VALUES ({$pdo->quote($teacherName)}, {$pdo->quote($hash)}, 'Gateway Test Teacher', {$fixtureRoleId}, 1, 1, CURRENT_TIMESTAMP)");
    $teacherId = (int) $pdo->lastInsertId();

    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $teacherName, 'password' => 'GwTest!2026',
        'device_uid' => $uidTeacher, 'device_name' => 'GW test teacher device', 'platform' => 'android',
    ]]);
    $teacherToken = (string) ($body['token'] ?? '');
    gwCheck($st === 200 && $teacherToken !== '', 'Fixture teacher registered a cloud device');

    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $user, 'password' => $password,
        'device_uid' => $uidAdmin, 'device_name' => 'GW test admin device', 'platform' => 'android',
    ]]);
    $adminToken = (string) ($body['token'] ?? '');
    gwCheck($st === 200 && $adminToken !== '', 'Admin registered a second LAN device');

    // ------------------------------------------------------- provision
    // Manual double-quoting: Windows escapeshellarg strips '!' from passwords.
    [$code, $out] = gwCli('provision --cloud=' . $base . ' --username=' . $user
        . ' --password="' . $password . '" --name="Gateway acceptance"');
    gwCheck($code === 0, 'Provision CLI succeeds', $out);
    $link = is_file($gwData . '/config/gateway.php') ? require $gwData . '/config/gateway.php' : [];
    $gatewayUid = (string) ($link['device_uid'] ?? '');
    gwCheck(!empty($link['enabled']) && preg_match('/^[0-9a-f]{64}$/', (string) ($link['token'] ?? '')) === 1,
        'Link file holds the one-time bearer token');

    $cloudStudents = (int) $pdo->query('SELECT COUNT(*) FROM students WHERE school_id = 1')->fetchColumn();
    $gwStudents = (int) $gwPdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
    gwCheck($gwStudents === $cloudStudents && $gwStudents > 0, 'Replica holds every school student', "gw={$gwStudents} cloud={$cloudStudents}");
    $gwSensitive = (int) $gwPdo->query('SELECT COUNT(*) FROM students WHERE national_id IS NOT NULL OR phone IS NOT NULL')->fetchColumn();
    gwCheck($gwSensitive === 0, 'Sensitive roster fields never reach the replica');
    $cloudHash = (string) $pdo->query("SELECT password_hash FROM users WHERE id = {$teacherId}")->fetchColumn();
    $gwHash = (string) $gwPdo->query("SELECT password_hash FROM users WHERE username = " . $gwPdo->quote($teacherName))->fetchColumn();
    gwCheck($gwHash === $cloudHash && $gwHash !== '', 'Member password HASH replicated (never plaintext)');
    $gwDigest = $gwPdo->query("SELECT token_digest FROM sync_devices WHERE device_uid = " . $gwPdo->quote($uidTeacher))->fetchColumn();
    gwCheck($gwDigest === hash('sha256', $teacherToken), 'Device registrations replicated digest-only');

    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $teacherName, 'password' => 'GwTest!2026', 'device_uid' => uuidv4(), 'platform' => 'android',
    ]], $gwBase);
    gwCheck($st === 403 && ($body['error'] ?? '') === 'gateway_mode', 'Gateway refuses new device registration (provision via cloud only)');

    // ----------------------------------------------------------- guards
    [$st, ] = http('GET', '/api/v1/sync/reference', ['bearer' => $teacherToken]);
    gwCheck($st === 403, 'Reference door refuses a non-gateway device');
    [$st, ] = http('GET', '/api/v1/sync/pull?mode=full&since=0', ['bearer' => $teacherToken]);
    gwCheck($st === 403, 'Full pull refuses a non-gateway device');
    [$st, ] = http('GET', '/api/v1/sync/entity?type=students&id=1', ['bearer' => $teacherToken]);
    gwCheck($st === 403, 'Entity door refuses a non-gateway device');
    [$st, ] = http('GET', '/api/v1/sync/reference');
    gwCheck($st === 401, 'Reference door refuses anonymous callers');

    // ------------------------------------------------- LAN sync (offline)
    [$st, $body] = http('GET', '/api/v1/sync/pull?since=0&limit=50', ['bearer' => $teacherToken], $gwBase);
    gwCheck($st === 200 && count($body['changes'] ?? []) > 0, 'LAN device pulls from the gateway\'s own change log');

    $enroll = $pdo->query("SELECT e.student_id, e.class_id, e.academic_year_id
                           FROM student_enrollments e JOIN academic_years y ON y.id = e.academic_year_id
                           WHERE e.class_id IS NOT NULL AND y.is_closed = 0 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($enroll === false) {
        throw new RuntimeException('No open-year enrollment to record against');
    }
    $attPayload = [
        'academic_year_id' => (int) $enroll['academic_year_id'],
        'class_id' => (int) $enroll['class_id'],
        'student_id' => (int) $enroll['student_id'],
        'status' => 'absent',
        'notes' => 'gateway acceptance probe',
    ];
    $opRelay = uuidv4();
    $opIds[] = $opRelay;
    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $teacherToken, 'json' => ['operations' => [
        ['operation_id' => $opRelay, 'action' => 'attendance.record', 'payload' => ['record_date' => '2099-07-01'] + $attPayload],
    ]]], $gwBase);
    $localStatus = (string) ($body['results'][0]['status'] ?? '');
    $dateQuoted = $gwPdo->quote('2099-07-01');
    $gwRow = $gwPdo->query("SELECT COUNT(*) FROM attendance_records WHERE student_id = {$attPayload['student_id']} AND record_date = {$dateQuoted}")->fetchColumn();
    $cloudRow = (int) $pdo->query("SELECT COUNT(*) FROM attendance_records WHERE student_id = {$attPayload['student_id']} AND record_date = {$dateQuoted}")->fetchColumn();
    gwCheck($localStatus === 'accepted' && (int) $gwRow === 1 && $cloudRow === 0,
        'Offline operation accepted locally, not yet on the cloud');

    [$st, $body] = http('GET', '/api/v1/sync/pull?since=0&limit=500', ['bearer' => $adminToken], $gwBase);
    $shared = false;
    $since = 0;
    for ($page = 0; $page < 40; $page++) {
        foreach ($body['changes'] ?? [] as $change) {
            if (($change['entity_type'] ?? '') === 'attendance_records'
                && (string) ($change['payload']['record_date'] ?? '') === '2099-07-01') {
                $shared = true;
                break 2;
            }
        }
        if (empty($body['has_more'])) {
            break;
        }
        $since = (int) $body['scanned_through'];
        [$st, $body] = http('GET', "/api/v1/sync/pull?since={$since}&limit=500", ['bearer' => $adminToken], $gwBase);
    }
    gwCheck($shared, 'A second LAN device sees the shared offline write');

    // ------------------------------------------------------------ relay
    $summary = gwSync();
    $cloudRow = (int) $pdo->query("SELECT COUNT(*) FROM attendance_records WHERE student_id = {$attPayload['student_id']} AND record_date = {$dateQuoted}")->fetchColumn();
    $opRow = $gwPdo->query("SELECT status, relayed_at FROM sync_operations WHERE operation_id = " . $gwPdo->quote($opRelay))->fetch(PDO::FETCH_ASSOC);
    gwCheck(($summary['error'] ?? null) === null && $cloudRow === 1
        && ($opRow['status'] ?? '') === 'accepted' && ($opRow['relayed_at'] ?? null) !== null,
        'Relay delivers the operation to the cloud under its original owner', json_encode($summary));
    $cloudOp = $pdo->query("SELECT user_id FROM sync_operations WHERE operation_id = " . $pdo->quote($opRelay))->fetchColumn();
    gwCheck((int) $cloudOp === $teacherId, 'Cloud ledger attributes the operation to the member, not the gateway');

    // ------------------------------------------- revocation reconciliation
    $opRevoke = uuidv4();
    $opIds[] = $opRevoke;
    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $teacherToken, 'json' => ['operations' => [
        ['operation_id' => $opRevoke, 'action' => 'attendance.record', 'payload' => ['record_date' => '2099-07-02'] + $attPayload],
    ]]], $gwBase);
    gwCheck(($body['results'][0]['status'] ?? '') === 'accepted', 'Second offline operation accepted locally');
    $attPermId = (int) $pdo->query("SELECT id FROM permissions WHERE code = 'attendance.manage'")->fetchColumn();
    $pdo->exec("DELETE FROM role_permissions WHERE role_id = {$fixtureRoleId} AND permission_id = {$attPermId}");
    $summary = gwSync();
    $opRow = $gwPdo->query("SELECT status, result FROM sync_operations WHERE operation_id = " . $gwPdo->quote($opRevoke))->fetch(PDO::FETCH_ASSOC);
    $gwRow = (int) $gwPdo->query("SELECT COUNT(*) FROM attendance_records WHERE student_id = {$attPayload['student_id']} AND record_date = '2099-07-02'")->fetchColumn();
    $cloudRow = (int) $pdo->query("SELECT COUNT(*) FROM attendance_records WHERE student_id = {$attPayload['student_id']} AND record_date = '2099-07-02'")->fetchColumn();
    gwCheck(($opRow['status'] ?? '') === 'rejected' && $gwRow === 0 && $cloudRow === 0,
        'Cloud revocation rejects the relay and undoes the provisional local row', json_encode($opRow));
    $pdo->exec("INSERT INTO role_permissions (role_id, permission_id) VALUES ({$fixtureRoleId}, {$attPermId})");

    // ------------------------------------- conflict + resolution propagation
    $opCloud = uuidv4();
    $opIds[] = $opCloud;
    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $adminToken, 'json' => ['operations' => [
        ['operation_id' => $opCloud, 'action' => 'attendance.record',
         'payload' => ['record_date' => '2099-07-03', 'status' => 'present'] + $attPayload],
    ]]]);
    gwCheck(($body['results'][0]['status'] ?? '') === 'accepted', 'Cloud records the competing mark');
    gwSync();
    $opConflict = uuidv4();
    $opIds[] = $opConflict;
    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $teacherToken, 'json' => ['operations' => [
        ['operation_id' => $opConflict, 'action' => 'attendance.record', 'payload' => ['record_date' => '2099-07-03'] + $attPayload],
    ]]], $gwBase);
    gwCheck(($body['results'][0]['status'] ?? '') === 'conflicted', 'Duplicate mark conflicts on the gateway too');
    gwSync();
    $opRow = $gwPdo->query("SELECT status, conflict FROM sync_operations WHERE operation_id = " . $gwPdo->quote($opConflict))->fetch(PDO::FETCH_ASSOC);
    $conflict = json_decode((string) ($opRow['conflict'] ?? 'null'), true);
    gwCheck(($opRow['status'] ?? '') === 'conflicted' && ($conflict['reason'] ?? '') === 'already_recorded'
        && (string) ($conflict['server']['status'] ?? '') === 'present',
        'Cloud conflict verdict and server row propagate to the gateway');

    [$st, ] = http('POST', '/api/v1/sync/resolve', ['bearer' => $adminToken, 'json' => [
        'operation_id' => $opConflict, 'resolution' => 'accept_local',
    ]]);
    gwCheck($st === 200, 'Admin resolves the conflict on the cloud');
    gwSync();
    $opRow = $gwPdo->query("SELECT status FROM sync_operations WHERE operation_id = " . $gwPdo->quote($opConflict))->fetchColumn();
    $gwStatus = (string) $gwPdo->query("SELECT status FROM attendance_records WHERE student_id = {$attPayload['student_id']} AND record_date = '2099-07-03'")->fetchColumn();
    gwCheck($opRow === 'accepted' && $gwStatus === 'absent', 'Resolution propagates: gateway operation and row follow the cloud');

    // ------------------------------------------- epoch propagation (last)
    $pdo->exec("UPDATE users SET session_epoch = session_epoch + 1 WHERE id = {$teacherId}");
    gwSync(true);
    [$st, ] = http('GET', '/api/v1/sync/pull?since=0', ['bearer' => $teacherToken], $gwBase);
    gwCheck($st === 401, 'Cloud password reset (epoch bump) kills the gateway lease too');

    // ------------------------------------------------------------ cursors
    $replicated = "'" . implode("','", App\Services\SyncGatewayService::REPLICATED_ENTITIES) . "'";
    $cloudMax = (int) $pdo->query("SELECT COALESCE(MAX(seq),0) FROM sync_changes WHERE school_id = 1 AND entity_type IN ({$replicated})")->fetchColumn();
    $state = $gwPdo->query('SELECT cloud_seq FROM sync_gateway_state WHERE id = 1')->fetchColumn();
    gwCheck((int) $state === $cloudMax, 'Gateway cursor matches the cloud change log', "gw={$state} cloud={$cloudMax}");
    $owed = (int) $gwPdo->query("SELECT COUNT(*) FROM sync_operations WHERE relayed_at IS NULL")->fetchColumn();
    gwCheck($owed === 0, 'No operation remains owed to the cloud');
} catch (Throwable $e) {
    gwCheck(false, 'Suite completed without fatal error', $e->getMessage());
} finally {
    // --------------------------------------------------------- teardown
    if (is_resource($server)) {
        // On Windows proc_open runs through cmd.exe; proc_terminate would kill
        // only the wrapper and orphan the php server (holding server.log open).
        $status = proc_get_status($server);
        if (DIRECTORY_SEPARATOR === '\\' && !empty($status['pid'])) {
            exec('taskkill /F /T /PID ' . (int) $status['pid'] . ' 2>&1');
            usleep(300000);
        } else {
            proc_terminate($server);
        }
        proc_close($server);
    }
    try {
        $pdo->exec("DELETE FROM attendance_records WHERE record_date IN ('2099-07-01','2099-07-02','2099-07-03')");
        foreach ($opIds as $opId) {
            $pdo->exec('DELETE FROM sync_operations WHERE operation_id = ' . $pdo->quote($opId));
        }
        foreach ([$uidTeacher, $uidAdmin, $gatewayUid] as $uid) {
            if ($uid !== null && $uid !== '') {
                $pdo->exec('DELETE FROM sync_devices WHERE device_uid = ' . $pdo->quote($uid));
            }
        }
        if ($teacherId !== null) {
            $pdo->exec("DELETE FROM users WHERE id = {$teacherId}");
        }
        if ($fixtureRoleId !== null) {
            $pdo->exec("DELETE FROM role_permissions WHERE role_id = {$fixtureRoleId}");
            $pdo->exec("DELETE FROM roles WHERE id = {$fixtureRoleId}");
        }
        $pdo->exec("DELETE FROM sync_changes WHERE seq > {$startSeq}");
    } catch (Throwable $e) {
        echo '  (cloud cleanup warning: ' . $e->getMessage() . ")\n";
    }
    try {
        $root = new PDO('mysql:host=127.0.0.1;port=3319', 'root', '');
        $root->exec("DROP DATABASE IF EXISTS {$gwDb}");
    } catch (Throwable $e) {
        echo '  (gateway db cleanup warning: ' . $e->getMessage() . ")\n";
    }
    rrmdir($gwData);
}

echo "\n{$passed}/" . ($passed + $failed) . " passed\n";
exit($failed > 0 ? 1 : 0);