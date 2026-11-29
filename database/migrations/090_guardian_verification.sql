-- Nizam School Management System
-- Migration 090: guardian relationship verification and revocation.
--
-- A guardian link already existed, but it was trusted the moment somebody
-- typed it. That is not enough for portal access: the school must be able to
-- say who checked the relationship, on what evidence, and when it was revoked.
--
-- This adds, on the existing `student_guardians` row:
--   verified_at, verified_by, verification_reference -- who confirmed it and
--                                                       what they checked
--   revoked_at, revoked_by, revocation_reason        -- when and why it stopped
--
-- and an append-only `guardian_link_events` table, so re-verifying a previously
-- revoked link does not erase the revocation from history.
--
-- Portal access is now gated on a verified, non-revoked link. Existing links
-- are deliberately left unverified: the school must confirm each one, which is
-- the point of the requirement. Nothing is marked verified automatically.
--
-- Permissions: guardians.verify (distinct from guardians.manage).

ALTER TABLE student_guardians
  ADD COLUMN verified_at DATETIME NULL AFTER receives_reports,
  ADD COLUMN verified_by INT UNSIGNED NULL AFTER verified_at,
  ADD COLUMN verification_reference VARCHAR(150) NULL AFTER verified_by,
  ADD COLUMN revoked_at DATETIME NULL AFTER verification_reference,
  ADD COLUMN revoked_by INT UNSIGNED NULL AFTER revoked_at,
  ADD COLUMN revocation_reason VARCHAR(255) NULL AFTER revoked_by,
  ADD KEY idx_sg_verified (guardian_id, verified_at, revoked_at),
  ADD CONSTRAINT fk_sg_verified_by FOREIGN KEY (verified_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT fk_sg_revoked_by FOREIGN KEY (revoked_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE;

CREATE TABLE IF NOT EXISTS guardian_link_events (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id   INT UNSIGNED NOT NULL,
  guardian_id  INT UNSIGNED NOT NULL,
  action       ENUM('verified','revoked') NOT NULL,
  actor_user_id INT UNSIGNED NULL,
  note         VARCHAR(255) NULL,
  happened_at  DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_guardian_events_link (student_id, guardian_id, happened_at),
  CONSTRAINT fk_guardian_events_student FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_guardian_events_guardian FOREIGN KEY (guardian_id) REFERENCES guardians(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_guardian_events_actor FOREIGN KEY (actor_user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('guardians.verify', 'Verify or revoke guardian relationships', 'التحقق من صلة ولي الأمر وإلغاؤها', 'people');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'registrar')
  AND p.code = 'guardians.verify';
