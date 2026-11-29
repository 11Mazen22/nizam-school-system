-- Nizam School Management System
-- Migration 088: library reservations.
--
-- The library could lend a copy and take it back, but it had no way to say
-- "this pupil is next in line for that title". A reservation is kept in its own
-- table with an explicit life of its own:
--
--   waiting    the title has no free copy; the reservation is in the queue
--   ready      a copy is being held on the shelf for this borrower
--   fulfilled  the held copy was issued as a normal loan (linked to it)
--   cancelled  the borrower or the librarian gave the reservation up
--
-- A ready reservation really removes one copy from the lendable stock, so
-- `available_copies` never claims a copy that is being held for somebody else;
-- cancelling a ready reservation returns that copy, and fulfils it only through
-- a real loan row. No queue order, hold period or fine is invented: the queue
-- is strictly first-come-first-served by reservation time.
--
-- Permissions: existing library.view / library.manage (a reservation is part of
-- the librarian's lending desk, not a new permission).

CREATE TABLE IF NOT EXISTS library_reservations (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  book_id            INT UNSIGNED NOT NULL,
  borrower_type      ENUM('student','teacher') NOT NULL DEFAULT 'student',
  student_id         INT UNSIGNED NULL,
  teacher_id         INT UNSIGNED NULL,
  reserved_at        DATETIME NOT NULL,
  status             ENUM('waiting','ready','fulfilled','cancelled') NOT NULL DEFAULT 'waiting',
  ready_at           DATETIME NULL,
  fulfilled_at       DATETIME NULL,
  fulfilled_borrow_id INT UNSIGNED NULL,
  cancelled_at       DATETIME NULL,
  note               VARCHAR(255) NULL,
  PRIMARY KEY (id),
  KEY idx_reservations_queue (book_id, status, reserved_at),
  KEY idx_reservations_borrower (student_id, teacher_id, status),
  CONSTRAINT fk_reservations_book FOREIGN KEY (book_id) REFERENCES library_books(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_reservations_student FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_reservations_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_reservations_borrow FOREIGN KEY (fulfilled_borrow_id) REFERENCES library_borrows(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
