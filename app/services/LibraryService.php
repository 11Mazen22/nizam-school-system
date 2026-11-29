<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\LibraryRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Library reservations: holding a copy for the next person in line.
 *
 * The rules a lending desk actually needs:
 *
 *  - a reservation names exactly one real student or one real teacher, and the
 *    borrower type and the id must agree;
 *  - one person cannot hold two active reservations for the same title;
 *  - a free copy is held immediately; otherwise the reservation waits;
 *  - the queue is strictly first-come-first-served, never reordered by hand;
 *  - fulfilment issues a real loan and links the two records;
 *  - cancelling a held copy returns it to the shelf and passes it to the next
 *    person waiting.
 *
 * No hold period, queue jump or fine is invented. The librarian supplies the
 * loan due date when a held copy is issued, exactly as for any other loan.
 */
final class LibraryService
{
    public function __construct(private readonly LibraryRepository $repo = new LibraryRepository())
    {
    }

    public function reserve(int $bookId, string $borrowerType, int $borrowerId, ?string $note, ?int $actorId): int
    {
        $borrowerType = strtolower(trim($borrowerType));
        if (!in_array($borrowerType, ['student', 'teacher'], true)) {
            throw new RuntimeException('invalid_borrower_type');
        }
        if ($borrowerId <= 0) {
            throw new RuntimeException('borrower_required');
        }
        if ($this->repo->findBook($bookId) === null) {
            throw new RuntimeException('book_not_found');
        }
        if (!$this->repo->borrowerExists($borrowerType, $borrowerId)) {
            throw new RuntimeException('borrower_not_found');
        }

        $note = trim((string) $note);
        if (mb_strlen($note) > 255) {
            throw new RuntimeException('note_too_long');
        }

        $studentId = $borrowerType === 'student' ? $borrowerId : null;
        $teacherId = $borrowerType === 'teacher' ? $borrowerId : null;

        if ($this->repo->activeReservationId($bookId, $borrowerType, $studentId, $teacherId) !== null) {
            throw new RuntimeException('already_reserved');
        }

        $id = $this->repo->recordReservation(
            $bookId,
            $borrowerType,
            $studentId,
            $teacherId,
            $note === '' ? null : $note,
            date('Y-m-d H:i:s')
        );

        ActivityLogger::log(
            'library.reservation_created',
            'library_reservation',
            $id,
            'Reservation created for a library title',
            ['book_id' => $bookId, 'borrower_type' => $borrowerType, 'borrower_id' => $borrowerId, 'actor_id' => $actorId]
        );

        return $id;
    }

    public function cancel(int $reservationId, ?int $actorId): void
    {
        $reservation = $this->repo->findReservation($reservationId);
        if ($reservation === null) {
            throw new RuntimeException('reservation_not_found');
        }

        $this->repo->cancelReservation($reservationId, date('Y-m-d H:i:s'));

        ActivityLogger::log(
            'library.reservation_cancelled',
            'library_reservation',
            $reservationId,
            'Library reservation cancelled',
            ['book_id' => (int) $reservation['book_id'], 'actor_id' => $actorId]
        );
    }

    public function fulfil(int $reservationId, string $dueDate, ?int $actorId): int
    {
        $reservation = $this->repo->findReservation($reservationId);
        if ($reservation === null) {
            throw new RuntimeException('reservation_not_found');
        }
        if ((string) $reservation['status'] !== 'ready') {
            throw new RuntimeException('reservation_not_ready');
        }

        $dueDate = trim($dueDate);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate);
        if ($parsed === false || $parsed->format('Y-m-d') !== $dueDate) {
            throw new RuntimeException('due_date_invalid');
        }
        if ($dueDate < date('Y-m-d')) {
            throw new RuntimeException('due_date_past');
        }

        $borrowId = $this->repo->fulfilReservation($reservationId, $dueDate, date('Y-m-d H:i:s'));

        ActivityLogger::log(
            'library.reservation_fulfilled',
            'library_reservation',
            $reservationId,
            'Held library copy issued as a loan',
            ['book_id' => (int) $reservation['book_id'], 'borrow_id' => $borrowId, 'actor_id' => $actorId]
        );

        return $borrowId;
    }
}
