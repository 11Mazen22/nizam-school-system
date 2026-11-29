<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Persisted academic calculation snapshots (migration 092).
 *
 * One row is the complete evidence for one issued calculation: the policy that
 * was in force, the raw inputs, and the answer that was printed. The repository
 * stores and returns those bytes unchanged; interpreting and replaying them is
 * the service's job.
 */
final class AcademicSnapshotRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM academic_calculation_snapshots WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * The snapshot for exactly this policy version, if it was already recorded.
     * This is the idempotency check: re-printing a report under the same policy
     * must not append a duplicate row.
     */
    public function findByPolicy(int $studentId, int $yearId, string $documentKey, string $policyVersion): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM academic_calculation_snapshots
              WHERE student_id = :student
                AND academic_year_id = :year
                AND document_key = :document
                AND policy_version = :version'
        );
        $stmt->execute([
            'student' => $studentId,
            'year' => $yearId,
            'document' => $documentKey,
            'version' => $policyVersion,
        ]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $row */
    public function insert(array $row): int
    {
        $sql = 'INSERT INTO academic_calculation_snapshots
                    (student_id, academic_year_id, document_key, policy_version, rules_version,
                     scale_id, policy_json, inputs_json, subjects_json,
                     overall_percentage, overall_band, overall_gpa, overall_passing)
                VALUES
                    (:student, :year, :document, :version, :rules,
                     :scale, :policy, :inputs, :subjects,
                     :percentage, :band, :gpa, :passing)';

        $driver = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $passing = $row['overall_passing'] === null ? null : dbBool($row['overall_passing']);

        $params = [
            'student' => (int) $row['student_id'],
            'year' => (int) $row['academic_year_id'],
            'document' => (string) $row['document_key'],
            'version' => (string) $row['policy_version'],
            'rules' => (int) $row['rules_version'],
            'scale' => $row['scale_id'] !== null ? (int) $row['scale_id'] : null,
            'policy' => (string) $row['policy_json'],
            'inputs' => (string) $row['inputs_json'],
            'subjects' => (string) $row['subjects_json'],
            'percentage' => $row['overall_percentage'],
            'band' => $row['overall_band'],
            'gpa' => $row['overall_gpa'],
            // MySQL has no boolean type: 1/0. PostgreSQL rejects an int bound
            // to BOOLEAN, so the driver decides the representation.
            'passing' => $passing === null ? null : ($driver === 'pgsql' ? $passing : ($passing ? 1 : 0)),
        ];

        if ($driver === 'pgsql') {
            $stmt = $this->db->prepare($sql . ' RETURNING id');
            $stmt->execute($params);

            return (int) $stmt->fetchColumn();
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return (int) $this->db->lastInsertId();
    }

    /**
     * The newest snapshots, with the student and year joined for display. The
     * service replays each one when this is used on the grading settings page.
     *
     * @return list<array<string,mixed>>
     */
    public function recent(int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $stmt = $this->db->prepare(
            'SELECT c.*, s.full_name AS student_name, s.student_code, y.label AS year_label
               FROM academic_calculation_snapshots c
               JOIN students s ON s.id = c.student_id
               JOIN academic_years y ON y.id = c.academic_year_id
              ORDER BY c.created_at DESC, c.id DESC
              LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function forStudent(int $studentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, y.label AS year_label
               FROM academic_calculation_snapshots c
               JOIN academic_years y ON y.id = c.academic_year_id
              WHERE c.student_id = :student
              ORDER BY c.created_at DESC, c.id DESC'
        );
        $stmt->execute(['student' => $studentId]);

        return $stmt->fetchAll();
    }

    public function countForStudent(int $studentId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM academic_calculation_snapshots WHERE student_id = :student');
        $stmt->execute(['student' => $studentId]);

        return (int) $stmt->fetchColumn();
    }
}
