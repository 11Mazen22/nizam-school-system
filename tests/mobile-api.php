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
$teacherRoleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'teacher'")->fetchColumn();
$enrollment = $pdo->query(
    'SELECT e.student_id, e.class_id, e.academic_year_id FROM student_enrollments e
     JOIN academic_years y ON y.id = e.academic_year_id
     WHERE y.is_closed = 0 AND e.status = \'active\' AND e.class_id IS NOT NULL LIMIT 1'
)->fetch(PDO::FETCH_ASSOC);
if ($enrollment === false) {
    fwrite(STDERR, "No active enrollment to build the review fixture from.\n");
    exit(2);
}
$linkedStudentId = (int) $enrollment['student_id'];
$classId = (int) $enrollment['class_id'];
$yearId = (int) $enrollment['academic_year_id'];
$subjectId = (int) $pdo->query('SELECT id FROM subjects WHERE is_active = 1 LIMIT 1')->fetchColumn();

$uidAdmin = uuidv4();
$uidStudent = uuidv4();
$uidStudent2 = uuidv4();
$uidActivate = uuidv4();
$uidTeacher = uuidv4();
$uidOfficer = uuidv4();
$studentName = 'mob-test-student';
$activateName = 'mob-test-activate';
$officerName = 'mob-test-officer';
$studentPassword = 'Rk8!Vn3#Qs5A';
$studentNewPassword = 'Rk8!Vn3#Qs5B';
$activatePassword = 'MobAct!2026A';
$studentUserId = null;
$activateUserId = null;
$officerUserId = null;
$notificationId = null;
$teacherUserId = null;
$teacherId = null;
$assignmentId = null;
$applicationId = null;
$invoiceId = null;
$recoveryRequestIds = [];
$gradeId = (int) $pdo->query('SELECT id FROM grades ORDER BY id LIMIT 1')->fetchColumn();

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

    // A real teacher identity owning one published assignment, so the review
    // queue and sheet can be exercised end to end.
    $pdo->prepare(
        "INSERT INTO teachers (school_id, teacher_code, full_name, status, created_at, updated_at)
         VALUES (1, :code, :name, 'active', :created, :updated)"
    )->execute([
        'code' => 'MOBTST',
        'name' => 'Mobile Test Teacher',
        'created' => date('Y-m-d H:i:s'),
        'updated' => date('Y-m-d H:i:s'),
    ]);
    $teacherId = (int) $pdo->lastInsertId();

    $insertUser->execute([
        'username' => 'mob-test-teacher',
        'hash' => PasswordHasher::hash($studentPassword),
        'name' => 'Mobile Test Teacher',
        'role' => $teacherRoleId,
        'activated' => date('Y-m-d H:i:s'),
    ]);
    $teacherUserId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO person_account_links (user_id, person_type, person_id, linked_at, linked_by)
         VALUES (:user, 'teacher', :person, :at, :by)"
    )->execute(['user' => $teacherUserId, 'person' => $teacherId, 'at' => date('Y-m-d H:i:s'), 'by' => $adminId]);

    $pdo->prepare(
        "INSERT INTO homework_assignments
            (academic_year_id, term_id, class_id, subject_id, teacher_id, title, instructions,
             homework_type, assigned_on, due_on, status, max_score, created_by, created_at, updated_at)
         VALUES (:year, NULL, :class, :subject, :teacher, :title, NULL,
                 'written', :assigned, :due, 'published', 20.00, :by, :created, :updated)"
    )->execute([
        'year' => $yearId,
        'class' => $classId,
        'subject' => $subjectId,
        'teacher' => $teacherId,
        'title' => 'Mobile review fixture',
        'assigned' => date('Y-m-d', strtotime('-3 days')),
        'due' => date('Y-m-d', strtotime('-1 day')),
        'by' => $adminId,
        'created' => date('Y-m-d H:i:s'),
        'updated' => date('Y-m-d H:i:s'),
    ]);
    $assignmentId = (int) $pdo->lastInsertId();

    // One admissions file in the office queue, one invoice on the books and a
    // second officer identity (verification and approval must be two people).
    $pdo->prepare(
        "INSERT INTO admissions_applications
            (application_number, applicant_name, gender, date_of_birth, grade_id, academic_year_id,
             guardian_name, guardian_phone, guardian_email, guardian_relationship, status, created_at, updated_at)
         VALUES ('MOB-APP-9001', 'Mobile Test Applicant', 'm', '2014-05-01', :grade, :year,
             'Mobile Test Guardian', '+201000009001', NULL, 'father', 'inquiry', NOW(), NOW())"
    )->execute(['grade' => $gradeId, 'year' => $yearId]);
    $applicationId = (int) $pdo->lastInsertId();

    $invoiceId = (new \App\Repositories\FinanceRepository())->createInvoice([
        'invoice_number' => 'MOBTINV-9001',
        'student_id' => $linkedStudentId,
        'academic_year_id' => $yearId,
        'title' => 'Mobile finance fixture',
        'total_amount' => 500.00,
        'discount_amount' => 0.00,
        'due_date' => date('Y-m-d', strtotime('+7 days')),
    ]);

    $adminRoleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'admin'")->fetchColumn();
    $insertUser->execute([
        'username' => $officerName,
        'hash' => PasswordHasher::hash($studentPassword),
        'name' => 'Mobile Test Officer',
        'role' => $adminRoleId,
        'activated' => date('Y-m-d H:i:s'),
    ]);
    $officerUserId = (int) $pdo->lastInsertId();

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

    // -------------------------------------------------- homework review queue
    [$st, ] = http('GET', '/api/v1/homework/queue');
    mobCheck($st === 401, 'Anonymous homework queue is refused');

    [$st, $body] = http('GET', '/api/v1/homework/queue', ['bearer' => $studentToken]);
    mobCheck($st === 403, 'A learner has no homework review queue');

    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => 'mob-test-teacher', 'password' => $studentPassword,
        'device_uid' => $uidTeacher, 'device_name' => 'Mobile teacher test', 'platform' => 'android',
    ]]);
    $teacherToken = (string) ($body['token'] ?? '');
    mobCheck($st === 200 && $teacherToken !== '', 'Teacher mobile login succeeds');

    [$st, $body] = http('GET', '/api/v1/homework/queue', ['bearer' => $teacherToken]);
    $queueIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $body['assignments'] ?? []);
    $queueRow = null;
    foreach ($body['assignments'] ?? [] as $row) {
        if ((int) $row['id'] === $assignmentId) {
            $queueRow = $row;
        }
    }
    mobCheck($st === 200 && in_array($assignmentId, $queueIds, true)
        && (int) ($queueRow['unreviewed'] ?? 0) > 0,
        'The teacher sees their own unreviewed homework with a real count');

    [$st, $body] = http('GET', "/api/v1/homework/{$assignmentId}/review", ['bearer' => $teacherToken]);
    $rosterIds = array_map(static fn (array $row): int => (int) ($row['student_id'] ?? 0), $body['rows'] ?? []);
    $fixtureRow = null;
    foreach ($body['rows'] ?? [] as $row) {
        if ((int) $row['student_id'] === $linkedStudentId) {
            $fixtureRow = $row;
        }
    }
    mobCheck($st === 200 && in_array($linkedStudentId, $rosterIds, true)
        && ($fixtureRow['status'] ?? '') === 'pending' && count($rosterIds) > 0,
        'The review sheet carries the real class roster, unreviewed');

    [$st, $body] = http('POST', "/api/v1/homework/{$assignmentId}/review", ['bearer' => $teacherToken, 'json' => [
        'rows' => [['student_id' => 999999, 'status' => 'submitted']],
    ]]);
    mobCheck($st === 422 && ($body['error'] ?? '') === 'student',
        'An off-roster learner is refused by the shared homework rules');

    [$st, $body] = http('POST', "/api/v1/homework/{$assignmentId}/review", ['bearer' => $teacherToken, 'json' => [
        'rows' => [['student_id' => $linkedStudentId, 'status' => 'submitted', 'score' => '25']],
    ]]);
    mobCheck($st === 422 && ($body['error'] ?? '') === 'score_range',
        'A score above the assignment maximum is refused');

    $reviewRows = [];
    foreach ($rosterIds as $sid) {
        $reviewRows[] = ['student_id' => $sid, 'status' => 'submitted', 'score' => '18', 'feedback' => 'Reviewed on Android'];
    }
    [$st, $body] = http('POST', "/api/v1/homework/{$assignmentId}/review", ['bearer' => $teacherToken, 'json' => [
        'rows' => $reviewRows,
    ]]);
    mobCheck($st === 200 && (int) ($body['summary']['pending'] ?? -1) === 0
        && (int) ($body['summary']['submitted'] ?? 0) === count($rosterIds),
        'The whole roster can be reviewed in one authoritative call');

    [$st, $body] = http('GET', '/api/v1/homework/queue', ['bearer' => $teacherToken]);
    $stillQueued = false;
    foreach ($body['assignments'] ?? [] as $row) {
        if ((int) $row['id'] === $assignmentId) {
            $stillQueued = true;
        }
    }
    mobCheck($st === 200 && !$stillQueued, 'A fully reviewed assignment leaves the queue');

    [$st, $body] = http('GET', "/api/v1/homework/{$assignmentId}/review?locale=ar", ['bearer' => $teacherToken]);
    mobCheck($st === 200 && (string) ($body['assignment']['subject'] ?? '') !== '',
        'The sheet is readable in Arabic and carries the localized subject');

    [$st, $body] = http('GET', "/api/v1/homework/{$assignmentId}/review", ['bearer' => $studentToken]);
    mobCheck($st === 403, 'A learner cannot read a staff review sheet');

    // ------------------------------------------------------------- admissions
    [$st, ] = http('GET', '/api/v1/admissions', ['bearer' => $studentToken]);
    mobCheck($st === 403, 'The admissions queue is refused without admissions.view');

    [$st, $body] = http('GET', '/api/v1/admissions?status=inquiry', ['bearer' => $adminToken]);
    $found = false;
    foreach ($body['applications'] ?? [] as $row) {
        if ((int) ($row['id'] ?? 0) === $applicationId) {
            $found = true;
        }
    }
    mobCheck($st === 200 && $found && ($body['can_manage'] ?? false) === true
        && count($body['statuses'] ?? []) === 9 && (int) ($body['counts']['inquiry'] ?? 0) >= 1,
        'The office queue carries the file, the pipeline stages and manage rights');

    [$st, $body] = http('GET', "/api/v1/admissions/{$applicationId}?locale=ar", ['bearer' => $adminToken]);
    $documents = is_array($body['documents'] ?? null) ? count($body['documents']) : 0;
    mobCheck($st === 200 && $documents > 0
        && (int) ($body['completeness']['total'] ?? 0) === $documents
        && (int) ($body['completeness']['received'] ?? -1) === 0
        && ($body['decidable'] ?? true) === false,
        'The file arrives with its checklist and is not decidable from inquiry');
    $arabicGrade = (string) ($body['application']['grade_name'] ?? '');
    mobCheck($arabicGrade !== '' && preg_match('/[\x{0600}-\x{06FF}]/u', $arabicGrade) === 1,
        'The Arabic view localizes the grade name');

    [$st, $body] = http('POST', "/api/v1/admissions/{$applicationId}/stage", ['bearer' => $adminToken, 'json' => [
        'status' => 'review', 'note' => 'Reviewed on Android',
    ]]);
    mobCheck($st === 200 && ($body['application']['status'] ?? '') === 'review'
        && ($body['decidable'] ?? false) === true,
        'Moving to review reopens the decision with an authoritative sheet');

    [$st, $body] = http('POST', "/api/v1/admissions/{$applicationId}/decision", ['bearer' => $adminToken, 'json' => [
        'decision' => 'offer',
    ]]);
    mobCheck($st === 409 && ($body['error'] ?? '') === 'received',
        'An offer is refused while the checklist is incomplete');

    [$st, $body] = http('POST', "/api/v1/admissions/{$applicationId}/decision", ['bearer' => $adminToken, 'json' => [
        'decision' => 'waitlist', 'note' => 'Waiting list fixture',
    ]]);
    mobCheck($st === 200 && ($body['application']['status'] ?? '') === 'waitlisted'
        && (string) ($body['history'][0]['to'] ?? '') === 'waitlisted',
        'A decision updates the stage and appends the trail');

    [$st, $body] = http('POST', "/api/v1/admissions/{$applicationId}/stage", ['bearer' => $adminToken, 'json' => [
        'status' => 'nowhere',
    ]]);
    mobCheck($st === 422 && ($body['error'] ?? '') === 'status',
        'An invented stage is refused by the shared pipeline rules');

    // ------------------------------------------------------- recovery queue
    $recovery = new \App\Services\RecoveryRequestService();
    $submitted = $recovery->submit($studentName, 'Mobile Test Student', 'Office visit', 'Device reset', '203.0.113.90');
    if (($submitted['status'] ?? '') !== 'ok') {
        throw new RuntimeException('Recovery fixture failed: ' . json_encode($submitted));
    }
    $recoveryRequestId = (int) $pdo->query(
        'SELECT id FROM account_recovery_requests WHERE reference = ' . $pdo->quote((string) $submitted['reference'])
    )->fetchColumn();
    $recoveryRequestIds[] = $recoveryRequestId;

    $submitted2 = $recovery->submit($activateName, 'Mobile Test Activate', 'Office visit', 'Forgot password', '203.0.113.91');
    if (($submitted2['status'] ?? '') !== 'ok') {
        throw new RuntimeException('Recovery fixture 2 failed: ' . json_encode($submitted2));
    }
    $recoveryRequestId2 = (int) $pdo->query(
        'SELECT id FROM account_recovery_requests WHERE reference = ' . $pdo->quote((string) $submitted2['reference'])
    )->fetchColumn();
    $recoveryRequestIds[] = $recoveryRequestId2;

    [$st, ] = http('GET', '/api/v1/recovery-queue', ['bearer' => $studentToken]);
    mobCheck($st === 403, 'The recovery queue is refused without users.manage');

    [$st, $body] = http('GET', '/api/v1/recovery-queue', ['bearer' => $adminToken]);
    $found = false;
    foreach ($body['requests'] ?? [] as $row) {
        if ((int) ($row['id'] ?? 0) === $recoveryRequestId) {
            $found = ($row['effective_status'] ?? '') === 'pending'
                && (int) ($row['approvable_by_me'] ?? 1) === 0;
        }
    }
    mobCheck($st === 200 && $found && (int) ($body['counts']['pending'] ?? 0) >= 1,
        'The officer queue lists the pending request with real counts');

    [$st, $body] = http('POST', "/api/v1/recovery-queue/{$recoveryRequestId}/verify", ['bearer' => $adminToken, 'json' => [
        'username' => '', 'note' => 'Seen in person',
    ]]);
    mobCheck($st === 200 && ($body['username'] ?? '') === $studentName,
        'Verification binds the request to the account record');

    [$st, $body] = http('POST', "/api/v1/recovery-queue/{$recoveryRequestId}/approve", ['bearer' => $adminToken]);
    mobCheck($st === 409 && ($body['error'] ?? '') === 'needs_independent_approver',
        'The officer who verified cannot also approve');

    [$st, $body] = http('POST', '/api/v1/auth/login', ['json' => [
        'username' => $officerName, 'password' => $studentPassword,
        'device_uid' => $uidOfficer, 'device_name' => 'Recovery officer test', 'platform' => 'android',
    ]]);
    $officerToken = (string) ($body['token'] ?? '');
    mobCheck($st === 200 && $officerToken !== '', 'The second officer signs in');

    [$st, $body] = http('GET', '/api/v1/recovery-queue', ['bearer' => $officerToken]);
    $found = false;
    foreach ($body['requests'] ?? [] as $row) {
        if ((int) ($row['id'] ?? 0) === $recoveryRequestId) {
            $found = ($row['approvable_by_me'] ?? false) === true;
        }
    }
    mobCheck($st === 200 && $found, 'A different officer may approve the verified request');

    [$st, $body] = http('POST', "/api/v1/recovery-queue/{$recoveryRequestId}/approve", ['bearer' => $officerToken]);
    $code = (string) ($body['code'] ?? '');
    mobCheck($st === 200 && $code !== ''
        && str_starts_with($code, (string) ($body['code_prefix'] ?? 'x'))
        && (string) ($body['expires_at'] ?? '') !== ''
        && (string) ($body['username'] ?? '') === $studentName,
        'Approval returns the one-time code exactly once');

    [$st, $body] = http('GET', '/api/v1/recovery-queue', ['bearer' => $adminToken]);
    $found = false;
    foreach ($body['requests'] ?? [] as $row) {
        if ((int) ($row['id'] ?? 0) === $recoveryRequestId) {
            $found = ($row['effective_status'] ?? '') === 'approved';
        }
    }
    mobCheck($st === 200 && $found, 'The queue shows the approved state with the live code');

    [$st, $body] = http('POST', "/api/v1/recovery-queue/{$recoveryRequestId2}/verify", ['bearer' => $officerToken]);
    mobCheck($st === 200, 'The second request is verified');
    [$st, $body] = http('POST', "/api/v1/recovery-queue/{$recoveryRequestId2}/reject", ['bearer' => $officerToken, 'json' => [
        'reason' => '   ',
    ]]);
    mobCheck($st === 422 && ($body['error'] ?? '') === 'reason_required', 'A rejection needs a reason');
    [$st, $body] = http('POST', "/api/v1/recovery-queue/{$recoveryRequestId2}/reject", ['bearer' => $officerToken, 'json' => [
        'reason' => 'Identity could not be confirmed',
    ]]);
    mobCheck($st === 200 && ($body['status'] ?? '') === 'ok', 'A reasoned rejection is recorded');

    // -------------------------------------------------------------- finance
    [$st, $body] = http('GET', '/api/v1/finance', ['bearer' => $studentToken]);
    $member = $body['members'][0] ?? [];
    $memberInvoiceIds = array_map(static fn (array $row): int => (int) $row['id'], $member['invoices'] ?? []);
    mobCheck($st === 200 && ($body['mode'] ?? '') === 'family'
        && (int) ($member['student_id'] ?? 0) === $linkedStudentId
        && in_array($invoiceId, $memberInvoiceIds, true),
        'A learner sees only their own balance and invoices');

    [$st, $body] = http('GET', '/api/v1/finance', ['bearer' => $adminToken]);
    $staffInvoiceIds = array_map(static fn (array $row): int => (int) $row['id'], $body['invoices'] ?? []);
    mobCheck($st === 200 && ($body['mode'] ?? '') === 'staff'
        && (int) ($body['summary']['invoice_count'] ?? 0) >= 1
        && in_array($invoiceId, $staffInvoiceIds, true)
        && ($body['can_manage'] ?? false) === true,
        'Staff see the year summary and recent invoices');

    [$st, $body] = http('GET', '/api/v1/finance/invoices?status=pending', ['bearer' => $adminToken]);
    $ids = array_map(static fn (array $row): int => (int) $row['id'], $body['invoices'] ?? []);
    mobCheck($st === 200 && in_array($invoiceId, $ids, true),
        'The invoice register filters by status');

    [$st, $body] = http('GET', "/api/v1/finance/invoices/{$invoiceId}", ['bearer' => $adminToken]);
    mobCheck($st === 200 && (float) ($body['invoice']['balance'] ?? -1) === 500.0
        && ($body['payments'] ?? null) === []
        && ($body['can_manage'] ?? false) === true,
        'The invoice sheet shows the outstanding balance and empty receipts');

    [$st, $body] = http('POST', "/api/v1/finance/invoices/{$invoiceId}/payments", ['bearer' => $studentToken, 'json' => [
        'amount' => 100,
    ]]);
    mobCheck($st === 403, 'A learner cannot take payments');

    [$st, $body] = http('POST', "/api/v1/finance/invoices/{$invoiceId}/payments", ['bearer' => $adminToken, 'json' => [
        'amount' => 600, 'payment_method' => 'cash',
    ]]);
    mobCheck($st === 409 && ($body['error'] ?? '') === 'payment_exceeds_balance',
        'An overpayment is refused by the transactional books');

    [$st, $body] = http('POST', "/api/v1/finance/invoices/{$invoiceId}/payments", ['bearer' => $adminToken, 'json' => [
        'amount' => 500, 'payment_method' => 'bank_transfer', 'reference_number' => 'MOBT-REF-1',
    ]]);
    mobCheck($st === 200 && str_starts_with((string) ($body['receipt_number'] ?? ''), 'REC-')
        && ($body['invoice']['status'] ?? '') === 'paid'
        && (float) ($body['invoice']['balance'] ?? -1) === 0.0,
        'A full payment settles the invoice and returns its receipt');

    [$st, $body] = http('POST', "/api/v1/finance/invoices/{$invoiceId}/payments", ['bearer' => $adminToken, 'json' => [
        'amount' => 10, 'payment_method' => 'cash',
    ]]);
    mobCheck($st === 409 && ($body['error'] ?? '') === 'invoice_already_paid',
        'A settled invoice refuses further payments');

    [$st, $body] = http('GET', "/api/v1/finance/invoices/{$invoiceId}", ['bearer' => $adminToken]);
    mobCheck($st === 200 && count($body['payments'] ?? []) === 1
        && (float) ($body['payments'][0]['amount'] ?? 0) === 500.0,
        'The receipt is on the invoice sheet');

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
        if ($assignmentId !== null) {
            $pdo->exec("DELETE FROM homework_submissions WHERE assignment_id = {$assignmentId}");
            $pdo->exec("DELETE FROM homework_assignments WHERE id = {$assignmentId}");
        }
        if ($applicationId !== null) {
            $pdo->exec("DELETE FROM admissions_history WHERE application_id = {$applicationId}");
            $pdo->exec("DELETE FROM admissions_documents WHERE application_id = {$applicationId}");
            $pdo->exec("DELETE FROM admissions_applications WHERE id = {$applicationId}");
        }
        if ($invoiceId !== null) {
            $pdo->exec("DELETE FROM invoice_payments WHERE invoice_id = {$invoiceId}");
            $pdo->exec("DELETE FROM finance_waivers WHERE invoice_id = {$invoiceId}");
            $pdo->exec("DELETE FROM student_invoices WHERE id = {$invoiceId}");
        }
        foreach ($recoveryRequestIds as $rid) {
            $pdo->exec("DELETE FROM account_recovery_requests WHERE id = {$rid}");
        }
        if ($teacherUserId !== null) {
            $pdo->exec("DELETE FROM person_account_links WHERE user_id = {$teacherUserId}");
        }
        if ($teacherId !== null) {
            $pdo->exec("DELETE FROM teachers WHERE id = {$teacherId}");
        }
        foreach ([$studentUserId, $activateUserId, $teacherUserId, $officerUserId] as $uid) {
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
        foreach ([$uidAdmin, $uidStudent, $uidStudent2, $uidActivate, $uidTeacher, $uidOfficer] as $uid) {
            $pdo->exec("DELETE FROM sync_devices WHERE device_uid = " . $pdo->quote($uid));
        }
    } catch (Throwable $e) {
        echo '  (cleanup warning: ' . $e->getMessage() . ")\n";
    }
}

echo "\n{$passed}/" . ($passed + $failed) . " passed\n";
exit($failed > 0 ? 1 : 0);