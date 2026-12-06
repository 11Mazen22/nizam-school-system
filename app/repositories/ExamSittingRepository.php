<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Examination scheduling queries (REQ-5.11).
 *
 * A sitting is a dated, timed, roomed occasion; a candidate is one learner
 * invited to it; an invigilator is one account supervising it. Overlap checks
 * are SQL, so two clerks saving at once cannot both pass an application-level
 * check and double-book the same room.
 */
final class ExamSittingRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return list<array<string,mixed>> */
    public function forExam(int $examId): array
    {
        $stmt = $this->db->prepare(
            "SELECT s.*,
                    r.name_en AS room_en, r.name_ar AS room_ar, r.capacity AS room_capacity,
                    sub.name_en AS subject_en, sub.name_ar AS subject_ar,
                    c.name AS class_name,
                    (SELECT COUNT(*) FROM exam_sitting_candidates ec
                      WHERE ec.sitting_id = s.id AND ec.status <> 'cancelled') AS candidate_count,
                    (SELECT COUNT(*) FROM exam_sitting_invigilators ei
                      WHERE ei.sitting_id = s.id AND ei.removed_at IS NULL) AS invigilator_count
               FROM exam_sittings s
               LEFT JOIN rooms r ON r.id = s.room_id
               LEFT JOIN subjects sub ON sub.id = s.subject_id
               LEFT JOIN classes c ON c.id = s.class_id
              WHERE s.exam_id = :exam
              ORDER BY s.scheduled_date DESC, s.start_time DESC, s.id DESC"
        );
        $stmt->execute(['exam' => $examId]);

        return $stmt->fetchAll() ?: [];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT s.*, e.name_en AS exam_en, e.name_ar AS exam_ar, e.max_score,
                    r.name_en AS room_en, r.name_ar AS room_ar, r.capacity AS room_capacity,
                    sub.name_en AS subject_en, sub.name_ar AS subject_ar,
                    c.name AS class_name
               FROM exam_sittings s
               JOIN exams e ON e.id = s.exam_id
               LEFT JOIN rooms r ON r.id = s.room_id
               LEFT JOIN subjects sub ON sub.id = s.subject_id
               LEFT JOIN classes c ON c.id = s.class_id
              WHERE s.id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        // Database::insert, not lastInsertId(): the PostgreSQL sync_capture
        // trigger on exam_sittings corrupts the session's lastval().
        return \App\Database::insert(
            $this->db,
            'INSERT INTO exam_sittings
                (exam_id, academic_year_id, subject_id, class_id, sitting_type,
                 scheduled_date, start_time, end_time, room_id, capacity, status,
                 notes, created_by, created_at, updated_at)
             VALUES
                (:exam_id, :academic_year_id, :subject_id, :class_id, :sitting_type,
                 :scheduled_date, :start_time, :end_time, :room_id, :capacity, :status,
                 :notes, :created_by, :created_at, :updated_at)',
            $data
        );
    }

    public function setStatus(int $id, string $status): void
    {
        $this->db->prepare('UPDATE exam_sittings SET status = :status, updated_at = :at WHERE id = :id')
            ->execute(['status' => $status, 'at' => date('Y-m-d H:i:s'), 'id' => $id]);
    }

    public function markNotified(int $id): void
    {
        $this->db->prepare('UPDATE exam_sittings SET notified_at = :at WHERE id = :id')
            ->execute(['at' => date('Y-m-d H:i:s'), 'id' => $id]);
    }

    /** @return list<array<string,mixed>> sittings whose room is already taken in this window */
    public function roomConflicts(int $yearId, string $date, string $start, string $end, int $roomId, ?int $excludeId): array
    {
        $sql = "SELECT s.id, s.scheduled_date, s.start_time, s.end_time, e.name_en AS exam_en
                  FROM exam_sittings s JOIN exams e ON e.id = s.exam_id
                 WHERE s.academic_year_id = :year AND s.room_id = :room
                   AND s.scheduled_date = :date AND s.status <> 'cancelled'
                   AND s.start_time < :end AND s.end_time > :start";
        $params = ['year' => $yearId, 'room' => $roomId, 'date' => $date, 'start' => $start, 'end' => $end];
        if ($excludeId !== null) {
            $sql .= ' AND s.id <> :exclude';
            $params['exclude'] = $excludeId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> sittings this account already invigilates in this window */
    public function invigilatorConflicts(int $userId, string $date, string $start, string $end, ?int $excludeSittingId): array
    {
        $sql = "SELECT s.id, s.start_time, s.end_time, e.name_en AS exam_en
                  FROM exam_sitting_invigilators ei
                  JOIN exam_sittings s ON s.id = ei.sitting_id
                  JOIN exams e ON e.id = s.exam_id
                 WHERE ei.user_id = :user AND ei.removed_at IS NULL
                   AND s.scheduled_date = :date AND s.status <> 'cancelled'
                   AND s.start_time < :end AND s.end_time > :start";
        $params = ['user' => $userId, 'date' => $date, 'start' => $start, 'end' => $end];
        if ($excludeSittingId !== null) {
            $sql .= ' AND s.id <> :exclude';
            $params['exclude'] = $excludeSittingId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> other sittings this learner is already in that overlap */
    public function candidateConflicts(int $studentId, string $date, string $start, string $end, ?int $excludeSittingId): array
    {
        $sql = "SELECT s.id, s.start_time, s.end_time, e.name_en AS exam_en
                  FROM exam_sitting_candidates ec
                  JOIN exam_sittings s ON s.id = ec.sitting_id
                  JOIN exams e ON e.id = s.exam_id
                 WHERE ec.student_id = :student AND ec.status <> 'cancelled'
                   AND s.scheduled_date = :date AND s.status <> 'cancelled'
                   AND s.start_time < :end AND s.end_time > :start";
        $params = ['student' => $studentId, 'date' => $date, 'start' => $start, 'end' => $end];
        if ($excludeSittingId !== null) {
            $sql .= ' AND s.id <> :exclude';
            $params['exclude'] = $excludeSittingId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function candidates(int $sittingId): array
    {
        $stmt = $this->db->prepare(
            "SELECT ec.*, st.full_name, st.student_code
               FROM exam_sitting_candidates ec
               JOIN students st ON st.id = ec.student_id
              WHERE ec.sitting_id = :sitting
              ORDER BY CASE ec.status WHEN 'attended' THEN 0 WHEN 'absent' THEN 1 WHEN 'confirmed' THEN 2 WHEN 'invited' THEN 3 ELSE 4 END, st.full_name"
        );
        $stmt->execute(['sitting' => $sittingId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findCandidate(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM exam_sitting_candidates WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function candidateExists(int $sittingId, int $studentId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1 FROM exam_sitting_candidates WHERE sitting_id = :sitting AND student_id = :student LIMIT 1'
        );
        $stmt->execute(['sitting' => $sittingId, 'student' => $studentId]);

        return $stmt->fetchColumn() !== false;
    }

    public function candidateCount(int $sittingId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM exam_sitting_candidates WHERE sitting_id = :sitting AND status <> 'cancelled'"
        );
        $stmt->execute(['sitting' => $sittingId]);

        return (int) $stmt->fetchColumn();
    }

    /** @param array<string,mixed> $data */
    public function addCandidate(array $data): int
    {
        $this->db->prepare(
            'INSERT INTO exam_sitting_candidates
                (sitting_id, student_id, attempt_number, status, authorization_reference, notes, created_by, created_at, updated_at)
             VALUES
                (:sitting_id, :student_id, :attempt_number, :status, :authorization_reference, :notes, :created_by, :created_at, :updated_at)'
        )->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function markCandidate(int $id, string $status): void
    {
        $this->db->prepare('UPDATE exam_sitting_candidates SET status = :status, updated_at = :at WHERE id = :id')
            ->execute(['status' => $status, 'at' => date('Y-m-d H:i:s'), 'id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function invigilators(int $sittingId): array
    {
        $stmt = $this->db->prepare(
            'SELECT ei.*, u.full_name, u.username
               FROM exam_sitting_invigilators ei
               JOIN users u ON u.id = ei.user_id
              WHERE ei.sitting_id = :sitting
              ORDER BY ei.removed_at IS NOT NULL, CASE ei.role WHEN \'lead\' THEN 0 ELSE 1 END, u.full_name'
        );
        $stmt->execute(['sitting' => $sittingId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findInvigilator(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM exam_sitting_invigilators WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function activeInvigilator(int $sittingId, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM exam_sitting_invigilators
              WHERE sitting_id = :sitting AND user_id = :user AND removed_at IS NULL LIMIT 1'
        );
        $stmt->execute(['sitting' => $sittingId, 'user' => $userId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function addInvigilator(array $data): int
    {
        $this->db->prepare(
            'INSERT INTO exam_sitting_invigilators (sitting_id, user_id, role, assigned_by, assigned_at)
             VALUES (:sitting_id, :user_id, :role, :assigned_by, :assigned_at)'
        )->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function removeInvigilator(int $id, ?int $actorId): void
    {
        $this->db->prepare('UPDATE exam_sitting_invigilators SET removed_at = :at, removed_by = :by WHERE id = :id')
            ->execute(['at' => date('Y-m-d H:i:s'), 'by' => $actorId, 'id' => $id]);
    }

    public function activeLeadCount(int $sittingId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM exam_sitting_invigilators
              WHERE sitting_id = :sitting AND removed_at IS NULL AND role = 'lead'"
        );
        $stmt->execute(['sitting' => $sittingId]);

        return (int) $stmt->fetchColumn();
    }

    public function exam(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM exams WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function subjectExists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM subjects WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    public function classInYear(int $classId, int $yearId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM classes WHERE id = :id AND academic_year_id = :year');
        $stmt->execute(['id' => $classId, 'year' => $yearId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function room(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM rooms WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function activeRooms(): array
    {
        return $this->db->query('SELECT * FROM rooms WHERE is_active = 1 ORDER BY name_en')->fetchAll() ?: [];
    }

    public function studentByCode(string $code): ?array
    {
        $stmt = $this->db->prepare('SELECT id, full_name, student_code, status FROM students WHERE student_code = :code LIMIT 1');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** The learner's active class in one year, or null when not enrolled. */
    public function studentClassInYear(int $studentId, int $yearId): ?int
    {
        $stmt = $this->db->prepare(
            "SELECT class_id FROM student_enrollments
              WHERE student_id = :student AND academic_year_id = :year AND status = 'active'
              ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);
        $value = $stmt->fetchColumn();

        return $value === false || $value === null ? null : (int) $value;
    }

    /**
     * A replacement sitting must rest on an approved Article 10 opportunity
     * that has not already been used, or on a written authorisation reference
     * supplied by the examination office.
     */
    public function hasApprovedOpportunity(int $studentId, int $yearId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM baccalaureate_exception_cases
              WHERE student_id = :student AND academic_year_id = :year
                AND approval_status = 'approved'
                AND (second_opportunity_granted = TRUE OR case_type IN ('exceptional_absence', 'exam_illness', 'sudden_illness_exam'))
                AND second_opportunity_used_on IS NULL
              LIMIT 1"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);

        return $stmt->fetchColumn() !== false;
    }

    public function nextAttemptNumber(int $examId, int $studentId, ?int $subjectId): int
    {
        if ($subjectId === null) {
            $stmt = $this->db->prepare(
                'SELECT COALESCE(MAX(attempt_number), 1) FROM exam_attempts
                  WHERE exam_id = :exam AND student_id = :student'
            );
            $stmt->execute(['exam' => $examId, 'student' => $studentId]);

            return max(2, (int) $stmt->fetchColumn() + 1);
        }
        $stmt = $this->db->prepare(
            'SELECT COALESCE(MAX(attempt_number), 1) FROM exam_attempts
              WHERE exam_id = :exam AND student_id = :student AND subject_id = :subject'
        );
        $stmt->execute(['exam' => $examId, 'student' => $studentId, 'subject' => $subjectId]);

        return max(2, (int) $stmt->fetchColumn() + 1);
    }

    public function linkedStudentUser(int $studentId): ?int
    {
        $stmt = $this->db->prepare(
            "SELECT user_id FROM person_account_links
              WHERE person_type = 'student' AND person_id = :student AND unlinked_at IS NULL
              LIMIT 1"
        );
        $stmt->execute(['student' => $studentId]);
        $value = $stmt->fetchColumn();

        return $value === false ? null : (int) $value;
    }

    /** @return list<array<string,mixed>> */
    public function classesForYear(int $yearId): array
    {
        $stmt = $this->db->prepare(
            'SELECT c.id, c.name, g.name_en AS grade_en, g.name_ar AS grade_ar
               FROM classes c JOIN grades g ON g.id = c.grade_id
              WHERE c.academic_year_id = :year ORDER BY c.name'
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function activeUsers(): array
    {
        return $this->db->query(
            'SELECT u.id, u.full_name, u.username, r.name_en AS role_name
               FROM users u JOIN roles r ON r.id = u.role_id
              WHERE u.is_active = 1 ORDER BY u.full_name'
        )->fetchAll() ?: [];
    }

    public function userExists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE id = :id AND is_active = 1 LIMIT 1');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    /** @return list<array<string,mixed>> sittings a class or learner should see */
    public function upcomingForStudent(int $studentId, int $yearId): array
    {
        $stmt = $this->db->prepare(
            "SELECT s.*, e.name_en AS exam_en, e.name_ar AS exam_ar, r.name_en AS room_en, r.name_ar AS room_ar
               FROM exam_sitting_candidates ec
               JOIN exam_sittings s ON s.id = ec.sitting_id
               JOIN exams e ON e.id = s.exam_id
               LEFT JOIN rooms r ON r.id = s.room_id
              WHERE ec.student_id = :student AND s.academic_year_id = :year
                AND ec.status <> 'cancelled' AND s.status <> 'cancelled'
              ORDER BY s.scheduled_date, s.start_time"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }
}
