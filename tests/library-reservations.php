<?php

declare(strict_types=1);

/**
 * Library reservations: the hold queue (REQ-I.1).
 *
 * Drives the real repository and service inside a transaction that is always
 * rolled back. It deliberately tries to break:
 *
 *  - a reservation must name one real student or one real teacher;
 *  - one person cannot hold two active reservations for the same title;
 *  - a free copy is held at once; a second reservation waits its turn;
 *  - a held copy is no longer lendable, so another borrower is refused;
 *  - returning a copy gives it to the earliest waiter;
 *  - cancelling a held copy releases it to the next waiter;
 *  - only a held copy can be issued, and the due date must be real and future;
 *  - issuing a hold creates a real loan and links the two records;
 *  - every step is written to the audit trail.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\LibraryRepository;
use App\Services\LibraryService;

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
$repo = new LibraryRepository();
$service = new LibraryService($repo);
$suffix = strtolower(bin2hex(random_bytes(3)));

$students = $db->query('SELECT id, full_name FROM students ORDER BY id LIMIT 2')->fetchAll() ?: [];
$teacherId = (int) ($db->query('SELECT id FROM teachers ORDER BY id LIMIT 1')->fetchColumn() ?: 0);

fwrite(STDOUT, "Schema\n");
$hasTable = false;
try {
    $db->query('SELECT 1 FROM library_reservations LIMIT 1');
    $hasTable = true;
} catch (Throwable) {
    $hasTable = false;
}
check($hasTable, 'The library_reservations table exists');

$db->beginTransaction();

try {
    check(count($students) >= 2, 'Two students exist for the queue');
    $studentA = (int) $students[0]['id'];
    $studentB = (int) $students[1]['id'];

    $bookId = $repo->createBook([
        'title' => 'Reservation Probe ' . $suffix,
        'author' => 'Probe Author',
        'category' => 'General',
        'total_copies' => 1,
    ]);
    $book = $repo->findBook($bookId);
    check($book !== null && (int) $book['available_copies'] === 1, 'A one-copy probe book exists');

    // --- Validation -------------------------------------------------------
    fwrite(STDOUT, "\nValidation\n");
    refuses(fn () => $service->reserve($bookId, 'governor', $studentA, null, null), 'invalid_borrower_type', 'An unknown borrower type is refused');
    refuses(fn () => $service->reserve($bookId, 'student', 0, null, null), 'borrower_required', 'A missing borrower is refused');
    refuses(fn () => $service->reserve(999999, 'student', $studentA, null, null), 'book_not_found', 'A missing book is refused');
    refuses(fn () => $service->reserve($bookId, 'student', 999999, null, null), 'borrower_not_found', 'A missing student is refused');
    if ($teacherId > 0) {
        refuses(fn () => $service->reserve($bookId, 'teacher', 999999, null, null), 'borrower_not_found', 'A missing teacher is refused');
    }
    refuses(fn () => $service->reserve($bookId, 'student', $studentA, str_repeat('a', 256), null), 'note_too_long', 'A 256-character note is refused');

    // --- A free copy is held immediately ---------------------------------
    fwrite(STDOUT, "\nHolding a free copy\n");
    $resA = $service->reserve($bookId, 'student', $studentA, 'First in line', null);
    $rowA = $repo->findReservation($resA);
    check((string) $rowA['status'] === 'ready', 'A free copy is held immediately');
    check($rowA['ready_at'] !== null, 'The hold time is recorded');
    check((int) $repo->findBook($bookId)['available_copies'] === 0, 'A held copy leaves the lendable stock');

    refuses(fn () => $service->reserve($bookId, 'student', $studentA, null, null), 'already_reserved', 'The same person cannot reserve the same title twice');

    // --- The next person waits -------------------------------------------
    fwrite(STDOUT, "\nQueue\n");
    $resB = $service->reserve($bookId, 'student', $studentB, null, null);
    $rowB = $repo->findReservation($resB);
    check((string) $rowB['status'] === 'waiting', 'A reservation with no free copy waits');
    $listed = $repo->allReservations();
    $positions = [];
    foreach ($listed as $row) {
        if ((int) $row['id'] === $resB) {
            $positions[$resB] = (int) $row['queue_position'];
        }
    }
    check(($positions[$resB] ?? 0) === 2, 'The waiter is second behind the held copy');

    refuses(fn () => $repo->recordBorrow($bookId, 'student', $studentB, null, date('Y-m-d', strtotime('+14 days'))), 'no_copies_available', 'A held copy cannot be lent to somebody else');

    // --- Cancelling a hold passes it on ----------------------------------
    fwrite(STDOUT, "\nCancelling a hold\n");
    $service->cancel($resA, null);
    check((string) $repo->findReservation($resA)['status'] === 'cancelled', 'The held reservation is cancelled');
    check((string) $repo->findReservation($resB)['status'] === 'ready', 'The next waiter receives the released copy');
    check((int) $repo->findBook($bookId)['available_copies'] === 0, 'The released copy is held for the waiter, not left on the shelf');

    refuses(fn () => $service->cancel($resA, null), 'reservation_already_closed', 'An already cancelled reservation cannot be cancelled again');

    // --- Fulfilment -------------------------------------------------------
    fwrite(STDOUT, "\nFulfilment\n");
    refuses(fn () => $service->fulfil($resB, '2026-02-30', null), 'due_date_invalid', 'An impossible due date is refused');
    refuses(fn () => $service->fulfil($resB, date('Y-m-d', strtotime('-1 day')), null), 'due_date_past', 'A past due date is refused');

    $dueDate = date('Y-m-d', strtotime('+14 days'));
    $borrowId = $service->fulfil($resB, $dueDate, null);
    $borrow = null;
    foreach ($repo->allBorrows('borrowed') as $candidate) {
        if ((int) $candidate['id'] === $borrowId) {
            $borrow = $candidate;
        }
    }
    check($borrow !== null, 'Fulfilment creates a real loan');
    check((int) $borrow['student_id'] === $studentB, 'The loan belongs to the reservation holder');
    check((string) $borrow['due_date'] === $dueDate, 'The loan keeps the chosen due date');
    $rowB = $repo->findReservation($resB);
    check((string) $rowB['status'] === 'fulfilled', 'The reservation is fulfilled');
    check((int) $rowB['fulfilled_borrow_id'] === $borrowId, 'The reservation links to its loan');
    check((int) $repo->findBook($bookId)['available_copies'] === 0, 'Issuing the held copy does not change the stock again');

    refuses(fn () => $service->fulfil($resB, $dueDate, null), 'reservation_not_ready', 'A fulfilled reservation cannot be issued twice');

    // --- Returning the loan frees the title ------------------------------
    fwrite(STDOUT, "\nReturn\n");
    $repo->recordReturn($borrowId);
    check((int) $repo->findBook($bookId)['available_copies'] === 1, 'Returning the loan restores the copy');

    // --- Return promotes the earliest waiter ------------------------------
    fwrite(STDOUT, "\nPriority on return\n");
    $borrow2 = $repo->recordBorrow($bookId, 'student', $studentA, null, date('Y-m-d', strtotime('+14 days')));
    check((int) $repo->findBook($bookId)['available_copies'] === 0, 'The only copy is on loan again');
    $resC = $service->reserve($bookId, 'student', $studentB, null, null);
    check((string) $repo->findReservation($resC)['status'] === 'waiting', 'A new reservation waits while the copy is on loan');
    if ($teacherId > 0) {
        $resD = $service->reserve($bookId, 'teacher', $teacherId, null, null);
        check((string) $repo->findReservation($resD)['status'] === 'waiting', 'A teacher also joins the queue');
    } else {
        $resD = $service->reserve($bookId, 'student', $studentA, null, null);
        check((string) $repo->findReservation($resD)['status'] === 'waiting', 'A second student joins the queue');
    }

    $repo->recordReturn($borrow2);
    check((string) $repo->findReservation($resC)['status'] === 'ready', 'The earliest waiter is promoted on return');
    check((string) $repo->findReservation($resD)['status'] === 'waiting', 'The later waiter stays in the queue');
    check((int) $repo->findBook($bookId)['available_copies'] === 0, 'The promoted copy is held, not lendable');

    refuses(fn () => $service->fulfil($resD, $dueDate, null), 'reservation_not_ready', 'A waiting reservation cannot be issued');

    $service->cancel($resD, null);
    check((string) $repo->findReservation($resD)['status'] === 'cancelled', 'A waiting reservation can be cancelled');
    check((int) $repo->findBook($bookId)['available_copies'] === 0, 'Cancelling a waiting reservation does not touch the stock');

    // --- Audit trail ------------------------------------------------------
    fwrite(STDOUT, "\nAudit trail\n");
    $stmt = $db->prepare("SELECT action FROM activity_logs WHERE action LIKE 'library.reservation_%' ORDER BY id DESC LIMIT 40");
    $stmt->execute();
    $logged = array_column($stmt->fetchAll(), 'action');
    foreach (['library.reservation_created', 'library.reservation_cancelled', 'library.reservation_fulfilled'] as $expected) {
        check(in_array($expected, $logged, true), 'Audit trail records ' . $expected);
    }
} catch (Throwable $e) {
    check(false, 'The reservations suite ran to completion (' . $e->getMessage() . ')');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
