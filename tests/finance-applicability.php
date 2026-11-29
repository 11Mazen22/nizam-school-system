<?php

declare(strict_types=1);

/**
 * Fee applicability: which structure reaches which child, and a billing run
 * that is safe to repeat.
 *
 * The two promises: a narrower structure wins over a broader one (never both),
 * and running billing twice does not bill a family twice.
 *
 * Runs inside one transaction that is always rolled back.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\FinanceRepository;
use App\Services\DbTransaction;
use App\Services\FeeApplicabilityService;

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
    fwrite(STDOUT, "Fee applicability tests\n" . str_repeat('=', 60) . "\n");

    $year = $db->query('SELECT * FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetch();
    if ($year === false) {
        $year = $db->query('SELECT * FROM academic_years ORDER BY id LIMIT 1')->fetch();
    }
    if ($year === false) {
        throw new RuntimeException('No academic year available.');
    }
    $yearId = (int) $year['id'];

    // Own fixtures inside their own grade: a grade-wide fee filed against a real
    // grade would reach every child in it, and the test must not touch them.
    $db->exec("DELETE FROM classes WHERE name IN ('QA-FEE-A', 'QA-FEE-B', 'QA-FEE-C')");
    $db->exec("DELETE FROM grades WHERE name_en IN ('QA-FEE-G1', 'QA-FEE-G2')");
    $db->exec("INSERT INTO grades (name_en, name_ar, sort_order, is_active) VALUES ('QA-FEE-G1', 'صف اختبار ١', 900, 1)");
    $gradeId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO grades (name_en, name_ar, sort_order, is_active) VALUES ('QA-FEE-G2', 'صف اختبار ٢', 901, 1)");
    $otherGradeId = (int) $db->lastInsertId();

    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$gradeId}, {$yearId}, 'QA-FEE-A', 1)");
    $classA = (int) $db->lastInsertId();
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$gradeId}, {$yearId}, 'QA-FEE-B', 1)");
    $classB = (int) $db->lastInsertId();
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$otherGradeId}, {$yearId}, 'QA-FEE-C', 1)");
    $classC = (int) $db->lastInsertId();

    $db->exec("DELETE FROM students WHERE student_code LIKE 'QA-FEE-%'");
    $studentIds = [];
    // Students 1-3 live in the graded fixtures; student 4 sits in another grade
    // and exists only to prove a cross-grade narrowing is refused.
    foreach ([1, 2, 3, 4] as $i) {
        $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
                   VALUES ('QA-FEE-{$i}', 'QA Fee Student {$i}', 'm', '2012-01-01', 'muslim', 'active')");
        $studentIds[$i] = (int) $db->lastInsertId();
        $class = match ($i) { 3 => $classB, 4 => $classC, default => $classA };
        $grade = $i === 4 ? $otherGradeId : $gradeId;
        $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
                   VALUES ({$studentIds[$i]}, {$yearId}, {$grade}, {$class}, '2026-09-01', 'active')");
    }

    // A category to hang the fees on, created for this test only.
    $db->exec("DELETE FROM fee_categories WHERE code = 'QA-FEE-CAT'");
    $db->exec("INSERT INTO fee_categories (code, name_en, name_ar) VALUES ('QA-FEE-CAT', 'QA Fee', 'رسم اختبار')");
    $categoryId = (int) $db->lastInsertId();

    $db->exec("DELETE FROM fee_structures WHERE name_en LIKE 'QA Fee%'");

    $service = new FeeApplicabilityService(new FinanceRepository());

    // ------------------------------------------------ grade-wide baseline
    $gradeFee = $service->saveStructure($yearId, [
        'grade_id' => $gradeId,
        'class_id' => '',
        'student_id' => '',
        'fee_category_id' => $categoryId,
        'name_en' => 'QA Fee Grade',
        'name_ar' => 'رسم الصف',
        'amount' => '100',
    ], 1);
    check($gradeFee > 0, 'A grade-wide fee can be saved');
    check(scalar("SELECT class_id FROM fee_structures WHERE id = {$gradeFee}") === null, 'A grade-wide fee narrows to no class');
    check(scalar("SELECT student_id FROM fee_structures WHERE id = {$gradeFee}") === null, 'A grade-wide fee narrows to no student');

    $applicable = $service->applicable($studentIds[1], $yearId);
    check(count($applicable) === 1, 'One applicable fee is found for a student');
    check((int) $applicable[0]['id'] === $gradeFee, 'The grade-wide fee applies to the student');

    // ------------------------------------------------- class overrides grade
    $classFee = $service->saveStructure($yearId, [
        'grade_id' => $gradeId,
        'class_id' => (string) $classA,
        'student_id' => '',
        'fee_category_id' => $categoryId,
        'name_en' => 'QA Fee Class',
        'name_ar' => 'رسم الشعبة',
        'amount' => '150',
    ], 1);
    check($classFee > 0, 'A class fee can be saved');

    $applicable = $service->applicable($studentIds[1], $yearId);
    check(count($applicable) === 1, 'A student gets one fee per category, not both');
    check((int) $applicable[0]['id'] === $classFee, 'The class fee wins over the grade fee');
    check((float) $applicable[0]['amount'] === 150.0, 'The winning fee is the class amount');

    $applicable = $service->applicable($studentIds[3], $yearId);
    check((int) $applicable[0]['id'] === $gradeFee, 'A student in another class still gets the grade fee');

    // ------------------------------------------------ student overrides both
    $studentFee = $service->saveStructure($yearId, [
        'grade_id' => $gradeId,
        'class_id' => (string) $classA,
        'student_id' => (string) $studentIds[2],
        'fee_category_id' => $categoryId,
        'name_en' => 'QA Fee Student',
        'name_ar' => 'رسم الطالب',
        'amount' => '75',
    ], 1);
    check($studentFee > 0, 'A student fee can be saved');

    $applicable = $service->applicable($studentIds[2], $yearId);
    check(count($applicable) === 1, 'A student fee still yields one fee per category');
    check((int) $applicable[0]['id'] === $studentFee, 'The student fee wins over class and grade');
    check((float) $applicable[0]['amount'] === 75.0, 'The student amount is the one charged');

    $applicable = $service->applicable($studentIds[1], $yearId);
    check((int) $applicable[0]['id'] === $classFee, 'A classmate without their own fee still gets the class fee');

    // ------------------------------------------------------- scope validation
    expectCode(fn () => $service->saveStructure($yearId, [
        'grade_id' => $gradeId + 99999,
        'class_id' => (string) $classA,
        'fee_category_id' => $categoryId,
        'name_en' => 'QA Mismatch', 'name_ar' => 'تعارض', 'amount' => '10',
    ], 1), FeeApplicabilityService::ERR_SCOPE, 'A class that is not in the chosen grade is refused');

    expectCode(fn () => $service->saveStructure($yearId, [
        'grade_id' => $gradeId,
        'student_id' => (string) $studentIds[4],
        'fee_category_id' => $categoryId,
        'name_en' => 'QA Wrong Grade', 'name_ar' => 'صف خاطئ', 'amount' => '10',
    ], 1), FeeApplicabilityService::ERR_SCOPE, 'A student with no enrollment in that grade is refused');

    expectCode(fn () => $service->saveStructure($yearId, [
        'grade_id' => $gradeId,
        'class_id' => (string) $classA,
        'student_id' => (string) $studentIds[3],
        'fee_category_id' => $categoryId,
        'name_en' => 'QA Wrong Class', 'name_ar' => 'شعبة خاطئة', 'amount' => '10',
    ], 1), FeeApplicabilityService::ERR_SCOPE, 'A student named under a class they are not in is refused');

    expectCode(fn () => $service->saveStructure($yearId, [
        'grade_id' => $gradeId,
        'fee_category_id' => $categoryId,
        'name_en' => 'QA Zero', 'name_ar' => 'صفر', 'amount' => '0',
    ], 1), FeeApplicabilityService::ERR_AMOUNT, 'A zero amount is refused');

    expectCode(fn () => $service->saveStructure($yearId, [
        'grade_id' => $gradeId,
        'fee_category_id' => 0,
        'name_en' => 'QA No Cat', 'name_ar' => 'بدون بند', 'amount' => '10',
    ], 1), FeeApplicabilityService::ERR_CATEGORY, 'A missing category is refused');

    expectCode(fn () => $service->saveStructure($yearId, [
        'grade_id' => $gradeId,
        'fee_category_id' => $categoryId,
        'name_en' => 'QA Unnamed', 'name_ar' => '', 'amount' => '10',
    ], 1), FeeApplicabilityService::ERR_STRUCTURE, 'A fee without an Arabic name is refused');

    // ------------------------------------------------------------ reach report
    $reach = $service->reach($yearId);
    $byId = [];
    foreach ($reach as $row) {
        $byId[(int) $row['id']] = $row;
    }
    check(isset($byId[$gradeFee], $byId[$classFee], $byId[$studentFee]), 'Every structure appears in the reach report');
    // Grade fee: student 3 only (student 1 has a class fee, student 2 a student fee).
    check((int) $byId[$gradeFee]['reach'] === 1, 'The reach report counts only students the fee actually reaches');
    check((int) $byId[$classFee]['reach'] === 1, 'The class fee reaches only the classmate without a personal fee');
    check((int) $byId[$studentFee]['reach'] === 1, 'The student fee reaches exactly one student');
    check((string) $byId[$classFee]['scope'] === 'class', 'The reach report labels a class fee');
    check((string) $byId[$studentFee]['scope'] === 'student', 'The reach report labels a student fee');
    check((string) $byId[$gradeFee]['scope'] === 'grade', 'The reach report labels a grade fee');

    // ----------------------------------------------------------- billing run
    $db->exec("DELETE FROM student_invoices WHERE fee_structure_id IN ({$gradeFee}, {$classFee}, {$studentFee})");

    $dry = $service->run($yearId, true, 1);
    check($dry['created'] === 3, 'The preview counts one invoice per student-fee pair');
    check(
        $dry['students'] === (int) scalar("SELECT COUNT(DISTINCT e.student_id) FROM student_enrollments e JOIN students s ON s.id = e.student_id WHERE e.academic_year_id = {$yearId} AND e.status = 'active' AND s.status = 'active'"),
        'The preview counts the active students of the year'
    );
    check((int) scalar("SELECT COUNT(*) FROM student_invoices WHERE fee_structure_id IS NOT NULL") === 0, 'A preview creates no invoice');

    $real = $service->run($yearId, false, 1);
    check($real['created'] === 3, 'Running the billing creates the previewed invoices');
    check((int) scalar("SELECT COUNT(*) FROM student_invoices WHERE fee_structure_id IN ({$gradeFee}, {$classFee}, {$studentFee})") === 3, 'Exactly three invoices exist for the fixtures');
    check((float) scalar("SELECT total_amount FROM student_invoices WHERE fee_structure_id = {$classFee}") === 150.0, 'The invoice carries the winning amount');
    check((int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'finance.billing_run'") === 1, 'The run is audited once');

    // The second run is the important one.
    $again = $service->run($yearId, false, 1);
    check($again['created'] === 0, 'A second run creates nothing');
    check($again['skipped'] >= 3, 'A second run reports the work it skipped');
    check((int) scalar("SELECT COUNT(*) FROM student_invoices WHERE fee_structure_id IN ({$gradeFee}, {$classFee}, {$studentFee})") === 3, 'A second run does not double the invoices');
    check((int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'finance.billing_run'") === 1, 'An empty run is not audited as a billing event');

    // A corrected (cancelled) invoice is billed again; a live one is not.
    $db->exec("UPDATE student_invoices SET status = 'cancelled' WHERE fee_structure_id = {$studentFee}");
    $rerun = $service->run($yearId, false, 1);
    check((int) scalar("SELECT COUNT(*) FROM student_invoices WHERE fee_structure_id = {$studentFee} AND status <> 'cancelled'") === 1, 'A cancelled invoice is replaced on the next run');
    check($rerun['created'] === 1, 'Only the cancelled fee is billed again');

    // ------------------------------------------------- structure deletion is safe
    $db->exec("DELETE FROM fee_structures WHERE id = {$studentFee}");
    check((int) scalar("SELECT COUNT(*) FROM student_invoices WHERE student_id = {$studentIds[2]} AND status <> 'cancelled'") === 1, 'Deleting a structure does not delete the invoice it produced');
    check(scalar("SELECT fee_structure_id FROM student_invoices WHERE student_id = {$studentIds[2]} AND status <> 'cancelled'") === null, 'The surviving invoice simply forgets the deleted structure');

    // ------------------------------------------------- the bulk path agrees
    // The billing page resolves every student at once; a single lookup must
    // give the same answer, or the preview and the invoice would disagree.
    $bulk = $service->applicableForYear($yearId);
    $agree = true;
    foreach ($studentIds as $sid) {
        $single = array_map(static fn (array $r): int => (int) $r['id'], $service->applicable($sid, $yearId));
        $many = array_map(static fn (array $r): int => (int) $r['id'], $bulk[$sid] ?? []);
        if ($single !== $many) {
            $agree = false;
        }
    }
    check($agree, 'Resolving every student at once agrees with resolving one at a time');

    // ------------------------------------------------ a failed unit of work
    // Billing runs, and several other services, group their writes through
    // DbTransaction. Inside a caller's transaction that must behave as a
    // savepoint: a failure undoes only the failed unit, and the caller's own
    // transaction stays usable.
    $db->exec("INSERT INTO fee_categories (code, name_en, name_ar) VALUES ('QA-SP-OUTER', 'Outer', 'خارجي')");
    $threw = false;
    try {
        DbTransaction::run(function () use ($db): void {
            $db->exec("INSERT INTO fee_categories (code, name_en, name_ar) VALUES ('QA-SP-INNER', 'Inner', 'داخلي')");
            throw new RuntimeException('QA simulated failure');
        });
    } catch (RuntimeException $e) {
        $threw = true;
    }
    check($threw, 'A failure inside a transaction is raised to the caller');
    check((int) scalar("SELECT COUNT(*) FROM fee_categories WHERE code = 'QA-SP-OUTER'") === 1, "A failed unit leaves the caller's earlier work alone");
    check((int) scalar("SELECT COUNT(*) FROM fee_categories WHERE code = 'QA-SP-INNER'") === 0, 'A failed unit undoes its own writes');
    check($db->inTransaction(), "The caller's transaction survives a failed unit");

    // It still works normally after a failure.
    DbTransaction::run(function () use ($db): void {
        $db->exec("INSERT INTO fee_categories (code, name_en, name_ar) VALUES ('QA-SP-AFTER', 'After', 'بعد')");
    });
    check((int) scalar("SELECT COUNT(*) FROM fee_categories WHERE code = 'QA-SP-AFTER'") === 1, 'A later unit of work still commits');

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
fwrite(STDOUT, "PASS: the narrowest fee wins, the reach is honest, and billing twice bills once\n");
exit(0);
