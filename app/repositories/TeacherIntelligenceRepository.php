<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use App\Services\TenantContext;

/**
 * Reads for the teacher intelligence layer.
 *
 * Each method answers one question about the teacher's own classes. The
 * service composes them; this class never decides what "needs attention"
 * means, so the rule stays in one testable place.
 */
final class TeacherIntelligenceRepository
{
    /** @return list<array<string,mixed>> */
    public function assignments(int $teacherId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT ta.class_id, ta.subject_id, ta.weekly_periods,
                    c.name AS class_name, s.name_en AS subject_en, s.name_ar AS subject_ar
             FROM teacher_assignments ta
             JOIN classes c ON c.id = ta.class_id
             JOIN subjects s ON s.id = ta.subject_id
             WHERE ta.teacher_id = :teacher AND ta.academic_year_id = :year AND ta.status = 'active'
             ORDER BY c.name ASC, s.name_en ASC"
        );
        $stmt->execute(['teacher' => $teacherId, 'year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * The learners genuinely enrolled in this teacher's classes this year.
     *
     * @return list<array<string,mixed>>
     */
    public function roster(int $teacherId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT DISTINCT s.id AS student_id, s.student_code, s.full_name,
                    e.class_id, c.name AS class_name, g.name_en AS grade_name_en, g.name_ar AS grade_name_ar
             FROM teacher_assignments ta
             JOIN student_enrollments e
                  ON e.class_id = ta.class_id AND e.academic_year_id = ta.academic_year_id
                 AND e.status IN ('active', 'repeated')
             JOIN students s ON s.id = e.student_id AND s.status = 'active'
             JOIN classes c ON c.id = e.class_id
             JOIN grades g ON g.id = c.grade_id
             WHERE ta.teacher_id = :teacher AND ta.academic_year_id = :year
               AND ta.status = 'active' AND s.school_id = :school
             ORDER BY g.sort_order ASC, c.name ASC, s.full_name ASC"
        );
        $stmt->execute([
            'teacher' => $teacherId,
            'year' => $yearId,
            'school' => TenantContext::schoolId() ?? 1,
        ]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Every scored assessment in the teacher's classes and subjects, oldest
     * first. The service only looks at the tail, but ordering here keeps the
     * "recent versus previous" comparison independent of id order.
     *
     * @param list<int> $classIds
     * @param list<int> $subjectIds
     * @return list<array<string,mixed>>
     */
    public function scoredAssessments(int $yearId, array $classIds, array $subjectIds): array
    {
        $classIds = array_values(array_unique(array_filter(array_map('intval', $classIds))));
        $subjectIds = array_values(array_unique(array_filter(array_map('intval', $subjectIds))));
        if ($classIds === [] || $subjectIds === []) {
            return [];
        }
        $classHold = implode(',', array_fill(0, count($classIds), '?'));
        $subjectHold = implode(',', array_fill(0, count($subjectIds), '?'));

        $stmt = Database::connection()->prepare(
            "SELECT sc.student_id, sc.score, a.id AS assessment_id, a.assessment_date,
                    a.max_score, a.subject_id, s.name_en AS subject_en, s.name_ar AS subject_ar
             FROM assessment_scores sc
             JOIN assessments a ON a.id = sc.assessment_id
             JOIN subjects s ON s.id = a.subject_id
             WHERE a.academic_year_id = ? AND a.class_id IN ({$classHold})
               AND a.subject_id IN ({$subjectHold})
               AND a.status <> 'cancelled'
               AND sc.status = 'scored' AND sc.score IS NOT NULL AND a.max_score > 0
             ORDER BY a.assessment_date ASC, a.id ASC"
        );
        $stmt->execute([$yearId, ...$classIds, ...$subjectIds]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * @param list<int> $studentIds
     * @return array<int,array<string,int|float|null>>
     */
    public function attendance(array $studentIds, int $yearId): array
    {
        $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds))));
        if ($studentIds === []) {
            return [];
        }
        $hold = implode(',', array_fill(0, count($studentIds), '?'));

        $stmt = Database::connection()->prepare(
            "SELECT student_id,
                    COUNT(*) AS total,
                    SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present,
                    SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS late,
                    SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS absent,
                    SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) AS excused
             FROM attendance_records
             WHERE academic_year_id = ? AND student_id IN ({$hold})
             GROUP BY student_id"
        );
        $stmt->execute([$yearId, ...$studentIds]);

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $total = (int) $row['total'];
            $present = (int) $row['present'];
            $late = (int) $row['late'];
            $rows[(int) $row['student_id']] = [
                'total' => $total,
                'present' => $present,
                'late' => $late,
                'absent' => (int) $row['absent'],
                'excused' => (int) $row['excused'],
                'rate' => $total === 0 ? null : round((($present + $late) / $total) * 100, 1),
            ];
        }

        return $rows;
    }

    /**
     * Explicitly missing homework in this teacher's own assignments. A learner
     * with no row at all is "not reviewed yet", not "missing", so it is not
     * counted here.
     *
     * @return array<int,int>
     */
    public function missingHomework(int $teacherId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT hs.student_id, COUNT(*) AS missing
             FROM homework_submissions hs
             JOIN homework_assignments ha ON ha.id = hs.assignment_id
             WHERE ha.academic_year_id = :year AND ha.teacher_id = :teacher
               AND ha.status = 'published' AND hs.status = 'missing'
             GROUP BY hs.student_id"
        );
        $stmt->execute(['year' => $yearId, 'teacher' => $teacherId]);

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[(int) $row['student_id']] = (int) $row['missing'];
        }

        return $rows;
    }

    /** @return list<array<string,mixed>> */
    public function subjectAverages(int $yearId, int $classId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT s.id AS subject_id, s.name_en, s.name_ar,
                    COUNT(sc.id) AS scored,
                    AVG((sc.score / a.max_score) * 100) AS average_percent
             FROM assessments a
             JOIN subjects s ON s.id = a.subject_id
             JOIN assessment_scores sc ON sc.assessment_id = a.id AND sc.status = 'scored'
             WHERE a.academic_year_id = :year AND a.class_id = :class AND a.status <> 'cancelled'
             GROUP BY s.id, s.name_en, s.name_ar
             ORDER BY s.name_en ASC"
        );
        $stmt->execute(['year' => $yearId, 'class' => $classId]);

        return $stmt->fetchAll() ?: [];
    }
}
