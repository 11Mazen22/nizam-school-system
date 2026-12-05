<?php

declare(strict_types=1);

/**
 * Sync engine acceptance (migration 121 + /api/v1 + /sync doors).
 *
 * Runs against a live dev server and dev database. Every fixture it creates
 * (a synthetic teacher account, one notification, probe attendance/homework/
 * announcement rows, test devices and operations) is removed at the end, and
 * the change log is rewound to its starting sequence, so the suite leaves
 * the dev installation exactly as it found it.
 *
 * Usage: php tests/sync-engine.php [--base=http://127.0.0.1:8093]
 *          [--user=admin] [--password=...]
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Database;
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
function syncCheck(bool $condition, string $label, string $detail = ''): void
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
    } elseif (isset($opts['form'])) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($opts['form']));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    if (!empty($opts['cookies'])) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $opts['cookies']);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $opts['cookies']);
    }
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$status, json_decode((string) $body, true)];
}

$pdo = Database::connection();
$startSeq = (int) $pdo->query('SELECT COALESCE(MAX(seq),0) FROM sync_changes')->fetchColumn();
$adminId = (int) $pdo->query("SELECT id FROM users WHERE username = " . $pdo->quote($user))->fetchColumn();
$cookieFile = sys_get_temp_dir() . '/nizam-sync-test-' . getmypid() . '.cookies';
@unlink($cookieFile);

$uidA = uuidv4();
$uidB = uuidv4();
$uidC = uuidv4();
$teacherUid = uuidv4();
$teacherName = 'sync-test-teacher';
$opIds = [];
$createdAttendance = [];
$createdHomework = [];
$createdAnnouncements = [];
$createdNotifications = [];
$teacherId = null;

echo "Sync engine acceptance\n" . str_repeat('=', 60) . "\n";

try {
    // ------------------------------------------------------------ login door
    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $user, 'password' => 'wrong-password-on-purpose',
        'device_uid' => $uidA, 'platform' => 'android',
    ]]);
    syncCheck($st === 401 && ($body['error'] ?? '') === 'invalid', 'Wrong password is a generic 401 invalid');

    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $user, 'password' => $password,
        'device_uid' => $uidA, 'device_name' => 'Sync test device', 'platform' => 'android',
    ]]);
    $token = $body['token'] ?? '';
    syncCheck($st === 200 && ($body['ok'] ?? false) === true, 'Mobile login succeeds');
    syncCheck(preg_match('/^[0-9a-f]{64}$/', $token) === 1, 'Device token is 256-bit hex');
    syncCheck(in_array('attendance.record', $body['lease']['operations'] ?? [], true)
        && in_array('sync.resolve', $body['lease']['operations'] ?? [], true), 'Lease lists permitted operations');
    syncCheck(($body['lease']['roles'] ?? []) === ['admin'], 'Lease carries the role snapshot');
    syncCheck(strtotime((string) ($body['lease']['expires_at'] ?? '')) > time() + 6 * 86400, 'Lease expires about 7 days out');
    $digest = hash('sha256', $token);
    $stored = $pdo->query("SELECT token_digest FROM sync_devices WHERE device_uid = " . $pdo->quote($uidA))->fetchColumn();
    syncCheck($stored === $digest, 'Only the SHA-256 digest is stored');

    // Re-registration (the UPDATE branch): same uid, same row, fresh lease
    // and a fresh token whose digest replaces the old one.
    $firstDeviceId = (int) ($body['device']['id'] ?? 0);
    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $user, 'password' => $password,
        'device_uid' => $uidA, 'device_name' => 'Sync test device v2', 'platform' => 'android',
    ]]);
    syncCheck($st === 200 && (int) ($body['device']['id'] ?? 0) === $firstDeviceId,
        'Re-registration reuses the device row', 'status=' . $st);
    $token = (string) ($body['token'] ?? $token);
    $stored = $pdo->query("SELECT token_digest FROM sync_devices WHERE device_uid = " . $pdo->quote($uidA))->fetchColumn();
    syncCheck($stored === hash('sha256', $token), 'Re-registration rotates the stored digest');

    // ------------------------------------------------------------- pull door
    [$st, ] = http('GET', '/api/v1/sync/pull?since=0');
    syncCheck($st === 401, 'Pull without a bearer token is 401');

    [$st, $body] = http('GET', '/api/v1/sync/pull?since=0&limit=500', ['bearer' => $token]);
    syncCheck($st === 200 && ($body['ok'] ?? false) === true, 'Bearer pull succeeds');
    $sequence = (int) ($body['sequence'] ?? 0);
    syncCheck($sequence >= $startSeq && $sequence > 0, 'Pull reports the school sequence');
    syncCheck(count($body['changes'] ?? []) > 0, 'Baseline backfill is visible on first pull');

    $studentChange = null;
    foreach ($body['changes'] ?? [] as $c) {
        if ($c['entity_type'] === 'students') { $studentChange = $c; break; }
    }
    syncCheck($studentChange !== null, 'Students are in the change log');
    if ($studentChange !== null) {
        $p = $studentChange['payload'];
        syncCheck(!isset($p['national_id']) && !isset($p['phone']) && !isset($p['guardian_phone'])
            && !isset($p['address']) && !isset($p['date_of_birth']) && !isset($p['religion']),
            'Student payloads exclude sensitive roster fields');
    }

    $seen = count($body['changes'] ?? []);
    $since = (int) ($body['scanned_through'] ?? 0);
    $pages = 0;
    while (($body['has_more'] ?? false) && $pages < 40) {
        [$st, $body] = http('GET', "/api/v1/sync/pull?since={$since}&limit=500", ['bearer' => $token]);
        $seen += count($body['changes'] ?? []);
        $since = (int) ($body['scanned_through'] ?? $since);
        $pages++;
    }
    $visibleTotal = (int) $pdo->query('SELECT COUNT(*) FROM sync_changes WHERE school_id = 1')->fetchColumn();
    syncCheck($seen === $visibleTotal && $seen > 0, 'Paginated pull delivers every visible change exactly once', "seen={$seen} visible={$visibleTotal}");

    // ------------------------------------------------- notification fixture
    $pdo->exec("INSERT INTO notifications (user_id, category, priority, title_en, title_ar, body_en, body_ar)
                VALUES ({$adminId}, 'system', 'normal', 'Sync test', 'اختبار المزامنة', 'probe', 'probe')");
    $notifId = (int) $pdo->lastInsertId();
    $createdNotifications[] = $notifId;

    $opRead = uuidv4();
    $opIds[] = $opRead;
    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $token, 'json' => ['operations' => [
        ['operation_id' => $opRead, 'action' => 'notification.read', 'payload' => ['notification_id' => $notifId]],
    ]]]);
    $r = $body['results'][0] ?? [];
    syncCheck($st === 200 && ($r['status'] ?? '') === 'accepted', 'notification.read accepted');
    syncCheck((int) $pdo->query("SELECT is_read FROM notifications WHERE id={$notifId}")->fetchColumn() === 1, 'Read state persisted');

    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $token, 'json' => ['operations' => [
        ['operation_id' => $opRead, 'action' => 'notification.read', 'payload' => ['notification_id' => $notifId]],
    ]]]);
    $r = $body['results'][0] ?? [];
    syncCheck(($r['status'] ?? '') === 'accepted' && ($r['replayed'] ?? false) === true, 'Replayed operation_id answered from the ledger, not re-applied');

    // ------------------------------------------------------------- attendance
    $enroll = $pdo->query("SELECT e.student_id, e.class_id, e.academic_year_id
                           FROM student_enrollments e JOIN academic_years y ON y.id = e.academic_year_id
                           WHERE e.class_id IS NOT NULL AND y.is_closed = 0 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    syncCheck($enroll !== false, 'Found a real enrollment to record against');

    $opAtt = uuidv4();
    $opIds[] = $opAtt;
    $attPayload = [
        'academic_year_id' => (int) $enroll['academic_year_id'],
        'class_id' => (int) $enroll['class_id'],
        'student_id' => (int) $enroll['student_id'],
        'record_date' => '2099-01-02',
        'status' => 'present',
        'notes' => 'sync acceptance probe',
    ];
    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $token, 'json' => ['operations' => [
        ['operation_id' => $opAtt, 'action' => 'attendance.record', 'payload' => $attPayload],
    ]]]);
    $r = $body['results'][0] ?? [];
    syncCheck(($r['status'] ?? '') === 'accepted', 'attendance.record accepted for an enrolled student');
    $attId = (int) ($r['result']['entity_id'] ?? 0);
    if ($attId > 0) $createdAttendance[] = $attId;

    $opAtt2 = uuidv4();
    $opIds[] = $opAtt2;
    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $token, 'json' => ['operations' => [
        ['operation_id' => $opAtt2, 'action' => 'attendance.record', 'payload' => ['status' => 'absent'] + $attPayload],
    ]]]);
    $r = $body['results'][0] ?? [];
    syncCheck(($r['status'] ?? '') === 'conflicted'
        && ($r['conflict']['reason'] ?? '') === 'already_recorded'
        && (string) ($r['conflict']['server']['status'] ?? '') === 'present',
        'Duplicate student/date is conflicted with the server row, never silently overwritten');
    syncCheck((string) $pdo->query("SELECT status FROM attendance_records WHERE id={$attId}")->fetchColumn() === 'present', 'Server record untouched by the conflict');

    [$st, $body] = http('POST', '/api/v1/sync/resolve', ['bearer' => $token, 'json' => [
        'operation_id' => $opAtt2, 'resolution' => 'accept_local',
    ]]);
    syncCheck($st === 200 && ($body['status'] ?? '') === 'accepted', 'settings.manage holder resolves accept_local');
    syncCheck((string) $pdo->query("SELECT status FROM attendance_records WHERE id={$attId}")->fetchColumn() === 'absent', 'Resolution applied the queued status');

    $stmt = $pdo->prepare("SELECT s.id FROM students s
                           WHERE s.id <> :enrolled
                             AND NOT EXISTS (SELECT 1 FROM student_enrollments e
                                             WHERE e.student_id = s.id AND e.class_id = :class AND e.academic_year_id = :year)
                           LIMIT 1");
    $stmt->execute(['enrolled' => (int) $enroll['student_id'], 'class' => (int) $enroll['class_id'], 'year' => (int) $enroll['academic_year_id']]);
    $otherStudent = (int) $stmt->fetchColumn();
    $opBad = uuidv4();
    $opIds[] = $opBad;
    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $token, 'json' => ['operations' => [
        ['operation_id' => $opBad, 'action' => 'attendance.record', 'payload' => ['student_id' => $otherStudent] + $attPayload],
    ]]]);
    syncCheck(($body['results'][0]['status'] ?? '') === 'rejected'
        && ($body['results'][0]['result']['error'] ?? '') === 'not_enrolled',
        'Attendance against a student not placed in that class is rejected');

    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $token, 'json' => ['operations' => [
        ['operation_id' => uuidv4(), 'action' => 'attendance.record', 'payload' => ['class_id' => 999999] + $attPayload],
    ]]]);
    syncCheck(($body['results'][0]['result']['error'] ?? '') === 'unknown_class', 'Cross-tenant/unknown class is rejected');

    // --------------------------------------------------------------- homework
    $subjectId = (int) $pdo->query("SELECT id FROM subjects WHERE school_id = 1 LIMIT 1")->fetchColumn();
    $opHw = uuidv4();
    $opIds[] = $opHw;
    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $token, 'json' => ['operations' => [
        ['operation_id' => $opHw, 'action' => 'homework.create', 'payload' => [
            'academic_year_id' => (int) $enroll['academic_year_id'],
            'class_id' => (int) $enroll['class_id'],
            'subject_id' => $subjectId,
            'title' => 'Sync acceptance homework',
            'instructions' => 'probe',
            'assigned_on' => date('Y-m-d'),
            'due_on' => date('Y-m-d', strtotime('+3 days')),
        ]],
    ]]]);
    $r = $body['results'][0] ?? [];
    syncCheck(($r['status'] ?? '') === 'accepted', 'homework.create accepted');
    $hwId = (int) ($r['result']['entity_id'] ?? 0);
    if ($hwId > 0) $createdHomework[] = $hwId;
    syncCheck($hwId > 0 && (string) $pdo->query("SELECT status FROM homework_assignments WHERE id={$hwId}")->fetchColumn() === 'draft',
        'Queued homework lands as a draft, never auto-published');

    // ----------------------------------------------------------- announcement
    $opAnn = uuidv4();
    $opIds[] = $opAnn;
    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $token, 'json' => ['operations' => [
        ['operation_id' => $opAnn, 'action' => 'announcement.create', 'payload' => [
            'title_en' => 'Sync acceptance announcement', 'title_ar' => 'إعلان اختبار المزامنة',
            'body_en' => 'probe body', 'body_ar' => 'نص الاختبار',
            'audience' => 'all', 'priority' => 'normal',
        ]],
    ]]]);
    $r = $body['results'][0] ?? [];
    syncCheck(($r['status'] ?? '') === 'accepted', 'announcement.create accepted');
    $annId = (int) ($r['result']['entity_id'] ?? 0);
    if ($annId > 0) $createdAnnouncements[] = $annId;

    $opAnnUp = uuidv4();
    $opIds[] = $opAnnUp;
    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $token, 'json' => ['operations' => [
        ['operation_id' => $opAnnUp, 'action' => 'announcement.update',
            'base_version' => '2000-01-01 00:00:00',
            'payload' => ['entity_id' => $annId, 'title_en' => 'Stale edit', 'title_ar' => 'تعديل قديم',
                'body_en' => 'probe body', 'body_ar' => 'نص الاختبار', 'audience' => 'all', 'priority' => 'normal']],
    ]]]);
    $r = $body['results'][0] ?? [];
    syncCheck(($r['status'] ?? '') === 'conflicted' && ($r['conflict']['reason'] ?? '') === 'version_mismatch',
        'Stale base_version is conflicted, not last-write-wins');

    $version = (string) $pdo->query("SELECT updated_at FROM announcements WHERE id={$annId}")->fetchColumn();
    $opAnnUp2 = uuidv4();
    $opIds[] = $opAnnUp2;
    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $token, 'json' => ['operations' => [
        ['operation_id' => $opAnnUp2, 'action' => 'announcement.update',
            'base_version' => $version,
            'payload' => ['entity_id' => $annId, 'title_en' => 'Fresh edit', 'title_ar' => 'تعديل حديث',
                'body_en' => 'probe body', 'body_ar' => 'نص الاختبار', 'audience' => 'all', 'priority' => 'normal']],
    ]]]);
    syncCheck(($body['results'][0]['status'] ?? '') === 'accepted', 'Matching base_version updates the draft');

    // ------------------------------------- limited account: lease vs reality
    $roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'teacher'")->fetchColumn();
    $hash = PasswordHasher::hash('SyncTest!2026');
    $pdo->exec("INSERT INTO users (username, password_hash, full_name, role_id, school_id, is_active, activated_at)
                VALUES ({$pdo->quote($teacherName)}, {$pdo->quote($hash)}, 'Sync Test Teacher', {$roleId}, 1, 1, CURRENT_TIMESTAMP)");
    $teacherId = (int) $pdo->lastInsertId();

    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $teacherName, 'password' => 'SyncTest!2026',
        'device_uid' => $teacherUid, 'platform' => 'android',
    ]]);
    $teacherToken = $body['token'] ?? '';
    syncCheck($st === 200 && $teacherToken !== '', 'Limited account can register a device');
    syncCheck(!in_array('announcement.create', $body['lease']['operations'] ?? [], true), 'Lease omits operations the role lacks');

    [$st, $body] = http('POST', '/api/v1/sync/push', ['bearer' => $teacherToken, 'json' => ['operations' => [
        ['operation_id' => uuidv4(), 'action' => 'announcement.create', 'payload' => [
            'title_en' => 'should never exist', 'title_ar' => 'يجب ألا يوجد',
            'body_en' => 'probe', 'body_ar' => 'probe', 'audience' => 'all', 'priority' => 'normal',
        ]],
    ]]]);
    syncCheck(($body['results'][0]['status'] ?? '') === 'rejected'
        && ($body['results'][0]['result']['error'] ?? '') === 'forbidden',
        'Push revalidates current permissions and refuses a forbidden action');

    [$st, ] = http('POST', '/api/v1/sync/resolve', ['bearer' => $teacherToken, 'json' => [
        'operation_id' => $opAtt2, 'resolution' => 'keep_server',
    ]]);
    syncCheck($st === 403, 'Conflict resolution requires settings.manage');

    $pdo->exec("UPDATE users SET session_epoch = session_epoch + 1 WHERE id = {$teacherId}");
    [$st, ] = http('GET', '/api/v1/sync/pull?since=0', ['bearer' => $teacherToken]);
    syncCheck($st === 401, 'Epoch bump (password reset) kills the device token immediately');

    // -------------------------------------------------------- session door
    [$st, $html] = http('GET', '/login', ['cookies' => $cookieFile]);
    $rawHtml = null;
    $ch = curl_init($base . '/login');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cookieFile, CURLOPT_COOKIEFILE => $cookieFile]);
    $rawHtml = (string) curl_exec($ch);
    curl_close($ch);
    preg_match('/name="_csrf_token" value="([0-9a-f]+)"/', $rawHtml, $m);
    $csrf = $m[1] ?? '';
    syncCheck($csrf !== '', 'Session door: CSRF token available on /login');

    [$st, ] = http('POST', '/login', ['cookies' => $cookieFile, 'form' => [
        'username' => $user, 'password' => $password, '_csrf_token' => $csrf,
    ]]);
    syncCheck(in_array($st, [200, 302], true), 'Session door: form login succeeds');

    [$st, $body] = http('GET', "/sync/pull?device_uid={$uidB}&since=0&limit=5", ['cookies' => $cookieFile]);
    syncCheck($st === 200 && ($body['ok'] ?? false) === true, 'Session pull auto-registers the PWA device');
    $pwaDevice = $pdo->query("SELECT platform, token_digest FROM sync_devices WHERE device_uid = " . $pdo->quote($uidB))->fetch(PDO::FETCH_ASSOC);
    syncCheck(($pwaDevice['platform'] ?? '') === 'pwa' && $pwaDevice['token_digest'] === null, 'PWA device carries no bearer token');

    $opSess = uuidv4();
    $opIds[] = $opSess;
    [$st, $body] = http('POST', '/sync/push', ['cookies' => $cookieFile, 'form' => [
        'device_uid' => $uidB,
        '_csrf_token' => $csrf,
        'operations' => json_encode([
            ['operation_id' => $opSess, 'action' => 'notification.read', 'payload' => ['notification_id' => $notifId]],
        ]),
    ]]);
    syncCheck($st === 200 && ($body['results'][0]['status'] ?? '') === 'accepted', 'Session push (form + CSRF) reaches the same engine');

    [$st, ] = http('POST', '/sync/push', ['cookies' => $cookieFile, 'form' => [
        'device_uid' => $uidB,
        'operations' => json_encode([['operation_id' => uuidv4(), 'action' => 'notification.read', 'payload' => ['notification_id' => $notifId]]]),
    ]]);
    syncCheck($st !== 200, 'Session push without CSRF is refused');

    // ------------------------------------------------------ status + logout
    [$st, $body] = http('GET', '/api/v1/sync/status', ['bearer' => $token]);
    syncCheck($st === 200 && (int) ($body['operations']['accepted'] ?? 0) >= 4, 'Status reports the device operation counts');

    [$st, $body] = http('POST', '/api/v1/auth/logout', ['bearer' => $token]);
    syncCheck($st === 200 && ($body['revoked'] ?? false) === true, 'Logout revokes the device');
    [$st, ] = http('GET', '/api/v1/sync/pull?since=0', ['bearer' => $token]);
    syncCheck($st === 401, 'Revoked token is dead');
    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $user, 'password' => $password, 'device_uid' => $uidA, 'platform' => 'android',
    ]]);
    syncCheck($st === 403 && ($body['error'] ?? '') === 'device_revoked', 'A revoked device_uid cannot be revived');
} finally {
    // ------------------------------------------------------------- cleanup
    foreach ($createdAttendance as $id) $pdo->exec("DELETE FROM attendance_records WHERE id = {$id}");
    foreach ($createdHomework as $id) $pdo->exec("DELETE FROM homework_assignments WHERE id = {$id}");
    foreach ($createdAnnouncements as $id) $pdo->exec("DELETE FROM announcements WHERE id = {$id}");
    foreach ($createdNotifications as $id) $pdo->exec("DELETE FROM notifications WHERE id = {$id}");
    foreach ([$uidA, $uidB, $uidC, $teacherUid] as $uid) {
        $pdo->exec("DELETE FROM sync_devices WHERE device_uid = " . $pdo->quote($uid));
    }
    if ($teacherId !== null) $pdo->exec("DELETE FROM users WHERE id = {$teacherId}");
    $pdo->exec("DELETE FROM sync_changes WHERE seq > {$startSeq}");
    @unlink($cookieFile);
}

echo str_repeat('=', 60) . "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);