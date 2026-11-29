<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Student reflection persistence. Reflections are append-only: there is no
 * update or delete method here on purpose.
 */
final class ReflectionRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return list<array<string,mixed>> */
    public function forStudent(int $studentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, y.label AS year_label
             FROM student_reflections r
             LEFT JOIN academic_years y ON y.id = r.academic_year_id
             WHERE r.student_id = :student
             ORDER BY r.created_at DESC, r.id DESC'
        );
        $stmt->execute(['student' => $studentId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function shared(): array
    {
        $stmt = $this->db->query(
            "SELECT r.*, s.full_name AS student_name, s.student_code,
                    y.label AS year_label
             FROM student_reflections r
             JOIN students s ON s.id = r.student_id
             LEFT JOIN academic_years y ON y.id = r.academic_year_id
             WHERE r.share_with_tutor = 1
             ORDER BY r.created_at DESC, r.id DESC"
        );

        return $stmt->fetchAll() ?: [];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, s.full_name AS student_name, s.student_code
             FROM student_reflections r
             JOIN students s ON s.id = r.student_id
             WHERE r.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO student_reflections
               (student_id, academic_year_id, title, body, share_with_tutor, created_by, created_at)
             VALUES
               (:student_id, :academic_year_id, :title, :body, :share_with_tutor, :created_by, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /** @return array{total:int,shared:int,students:int} */
    public function summary(): array
    {
        return [
            'total' => (int) $this->db->query('SELECT COUNT(*) FROM student_reflections')->fetchColumn(),
            'shared' => (int) $this->db->query('SELECT COUNT(*) FROM student_reflections WHERE share_with_tutor = 1')->fetchColumn(),
            'students' => (int) $this->db->query('SELECT COUNT(DISTINCT student_id) FROM student_reflections')->fetchColumn(),
        ];
    }
}
