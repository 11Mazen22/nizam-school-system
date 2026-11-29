<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-PD.3 -- data quality monitoring detects a real defect, counts it
 * honestly and links to the screen that fixes it.
 *
 * The test snapshots the live audit, introduces three distinct defects inside
 * a transaction (a learner with no guardian and no contact details, a pair of
 * learners that share a name and date of birth, and a class enrolled beyond
 * its capacity), and proves each one moves exactly the counter that should
 * move. Everything is rolled back.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\DataQualityService;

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

/** @return array<string,int> */
function issueCounts(DataQualityService $service): array
{
    $counts = [];
    foreach ($service->audit() as $issue) {
        $counts[(string) $issue['title_key']] = (int) $issue['count'];
    }

    return $counts;
}

fwrite(STDOUT, "Data quality monitoring (REQ-PD.3)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

$service = new DataQualityService();
$baselineIssues = $service->audit();
$baseline = issueCounts($service);

$validSeverity = ['high', 'medium', 'low'];
$malformed = [];
foreach ($baselineIssues as $issue) {
    foreach (['category', 'severity', 'title_key', 'description', 'count', 'action_url', 'action_label_key'] as $field) {
        if (!array_key_exists($field, $issue) || $issue[$field] === '' || $issue[$field] === null) {
            $malformed[] = $issue['title_key'] . '.' . $field;
        }
    }
    if (!in_array($issue['severity'], $validSeverity, true)) {
        $malformed[] = $issue['title_key'] . '.severity';
    }
    if (!str_starts_with((string) $issue['action_url'], '/')) {
        $malformed[] = $issue['title_key'] . '.action_url';
    }
    if ((int) $issue['count'] <= 0) {
        $malformed[] = $issue['title_key'] . '.count';
    }
}
check($malformed === [], 'Every finding is complete and carries an actionable destination', implode(', ', $malformed));

$yearId = (int) $pdo->query('SELECT id FROM academic_years ORDER BY is_active DESC, id ASC LIMIT 1')->fetchColumn();
$gradeId = (int) $pdo->query('SELECT id FROM grades ORDER BY id ASC LIMIT 1')->fetchColumn();

$pdo->beginTransaction();
try {
    $insertStudent = $pdo->prepare(
        'INSERT INTO students (student_code, full_name, date_of_birth, phone, address, status)
         VALUES (:code, :name, :dob, NULL, NULL, :status)'
    );
    $stamp = bin2hex(random_bytes(3));

    // Defect 1+2: two learners with no guardian, no contact details, sharing a
    // name and date of birth.
    $ids = [];
    foreach (['A', 'B'] as $suffix) {
        $insertStudent->execute([
            'code' => 'QA-DQ-' . $stamp . '-' . $suffix,
            'name' => 'QA Duplicate Learner ' . $stamp,
            'dob' => '2010-05-05',
            'status' => 'active',
        ]);
        $ids[] = (int) $pdo->lastInsertId();
    }

    $afterPeople = issueCounts($service);
    check(
        ($afterPeople['quality.students_without_guardians'] ?? 0) === ($baseline['quality.students_without_guardians'] ?? 0) + 2,
        'Two learners without a guardian are counted as two',
        (string) ($afterPeople['quality.students_without_guardians'] ?? 0)
    );
    check(
        ($afterPeople['quality.students_missing_contact'] ?? 0) === ($baseline['quality.students_missing_contact'] ?? 0) + 2,
        'Two learners without contact details are counted as two',
        (string) ($afterPeople['quality.students_missing_contact'] ?? 0)
    );
    check(
        ($afterPeople['quality.duplicate_people'] ?? 0) === ($baseline['quality.duplicate_people'] ?? 0) + 1,
        'A shared name and date of birth raises one duplicate group',
        (string) ($afterPeople['quality.duplicate_people'] ?? 0)
    );

    // The count and the sentence must always agree -- no fabricated figure.
    $agree = true;
    foreach ($service->audit() as $issue) {
        if ($issue['title_key'] === 'quality.duplicate_people') {
            $agree = $agree && str_contains((string) $issue['description'], (string) (int) $issue['count']);
        }
    }
    check($agree, 'The duplicate sentence quotes the measured number');

    // Defect 3: a class enrolled beyond its capacity.
    $pdo->prepare(
        'INSERT INTO classes (grade_id, academic_year_id, name, capacity, is_active)
         VALUES (:grade, :year, :name, 1, 1)'
    )->execute(['grade' => $gradeId, 'year' => $yearId, 'name' => 'QA-CAP-' . $stamp]);
    $classId = (int) $pdo->lastInsertId();

    $insertEnrollment = $pdo->prepare(
        "INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
         VALUES (:student, :year, :grade, :class, :date, 'active')"
    );
    foreach ($ids as $studentId) {
        $insertEnrollment->execute([
            'student' => $studentId,
            'year' => $yearId,
            'grade' => $gradeId,
            'class' => $classId,
            'date' => '2026-09-01',
        ]);
    }

    $afterCapacity = issueCounts($service);
    check(
        ($afterCapacity['quality.classes_over_capacity'] ?? 0) === ($baseline['quality.classes_over_capacity'] ?? 0) + 1,
        'A class with two learners in one seat is reported over capacity',
        (string) ($afterCapacity['quality.classes_over_capacity'] ?? 0)
    );
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

$restored = issueCounts($service);
check($restored === $baseline, 'Rolling back restores the exact pre-test counts');

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Data quality audit: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
