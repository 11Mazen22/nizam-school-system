<?php

declare(strict_types=1);

/**
 * Classroom-performance rubrics: configuration, validation, observation
 * lifecycle, roster enforcement and the guarantee that none of it touches the
 * marks tables.
 *
 * Runs inside one transaction that is always rolled back; no rubric, student or
 * observation is left in the real database.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\RubricService;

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
    fwrite(STDOUT, "Classroom rubric tests\n" . str_repeat('=', 60) . "\n");

    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($yearId <= 0) {
        $yearId = (int) $db->query('SELECT id FROM academic_years ORDER BY id LIMIT 1')->fetchColumn();
    }
    if ($yearId <= 0) {
        throw new RuntimeException('No academic year available for the test.');
    }

    $gradeId = (int) $db->query('SELECT id FROM grades ORDER BY sort_order, id LIMIT 1')->fetchColumn();
    if ($gradeId <= 0) {
        $db->exec("INSERT INTO grades (name_ar, name_en, sort_order) VALUES ('اختبار', 'QA Grade', 91)");
        $gradeId = (int) $db->lastInsertId();
    }

    $subjectId = (int) $db->query('SELECT id FROM subjects WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($subjectId <= 0) {
        $db->exec("INSERT INTO subjects (code, name_en, name_ar, is_active) VALUES ('QARB', 'QA Subject', 'مادة اختبار', 1)");
        $subjectId = (int) $db->lastInsertId();
    }

    $db->exec("DELETE FROM classes WHERE name = 'QA-RB-CLASS'");
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$gradeId}, {$yearId}, 'QA-RB-CLASS', 1)");
    $classId = (int) $db->lastInsertId();

    $studentIds = [];
    foreach ([1, 2] as $index) {
        $code = 'QA-RB-' . $index;
        $db->exec("DELETE FROM students WHERE student_code = '{$code}'");
        $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
                   VALUES ('{$code}', 'QA Rubric {$index}', 'f', '2012-01-01', 'muslim', 'active')");
        $studentId = (int) $db->lastInsertId();
        $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
                   VALUES ({$studentId}, {$yearId}, {$gradeId}, {$classId}, '2026-09-01', 'active')");
        $studentIds[] = $studentId;
    }

    // A student outside the class, to prove the roster is enforced.
    $db->exec("DELETE FROM students WHERE student_code = 'QA-RB-OUT'");
    $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
               VALUES ('QA-RB-OUT', 'QA Rubric Outsider', 'm', '2012-01-01', 'muslim', 'active')");
    $outsiderId = (int) $db->lastInsertId();

    $assessmentsBefore = (int) $db->query('SELECT COUNT(*) FROM assessments')->fetchColumn();

    $service = new RubricService();

    $valid = [
        'name_en' => 'Lesson participation',
        'name_ar' => 'المشاركة في الحصة',
        'subject_id' => (string) $subjectId,
        'grade_id' => (string) $gradeId,
        'criteria' => [
            ['name_en' => 'Contributes ideas', 'name_ar' => 'يطرح أفكاراً'],
            ['name_en' => 'Listens to others', 'name_ar' => 'يستمع للآخرين'],
            ['name_en' => 'Works independently', 'name_ar' => 'يعمل باستقلالية'],
            ['name_en' => '', 'name_ar' => ''],
        ],
    ];

    // --- configuration ----------------------------------------------------
    expectCode(fn () => $service->createTemplate($yearId, array_merge($valid, ['name_en' => '']), null), RubricService::ERR_NAME, 'A rubric without an English name is refused');
    expectCode(fn () => $service->createTemplate($yearId, array_merge($valid, ['name_ar' => 'x']), null), RubricService::ERR_NAME, 'A rubric without an Arabic name is refused');
    expectCode(fn () => $service->createTemplate($yearId, array_merge($valid, ['criteria' => [['name_en' => 'Only one', 'name_ar' => 'واحد']]]), null), RubricService::ERR_CRITERIA, 'A rubric with fewer than two criteria is refused');
    expectCode(fn () => $service->createTemplate($yearId, array_merge($valid, ['criteria' => [['name_en' => 'A', 'name_ar' => '']]]), null), RubricService::ERR_CRITERION_NAME, 'A criterion with only one language is refused');
    expectCode(fn () => $service->createTemplate($yearId, array_merge($valid, ['subject_id' => '999999']), null), RubricService::ERR_SUBJECT, 'An unknown subject is refused');
    expectCode(fn () => $service->createTemplate($yearId, array_merge($valid, ['grade_id' => '999999']), null), RubricService::ERR_GRADE, 'An unknown grade is refused');

    $rubricId = $service->createTemplate($yearId, $valid, null);
    check($rubricId > 0, 'A rubric is created');

    $rubric = (new \App\Repositories\RubricRepository())->findTemplate($rubricId);
    check($rubric !== null && (int) $rubric['criteria_count'] === 3, 'Empty criterion rows are skipped and three are stored');
    check($rubric !== null && (int) $rubric['is_active'] === 1, 'A new rubric is active');

    $repository = new \App\Repositories\RubricRepository();
    $criteria = $repository->criteriaFor($rubricId);
    $levels = $repository->levelsFor($rubricId);
    check(count($criteria) === 3, 'The rubric exposes its criteria in order');
    check($criteria[0]['name_en'] === 'Contributes ideas', 'The first criterion is stored as entered');
    check(count($levels) === 4, 'The four-level scale is stored with the rubric');
    check((int) $levels[0]['score'] === 1 && (int) $levels[3]['score'] === 4, 'The scale is ordered and ascending');
    check($levels[0]['name_ar'] !== '', 'The scale carries Arabic wording');

    // --- observation ------------------------------------------------------
    $today = date('Y-m-d');
    $observation = [
        'rubric_id' => (string) $rubricId,
        'class_id' => (string) $classId,
        'subject_id' => (string) $subjectId,
        'observed_on' => $today,
        'notes' => 'Observed during the second lesson.',
    ];

    expectCode(fn () => $service->createObservation($yearId, array_merge($observation, ['rubric_id' => '999999']), null), RubricService::ERR_NOT_FOUND, 'An unknown rubric cannot be observed');
    expectCode(fn () => $service->createObservation($yearId, array_merge($observation, ['class_id' => '999999']), null), RubricService::ERR_CLASS, 'A class from another year cannot be observed');
    expectCode(fn () => $service->createObservation($yearId, array_merge($observation, ['observed_on' => '2026-02-30']), null), RubricService::ERR_OBSERVED_ON, 'An impossible date is refused');
    expectCode(fn () => $service->createObservation($yearId, array_merge($observation, ['observed_on' => date('Y-m-d', strtotime('+3 days'))]), null), RubricService::ERR_OBSERVED_ON, 'A future observation date is refused');

    $observationId = $service->createObservation($yearId, $observation, null);
    check($observationId > 0, 'A valid observation is created');

    $sheet = $service->sheet($observationId, true);
    check($sheet['observation']['status'] === 'draft', 'A new observation is a draft');
    check(count($sheet['students']) === 2, 'The sheet lists the class roster');
    check($sheet['max_score'] === 4, 'The sheet knows the scale maximum');
    check($sheet['editable'] === true, 'A manager may edit a draft');
    check($service->sheet($observationId, false)['editable'] === false, 'A read-only viewer gets a non-editable sheet');
    check($service->sheet($observationId, false)['canManage'] === false, 'The sheet reports the capability it was given');

    // --- scores -----------------------------------------------------------
    $c1 = (int) $criteria[0]['id'];
    $c2 = (int) $criteria[1]['id'];
    $levelIds = array_map('intval', array_column($levels, 'id'));

    expectCode(fn () => $service->saveScores($observationId, [], null), RubricService::ERR_EMPTY, 'Saving nothing is refused');
    expectCode(fn () => $service->saveScores($observationId, ['999999' => [$c1 => (string) $levelIds[2]]], null), RubricService::ERR_STUDENT, 'A student outside the class is refused');
    expectCode(fn () => $service->saveScores($observationId, [(string) $studentIds[0] => [$c1 => '999999']], null), RubricService::ERR_LEVEL, 'A level from another rubric is refused');

    $saved = $service->saveScores($observationId, [
        (string) $studentIds[0] => [$c1 => (string) $levelIds[2], $c2 => (string) $levelIds[3]],
        (string) $studentIds[1] => [$c1 => (string) $levelIds[0]],
    ], null);
    check($saved === 2, 'Scores are stored for two students');

    $sheet = $service->sheet($observationId, true);
    check($sheet['summary']['scored_students'] === 2, 'The sheet counts the students with any score');
    check($sheet['summary']['average'] === 2.67, 'The sheet average is the mean of recorded levels');
    check($sheet['students'][0]['scored'] === 2, 'A student with two recorded criteria reports two');
    check($sheet['summary']['level_counts'][3] === 1 && $sheet['summary']['level_counts'][1] === 1, 'Level distribution counts each recorded level');

    // Re-saving replaces, it does not duplicate.
    $service->saveScores($observationId, [(string) $studentIds[0] => [$c1 => (string) $levelIds[1]]], null);
    $after = $service->sheet($observationId, true);
    check(count($after['students'][0]['scores']) === 1, 'Re-saving a student replaces their row rather than adding one');
    check((int) $after['students'][0]['scores'][$c1]['score'] === 2, 'The replaced level is stored');

    // --- finalise ---------------------------------------------------------
    $service->finalise($observationId, null);
    $finalSheet = $service->sheet($observationId, true);
    check($finalSheet['observation']['status'] === 'final', 'Finalising moves the observation to final');
    check($finalSheet['editable'] === false, 'A final observation is not editable even for a manager');
    check($finalSheet['observation']['finalised_at'] !== null, 'The finalisation time is recorded');
    expectCode(fn () => $service->saveScores($observationId, [(string) $studentIds[0] => [$c1 => (string) $levelIds[2]]], null), RubricService::ERR_STATE, 'A final observation refuses new scores');
    expectCode(fn () => $service->finalise($observationId, null), RubricService::ERR_STATE, 'A final observation cannot be finalised twice');
    expectCode(fn () => $service->sheet(999999, true), RubricService::ERR_NOT_FOUND, 'An unknown observation is reported as missing');

    // A second observation without scores cannot be finalised.
    $emptyId = $service->createObservation($yearId, $observation, null);
    expectCode(fn () => $service->finalise($emptyId, null), RubricService::ERR_EMPTY, 'An observation with no scores cannot be finalised');

    // --- history ----------------------------------------------------------
    $history = $service->forStudent($studentIds[0], $yearId);
    check($history['observations'] === 1, 'The student history lists the observation');
    check($history['rows'][0]['observation_id'] === $observationId, 'The history row points at the right observation');
    check($history['rows'][0]['percent'] === 50.0, 'The history expresses the level as a percentage of the scale');
    check($history['rows'][0]['is_final'] === true, 'A finalised observation is marked final in the history');
    check($service->forStudent($studentIds[1], $yearId)['observations'] === 1, 'The second student also has the observation');
    check($service->forStudent($outsiderId, $yearId)['observations'] === 0, 'A student who was not in the class has no history');

    // --- archive ----------------------------------------------------------
    $service->archive($rubricId, null);
    check((int) $repository->findTemplate($rubricId)['is_active'] === 0, 'Archiving deactivates the rubric');
    check($service->sheet($observationId, true)['observation']['status'] === 'final', 'Archiving does not alter recorded observations');
    expectCode(fn () => $service->archive($rubricId, null), RubricService::ERR_STATE, 'A rubric cannot be archived twice');
    expectCode(fn () => $service->createObservation($yearId, $observation, null), RubricService::ERR_INACTIVE, 'An archived rubric cannot start a new observation');

    // --- integrity --------------------------------------------------------
    $audit = static fn (string $action, int $entity): int => (int) $db->query(
        "SELECT COUNT(*) FROM activity_logs WHERE action = '{$action}' AND entity_id = {$entity}"
    )->fetchColumn();
    check($audit('rubric.create', $rubricId) === 1, 'Creating a rubric is audited');
    check($audit('rubric.observe', $observationId) === 1, 'Recording an observation is audited');
    check($audit('rubric.score', $observationId) === 2, 'Saving scores is audited each time');
    check($audit('rubric.finalise', $observationId) === 1, 'Finalising is audited');
    check($audit('rubric.archive', $rubricId) === 1, 'Archiving is audited');

    $assessmentsAfter = (int) $db->query('SELECT COUNT(*) FROM assessments')->fetchColumn();
    check($assessmentsBefore === $assessmentsAfter, 'No rubric action writes to the assessments table');

    // History protects itself: a rubric that has observations cannot be deleted
    // out from under them.
    $refused = false;
    try {
        $db->exec("DELETE FROM rubric_templates WHERE id = {$rubricId}");
    } catch (PDOException $e) {
        $refused = true;
    }
    check($refused, 'A rubric with recorded observations cannot be deleted');
    check((int) $db->query("SELECT COUNT(*) FROM rubric_observations WHERE rubric_id = {$rubricId}")->fetchColumn() === 2, 'Its observations survive the refused delete');

    $db->exec("DELETE FROM rubric_observations WHERE rubric_id = {$rubricId}");
    $db->exec("DELETE FROM rubric_templates WHERE id = {$rubricId}");
    check((int) $db->query("SELECT COUNT(*) FROM rubric_criteria WHERE rubric_id = {$rubricId}")->fetchColumn() === 0, 'Deleting a rubric removes its criteria');
    check((int) $db->query("SELECT COUNT(*) FROM students WHERE id = {$studentIds[0]}")->fetchColumn() === 1, 'Deleting a rubric keeps the student record');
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
fwrite(STDOUT, "PASS: rubric configuration, observation lifecycle, roster enforcement and marks isolation\n");
