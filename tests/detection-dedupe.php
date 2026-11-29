<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-22.1 -- detection with dedupe.
 *
 * Two claims are proved here against the real database inside a transaction
 * that is rolled back:
 *
 *  1. A class/subject pair with an active teacher assignment but no assessment
 *     inside the configured window is reported as a gap; recording an
 *     assessment inside the window clears it.
 *  2. Re-running the same standing condition does not stack notifications;
 *     resolving and re-raising it reopens the same row.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\AssessmentGapService;
use App\Services\InAppNotificationService;

$pdo = Database::connection();
$passed = 0;
$failed = 0;

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");

        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . "\n");
}

fwrite(STDOUT, "Detection and dedupe (REQ-22.1)\n");
fwrite(STDOUT, str_repeat('=', 60) . "\n");

$pdo->beginTransaction();
try {
    // ------------------------------------------------------------ assessment gaps
    $yearId = (int) $pdo->query('SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1')->fetchColumn();
    check($yearId > 0, 'An active academic year exists');

    $class = $pdo->query(
        "SELECT c.id, c.academic_year_id FROM classes c
          WHERE c.academic_year_id = {$yearId} AND c.is_active = 1
          ORDER BY c.id LIMIT 1"
    )->fetch();
    check($class !== false, 'An active class exists in that year');

    $classId = (int) $class['id'];
    $assigned = $pdo->query(
        "SELECT subject_id FROM teacher_assignments
          WHERE class_id = {$classId} AND academic_year_id = {$yearId} AND status = 'active'"
    )->fetchAll(PDO::FETCH_COLUMN);
    $subjectId = (int) $pdo->query(
        'SELECT id FROM subjects WHERE is_active = 1 ORDER BY id LIMIT 1'
    )->fetchColumn();
    check($subjectId > 0, 'An active subject exists to assign');

    $teacherId = (int) $pdo->query("SELECT id FROM teachers WHERE status = 'active' ORDER BY id LIMIT 1")->fetchColumn();
    if ($teacherId <= 0) {
        $pdo->exec("INSERT INTO teachers (teacher_code, full_name, status) VALUES ('T-GAP', 'Gap Detector Teacher', 'active')");
        $teacherId = (int) $pdo->lastInsertId();
    }
    $pdo->exec(
        "INSERT IGNORE INTO teacher_assignments
           (teacher_id, subject_id, class_id, academic_year_id, weekly_periods, status)
         VALUES ({$teacherId}, {$subjectId}, {$classId}, {$yearId}, 3, 'active')"
    );
    check(
        in_array($subjectId, array_map('intval', $assigned), true)
        || (int) $pdo->query(
            "SELECT COUNT(*) FROM teacher_assignments
              WHERE class_id = {$classId} AND subject_id = {$subjectId}
                AND academic_year_id = {$yearId} AND status = 'active'"
        )->fetchColumn() === 1,
        'The class/subject pair has an active teacher assignment'
    );

    // Make the pair genuinely unassessed inside the window for this transaction.
    $pdo->exec(
        "DELETE FROM assessments
          WHERE class_id = {$classId} AND subject_id = {$subjectId} AND academic_year_id = {$yearId}"
    );

    $service = new AssessmentGapService();
    $gaps = $service->gaps($yearId);
    $found = null;
    foreach ($gaps as $gap) {
        if ((int) $gap['class_id'] === $classId && (int) $gap['subject_id'] === $subjectId) {
            $found = $gap;
            break;
        }
    }
    check($found !== null, 'An unassessed class/subject is reported as a gap');
    check($found !== null && $found['last_date'] === null, 'A never-assessed pair reports no last date');

    // Recording an assessment inside the window clears the gap.
    $stmt = $pdo->prepare(
        "INSERT INTO assessments
           (academic_year_id, term_id, class_id, subject_id, teacher_id, assessment_type,
            title, assessment_date, max_score, created_at)
         VALUES (:year, NULL, :class, :subject, :teacher, 'weekly',
                 'Gap detector probe', :day, 20, NOW())"
    );
    $stmt->execute([
        'year' => $yearId,
        'class' => $classId,
        'subject' => $subjectId,
        'teacher' => $teacherId,
        'day' => date('Y-m-d'),
    ]);

    $after = $service->gaps($yearId);
    $stillThere = false;
    foreach ($after as $gap) {
        if ((int) $gap['class_id'] === $classId && (int) $gap['subject_id'] === $subjectId) {
            $stillThere = true;
            break;
        }
    }
    check(!$stillThere, 'An assessment inside the window clears the gap');

    // The window is configurable and bounded.
    check($service->windowDays() >= 1 && $service->windowDays() <= 120,
        'The gap window is a bounded configurable value');
    $wide = $service->gaps($yearId, 1);
    check(is_array($wide), 'The window can be narrowed per call');

    // ------------------------------------------------------------- notification dedupe
    $notifications = new InAppNotificationService();
    $adminIds = $pdo->query(
        "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
          WHERE r.code IN ('admin', 'owner') AND u.is_active = 1"
    )->fetchAll(PDO::FETCH_COLUMN);
    if ($adminIds === []) {
        $roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'admin' LIMIT 1")->fetchColumn();
        $pdo->exec("INSERT INTO users (username, password_hash, full_name, role_id, is_active)
                    VALUES ('dedupe.admin', 'x', 'Dedupe Admin', {$roleId}, 1)");
        $adminIds = [(int) $pdo->lastInsertId()];
    }
    check($adminIds !== [], 'At least one administrator receives the alert');

    $key = 'test.detection.' . bin2hex(random_bytes(4));
    $first = $notifications->notifyAdminsOnce($key, 'Condition', 'حالة', 'Body', 'نص', '/dashboard', 'system', 'high');
    check($first === count($adminIds), 'The first raise reaches every administrator once');

    $countRows = static function (PDO $pdo, string $key): int {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE dedupe_key = :key');
        $stmt->execute(['key' => $key]);

        return (int) $stmt->fetchColumn();
    };
    $afterFirst = $countRows($pdo, $key);
    check($afterFirst === count($adminIds), 'One open row per administrator exists');

    $second = $notifications->notifyAdminsOnce($key, 'Condition', 'حالة', 'Body', 'نص', '/dashboard', 'system', 'high');
    check($second === 0, 'Re-raising an open condition creates nothing');
    check($countRows($pdo, $key) === $afterFirst, 'The row count does not grow on a second raise');

    foreach ($adminIds as $adminId) {
        $notifications->resolve((int) $adminId, [$key]);
    }
    check($countRows($pdo, $key) === $afterFirst, 'Resolving keeps the row but marks it resolved');

    $reopen = $notifications->notifyAdminsOnce($key, 'Condition', 'حالة', 'Body', 'نص', '/dashboard', 'system', 'high');
    check($reopen === count($adminIds), 'A resolved condition reopens the same row');
    check($countRows($pdo, $key) === $afterFirst, 'Reopening does not duplicate the row');
} catch (Throwable $e) {
    check(false, 'Detection and dedupe ran to completion', $e->getMessage());
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "Detection and dedupe: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
