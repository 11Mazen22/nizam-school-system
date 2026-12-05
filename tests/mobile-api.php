<?php

declare(strict_types=1);

/**
 * Mobile product API acceptance (/api/v1/me, workspace, notifications,
 * security center, devices, activation).
 *
 * Runs against a live dev server and dev database. Synthetic fixtures only
 * (two test accounts, one link to an existing student, one notification);
 * everything created is removed at the end.
 *
 * Usage: php tests/mobile-api.php [--base=http://127.0.0.1:8093]
 *          [--user=admin] [--password=...]
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Database;
use App\Repositories\NotificationRepository;
use App\Services\AccountActivationService;
use App\Services\PasswordHasher;

$base = 'http://127.0.0.1:8093';
$user = 'admin';
$password = 'HttpSuite!2026';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--base=')) $base = rtrim(substr($arg, 7), '/');
    if (str_starts_with($arg, '--user=')) $user = substr($arg, 7);
    if (str_starts_with($arg, '--password=')) $password = substr($arg, 11);
}

$passed = 0;
$failed = 0;
function mobCheck(bool $condition, string $label, string $detail = ''): void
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

/** @return array{0:int, 1:?array} */
function http(string $method, string $path, array $opts = []): array
{
    global $base;
    $ch = curl_init($base . $path);
    $headers = ['Accept: application/json'];
    if (!empty($opts['bearer'])) {
        $headers[] = 'Authorization: Bearer ' . $opts['bearer'];
    }
    if (isset($opts['json'])) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($opts['json']));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$status, json_decode((string) $body, true)];
}

$pdo = Database::connection();
$adminId = (int) $pdo->query("SELECT id FROM users WHERE username = " . $pdo->quote($user))->fetchColumn();
$studentRoleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'student'")->fetchColumn();
$linkedStudentId = (int) $pdo->query(
    'SELECT e.student_id FROM student_enrollments e JOIN academic_years y ON y.id = e.academic_year_id
     WHERE y.is_closed = 0 LIMIT 1'
)->fetchColumn();

$uidAdmin = uuidv4();
$uidStudent = uuidv4();
$uidStudent2 = uuidv4();
$uidActivate = uuidv4();
$studentName = 'mob-test-student';
$activateName = 'mob-test-activate';
$studentPassword = 'Rk8!Vn3#Qs5A';
$studentNewPassword = 'Rk8!Vn3#Qs5B';
$activatePassword = 'MobAct!2026A';
$studentUserId = null;
$activateUserId = null;
$notificationId = null;

echo "Mobile API acceptance\n" . str_repeat('=', 60) . "\n";

try {
    // ------------------------------------------------------------- fixtures
    $insertUser = $pdo->prepare(
        'INSERT INTO users (school_id, username, password_hash, full_name, role_id, is_active, activated_at, session_epoch)
         VALUES (1, :username, :hash, :name, :role, 1, :activated, 0)'
    );
    $insertUser->execute([
        'username' => $studentName,
        'hash' => PasswordHasher::hash($studentPassword),
        'name' => 'Mobile Test Student',
        'role' => $studentRoleId,
        'activated' => date('Y-m-d H:i:s'),
    ]);
    $studentUserId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO person_account_links (user_id, person_type, person_id, linked_at, linked_by)
         VALUES (:user, 'student', :person, :at, :by)"
    )->execute(['user' => $studentUserId, 'person' => $linkedStudentId, 'at' => date('Y-m-d H:i:s'), 'by' => $adminId]);

    $insertUser->execute([
        'username' => $activateName,
        'hash' => PasswordHasher::hash('Unused!Placeholder1'),
        'name' => 'Mobile Test Activate',
        'role' => $studentRoleId,
        'activated' => null,
    ]);
    $activateUserId = (int) $pdo->lastInsertId();
    $issued = (new AccountActivationService())->issue($activateUserId, $adminId);
    if (($issued['status'] ?? '') !== 'ok') {
        throw new RuntimeException('Could not issue activation fixture: ' . json_encode($issued));
    }
    $activationCode = (string) $issued['code'];

    $notificationId = (new NotificationRepository())->create(
        $studentUserId,
        'Mobile test notice',
        'إشعار اختبار',
        'Synthetic acceptance notification.',
        'إشعار قبول اصطناعي.',
        null,
        'system'
    );

    // ----------------------------------------------------------- auth door
    [$st, ] = http('GET', '/api/v1/me');
    mobCheck($st === 401, 'Anonymous me is refused');

    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $user, 'password' => $password,
        'device_uid' => $uidAdmin, 'device_name' => 'Mobile admin test', 'platform' => 'android',
    ]]);
    $adminToken = (string) ($body['token'] ?? '');
    mobCheck($st === 200 && $adminToken !== '', 'Admin mobile login succeeds');

    [$st, $body] = http('GET', '/api/v1/me', ['bearer' => $adminToken]);
    mobCheck($st === 200 && ($body['user']['username'] ?? '') === $user
        && count($body['permissions'] ?? []) > 0 && ($body['school']['id'] ?? 0) === 1,
        'me returns identity, permissions and school');

    // ------------------------------------------------------- staff workspace
    [$st, $body] = http('GET', '/api/v1/workspace', ['bearer' => $adminToken]);
    mobCheck($st === 200 && ($body['kind'] ?? '') === 'staff' && isset($body['payload']['stats']),
        'Staff workspace uses the dashboard stats service');
    [$st, $body] = http('GET', '/api/v1/workspace?kind=student', ['bearer' => $adminToken]);
    mobCheck($st === 403 && ($body['error'] ?? '') === 'forbidden_kind',
        'A kind the account has no link for is refused');

    // ----------------------------------------------------- student workspace
    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $studentName, 'password' => $studentPassword,
        'device_uid' => $uidStudent, 'device_name' => 'Mobile student test', 'platform' => 'android',
    ]]);
    $studentToken = (string) ($body['token'] ?? '');
    mobCheck($st === 200 && $studentToken !== '', 'Student mobile login succeeds');

    [$st, $body] = http('GET', '/api/v1/me', ['bearer' => $studentToken]);
    mobCheck($st === 200 && (int) ($body['identities']['student']['id'] ?? 0) === $linkedStudentId,
        'Student identity resolves from the account link, not the client');

    [$st, $body] = http('GET', '/api/v1/workspace', ['bearer' => $studentToken]);
    mobCheck($st === 200 && ($body['kind'] ?? '') === 'student'
        && is_array($body['payload']['workspace'] ?? null)
        && (int) ($body['payload']['student']['id'] ?? 0) === $linkedStudentId,
        'Student workspace is the same computed portal workspace');

    // --------------------------------------------------------- notifications
    [$st, $body] = http('GET', '/api/v1/notifications', ['bearer' => $studentToken]);
    $found = false;
    foreach ($body['notifications'] ?? [] as $n) {
        if ((int) ($n['id'] ?? 0) === $notificationId) {
            $found = true;
        }
    }
    mobCheck($st === 200 && $found && (int) ($body['unread'] ?? 0) >= 1, 'Own notifications arrive with unread count');

    [$st, $body] = http('POST', '/api/v1/notifications/read', ['bearer' => $studentToken, 'json' => ['id' => $notificationId]]);
    mobCheck($st === 200, 'Mark one read succeeds');
    [$st, ] = http('POST', '/api/v1/notifications/read', ['bearer' => $studentToken, 'json' => ['id' => $notificationId + 100000]]);
    mobCheck($st === 404, 'Marking a foreign notification read is refused');
    [$st, $body] = http('POST', '/api/v1/notifications/read', ['bearer' => $studentToken, 'json' => ['all' => true]]);
    mobCheck($st === 200 && (int) ($body['unread'] ?? -1) === 0, 'Mark all read clears the unread count');

    // ------------------------------------------------------- security center
    [$st, $body] = http('GET', '/api/v1/security', ['bearer' => $studentToken]);
    mobCheck($st === 200 && (int) ($body['active_codes'] ?? -1) === 0 && (int) ($body['set_size'] ?? 0) === 10,
        'Security center reports recovery-code health');

    [$st, $body] = http('POST', '/api/v1/security/recovery-codes', ['bearer' => $studentToken, 'json' => ['current_password' => 'wrong-on-purpose']]);
    mobCheck($st === 403, 'Recovery-code replacement demands the current password');

    [$st, $body] = http('POST', '/api/v1/security/recovery-codes', ['bearer' => $studentToken, 'json' => ['current_password' => $studentPassword]]);
    $codes = $body['codes'] ?? [];
    mobCheck($st === 200 && count($codes) === 10, 'Recovery codes issued once, ten per set');
    $stored = $pdo->prepare('SELECT code_digest FROM account_recovery_codes WHERE user_id = :user');
    $stored->execute(['user' => $studentUserId]);
    $hashes = $stored->fetchAll(PDO::FETCH_COLUMN);
    $plaintextLeak = false;
    foreach ($codes as $code) {
        foreach ($hashes as $hash) {
            if (str_contains((string) $hash, (string) $code)) {
                $plaintextLeak = true;
            }
        }
    }
    $allDigests = true;
    foreach ($hashes as $hash) {
        if (preg_match('/^[0-9a-f]{64}$/', (string) $hash) !== 1) {
            $allDigests = false;
        }
    }
    mobCheck(count($hashes) === 10 && !$plaintextLeak && $allDigests, 'Only hashes are stored, never plaintext codes');

    // ------------------------------------------------------- password change
    [$st, ] = http('POST', '/api/v1/security/password', ['bearer' => $studentToken, 'json' => [
        'current_password' => 'wrong-on-purpose', 'password' => $studentNewPassword, 'password_confirm' => $studentNewPassword,
    ]]);
    mobCheck($st === 403, 'Password change demands the current password');

    [$st, $body] = http('POST', '/api/v1/security/password', ['bearer' => $studentToken, 'json' => [
        'current_password' => $studentPassword, 'password' => $studentNewPassword, 'password_confirm' => $studentNewPassword,
    ]]);
    $rotatedToken = (string) ($body['token'] ?? '');
    mobCheck($st === 200 && $rotatedToken !== '' && $rotatedToken !== $studentToken,
        'Password change rotates this device token');
    [$st, ] = http('GET', '/api/v1/me', ['bearer' => $studentToken]);
    mobCheck($st === 401, 'The pre-change token is dead (epoch bump)');
    [$st, $body] = http('GET', '/api/v1/me', ['bearer' => $rotatedToken]);
    mobCheck($st === 200, 'The rotated token keeps the holder signed in');
    $studentToken = $rotatedToken;

    // ------------------------------------------------------ device management
    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $studentName, 'password' => $studentNewPassword,
        'device_uid' => $uidStudent2, 'device_name' => 'Second student device', 'platform' => 'android',
    ]]);
    $studentToken2 = (string) ($body['token'] ?? '');
    mobCheck($st === 200 && $studentToken2 !== '', 'Second device registers');

    [$st, $body] = http('GET', '/api/v1/devices', ['bearer' => $studentToken]);
    $current = null;
    $other = null;
    foreach ($body['devices'] ?? [] as $d) {
        if (!empty($d['current'])) {
            $current = (int) $d['id'];
        } elseif ($d['revoked_at'] === null) {
            $other = (int) $d['id'];
        }
    }
    mobCheck($st === 200 && $current !== null && $other !== null, 'Device list marks the current device');

    [$st, $body] = http('POST', '/api/v1/devices/revoke', ['bearer' => $studentToken, 'json' => ['device_id' => $current]]);
    mobCheck($st === 400 && ($body['error'] ?? '') === 'current_device', 'Revoking the current device is refused (use logout)');
    [$st, $body] = http('POST', '/api/v1/devices/revoke', ['bearer' => $studentToken, 'json' => ['device_id' => $other]]);
    mobCheck($st === 200 && ($body['revoked'] ?? false) === true, 'Own other device can be revoked');
    [$st, ] = http('GET', '/api/v1/me', ['bearer' => $studentToken2]);
    mobCheck($st === 401, 'The revoked device token is dead');

    // ------------------------------------------------------------- activation
    [$st, $body] = http('POST', '/api/v1/auth/activate', ['json' => [
        'code' => 'WRONG-CODE-0000', 'password' => $activatePassword, 'password_confirm' => $activatePassword,
        'device_uid' => $uidActivate, 'platform' => 'android',
    ]]);
    mobCheck($st === 400, 'A wrong activation code is refused');
    [$st, $body] = http('POST', '/api/v1/auth/activate', ['json' => [
        'code' => $activationCode, 'password' => 'weak', 'password_confirm' => 'weak',
        'device_uid' => $uidActivate, 'platform' => 'android',
    ]]);
    mobCheck($st === 400 && str_starts_with((string) ($body['error'] ?? ''), 'policy:'),
        'The holder chooses a policy-strong password');
    [$st, $body] = http('POST', '/api/v1/auth/activate', ['json' => [
        'code' => $activationCode, 'password' => $activatePassword, 'password_confirm' => $activatePassword,
        'device_uid' => $uidActivate, 'device_name' => 'Activation test', 'platform' => 'android',
    ]]);
    mobCheck($st === 200 && ($body['token'] ?? '') !== '' && count($body['recovery_codes'] ?? []) === 10,
        'Activation completes with device token and one-time recovery codes');
    $activatedAt = $pdo->query("SELECT activated_at FROM users WHERE id = {$activateUserId}")->fetchColumn();
    mobCheck(!empty($activatedAt), 'The account is now activated');
    [$st, ] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $activateName, 'password' => $activatePassword,
        'device_uid' => uuidv4(), 'platform' => 'android',
    ]]);
    mobCheck($st === 200, 'The chosen password signs in afterwards');
} catch (Throwable $e) {
    mobCheck(false, 'Suite completed without fatal error', $e->getMessage());
} finally {
    // ------------------------------------------------------------- teardown
    try {
        foreach ([$studentUserId, $activateUserId] as $uid) {
            if ($uid === null) {
                continue;
            }
            $pdo->exec("DELETE FROM account_recovery_codes WHERE user_id = {$uid}");
            $pdo->exec("DELETE FROM account_activation_tokens WHERE user_id = {$uid}");
            $pdo->exec("DELETE FROM notifications WHERE user_id = {$uid}");
            $pdo->exec("DELETE FROM person_account_links WHERE user_id = {$uid}");
            $pdo->exec("DELETE FROM sync_devices WHERE user_id = {$uid}");
            $pdo->exec("DELETE FROM users WHERE id = {$uid}");
        }
        foreach ([$uidAdmin, $uidStudent, $uidStudent2, $uidActivate] as $uid) {
            $pdo->exec("DELETE FROM sync_devices WHERE device_uid = " . $pdo->quote($uid));
        }
    } catch (Throwable $e) {
        echo '  (cleanup warning: ' . $e->getMessage() . ")\n";
    }
}

echo "\n{$passed}/" . ($passed + $failed) . " passed\n";
exit($failed > 0 ? 1 : 0);