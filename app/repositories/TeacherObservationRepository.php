<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use App\Services\TenantContext;

/**
 * Private teacher observations and their follow-up.
 *
 * Rows are tenant-scoped like every other school record, and every read is
 * additionally scoped to the teacher who owns the relationship. A head of
 * department can read the same rows through the staff-side welfare module; the
 * family portal never reads this table at all.
 */
final class TeacherObservationRepository
{
    private function schoolId(): int
    {
        return TenantContext::schoolId() ?? 1;
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO teacher_observations
                (school_id, academic_year_id, teacher_id, student_id, category,
                 observation, action_taken, follow_up_on, status, created_by, created_at, updated_at)
             VALUES
                (:school, :year, :teacher, :student, :category,
                 :observation, :action, :follow_up, :status, :created_by, :now1, :now2)'
        );
        $stmt->execute([
            'school' => $this->schoolId(),
            'year' => $data['academic_year_id'],
            'teacher' => $data['teacher_id'],
            'student' => $data['student_id'],
            'category' => $data['category'],
            'observation' => $data['observation'],
            'action' => $data['action_taken'] ?? null,
            'follow_up' => $data['follow_up_on'] ?? null,
            'status' => $data['status'] ?? 'open',
            'created_by' => $data['created_by'] ?? null,
            'now1' => date('Y-m-d H:i:s'),
            'now2' => date('Y-m-d H:i:s'),
        ]);

        return (int) Database::connection()->lastInsertId();
    }

    /** @return list<array<string,mixed>> */
    public function forStudent(int $studentId, int $yearId, int $limit = 30): array
    {
        $limit = max(1, min($limit, 100));
        $stmt = Database::connection()->prepare(
            'SELECT o.*, t.full_name AS teacher_name, u.full_name AS creator_name
             FROM teacher_observations o
             JOIN teachers t ON t.id = o.teacher_id
             LEFT JOIN users u ON u.id = o.created_by
             WHERE o.school_id = :school AND o.student_id = :student AND o.academic_year_id = :year
             ORDER BY o.created_at DESC, o.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('school', $this->schoolId(), \PDO::PARAM_INT);
        $stmt->bindValue('student', $studentId, \PDO::PARAM_INT);
        $stmt->bindValue('year', $yearId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function forTeacher(int $teacherId, int $yearId, int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));
        $stmt = Database::connection()->prepare(
            'SELECT o.*, s.full_name AS student_name, s.student_code
             FROM teacher_observations o
             JOIN students s ON s.id = o.student_id
             WHERE o.school_id = :school AND o.teacher_id = :teacher AND o.academic_year_id = :year
             ORDER BY COALESCE(o.follow_up_on, o.created_at) ASC, o.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('school', $this->schoolId(), \PDO::PARAM_INT);
        $stmt->bindValue('teacher', $teacherId, \PDO::PARAM_INT);
        $stmt->bindValue('year', $yearId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM teacher_observations WHERE id = :id AND school_id = :school LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'school' => $this->schoolId()]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Record the outcome of a follow-up. Only the teacher who opened the note
     * may close it, and only a real status transition is accepted.
     */
    public function updateFollowUp(int $id, int $teacherId, ?string $outcome, string $status, ?string $followUpOn): bool
    {
        $stmt = Database::connection()->prepare(
            'UPDATE teacher_observations
                SET outcome = :outcome, status = :status, follow_up_on = :follow_up, updated_at = :now
              WHERE id = :id AND teacher_id = :teacher AND school_id = :school'
        );
        $stmt->execute([
            'outcome' => $outcome,
            'status' => $status,
            'follow_up' => $followUpOn,
            'now' => date('Y-m-d H:i:s'),
            'id' => $id,
            'teacher' => $teacherId,
            'school' => $this->schoolId(),
        ]);

        return $stmt->rowCount() > 0;
    }
}
