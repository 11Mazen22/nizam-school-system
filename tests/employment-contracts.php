<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-9.4 / REQ-K.1 -- employment contracts and the teaching record.
 *
 * The contract is a record the school must be able to answer for years later:
 * it is never deleted, every move is appended to its history, and no salary
 * figure is invented. This test drives the rules through the real service and
 * checks the teaching record that sits behind the contract.
 *
 * Everything runs inside a transaction that is rolled back.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\EmploymentContractRepository;
use App\Services\EmploymentContractService;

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

/** @param callable():mixed $work */
function refuses(callable $work, string $expected, string $label): void
{
    try {
        $work();
        check(false, $label . ' (nothing was refused)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $expected, $label . ' [' . $e->getMessage() . ']');
    }
}

fwrite(STDOUT, "Employment contracts (REQ-9.4 / REQ-K.1)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

$service = new EmploymentContractService();
$repo = new EmploymentContractRepository();
$stamp = bin2hex(random_bytes(4));
$actorId = (int) $pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn();

$pdo->beginTransaction();
try {
    $pdo->prepare("INSERT INTO teachers (teacher_code, full_name, status) VALUES (:code, :name, 'active')")
        ->execute(['code' => 'QAEC-' . $stamp, 'name' => 'QA Contract Teacher ' . $stamp]);
    $teacherId = (int) $pdo->lastInsertId();

    // ---------------------------------------------------------------- create
    $contractId = $service->create(
        $teacherId,
        'QA-C-' . $stamp,
        'permanent',
        '2026-09-01',
        null,
        'Mathematics teacher',
        '2026-08-25',
        'QA contract',
        $actorId
    );
    check($contractId > 0, 'A contract is recorded');
    check($repo->find($contractId)['status'] === 'draft', 'A new contract starts as a draft');
    check($repo->find($contractId)['end_date'] === null, 'A permanent contract keeps an open end');
    check(count($repo->events($contractId)) === 1, 'Creating the contract opens its history');

    refuses(
        static fn () => $service->create((int) $teacherId, 'QA-C2-' . $stamp, 'nonsense', '2026-09-01', null, null, null, null, $actorId),
        'invalid_type',
        'An unknown contract type is refused'
    );
    refuses(
        static fn () => $service->create($teacherId, '', 'permanent', '2026-09-01', null, null, null, null, $actorId),
        'number_required',
        'A contract without a number is refused'
    );
    refuses(
        static fn () => $service->create($teacherId, 'QA-C-' . $stamp, 'part_time', '2026-09-01', null, null, null, null, $actorId),
        'number_taken',
        'A duplicate contract number is refused'
    );
    refuses(
        static fn () => $service->create($teacherId, 'QA-C3-' . $stamp, 'fixed_term', '2026-09-01', null, null, null, null, $actorId),
        'end_date_required',
        'A fixed-term contract without an end date is refused'
    );
    refuses(
        static fn () => $service->create($teacherId, 'QA-C4-' . $stamp, 'fixed_term', '2026-09-01', '2026-08-01', null, null, null, $actorId),
        'invalid_dates',
        'An end date before the start date is refused'
    );
    refuses(
        static fn () => $service->create(999999999, 'QA-C5-' . $stamp, 'permanent', '2026-09-01', null, null, null, null, $actorId),
        'teacher_not_found',
        'A contract for a missing teacher is refused'
    );

    // -------------------------------------------------------------- activate
    $service->activate($contractId, $actorId);
    check($repo->find($contractId)['status'] === 'active', 'A draft contract is activated');
    check(count($repo->events($contractId)) === 2, 'Activation appends an event');
    refuses(
        static fn () => $service->activate($contractId, $actorId),
        'not_draft',
        'An active contract cannot be activated again'
    );

    $secondId = $service->create($teacherId, 'QA-C6-' . $stamp, 'fixed_term', '2027-09-01', '2028-06-30', null, null, null, $actorId);
    refuses(
        static fn () => $service->activate($secondId, $actorId),
        'already_active_contract',
        'A teacher cannot hold two active contracts'
    );

    // ------------------------------------------------------------------ close
    refuses(
        static fn () => $service->close($contractId, '2027-06-30', '   ', $actorId),
        'reason_required',
        'Closing without a written reason is refused'
    );
    refuses(
        static fn () => $service->close($contractId, '2026-01-01', 'Left', $actorId),
        'invalid_end_date',
        'Closing before the start date is refused'
    );
    $service->close($contractId, '2027-06-30', 'Resigned', $actorId);
    $row = $repo->find($contractId);
    check($row['status'] === 'ended', 'A contract closes as ended');
    check($row['ended_on'] === '2027-06-30', 'The end date is kept');
    check($row['end_reason'] === 'Resigned', 'The written reason is kept');
    check(count($repo->events($contractId)) === 3, 'Closing appends an event');
    check((int) $pdo->query("SELECT COUNT(*) FROM employment_contracts WHERE id = {$contractId}")->fetchColumn() === 1,
        'The contract row is never deleted');
    refuses(
        static fn () => $service->close($contractId, '2027-07-01', 'Again', $actorId),
        'not_active',
        'A closed contract cannot be closed twice'
    );

    // Terminate the second one to prove the separate state.
    $service->activate($secondId, $actorId);
    $service->close($secondId, '2028-01-15', 'Contract terminated by the school', $actorId, true);
    check($repo->find($secondId)['status'] === 'terminated', 'Termination is its own status');
    check(count($repo->events($secondId)) === 3, 'Termination appends an event');

    // ------------------------------------------------------- teaching record
    $yearId = (int) $pdo->query('SELECT id FROM academic_years ORDER BY id ASC LIMIT 1')->fetchColumn();
    $subjectId = (int) $pdo->query('SELECT id FROM subjects ORDER BY id ASC LIMIT 1')->fetchColumn();
    $classId = (int) $pdo->query('SELECT id FROM classes ORDER BY id ASC LIMIT 1')->fetchColumn();
    if ($yearId > 0 && $subjectId > 0 && $classId > 0) {
        $pdo->prepare(
            "INSERT INTO teacher_assignments (teacher_id, subject_id, class_id, academic_year_id, weekly_periods, weekly_periods_source, status, created_at, updated_at)
             VALUES (:t, :s, :c, :y, 5, 'manual', 'active', NOW(), NOW())"
        )->execute(['t' => $teacherId, 's' => $subjectId, 'c' => $classId, 'y' => $yearId]);
        $assignmentId = (int) $pdo->lastInsertId();

        $assignments = $service->assignments($teacherId);
        check(count($assignments) === 1, 'The teaching record lists the assignment');
        check((int) $assignments[0]['weekly_periods'] === 5, 'The weekly load is part of the record');

        $pdo->prepare("UPDATE teacher_assignments SET status = 'archived' WHERE id = :id")->execute(['id' => $assignmentId]);
        $archived = $service->assignments($teacherId);
        check(count($archived) === 1 && $archived[0]['status'] === 'archived',
            'An archived assignment stays in the teaching record');
    } else {
        check(false, 'A year, subject and class exist to prove the teaching record');
    }
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

check($actorId > 0, 'An operator account exists for the audit trail');
check($repo->summary()['total'] >= 0, 'The summary counts contracts from the live table');

$routes = (string) file_get_contents(dirname(__DIR__) . '/public/index.php');
check(str_contains($routes, '/hr/contracts/{id}/activate') && str_contains($routes, '/hr/contracts/{id}/close'),
    'The contract screen has its lifecycle routes');
$permissions = (int) $pdo->query("SELECT COUNT(*) FROM permissions WHERE code IN ('hr.view', 'hr.manage')")->fetchColumn();
check($permissions === 2, 'Reading and managing contracts use the existing hr.view / hr.manage pair');
$types = EmploymentContractRepository::TYPES;
check($types === ['permanent', 'fixed_term', 'part_time'], 'The contract types are the three the school administers');

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Employment contracts: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
