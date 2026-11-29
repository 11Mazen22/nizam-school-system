<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

/**
 * Nizam -- Baccalaureate track changes (Decision 150/2026, Articles 6 and 9).
 *
 * Reads the learner's current enrolment and the candidate classes for the same
 * grade, and appends the change to an immutable history table.
 */
final class TrackChangeRepository
{
    /** @return array<string,mixed>|null */
    public function context(int $studentId, int $yearId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT e.id AS enrollment_id, e.class_id, e.academic_year_id,
                    c.name AS class_name, c.pathway_ar, c.grade_id, g.sort_order AS grade_level,
                    g.name_ar AS grade_ar, g.name_en AS grade_en,
                    s.full_name, s.student_code,
                    COALESCE(s.inclusion_category, \'none\') AS inclusion_category,
                    es.code AS stage_code
               FROM student_enrollments e
               JOIN classes c ON c.id = e.class_id
               JOIN grades g ON g.id = c.grade_id
               JOIN students s ON s.id = e.student_id
               LEFT JOIN educational_stages es ON es.id = g.stage_id
              WHERE e.student_id = :student AND e.academic_year_id = :year
                AND e.status = \'active\'
              ORDER BY e.id DESC LIMIT 1'
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function candidateClasses(int $yearId, int $gradeId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.name, c.pathway_ar
               FROM classes c
              WHERE c.academic_year_id = :year AND c.grade_id = :grade AND c.is_active = 1
              ORDER BY c.name ASC'
        );
        $stmt->execute(['year' => $yearId, 'grade' => $gradeId]);
        return $stmt->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function history(int $studentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT t.*, u.full_name AS changed_by_name,
                    fy.label AS year_label, fc.name AS from_class_name, tc.name AS to_class_name
               FROM student_track_changes t
               JOIN academic_years fy ON fy.id = t.academic_year_id
               JOIN classes fc ON fc.id = t.from_class_id
               JOIN classes tc ON tc.id = t.to_class_id
               LEFT JOIN users u ON u.id = t.changed_by
              WHERE t.student_id = :student
              ORDER BY t.changed_on DESC, t.id DESC'
        );
        $stmt->execute(['student' => $studentId]);
        return $stmt->fetchAll();
    }

    public function moveEnrollment(int $studentId, int $yearId, int $classId): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE student_enrollments
                SET class_id = :class, academic_track = 'BACCALAUREATE'
              WHERE student_id = :student AND academic_year_id = :year AND status = 'active'"
        );
        $stmt->execute(['class' => $classId, 'student' => $studentId, 'year' => $yearId]);
    }

    public function record(
        int $studentId,
        int $yearId,
        int $fromClassId,
        int $toClassId,
        string $fromPathway,
        string $toPathway,
        string $prerequisites,
        string $evidence,
        string $reason,
        string $changedOn,
        ?int $actorId
    ): int {
        $stmt = Database::connection()->prepare(
            'INSERT INTO student_track_changes
                (student_id, academic_year_id, from_class_id, to_class_id,
                 from_pathway_code, to_pathway_code, prerequisite_subjects,
                 prerequisite_evidence, reason, changed_on, changed_by)
             VALUES
                (:student, :year, :from_class, :to_class, :from_pathway, :to_pathway,
                 :prerequisites, :evidence, :reason, :changed_on, :actor)'
        );
        $stmt->execute([
            'student' => $studentId,
            'year' => $yearId,
            'from_class' => $fromClassId,
            'to_class' => $toClassId,
            'from_pathway' => $fromPathway,
            'to_pathway' => $toPathway,
            'prerequisites' => $prerequisites,
            'evidence' => $evidence,
            'reason' => $reason,
            'changed_on' => $changedOn,
            'actor' => $actorId,
        ]);
        return (int) Database::connection()->lastInsertId();
    }
}
