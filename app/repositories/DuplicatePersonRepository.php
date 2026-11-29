<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

/**
 * REQ-6.4 -- read-only person index for duplicate detection.
 *
 * The report reads the identifiers the school already stores; it never writes
 * and never merges. Matching itself is done in DuplicatePersonService so the
 * normalisation rules live in one place.
 */
final class DuplicatePersonRepository
{
    /** @return list<array<string,mixed>> */
    public function students(): array
    {
        $stmt = Database::connection()->query(
            "SELECT id, student_code AS code, full_name, national_id, phone, date_of_birth
               FROM students
              WHERE status = 'active'"
        );

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function guardians(): array
    {
        $stmt = Database::connection()->query(
            'SELECT id, NULL AS code, full_name, national_id, phone, email, NULL AS date_of_birth
               FROM guardians'
        );

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function teachers(): array
    {
        $stmt = Database::connection()->query(
            "SELECT id, teacher_code AS code, full_name, NULL AS national_id, phone, email, NULL AS date_of_birth
               FROM teachers
              WHERE status = 'active'"
        );

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function users(): array
    {
        $stmt = Database::connection()->query(
            "SELECT id, username AS code, full_name, NULL AS national_id, NULL AS phone, email, NULL AS date_of_birth
               FROM users
              WHERE is_active = 1"
        );

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Active students whose exact date of birth equals the candidate's. Used
     * for the "possible duplicate" guard at admission, where the name is only
     * evidence when it is paired with the date of birth.
     *
     * @return list<array<string,mixed>>
     */
    public function studentsBornOn(string $dateOfBirth): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT id, student_code AS code, full_name, national_id, phone, date_of_birth
               FROM students
              WHERE status = 'active' AND date_of_birth = :dob"
        );
        $stmt->execute(['dob' => $dateOfBirth]);

        return $stmt->fetchAll() ?: [];
    }
}
