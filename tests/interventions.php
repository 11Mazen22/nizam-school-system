<?php

declare(strict_types=1);

/**
 * Support / intervention plans: validation, ownership, follow-up log, closure,
 * duplicate prevention and history integrity.
 *
 * Runs in one transaction that is always rolled back; no plan is left on a real
 * student.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\InterventionService;

$passed = 0;
$failed = 0;
$failures = [];

function check(bool $condition, string $label): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");
        return;
    }
    $failed++;
    $failures[] = $label;
    fwrite(STDOUT, "  FAIL  {$label}\n");
}

function expectCode(callable $fn, string $code, string $label): void
{
    try {
        $fn();
        check(false, $label . ' (expected ' . $code . ', nothing thrown)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $code, $label . ($e->getMessage() === $code ? '' : ' (got ' . $e->getMessage() . ')'));
    }
}

$db = Database::connection();
$db->beginTransaction();

try {
    fwrite(STDOUT, "Intervention plan tests\n" . str_repeat('=', 60) . "\n");

    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($yearId <= 0) {
        $yearId = (int) $db->query('SELECT id FROM academic_years ORDER BY id LIMIT 1')->fetchColumn();
    }
    if ($yearId <= 0) {
        throw new RuntimeException('No academic year available for the test.');
    }

    $gradeId = (int) $db->query('SELECT id FROM grades ORDER BY sort_order, id LIMIT 1')->fetchColumn();
    if ($gradeId <= 0) {
        $db->exec("INSERT INTO grades (name_ar, name_en, sort_order) VALUES ('اختبار', 'QA Grade', 90)");
        $gradeId = (int) $db->lastInsertId();
    }

    $subjectId = (int) $db->query('SELECT id FROM subjects WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($subjectId <= 0) {
        $db->exec("INSERT INTO subjects (code, name_en, name_ar, is_active) VALUES ('QAIV', 'QA Subject', 'مادة اختبار', 1)");
        $subjectId = (int) $db->lastInsertId();
    }

    $db->exec("DELETE FROM classes WHERE name = 'QA-IV-CLASS'");
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$gradeId}, {$yearId}, 'QA-IV-CLASS', 1)");
    $classId = (int) $db->lastInsertId();

    $studentIds = [];
    foreach ([1, 2] as $index) {
        $code = 'QA-IV-' . $index;
        $db->exec("DELETE FROM students WHERE student_code = '{$code}'");
        $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
                   VALUES ('{$code}', 'QA Support {$index}', 'm', '2012-01-01', 'muslim', 'active')");
        $studentId = (int) $db->lastInsertId();
        $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
                   VALUES ({$studentId}, {$yearId}, {$gradeId}, {$classId}, '2026-09-01', 'active')");
        $studentIds[] = $studentId;
    }

    $ownerId = (int) $db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();

    $service = new InterventionService();
    $today = date('Y-m-d');

    $valid = [
        'student_id' => (string) $studentIds[0],
        'subject_id' => (string) $subjectId,
        'reason' => 'performance',
        'concern' => 'Average fell from 62% to 38% over two months.',
        'baseline' => '38% average',
        'target' => 'Return to 55% average by the end of the term.',
        'started_on' => $today,
        'review_on' => date('Y-m-d', strtotime('+21 days')),
    ];

    // --- validation -------------------------------------------------------
    expectCode(fn () => $service->create($yearId, array_merge($valid, ['student_id' => '0']), null), InterventionService::ERR_STUDENT, 'A plan without an enrolled student is refused');
    expectCode(fn () => $service->create($yearId, array_merge($valid, ['student_id' => '999999']), null), InterventionService::ERR_STUDENT, 'A student who is not enrolled is refused');
    expectCode(fn () => $service->create($yearId, array_merge($valid, ['reason' => 'unknown']), null), InterventionService::ERR_REASON, 'An unknown concern area is refused');
    expectCode(fn () => $service->create($yearId, array_merge($valid, ['subject_id' => '999999']), null), InterventionService::ERR_SUBJECT, 'An unknown subject is refused');
    expectCode(fn () => $service->create($yearId, array_merge($valid, ['concern' => 'bad']), null), InterventionService::ERR_CONCERN, 'A concern that does not describe anything is refused');
    expectCode(fn () => $service->create($yearId, array_merge($valid, ['target' => '']), null), InterventionService::ERR_TARGET, 'A plan without a target is refused');
    expectCode(fn () => $service->create($yearId, array_merge($valid, ['review_on' => '2026-01-01', 'started_on' => '2026-02-01']), null), InterventionService::ERR_ORDER, 'A review date before the start date is refused');
    expectCode(fn () => $service->create($yearId, array_merge($valid, ['owner_user_id' => '999999']), null), InterventionService::ERR_OWNER, 'An unknown owner account is refused');

    $planId = $service->create($yearId, array_merge($valid, ['owner_user_id' => (string) $ownerId]), null);
    check($planId > 0, 'A valid support plan is created');

    $plan = $service->find($planId);
    check($plan !== null && $plan['status'] === 'open', 'A new plan starts open');
    check($plan !== null && (int) $plan['class_id'] === $classId, 'The plan snapshots the student class');
    check($plan !== null && (int) $plan['owner_user_id'] === $ownerId, 'The owner is recorded');
    check($plan !== null && $plan['is_open'] === true, 'An open plan reports itself as open');
    check($plan !== null && $plan['review_overdue'] === false, 'A future review date is not overdue');

    expectCode(fn () => $service->create($yearId, array_merge($valid, ['concern' => 'Second attempt at the same concern.']), null), InterventionService::ERR_DUPLICATE, 'A duplicate open plan is refused');

    $otherReason = $service->create($yearId, array_merge($valid, ['reason' => 'attendance', 'concern' => 'Six unexplained absences this term.']), null);
    check($otherReason > 0, 'A different concern area may have its own plan');

    // --- follow-up --------------------------------------------------------
    expectCode(fn () => $service->addUpdate($planId, ['note' => '', 'progress' => 'on_track'], null), InterventionService::ERR_NOTE, 'An empty follow-up is refused');
    expectCode(fn () => $service->addUpdate($planId, ['note' => 'Weekly check-in done.', 'progress' => 'unknown'], null), InterventionService::ERR_PROGRESS, 'An unknown progress state is refused');
    expectCode(fn () => $service->addUpdate($planId, ['note' => 'Weekly check-in done.', 'progress' => 'improved', 'recorded_on' => '2020-01-01'], null), InterventionService::ERR_DATE, 'A follow-up before the plan started is refused');

    $service->addUpdate($planId, ['note' => 'Met the student; agreed a weekly plan.', 'progress' => 'on_track'], null);
    $afterUpdate = $service->find($planId);
    check($afterUpdate['status'] === 'monitoring', 'The first follow-up moves the plan under follow-up');
    check((int) $afterUpdate['update_count'] === 1, 'The follow-up is stored');

    $service->addUpdate($planId, ['note' => 'Second quiz improved to 48%.', 'progress' => 'improved'], null);
    $sheet = $service->sheet($planId, true);
    check(count($sheet['updates']) === 2, 'The follow-up log keeps every entry');
    check($sheet['updates'][0]['note'] === 'Met the student; agreed a weekly plan.', 'The log is ordered oldest first');

    // --- overdue ----------------------------------------------------------
    $overdueId = $service->create($yearId, array_merge($valid, [
        'reason' => 'homework',
        'concern' => 'Homework submitted in 2 of the last 9 tasks.',
        'started_on' => date('Y-m-d', strtotime('-30 days')),
        'review_on' => date('Y-m-d', strtotime('-2 days')),
    ]), null);
    $overdue = $service->find($overdueId);
    check($overdue['review_overdue'] === true, 'A passed review date is reported as overdue');
    $summary = $service->summary($yearId);
    check($summary['overdue'] >= 1, 'The summary counts overdue plans');
    check($summary['active'] >= 3, 'The summary counts active plans');

    $studentView = $service->forStudent($studentIds[0], $yearId);
    check($studentView['total'] === 3, 'The student view lists their plans');
    check($studentView['open'] === 3, 'The student view counts open plans');
    check($studentView['overdue'] === 1, 'The student view counts the overdue plan');
    check($service->forStudent($studentIds[1], $yearId)['total'] === 0, 'Another student sees no plans');

    // --- closure ----------------------------------------------------------
    expectCode(fn () => $service->close($planId, ['outcome' => 'ok', 'result' => 'achieved'], null), InterventionService::ERR_OUTCOME, 'A closure without a real outcome is refused');
    expectCode(fn () => $service->close($planId, ['outcome' => 'Reached 56% in the term exam.', 'result' => 'nonsense'], null), InterventionService::ERR_STATE, 'An unknown closure result is refused');

    $service->close($planId, ['outcome' => 'Reached 56% in the term exam.', 'result' => 'achieved'], null);
    $closed = $service->find($planId);
    check($closed['status'] === 'achieved', 'The plan records that the target was achieved');
    check($closed['closed_on'] !== null, 'The closure date is recorded');
    check($closed['outcome'] === 'Reached 56% in the term exam.', 'The outcome is stored');

    expectCode(fn () => $service->addUpdate($planId, ['note' => 'Late note.', 'progress' => 'improved'], null), InterventionService::ERR_STATE, 'A closed plan accepts no new follow-up');
    expectCode(fn () => $service->close($planId, ['outcome' => 'Again closed.', 'result' => 'closed'], null), InterventionService::ERR_STATE, 'A closed plan cannot be closed twice');

    // A closed plan no longer blocks a new one for the same concern.
    $reopened = $service->create($yearId, array_merge($valid, ['concern' => 'New decline after the previous plan closed.']), null);
    check($reopened > 0, 'A new plan may be opened after the previous one closed');

    // --- editing ----------------------------------------------------------
    $editId = $service->create($yearId, array_merge($valid, [
        'reason' => 'curriculum',
        'concern' => 'Two units were not covered before the assessment.',
        'owner_user_id' => (string) $ownerId,
    ]), null);

    $auditCount = static fn (string $action, int $id): int => (int) $db->query(
        "SELECT COUNT(*) FROM activity_logs WHERE action = '{$action}' AND entity_id = {$id}"
    )->fetchColumn();

    expectCode(fn () => $service->update($editId, ['concern' => 'bad', 'target' => 'A real target'], null), InterventionService::ERR_CONCERN, 'A correction without a real concern is refused');
    expectCode(fn () => $service->update($editId, ['concern' => 'A real observed concern.', 'target' => ''], null), InterventionService::ERR_TARGET, 'A correction without a target is refused');
    expectCode(fn () => $service->update($editId, ['concern' => 'A real observed concern.', 'target' => 'A real target', 'review_on' => '31/12/2026'], null), InterventionService::ERR_DATE, 'A malformed review date is refused');
    expectCode(fn () => $service->update($editId, ['concern' => 'A real observed concern.', 'target' => 'A real target', 'review_on' => '2020-01-01'], null), InterventionService::ERR_ORDER, 'A review date before the start date is refused');
    expectCode(fn () => $service->update(999999, ['concern' => 'A real observed concern.', 'target' => 'A real target'], null), InterventionService::ERR_NOT_FOUND, 'An unknown plan cannot be corrected');
    check($auditCount('intervention.edit', $editId) === 0, 'A rejected correction leaves no audit entry');

    $service->addUpdate($editId, ['note' => 'Observed the missed units in the book.', 'progress' => 'concern'], null);
    $updatesBefore = $service->sheet($editId, true)['updates'];

    $newReview = date('Y-m-d', strtotime('+14 days'));
    $changed = $service->update($editId, [
        'concern' => 'Two of six units were not taught before the assessment.',
        'target' => 'Complete both units before the next assessment.',
        'review_on' => $newReview,
    ], null);
    check(array_keys($changed) === ['concern', 'target', 'review_on'], 'The corrected fields are reported');

    $edited = $service->find($editId);
    check((int) $edited['id'] === $editId, 'Correcting a plan preserves its identity');
    check($edited['concern'] === 'Two of six units were not taught before the assessment.', 'The concern is corrected');
    check($edited['target'] === 'Complete both units before the next assessment.', 'The target is corrected');
    check($edited['review_on'] === $newReview, 'The review date is corrected');
    check($edited['review_overdue'] === false, 'A corrected future review date is not overdue');

    $updatesAfter = $service->sheet($editId, true)['updates'];
    check(count($updatesAfter) === count($updatesBefore), 'Correcting a plan adds no follow-up entries');
    check($updatesAfter[0]['note'] === 'Observed the missed units in the book.', 'The follow-up log is unchanged by an edit');
    check($updatesAfter[0]['progress'] === 'concern', 'The recorded progress is unchanged by an edit');

    check($auditCount('intervention.edit', $editId) === 1, 'Correcting a plan is audited once');
    $auditRow = $db->query("SELECT metadata FROM activity_logs WHERE action = 'intervention.edit' AND entity_id = {$editId} ORDER BY id DESC LIMIT 1")->fetch();
    $meta = json_decode((string) ($auditRow['metadata'] ?? '{}'), true) ?: [];
    check(($meta['previous']['concern'] ?? null) === 'Two units were not covered before the assessment.', 'The audit keeps the previous concern');
    check(($meta['current']['concern'] ?? null) === 'Two of six units were not taught before the assessment.', 'The audit keeps the corrected concern');
    check(($meta['changed'] ?? []) === ['concern', 'target', 'review_on'], 'The audit names the changed fields');

    $unchanged = $service->update($editId, [
        'concern' => 'Two of six units were not taught before the assessment.',
        'target' => 'Complete both units before the next assessment.',
        'review_on' => $newReview,
    ], null);
    check($unchanged === [], 'Resubmitting identical values changes nothing');
    check($auditCount('intervention.edit', $editId) === 1, 'An unchanged submission writes no audit entry');

    expectCode(fn () => $service->update($planId, ['concern' => 'Trying to edit a closed plan.', 'target' => 'No'], null), InterventionService::ERR_STATE, 'A closed plan cannot be corrected');

    $service->update($editId, ['concern' => 'Two of six units were not taught before the assessment.', 'target' => 'Complete both units before the next assessment.', 'review_on' => ''], null);
    check($service->find($editId)['review_on'] === null, 'A review date may be cleared when it is genuinely unknown');

    check($service->sheet($editId, false)['canManage'] === false, 'A read-only viewer is not given management capability');
    check($service->sheet($editId, true)['canManage'] === true, 'A manager is given management capability');

    // --- overdue notifications --------------------------------------------
    $past = date('Y-m-d', strtotime('-2 days'));
    $future = date('Y-m-d', strtotime('+30 days'));
    $notifyPlan = $service->create($yearId, array_merge($valid, [
        'reason' => 'behaviour',
        'concern' => 'Repeated disruption in three lessons.',
        'started_on' => date('Y-m-d', strtotime('-40 days')),
        'review_on' => $past,
        'owner_user_id' => (string) $ownerId,
    ]), null);

    $key = InterventionService::NOTIFICATION_PREFIX . $notifyPlan . '-' . $past;
    $notifyCount = static fn (int $userId): int => (int) $db->query(
        "SELECT COUNT(*) FROM notifications WHERE dedupe_key = '{$key}' AND user_id = {$userId}"
    )->fetchColumn();

    $sweep = $service->syncOverdueNotifications();
    check($sweep['overdue'] >= 1, 'The sweep finds the overdue plan');
    check($sweep['created'] >= 1, 'The sweep creates the owner notification');
    check($notifyCount($ownerId) === 1, 'The notification goes to the plan owner');

    $row = $db->query("SELECT * FROM notifications WHERE dedupe_key = '{$key}' AND user_id = {$ownerId}")->fetch();
    check($row !== false && $row['link'] === '/interventions/' . $notifyPlan, 'The notification links to the plan');
    check($row !== false && $row['category'] === 'welfare', 'The notification is filed as welfare');
    check($row !== false && $row['priority'] === 'high', 'The overdue review is a high-priority notification');
    check($row !== false && !str_contains((string) $row['body_en'], 'disruption'), 'The notification does not expose the confidential concern');
    check($row !== false && !str_contains((string) $row['body_en'], 'QA Support'), 'The notification does not expose the student name');
    check($row !== false && $row['title_ar'] !== '', 'The notification carries Arabic text');

    $again = $service->syncOverdueNotifications();
    check($again['created'] === 0, 'A repeated sweep creates no duplicate notification');
    check($notifyCount($ownerId) === 1, 'The overdue plan still has exactly one notification');

    $db->exec("UPDATE notifications SET is_read = 1 WHERE dedupe_key = '{$key}' AND user_id = {$ownerId}");
    $service->syncOverdueNotifications();
    check((int) $db->query("SELECT is_read FROM notifications WHERE dedupe_key = '{$key}' AND user_id = {$ownerId}")->fetchColumn() === 1, 'A sweep does not un-read an acknowledged notification');

    $service->update($notifyPlan, [
        'concern' => 'Repeated disruption in three lessons.',
        'target' => 'No disruption for two consecutive weeks.',
        'review_on' => $future,
    ], null);
    $moved = $service->syncOverdueNotifications();
    check($moved['resolved'] >= 1, 'Moving the review date forward resolves the notification');
    check($db->query("SELECT resolved_at FROM notifications WHERE dedupe_key = '{$key}' AND user_id = {$ownerId}")->fetchColumn() !== null, 'The resolved notification is marked resolved');

    $service->update($notifyPlan, [
        'concern' => 'Repeated disruption in three lessons.',
        'target' => 'No disruption for two consecutive weeks.',
        'review_on' => $past,
    ], null);
    $service->syncOverdueNotifications();
    check($db->query("SELECT resolved_at FROM notifications WHERE dedupe_key = '{$key}' AND user_id = {$ownerId}")->fetchColumn() === null, 'A plan overdue again reopens the same notification');
    check($notifyCount($ownerId) === 1, 'Reopening does not create a second notification row');

    $secondOwner = (int) $db->query("SELECT id FROM users WHERE id <> {$ownerId} AND is_active = 1 ORDER BY id LIMIT 1")->fetchColumn();
    if ($secondOwner > 0) {
        $db->exec("UPDATE intervention_plans SET owner_user_id = {$secondOwner} WHERE id = {$notifyPlan}");
        $service->syncOverdueNotifications();
        check($notifyCount($ownerId) === 1 && (int) $db->query("SELECT COUNT(*) FROM notifications WHERE dedupe_key = '{$key}' AND user_id = {$ownerId} AND resolved_at IS NULL")->fetchColumn() === 0, 'Changing the owner resolves the previous owner notification');
        check((int) $db->query("SELECT COUNT(*) FROM notifications WHERE dedupe_key = '{$key}' AND user_id = {$secondOwner} AND resolved_at IS NULL")->fetchColumn() === 1, 'Changing the owner notifies the new owner');
        $db->exec("UPDATE intervention_plans SET owner_user_id = {$ownerId} WHERE id = {$notifyPlan}");
        $service->syncOverdueNotifications();
    }

    $db->exec("UPDATE intervention_plans SET owner_user_id = NULL WHERE id = {$notifyPlan}");
    $unowned = $service->syncOverdueNotifications();
    check((int) $db->query("SELECT COUNT(*) FROM notifications WHERE dedupe_key = '{$key}' AND resolved_at IS NULL")->fetchColumn() === 0, 'A plan without an owner notifies nobody');
    $db->exec("UPDATE intervention_plans SET owner_user_id = {$ownerId} WHERE id = {$notifyPlan}");
    $service->syncOverdueNotifications();

    $service->close($notifyPlan, ['outcome' => 'Behaviour settled after two weeks.', 'result' => 'closed'], null);
    $closedSweep = $service->syncOverdueNotifications();
    check((int) $db->query("SELECT COUNT(*) FROM notifications WHERE dedupe_key = '{$key}' AND resolved_at IS NULL")->fetchColumn() === 0, 'Closing the plan resolves its notification');
    check($closedSweep['resolved'] >= 1, 'The sweep reports the resolution');

    // --- integrity --------------------------------------------------------
    $audit = static fn (string $action): int => (int) $db->query(
        "SELECT COUNT(*) FROM activity_logs WHERE action = '{$action}' AND entity_id = {$planId}"
    )->fetchColumn();
    check($audit('intervention.create') === 1, 'Opening a plan is audited');
    check($audit('intervention.update') >= 1, 'Recording a follow-up is audited');
    check($audit('intervention.close') === 1, 'Closing a plan is audited');

    $db->exec("DELETE FROM intervention_plans WHERE id = {$overdueId}");
    check((int) $db->query("SELECT COUNT(*) FROM intervention_updates WHERE intervention_id = {$overdueId}")->fetchColumn() === 0, 'Deleting a plan removes its follow-up rows');
    check((int) $db->query("SELECT COUNT(*) FROM students WHERE id = {$studentIds[0]}")->fetchColumn() === 1, 'Deleting a plan keeps the student record');

    expectCode(fn () => $service->sheet(999999, true), InterventionService::ERR_NOT_FOUND, 'An unknown plan is reported as missing');
} catch (Throwable $e) {
    $failed++;
    $failures[] = 'Unexpected: ' . $e->getMessage();
    fwrite(STDOUT, "  FAIL  Unexpected: " . $e->getMessage() . "\n");
} finally {
    $db->rollBack();
}

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed.\n");
if ($failed > 0) {
    fwrite(STDOUT, "\nFailed assertions:\n");
    foreach ($failures as $failure) {
        fwrite(STDOUT, "  - {$failure}\n");
    }
    exit(1);
}
fwrite(STDOUT, "PASS: support plan validation, ownership, follow-up log and closure\n");
