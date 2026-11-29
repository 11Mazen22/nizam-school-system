<?php

declare(strict_types=1);

/**
 * Attendance policy engine (REQ-5.4 / 28.C).
 *
 * Proves that the platform does not invent an attendance gate:
 *
 *  - with no rule, the answer is "not configured" and nothing gates anything;
 *  - a rule is advisory until an authenticated approver enforces it;
 *  - effective dates, year, grade and track scope are honoured, and the most
 *    specific rule wins;
 *  - an authorised learner override takes precedence and can be revoked;
 *  - excused absence and lateness are counted exactly as the rule states;
 *  - the Baccalaureate 60% assessment condition is not touched;
 *  - every change reaches the audit trail.
 *
 * The suite runs inside a transaction that is always rolled back.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Middleware\AcademicYearContext;
use App\Repositories\AttendancePolicyRepository;
use App\Services\AttendancePolicyEngine;

$passed = 0;
$failed = 0;

function check(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");

        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}\n");
}

function refuses(callable $action, string $expected, string $label): void
{
    try {
        $action();
        check(false, $label . ' (nothing was refused)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $expected, $label . ' [' . $e->getMessage() . ']');
    }
}

$db = Database::connection();
$repo = new AttendancePolicyRepository();
$engine = new AttendancePolicyEngine($repo);
$suffix = strtolower(bin2hex(random_bytes(3)));

$year = $db->query('SELECT * FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetch();
$yearId = $year === false ? 0 : (int) $year['id'];
AcademicYearContext::set($year === false ? null : [
    'id' => $yearId,
    'label' => (string) $year['label'],
    'is_closed' => (int) $year['is_closed'],
]);

fwrite(STDOUT, "Schema\n");
$hasTables = false;
try {
    $db->query('SELECT 1 FROM attendance_policy_rules LIMIT 1');
    $db->query('SELECT 1 FROM attendance_policy_overrides LIMIT 1');
    $hasTables = true;
} catch (Throwable) {
    $hasTables = false;
}
check($hasTables, 'The two attendance policy tables exist');
check($yearId > 0, 'An active academic year exists');

if (!$hasTables || $yearId === 0) {
    fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
    fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
    exit(1);
}

$db->beginTransaction();

try {
    // A learner with no attendance records this year, so the arithmetic below
    // is entirely ours and cannot be disturbed by real school data.
    $studentStmt = $db->prepare(
        "SELECT s.id, s.student_code, s.full_name, e.class_id, e.academic_track, c.grade_id
           FROM student_enrollments e
           JOIN students s ON s.id = e.student_id
           LEFT JOIN classes c ON c.id = e.class_id
          WHERE e.academic_year_id = :year AND e.status = 'active' AND e.class_id IS NOT NULL
            AND NOT EXISTS (
                SELECT 1 FROM attendance_records a
                 WHERE a.student_id = s.id AND a.academic_year_id = :year2
            )
          ORDER BY s.id LIMIT 1"
    );
    $studentStmt->execute(['year' => $yearId, 'year2' => $yearId]);
    $student = $studentStmt->fetch();
    check($student !== false, 'An enrolled learner with no attendance records exists');
    if ($student === false) {
        throw new RuntimeException('fixtures_unavailable');
    }
    $studentId = (int) $student['id'];
    $studentCode = (string) $student['student_code'];
    $gradeId = $student['grade_id'] === null ? null : (int) $student['grade_id'];
    $classId = (int) $student['class_id'];
    $track = $student['academic_track'] === null || $student['academic_track'] === '' ? null : (string) $student['academic_track'];
    $actor = (int) ($db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    check($actor > 0, 'An active account exists');

    $today = date('Y-m-d');
    $tomorrow = date('Y-m-d', strtotime('+1 day'));

    // --- No invented default --------------------------------------------
    fwrite(STDOUT, "\nNo invented default\n");
    $state = $engine->evaluate($studentId, $yearId, $today);
    check($state['configured'] === false, 'With no rule, no attendance requirement exists');
    check($state['threshold'] === null, 'No threshold is invented');
    check($state['enforcement'] === 'none', 'Enforcement is none');
    check($state['gates_examination'] === false, 'Nothing gates an examination by default');
    check($state['percent'] === null, 'No percentage is claimed without a rule');

    // --- Rule validation --------------------------------------------------
    fwrite(STDOUT, "\nRule validation\n");
    refuses(fn () => $engine->createRule('Bad Code', 'Name', 'اسم', null, null, '', 85, 'counts_attended', 'counts_attended', $today, null, '', $actor), 'code_invalid', 'A code with a space is refused');
    refuses(fn () => $engine->createRule('x', 'Name', 'اسم', null, null, '', 85, 'counts_attended', 'counts_attended', $today, null, '', $actor), 'code_invalid', 'A one-character code is refused');
    refuses(fn () => $engine->createRule('probe-' . $suffix, 'A', 'ب', null, null, '', 85, 'counts_attended', 'counts_attended', $today, null, '', $actor), 'name_invalid', 'A one-character name is refused');
    refuses(fn () => $engine->createRule('probe-' . $suffix, 'Name', 'اسم', null, null, '', 0, 'counts_attended', 'counts_attended', $today, null, '', $actor), 'threshold_invalid', 'A zero threshold is refused');
    refuses(fn () => $engine->createRule('probe-' . $suffix, 'Name', 'اسم', null, null, '', 101, 'counts_attended', 'counts_attended', $today, null, '', $actor), 'threshold_invalid', 'A threshold above 100 is refused');
    refuses(fn () => $engine->createRule('probe-' . $suffix, 'Name', 'اسم', null, null, '', 85, 'ignored', 'counts_attended', $today, null, '', $actor), 'excused_invalid', 'An unknown excused treatment is refused');
    refuses(fn () => $engine->createRule('probe-' . $suffix, 'Name', 'اسم', null, null, '', 85, 'counts_attended', 'ignored', $today, null, '', $actor), 'late_invalid', 'An unknown late treatment is refused');
    refuses(fn () => $engine->createRule('probe-' . $suffix, 'Name', 'اسم', null, null, '', 85, 'counts_attended', 'counts_attended', '2027-02-30', null, '', $actor), 'date_invalid', 'An impossible date is refused');
    refuses(fn () => $engine->createRule('probe-' . $suffix, 'Name', 'اسم', null, null, '', 85, 'counts_attended', 'counts_attended', $today, date('Y-m-d', strtotime('-1 day')), '', $actor), 'date_order', 'A reversed effective window is refused');
    refuses(fn () => $engine->createRule('probe-' . $suffix, 'Name', 'اسم', 999999, null, '', 85, 'counts_attended', 'counts_attended', $today, null, '', $actor), 'year_not_found', 'An unknown year is refused');
    refuses(fn () => $engine->createRule('probe-' . $suffix, 'Name', 'اسم', null, 999999, '', 85, 'counts_attended', 'counts_attended', $today, null, '', $actor), 'grade_not_found', 'An unknown grade is refused');
    refuses(fn () => $engine->createRule('probe-' . $suffix, 'Name', 'اسم', null, null, str_repeat('a', 41), 85, 'counts_attended', 'counts_attended', $today, null, '', $actor), 'track_too_long', 'A 41-character track is refused');
    refuses(fn () => $engine->createRule('probe-' . $suffix, 'Name', 'اسم', null, null, '', 85, 'counts_attended', 'counts_attended', $today, null, str_repeat('a', 501), $actor), 'notes_too_long', 'A 501-character note is refused');

    // --- Advisory until approved -----------------------------------------
    fwrite(STDOUT, "\nAdvisory until approved\n");
    $globalCode = 'probe-global-' . $suffix;
    $globalId = $engine->createRule($globalCode, 'Probe global rule', 'قاعدة عامة', null, null, '', 80, 'counts_attended', 'counts_attended', $today, null, '', $actor);
    $globalRule = $repo->findRule($globalId);
    check((string) $globalRule['enforcement'] === 'advisory', 'A new rule starts advisory');
    check($globalRule['approved_by'] === null, 'A new rule has no approver');

    $state = $engine->evaluate($studentId, $yearId, $today);
    check($state['configured'] === true, 'The rule is resolved once it exists');
    check($state['enforcement'] === 'advisory', 'An advisory rule does not enforce');
    check($state['gates_examination'] === false, 'An advisory rule does not gate an examination');
    check((float) $state['threshold'] === 80.0, 'The rule threshold is reported');

    refuses(fn () => $engine->createRule($globalCode, 'Duplicate', 'مكرر', null, null, '', 80, 'counts_attended', 'counts_attended', $today, null, '', $actor), 'code_taken', 'A duplicate rule code is refused');
    refuses(fn () => $engine->approveRule($globalRule, null), 'approver_required', 'A rule cannot be enforced without an approver');

    $engine->approveRule($globalRule, $actor);
    $approvedRule = $repo->findRule($globalId);
    check((string) $approvedRule['enforcement'] === 'enforced', 'Approval turns the rule into an enforced rule');
    check((int) $approvedRule['approved_by'] === $actor, 'The approver is recorded');
    check($approvedRule['approved_at'] !== null, 'The approval time is recorded');

    $state = $engine->evaluate($studentId, $yearId, $today);
    check($state['gates_examination'] === true, 'Only an approved rule gates an examination');
    refuses(fn () => $engine->approveRule($approvedRule, $actor), 'already_enforced', 'An enforced rule cannot be approved again');

    $engine->revertRuleToAdvisory($approvedRule, $actor);
    check((string) $repo->findRule($globalId)['enforcement'] === 'advisory', 'A rule can be returned to advisory');
    refuses(fn () => $engine->revertRuleToAdvisory($repo->findRule($globalId), $actor), 'not_enforced', 'An advisory rule cannot be returned again');
    $engine->approveRule($repo->findRule($globalId), $actor);

    // --- Effective dating and specificity --------------------------------
    fwrite(STDOUT, "\nScope and effective dates\n");
    $futureCode = 'probe-future-' . $suffix;
    $futureId = $engine->createRule($futureCode, 'Probe future rule', 'قاعدة مستقبلية', null, null, '', 95, 'counts_attended', 'counts_attended', $tomorrow, null, '', $actor);
    $now = $engine->resolve($studentId, $yearId, $today);
    check((float) $now['threshold'] === 80.0, 'A rule that starts tomorrow does not apply today');
    $later = $engine->resolve($studentId, $yearId, $tomorrow);
    check((float) $later['threshold'] === 95.0, 'The future rule applies from its effective date');

    $engine->setRuleActive($repo->findRule($futureId), false, $actor);
    check((float) $engine->resolve($studentId, $yearId, $tomorrow)['threshold'] === 80.0, 'A deactivated rule no longer applies');

    if ($gradeId !== null) {
        $gradeCode = 'probe-grade-' . $suffix;
        $gradeRuleId = $engine->createRule($gradeCode, 'Probe grade rule', 'قاعدة صف', $yearId, $gradeId, '', 90, 'counts_attended', 'counts_attended', $today, null, '', $actor);
        $state = $engine->resolve($studentId, $yearId, $today);
        check((float) $state['threshold'] === 90.0, 'A year+grade rule beats a global rule');
        check((int) $state['rule']['id'] === $gradeRuleId, 'The most specific rule is the one reported');
        $engine->setRuleActive($repo->findRule($gradeRuleId), false, $actor);
    }

    // --- Learner override -------------------------------------------------
    fwrite(STDOUT, "\nLearner override\n");
    refuses(fn () => $engine->addOverride($studentId, $yearId, 70, 'short', $today, null, $actor), 'reason_required', 'An override needs a written reason');
    refuses(fn () => $engine->addOverride($studentId, $yearId, 0, 'A sufficiently long reason', $today, null, $actor), 'threshold_invalid', 'An invalid override threshold is refused');
    refuses(fn () => $engine->addOverride($studentId, $yearId, 70, 'A sufficiently long reason', $today, null, null), 'approver_required', 'An override needs an approver');

    $overrideId = $engine->addOverride($studentId, $yearId, 70, 'Documented medical circumstances approved by the school', $today, null, $actor);
    $state = $engine->resolve($studentId, $yearId, $today);
    check($state['source'] === 'override', 'The override takes precedence');
    check((float) $state['threshold'] === 70.0, 'The override threshold is used');
    check($state['gates_examination'] === true, 'An authorised override is enforced');

    refuses(fn () => $engine->revokeOverride($repo->findOverride($overrideId), 'no', $actor), 'reason_required', 'Revoking an override needs a reason');
    $engine->revokeOverride($repo->findOverride($overrideId), 'Circumstances ended', $actor);
    check($repo->findOverride($overrideId)['revoked_at'] !== null, 'A revoked override keeps its row');
    refuses(fn () => $engine->revokeOverride($repo->findOverride($overrideId), 'Again', $actor), 'already_revoked', 'An override cannot be revoked twice');
    check($engine->resolve($studentId, $yearId, $today)['source'] === 'rule', 'After revocation the rule applies again');

    // --- Counting rules ---------------------------------------------------
    fwrite(STDOUT, "\nCounting rules\n");
    // Dates at or before today, inside the year, where this learner has no
    // record yet. The rule starts today, so a date before it would correctly
    // resolve to no rule at all.
    $dates = [];
    $cursor = strtotime($today);
    $yearStart = strtotime((string) $year['start_date']);
    while (count($dates) < 10 && $cursor !== false && $cursor >= $yearStart) {
        $date = date('Y-m-d', $cursor);
        $exists = $db->prepare('SELECT 1 FROM attendance_records WHERE student_id = :s AND record_date = :d LIMIT 1');
        $exists->execute(['s' => $studentId, 'd' => $date]);
        if ($exists->fetchColumn() === false) {
            $dates[] = $date;
        }
        $cursor = strtotime('-1 day', $cursor);
    }
    check(count($dates) === 10, 'Ten free attendance dates are available');
    $statuses = array_merge(array_fill(0, 6, 'present'), ['excused', 'excused', 'late', 'absent']);
    foreach ($dates as $index => $date) {
        $db->prepare(
            'INSERT INTO attendance_records (academic_year_id, class_id, student_id, record_date, status, created_at, updated_at)
             VALUES (:year, :class, :student, :date, :status, NOW(), NOW())'
        )->execute([
            'year' => $yearId,
            'class' => $classId,
            'student' => $studentId,
            'date' => $date,
            'status' => $statuses[$index],
        ]);
    }

    $state = $engine->evaluate($studentId, $yearId, $today);
    check($state['counted_days'] === 10, 'Ten recorded days are counted');
    check($state['attended_days'] === 9, 'Excused absence and lateness count as attendance under this rule');
    check(abs((float) $state['percent'] - 90.0) < 0.01, 'The percentage is 90%');
    check($state['meets'] === true, '90% meets an 80% rule');

    // A later, same-scope rule excludes excused days and treats lateness as
    // absence: 6 attended of 8 counted = 75%.
    $strictCode = 'probe-strict-' . $suffix;
    $strictId = $engine->createRule($strictCode, 'Probe strict rule', 'قاعدة صارمة', null, null, '', 80, 'excluded', 'counts_absent', $today, null, '', $actor);
    $state = $engine->evaluate($studentId, $yearId, $today);
    check((int) $state['rule']['id'] === $strictId, 'The newest same-scope rule is the one in force');
    check($state['counted_days'] === 8, 'Two excused days leave the denominator');
    check($state['excluded_days'] === 2, 'The excluded days are reported');
    check($state['attended_days'] === 6, 'Lateness counts as absence under this rule');
    check(abs((float) $state['percent'] - 75.0) < 0.01, 'The percentage is 75%');
    check($state['meets'] === false, '75% does not meet an 80% rule');
    check($state['below'] === true, 'The learner is reported below the requirement');
    check($state['gates_examination'] === false, 'The new rule is advisory, so it still gates nothing');

    $engine->approveRule($repo->findRule($strictId), $actor);
    check($engine->evaluate($studentId, $yearId, $today)['gates_examination'] === true, 'Once approved, the strict rule gates eligibility');

    // --- Summary ----------------------------------------------------------
    fwrite(STDOUT, "\nSummary\n");
    $summary = $engine->summary($yearId, $today, $classId);
    check($summary['configured'] === true, 'The summary reports a configured requirement');
    check(count($summary['rows']) > 0, 'The summary covers the enrolled class');
    check($summary['below'] >= 1, 'The summary counts at least the probe learner below the rule');

    // --- Baccalaureate separation ---------------------------------------
    fwrite(STDOUT, "\nSeparation from the Baccalaureate 60% condition\n");
    check(class_exists(App\Services\BaccalaureateReadinessService::class), 'Baccalaureate eligibility remains in its own service');
    check(!method_exists($engine, 'subjectEligibility'), 'The attendance engine has no assessment-eligibility path');

    // --- Audit ------------------------------------------------------------
    fwrite(STDOUT, "\nAudit trail\n");
    $stmt = $db->prepare("SELECT action FROM activity_logs WHERE action LIKE 'attendance.policy%' OR action LIKE 'attendance.override%' ORDER BY id DESC LIMIT 40");
    $stmt->execute();
    $logged = array_column($stmt->fetchAll(), 'action');
    foreach ([
        'attendance.policy_created',
        'attendance.policy_enforced',
        'attendance.policy_advisory',
        'attendance.policy_deactivated',
        'attendance.override_created',
        'attendance.override_revoked',
    ] as $expected) {
        check(in_array($expected, $logged, true), 'Audit trail records ' . $expected);
    }
} catch (Throwable $e) {
    check(false, 'The attendance policy suite ran to completion (' . $e->getMessage() . ')');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
