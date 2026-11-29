-- Nizam -- library reservations (PostgreSQL twin of 088).
--
-- See database/migrations/088_library_reservations.sql for the full reasoning.
-- Additive only: one table with an explicit waiting -> ready -> fulfilled or
-- cancelled life. A ready reservation removes one lendable copy, so the stock
-- count never promises a copy that is being held for somebody else.

CREATE TABLE library_reservations (
  id                  SERIAL PRIMARY KEY,
  book_id             INTEGER      NOT NULL REFERENCES library_books(id) ON DELETE CASCADE ON UPDATE CASCADE,
  borrower_type       VARCHAR(8)   NOT NULL DEFAULT 'student',
  student_id          INTEGER      NULL REFERENCES students(id) ON DELETE SET NULL ON UPDATE CASCADE,
  teacher_id          INTEGER      NULL REFERENCES teachers(id) ON DELETE SET NULL ON UPDATE CASCADE,
  reserved_at         TIMESTAMP    NOT NULL,
  status              VARCHAR(10)  NOT NULL DEFAULT 'waiting',
  ready_at            TIMESTAMP    NULL,
  fulfilled_at        TIMESTAMP    NULL,
  fulfilled_borrow_id INTEGER      NULL REFERENCES library_borrows(id) ON DELETE SET NULL ON UPDATE CASCADE,
  cancelled_at        TIMESTAMP    NULL,
  note                VARCHAR(255) NULL,
  CONSTRAINT chk_reservation_borrower_type CHECK (borrower_type IN ('student', 'teacher')),
  CONSTRAINT chk_reservation_status CHECK (status IN ('waiting', 'ready', 'fulfilled', 'cancelled'))
);

CREATE INDEX idx_reservations_queue ON library_reservations (book_id, status, reserved_at);
CREATE INDEX idx_reservations_borrower ON library_reservations (student_id, teacher_id, status);

ALTER TABLE public.library_reservations ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.library_reservations;
CREATE POLICY nizam_app_full_access ON public.library_reservations
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
