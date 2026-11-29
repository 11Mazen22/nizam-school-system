<?php

declare(strict_types=1);

/**
 * Curriculum planning and coverage.
 *
 * These assertions exercise the real chain the school uses: a plan for a grade
 * and subject, its units and lessons, then dated teaching records. The point is
 * not that rows can be inserted, but that the rules hold -- a draft cannot be
 * taught, an empty plan cannot be approved, a class from another grade cannot
 * be recorded, the same lesson cannot be counted twice on one date, and
 * coverage is derived from periods rather than stored. Everything runs inside a
 * transaction that is rolled back, so no fixture is left behind.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\CurriculumRepository;
use App\Services\CurriculumService;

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

function throws(callable $fn, string $expected): bool
{
    try {
        $fn();
    } catch (RuntimeException $e) {
        return $e->getMessage() === $expected;
    } catch (Throwable) {
        return false;
    }

    return false;
}

$db = Database::connection();
$db->beginTransaction();

try {
    fwrite(STDOUT, "Curriculum tests\n" . str_repeat('=', 60) . "\n");

    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($yearId <= 0) {
        throw new RuntimeException('No active academic year.');
    }

    $class = $db->query(
        "SELECT id, grade_id FROM classes
         WHERE academic_year_id = {$yearId} AND grade_id IS NOT NULL
         ORDER BY id LIMIT 1"
    )->fetch();
    if ($class === false) {
        throw new RuntimeException('No class in the active year.');
    }
    $classId = (int) $class['id'];
    $gradeId = (int) $class['grade_id'];
    $subjectId = (int) $db->query('SELECT id FROM subjects ORDER BY id LIMIT 1')->fetchColumn();
    if ($subjectId <= 0) {
        throw new RuntimeException('No subject.');
    }

    $service = new CurriculumService();
    $repo = new CurriculumRepository();

    // --- plan ------------------------------------------------------------
    $planId = $service->createPlan($yearId, $gradeId, $subjectId, 1, 'Coverage test plan', null);
    check($planId > 0, 'A plan can be created for a grade, subject and term');

    $plan = $repo->find($planId);
    check(($plan['status'] ?? null) === 'draft', 'A new plan starts as a draft');
    check((int) $plan['academic_year_id'] === $yearId, 'The plan belongs to the active year');

    check(
        throws(fn () => $service->createPlan($yearId, $gradeId, $subjectId, 1, null, null), 'duplicate_plan'),
        'A second plan for the same grade, subject and term is rejected'
    );
    check(
        throws(fn () => $service->createPlan($yearId, $gradeId, $subjectId, 9, null, null), 'invalid_term'),
        'An invalid term number is rejected'
    );

    check(
        throws(fn () => $service->approve($planId, $yearId, null), 'empty_plan'),
        'An empty plan cannot be approved'
    );

    // --- units and lessons ----------------------------------------------
    $unitId = $service->addUnit($planId, $yearId, 'Unit one', 'الوحدة الأولى', 'Objectives', 'Skills', 0, 1, 40);
    check($unitId > 0, 'A unit can be added with a week window');

    check(
        throws(fn () => $service->addUnit($planId, $yearId, '', null, null, null, 0, null, null), 'invalid_unit_title'),
        'A unit without a title is rejected'
    );
    check(
        throws(fn () => $service->addUnit($planId, $yearId, 'Bad weeks', null, null, null, 0, 10, 4), 'invalid_week_range'),
        'A unit whose end week precedes its start week is rejected'
    );

    $lessonId = $service->addLesson($planId, $yearId, $unitId, 'Lesson one', null, null, 4);
    check($lessonId > 0, 'A lesson can be added to the unit');

    $otherPlanGrade = (int) $db->query(
        "SELECT id FROM grades WHERE id <> {$gradeId} ORDER BY id LIMIT 1"
    )->fetchColumn();

    check(
        throws(fn () => $service->recordTeaching($planId, $yearId, $lessonId, $classId, date('Y-m-d'), 1, 'full', null, null), 'plan_not_approved'),
        'Teaching cannot be recorded against a draft plan'
    );
    check(
        throws(fn () => $service->addLesson($planId, $yearId, $unitId + 99999, 'Orphan', null, null, 1), 'unit_not_found'),
        'A lesson cannot be added to a unit that is not in this plan'
    );

    // --- approval --------------------------------------------------------
    $service->approve($planId, $yearId, null);
    $plan = $repo->find($planId);
    check(($plan['status'] ?? null) === 'approved', 'A plan with a unit and a lesson can be approved');
    check(
        throws(fn () => $service->approve($planId, $yearId, null), 'already_approved'),
        'Approving twice is rejected'
    );

    // --- teaching records ------------------------------------------------
    $recordId = $service->recordTeaching($planId, $yearId, $lessonId, $classId, date('Y-m-d'), 2, 'partial', 'Covered the first half', null);
    check($recordId > 0, 'Teaching can be recorded against an approved plan');

    check(
        throws(fn () => $service->recordTeaching($planId, $yearId, $lessonId, $classId, date('Y-m-d'), 2, 'full', null, null), 'duplicate_record'),
        'The same lesson and class cannot be recorded twice on one date'
    );
    check(
        throws(fn () => $service->recordTeaching($planId, $yearId, $lessonId, $classId, date('Y-m-d', strtotime('+7 days')), 1, 'full', null, null), 'future_date'),
        'A future teaching date is rejected'
    );
    check(
        throws(fn () => $service->recordTeaching($planId, $yearId, $lessonId, $classId, date('Y-m-d'), 2, 'mostly', null, null), 'invalid_coverage'),
        'An unknown coverage value is rejected'
    );

    $detail = $service->detail($planId, $yearId);
    check((int) ($detail['plan']['taught_periods'] ?? 0) === 2, 'The plan counts the periods actually taught');
    check((int) ($detail['plan']['planned_periods'] ?? 0) === 4, 'The plan counts the periods planned by its lessons');
    check(($detail['plan']['coverage'] ?? null) === 50, 'Coverage is taught / planned (2 of 4 = 50%)');
    check(($detail['canRecord'] ?? false) === true, 'An approved plan accepts records');

    $unit = $detail['units'][0] ?? [];
    check(($unit['coverage'] ?? null) === 50, 'The unit coverage follows its lessons');
    check(($unit['delayed'] ?? true) === false, 'A unit whose window is still open is not marked behind');
    check(count($unit['lessons'] ?? []) === 1, 'The unit lists its lesson');
    check(($unit['lessons'][0]['coverage'] ?? null) === 50, 'The lesson coverage follows its records');
    check((int) ($unit['lessons'][0]['taught_periods'] ?? 0) === 2, 'The lesson exposes taught periods');

    // A second class in the same grade can also be taught.
    $secondClass = $db->query(
        "SELECT id FROM classes
         WHERE academic_year_id = {$yearId} AND grade_id = {$gradeId} AND id <> {$classId}
         LIMIT 1"
    )->fetchColumn();
    if ($secondClass !== false) {
        $service->recordTeaching($planId, $yearId, $lessonId, (int) $secondClass, date('Y-m-d'), 1, 'full', null, null);
        $detail = $service->detail($planId, $yearId);
        check((int) ($detail['plan']['taught_periods'] ?? 0) === 3, 'Records from several classes add up');
        check(($detail['units'][0]['lessons'][0]['class_count'] ?? null) === 2, 'The lesson reports how many classes had it');
    }

    // --- wrong class -----------------------------------------------------
    if ($otherPlanGrade > 0) {
        $foreign = $db->query(
            "SELECT id FROM classes
             WHERE academic_year_id = {$yearId} AND grade_id = {$otherPlanGrade} LIMIT 1"
        )->fetchColumn();
        if ($foreign !== false) {
            check(
                throws(fn () => $service->recordTeaching($planId, $yearId, $lessonId, (int) $foreign, date('Y-m-d'), 1, 'full', null, null), 'class_not_in_grade'),
                'A class from another grade cannot be recorded against the plan'
            );
        }
    }

    // --- overview --------------------------------------------------------
    $overview = $service->overview($yearId, []);
    check($overview['hasActiveYear'] === true, 'The overview reports the active year');
    check($overview['summary']['plans'] >= 1, 'The overview lists the plan');
    check($overview['summary']['lessons'] >= 1, 'The overview counts lessons across plans');
    check(in_array($planId, array_map(static fn (array $r): int => (int) $r['id'], $overview['rows']), true), 'The plan appears in the overview rows');

    $draftsOnly = $service->overview($yearId, ['status' => 'draft']);
    check(!in_array($planId, array_map(static fn (array $r): int => (int) $r['id'], $draftsOnly['rows']), true), 'The status filter excludes an approved plan from drafts');

    $gradeFiltered = $service->overview($yearId, ['grade_id' => $gradeId]);
    check(in_array($planId, array_map(static fn (array $r): int => (int) $r['id'], $gradeFiltered['rows']), true), 'The grade filter keeps the plan');

    // --- assessment alignment (migration 067) ----------------------------
    $weekly = new \App\Services\WeeklyAssessmentService();
    $assessmentDate = date('Y-m-d', strtotime('-400 days'));
    $assessmentId = $weekly->create($yearId, [
        'class_id' => $classId,
        'subject_id' => $subjectId,
        'assessment_type' => 'project',
        'assessment_date' => $assessmentDate,
        'max_score' => '20',
        'title' => 'Curriculum alignment check',
        'curriculum_lesson_id' => $lessonId,
    ], null);
    check($assessmentId > 0, 'An assessment can be linked to a curriculum lesson');

    $detail = $service->detail($planId, $yearId);
    check((int) ($detail['units'][0]['lessons'][0]['assessment_count'] ?? 0) === 1, 'The lesson reports the linked assessment');
    check((int) ($detail['plan']['assessed_lessons'] ?? 0) === 1, 'The plan counts its assessed lessons');
    check(($detail['plan']['alignment'] ?? null) === 100, 'Alignment is assessed lessons / lessons');

    $otherSubjectId = (int) $db->query(
        "SELECT id FROM subjects WHERE id <> {$subjectId} ORDER BY id LIMIT 1"
    )->fetchColumn();
    if ($otherSubjectId > 0) {
        $otherPlan = $service->createPlan($yearId, $gradeId, $otherSubjectId, 2, 'Foreign subject plan', null);
        $otherUnit = $service->addUnit($otherPlan, $yearId, 'Foreign unit', null, null, null, 0, null, null);
        $otherLesson = $service->addLesson($otherPlan, $yearId, $otherUnit, 'Foreign lesson', null, null, 1);
        $service->approve($otherPlan, $yearId, null);

        check(
            throws(fn () => $weekly->create($yearId, [
                'class_id' => $classId,
                'subject_id' => $subjectId,
                'assessment_type' => 'weekly',
                'assessment_date' => $assessmentDate,
                'max_score' => '20',
                'curriculum_lesson_id' => $otherLesson,
            ], null), 'lesson'),
            'A lesson from another subject cannot be attached to the assessment'
        );
    }

    // --- archive ---------------------------------------------------------
    $service->archive($planId, $yearId);
    check(($repo->find($planId)['status'] ?? null) === 'archived', 'An approved plan can be archived');
    check(
        throws(fn () => $service->recordTeaching($planId, $yearId, $lessonId, $classId, date('Y-m-d', strtotime('-1 day')), 1, 'full', null, null), 'plan_not_approved'),
        'An archived plan stops accepting records'
    );
    check(
        throws(fn () => $service->archive($planId, $yearId), 'not_approved'),
        'A second archive is rejected'
    );

    // --- permissions -----------------------------------------------------
    $perms = $db->query(
        "SELECT p.code, r.code AS role FROM permissions p
         JOIN role_permissions rp ON rp.permission_id = p.id
         JOIN roles r ON r.id = rp.role_id
         WHERE p.code IN ('curriculum.view','curriculum.manage','curriculum.approve')"
    )->fetchAll();
    $map = [];
    foreach ($perms as $row) {
        $map[(string) $row['role']][(string) $row['code']] = true;
    }
    check(isset($map['principal']['curriculum.approve']), 'The principal can approve curriculum plans');
    check(isset($map['teacher']['curriculum.manage']), 'A teacher can plan their curriculum');
    check(!isset($map['teacher']['curriculum.approve']), 'A teacher cannot approve a curriculum plan');
    check(isset($map['student_affairs']['curriculum.view']), 'Student Affairs can read curriculum coverage');
    check(!isset($map['student_affairs']['curriculum.manage']), 'Student Affairs cannot edit curriculum plans');

    // --- presentation ----------------------------------------------------
    $en = require $root . '/lang/en.php';
    $ar = require $root . '/lang/ar.php';
    foreach (['title', 'coverage', 'approve', 'error_duplicate_record', 'status.approved'] as $key) {
        $full = 'curriculum.' . $key;
        check(isset($en[$full], $ar[$full]) && $en[$full] !== '' && $ar[$full] !== '', "Both locales translate {$full}");
    }
    check(array_key_exists('nav.curriculum', $en) && array_key_exists('nav.curriculum', $ar), 'The navigation entry is translated in both locales');

    // --- classroom observation linkage (migration 068) -------------------
    $rubrics = new \App\Services\RubricService();
    $rubricId = $rubrics->createTemplate($yearId, [
        'name_en' => 'Coverage observation rubric',
        'name_ar' => 'بطاقة ملاحظة تغطية',
        'subject_id' => $subjectId,
        'criteria' => [
            ['name_en' => 'Clarity', 'name_ar' => 'الوضوح'],
            ['name_en' => 'Engagement', 'name_ar' => 'المشاركة'],
        ],
    ], null);
    check($rubricId > 0, 'A rubric for observing curriculum lessons is created');

    // The plan used above is archived by the lifecycle tests; observe a fresh
    // approved plan so the link is proven against a live curriculum.
    $obsPlan = $service->createPlan($yearId, $gradeId, $subjectId, 2, 'Observed plan', null);
    $obsUnit = $service->addUnit($obsPlan, $yearId, 'Observed unit', null, null, null, 0, null, null);
    $obsLesson = $service->addLesson($obsPlan, $yearId, $obsUnit, 'Observed lesson', null, null, 1);
    $service->approve($obsPlan, $yearId, null);

    $observationId = $rubrics->createObservation($yearId, [
        'rubric_id' => $rubricId,
        'class_id' => $classId,
        'subject_id' => $subjectId,
        'observed_on' => date('Y-m-d'),
        'curriculum_lesson_id' => $obsLesson,
    ], null);
    check($observationId > 0, 'A classroom observation can be linked to the planned lesson');

    $detail = $service->detail($obsPlan, $yearId);
    check(
        (int) ($detail['units'][0]['lessons'][0]['observation_count'] ?? 0) === 1,
        'The lesson reports the linked classroom observation'
    );

    check(
        throws(fn () => $rubrics->createObservation($yearId, [
            'rubric_id' => $rubricId,
            'class_id' => $classId,
            'observed_on' => date('Y-m-d'),
            'curriculum_lesson_id' => $obsLesson,
        ], null), 'curriculum_lesson'),
        'A lesson cannot be attached to an observation without its subject'
    );

    // --- review and improvement cycle (migration 069) --------------------
    $reviewId = $service->addReview($obsPlan, $yearId, [
        'review_date' => date('Y-m-d'),
        'findings_en' => 'Factorising ran long; the last period was rushed.',
        'actions_en' => 'Add one revision period before the unit assessment.',
    ], null);
    check($reviewId > 0, 'A review can be written on an approved plan');

    $reviewRepo = new CurriculumRepository();
    $review = $reviewRepo->findReview($reviewId);
    check(($review['status'] ?? '') === 'draft', 'A new review starts as a draft');

    check(
        throws(fn () => $service->addReview($obsPlan, $yearId, ['review_date' => date('Y-m-d')], null), 'review_findings'),
        'A review without findings is refused'
    );

    $beforeComplete = $service->detail($obsPlan, $yearId)['plan']['coverage'];
    $service->completeReview($obsPlan, $reviewId, $yearId, null);
    $review = $reviewRepo->findReview($reviewId);
    check(($review['status'] ?? '') === 'completed', 'Completing a review closes it');
    check(
        (int) ($review['coverage_snapshot'] ?? -1) === (int) $beforeComplete,
        'Completing a review freezes the coverage at that moment'
    );

    check(
        throws(fn () => $service->completeReview($obsPlan, $reviewId, $yearId, null), 'review_completed'),
        'A completed review cannot be completed twice'
    );

    fwrite(STDOUT, str_repeat('-', 60) . "\n");
    fwrite(STDOUT, "Curriculum: {$passed} passed, {$failed} failed\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    $failed++;
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

exit($failed === 0 ? 0 : 1);
