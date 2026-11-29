<?php

declare(strict_types=1);

/**
 * Declining-performance and learning-gap detection (REQ-22.2).
 *
 * The detector is evidence-based: it reports the actual scored results and the
 * computed change, never a label about the learner. This suite drives the real
 * repository, service and settings table inside a transaction that is always
 * rolled back:
 *
 *  - thresholds come from configuration and are clamped to sane bounds;
 *  - a sustained drop past the configured points is a declining signal;
 *  - repeated results below the configured percentage are a learning gap;
 *  - a stable subject produces no signal;
 *  - too little history is "insufficient", not "stable";
 *  - changing the thresholds changes the answer without changing the data;
 *  - every flag carries the dates and marks that justify it.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\PerformanceTrendService;
use App\Services\SettingsService;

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

$db = Database::connection();
$service = new PerformanceTrendService();
$suffix = strtolower(bin2hex(random_bytes(3)));

fwrite(STDOUT, "Schema\n");
try {
    $db->query("SELECT a.subject_id, a.assessment_date, sc.score, a.max_score
                  FROM assessment_scores sc
                  JOIN assessments a ON a.id = sc.assessment_id
                 WHERE sc.status = 'scored' LIMIT 1");
    check(true, 'Scored assessment evidence can be read');
} catch (Throwable) {
    check(false, 'Scored assessment evidence can be read');
}

$db->beginTransaction();

try {
    $studentId = (int) ($db->query('SELECT id FROM students ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    $otherStudentId = (int) ($db->query('SELECT id FROM students WHERE id <> ' . $studentId . ' ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    $yearId = (int) ($db->query('SELECT id FROM academic_years ORDER BY is_active DESC, id DESC LIMIT 1')->fetchColumn() ?: 0);
    $classId = (int) ($db->query('SELECT id FROM classes ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    $subjectIds = array_map(
        static fn (array $row): int => (int) $row['id'],
        $db->query('SELECT id FROM subjects ORDER BY id LIMIT 4')->fetchAll()
    );
    check($studentId > 0 && $otherStudentId > 0 && $yearId > 0 && $classId > 0 && count($subjectIds) >= 4, 'The fixture student, year, class and subjects exist');

    // --- Thresholds -------------------------------------------------------
    fwrite(STDOUT, "\nThresholds\n");
    SettingsService::set('analysis.performance_window', 4, 'int');
    SettingsService::set('analysis.performance_decline_points', 10, 'int');
    SettingsService::set('analysis.performance_gap_percent', 50, 'int');
    SettingsService::set('analysis.performance_min_points', 3, 'int');

    $thresholds = $service->thresholds();
    check($thresholds === ['window' => 4, 'decline_points' => 10, 'gap_percent' => 50, 'min_points' => 3], 'The configured thresholds are read back');

    SettingsService::set('analysis.performance_window', 1, 'int');
    SettingsService::set('analysis.performance_min_points', 99, 'int');
    $clamped = $service->thresholds();
    check($clamped['window'] === 2, 'A window below two is clamped to two');
    check($clamped['min_points'] <= $clamped['window'], 'The minimum point count never exceeds the window');
    SettingsService::set('analysis.performance_window', 4, 'int');
    SettingsService::set('analysis.performance_min_points', 3, 'int');

    // --- Evidence fixtures -------------------------------------------------
    fwrite(STDOUT, "\nEvidence fixtures\n");
    $insertAssessment = $db->prepare(
        "INSERT INTO assessments (academic_year_id, class_id, subject_id, assessment_type, title, assessment_date, max_score, created_at, updated_at)
         VALUES (:year, :class, :subject, 'weekly', :title, :date, 100, NOW(), NOW())"
    );
    $insertScore = $db->prepare(
        "INSERT INTO assessment_scores (assessment_id, student_id, status, score, created_at, updated_at)
         VALUES (:assessment, :student, 'scored', :score, NOW(), NOW())"
    );

    $series = [
        $subjectIds[0] => [90, 88, 70, 60], // sustained decline, all above the gap line
        $subjectIds[1] => [40, 45, 42, 48], // repeated low results, no large drop
        $subjectIds[2] => [75, 76, 74, 75], // stable
        $subjectIds[3] => [80, 70],         // too little history
    ];
    $assessmentRows = 0;
    foreach ($series as $subjectId => $scores) {
        foreach ($scores as $index => $score) {
            $date = date('Y-m-d', strtotime('2026-09-01 +' . $index . ' day'));
            $insertAssessment->execute([
                'year' => $yearId,
                'class' => $classId,
                'subject' => $subjectId,
                'title' => 'Trend probe ' . $suffix . ' #' . $index,
                'date' => $date,
            ]);
            $assessmentId = (int) $db->lastInsertId();
            $insertScore->execute(['assessment' => $assessmentId, 'student' => $studentId, 'score' => $score]);
            $assessmentRows++;
        }
    }
    check($assessmentRows === 14, 'Fourteen scored assessments were recorded');

    // --- Detection ---------------------------------------------------------
    fwrite(STDOUT, "\nDetection\n");
    $result = $service->detect($studentId, $yearId);
    check($result['evidence_points'] === 14, 'Every scored assessment is used as evidence');
    check($result['declining_count'] === 1, 'Exactly one declining signal is reported');
    check($result['gap_count'] === 1, 'Exactly one learning-gap signal is reported');
    check(count($result['flags']) === 2, 'Two evidence flags exist in total');

    $bySubject = [];
    foreach ($result['subjects'] as $subject) {
        $bySubject[$subject['subject_id']] = $subject;
    }

    $declining = $bySubject[$subjectIds[0]] ?? null;
    check($declining !== null && $declining['trend'] === 'declining', 'The falling subject is classified as declining');
    check($declining !== null && $declining['delta'] === -24.0, 'The decline is measured as a 24-point drop');
    check($declining !== null && $declining['point_count'] === 4, 'The signal cites four results');
    $declineFlag = $declining['flags'][0] ?? null;
    check($declineFlag !== null && $declineFlag['type'] === 'declining', 'The flag names the decline type');
    check($declineFlag !== null && $declineFlag['earlier_average'] === 89.0 && $declineFlag['later_average'] === 65.0, 'The flag carries both averages');
    check($declineFlag !== null && isset($declineFlag['from'], $declineFlag['to']), 'The flag carries the evidence date range');

    $gap = $bySubject[$subjectIds[1]] ?? null;
    check($gap !== null && $gap['trend'] === 'stable', 'Repeated low results need not be a steep drop');
    $gapFlag = $gap['flags'][0] ?? null;
    check($gapFlag !== null && $gapFlag['type'] === 'learning_gap', 'The low-results subject reports a learning gap');
    check($gapFlag !== null && $gapFlag['below_count'] === 4 && $gapFlag['lowest'] === 40.0, 'The gap cites how many results were low and the lowest');

    $stable = $bySubject[$subjectIds[2]] ?? null;
    check($stable !== null && $stable['trend'] === 'stable' && $stable['flags'] === [], 'A stable subject produces no flag');

    $insufficient = $bySubject[$subjectIds[3]] ?? null;
    check($insufficient !== null && $insufficient['trend'] === 'insufficient', 'Too little history is insufficient, not stable');
    check($insufficient !== null && $insufficient['flags'] === [], 'Insufficient evidence produces no flag');

    foreach ($result['flags'] as $flag) {
        check(!array_key_exists('label', $flag) && !array_key_exists('student_label', $flag), 'A flag carries evidence, never a learner label');
        break;
    }

    check($result['subjects'][0]['subject_id'] === $subjectIds[0], 'Subjects are ordered by the largest drop first');

    // --- Configurable thresholds ------------------------------------------
    fwrite(STDOUT, "\nConfigurable thresholds\n");
    SettingsService::set('analysis.performance_decline_points', 30, 'int');
    $wider = $service->detect($studentId, $yearId);
    check($wider['declining_count'] === 0, 'Raising the decline threshold removes the declining flag');
    $widerBySubject = [];
    foreach ($wider['subjects'] as $subject) {
        $widerBySubject[$subject['subject_id']] = $subject;
    }
    check($widerBySubject[$subjectIds[0]]['trend'] === 'stable', 'The same data is stable under the wider threshold');

    SettingsService::set('analysis.performance_gap_percent', 35, 'int');
    $noGap = $service->detect($studentId, $yearId);
    check($noGap['gap_count'] === 0, 'Lowering the gap line removes the learning-gap flag');

    // --- No evidence -------------------------------------------------------
    fwrite(STDOUT, "\nNo evidence\n");
    $emptyStudent = $db->prepare(
        'INSERT INTO students (student_code, full_name, status, created_at, updated_at)
         VALUES (:code, :name, \'active\', NOW(), NOW())'
    );
    $emptyStudent->execute(['code' => 'TRENDZERO-' . $suffix, 'name' => 'Trend Probe Zero ' . $suffix]);
    $emptyStudentId = (int) $db->lastInsertId();
    $none = $service->detect($emptyStudentId, $yearId);
    check($none['subjects'] === [] && $none['flags'] === [], 'A student without scored assessments produces no signals');
    check($none['evidence_points'] === 0, 'No evidence points are counted');
} catch (Throwable $e) {
    check(false, 'The performance-trend suite ran to completion (' . $e->getMessage() . ')');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
