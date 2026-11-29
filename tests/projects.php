<?php

declare(strict_types=1);

/**
 * Projects and project-based learning: lifecycle, membership enforcement,
 * milestone and progress history, evidence integrity, evaluation finalisation,
 * and the guarantee that no project action writes a subject mark.
 *
 * Runs inside one transaction that is always rolled back; no project, student
 * or evidence row is left in the real database.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\ProjectService;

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

function scalar(string $sql): mixed
{
    return Database::connection()->query($sql)->fetchColumn();
}

$db = Database::connection();
$db->beginTransaction();

try {
    fwrite(STDOUT, "Project lifecycle tests\n" . str_repeat('=', 60) . "\n");

    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($yearId <= 0) {
        $yearId = (int) $db->query('SELECT id FROM academic_years ORDER BY id LIMIT 1')->fetchColumn();
    }
    if ($yearId <= 0) {
        throw new RuntimeException('No academic year available for the test.');
    }

    $gradeId = (int) $db->query('SELECT id FROM grades ORDER BY sort_order, id LIMIT 1')->fetchColumn();
    if ($gradeId <= 0) {
        $db->exec("INSERT INTO grades (name_ar, name_en, sort_order) VALUES ('صف اختبار', 'QA Grade', 90)");
        $gradeId = (int) $db->lastInsertId();
    }

    $subjectId = (int) $db->query('SELECT id FROM subjects WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($subjectId <= 0) {
        $db->exec("INSERT INTO subjects (code, name_en, name_ar, is_active) VALUES ('QAPR', 'QA Subject', 'مادة اختبار', 1)");
        $subjectId = (int) $db->lastInsertId();
    }

    $db->exec("DELETE FROM classes WHERE name = 'QA-PRJ-CLASS'");
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$gradeId}, {$yearId}, 'QA-PRJ-CLASS', 1)");
    $classId = (int) $db->lastInsertId();

    $studentIds = [];
    foreach ([1, 2, 3] as $index) {
        $code = 'QA-PRJ-' . $index;
        $db->exec("DELETE FROM students WHERE student_code = '{$code}'");
        $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
                   VALUES ('{$code}', 'QA Project Student {$index}', 'm', '2012-01-01', 'muslim', 'active')");
        $studentId = (int) $db->lastInsertId();
        $studentIds[] = $studentId;
        $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
                   VALUES ({$studentId}, {$yearId}, {$gradeId}, {$classId}, '2026-09-01', 'active')");
    }

    // A student from another class: valid student, wrong class.
    $outsiderCode = 'QA-PRJ-OUT';
    $db->exec("DELETE FROM students WHERE student_code = '{$outsiderCode}'");
    $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
               VALUES ('{$outsiderCode}', 'QA Outsider', 'm', '2012-01-01', 'muslim', 'active')");
    $outsiderId = (int) $db->lastInsertId();

    $service = new ProjectService();

    // ------------------------------------------------------------ validation
    expectCode(fn () => $service->create($yearId, [
        'title_en' => 'ab', 'title_ar' => 'ab',
        'project_type' => 'group', 'starts_on' => '2026-09-10', 'due_on' => '2026-10-10',
        'objectives' => [['objective_en' => 'Do it', 'objective_ar' => 'افعلها']],
    ], null), ProjectService::ERR_TITLE, 'A too-short title is refused');

    expectCode(fn () => $service->create($yearId, [
        'title_en' => 'QA Bad Dates', 'title_ar' => 'تواريخ خاطئة',
        'project_type' => 'group', 'starts_on' => '2026-10-10', 'due_on' => '2026-09-10',
        'objectives' => [['objective_en' => 'Do it', 'objective_ar' => 'افعلها']],
    ], null), ProjectService::ERR_DATES, 'A due date before the start date is refused');

    expectCode(fn () => $service->create($yearId, [
        'title_en' => 'QA No Objective', 'title_ar' => 'بدون هدف',
        'project_type' => 'group', 'starts_on' => '2026-09-10', 'due_on' => '2026-10-10',
        'objectives' => [],
    ], null), ProjectService::ERR_OBJECTIVE, 'A project with no objective is refused');

    expectCode(fn () => $service->create($yearId, [
        'title_en' => 'QA Bad Type', 'title_ar' => 'نوع خاطئ',
        'project_type' => 'nonsense', 'starts_on' => '2026-09-10', 'due_on' => '2026-10-10',
        'objectives' => [['objective_en' => 'Do it', 'objective_ar' => 'افعلها']],
    ], null), ProjectService::ERR_TYPE, 'An unknown project type is refused');

    // -------------------------------------------------------------- creation
    $projectId = $service->create($yearId, [
        'title_en' => 'QA River Study', 'title_ar' => 'دراسة النهر',
        'description_en' => 'A field project about local water.', 'description_ar' => 'مشروع ميداني عن المياه.',
        'project_type' => 'group',
        'class_id' => (string) $classId,
        'subject_id' => (string) $subjectId,
        'starts_on' => '2026-09-10',
        'due_on' => '2026-10-20',
        'objectives' => [
            ['objective_en' => 'Measure flow', 'objective_ar' => 'قياس التدفق'],
            ['objective_en' => 'Present findings', 'objective_ar' => 'عرض النتائج'],
        ],
        'milestones' => [
            ['title_en' => 'Fieldwork', 'title_ar' => 'العمل الميداني', 'due_on' => '2026-09-25'],
            ['title_en' => 'Report', 'title_ar' => 'التقرير', 'due_on' => '2026-10-15'],
        ],
    ], null);

    check($projectId > 0, 'A project is created');
    check((string) scalar("SELECT status FROM projects WHERE id = {$projectId}") === 'draft', 'A new project starts as a draft');
    check((int) scalar("SELECT COUNT(*) FROM project_objectives WHERE project_id = {$projectId}") === 2, 'Both objectives are stored');
    check((int) scalar("SELECT COUNT(*) FROM project_milestones WHERE project_id = {$projectId}") === 2, 'Both milestones are stored');
    check((int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'project.create' AND entity_id = {$projectId}") === 1, 'Creating a project is audited');

    expectCode(fn () => $service->create($yearId, [
        'title_en' => 'QA Milestone After Due', 'title_ar' => 'مرحلة بعد الموعد',
        'project_type' => 'group', 'starts_on' => '2026-09-10', 'due_on' => '2026-10-10',
        'objectives' => [['objective_en' => 'Do it', 'objective_ar' => 'افعلها']],
        'milestones' => [['title_en' => 'Too late', 'title_ar' => 'متأخرة', 'due_on' => '2026-11-01']],
    ], null), ProjectService::ERR_MILESTONE, 'A milestone after the project deadline is refused');

    // -------------------------------------------------------------- activation
    expectCode(fn () => $service->activate($projectId, null), ProjectService::ERR_MEMBER, 'A project with no members cannot start');

    // ---------------------------------------------------------------- members
    $service->addMember($projectId, $studentIds[0], null, 'Lead', 'Ran the fieldwork', null);
    check((int) scalar("SELECT COUNT(*) FROM project_members WHERE project_id = {$projectId}") === 1, 'A member is added');
    check((int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'project.member_add' AND entity_id = {$projectId}") === 1, 'Adding a member is audited');

    expectCode(fn () => $service->addMember($projectId, $studentIds[0], null, null, null, null), ProjectService::ERR_DUPLICATE, 'The same student cannot be added twice');
    expectCode(fn () => $service->addMember($projectId, $outsiderId, null, null, null, null), ProjectService::ERR_MEMBER, 'A student outside the project class is refused');

    $service->addMember($projectId, $studentIds[1], null, 'Analyst', 'Built the chart', null);

    $teamId = $service->createTeam($projectId, 'QA Team A', null);
    check($teamId > 0, 'A team is created');
    expectCode(fn () => $service->createTeam($projectId, 'QA Team A', null), ProjectService::ERR_DUPLICATE, 'A duplicate team name is refused');

    $service->updateMember($projectId, $studentIds[0], $teamId, 'Lead', 'Ran the fieldwork and wrote it up', null);
    check((int) scalar("SELECT team_id FROM project_members WHERE project_id = {$projectId} AND student_id = {$studentIds[0]}") === $teamId, 'A member is moved into the team');
    check((int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'project.member_update' AND entity_id = {$projectId}") === 1, 'Updating a member is audited');

    // An individual project has no teams.
    $individualId = $service->create($yearId, [
        'title_en' => 'QA Solo Portfolio', 'title_ar' => 'ملف فردي',
        'project_type' => 'individual', 'class_id' => (string) $classId,
        'starts_on' => '2026-09-10', 'due_on' => '2026-10-20',
        'objectives' => [['objective_en' => 'Keep a journal', 'objective_ar' => 'كتابة يوميات']],
    ], null);
    expectCode(fn () => $service->createTeam($individualId, 'QA Not Allowed', null), ProjectService::ERR_STATE, 'An individual project cannot have teams');

    // -------------------------------------------------------------- activation
    $service->activate($projectId, null);
    check((string) scalar("SELECT status FROM projects WHERE id = {$projectId}") === 'active', 'A staffed project starts');
    check((int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'project.activate' AND entity_id = {$projectId}") === 1, 'Starting a project is audited');
    expectCode(fn () => $service->activate($projectId, null), ProjectService::ERR_STATE, 'A project cannot be started twice');

    // -------------------------------------------------------------- milestones
    $milestoneId = (int) scalar("SELECT id FROM project_milestones WHERE project_id = {$projectId} ORDER BY sort_order LIMIT 1");
    $service->setMilestoneDone($projectId, $milestoneId, true, null);
    check((string) scalar("SELECT status FROM project_milestones WHERE id = {$milestoneId}") === 'done', 'A milestone is ticked');
    check(scalar("SELECT done_on FROM project_milestones WHERE id = {$milestoneId}") !== null, 'A done milestone keeps the date it was completed');
    check((int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'project.milestone' AND entity_id = {$projectId}") === 1, 'Ticking a milestone is audited');

    $otherMilestone = (int) scalar("SELECT id FROM project_milestones WHERE project_id = {$individualId} LIMIT 1");
    expectCode(fn () => $service->setMilestoneDone($projectId, $otherMilestone === 0 ? 999999 : $otherMilestone, true, null), ProjectService::ERR_NOT_FOUND, 'A milestone from another project is refused');

    $service->addMilestone($projectId, 'Peer review', 'مراجعة الأقران', '2026-10-18', null);
    check((int) scalar("SELECT COUNT(*) FROM project_milestones WHERE project_id = {$projectId}") === 3, 'A milestone can be added once the project is active');

    // ---------------------------------------------------------------- progress
    $service->addProgress($projectId, 'Collected two water samples at each site.', 40, '2026-09-20', null);
    $service->addProgress($projectId, 'Draft report reviewed by the team.', 70, '2026-10-01', null);
    check((int) scalar("SELECT COUNT(*) FROM project_progress WHERE project_id = {$projectId}") === 2, 'Progress notes are appended');
    check((int) scalar("SELECT progress_pct FROM project_progress WHERE project_id = {$projectId} ORDER BY recorded_on DESC LIMIT 1") === 70, 'The latest progress percentage is stored');
    expectCode(fn () => $service->addProgress($projectId, 'Bad percent', 140, '2026-10-01', null), ProjectService::ERR_PROGRESS, 'A percentage above 100 is refused');
    expectCode(fn () => $service->addProgress($projectId, '', null, '2026-10-01', null), ProjectService::ERR_PROGRESS, 'An empty progress note is refused');

    // -------------------------------------------------------------- evaluation
    expectCode(fn () => $service->evaluate($projectId, 999999, 80.0, null, [], null), ProjectService::ERR_MEMBER, 'Evaluating a non-member is refused');
    expectCode(fn () => $service->evaluate($projectId, $studentIds[0], 140.0, null, [], null), ProjectService::ERR_SCORE, 'A project score above 100 is refused');
    expectCode(fn () => $service->evaluate($projectId, $studentIds[0], null, null, [], null), ProjectService::ERR_EMPTY, 'An evaluation with no score, feedback or rubric detail is refused');

    $evaluationId = $service->evaluate($projectId, $studentIds[0], 82.5, 'Clear fieldwork, tidy report.', [], null);
    check($evaluationId > 0, 'An evaluation is recorded');
    check((string) scalar("SELECT status FROM project_evaluations WHERE id = {$evaluationId}") === 'draft', 'A new evaluation is a draft');
    check((int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'project.evaluate' AND entity_id = {$projectId}") === 1, 'Recording an evaluation is audited');

    $service->evaluate($projectId, $studentIds[0], 88.0, 'Second read: clearer.', [], null);
    check((float) scalar("SELECT score FROM project_evaluations WHERE id = {$evaluationId}") === 88.0, 'A draft evaluation can be revised');
    check((int) scalar("SELECT COUNT(*) FROM project_evaluations WHERE project_id = {$projectId}") === 1, 'Revising keeps one evaluation per student');

    $service->finaliseEvaluation($projectId, $evaluationId, null);
    check((string) scalar("SELECT status FROM project_evaluations WHERE id = {$evaluationId}") === 'final', 'An evaluation is finalised');
    expectCode(fn () => $service->evaluate($projectId, $studentIds[0], 60.0, 'Attempted overwrite', [], null), ProjectService::ERR_STATE, 'A final evaluation cannot be rewritten');
    check((float) scalar("SELECT score FROM project_evaluations WHERE id = {$evaluationId}") === 88.0, 'The final evaluation keeps its recorded score');
    expectCode(fn () => $service->finaliseEvaluation($projectId, $evaluationId, null), ProjectService::ERR_STATE, 'A final evaluation cannot be finalised twice');

    // A whole-project judgement is a separate evaluation row.
    $overallId = $service->evaluate($projectId, null, 90.0, 'Strong whole-project work.', [], null);
    check($overallId > 0 && $overallId !== $evaluationId, 'The whole-project judgement is its own evaluation');

    // ------------------------------------------------------------- completion
    $service->submit($projectId, null);
    check((string) scalar("SELECT status FROM projects WHERE id = {$projectId}") === 'submitted', 'A project is marked submitted');

    $service->complete($projectId, null);
    check((string) scalar("SELECT status FROM projects WHERE id = {$projectId}") === 'completed', 'A project with a final evaluation completes');
    check(scalar("SELECT completed_on FROM projects WHERE id = {$projectId}") !== null, 'Completion records its date');
    check((int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'project.complete' AND entity_id = {$projectId}") === 1, 'Completing a project is audited');

    expectCode(fn () => $service->evaluate($projectId, $studentIds[1], 70.0, 'Late', [], null), ProjectService::ERR_STATE, 'A completed project accepts no further evaluation');
    expectCode(fn () => $service->addProgress($projectId, 'Late note', null, '2026-10-25', null), ProjectService::ERR_STATE, 'A completed project accepts no further progress');
    expectCode(fn () => $service->removeMember($projectId, $studentIds[1], null), ProjectService::ERR_STATE, 'A completed project keeps its membership');

    expectCode(fn () => $service->complete($individualId, null), ProjectService::ERR_STATE, 'A draft project cannot be completed before it starts');

    // Start it with a member and no evaluation: completion is now refused for
    // the real reason (nothing has been judged yet).
    $service->addMember($individualId, $studentIds[2], null, null, null, null);
    $service->activate($individualId, null);
    expectCode(fn () => $service->complete($individualId, null), ProjectService::ERR_EMPTY, 'A project with no final evaluation cannot complete');

    // ---------------------------------------------------------------- history
    $history = $service->forStudent($studentIds[0], $yearId);
    check(count($history['rows']) === 1, 'The student history lists the project');
    check($history['completed'] === 1, 'The completed project is counted');
    check($history['average'] !== null && abs($history['average'] - 88.0) < 0.01, 'The history averages the final evaluation only');

    $outsiderHistory = $service->forStudent($outsiderId, $yearId);
    check($outsiderHistory['rows'] === [], 'A student who was never a member has no project history');

    // ----------------------------------------------------------------- sheet
    $sheet = $service->sheet($projectId, true, true);
    check($sheet['summary']['members'] === 2, 'The sheet reports both members');
    check($sheet['summary']['milestones_done'] >= 1, 'The sheet reports ticked milestones');
    check($sheet['editable'] === false, 'A completed project is not editable');
    check(count($sheet['progress']) === 2, 'The sheet lists every progress note');

    // ------------------------------------------------------------- archiving
    $service->archive($projectId, null);
    check((string) scalar("SELECT status FROM projects WHERE id = {$projectId}") === 'archived', 'Archiving deactivates the project');
    expectCode(fn () => $service->archive($projectId, null), ProjectService::ERR_STATE, 'A project cannot be archived twice');
    check($service->sheet($projectId, true, true)['members'] !== [], 'Archiving preserves the member list');

    // ------------------------------------------------------ marks isolation
    $studentList = implode(',', $studentIds);
    check((int) scalar("SELECT COUNT(*) FROM assessments WHERE academic_year_id = {$yearId} AND class_id = {$classId}") === 0, 'No project action writes an assessment');
    check((int) scalar("SELECT COUNT(*) FROM exam_scores WHERE student_id IN ({$studentList})") === 0, 'No project action writes an exam score');

    // ------------------------------------------------------------- integrity
    check((int) scalar("SELECT COUNT(*) FROM project_evaluations WHERE project_id = {$projectId} AND status = 'final'") === 1, 'Exactly one final per-student evaluation is kept');

    $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, "\nERROR: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    $failed++;
}

fwrite(STDOUT, "\n" . str_repeat('-', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
if ($failed > 0) {
    foreach ($failures as $failure) {
        fwrite(STDOUT, "  - {$failure}\n");
    }
    fwrite(STDOUT, "FAIL\n");
    exit(1);
}
fwrite(STDOUT, "PASS: project lifecycle, membership, evaluation finalisation and marks isolation\n");
exit(0);
