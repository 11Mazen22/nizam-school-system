<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * REQ-6.2 -- the exit end of the learner lifecycle.
 *
 * An exit row is never deleted. Reversing an exit stamps it and keeps the
 * original reason, so the school can still say why a learner left and who
 * corrected the record.
 */
final class StudentExitRepository
{
    public const TYPES = ['graduated', 'transferred', 'withdrawn', 'other'];

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT e.*, s.full_name, s.student_code,
                    u.full_name AS recorded_by_name, r.full_name AS reversed_by_name
               FROM student_exits e
               JOIN students s ON s.id = e.student_id
               LEFT JOIN users u ON u.id = e.recorded_by
               LEFT JOIN users r ON r.id = e.reversed_by
              WHERE e.id = :id'
        );
        $stmt->execute(['id' => $id]);

        return $stmt->fetch() ?: null;
    }

    public function openForStudent(int $studentId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM student_exits
              WHERE student_id = :student AND reversed_at IS NULL
              ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['student' => $studentId]);

        return $stmt->fetch() ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function forStudent(int $studentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT e.*, u.full_name AS recorded_by_name
               FROM student_exits e
               LEFT JOIN users u ON u.id = e.recorded_by
              WHERE e.student_id = :student
              ORDER BY e.created_at DESC, e.id DESC'
        );
        $stmt->execute(['student' => $studentId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Every unreversed exit, newest first. This is the register the school reads
     * when a file is requested and when the alumni list is built.
     *
     * @return list<array<string,mixed>>
     */
    public function register(string $type = '', int $yearId = 0): array
    {
        $sql = 'SELECT e.*, s.full_name, s.student_code, y.label AS year_label,
                       u.full_name AS recorded_by_name
                  FROM student_exits e
                  JOIN students s ON s.id = e.student_id
                  LEFT JOIN academic_years y ON y.id = e.academic_year_id
                  LEFT JOIN users u ON u.id = e.recorded_by
                 WHERE e.reversed_at IS NULL';
        $params = [];
        if ($type !== '' && in_array($type, self::TYPES, true)) {
            $sql .= ' AND e.exit_type = :type';
            $params['type'] = $type;
        }
        if ($yearId > 0) {
            $sql .= ' AND e.academic_year_id = :year';
            $params['year'] = $yearId;
        }
        $sql .= ' ORDER BY e.exit_date DESC, e.id DESC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function alumni(string $term = ''): array
    {
        $sql = 'SELECT e.*, s.full_name, s.student_code, y.label AS year_label
                  FROM student_exits e
                  JOIN students s ON s.id = e.student_id
                  LEFT JOIN academic_years y ON y.id = e.academic_year_id
                 WHERE e.reversed_at IS NULL
                   AND e.exit_type = \'graduated\'';
        $params = [];
        if (trim($term) !== '') {
            $sql .= ' AND (s.full_name LIKE :term OR s.student_code LIKE :term2)';
            $params['term'] = '%' . trim($term) . '%';
            $params['term2'] = '%' . trim($term) . '%';
        }
        $sql .= ' ORDER BY e.exit_date DESC, e.id DESC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO student_exits
                (student_id, exit_type, exit_date, destination, reason,
                 academic_year_id, recorded_by, created_at)
             VALUES (:student, :type, :date, :destination, :reason, :year, :actor, :at)'
        );
        $stmt->execute([
            'student' => $data['student_id'],
            'type' => $data['exit_type'],
            'date' => $data['exit_date'],
            'destination' => $data['destination'],
            'reason' => $data['reason'],
            'year' => $data['academic_year_id'],
            'actor' => $data['recorded_by'],
            'at' => $data['now'],
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function reverse(int $id, string $reason, int $actorId, string $at): void
    {
        $stmt = $this->db->prepare(
            'UPDATE student_exits
                SET reversed_at = :at, reversed_by = :actor, reverse_reason = :reason
              WHERE id = :id AND reversed_at IS NULL'
        );
        $stmt->execute(['at' => $at, 'actor' => $actorId, 'reason' => $reason, 'id' => $id]);
    }

    /**
     * Counts for the exit screen: exits this year by type, plus alumni total.
     *
     * @return array<string,int>
     */
    public function summary(int $yearId): array
    {
        $out = ['total' => 0, 'alumni' => 0];
        foreach (self::TYPES as $type) {
            $out[$type] = 0;
        }

        $stmt = $this->db->prepare(
            'SELECT exit_type, COUNT(*) AS n FROM student_exits
              WHERE reversed_at IS NULL AND academic_year_id = :year
              GROUP BY exit_type'
        );
        $stmt->execute(['year' => $yearId]);
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $out[(string) $row['exit_type']] = (int) $row['n'];
            $out['total'] += (int) $row['n'];
        }

        $out['alumni'] = (int) $this->db->query(
            "SELECT COUNT(*) FROM student_exits WHERE reversed_at IS NULL AND exit_type = 'graduated'"
        )->fetchColumn();

        return $out;
    }
}
