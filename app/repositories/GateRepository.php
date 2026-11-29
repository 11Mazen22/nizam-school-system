<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Gate operations: pickup authorizations, confidential restrictions, and
 * departures.
 *
 * The confidential note on a custody restriction is never returned unless the
 * caller explicitly asks for it, and only `pickup.manage` holders are allowed
 * to ask (enforced in GateService). A gate screen that shows "restricted" is
 * the whole point; the reason behind it is not the gate's business.
 */
final class GateRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return array<int, array<string, mixed>> */
    public function searchStudents(string $term, int $academicYearId, int $limit = 25): array
    {
        $like = '%' . $term . '%';
        $stmt = $this->db->prepare(
            "SELECT s.id, s.student_code, s.full_name, s.status,
                    c.name AS class_name,
                    g.name_en AS grade_name_en, g.name_ar AS grade_name_ar,
                    COALESCE(f.is_restricted, 0) AS is_restricted
             FROM students s
             LEFT JOIN student_enrollments se
                    ON se.student_id = s.id AND se.academic_year_id = :year AND se.status = 'active'
             LEFT JOIN classes c ON c.id = se.class_id
             LEFT JOIN grades g ON g.id = c.grade_id
             LEFT JOIN student_pickup_flags f ON f.student_id = s.id
             WHERE s.status = 'active'
               AND (s.full_name LIKE :q OR s.student_code LIKE :q2 OR s.national_id LIKE :q3)
             ORDER BY s.full_name
             LIMIT :limit"
        );
        $stmt->bindValue('year', $academicYearId, PDO::PARAM_INT);
        $stmt->bindValue('q', $like);
        $stmt->bindValue('q2', $like);
        $stmt->bindValue('q3', $like);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function findStudent(int $id, int $academicYearId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT s.id, s.student_code, s.full_name, s.status, s.photo_path,
                    s.phone, s.guardian_phone,
                    c.id AS class_id, c.name AS class_name,
                    g.name_en AS grade_name_en, g.name_ar AS grade_name_ar
             FROM students s
             LEFT JOIN student_enrollments se
                    ON se.student_id = s.id AND se.academic_year_id = :year AND se.status = 'active'
             LEFT JOIN classes c ON c.id = se.class_id
             LEFT JOIN grades g ON g.id = c.grade_id
             WHERE s.id = :id AND s.status = 'active'"
        );
        $stmt->execute(['year' => $academicYearId, 'id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * @return array{is_restricted:int,note:?string,effective_from:?string,effective_to:?string}|null
     */
    public function restriction(int $studentId, bool $includeNote): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM student_pickup_flags WHERE student_id = :id');
        $stmt->execute(['id' => $studentId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        return [
            'is_restricted' => (int) $row['is_restricted'],
            'note' => $includeNote ? ($row['confidential_note'] ?? null) : null,
            'effective_from' => $row['effective_from'] ?? null,
            'effective_to' => $row['effective_to'] ?? null,
        ];
    }

    public function saveRestriction(
        int $studentId,
        bool $restricted,
        ?string $note,
        ?string $from,
        ?string $to,
        ?int $userId
    ): void {
        $existing = $this->db->prepare('SELECT id FROM student_pickup_flags WHERE student_id = :id');
        $existing->execute(['id' => $studentId]);
        $id = $existing->fetchColumn();
        $now = date('Y-m-d H:i:s');
        if ($id === false) {
            $this->db->prepare(
                'INSERT INTO student_pickup_flags
                   (student_id, is_restricted, confidential_note, effective_from, effective_to, updated_by, created_at, updated_at)
                 VALUES (:student, :restricted, :note, :from, :to, :user, :now, :now2)'
            )->execute([
                'student' => $studentId, 'restricted' => $restricted ? 1 : 0, 'note' => $note,
                'from' => $from, 'to' => $to, 'user' => $userId, 'now' => $now, 'now2' => $now,
            ]);
            return;
        }
        $this->db->prepare(
            'UPDATE student_pickup_flags
             SET is_restricted = :restricted, confidential_note = :note, effective_from = :from,
                 effective_to = :to, updated_by = :user, updated_at = :now
             WHERE student_id = :student'
        )->execute([
            'restricted' => $restricted ? 1 : 0, 'note' => $note, 'from' => $from, 'to' => $to,
            'user' => $userId, 'now' => $now, 'student' => $studentId,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function authorizations(int $studentId, bool $includeRevoked = true): array
    {
        $where = $includeRevoked ? '' : ' AND a.is_active = 1';
        $stmt = $this->db->prepare(
            "SELECT a.*, creator.full_name AS created_by_name, revoker.full_name AS revoked_by_name
             FROM pickup_authorizations a
             LEFT JOIN users creator ON creator.id = a.created_by
             LEFT JOIN users revoker ON revoker.id = a.revoked_by
             WHERE a.student_id = :id{$where}
             ORDER BY a.is_active DESC, a.effective_from DESC, a.id DESC"
        );
        $stmt->execute(['id' => $studentId]);

        return $stmt->fetchAll();
    }

    public function findAuthorization(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM pickup_authorizations WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createAuthorization(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO pickup_authorizations
               (student_id, guardian_id, person_name, relationship, id_document, phone,
                effective_from, effective_to, is_active, created_by, created_at, updated_at)
             VALUES (:student_id, :guardian_id, :person_name, :relationship, :id_document, :phone,
                :effective_from, :effective_to, 1, :created_by, :now, :now2)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function revokeAuthorization(int $id, string $reason, ?int $userId): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->prepare(
            'UPDATE pickup_authorizations
             SET is_active = 0, revoked_at = :now, revoked_by = :user, revoke_reason = :reason, updated_at = :now2
             WHERE id = :id'
        )->execute(['now' => $now, 'user' => $userId, 'reason' => $reason, 'now2' => $now, 'id' => $id]);
    }

    /** @return array<int, array<string, mixed>> */
    public function guardiansFor(int $studentId): array
    {
        $stmt = $this->db->prepare(
            "SELECT g.id, g.full_name, g.phone, sg.relationship, sg.is_primary, sg.can_pickup
             FROM student_guardians sg
             JOIN guardians g ON g.id = sg.guardian_id
             WHERE sg.student_id = :id
             ORDER BY sg.is_primary DESC, g.full_name"
        );
        $stmt->execute(['id' => $studentId]);

        return $stmt->fetchAll();
    }

    public function findGuardianLink(int $studentId, int $guardianId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT sg.*, g.full_name, g.phone FROM student_guardians sg
             JOIN guardians g ON g.id = sg.guardian_id
             WHERE sg.student_id = :student AND sg.guardian_id = :guardian'
        );
        $stmt->execute(['student' => $studentId, 'guardian' => $guardianId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function attendanceOn(int $studentId, string $date): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM attendance_records WHERE student_id = :id AND record_date = :d ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['id' => $studentId, 'd' => $date]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createDeparture(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO student_departures
               (student_id, academic_year_id, attendance_record_id, departed_at, released_to_name,
                relationship, id_document, pickup_authorization_id, basis, reason, gate_staff_id, notes, created_at)
             VALUES (:student_id, :academic_year_id, :attendance_record_id, :departed_at, :released_to_name,
                :relationship, :id_document, :pickup_authorization_id, :basis, :reason, :gate_staff_id, :notes, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /** @return array<int, array<string, mixed>> */
    public function departuresOn(string $date, int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            "SELECT d.*, s.student_code, s.full_name AS student_name, staff.full_name AS staff_name
             FROM student_departures d
             JOIN students s ON s.id = d.student_id
             LEFT JOIN users staff ON staff.id = d.gate_staff_id
             WHERE d.departed_at >= :start AND d.departed_at < :end
             ORDER BY d.departed_at DESC
             LIMIT :limit"
        );
        $stmt->bindValue('start', $date . ' 00:00:00');
        $stmt->bindValue('end', $date . ' 23:59:59');
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function departuresForStudent(int $studentId, int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            "SELECT d.*, staff.full_name AS staff_name
             FROM student_departures d
             LEFT JOIN users staff ON staff.id = d.gate_staff_id
             WHERE d.student_id = :id
             ORDER BY d.departed_at DESC LIMIT :limit"
        );
        $stmt->bindValue('id', $studentId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function releasedToday(int $studentId, string $date): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM student_departures
             WHERE student_id = :id AND departed_at >= :start AND departed_at < :end'
        );
        $stmt->execute(['id' => $studentId, 'start' => $date . ' 00:00:00', 'end' => $date . ' 23:59:59']);

        return (int) $stmt->fetchColumn() > 0;
    }
}
