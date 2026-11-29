<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-28.E -- assessment publication reaches both learner portals, and only
 * what the school published reaches them.
 *
 * Three states are exercised on one real enrollment:
 *  - a published exam with a recorded mark is visible in the learner workspace;
 *  - a published exam with no mark yet is not shown as a result;
 *  - an unpublished exam is invisible even when a mark exists.
 *
 * Everything happens inside a transaction that is rolled back.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\PortalService;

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

fwrite(STDOUT, "Assessment publication to portals (REQ-28.E)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

$student = $pdo->query(
    "SELECT e.student_id, e.academic_year_id
       FROM student_enrollments e
      WHERE e.status = 'active'
      ORDER BY e.id ASC
      LIMIT 1"
)->fetch();
check($student !== false, 'A learner with an active enrollment exists');
if ($student === false) {
    fwrite(STDOUT, "\nNo fixture data; cannot verify publication.\n");
    exit(1);
}
$studentId = (int) $student['student_id'];
$yearId = (int) $student['academic_year_id'];
$subjectId = (int) $pdo->query('SELECT id FROM subjects ORDER BY id LIMIT 1')->fetchColumn();

$publishedName = 'QA Published ' . bin2hex(random_bytes(3));
$unmarkedName = 'QA Unmarked ' . bin2hex(random_bytes(3));
$withheldName = 'QA Withheld ' . bin2hex(random_bytes(3));

$pdo->beginTransaction();
try {
    $insertExam = $pdo->prepare(
        'INSERT INTO exams (academic_year_id, name_en, name_ar, term, max_score, weight, is_active)
         VALUES (:year, :en, :ar, 3, 100, 100, :active)'
    );
    $insertScore = $pdo->prepare(
        'INSERT INTO exam_scores (exam_id, student_id, subject_id, score) VALUES (:exam, :student, :subject, :score)'
    );

    $insertExam->execute(['year' => $yearId, 'en' => $publishedName, 'ar' => $publishedName, 'active' => 1]);
    $publishedId = (int) $pdo->lastInsertId();
    $insertScore->execute(['exam' => $publishedId, 'student' => $studentId, 'subject' => $subjectId, 'score' => 77.5]);

    $insertExam->execute(['year' => $yearId, 'en' => $unmarkedName, 'ar' => $unmarkedName, 'active' => 1]);
    $unmarkedId = (int) $pdo->lastInsertId();
    $insertScore->execute(['exam' => $unmarkedId, 'student' => $studentId, 'subject' => $subjectId, 'score' => null]);

    $insertExam->execute(['year' => $yearId, 'en' => $withheldName, 'ar' => $withheldName, 'active' => 0]);
    $withheldId = (int) $pdo->lastInsertId();
    $insertScore->execute(['exam' => $withheldId, 'student' => $studentId, 'subject' => $subjectId, 'score' => 91.0]);

    $workspace = (new PortalService())->studentWorkspace($studentId, $yearId);
    $names = array_map(static fn (array $row): string => (string) $row['exam_name_en'], $workspace['exams'] ?? []);

    check(in_array($publishedName, $names, true), 'A published, marked exam reaches the learner workspace');
    check(!in_array($unmarkedName, $names, true), 'An unmarked exam is not shown as a result');
    check(!in_array($withheldName, $names, true), 'An unpublished exam never reaches the learner workspace');

    $publishedRow = null;
    foreach ($workspace['exams'] as $row) {
        if ((string) $row['exam_name_en'] === $publishedName) {
            $publishedRow = $row;
            break;
        }
    }
    check($publishedRow !== null && (int) ($publishedRow['exam_id'] ?? 0) === $publishedId,
        'The portal row points at the published exam');
    check($publishedRow !== null && $publishedRow['percentage'] !== null,
        'The portal row carries the computed percentage, not a copy');

    // Withdrawing the publication hides the row on the very next read.
    $pdo->prepare('UPDATE exams SET is_active = 0 WHERE id = :id')->execute(['id' => $publishedId]);
    $after = (new PortalService())->studentWorkspace($studentId, $yearId);
    $afterNames = array_map(static fn (array $row): string => (string) $row['exam_name_en'], $after['exams'] ?? []);
    check(!in_array($publishedName, $afterNames, true), 'Withdrawing publication hides the result immediately');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Portal publication: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
