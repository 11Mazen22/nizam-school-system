<?php

declare(strict_types=1);

/**
 * Baccalaureate readiness: pathway resolution and the completion-based
 * eligibility engine.
 *
 * Everything runs inside one transaction that is always rolled back, so the
 * real school database keeps nothing. Fixtures are prefixed QA-BAC-*.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\AssessmentRepository;
use App\Services\AcademicRulesService as Rules;
use App\Services\BaccalaureateReadinessService;
use App\Services\Documents\DocumentIdentity;
use App\Services\Documents\DocumentRegistry;
use App\Services\WeeklyAssessmentService;

$passed = 0;
$failed = 0;

function bacCheck(bool $condition, string $label): void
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

fwrite(STDOUT, "Baccalaureate readiness\n" . str_repeat('=', 60) . "\n");

// --- Policy package -------------------------------------------------------

bacCheck((int) (Rules::config()['version'] ?? 0) === 2, 'The academic rules package is version 2');
bacCheck(count(Rules::pathways(2)) === 4, 'Grade 11 has the four Baccalaureate pathways');
bacCheck(count(Rules::pathways(3)) === 4, 'Grade 12 has the four Baccalaureate pathways');

bacCheck(
    Rules::trackForPathwayLabel('مسار الطب - فيزياء', 2, '2026/2027') === 'BACCALAUREATE',
    'A Medicine pathway class resolves to Baccalaureate'
);
bacCheck(
    Rules::trackForPathwayLabel('مسار هندسة - برمجة', 2, '2026/2027') === 'BACCALAUREATE',
    'An Engineering pathway class resolves to Baccalaureate'
);
bacCheck(
    Rules::trackForPathwayLabel('ألماني', 1, '2026/2027') === null,
    'A language strand is not a Baccalaureate pathway'
);
bacCheck(
    Rules::trackForPathwayLabel('', 2, '2026/2027') === null,
    'An empty pathway label resolves to no track'
);
bacCheck(
    Rules::trackForPathwayLabel('مسار الطب - فيزياء', 3, '2026/2027') === null,
    'Grade 12 pathways are closed in 2026/2027'
);
bacCheck(
    Rules::trackForPathwayLabel('مسار الطب - فيزياء', 3, '2027/2028') === 'BACCALAUREATE',
    'Grade 12 pathways open in 2027/2028'
);
$med = Rules::pathwayForLabel('مسار الطب - رياضة', 2);
bacCheck($med !== null && $med['code'] === 'MED_LIFE', 'Pathway variants of one family share a code');
bacCheck(
    $med !== null && count((array) ($med['options_ar'] ?? [])) === 2,
    'A pathway carries its two subject options'
);
bacCheck(
    Rules::yearWorkRules('BACCALAUREATE', 2)['completion_percent'] === 60,
    'The completion requirement is 60%'
);

// --- Readiness engine -----------------------------------------------------

$db = Database::connection();
$db->beginTransaction();

try {
    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($yearId <= 0) {
        $yearId = (int) $db->query('SELECT id FROM academic_years ORDER BY id LIMIT 1')->fetchColumn();
    }
    if ($yearId <= 0) {
        throw new RuntimeException('No academic year available for the test.');
    }
    $yearLabel = (string) $db->query("SELECT label FROM academic_years WHERE id = {$yearId}")->fetchColumn();

    // Grade level 2 (Second Secondary) is where Baccalaureate year-work is
    // active in every configured year, so the fixture uses that ladder step.
    $gradeId = (int) $db->query('SELECT id FROM grades WHERE sort_order = 2 ORDER BY id LIMIT 1')->fetchColumn();
    if ($gradeId <= 0) {
        $db->exec("INSERT INTO grades (name_ar, name_en, sort_order, is_active) VALUES ('اختبار', 'QA Grade', 2, 1)");
        $gradeId = (int) $db->lastInsertId();
    }

    $subjectId = (int) $db->query('SELECT id FROM subjects WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($subjectId <= 0) {
        $db->exec("INSERT INTO subjects (code, name_en, name_ar, is_active) VALUES ('QABAC', 'QA Subject', 'مادة اختبار', 1)");
        $subjectId = (int) $db->lastInsertId();
    }
    // A second subject is needed to prove the statutory condition is measured
    // per subject: a learner can be at 75% overall and still short in one
    // subject, and the decree gates the sitting on each subject.
    $subject2Id = (int) $db->query("SELECT id FROM subjects WHERE code = 'QABAC2' LIMIT 1")->fetchColumn();
    if ($subject2Id <= 0) {
        $db->exec("INSERT INTO subjects (code, name_en, name_ar, is_active) VALUES ('QABAC2', 'QA Subject Two', 'مادة اختبار ثانية', 1)");
        $subject2Id = (int) $db->lastInsertId();
    }

    $cleanupStudents = static function (array $codes) use ($db): void {
        foreach ($codes as $code) {
            $db->exec("DELETE e FROM student_enrollments e JOIN students s ON s.id = e.student_id WHERE s.student_code = '{$code}'");
            $db->exec("DELETE FROM students WHERE student_code = '{$code}'");
        }
    };
    $codes = ['QA-BAC-1', 'QA-BAC-2', 'QA-BAC-3', 'QA-BAC-4', 'QA-BAC-5', 'QA-BAC-6', 'QA-BAC-7', 'QA-BAC-8'];
    $cleanupStudents($codes);
    $db->exec("DELETE FROM classes WHERE name IN ('QA-BAC-READY', 'QA-BAC-EMPTY', 'QA-BAC-GENERAL', 'QA-BAC-MIXED', 'QA-BAC-STATUS')");

    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, pathway_ar, is_active)
               VALUES ({$gradeId}, {$yearId}, 'QA-BAC-READY', 'مسار الطب - فيزياء', 1)");
    $classId = (int) $db->lastInsertId();

    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, pathway_ar, is_active)
               VALUES ({$gradeId}, {$yearId}, 'QA-BAC-EMPTY', 'مسار أعمال', 1)");
    $emptyClassId = (int) $db->lastInsertId();

    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, pathway_ar, is_active)
               VALUES ({$gradeId}, {$yearId}, 'QA-BAC-GENERAL', 'ألماني', 1)");
    $generalClassId = (int) $db->lastInsertId();

    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, pathway_ar, is_active)
               VALUES ({$gradeId}, {$yearId}, 'QA-BAC-MIXED', 'مسار أعمال', 1)");
    $mixedClassId = (int) $db->lastInsertId();

    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, pathway_ar, is_active)
               VALUES ({$gradeId}, {$yearId}, 'QA-BAC-STATUS', 'مسار الآداب - علم النفس', 1)");
    $statusClassId = (int) $db->lastInsertId();

    $studentIds = [];
    foreach ($codes as $index => $code) {
        $gender = $index === 1 ? 'f' : 'm';
        $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
                   VALUES ('{$code}', 'QA Baccalaureate Student " . ($index + 1) . "', '{$gender}', '2011-01-01', 'muslim', 'active')");
        $studentId = (int) $db->lastInsertId();
        // QA-BAC-3 sits in the empty Baccalaureate class; QA-BAC-4 belongs to
        // the non-Baccalaureate class and must never appear in the scope.
        $targetClass = match ($code) {
            'QA-BAC-3' => $emptyClassId,
            'QA-BAC-4' => $generalClassId,
            'QA-BAC-5' => $mixedClassId,
            'QA-BAC-6', 'QA-BAC-7', 'QA-BAC-8' => $statusClassId,
            default => $classId,
        };
        $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
                   VALUES ({$studentId}, {$yearId}, {$gradeId}, {$targetClass}, '2026-09-01', 'active')");
        $studentIds[$code] = $studentId;
    }

    $weekly = new WeeklyAssessmentService(new AssessmentRepository());
    $repo = new AssessmentRepository();

    $create = static function (string $type, string $date) use ($weekly, $yearId, $classId, $subjectId): int {
        return $weekly->create($yearId, [
            'class_id' => $classId,
            'subject_id' => $subjectId,
            'assessment_type' => $type,
            'assessment_date' => $date,
            'max_score' => '20',
            'title' => 'QA ' . $type,
            'learning_outcomes' => '',
            'notes' => '',
        ], null);
    };

    $createFor = static function (int $class, int $subject, string $type, string $date) use ($weekly, $yearId): int {
        return $weekly->create($yearId, [
            'class_id' => $class,
            'subject_id' => $subject,
            'assessment_type' => $type,
            'assessment_date' => $date,
            'max_score' => '20',
            'title' => 'QA ' . $type,
            'learning_outcomes' => '',
            'notes' => '',
        ], null);
    };

    $weeklyA = $create('weekly', '2026-10-05');
    $weeklyB = $create('weekly', '2026-10-12');
    $monthly1 = $create('monthly', '2026-10-19');
    $monthly2 = $create('monthly', '2026-11-16');
    $classroom = $create('classroom', '2026-10-20');

    // Student 1 completes everything, student 2 records only part of it.
    foreach ([$weeklyA, $weeklyB, $monthly1, $monthly2, $classroom] as $assessmentId) {
        $repo->upsertScore($assessmentId, $studentIds['QA-BAC-1'], 'scored', 18.0, null);
    }
    $repo->upsertScore($weeklyA, $studentIds['QA-BAC-2'], 'scored', 12.0, null);
    // A recorded absence is evidence, not a zero: it counts as recorded work.
    $repo->upsertScore($weeklyB, $studentIds['QA-BAC-2'], 'absent', null, null);
    $repo->upsertScore($monthly1, $studentIds['QA-BAC-2'], 'scored', 11.0, null);

    // Mixed class: four weekly assessments across two subjects. Student 5
    // completes subject 1 fully and one of two in subject 2 -- 75% overall but
    // 50% in one subject, which the decree treats as not yet eligible.
    $mixed1a = $createFor($mixedClassId, $subjectId, 'weekly', '2026-10-05');
    $mixed1b = $createFor($mixedClassId, $subjectId, 'weekly', '2026-10-12');
    $mixed2a = $createFor($mixedClassId, $subject2Id, 'weekly', '2026-10-06');
    $createFor($mixedClassId, $subject2Id, 'weekly', '2026-10-13');
    foreach ([$mixed1a, $mixed1b, $mixed2a] as $assessmentId) {
        $repo->upsertScore($assessmentId, $studentIds['QA-BAC-5'], 'scored', 15.0, null);
    }

    // Status matrix: three weekly assessments, then a cancellation.
    $statusA1 = $createFor($statusClassId, $subjectId, 'weekly', '2026-10-05');
    $statusA2 = $createFor($statusClassId, $subjectId, 'weekly', '2026-10-12');
    $statusA3 = $createFor($statusClassId, $subjectId, 'weekly', '2026-10-19');
    // 6: zero marks are a scored performance. 7: absent/excused/exempt are
    // evidence, not performance. 8: two scored papers and one missing paper.
    foreach ([$statusA1, $statusA2, $statusA3] as $assessmentId) {
        $repo->upsertScore($assessmentId, $studentIds['QA-BAC-6'], 'scored', 0.0, null);
    }
    $repo->upsertScore($statusA1, $studentIds['QA-BAC-7'], 'absent', null, null);
    $repo->upsertScore($statusA2, $studentIds['QA-BAC-7'], 'excused', null, null);
    $repo->upsertScore($statusA3, $studentIds['QA-BAC-7'], 'exempt', null, null);
    $repo->upsertScore($statusA1, $studentIds['QA-BAC-8'], 'scored', 10.0, null);
    $repo->upsertScore($statusA2, $studentIds['QA-BAC-8'], 'scored', 12.0, null);
    $repo->upsertScore($statusA3, $studentIds['QA-BAC-8'], 'missing', null, null);

    // Two recorded attendance days: the denominator for the behaviour and
    // attendance component. Student 1 attends both; student 2 only the first.
    $db->exec("INSERT INTO attendance_records
                 (academic_year_id, class_id, student_id, record_date, status)
               VALUES
                 ({$yearId}, {$classId}, {$studentIds['QA-BAC-1']}, '2026-10-01', 'present'),
                 ({$yearId}, {$classId}, {$studentIds['QA-BAC-1']}, '2026-10-02', 'late'),
                 ({$yearId}, {$classId}, {$studentIds['QA-BAC-2']}, '2026-10-01', 'present'),
                 ({$yearId}, {$classId}, {$studentIds['QA-BAC-2']}, '2026-10-02', 'absent')");

    // Published homework: two for the class. Student 1 has both, student 2 none.
    $db->exec("INSERT INTO homework_assignments
                 (academic_year_id, term_id, class_id, subject_id, teacher_id, title, instructions,
                  homework_type, assigned_on, due_on, status, max_score, created_by)
               VALUES
                 ({$yearId}, NULL, {$classId}, {$subjectId}, NULL, 'QA HW 1', '', 'written', '2026-10-01', '2026-10-08', 'published', 10, NULL),
                 ({$yearId}, NULL, {$classId}, {$subjectId}, NULL, 'QA HW 2', '', 'written', '2026-10-08', '2026-10-15', 'published', 10, NULL)");
    $homeworkIds = $db->query("SELECT id FROM homework_assignments WHERE class_id = {$classId} AND title LIKE 'QA HW %'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($homeworkIds as $homeworkId) {
        $db->exec("INSERT INTO homework_submissions (assignment_id, student_id, status, score, feedback)
                   VALUES ({$homeworkId}, {$studentIds['QA-BAC-1']}, 'submitted', 9, NULL)");
    }

    // One active project with a finalised evaluation for student 1 only.
    $db->exec("INSERT INTO projects
                 (academic_year_id, title_en, title_ar, description_en, description_ar, project_type,
                  class_id, grade_id, subject_id, starts_on, due_on, status)
               VALUES ({$yearId}, 'QA Project', 'مشروع اختبار', '', '', 'individual', {$classId}, {$gradeId}, {$subjectId}, '2026-10-01', '2026-10-30', 'active')");
    $projectId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO project_evaluations (project_id, student_id, rubric_id, score, feedback, status, evaluated_on)
               VALUES ({$projectId}, {$studentIds['QA-BAC-1']}, NULL, 15, NULL, 'final', '2026-10-28')");

    // Certificate marks: one 100-mark sitting per subject. A second, lower
    // sitting in the same subject must not be added to the total.
    $db->exec("INSERT INTO exams (academic_year_id, name_en, name_ar, term, max_score, weight, is_active)
               VALUES ({$yearId}, 'QA Certificate', 'QA شهادة', 1, 100, 100, 1)");
    $certExam = (int) $db->lastInsertId();
    $db->exec("INSERT INTO exams (academic_year_id, name_en, name_ar, term, max_score, weight, is_active)
               VALUES ({$yearId}, 'QA Certificate Retake', 'QA إعادة', 1, 100, 100, 1)");
    $retakeExam = (int) $db->lastInsertId();
    $db->exec("INSERT INTO exam_scores (exam_id, student_id, subject_id, score)
               VALUES
                 ({$certExam}, {$studentIds['QA-BAC-1']}, {$subjectId}, 88),
                 ({$certExam}, {$studentIds['QA-BAC-1']}, {$subject2Id}, 92),
                 ({$retakeExam}, {$studentIds['QA-BAC-1']}, {$subjectId}, 70)");

    $service = new BaccalaureateReadinessService();

    // Class discovery.
    $classes = $service->classes($yearId);
    $classIds = array_column($classes, 'id');
    bacCheck(in_array($classId, $classIds, true), 'A Baccalaureate pathway class is discovered');
    bacCheck(in_array($emptyClassId, $classIds, true), 'A second Baccalaureate pathway class is discovered');
    bacCheck(!in_array($generalClassId, $classIds, true), 'A non-Baccalaureate class is excluded');

    $readiness = $service->readiness($yearId, $classId);
    bacCheck($readiness['required_percent'] === 60, 'The roster reports the 60% requirement');
    bacCheck(array_sum($readiness['policies'][0]['weights']) === 100, 'The roster reports the policy weights');
    bacCheck(
        $readiness['policies'][0]['weights'] === [
            'project' => 15,
            'weekly_assessment' => 20,
            'homework_classwork' => 15,
            'behavior_attendance' => 10,
            'first_monthly_assessment' => 20,
            'second_monthly_assessment' => 20,
        ],
        'The policy is the six-component Article 8 split (15/20/15/10/20/20)'
    );
    bacCheck(
        !isset($readiness['policies'][0]['weights']['final_exam']),
        'The final examination is not a year-work component'
    );
    bacCheck(
        $readiness['policies'][0]['component_keys'] === [
            'project',
            'weekly_assessment',
            'homework_classwork',
            'behavior_attendance',
            'first_monthly_assessment',
            'second_monthly_assessment',
        ],
        'Requirements are exactly the components the policy weights'
    );
    bacCheck(count($readiness['rows']) === 2, 'Only the class roster is scored, not the outsider');

    $byStudent = [];
    foreach ($readiness['rows'] as $row) {
        $byStudent[$row['student_id']] = $row;
    }

    $complete = $byStudent[$studentIds['QA-BAC-1']] ?? null;
    $partial = $byStudent[$studentIds['QA-BAC-2']] ?? null;

    bacCheck($complete !== null && $complete['eligibility'] === 'eligible', 'A fully recorded student is eligible');
    bacCheck($complete !== null && $complete['met_count'] === 6 && $complete['scheduled_count'] === 6, 'Every weighted requirement is met');
    bacCheck(
        $complete !== null
        && $complete['components']['weekly_assessment']['recorded'] === 2
        && $complete['components']['weekly_assessment']['expected'] === 2,
        'Weekly completion counts recorded over expected'
    );
    bacCheck(
        $complete !== null
        && $complete['components']['homework_classwork']['recorded'] === 3
        && $complete['components']['homework_classwork']['expected'] === 3,
        'Homework and classwork combine into one requirement'
    );
    bacCheck(
        $complete !== null
        && $complete['components']['behavior_attendance']['recorded'] === 2
        && $complete['components']['behavior_attendance']['expected'] === 2,
        'Behaviour and attendance count recorded attendance days'
    );
    bacCheck(
        $complete !== null && $complete['components']['project']['recorded'] === 1,
        'The weighted project is required, not optional'
    );

    bacCheck(
        $partial !== null && $partial['eligibility'] === 'not_eligible',
        'An absence is not completion: the learner is below 60% of the subject'
    );
    bacCheck(
        $partial !== null && $partial['year_work_eligibility'] === 'not_eligible',
        'The year-work record is reported separately from the statutory condition'
    );
    bacCheck(
        $partial !== null && $partial['subject_met_count'] === 0 && $partial['subject_scheduled_count'] === 1,
        'The statutory condition counts subjects, not weighted components'
    );
    bacCheck(
        $partial !== null && in_array('homework_classwork', $partial['missing'], true),
        'Missing homework and classwork is named as one missing requirement'
    );
    bacCheck(
        $partial !== null && in_array('second_monthly_assessment', $partial['missing'], true),
        'The missing second monthly assessment is named separately'
    );
    bacCheck(
        $partial !== null && !in_array('first_monthly_assessment', $partial['missing'], true),
        'A recorded first monthly assessment is not reported missing'
    );
    bacCheck(
        $partial !== null && $partial['components']['weekly_assessment']['recorded'] === 1,
        'A recorded absence is evidence but is not counted as completion'
    );
    bacCheck(
        $partial !== null && $partial['components']['weekly_assessment']['percent'] === 50,
        'Completion counts performed papers, not database rows'
    );

    // Status matrix: zero, absence, excuse, exemption, missing, cancellation.
    $status = $service->readiness($yearId, $statusClassId);
    $statusBy = [];
    foreach ($status['rows'] as $row) {
        $statusBy[(int) $row['student_id']] = $row;
    }
    $zero = $statusBy[$studentIds['QA-BAC-6']] ?? null;
    $evidence = $statusBy[$studentIds['QA-BAC-7']] ?? null;
    $twoOfThree = $statusBy[$studentIds['QA-BAC-8']] ?? null;

    bacCheck($zero !== null && $zero['eligibility'] === 'eligible', 'A zero mark is a scored paper and counts as completion');
    bacCheck(
        $zero !== null && $zero['subject_eligibility'][0]['recorded'] === 3,
        'Three zero marks are three completed assessments, not missing work'
    );
    bacCheck($evidence !== null && $evidence['eligibility'] === 'not_eligible', 'Absence, excuse and exemption are not completion');
    bacCheck(
        $evidence !== null && $evidence['subject_eligibility'][0]['recorded'] === 0,
        'Evidence-only statuses add nothing to the completion count'
    );
    bacCheck($twoOfThree !== null && $twoOfThree['eligibility'] === 'eligible', 'Two scored papers of three reach 67%');
    bacCheck(
        $twoOfThree !== null && $twoOfThree['subject_eligibility'][0]['percent'] === 67,
        'A missing paper lowers completion without becoming a zero mark'
    );

    // A cancelled assessment leaves the denominator and its marks stop counting.
    $weekly->cancel($statusA1, 'QA cancellation: timetable clash', null);
    $afterCancel = $service->readiness($yearId, $statusClassId);
    $afterBy = [];
    foreach ($afterCancel['rows'] as $row) {
        $afterBy[(int) $row['student_id']] = $row;
    }
    $zeroAfter = $afterBy[$studentIds['QA-BAC-6']] ?? null;
    $twoAfter = $afterBy[$studentIds['QA-BAC-8']] ?? null;
    $evidenceAfter = $afterBy[$studentIds['QA-BAC-7']] ?? null;

    bacCheck(
        $zeroAfter !== null && $zeroAfter['subject_eligibility'][0]['expected'] === 2,
        'A cancelled assessment is removed from the completion denominator'
    );
    bacCheck(
        $zeroAfter !== null && $zeroAfter['subject_eligibility'][0]['recorded'] === 2,
        'A mark recorded before cancellation no longer counts as completion'
    );
    bacCheck($zeroAfter !== null && $zeroAfter['eligibility'] === 'eligible', 'The remaining scored papers still certify eligibility');
    bacCheck($twoAfter !== null && $twoAfter['eligibility'] === 'not_eligible', 'Cancelling the paper a learner scored drops that learner below 60%');
    bacCheck($evidenceAfter !== null && $evidenceAfter['eligibility'] === 'not_eligible', 'Cancellation does not turn evidence into completion');
    $cancelledSheet = $weekly->sheet($statusA1);
    bacCheck(
        (string) ($cancelledSheet['assessment']['status'] ?? '') === 'cancelled'
        && (string) ($cancelledSheet['assessment']['cancel_reason'] ?? '') !== '',
        'The cancelled assessment keeps its row, reason and recorded results'
    );
    $refusedCancelledSheet = false;
    try {
        $weekly->saveScores($statusA1, [$studentIds['QA-BAC-6'] => 'scored'], [$studentIds['QA-BAC-6'] => '5'], []);
    } catch (RuntimeException) {
        $refusedCancelledSheet = true;
    }
    bacCheck($refusedCancelledSheet, 'A cancelled assessment refuses new results');

    // Per-subject proof: 75% overall cannot cover a subject at 50%.
    $mixed = $service->readiness($yearId, $mixedClassId);
    $mixedRow = $mixed['rows'][0] ?? null;
    bacCheck($mixedRow !== null && count((array) $mixedRow['subject_eligibility']) === 2, 'Both subjects are evaluated separately');
    bacCheck(
        $mixedRow !== null && $mixedRow['subject_met_count'] === 1 && $mixedRow['subject_scheduled_count'] === 2,
        'One subject meets the condition and one does not'
    );
    bacCheck(
        $mixedRow !== null && $mixedRow['eligibility'] === 'not_eligible',
        'A subject below 60% blocks the first exam even when the overall share is 75%'
    );
    bacCheck($mixedRow !== null && $mixedRow['subject_lowest_percent'] === 50, 'The lowest subject is reported at 50%');
    bacCheck($mixedRow !== null && count((array) $mixedRow['subject_short']) === 1, 'The short subject is named');

    // A class with no scheduled work cannot be certified either way.
    $empty = $service->readiness($yearId, $emptyClassId);
    bacCheck(count($empty['rows']) === 1, 'The pending class roster is read');
    $pendingRow = $empty['rows'][0];
    bacCheck($pendingRow['eligibility'] === 'pending', 'No scheduled work means pending, not a zero');
    bacCheck(
        $pendingRow['components']['weekly_assessment']['percent'] === null
        && $pendingRow['components']['weekly_assessment']['expected'] === 0,
        'An unscheduled requirement has no percentage instead of 0%'
    );

    // Student explanation.
    $detail = $service->student($studentIds['QA-BAC-1'], $yearId);
    bacCheck($detail['track'] === 'BACCALAUREATE', 'The student resolves to the Baccalaureate track');
    bacCheck($detail['pathway_code'] === 'MED_LIFE', 'The student resolves to the Medicine pathway');
    bacCheck(count($detail['subjects']) === 1, 'The subject breakdown lists the assessed subject');
    bacCheck(
        ($detail['subject_eligibility'][0]['percent'] ?? null) === 100
        && ($detail['subject_eligibility'][0]['met'] ?? false) === true,
        'The student explanation carries the per-subject statutory condition'
    );
    bacCheck($detail['subjects'][0]['recorded'] === 5, 'The subject breakdown counts every recorded outcome');
    bacCheck($detail['component_keys'] === [
        'project',
        'weekly_assessment',
        'homework_classwork',
        'behavior_attendance',
        'first_monthly_assessment',
        'second_monthly_assessment',
    ], 'The student explanation lists only weighted requirements');
    bacCheck((int) $detail['rules']['completion_percent'] === 60, 'The student explanation carries the requirement');

    // Recorded certificate total: subject 1 keeps its best 88, not 88 + 70.
    $final = (array) $detail['final_result'];
    bacCheck($final['subject_count'] === 2, 'The certificate summary counts one mark per subject');
    bacCheck((float) $final['total'] === 180.0, 'A second, lower sitting is not added to the total');
    bacCheck((float) $final['max_total'] === 200.0, 'The maximum is the sum of the sittings that exist');
    bacCheck((float) $final['percent'] === 90.0, 'The recorded total reports its percentage');
    bacCheck($final['complete'] === false, 'Two subjects are not yet the six-subject certificate');

    // A student outside the track has no year-work policy: not applicable, not 0%.
    $general = $service->student($studentIds['QA-BAC-4'], $yearId);
    bacCheck($general['track'] !== 'BACCALAUREATE', 'A general-track student keeps the general track');
    bacCheck($general['year_work_enabled'] === false, 'Year-work is disabled for a general-track student');
    bacCheck($general['eligibility'] === 'not_applicable', 'A student outside the policy is not applicable, not failing');
    bacCheck($general['components'] === [], 'A not-applicable student has no invented requirements');

    $threw = false;
    try {
        $service->student($studentIds['QA-BAC-3'], $yearId + 999);
    } catch (RuntimeException) {
        $threw = true;
    }
    bacCheck($threw, 'A student without an enrollment cannot be explained');

    // Document contract.
    \App\Middleware\AcademicYearContext::set([
        'id' => $yearId,
        'label' => $yearLabel,
        'is_closed' => 0,
    ]);
    $registry = new DocumentRegistry();
    bacCheck($registry->has('baccalaureate-readiness'), 'The readiness document is registered');
    $document = $registry->make('baccalaureate-readiness')->build(
        ['student_id' => (string) $studentIds['QA-BAC-1']],
        DocumentIdentity::resolve('en', $yearLabel)
    );
    bacCheck($document->key === 'baccalaureate-readiness', 'The readiness document builds for a student');
    $classDocument = $registry->make('baccalaureate-readiness')->build(
        ['class_id' => (string) $classId],
        DocumentIdentity::resolve('ar', $yearLabel)
    );
    bacCheck($classDocument->orientation === 'landscape', 'The class readiness document prints landscape');
} catch (Throwable $e) {
    $failed++;
    fwrite(STDOUT, '  FAIL  ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    fwrite(STDOUT, $e->getTraceAsString() . "\n");
} finally {
    $db->rollBack();
}

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed.\n");
if ($failed === 0) {
    fwrite(STDOUT, "PASS: pathway resolution, completion eligibility and readiness reporting\n");
}
exit($failed === 0 ? 0 : 1);
