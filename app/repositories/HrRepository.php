<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class HrRepository
{
    public function allDepartments(): array
    {
        $stmt = Database::connection()->query('SELECT * FROM staff_departments ORDER BY name_en ASC');
        return $stmt->fetchAll() ?: [];
    }

    public function createDepartment(string $code, string $nameEn, string $nameAr): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('INSERT INTO staff_departments (code, name_en, name_ar) VALUES (:c, :en, :ar)');
        $stmt->execute(['c' => $code, 'en' => $nameEn, 'ar' => $nameAr]);
        return (int) $pdo->lastInsertId();
    }

    public function allDesignations(): array
    {
        $stmt = Database::connection()->query(
            'SELECT d.*, dept.name_en AS department_name_en, dept.name_ar AS department_name_ar
             FROM staff_designations d
             JOIN staff_departments dept ON dept.id = d.department_id
             ORDER BY d.title_en ASC'
        );
        return $stmt->fetchAll() ?: [];
    }

    public function createDesignation(int $departmentId, string $titleEn, string $titleAr): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO staff_designations (department_id, title_en, title_ar) VALUES (:dept, :en, :ar)'
        );
        $stmt->execute(['dept' => $departmentId, 'en' => $titleEn, 'ar' => $titleAr]);
        return (int) $pdo->lastInsertId();
    }

    public function allLeaves(?string $status = null): array
    {
        $sql = 'SELECT l.*, t.full_name AS teacher_name, t.teacher_code, t.phone AS teacher_phone,
                       u.full_name AS approved_by_name, y.label AS year_label
                FROM staff_leaves l
                JOIN teachers t ON t.id = l.teacher_id
                LEFT JOIN users u ON u.id = l.approved_by
                LEFT JOIN academic_years y ON y.id = l.academic_year_id';
        $params = [];
        if ($status !== null) {
            $sql .= ' WHERE l.status = :status';
            $params['status'] = $status;
        }
        $sql .= ' ORDER BY l.created_at DESC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }

    public function findLeave(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.*, t.full_name AS teacher_name
               FROM staff_leaves l
               JOIN teachers t ON t.id = l.teacher_id
              WHERE l.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createLeave(array $data): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO staff_leaves (
                teacher_id, academic_year_id, leave_type, start_date, end_date, days_count, reason, status, created_at
             ) VALUES (
                :t_id, :year, :type, :s_date, :e_date, :days, :reason, :status, :now
             )'
        );
        $stmt->execute([
            't_id'   => $data['teacher_id'],
            'year'   => $data['academic_year_id'] ?? null,
            'type'   => $data['leave_type'] ?? 'annual',
            's_date' => $data['start_date'],
            'e_date' => $data['end_date'],
            'days'   => $data['days_count'] ?? null,
            'reason' => $data['reason'],
            'status' => 'pending',
            'now'    => date('Y-m-d H:i:s'),
        ]);
        return (int) $pdo->lastInsertId();
    }

    /** An overlapping request for the same teacher cannot be pending twice. */
    public function hasOverlappingLeave(int $teacherId, string $start, string $end, ?int $excludeId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM staff_leaves
                 WHERE teacher_id = :tid
                   AND status IN ('pending','approved')
                   AND start_date <= :end AND end_date >= :start";
        $params = ['tid' => $teacherId, 'start' => $start, 'end' => $end];
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude';
            $params['exclude'] = $excludeId;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function entitlement(int $teacherId, int $yearId, string $type): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM staff_leave_entitlements
              WHERE teacher_id = :tid AND academic_year_id = :year AND leave_type = :type'
        );
        $stmt->execute(['tid' => $teacherId, 'year' => $yearId, 'type' => $type]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function upsertEntitlement(int $teacherId, int $yearId, string $type, float $days, ?int $actorId): void
    {
        $pdo = Database::connection();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
            $stmt = $pdo->prepare(
                'INSERT INTO staff_leave_entitlements
                    (teacher_id, academic_year_id, leave_type, entitled_days, set_by, created_at, updated_at)
                 VALUES (:tid, :year, :type, :days, :actor, NOW(), NOW())
                 ON CONFLICT (teacher_id, academic_year_id, leave_type)
                 DO UPDATE SET entitled_days = EXCLUDED.entitled_days, set_by = EXCLUDED.set_by, updated_at = NOW()'
            );
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO staff_leave_entitlements
                    (teacher_id, academic_year_id, leave_type, entitled_days, set_by, created_at, updated_at)
                 VALUES (:tid, :year, :type, :days, :actor, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE entitled_days = VALUES(entitled_days), set_by = VALUES(set_by), updated_at = NOW()'
            );
        }
        $stmt->execute(['tid' => $teacherId, 'year' => $yearId, 'type' => $type, 'days' => $days, 'actor' => $actorId]);
    }

    /** Approved days already drawn for one staff member/year/type. */
    public function approvedDays(int $teacherId, int $yearId, string $type, ?int $excludeId = null): float
    {
        $sql = "SELECT COALESCE(SUM(days_count), 0) FROM staff_leaves
                 WHERE teacher_id = :tid AND academic_year_id = :year
                   AND leave_type = :type AND status = 'approved'";
        $params = ['tid' => $teacherId, 'year' => $yearId, 'type' => $type];
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude';
            $params['exclude'] = $excludeId;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return (float) $stmt->fetchColumn();
    }

    /** @return array<int, array<string, array<string,mixed>>> teacher_id => type => entitlement */
    public function entitlementsForYear(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM staff_leave_entitlements WHERE academic_year_id = :year'
        );
        $stmt->execute(['year' => $yearId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['teacher_id']][(string) $row['leave_type']] = $row;
        }

        return $out;
    }

    /**
     * Approve or reject a leave request.
     *
     * Only a pending request may be decided, and only to approved/rejected.
     * Without the status predicate, an already-approved leave could be
     * flipped to rejected (or re-approved by a different manager) and the
     * HR record would silently lose the first decision.
     *
     * @return bool true when a pending request was actually decided
     */
    public function updateLeaveStatus(int $id, string $status, int $approvedBy, ?string $notes = null): bool
    {
        if (!in_array($status, ['approved', 'rejected'], true)) {
            return false;
        }

        $stmt = Database::connection()->prepare(
            "UPDATE staff_leaves
             SET status = :status, approved_by = :approver, action_notes = :notes, decided_at = NOW()
             WHERE id = :id AND status = 'pending'"
        );
        $stmt->execute([
            'status'   => $status,
            'approver' => $approvedBy,
            'notes'    => $notes,
            'id'       => $id,
        ]);

        return $stmt->rowCount() > 0;
    }
}
