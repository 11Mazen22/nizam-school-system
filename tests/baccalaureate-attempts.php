<?php

declare(strict_types=1);

/**
 * Article 7: every attempt is preserved, the highest mark per subject counts.
 *
 * The defect this test guards: a retake recorded in `exam_attempts` used to
 * be invisible to the certificate because only `exam_scores` was read.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\BaccalaureateReadinessRepository;
use App\Services\BaccalaureateReadinessService;

$passed = 0;
$failed = 0;

function baCheck(bool $condition, string $label): void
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

fwrite(STDOUT, "Baccalaureate attempts (Article 7)\n" . str_repeat('=', 60) . "\n");

$db = Database::connection();
$db->beginTransaction();

try {
    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    $oldYearId = (int) $db->query("SELECT id FROM academic_years WHERE is_active = 0 ORDER BY id DESC LIMIT 1")->fetchColumn();
    if ($oldYearId <= 0) {
        $db->exec("INSERT INTO academic_years (label, start_date, end_date, is_active, is_closed)
                   VALUES ('QA-ATT-OLD', '2024-09-01', '2025-06-30', 0, 0)");
        $oldYearId = (int) $db->lastInsertId();
    }
    $grade3 = (int) $db->query('SELECT id FROM grades WHERE sort_order = 3 ORDER BY id LIMIT 1')->fetchColumn();

    $db->exec("DELETE e FROM student_enrollments e JOIN students s ON s.id = e.student_id WHERE s.student_code IN ('QA-ATT-1', 'QA-ATT-RULE')");
    $db->exec("DELETE FROM students WHERE student_code IN ('QA-ATT-1', 'QA-ATT-RULE')");
    $db->exec("DELETE FROM classes WHERE name = 'QA-ATT-CLASS'");
    $db->exec("DELETE FROM exams WHERE name_en LIKE 'QA-ATT-%'");
    $db->exec("DELETE FROM subjects WHERE code = 'QA-ATT-SUB'");

    $db->exec("INSERT INTO subjects (code, name_ar, name_en) VALUES ('QA-ATT-SUB', 'مادة اختبار المحاولات', 'QA Attempts Subject')");
    $subjectId = (int) $db->lastInsertId();

    $makeExam = static function (int $year, string $name, float $max) use ($db): int {
        $db->exec("INSERT INTO exams (academic_year_id, name_en, name_ar, max_score, weight, is_active)
                   VALUES ({$year}, 'QA-ATT-{$name}', 'QA-ATT-{$name}', {$max}, 100, 1)");
        return (int) $db->lastInsertId();
    };
    $examA = $makeExam($yearId, 'A', 100);
    $examB = $makeExam($yearId, 'B', 100);
    $examOld = $makeExam($oldYearId, 'OLD', 100);

    $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
               VALUES ('QA-ATT-1', 'QA Attempts One', 'm', '2008-03-03', 'muslim', 'active')");
    $studentId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, pathway_ar, is_active)
               VALUES ({$grade3}, {$yearId}, 'QA-ATT-CLASS', 'مسار الطب - أحياء', 1)");
    $classId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status, academic_track)
               VALUES ({$studentId}, {$yearId}, {$grade3}, {$classId}, '2026-09-01', 'active', 'BACCALAUREATE')");

    // Sitting A: 70. Sitting B: 80. A retake in the ledger: 90.
    $db->exec("INSERT INTO exam_scores (exam_id, student_id, subject_id, score)
               VALUES ({$examA}, {$studentId}, {$subjectId}, 70), ({$examB}, {$studentId}, {$subjectId}, 80)");
    $db->exec("INSERT INTO exam_attempts (exam_id, student_id, subject_id, attempt_number, score)
               VALUES ({$examB}, {$studentId}, {$subjectId}, 2, 90)");

    $repo = new BaccalaureateReadinessRepository();
    $marks = $repo->highestSubjectMarks($studentId, $yearId);
    baCheck(count($marks) === 1, 'One subject produces one certificate mark');
    baCheck((float) $marks[0]['score'] === 90.0, 'A ledger retake beats both scorebook sittings');
    baCheck((int) $marks[0]['attempts'] === 3, 'All three attempts are counted in the history');
    baCheck((string) $marks[0]['exam_year'] !== '', 'The mark names the academic year it came from');
    baCheck((int) $marks[0]['academic_year_id'] === $yearId, 'The winning attempt belongs to the current year');

    // A lower retake must not replace a higher sitting.
    $db->exec("INSERT INTO exam_attempts (exam_id, student_id, subject_id, attempt_number, score)
               VALUES ({$examA}, {$studentId}, {$subjectId}, 3, 40)");
    $marks = $repo->highestSubjectMarks($studentId, $yearId);
    baCheck((float) $marks[0]['score'] === 90.0, 'A lower retake never replaces the best mark');

    // A previous year's sitting is preserved but excluded by same_year scope.
    $db->exec("INSERT INTO exam_scores (exam_id, student_id, subject_id, score)
               VALUES ({$examOld}, {$studentId}, {$subjectId}, 95)");
    $sameYear = $repo->highestSubjectMarks($studentId, $yearId, 'same_year');
    baCheck((float) $sameYear[0]['score'] === 90.0, 'same_year scope ignores an earlier year\'s higher mark');
    $allYears = $repo->highestSubjectMarks($studentId, $yearId, 'all_years');
    baCheck((float) $allYears[0]['score'] === 95.0, 'all_years scope counts the earlier year');
    baCheck((int) $allYears[0]['academic_year_id'] === $oldYearId, 'all_years reports which year supplied the mark');
    baCheck((string) ($allYears[0]['exam_year'] ?? '') !== (string) ($sameYear[0]['exam_year'] ?? ''), 'The year label follows the winning attempt');

    // F-04: the certificate must follow the school's rule, not always report the
    // highest attempt. One exam, a first sitting of 70 and retakes of 90 and 55.
    $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
               VALUES ('QA-ATT-RULE', 'QA Attempts Rule', 'f', '2008-04-04', 'muslim', 'active')");
    $ruleStudentId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status, academic_track)
               VALUES ({$ruleStudentId}, {$yearId}, {$grade3}, {$classId}, '2026-09-01', 'active', 'BACCALAUREATE')");
    $examRule = $makeExam($yearId, 'RULE', 100);
    $db->exec("INSERT INTO exam_scores (exam_id, student_id, subject_id, score, base_score)
               VALUES ({$examRule}, {$ruleStudentId}, {$subjectId}, 90, 70)");
    $db->exec("INSERT INTO exam_attempts (exam_id, student_id, subject_id, attempt_number, score)
               VALUES ({$examRule}, {$ruleStudentId}, {$subjectId}, 2, 90),
                      ({$examRule}, {$ruleStudentId}, {$subjectId}, 3, 55)");

    $ruleCertificate = static fn (): float => (float) (new BaccalaureateReadinessService())
        ->student($ruleStudentId, $yearId)['final_result']['subjects'][0]['score'];

    \App\Services\SettingsService::set(\App\Services\ExamRetakeService::SETTING_KEY, 'highest', 'string');
    baCheck($ruleCertificate() === 90.0, 'The certificate reports the highest attempt');
    \App\Services\SettingsService::set(\App\Services\ExamRetakeService::SETTING_KEY, 'first', 'string');
    baCheck($ruleCertificate() === 70.0, 'The certificate follows the first-sitting rule');
    \App\Services\SettingsService::set(\App\Services\ExamRetakeService::SETTING_KEY, 'latest', 'string');
    baCheck($ruleCertificate() === 55.0, 'The certificate follows the latest-sitting rule');
    \App\Services\SettingsService::set(\App\Services\ExamRetakeService::SETTING_KEY, 'highest', 'string');
    baCheck($ruleCertificate() === 90.0, 'Restoring the rule restores the highest attempt');

    $detail = (new BaccalaureateReadinessService())->student($studentId, $yearId);
    baCheck((float) $detail['final_result']['subjects'][0]['score'] === 90.0, 'The student explanation uses the same best mark');
    baCheck((string) $detail['final_result']['attempt_scope'] === 'same_year', 'The explanation states the configured attempt scope');
    baCheck((int) $detail['final_result']['subject_count'] === 1, 'A partial certificate reports one recorded subject');
    baCheck($detail['final_result']['complete'] === false, 'A partial certificate is not called complete');
    baCheck((int) $detail['final_result']['required'] === 6, 'The required subject count comes from the policy (6 by default)');

    // The shortfall sentence must read the configured count, not a constant.
    // The rules file is edited for the duration of this block and restored in
    // a shutdown handler as well as the finally, so a fatal cannot leave it
    // changed.
    $renderReadiness = static function (array $detail): string {
        $student = ['full_name' => 'QA Attempts One', 'student_code' => 'QA-ATT-1'];
        $readinessShowIdentity = false;
        $readinessShowStaffNotes = false;
        ob_start();
        include dirname(__DIR__) . '/views/partials/readiness-detail.php';
        return (string) ob_get_clean();
    };
    $shortfallPattern = static fn (int $n): string => '/(?<![0-9])' . $n . '( مادة| subject)/u';

    $defaultHtml = $renderReadiness($detail);
    baCheck((bool) preg_match($shortfallPattern(5), $defaultHtml), 'With six required, the message says five subjects are missing');

    $rulesPath = $root . '/database/official/academic-rules.json';
    $originalRules = (string) file_get_contents($rulesPath);
    $restoreRules = static function () use ($rulesPath, $originalRules): void {
        file_put_contents($rulesPath, $originalRules);
        \App\Services\AcademicRulesService::reload();
    };
    register_shutdown_function($restoreRules);
    try {
        $rules = json_decode($originalRules, true, 512, JSON_THROW_ON_ERROR);
        $rules['final_result']['subject_count'] = 8;
        file_put_contents($rulesPath, json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
        \App\Services\AcademicRulesService::reload();

        $eight = (new BaccalaureateReadinessService())->student($studentId, $yearId);
        baCheck((int) $eight['final_result']['required'] === 8, 'A configured count of eight reaches the explanation');
        $eightHtml = $renderReadiness($eight);
        baCheck((bool) preg_match($shortfallPattern(7), $eightHtml), 'With eight required, the message says seven subjects are missing');
        baCheck(!preg_match($shortfallPattern(5), $eightHtml), 'It no longer says five when the policy requires eight');
    } finally {
        $restoreRules();
    }

    $afterRestore = (new BaccalaureateReadinessService())->student($studentId, $yearId);
    baCheck((int) $afterRestore['final_result']['required'] === 6, 'Restoring the policy restores the required count');
    baCheck((bool) preg_match($shortfallPattern(5), $renderReadiness($afterRestore)), 'The message returns to five missing subjects');
} catch (Throwable $e) {
    $failed++;
    fwrite(STDOUT, '  FAIL  ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    fwrite(STDOUT, $e->getTraceAsString() . "\n");
} finally {
    $db->rollBack();
}

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed.\n");
if ($failed === 0) {
    fwrite(STDOUT, "PASS: Article 7 attempts and highest mark\n");
}
exit($failed === 0 ? 0 : 1);
