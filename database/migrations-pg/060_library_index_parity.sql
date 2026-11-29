-- Nizam -- index parity for the library module (PostgreSQL).
--
-- The MySQL migration 019 declares idx_books_isbn and idx_borrows_status.
-- The original PostgreSQL twin (023) carried the tables but dropped those two
-- secondary indexes. They are not correctness constraints, but a library
-- search by ISBN and the overdue-borrow report both scan on them, so the
-- online deployment should not be slower than the offline one for the same
-- query. Additive and idempotent; no data is touched.

CREATE INDEX IF NOT EXISTS idx_books_isbn ON library_books (isbn);
CREATE INDEX IF NOT EXISTS idx_borrows_status ON library_borrows (status);
