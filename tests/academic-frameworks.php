<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-5.1 / REQ-32.7 -- separated education frameworks.
 *
 * One school can run primary, preparatory, general secondary and Baccalaureate
 * classes side by side. This test builds one class in each of the three
 * frameworks named by the requirement and proves that:
 *
 *   - the learner's framework comes from the enrolment (class stage first);
 *   - a stale Baccalaureate track on a preparatory enrolment cannot win;
 *   - year-work is a Baccalaureate rule and is never applied to another
 *     framework;
 *   - a preparatory class is never listed as a Baccalaureate class, even when
 *     its label matches a Baccalaureate pathway;
 *   - the committed grade-12 exclusion still applies.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Middleware\AcademicYearContext;
use App\Services\AcademicRulesService;
use App\Services\BaccalaureateReadinessService;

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

fwrite(STDOUT, "Separated academic frameworks (REQ-5.1 / REQ-32.7)\n");
fwrite(STDOUT, str_repeat('=', 64) . "\n");

$pdo->beginTransaction();
try {
    $year = $pdo->query('SELECT * FROM academic_years WHERE is_active = 1 LIMIT 1')->fetch();
    check($year !== false, 'An active academic year exists');
    AcademicYearContext::set($year);
    $yearId = (int) $year['id'];
    $yearLabel = (string) $year['label'];

    $prepStage = $pdo->query("SELECT id FROM educational_stages WHERE code = 'preparatory' LIMIT 1")->fetchColumn();
    $secStage = $pdo->query("SELECT id FROM educational_stages WHERE code = 'secondary' LIMIT 1")->fetchColumn();
    check($prepStage !== false && $secStage !== false, 'The preparatory and secondary stages exist');

    $suffix = (string) random_int(100000, 999999);
    $makeGrade = static function (string $nameEn, string $nameAr, int $order, int $stageId) use ($pdo): int {
        $stmt = $pdo->prepare('INSERT INTO grades (name_en, name_ar, sort_order, is_active, stage_id) VALUES (:e, :a, :o, 1, :s)');
        $stmt->execute(['e' => $nameEn, 'a' => $nameAr, 'o' => $order, 's' => $stageId]);

        return (int) $pdo->lastInsertId();
    };
    $makeClass = static function (int $gradeId, string $name, ?string $pathway) use ($pdo, $yearId): int {
        $stmt = $pdo->prepare(
            'INSERT INTO classes (grade_id, academic_year_id, name, pathway_ar, is_active) VALUES (:g, :y, :n, :p, 1)'
        );
        $stmt->execute(['g' => $gradeId, 'y' => $yearId, 'n' => $name, 'p' => $pathway]);

        return (int) $pdo->lastInsertId();
    };
    $makeStudent = static function (string $name) use ($pdo): int {
        $code = 'F' . random_int(10000000, 99999999);
        $stmt = $pdo->prepare(
            "INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
             VALUES (:c, :n, 'm', '2012-01-01', 'muslim', 'active')"
        );
        $stmt->execute(['c' => $code, 'n' => $name]);

        return (int) $pdo->lastInsertId();
    };
    $enroll = static function (int $studentId, int $gradeId, int $classId, string $track) use ($pdo, $yearId): void {
        $stmt = $pdo->prepare(
            'INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, academic_track, enrollment_date, status)
             VALUES (:s, :y, :g, :c, :t, :d, \'active\')'
        );
        $stmt->execute([
            's' => $studentId, 'y' => $yearId, 'g' => $gradeId, 'c' => $classId,
            't' => $track, 'd' => date('Y-m-d'),
        ]);
    };

    // Prepare the three classes.
    $prepGrade = $makeGrade('Framework Prep ' . $suffix, 'إعدادي ' . $suffix, 1, (int) $prepStage);
    $bacGrade = $makeGrade('Framework Bac ' . $suffix, 'بكالوريا ' . $suffix, 2, (int) $secStage);
    $genGrade = $makeGrade('Framework Gen ' . $suffix, 'عام ' . $suffix, 2, (int) $secStage);

    // The preparatory class deliberately carries a Baccalaureate pathway label,
    // so the test proves the stage wins over a misleading label.
    $prepClass = $makeClass($prepGrade, 'A', 'مسار الطب');
    $bacClass = $makeClass($bacGrade, 'A', 'مسار الطب');
    $genClass = $makeClass($genGrade, 'B', null);

    $prepStudent = $makeStudent('Framework Prep Learner ' . $suffix);
    $bacStudent = $makeStudent('Framework Bac Learner ' . $suffix);
    $genStudent = $makeStudent('Framework Gen Learner ' . $suffix);

    $enroll($prepStudent, $prepGrade, $prepClass, 'BACCALAUREATE');
    $enroll($bacStudent, $bacGrade, $bacClass, '');
    $enroll($genStudent, $genGrade, $genClass, '');
    check(true, 'Three framework classes and learners are created');

    check(AcademicRulesService::trackForEnrollment($prepStudent, $yearId, 1) === 'PREPARATORY',
        'A preparatory class resolves to the PREPARATORY framework');
    check(AcademicRulesService::frameworkForEnrollment($prepStudent, $yearId, 1) === 'PREPARATORY',
        'The preparatory learner\'s framework is PREPARATORY');
    check(AcademicRulesService::trackForEnrollment($bacStudent, $yearId, 2) === 'BACCALAUREATE',
        'A Baccalaureate pathway class resolves to BACCALAUREATE');
    check(AcademicRulesService::frameworkForEnrollment($bacStudent, $yearId, 2) === 'BACCALAUREATE',
        'The Baccalaureate learner\'s framework is BACCALAUREATE');
    check(AcademicRulesService::trackForEnrollment($genStudent, $yearId, 2) === 'GENERAL_SECONDARY',
        'A plain secondary class resolves to GENERAL_SECONDARY');
    check(AcademicRulesService::frameworkForEnrollment($genStudent, $yearId, 2) === 'GENERAL_SECONDARY',
        'The general learner\'s framework is GENERAL_SECONDARY');

    check(array_key_exists('PREPARATORY', AcademicRulesService::tracks()), 'The rules package names the preparatory framework');
    check(AcademicRulesService::frameworkName('PREPARATORY', 'en') === 'Preparatory Stage',
        'The preparatory framework has an English name');
    check(AcademicRulesService::frameworkName('PREPARATORY', 'ar') === 'المرحلة الإعدادية',
        'The preparatory framework has an Arabic name');
    check(AcademicRulesService::isBaccalaureateFramework('PREPARATORY') === false,
        'Preparatory is not the Baccalaureate framework');

    // Year work is a Baccalaureate rule and only a Baccalaureate rule.
    $bacRules = AcademicRulesService::yearWorkRules('BACCALAUREATE', 2, $yearLabel);
    check($bacRules['enabled'] === true, 'Year work applies to a Baccalaureate grade-11 class in this year');
    check(AcademicRulesService::yearWorkRules('PREPARATORY', 1, $yearLabel)['enabled'] === false,
        'Year work never applies to a preparatory class');
    check(AcademicRulesService::yearWorkRules('GENERAL_SECONDARY', 2, $yearLabel)['enabled'] === false,
        'Year work never applies to a general secondary class');
    check(AcademicRulesService::yearWorkRules('BACCALAUREATE', 3, $yearLabel)['enabled'] === false,
        'The committed grade-12 exclusion still applies');

    // Read models.
    $readiness = new BaccalaureateReadinessService();
    $prepDetail = $readiness->student($prepStudent, $yearId);
    check($prepDetail['track'] === 'PREPARATORY', 'The readiness detail names PREPARATORY for the preparatory learner');
    check($prepDetail['framework'] === 'PREPARATORY', 'The readiness detail carries the preparatory framework');
    check($prepDetail['is_baccalaureate'] === false, 'The preparatory learner is not marked Baccalaureate');
    check($prepDetail['year_work_enabled'] === false, 'The preparatory learner has no Baccalaureate year work');

    $bacDetail = $readiness->student($bacStudent, $yearId);
    check($bacDetail['track'] === 'BACCALAUREATE', 'The Baccalaureate learner keeps the Baccalaureate track');
    check($bacDetail['is_baccalaureate'] === true, 'The Baccalaureate learner is marked Baccalaureate');
    check($bacDetail['year_work_enabled'] === true, 'The Baccalaureate learner has year work');

    $classIds = array_map(static fn (array $row): int => (int) $row['id'], $readiness->classes($yearId));
    check(in_array($bacClass, $classIds, true), 'The Baccalaureate class is listed');
    check(!in_array($prepClass, $classIds, true), 'A preparatory class is never listed as Baccalaureate, even with a pathway label');
    check(!in_array($genClass, $classIds, true), 'A general-secondary class is not listed as Baccalaureate');

    // The framework is a property of the learner, not a copy in the UI.
    check(AcademicRulesService::frameworkForTrack('MED_LIFE') === 'GENERAL_SECONDARY',
        'An unknown track never becomes a Baccalaureate framework');
} catch (Throwable $e) {
    check(false, 'Framework separation ran to completion', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 64) . "\n");
fwrite(STDOUT, "Academic frameworks: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
