<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Attendance policy rules and learner overrides (REQ-5.4 / 28.C).
 * Rules are added, deactivated and approved; overrides are revoked. Nothing
 * in this table is deleted.
 */
final class AttendancePolicyRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return list<array<string,mixed>> */
    public function rules(): array
    {
        return $this->db->query(
            "SELECT r.*, y.label AS year_label,
                    g.name_en AS grade_en, g.name_ar AS grade_ar,
                    u.full_name AS approver_name
               FROM attendance_policy_rules r
               LEFT JOIN academic_years y ON y.id = r.academic_year_id
               LEFT JOIN grades g ON g.id = r.grade_id
               LEFT JOIN users u ON u.id = r.approved_by
              ORDER BY r.is_active DESC, r.effective_from DESC, r.id DESC"
        )->fetchAll() ?: [];
    }

    public function findRule(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM attendance_policy_rules WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function findRuleByCode(string $code): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM attendance_policy_rules WHERE code = :code');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function createRule(array $data): int
    {
        try {
            $this->db->prepare(
                'INSERT INTO attendance_policy_rules
                    (code, name_en, name_ar, academic_year_id, grade_id, track,
                     threshold_percent, excused_treatment, late_treatment, enforcement,
                     effective_from, effective_to, is_active, notes, created_by, created_at, updated_at)
                 VALUES
                    (:code, :name_en, :name_ar, :academic_year_id, :grade_id, :track,
                     :threshold_percent, :excused_treatment, :late_treatment, :enforcement,
                     :effective_from, :effective_to, :is_active, :notes, :created_by, :created_at, :updated_at)'
            )->execute($data);
        } catch (PDOException $e) {
            if (in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                throw new RuntimeException('code_taken');
            }
            throw $e;
        }

        return (int) $this->db->lastInsertId();
    }

    public function setRuleActive(int $id, bool $active): void
    {
        $this->db->prepare('UPDATE attendance_policy_rules SET is_active = :active, updated_at = :at WHERE id = :id')
            ->execute(['active' => $active ? 1 : 0, 'at' => date('Y-m-d H:i:s'), 'id' => $id]);
    }

    public function approveRule(int $id, int $approverId): void
    {
        $this->db->prepare(
            "UPDATE attendance_policy_rules
                SET enforcement = 'enforced', approved_by = :by, approved_at = :at, updated_at = :updated
              WHERE id = :id"
        )->execute(['by' => $approverId, 'at' => date('Y-m-d H:i:s'), 'updated' => date('Y-m-d H:i:s'), 'id' => $id]);
    }

    public function revertRuleToAdvisory(int $id): void
    {
        $this->db->prepare(
            "UPDATE attendance_policy_rules
                SET enforcement = 'advisory', approved_by = NULL, approved_at = NULL, updated_at = :at
              WHERE id = :id"
        )->execute(['at' => date('Y-m-d H:i:s'), 'id' => $id]);
    }

    /**
     * Every active rule that could apply to this learner on this date. The
     * scope match and specificity ranking happen in the service so the rule
     * set stays readable; only the effective window is filtered in SQL.
     *
     * @return list<array<string,mixed>>
     */
    public function applicableRules(string $date): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM attendance_policy_rules
              WHERE is_active = TRUE
                AND effective_from <= :on
                AND (effective_to IS NULL OR effective_to >= :on2)
              ORDER BY effective_from DESC, id DESC'
        );
        $stmt->execute(['on' => $date, 'on2' => $date]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function overrides(): array
    {
        return $this->db->query(
            'SELECT o.*, s.full_name, s.student_code, y.label AS year_label, u.full_name AS approver_name
               FROM attendance_policy_overrides o
               JOIN students s ON s.id = o.student_id
               JOIN academic_years y ON y.id = o.academic_year_id
               LEFT JOIN users u ON u.id = o.approved_by
              ORDER BY o.revoked_at IS NOT NULL, o.effective_from DESC, o.id DESC'
        )->fetchAll() ?: [];
    }

    public function findOverride(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM attendance_policy_overrides WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function activeOverride(int $studentId, int $yearId, string $date): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM attendance_policy_overrides
              WHERE student_id = :student AND academic_year_id = :year
                AND revoked_at IS NULL
                AND effective_from <= :on AND (effective_to IS NULL OR effective_to >= :on2)
              ORDER BY effective_from DESC, id DESC LIMIT 1'
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId, 'on' => $date, 'on2' => $date]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function createOverride(array $data): int
    {
        $this->db->prepare(
            'INSERT INTO attendance_policy_overrides
                (student_id, academic_year_id, threshold_percent, reason,
                 effective_from, effective_to, approved_by, approved_at, created_at, updated_at)
             VALUES
                (:student_id, :academic_year_id, :threshold_percent, :reason,
                 :effective_from, :effective_to, :approved_by, :approved_at, :created_at, :updated_at)'
        )->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function revokeOverride(int $id, string $reason, ?int $actorId): void
    {
        $this->db->prepare(
            'UPDATE attendance_policy_overrides
                SET revoked_at = :at, revoked_by = :by, revocation_reason = :reason, updated_at = :updated
              WHERE id = :id'
        )->execute(['at' => date('Y-m-d H:i:s'), 'by' => $actorId, 'reason' => $reason, 'updated' => date('Y-m-d H:i:s'), 'id' => $id]);
    }

    /**
     * The learner's grade and track for one year, resolved from the active
     * enrolment and its class -- the same source of truth the rest of the
     * academic modules use.
     *
     * @return array{class_id:?int,grade_id:?int,track:?string}|null
     */
    public function studentContext(int $studentId, int $yearId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT e.class_id, e.academic_track, c.grade_id
               FROM student_enrollments e
               LEFT JOIN classes c ON c.id = e.class_id
              WHERE e.student_id = :student AND e.academic_year_id = :year AND e.status = 'active'
              ORDER BY e.id DESC LIMIT 1"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        return [
            'class_id' => $row['class_id'] === null ? null : (int) $row['class_id'],
            'grade_id' => $row['grade_id'] === null ? null : (int) $row['grade_id'],
            'track' => $row['academic_track'] === null || $row['academic_track'] === '' ? null : (string) $row['academic_track'],
        ];
    }

    /** @return list<array{student_id:int,class_id:?int,grade_id:?int,track:?string}> */
    public function enrolledContexts(int $yearId): array
    {
        $stmt = $this->db->prepare(
            "SELECT e.student_id, e.class_id, e.academic_track, c.grade_id,
                    s.full_name, s.student_code
               FROM student_enrollments e
               LEFT JOIN classes c ON c.id = e.class_id
               JOIN students s ON s.id = e.student_id
              WHERE e.academic_year_id = :year AND e.status = 'active'
              ORDER BY s.full_name"
        );
        $stmt->execute(['year' => $yearId]);
        $rows = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $rows[] = [
                'student_id' => (int) $row['student_id'],
                'class_id' => $row['class_id'] === null ? null : (int) $row['class_id'],
                'grade_id' => $row['grade_id'] === null ? null : (int) $row['grade_id'],
                'track' => $row['academic_track'] === null || $row['academic_track'] === '' ? null : (string) $row['academic_track'],
                'full_name' => (string) $row['full_name'],
                'student_code' => (string) $row['student_code'],
            ];
        }

        return $rows;
    }

    public function studentByCode(string $code): ?array
    {
        $stmt = $this->db->prepare('SELECT id, full_name, student_code FROM students WHERE student_code = :code LIMIT 1');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function years(): array
    {
        return $this->db->query('SELECT id, label, is_active FROM academic_years ORDER BY start_date DESC')->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function grades(): array
    {
        return $this->db->query('SELECT id, name_en, name_ar FROM grades ORDER BY sort_order, id')->fetchAll() ?: [];
    }

    public function yearExists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM academic_years WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    public function gradeExists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM grades WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }
}
