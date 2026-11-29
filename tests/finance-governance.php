<?php

declare(strict_types=1);

/**
 * Finance segregation of duties and period locking.
 *
 * Runs against the real schema inside a transaction that is always rolled back,
 * creating its own officers, invoice and periods.
 *
 * What it deliberately tries to break:
 *  - a period that ends before it starts, or overlaps another;
 *  - closing a period without a written reason, or twice;
 *  - a payment dated inside a closed period;
 *  - a waiver without an amount, a reason, or beyond the outstanding balance;
 *  - an approver with no recorded limit, an amount above the limit, or the
 *    requester deciding their own waiver;
 *  - deciding a waiver inside a closed period
 *  - a discount typed at invoice registration by someone who is not an
 *    approver, or above the approver's limit.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\FinanceRepository;
use App\Repositories\FinanceGovernanceRepository;
use App\Services\FinanceGovernanceService;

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

function refuses(callable $action, string $expected, string $label): void
{
    try {
        $action();
        check(false, $label . ' (nothing was refused)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $expected, $label . ' [' . $e->getMessage() . ']');
    }
}

$db = Database::connection();
$service = new FinanceGovernanceService();
$repo = new FinanceGovernanceRepository();
$finance = new FinanceRepository();

$db->beginTransaction();
try {
    $allFinance = array_map(
        static fn (array $row): string => (string) $row['code'],
        $db->query("SELECT code FROM permissions WHERE module = 'finance' ORDER BY code")->fetchAll()
    );
    check(in_array('finance.approve', $allFinance, true), 'The finance.approve permission is registered');
    check(in_array('finance.manage', $allFinance, true), 'The finance.manage permission is registered');

    $roleId = (int) ($db->query("SELECT id FROM roles WHERE code = 'accountant'")->fetchColumn()
        ?: $db->query('SELECT id FROM roles ORDER BY id LIMIT 1')->fetchColumn());
    $studentId = (int) ($db->query('SELECT id FROM students ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    if ($studentId === 0) {
        $db->prepare("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
                      VALUES ('QA-FIN-STUDENT', 'QA Finance Learner', 'f', '2013-01-01', 'other', 'active')")->execute();
        $studentId = (int) $db->lastInsertId();
    }
    check($roleId > 0 && $studentId > 0, 'A role and a learner exist for the test invoice');

    $insertUser = $db->prepare(
        'INSERT INTO users (username, password_hash, full_name, role_id, is_active, created_at, updated_at)
         VALUES (:u, :h, :n, :r, 1, NOW(), NOW())'
    );
    $hash = password_hash('Qa-Finance-Pass-1!', PASSWORD_DEFAULT);
    $requesterId = (int) (static function () use ($db, $insertUser, $hash, $roleId): int {
        $insertUser->execute(['u' => 'qa-fin-requester-' . bin2hex(random_bytes(3)), 'h' => $hash, 'n' => 'QA Requester', 'r' => $roleId]);
        return (int) $db->lastInsertId();
    })();
    $insertUser->execute(['u' => 'qa-fin-approver-' . bin2hex(random_bytes(3)), 'h' => $hash, 'n' => 'QA Approver', 'r' => $roleId]);
    $approverId = (int) $db->lastInsertId();
    check($requesterId !== $approverId, 'Two separate officers exist for the request and the decision');

    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1')->fetchColumn();
    $invoiceNumber = 'QA-FIN-' . strtoupper(bin2hex(random_bytes(3)));
    $invoiceId = $finance->createInvoice([
        'invoice_number' => $invoiceNumber,
        'student_id' => $studentId,
        'academic_year_id' => $yearId,
        'title' => 'QA governance invoice',
        'total_amount' => 1000.00,
        'discount_amount' => 0.00,
        'due_date' => date('Y-m-d', strtotime('+30 days')),
        'notes' => null,
    ]);
    check($finance->findInvoice($invoiceId) !== null, 'The test invoice is stored');
    $invoice = $finance->findInvoice($invoiceId);

    fwrite(STDOUT, "\nWaiver requests\n");
    $_SESSION['permissions'] = $allFinance;
    refuses(fn () => $service->requestWaiver($invoice, '0', 'A valid reason', $requesterId), 'invalid_amount', 'A zero waiver is refused');
    refuses(fn () => $service->requestWaiver($invoice, '-10', 'A valid reason', $requesterId), 'invalid_amount', 'A negative waiver is refused');
    refuses(fn () => $service->requestWaiver($invoice, 'abc', 'A valid reason', $requesterId), 'invalid_amount', 'A non-numeric waiver is refused');
    refuses(fn () => $service->requestWaiver($invoice, '1200', 'A valid reason', $requesterId), 'waiver_exceeds_balance', 'A waiver above the outstanding balance is refused');
    refuses(fn () => $service->requestWaiver($invoice, '50', 'No', $requesterId), 'reason_required', 'A too-short waiver reason is refused');
    refuses(fn () => $service->requestWaiver($invoice, '50', str_repeat('r', 501), $requesterId), 'reason_required', 'An over-long waiver reason is refused');

    $firstWaiver = $service->requestWaiver($invoice, '50', 'Family hardship documented by the social worker.', $requesterId);
    $waiver = $repo->findWaiver($firstWaiver);
    check($waiver !== null, 'The waiver request is stored');
    check((string) $waiver['status'] === 'pending', 'A new waiver is pending, not applied');
    check((int) $waiver['requested_by'] === $requesterId, 'The requester is recorded');
    $invoiceAfterRequest = $finance->findInvoice($invoiceId);
    check((float) $invoiceAfterRequest['discount_amount'] === 0.0, 'Requesting a waiver does not change the invoice');

    fwrite(STDOUT, "\nApproval limits and separation of duties\n");
    refuses(fn () => $service->approveWaiver($waiver, null, $approverId), 'no_limit_configured', 'An approver with no recorded limit cannot approve');
    $service->setLimit($approverId, '100', $requesterId);
    $limit = $repo->findLimit($approverId);
    check($limit !== null && (float) $limit['max_amount'] === 100.0, 'The approver limit is recorded');
    check((int) $limit['set_by'] === $requesterId, 'The officer who set the limit is kept');

    $bigWaiver = $service->requestWaiver($invoice, '250', 'Second documented hardship request.', $requesterId);
    refuses(fn () => $service->approveWaiver($repo->findWaiver($bigWaiver), null, $approverId), 'over_limit', 'A waiver above the approver limit is refused');
    refuses(fn () => $service->approveWaiver($waiver, null, $requesterId), 'self_approval', 'The requester cannot decide their own waiver');
    $stillPending = $repo->findWaiver($firstWaiver);
    check((string) $stillPending['status'] === 'pending', 'The refused decisions left the waiver pending');

    $service->approveWaiver($waiver, 'Approved within limit.', $approverId);
    $waiver = $repo->findWaiver($firstWaiver);
    check((string) $waiver['status'] === 'approved', 'The waiver is approved');
    check((int) $waiver['decided_by'] === $approverId, 'The deciding officer is kept');
    check($waiver['decided_at'] !== null, 'The decision time is kept');
    $invoiceAfterApproval = $finance->findInvoice($invoiceId);
    check((float) $invoiceAfterApproval['discount_amount'] === 50.0, 'The approved waiver is applied to the invoice exactly once');
    refuses(fn () => $service->approveWaiver($waiver, null, $approverId), 'invalid_transition', 'An approved waiver cannot be approved twice');

    fwrite(STDOUT, "\nRejection\n");
    $third = $service->requestWaiver($finance->findInvoice($invoiceId), '75', 'A further request for review.', $requesterId);
    refuses(fn () => $service->rejectWaiver($repo->findWaiver($third), '', $approverId), 'rejection_reason_required', 'A rejection without a reason is refused');
    $service->rejectWaiver($repo->findWaiver($third), 'Income evidence does not support it.', $approverId);
    $rejected = $repo->findWaiver($third);
    check((string) $rejected['status'] === 'rejected', 'The waiver is rejected');
    check((float) $finance->findInvoice($invoiceId)['discount_amount'] === 50.0, 'A rejected waiver never changes the discount');

    fwrite(STDOUT, "\nPeriods\n");
    refuses(fn () => $service->createPeriod('A', '2026-01-01', '2026-01-31', $requesterId), 'label_required', 'A too-short period name is refused');
    refuses(fn () => $service->createPeriod('Term 1', '2026-02-01', '2026-01-31', $requesterId), 'end_before_start', 'A period ending before it starts is refused');
    refuses(fn () => $service->createPeriod('Term 1', 'not-a-date', '2026-01-31', $requesterId), 'invalid_date', 'An invalid period date is refused');
    $periodId = $service->createPeriod('QA period ' . bin2hex(random_bytes(2)), date('Y-m-d', strtotime('-10 days')), date('Y-m-d', strtotime('+10 days')), $requesterId);
    $period = $repo->findPeriod($periodId);
    check($period !== null && (string) $period['status'] === 'open', 'The period is opened');
    refuses(fn () => $service->createPeriod('QA overlapping ' . bin2hex(random_bytes(2)), date('Y-m-d'), date('Y-m-d', strtotime('+5 days')), $requesterId), 'period_overlap', 'An overlapping period is refused');

    check(!$repo->isDateLocked(date('Y-m-d')), 'An open period does not lock today');
    $receiptNumber = 'QA-REC-' . strtoupper(bin2hex(random_bytes(3)));
    $paymentId = $finance->recordPayment([
        'invoice_id' => $invoiceId,
        'receipt_number' => $receiptNumber,
        'amount' => 100.00,
        'payment_date' => date('Y-m-d'),
        'payment_method' => 'cash',
        'recorded_by' => $requesterId,
    ]);
    check($paymentId > 0, 'A payment dated inside an open period is accepted');

    // --- REQ-L.1: fee -> invoice -> receipt -> balance is traceable ---------
    $receipt = null;
    foreach ($finance->getPayments($invoiceId) as $row) {
        if ((int) $row['id'] === $paymentId) {
            $receipt = $row;
        }
    }
    check($receipt !== null, 'The receipt is readable from the invoice it settles');
    check($receipt !== null && (string) $receipt['receipt_number'] === $receiptNumber, 'The receipt keeps the number issued at the counter');
    check($receipt !== null && (float) $receipt['amount'] === 100.0, 'The receipt carries the exact amount taken');
    check($receipt !== null && (int) $receipt['recorded_by'] === $requesterId, 'The officer who took the money is on the receipt');
    $afterPayment = $finance->findInvoice($invoiceId);
    check((float) $afterPayment['paid_amount'] === 100.0, 'The invoice balance reflects the receipt, not a typed total');
    check((string) $afterPayment['status'] === 'partial', 'A partly paid invoice is marked partial');

    $receiptsBefore = (int) $db->query("SELECT COUNT(*) FROM invoice_payments WHERE invoice_id = {$invoiceId}")->fetchColumn();
    refuses(fn () => $finance->recordPayment([
        'invoice_id' => $invoiceId,
        'receipt_number' => 'QA-REC-' . strtoupper(bin2hex(random_bytes(3))),
        'amount' => 900.01,
        'payment_date' => date('Y-m-d'),
        'payment_method' => 'cash',
        'recorded_by' => $requesterId,
    ]), 'payment_exceeds_balance', 'An overpayment is refused at the money layer');
    $afterRefusal = $finance->findInvoice($invoiceId);
    check((float) $afterRefusal['paid_amount'] === 100.0, 'A refused overpayment leaves the balance unchanged');
    check(
        (int) $db->query("SELECT COUNT(*) FROM invoice_payments WHERE invoice_id = {$invoiceId}")->fetchColumn() === $receiptsBefore,
        'A refused overpayment leaves no orphan receipt'
    );

    // A second invoice proves the final receipt closes the account and that a
    // settled invoice cannot silently accept another payment.
    $settleId = $finance->createInvoice([
        'invoice_number' => 'QA-FIN-SETTLE-' . strtoupper(bin2hex(random_bytes(3))),
        'student_id' => $studentId,
        'academic_year_id' => $yearId,
        'title' => 'QA settlement invoice',
        'total_amount' => 50.00,
        'discount_amount' => 0.00,
        'due_date' => date('Y-m-d', strtotime('+30 days')),
        'notes' => null,
    ]);
    $finance->recordPayment([
        'invoice_id' => $settleId,
        'receipt_number' => 'QA-REC-' . strtoupper(bin2hex(random_bytes(3))),
        'amount' => 50.00,
        'payment_date' => date('Y-m-d'),
        'payment_method' => 'cash',
        'recorded_by' => $requesterId,
    ]);
    $settled = $finance->findInvoice($settleId);
    check((float) $settled['paid_amount'] === 50.0 && (string) $settled['status'] === 'paid', 'The final receipt settles the invoice and marks it paid');
    refuses(fn () => $finance->recordPayment([
        'invoice_id' => $settleId,
        'receipt_number' => 'QA-REC-' . strtoupper(bin2hex(random_bytes(3))),
        'amount' => 1.00,
        'payment_date' => date('Y-m-d'),
        'payment_method' => 'cash',
        'recorded_by' => $requesterId,
    ]), 'invoice_already_paid', 'A settled invoice accepts no further payment');

    refuses(fn () => $service->closePeriod($period, 'No', $approverId), 'reason_required', 'Closing without a written reason is refused');
    $service->closePeriod($period, 'Month-end procedures completed and reviewed.', $approverId);
    $period = $repo->findPeriod($periodId);
    check((string) $period['status'] === 'closed', 'The period is closed');
    check((int) $period['closed_by'] === $approverId, 'The closing officer is kept');
    check($repo->isDateLocked(date('Y-m-d')), 'The closed period locks today');
    refuses(fn () => $service->closePeriod($period, 'Close it again with a reason.', $approverId), 'invalid_transition', 'A closed period cannot be closed twice');
    refuses(fn () => $finance->recordPayment([
        'invoice_id' => $invoiceId,
        'receipt_number' => 'QA-REC-' . strtoupper(bin2hex(random_bytes(3))),
        'amount' => 10.00,
        'payment_date' => date('Y-m-d'),
        'payment_method' => 'cash',
        'recorded_by' => $requesterId,
    ]), 'period_locked', 'A payment dated inside a closed period is refused at the money layer');

    $inLocked = $service->requestWaiver($finance->findInvoice($invoiceId), '25', 'Requested before the lock applies to decisions.', $requesterId);
    refuses(fn () => $service->approveWaiver($repo->findWaiver($inLocked), null, $approverId), 'period_locked', 'A waiver cannot be decided inside a closed period');

    fwrite(STDOUT, "\nDiscount at registration\n");
    $_SESSION['permissions'] = array_values(array_filter($allFinance, static fn (string $code): bool => $code !== 'finance.approve'));
    refuses(fn () => $service->authorizeDiscount('25', $approverId), 'discount_requires_approval', 'A non-approver cannot enter a discount');
    $_SESSION['permissions'] = $allFinance;
    try {
        $service->authorizeDiscount('0', $requesterId);
        check(true, 'A zero discount needs no authorisation');
    } catch (RuntimeException $e) {
        check(false, 'A zero discount needs no authorisation [' . $e->getMessage() . ']');
    }
    refuses(fn () => $service->authorizeDiscount('500', $approverId), 'over_limit', 'A discount above the approver limit is refused');
    try {
        $service->authorizeDiscount('100', $approverId);
        check(true, 'A discount within the approver limit is authorised');
    } catch (RuntimeException $e) {
        check(false, 'A discount within the approver limit is authorised [' . $e->getMessage() . ']');
    }
    refuses(fn () => $service->authorizeDiscount('-1', $approverId), 'invalid_amount', 'A negative discount is refused');

    check($db->inTransaction(), 'The test still owns its transaction at the end');
} catch (Throwable $e) {
    fwrite(STDERR, "\nFATAL: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    $failed++;
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
