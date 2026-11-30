<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class LibraryRepository
{
    public function allBooks(): array
    {
        $stmt = Database::connection()->query('SELECT * FROM library_books ORDER BY title ASC');
        return $stmt->fetchAll() ?: [];
    }

    public function findBook(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM library_books WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createBook(array $data): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO library_books (
                isbn, title, author, category, total_copies, available_copies, shelf_location, created_at
             ) VALUES (
                :isbn, :title, :author, :cat, :total, :avail, :shelf, :now
             )'
        );
        $total = (int) ($data['total_copies'] ?? 1);
        $stmt->execute([
            'isbn'   => $data['isbn'] ?? null,
            'title'  => $data['title'],
            'author' => $data['author'],
            'cat'    => $data['category'] ?? 'General',
            'total'  => $total,
            'avail'  => $total,
            'shelf'  => $data['shelf_location'] ?? null,
            'now'    => date('Y-m-d H:i:s'),
        ]);
        return (int) $pdo->lastInsertId();
    }

    public function allBorrows(?string $status = null): array
    {
        $sql = 'SELECT b.*, bk.title AS book_title, bk.author AS book_author,
                       s.full_name AS student_name, s.student_code,
                       t.full_name AS teacher_name, t.teacher_code
                FROM library_borrows b
                JOIN library_books bk ON bk.id = b.book_id
                LEFT JOIN students s ON s.id = b.student_id
                LEFT JOIN teachers t ON t.id = b.teacher_id';
        $params = [];
        if ($status !== null) {
            $sql .= ' WHERE b.status = :status';
            $params['status'] = $status;
        }
        $sql .= ' ORDER BY b.borrow_date DESC, b.id DESC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * Record a loan.
     *
     * The previous version clamped the stock with GREATEST(0, ...) and never
     * checked availability first, so a book with every copy already lent out
     * could still be borrowed -- the count simply stuck at zero while loans
     * kept accumulating. Stock is now locked and checked inside a transaction.
     *
     * @throws \RuntimeException book_not_found|no_copies_available
     */
    public function recordBorrow(int $bookId, string $borrowerType, ?int $studentId, ?int $teacherId, string $dueDate): int
    {
        $pdo = Database::connection();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $lock = $pdo->prepare(
                'SELECT id, total_copies, available_copies FROM library_books WHERE id = :id FOR UPDATE'
            );
            $lock->execute(['id' => $bookId]);
            $book = $lock->fetch();

            if ($book === false) {
                throw new \RuntimeException('book_not_found');
            }
            if ((int) $book['available_copies'] < 1) {
                throw new \RuntimeException('no_copies_available');
            }

            $borrowId = Database::insert(
                $pdo,
                'INSERT INTO library_borrows (
                    book_id, borrower_type, student_id, teacher_id, borrow_date, due_date, status, created_at
                 ) VALUES (
                    :book_id, :b_type, :s_id, :t_id, :b_date, :due_date, :status, :now
                 )',
                [
                    'book_id'  => $bookId,
                    'b_type'   => $borrowerType,
                    's_id'     => $studentId,
                    't_id'     => $teacherId,
                    'b_date'   => date('Y-m-d'),
                    'due_date' => $dueDate,
                    'status'   => 'borrowed',
                    'now'      => date('Y-m-d H:i:s'),
                ]
            );

            $up = $pdo->prepare('UPDATE library_books SET available_copies = available_copies - 1 WHERE id = :id');
            $up->execute(['id' => $bookId]);

            if ($ownsTransaction) {
                $pdo->commit();
            }

            return $borrowId;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Record a return. Idempotent: returning the same loan twice must not
     * inflate the shelf count. The previous version incremented the stock on
     * every call, so a double-click could make a two-copy book report three
     * copies available.
     *
     * @throws \RuntimeException borrow_not_found
     */
    public function recordReturn(int $borrowId): void
    {
        $pdo = Database::connection();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $borrowStmt = $pdo->prepare(
                'SELECT id, book_id, status FROM library_borrows WHERE id = :id FOR UPDATE'
            );
            $borrowStmt->execute(['id' => $borrowId]);
            $borrow = $borrowStmt->fetch();

            if ($borrow === false) {
                throw new \RuntimeException('borrow_not_found');
            }

            if ((string) $borrow['status'] === 'returned') {
                if ($ownsTransaction) {
                    $pdo->commit();
                }
                return;
            }

            $stmt = $pdo->prepare(
                'UPDATE library_borrows SET status = :status, return_date = :rdate WHERE id = :id'
            );
            $stmt->execute([
                'status' => 'returned',
                'rdate'  => date('Y-m-d'),
                'id'     => $borrowId,
            ]);

            // The predicate keeps the count inside its own total even if two
            // librarians return different loans of the same title at once.
            $up = $pdo->prepare(
                'UPDATE library_books SET available_copies = available_copies + 1
                 WHERE id = :id AND available_copies < total_copies'
            );
            $up->execute(['id' => $borrow['book_id']]);

            // The returned copy goes to the head of the reservation queue, if
            // anybody is waiting for this title.
            $this->promoteNext((int) $borrow['book_id'], $pdo);

            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // ------------------------------------------------------------ reservations

    /**
     * Every reservation with the names needed to read it, plus its place in the
     * queue. A ready reservation is at the front of that book's queue.
     *
     * @return list<array<string,mixed>>
     */
    public function allReservations(?string $status = null): array
    {
        $sql = 'SELECT r.*, bk.title AS book_title, bk.author AS book_author,
                       s.full_name AS student_name, s.student_code,
                       t.full_name AS teacher_name, t.teacher_code,
                       (SELECT COUNT(*) FROM library_reservations q
                         WHERE q.book_id = r.book_id
                           AND q.status IN (\'waiting\', \'ready\')
                           AND (q.reserved_at < r.reserved_at
                                OR (q.reserved_at = r.reserved_at AND q.id < r.id))) + 1 AS queue_position
                FROM library_reservations r
                JOIN library_books bk ON bk.id = r.book_id
                LEFT JOIN students s ON s.id = r.student_id
                LEFT JOIN teachers t ON t.id = r.teacher_id';
        $params = [];
        if ($status !== null) {
            $sql .= ' WHERE r.status = :status';
            $params['status'] = $status;
        }
        // FIELD() is MySQL-only; the CASE form orders identically on both.
        $sql .= ' ORDER BY CASE r.status
                               WHEN \'ready\' THEN 1
                               WHEN \'waiting\' THEN 2
                               WHEN \'fulfilled\' THEN 3
                               WHEN \'cancelled\' THEN 4
                               ELSE 5
                           END,
                           r.reserved_at ASC, r.id ASC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    public function findReservation(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM library_reservations WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function borrowerExists(string $type, int $id): bool
    {
        $table = $type === 'teacher' ? 'teachers' : 'students';
        $stmt = Database::connection()->prepare('SELECT 1 FROM ' . $table . ' WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    /** The id of an active (waiting or ready) reservation for the same person and title. */
    public function activeReservationId(int $bookId, string $borrowerType, ?int $studentId, ?int $teacherId): ?int
    {
        $sql = 'SELECT id FROM library_reservations
                 WHERE book_id = :book AND borrower_type = :type AND status IN (\'waiting\', \'ready\')';
        $params = ['book' => $bookId, 'type' => $borrowerType];
        if ($borrowerType === 'teacher') {
            $sql .= ' AND teacher_id = :teacher';
            $params['teacher'] = $teacherId;
        } else {
            $sql .= ' AND student_id = :student';
            $params['student'] = $studentId;
        }
        $sql .= ' LIMIT 1';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /**
     * Records a reservation. If a copy is free right now it is held immediately
     * (status ready) and removed from the lendable stock; otherwise the
     * reservation waits its turn. Locking the book row makes two simultaneous
     * reservations for the last copy produce one hold and one waiter.
     *
     * @throws \RuntimeException book_not_found
     */
    public function recordReservation(int $bookId, string $borrowerType, ?int $studentId, ?int $teacherId, ?string $note, string $at): int
    {
        $pdo = Database::connection();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $lock = $pdo->prepare('SELECT id, available_copies FROM library_books WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $bookId]);
            $book = $lock->fetch();
            if ($book === false) {
                throw new \RuntimeException('book_not_found');
            }

            $ready = (int) $book['available_copies'] > 0;
            $id = Database::insert(
                $pdo,
                'INSERT INTO library_reservations (
                    book_id, borrower_type, student_id, teacher_id, reserved_at, status, ready_at, note
                 ) VALUES (
                    :book, :type, :student, :teacher, :at, :status, :ready_at, :note
                 )',
                [
                    'book' => $bookId,
                    'type' => $borrowerType,
                    'student' => $borrowerType === 'student' ? $studentId : null,
                    'teacher' => $borrowerType === 'teacher' ? $teacherId : null,
                    'at' => $at,
                    'status' => $ready ? 'ready' : 'waiting',
                    'ready_at' => $ready ? $at : null,
                    'note' => $note,
                ]
            );

            if ($ready) {
                $pdo->prepare('UPDATE library_books SET available_copies = available_copies - 1 WHERE id = :id AND available_copies > 0')
                    ->execute(['id' => $bookId]);
            }

            if ($ownsTransaction) {
                $pdo->commit();
            }

            return $id;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cancels a waiting or ready reservation. A ready one returns its held copy
     * to the shelf, and that copy then goes to the next person waiting.
     *
     * @throws \RuntimeException reservation_not_found|reservation_already_closed
     */
    public function cancelReservation(int $id, string $at): void
    {
        $pdo = Database::connection();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $stmt = $pdo->prepare('SELECT * FROM library_reservations WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $id]);
            $reservation = $stmt->fetch();
            if ($reservation === false) {
                throw new \RuntimeException('reservation_not_found');
            }
            if (!in_array((string) $reservation['status'], ['waiting', 'ready'], true)) {
                throw new \RuntimeException('reservation_already_closed');
            }

            $pdo->prepare('UPDATE library_reservations SET status = \'cancelled\', cancelled_at = :at WHERE id = :id')
                ->execute(['at' => $at, 'id' => $id]);

            if ((string) $reservation['status'] === 'ready') {
                $pdo->prepare('UPDATE library_books SET available_copies = available_copies + 1 WHERE id = :id AND available_copies < total_copies')
                    ->execute(['id' => $reservation['book_id']]);
                $this->promoteNext((int) $reservation['book_id'], $pdo);
            }

            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Turns a ready reservation into a real loan. The copy was already removed
     * from the lendable stock when it was held, so this inserts the loan without
     * touching the count again; `library_borrows` stays the single record of
     * what a borrower actually has.
     *
     * @throws \RuntimeException reservation_not_found|reservation_not_ready
     */
    public function fulfilReservation(int $id, string $dueDate, string $at): int
    {
        $pdo = Database::connection();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $stmt = $pdo->prepare('SELECT * FROM library_reservations WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $id]);
            $reservation = $stmt->fetch();
            if ($reservation === false) {
                throw new \RuntimeException('reservation_not_found');
            }
            if ((string) $reservation['status'] !== 'ready') {
                throw new \RuntimeException('reservation_not_ready');
            }

            $borrowId = Database::insert(
                $pdo,
                'INSERT INTO library_borrows (
                    book_id, borrower_type, student_id, teacher_id, borrow_date, due_date, status, created_at
                 ) VALUES (
                    :book, :type, :student, :teacher, :today, :due, :status, :now
                 )',
                [
                    'book' => $reservation['book_id'],
                    'type' => $reservation['borrower_type'],
                    'student' => $reservation['student_id'],
                    'teacher' => $reservation['teacher_id'],
                    'today' => substr($at, 0, 10),
                    'due' => $dueDate,
                    'status' => 'borrowed',
                    'now' => $at,
                ]
            );

            $pdo->prepare(
                'UPDATE library_reservations
                    SET status = \'fulfilled\', fulfilled_at = :at, fulfilled_borrow_id = :borrow
                  WHERE id = :id'
            )->execute(['at' => $at, 'borrow' => $borrowId, 'id' => $id]);

            if ($ownsTransaction) {
                $pdo->commit();
            }

            return $borrowId;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Gives a free copy to the earliest waiter for this title. Called after a
     * return or after a held copy is released. The book row is locked by the
     * caller's transaction, and the copy predicate keeps the stock honest.
     */
    private function promoteNext(int $bookId, \PDO $pdo): void
    {
        $available = $pdo->prepare('SELECT available_copies FROM library_books WHERE id = :id');
        $available->execute(['id' => $bookId]);
        if ((int) $available->fetchColumn() < 1) {
            return;
        }

        $next = $pdo->prepare(
            'SELECT id FROM library_reservations
              WHERE book_id = :book AND status = \'waiting\'
              ORDER BY reserved_at ASC, id ASC
              LIMIT 1 FOR UPDATE'
        );
        $next->execute(['book' => $bookId]);
        $reservationId = $next->fetchColumn();
        if ($reservationId === false) {
            return;
        }

        $pdo->prepare('UPDATE library_reservations SET status = \'ready\', ready_at = :at WHERE id = :id')
            ->execute(['at' => date('Y-m-d H:i:s'), 'id' => $reservationId]);
        $pdo->prepare('UPDATE library_books SET available_copies = available_copies - 1 WHERE id = :id AND available_copies > 0')
            ->execute(['id' => $bookId]);
    }
}
