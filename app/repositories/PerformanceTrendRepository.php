<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Chronological assessment evidence for the performance-trend detector.
 *
 * Deliberately narrow: only scored weekly/classroom assessment results, which
 * carry a real assessment date. Term exams are not included because the exam
 * register has no sitting date -- ordering them by row creation would invent a
 * chronology the school never recorded.
 */
final class PerformanceTrendRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /**
     * Every scored assessment for one student in one year, oldest first, with
     * enough identity to quote the evidence back to a teacher.
     *
     * @return list<array<string,mixed>>
     */
    public function scoredAssessments(int $studentId, int $yearId): array
    {
        $stmt = $this->db->prepare(
            "SELECT a.subject_id,
                    sub.code AS subject_code,
                    sub.name_en AS subject_en,
                    sub.name_ar AS subject_ar,
                    a.id AS assessment_id,
                    a.assessment_date,
                    a.assessment_type,
                    a.title,
                    sc.score,
                    a.max_score
               FROM assessment_scores sc
               JOIN assessments a ON a.id = sc.assessment_id
               JOIN subjects sub ON sub.id = a.subject_id
              WHERE sc.student_id = :student
                AND a.academic_year_id = :year
                AND sc.status = 'scored'
                AND sc.score IS NOT NULL
                AND a.max_score > 0
              ORDER BY a.subject_id ASC, a.assessment_date ASC, a.id ASC"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);

        return $stmt->fetchAll();
    }
}
