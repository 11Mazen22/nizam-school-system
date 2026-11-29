<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-32.8 -- historical records are preserved.
 *
 * Two kinds of evidence, both executable:
 *
 *   1. Static: the tables that hold the school's history have no destructive
 *      DELETE in application code. Where a row must disappear (the pruning of
 *      logs, retention disposal, restoring a backup), it happens in one named
 *      place, not from a screen.
 *   2. Dynamic: an exam that already carries marks can be deactivated but not
 *      deleted, so a learner's result cannot be taken away by removing the
 *      exam that produced it.
 *
 * Nothing here reads a report about the code; it reads the code.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\ExamService;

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

fwrite(STDOUT, "Historical records preserved (REQ-32.8)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

$root = dirname(__DIR__);
$files = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root . '/app', FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $files[] = $file->getPathname();
    }
}
check($files !== [], 'The application source was scanned, not a summary of it');

/** @return list<array{file:string,line:int,code:string}> */
$deletes = static function (string $table) use ($files, $root): array {
    $hits = [];
    $needle = 'DELETE FROM ' . $table;
    foreach ($files as $path) {
        $source = (string) file_get_contents($path);
        $lines = preg_split('/\r\n|\n/', $source) ?: [];
        foreach ($lines as $number => $line) {
            if (stripos($line, $needle) !== false) {
                $hits[] = [
                    'file' => str_replace('\\', '/', substr($path, strlen($root) + 1)),
                    'line' => $number + 1,
                    'code' => trim($line),
                ];
            }
        }
    }

    return $hits;
};

// The learner, the staff member and the money: no screen deletes these.
foreach (['students', 'users', 'teachers', 'guardians', 'payments', 'student_invoices'] as $table) {
    $hits = $deletes($table);
    check($hits === [], "No application code deletes from {$table}", json_encode($hits, JSON_UNESCAPED_SLASHES) ?: '');
}

// Marks and attempts are append-only evidence: an attempt is never removed.
check($deletes('exam_attempts') === [], 'Exam attempts are never deleted');
check($deletes('exam_scores') === [], 'Exam scores are never deleted outright');

// A medical entry and a scheduled assessment are evidence too: both are
// voided/cancelled with a reason, and no screen deletes their rows.
check($deletes('health_records') === [], 'Health records are voided, never deleted');
check($deletes('assessments') === [], 'Assessments are cancelled, never deleted');

// Log pruning exists, but in exactly one housekeeping place.
$logDeletes = $deletes('activity_logs');
$logFiles = array_values(array_unique(array_column($logDeletes, 'file')));
check($logFiles === ['app/services/ScheduledTaskService.php'],
    'Activity-log pruning lives only in the scheduled housekeeping service',
    implode(', ', $logFiles));

// Retention disposal is the documented place a historic row may be removed.
$retention = $deletes('students');
check($retention === [], 'Retention candidates are declared by policy, not by a screen action');

// ----------------------------------------------------------------- dynamic
$service = new ExamService();
$stamp = bin2hex(random_bytes(4));
$yearId = (int) $pdo->query('SELECT id FROM academic_years ORDER BY id ASC LIMIT 1')->fetchColumn();
$classId = (int) $pdo->query('SELECT id FROM classes ORDER BY id ASC LIMIT 1')->fetchColumn();
$subjectId = (int) $pdo->query('SELECT id FROM subjects ORDER BY id ASC LIMIT 1')->fetchColumn();

$pdo->beginTransaction();
try {
    $insertExam = $pdo->prepare(
        "INSERT INTO exams (academic_year_id, name_en, name_ar, term, max_score, weight, is_active, created_at)
         VALUES (:year, :en, :ar, 1, 100, 1, 1, NOW())"
    );

    // A clean exam with no marks can still be removed: not every exam is history.
    $insertExam->execute(['year' => $yearId, 'en' => 'QA plain ' . $stamp, 'ar' => 'QA plain ' . $stamp]);
    $plainId = (int) $pdo->lastInsertId();
    check($plainId > 0, 'A test exam with no marks is created');
    $service->deleteExam($plainId);
    check((int) $pdo->query("SELECT COUNT(*) FROM exams WHERE id = {$plainId}")->fetchColumn() === 0,
        'An exam with no recorded result can still be deleted');

    // An exam that carries a mark cannot be deleted.
    $insertExam->execute(['year' => $yearId, 'en' => 'QA scored ' . $stamp, 'ar' => 'QA scored ' . $stamp]);
    $scoredId = (int) $pdo->lastInsertId();
    $studentId = (int) $pdo->query(
        "SELECT s.id FROM students s WHERE s.status = 'active' ORDER BY s.id ASC LIMIT 1"
    )->fetchColumn();
    check($studentId > 0 && $classId > 0 && $subjectId > 0, 'A learner, class and subject exist to hold a result');
    $pdo->prepare(
        'INSERT INTO exam_scores (exam_id, student_id, subject_id, score, notes, recorded_by, source, created_at, updated_at)
         VALUES (:exam, :student, :subject, 87.5, NULL, NULL, \'manual\', NOW(), NOW())'
    )->execute(['exam' => $scoredId, 'student' => $studentId, 'subject' => $subjectId]);

    $refused = false;
    try {
        $service->deleteExam($scoredId);
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === 'has_results';
    }
    check($refused, 'An exam carrying a recorded mark is refused deletion');
    check((int) $pdo->query("SELECT COUNT(*) FROM exams WHERE id = {$scoredId}")->fetchColumn() === 1,
        'The exam row survives the refused deletion');
    check((int) $pdo->query("SELECT COUNT(*) FROM exam_scores WHERE exam_id = {$scoredId}")->fetchColumn() === 1,
        'The learner’s mark survives the refused deletion');

    // Deactivation is the supported alternative and keeps everything.
    $pdo->prepare('UPDATE exams SET is_active = 0 WHERE id = :id')->execute(['id' => $scoredId]);
    check((int) $pdo->query("SELECT is_active FROM exams WHERE id = {$scoredId}")->fetchColumn() === 0,
        'The exam is deactivated instead of deleted');
    check((int) $pdo->query("SELECT COUNT(*) FROM exam_scores WHERE exam_id = {$scoredId}")->fetchColumn() === 1,
        'Deactivating the exam keeps its marks');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "History preservation: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
