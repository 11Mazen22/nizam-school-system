<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use RuntimeException;

/**
 * REQ-22.1 -- detect assessments that should exist and do not.
 *
 * "Missing assessment" means a class/subject pair with an active teacher
 * assignment but no assessment recorded inside a configurable window. The
 * window is a school setting (`academic.assessment_gap_days`, default 14), not
 * a ministry rule, so the detector reports an engineering signal rather than
 * inventing a policy. The detector reads the assignment table and the
 * assessments table only; it never guesses from a score.
 */
final class AssessmentGapService
{
    public const DEFAULT_WINDOW_DAYS = 14;
    public const MIN_WINDOW_DAYS = 1;
    public const MAX_WINDOW_DAYS = 120;

    public function windowDays(): int
    {
        $value = (int) SettingsService::get('academic.assessment_gap_days', self::DEFAULT_WINDOW_DAYS);

        return max(self::MIN_WINDOW_DAYS, min(self::MAX_WINDOW_DAYS, $value));
    }

    /**
     * Every active class/subject assignment with no assessment inside the
     * window. An assignment that has never been assessed is returned first.
     *
     * @return list<array{class_id:int,subject_id:int,class_name:string,subject_en:string,subject_ar:string,last_date:?string,days_since:?int}>
     */
    public function gaps(int $yearId, ?int $withinDays = null): array
    {
        if ($yearId <= 0) {
            throw new RuntimeException('no_active_year');
        }
        $days = $withinDays === null ? $this->windowDays() : max(self::MIN_WINDOW_DAYS, min(self::MAX_WINDOW_DAYS, $withinDays));
        $cutoff = date('Y-m-d', strtotime('-' . $days . ' days'));
        $today = date('Y-m-d');

        $stmt = Database::connection()->prepare(
            "SELECT ta.class_id, ta.subject_id,
                    c.name AS class_name,
                    s.name_en AS subject_en, s.name_ar AS subject_ar,
                    MAX(a.assessment_date) AS last_date
               FROM teacher_assignments ta
               JOIN classes c ON c.id = ta.class_id
               JOIN subjects s ON s.id = ta.subject_id
               LEFT JOIN assessments a
                 ON a.class_id = ta.class_id
                AND a.subject_id = ta.subject_id
                AND a.academic_year_id = ta.academic_year_id
              WHERE ta.academic_year_id = :year
                AND ta.status = 'active'
              GROUP BY ta.class_id, ta.subject_id, c.name, s.name_en, s.name_ar
             HAVING MAX(a.assessment_date) IS NULL OR MAX(a.assessment_date) < :cutoff
              ORDER BY MAX(a.assessment_date) IS NOT NULL, MAX(a.assessment_date) ASC, c.name ASC, s.name_en ASC"
        );
        $stmt->execute(['year' => $yearId, 'cutoff' => $cutoff]);

        $gaps = [];
        foreach ($stmt->fetchAll() as $row) {
            $last = $row['last_date'] === null ? null : (string) $row['last_date'];
            $gaps[] = [
                'class_id' => (int) $row['class_id'],
                'subject_id' => (int) $row['subject_id'],
                'class_name' => (string) $row['class_name'],
                'subject_en' => (string) $row['subject_en'],
                'subject_ar' => (string) $row['subject_ar'],
                'last_date' => $last,
                'days_since' => $last === null ? null : (int) floor((strtotime($today) - strtotime($last)) / 86400),
            ];
        }

        return $gaps;
    }

    /** Count only, for the data-quality card. */
    public function count(int $yearId, ?int $withinDays = null): int
    {
        return count($this->gaps($yearId, $withinDays));
    }
}
