<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use App\Services\IdPattern;

final class TeacherRepository
{
    /** @return array<int, array<string, mixed>> */
    private function schoolId(): int
    {
        return \App\Services\TenantContext::schoolId() ?? 1;
    }

    public function all(string $status = 'active', string $religion = ''): array
    {
        $sql = 'SELECT * FROM teachers WHERE status = :status AND school_id = :school';
        if ($religion !== '') {
            $sql .= ' AND religion = :religion';
        }
        $sql .= ' ORDER BY full_name ASC';
        $stmt = Database::connection()->prepare($sql);
        $params = ['status' => $status, 'school' => $this->schoolId()];
        if ($religion !== '') {
            $params['religion'] = $religion;
        }
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> case-insensitive full_name search, list screen's search box */
    public function search(string $term, string $status = 'active', string $religion = ''): array
    {
        $sql = 'SELECT * FROM teachers WHERE status = :status AND school_id = :school AND full_name LIKE :term';
        if ($religion !== '') {
            $sql .= ' AND religion = :religion';
        }
        $sql .= ' ORDER BY full_name ASC';
        $stmt = Database::connection()->prepare($sql);
        $params = ['status' => $status, 'school' => $this->schoolId(), 'term' => '%' . $term . '%'];
        if ($religion !== '') {
            $params['religion'] = $religion;
        }
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM teachers WHERE id = :id AND school_id = :school'
        );
        $stmt->execute(['id' => $id, 'school' => $this->schoolId()]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * REQ-3.2: the explicit identity link is authoritative. The legacy
     * username/e-mail convention is still read when no link exists, so an
     * install that has not been reconciled yet keeps working.
     */
    public function findForUser(int $userId): ?array
    {
        $link = (new PersonAccountLinkRepository())->activeLink($userId, 'teacher');
        if ($link !== null) {
            $teacher = $this->find((int) $link['person_id']);

            return $teacher !== null && (string) ($teacher['status'] ?? '') === 'active' ? $teacher : null;
        }

        return $this->findForPortalUser($userId);
    }

    /**
     * Resolve the teacher identity behind a portal login. Teacher code is the
     * strongest existing identifier; a matching non-empty email is the safe
     * fallback for older schools that created accounts before using codes as
     * usernames. No "first teacher" fallback is permitted.
     */
    public function findForPortalUser(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            // Legacy accounts created before multi-school carry no school_id;
            // TenantContext treats a non-operator without one as school 1, so
            // identity resolution must read the same rule. A platform operator
            // never resolves to a teacher.
            "SELECT t.*
             FROM users u
             JOIN teachers t ON t.teacher_code = u.username
                OR (u.email IS NOT NULL AND u.email <> '' AND t.email IS NOT NULL AND LOWER(t.email) = LOWER(u.email))
             WHERE u.id = :user AND t.status = 'active'
               AND t.school_id = COALESCE(u.school_id, 1)
               AND COALESCE(u.is_platform_admin, 0) = 0
             ORDER BY CASE WHEN t.teacher_code = u.username THEN 0 ELSE 1 END, t.id ASC
             LIMIT 1"
        );
        $stmt->execute(['user' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** §O-7: insert first, then assign the code from the row's own id -- never a precomputed MAX+1. */
    public function create(string $fullName, ?string $phone, ?string $email, string $codePattern, ?string $religion = null): int
    {
        $pdo = Database::connection();
        // Placeholder code, immediately overwritten below once the real id exists (§O-7).
        // Database::insert, not lastInsertId(): the PostgreSQL sync_capture
        // trigger on teachers corrupts the session's lastval().
        $id = Database::insert(
            $pdo,
            'INSERT INTO teachers (school_id, teacher_code, full_name, phone, email, religion, status)
             VALUES (:school, :code, :name, :phone, :email, :religion, \'active\')',
            [
                'school' => $this->schoolId(), 'code' => '', 'name' => $fullName,
                'phone' => $phone, 'email' => $email, 'religion' => $religion,
            ]
        );

        $code = IdPattern::render($codePattern, $id);
        $update = $pdo->prepare('UPDATE teachers SET teacher_code = :code WHERE id = :id');
        $update->execute(['code' => $code, 'id' => $id]);

        return $id;
    }

    public function update(int $id, string $fullName, ?string $phone, ?string $email, ?string $religion = null): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE teachers SET full_name = :name, phone = :phone, email = :email, religion = :religion WHERE id = :id'
        );
        $stmt->execute(['name' => $fullName, 'phone' => $phone, 'email' => $email, 'religion' => $religion, 'id' => $id]);
    }

    public function setStatus(int $id, string $status): void
    {
        $stmt = Database::connection()->prepare('UPDATE teachers SET status = :status WHERE id = :id');
        $stmt->execute(['status' => $status, 'id' => $id]);
    }

    /** Decision #11 photo storage -- a separate, orthogonal write from update(), matching setStatus()'s own single-column pattern. */
    public function updatePhoto(int $id, ?string $photoPath): void
    {
        $stmt = Database::connection()->prepare('UPDATE teachers SET photo_path = :photo WHERE id = :id');
        $stmt->execute(['photo' => $photoPath, 'id' => $id]);
    }

    /** True if this teacher has any active assignment in the given year (§I.8 archive-cascade check). */
    public function hasActiveAssignmentInYear(int $teacherId, int $academicYearId): bool
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM teacher_assignments
             WHERE teacher_id = :tid AND academic_year_id = :year AND status = 'active'"
        );
        $stmt->execute(['tid' => $teacherId, 'year' => $academicYearId]);
        return ((int) $stmt->fetchColumn()) > 0;
    }
}
