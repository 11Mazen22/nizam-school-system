<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class GuardianRepository
{
    private function schoolId(): int
    {
        return \App\Services\TenantContext::schoolId() ?? 1;
    }

    public function all(): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT g.*, 
                    (SELECT COUNT(*) FROM student_guardians sg WHERE sg.guardian_id = g.id) AS student_count
             FROM guardians g
             WHERE g.school_id = :school
             ORDER BY g.full_name ASC'
        );
        $stmt->execute(['school' => $this->schoolId()]);
        return $stmt->fetchAll() ?: [];
    }

    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM guardians WHERE id = :id AND school_id = :school LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'school' => $this->schoolId()]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByPhone(string $phone): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM guardians WHERE phone = :phone LIMIT 1');
        $stmt->execute(['phone' => $phone]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * REQ-3.2: a guardian link row is authoritative when one exists; the
     * legacy `guardians.user_id` column is the fallback.
     *
     * @return list<array<string,mixed>> guardian identities explicitly linked to one login
     */
    public function forUser(int $userId): array
    {
        $linked = Database::connection()->prepare(
            'SELECT person_id FROM person_account_links
              WHERE user_id = :user AND person_type = \'guardian\' AND unlinked_at IS NULL
              ORDER BY id ASC'
        );
        $linked->execute(['user' => $userId]);
        $ids = array_map('intval', $linked->fetchAll(PDO::FETCH_COLUMN) ?: []);

        if ($ids === []) {
            return $this->forUserLegacy($userId);
        }

        // Named placeholders throughout: PDO refuses to mix positional and
        // named parameters in one statement.
        $placeholders = implode(',', array_map(
            static fn (int $i): string => ':gid' . $i,
            array_keys($ids)
        ));
        // A login may only act as a guardian when at least one relationship has
        // been verified and not revoked. An unverified link is a data-entry
        // draft, not portal access.
        $stmt = Database::connection()->prepare(
            'SELECT g.*,
                    (SELECT COUNT(*) FROM student_guardians sg
                      WHERE sg.guardian_id = g.id AND sg.verified_at IS NOT NULL AND sg.revoked_at IS NULL) AS student_count
             FROM guardians g
             WHERE g.id IN (' . $placeholders . ')
               AND g.school_id = :school
               AND EXISTS (
                   SELECT 1 FROM student_guardians sg
                    WHERE sg.guardian_id = g.id
                      AND sg.verified_at IS NOT NULL
                      AND sg.revoked_at IS NULL
               )
             ORDER BY g.full_name ASC'
        );
        $params = ['school' => $this->schoolId()];
        foreach ($ids as $i => $id) {
            $params['gid' . $i] = $id;
        }
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** The pre-link-table convention, kept for installs that have not reconciled. */
    public function forUserLegacy(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT g.*,
                    (SELECT COUNT(*) FROM student_guardians sg
                      WHERE sg.guardian_id = g.id AND sg.verified_at IS NOT NULL AND sg.revoked_at IS NULL) AS student_count
             FROM guardians g
             WHERE g.user_id = :user AND g.school_id = :school
               AND EXISTS (
                   SELECT 1 FROM student_guardians sg
                    WHERE sg.guardian_id = g.id
                      AND sg.verified_at IS NOT NULL
                      AND sg.revoked_at IS NULL
               )
             ORDER BY g.full_name ASC'
        );
        $stmt->execute(['user' => $userId, 'school' => $this->schoolId()]);
        return $stmt->fetchAll() ?: [];
    }

    public function create(array $data): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO guardians (
                school_id, full_name, phone, email, national_id, relationship_type,
                occupation, address, notes, created_at, updated_at
             ) VALUES (
                :school, :full_name, :phone, :email, :national_id, :relationship_type,
                :occupation, :address, :notes, NOW(), NOW()
             )'
        );
        $stmt->execute([
            'school'            => $this->schoolId(),
            'full_name'         => $data['full_name'],
            'phone'             => $data['phone'],
            'email'             => $data['email'] ?? null,
            'national_id'       => $data['national_id'] ?? null,
            'relationship_type' => $data['relationship_type'] ?? 'father',
            'occupation'        => $data['occupation'] ?? null,
            'address'           => $data['address'] ?? null,
            'notes'             => $data['notes'] ?? null,
        ]);
        return (int) $pdo->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE guardians SET
                full_name = :full_name,
                phone = :phone,
                email = :email,
                national_id = :national_id,
                relationship_type = :relationship_type,
                occupation = :occupation,
                address = :address,
                notes = :notes,
                updated_at = :now
             WHERE id = :id'
        );
        $stmt->execute([
            'full_name'         => $data['full_name'],
            'phone'             => $data['phone'],
            'email'             => $data['email'] ?? null,
            'national_id'       => $data['national_id'] ?? null,
            'relationship_type' => $data['relationship_type'] ?? 'father',
            'occupation'        => $data['occupation'] ?? null,
            'address'           => $data['address'] ?? null,
            'notes'             => $data['notes'] ?? null,
            'now'               => date('Y-m-d H:i:s'),
            'id'                => $id,
        ]);
    }

    public function getForStudent(int $studentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT g.*, sg.relationship, sg.is_primary, sg.is_emergency, sg.can_pickup, sg.receives_reports,
                    sg.verified_at, sg.verified_by, sg.verification_reference,
                    sg.revoked_at, sg.revoked_by, sg.revocation_reason
             FROM student_guardians sg
             JOIN guardians g ON g.id = sg.guardian_id
             WHERE sg.student_id = :student_id
             ORDER BY sg.is_primary DESC, g.full_name ASC'
        );
        $stmt->execute(['student_id' => $studentId]);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * The children a guardian may see. Portal code passes `true` so an
     * unverified or revoked relationship is invisible to the guardian; office
     * screens keep the full list so the verification desk can work on it.
     *
     * @return list<array<string,mixed>>
     */
    public function getStudentsForGuardian(int $guardianId, bool $verifiedOnly = false): array
    {
        $sql = 'SELECT s.id, s.student_code, s.full_name, s.gender, s.date_of_birth, s.status,
                       sg.relationship, sg.is_primary, sg.verified_at, sg.revoked_at,
                       c.name AS class_name, g.name_en AS grade_name_en, g.name_ar AS grade_name_ar
                FROM student_guardians sg
                JOIN students s ON s.id = sg.student_id
                LEFT JOIN student_enrollments se ON se.student_id = s.id AND se.status = \'active\'
                LEFT JOIN classes c ON c.id = se.class_id
                LEFT JOIN grades g ON g.id = se.grade_id
                WHERE sg.guardian_id = :guardian_id';
        if ($verifiedOnly) {
            $sql .= ' AND sg.verified_at IS NOT NULL AND sg.revoked_at IS NULL';
        }
        $sql .= ' ORDER BY s.full_name ASC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute(['guardian_id' => $guardianId]);
        return $stmt->fetchAll() ?: [];
    }

    // ------------------------------------------------ verification lifecycle

    public function findLink(int $studentId, int $guardianId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM student_guardians WHERE student_id = :student AND guardian_id = :guardian LIMIT 1'
        );
        $stmt->execute(['student' => $studentId, 'guardian' => $guardianId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function verifyLink(int $studentId, int $guardianId, ?int $actorId, string $reference, string $at): void
    {
        $this->db()->prepare(
            'UPDATE student_guardians
                SET verified_at = :at, verified_by = :actor, verification_reference = :reference,
                    revoked_at = NULL, revoked_by = NULL, revocation_reason = NULL
              WHERE student_id = :student AND guardian_id = :guardian'
        )->execute([
            'at' => $at,
            'actor' => $actorId,
            'reference' => $reference,
            'student' => $studentId,
            'guardian' => $guardianId,
        ]);
    }

    public function revokeLink(int $studentId, int $guardianId, ?int $actorId, string $reason, string $at): void
    {
        $this->db()->prepare(
            'UPDATE student_guardians
                SET revoked_at = :at, revoked_by = :actor, revocation_reason = :reason
              WHERE student_id = :student AND guardian_id = :guardian'
        )->execute([
            'at' => $at,
            'actor' => $actorId,
            'reason' => $reason,
            'student' => $studentId,
            'guardian' => $guardianId,
        ]);
    }

    public function recordEvent(int $studentId, int $guardianId, string $action, ?int $actorId, string $note, string $at): int
    {
        $pdo = $this->db();
        $pdo->prepare(
            'INSERT INTO guardian_link_events (student_id, guardian_id, action, actor_user_id, note, happened_at)
             VALUES (:student, :guardian, :action, :actor, :note, :at)'
        )->execute([
            'student' => $studentId,
            'guardian' => $guardianId,
            'action' => $action,
            'actor' => $actorId,
            'note' => $note,
            'at' => $at,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /** @return list<array<string,mixed>> */
    public function events(int $studentId, int $guardianId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT e.*, u.full_name AS actor_name
             FROM guardian_link_events e
             LEFT JOIN users u ON u.id = e.actor_user_id
             WHERE e.student_id = :student AND e.guardian_id = :guardian
             ORDER BY e.happened_at DESC, e.id DESC'
        );
        $stmt->execute(['student' => $studentId, 'guardian' => $guardianId]);

        return $stmt->fetchAll() ?: [];
    }

    private function db(): PDO
    {
        return Database::connection();
    }

    public function linkStudent(
        int $studentId,
        int $guardianId,
        string $relationship = 'father',
        bool $isPrimary = true,
        bool $isEmergency = true,
        bool $canPickup = true,
        bool $receivesReports = true
    ): void {
        $pdo = Database::connection();
        $primary = $isPrimary ? 'TRUE' : 'FALSE';
        $emergency = $isEmergency ? 'TRUE' : 'FALSE';
        $pickup = $canPickup ? 'TRUE' : 'FALSE';
        $reports = $receivesReports ? 'TRUE' : 'FALSE';
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? 'INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, is_emergency, can_pickup, receives_reports, created_at)
               VALUES (:s, :g, :rel, ' . $primary . ', ' . $emergency . ', ' . $pickup . ', ' . $reports . ', :now)
               ON CONFLICT (student_id, guardian_id) DO UPDATE SET
               relationship = EXCLUDED.relationship, is_primary = EXCLUDED.is_primary,
               is_emergency = EXCLUDED.is_emergency, can_pickup = EXCLUDED.can_pickup,
               receives_reports = EXCLUDED.receives_reports'
            : 'INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, is_emergency, can_pickup, receives_reports, created_at)
               VALUES (:s, :g, :rel, ' . $primary . ', ' . $emergency . ', ' . $pickup . ', ' . $reports . ', :now)
               ON DUPLICATE KEY UPDATE
               relationship = VALUES(relationship), is_primary = VALUES(is_primary),
               is_emergency = VALUES(is_emergency), can_pickup = VALUES(can_pickup),
               receives_reports = VALUES(receives_reports)';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            's'    => $studentId,
            'g'    => $guardianId,
            'rel'  => $relationship,
            'now'  => date('Y-m-d H:i:s'),
        ]);
    }

    public function unlinkStudent(int $studentId, int $guardianId): void
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM student_guardians WHERE student_id = :s AND guardian_id = :g'
        );
        $stmt->execute(['s' => $studentId, 'g' => $guardianId]);
    }
}
