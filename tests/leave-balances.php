<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-K.2 -- staff leave with balances and a recorded decision.
 *
 * Real database, rolled-back transaction:
 *  - the school sets the entitlement; the service invents none;
 *  - a request snapshots its inclusive calendar days;
 *  - overlapping requests are refused;
 *  - approval is refused beyond the remaining balance, and refused days are
 *    not consumed;
 *  - an approved leave draws the balance down exactly once;
 *  - rejection consumes nothing;
 *  - a decision can be taken once; a second decision is refused;
 *  - `unpaid` draws no entitlement.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Middleware\AcademicYearContext;
use App\Repositories\HrRepository;
use App\Services\LeaveService;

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
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . ")\n");
}

function expected(string $code, callable $fn, string $label): void
{
    try {
        $fn();
        check(false, $label, 'no exception');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $code, $label, $e->getMessage());
    }
}

fwrite(STDOUT, "Staff leave balances (REQ-K.2)\n");
fwrite(STDOUT, str_repeat('=', 60) . "\n");

$pdo->beginTransaction();
try {
    $year = $pdo->query('SELECT id, is_closed FROM academic_years WHERE is_active = 1 LIMIT 1')->fetch();
    check($year !== false, 'An active academic year exists');
    AcademicYearContext::set(['id' => (int) $year['id'], 'is_closed' => (bool) $year['is_closed']]);
    $yearId = (int) $year['id'];

    $teacherId = (int) $pdo->query("SELECT id FROM teachers WHERE status = 'active' ORDER BY id LIMIT 1")->fetchColumn();
    if ($teacherId <= 0) {
        $pdo->exec("INSERT INTO teachers (teacher_code, full_name, status) VALUES ('LEAVE-BAL', 'Leave Balance Teacher', 'active')");
        $teacherId = (int) $pdo->lastInsertId();
    }
    check($teacherId > 0, 'An active teacher exists');

    $actorId = $pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
    $actorId = $actorId === false ? null : (int) $actorId;

    $service = new LeaveService(new HrRepository());

    // No invention: an unset entitlement is zero, so nothing can be approved.
    $zero = $service->balance($teacherId, $yearId, 'annual');
    check($zero['entitled'] === 0.0 && $zero['remaining'] === 0.0, 'An unset entitlement is zero, not a guessed figure');

    // Day counting is calendar days inclusive.
    check(LeaveService::countDays('2026-03-01', '2026-03-01') === 1.0, 'A one-day leave counts one day');
    check(LeaveService::countDays('2026-03-01', '2026-03-10') === 10.0, 'Ten inclusive calendar days count ten');

    $service->setEntitlement($teacherId, $yearId, 'annual', 10, $actorId);
    $balance = $service->balance($teacherId, $yearId, 'annual');
    check($balance['entitled'] === 10.0 && $balance['remaining'] === 10.0, 'The school entitlement becomes the balance');
    expected('invalid_days', fn () => $service->setEntitlement($teacherId, $yearId, 'annual', 400, $actorId),
        'An implausible entitlement is refused');

    // A request snapshots its days and stays pending.
    $first = $service->request($teacherId, 'annual', '2026-03-01', '2026-03-04', 'Family matter', $actorId);
    $row = (new HrRepository())->findLeave($first);
    check($row !== null && (float) $row['days_count'] === 4.0, 'A request snapshots its inclusive day count');
    check((string) $row['status'] === 'pending', 'A new request is pending');
    check((int) $row['academic_year_id'] === $yearId, 'The request is attached to the academic year');

    expected('overlapping_leave',
        fn () => $service->request($teacherId, 'annual', '2026-03-04', '2026-03-06', 'Overlap', $actorId),
        'An overlapping request is refused');
    expected('invalid_range',
        fn () => $service->request($teacherId, 'annual', '2026-03-10', '2026-03-01', 'Backwards', $actorId),
        'An end date before the start is refused');

    // Approval within the balance consumes it.
    $service->decide($first, 'approved', $actorId, 'Approved');
    $after = $service->balance($teacherId, $yearId, 'annual');
    check($after['taken'] === 4.0 && $after['remaining'] === 6.0, 'Approval draws the balance down exactly once');
    $row = (new HrRepository())->findLeave($first);
    check((string) $row['status'] === 'approved' && !empty($row['decided_at']), 'The decision is recorded with its time');
    expected('not_pending', fn () => $service->decide($first, 'rejected', $actorId, 'Again'),
        'A decided leave cannot be decided again');

    // Beyond the balance is refused and consumes nothing.
    $tooLong = $service->request($teacherId, 'annual', '2026-04-01', '2026-04-10', 'Too long', $actorId);
    expected('insufficient_balance', fn () => $service->decide($tooLong, 'approved', $actorId, 'No'),
        'Approval beyond the remaining balance is refused');
    check((string) (new HrRepository())->findLeave($tooLong)['status'] === 'pending', 'A refused approval leaves the request pending');
    check($service->balance($teacherId, $yearId, 'annual')['taken'] === 4.0, 'A refused approval consumes nothing');

    // Rejection consumes nothing.
    $service->decide($tooLong, 'rejected', $actorId, 'Insufficient balance');
    check($service->balance($teacherId, $yearId, 'annual')['taken'] === 4.0, 'Rejection consumes nothing');

    // Exactly the remaining balance is accepted.
    $exact = $service->request($teacherId, 'annual', '2026-05-01', '2026-05-06', 'Exactly six days', $actorId);
    $service->decide($exact, 'approved', $actorId, 'Within balance');
    check($service->balance($teacherId, $yearId, 'annual')['remaining'] === 0.0, 'Approving exactly the remainder leaves zero');

    // Unpaid leave is not drawn from an entitlement.
    $unpaid = $service->request($teacherId, 'unpaid', '2026-06-01', '2026-06-20', 'Unpaid personal leave', $actorId);
    $service->decide($unpaid, 'approved', $actorId, 'Approved without pay');
    $unpaidBalance = $service->balance($teacherId, $yearId, 'unpaid');
    check($unpaidBalance['unlimited'] === true, 'Unpaid leave is unlimited by design');
    check((string) (new HrRepository())->findLeave($unpaid)['status'] === 'approved', 'Unpaid leave can still be approved');

    // The entitlement is per year: another year starts at zero.
    $otherYear = (int) $pdo->query(
        'SELECT id FROM academic_years WHERE id <> ' . $yearId . ' ORDER BY id LIMIT 1'
    )->fetchColumn();
    if ($otherYear > 0) {
        check($service->balance($teacherId, $otherYear, 'annual')['entitled'] === 0.0,
            'An entitlement belongs to one academic year');
    }
} catch (Throwable $e) {
    check(false, 'Leave balances ran to completion', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "Staff leave balances: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
