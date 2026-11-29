<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Nizam -- weekly assessment persistence.
 *
 * The distribution (which subject is assessed on which weekday) lives in
 * `assessment_schedules`; this repository owns the recorded assessments and
 * the per-student outcomes. Every read is scoped by academic year so an
 * assessment can never leak across years.
 */
final class AssessmentRepository
{
    /** Classes of one academic year, with their grade, for the create form. */
    public function classesForYear(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.name, c.pathway_ar, g.name_ar AS grade_name_ar, g.name_en AS grade_name_en
             FROM classes c
             JOIN grades g ON g.id = c.grade_id
             WHERE c.academic_year_id = :year AND c.is_active = 1
             ORDER BY g.sort_order ASC, c.name ASC'
        );
        $stmt->execute(['year' => $yearId]);
        return $stmt->fetchAll() ?: [];
    }

    /** Active subjects available for assessment. */
    public function subjects(): array
    {
        $stmt = Database::connection()->query(
            'SELECT id, code, name_en, name_ar FROM subjects WHERE is_active = 1 ORDER BY name_en ASC'
        );
        return $stmt->fetchAll() ?: [];
    }

    /** One assessment with the labels its screens need. */
    /** Mark an assessment cancelled; the row and its results are kept. */
    public function cancel(int $id, string $reason, ?int $actorId): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE assessments
                SET status = 'cancelled', cancelled_at = NOW(),
                    cancelled_by = :actor, cancel_reason = :reason
              WHERE id = :id AND status = 'scheduled'"
        );
        $stmt->execute([
            'actor' => $actorId,
            'reason' => $reason,
            'id' => $id,
        ]);
    }

    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT a.*, c.name AS class_name, c.pathway_ar,
                    g.name_ar AS grade_name_ar, g.name_en AS grade_name_en,
                    s.code AS subject_code, s.name_en AS subject_en, s.name_ar AS subject_ar,
                    t.full_name AS teacher_name,
                    term.name_ar AS term_name_ar, term.name_en AS term_name_en
             FROM assessments a
             JOIN classes c ON c.id = a.class_id
             JOIN grades g ON g.id = c.grade_id
             JOIN subjects s ON s.id = a.subject_id
             LEFT JOIN teachers t ON t.id = a.teacher_id
             LEFT JOIN academic_terms term ON term.id = a.term_id
             WHERE a.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Recorded assessments for one year, newest first, each with the real
     * entry state: how many students the class has and how many rows exist.
     *
     * @return list<array<string,mixed>>
     */
    public function allForYear(int $yearId, ?int $classId = null, ?int $subjectId = null): array
    {
        $sql = 'SELECT a.*, c.name AS class_name, c.pathway_ar,
                       g.name_ar AS grade_name_ar,
                       s.code AS subject_code, s.name_en AS subject_en, s.name_ar AS subject_ar,
                       t.full_name AS teacher_name,
                       (SELECT COUNT(*) FROM student_enrollments e
                         WHERE e.academic_year_id = a.academic_year_id
                           AND e.class_id = a.class_id
                           AND e.status IN (\'active\', \'repeated\')) AS student_count,
                       (SELECT COUNT(*) FROM assessment_scores sc
                         WHERE sc.assessment_id = a.id) AS entered_count,
                       (SELECT COUNT(*) FROM assessment_scores sc
                         WHERE sc.assessment_id = a.id AND sc.status = \'scored\') AS scored_count,
                       (SELECT AVG(sc.score) FROM assessment_scores sc
                         WHERE sc.assessment_id = a.id AND sc.status = \'scored\') AS average_score
                FROM assessments a
                JOIN classes c ON c.id = a.class_id
                JOIN grades g ON g.id = c.grade_id
                JOIN subjects s ON s.id = a.subject_id
                LEFT JOIN teachers t ON t.id = a.teacher_id
                WHERE a.academic_year_id = :year';
        $params = ['year' => $yearId];
        if ($classId !== null && $classId > 0) {
            $sql .= ' AND a.class_id = :class';
            $params['class'] = $classId;
        }
        if ($subjectId !== null && $subjectId > 0) {
            $sql .= ' AND a.subject_id = :subject';
            $params['subject'] = $subjectId;
        }
        $sql .= ' ORDER BY a.assessment_date DESC, c.name ASC, s.name_en ASC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }

    /** A class in this academic year, or null when it belongs elsewhere. */
    public function classInYear(int $classId, int $yearId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.name, c.grade_id, c.academic_year_id
             FROM classes c WHERE c.id = :id AND c.academic_year_id = :year LIMIT 1'
        );
        $stmt->execute(['id' => $classId, 'year' => $yearId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function subjectExists(int $subjectId): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM subjects WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $subjectId]);
        return $stmt->fetchColumn() !== false;
    }

    /** The term covering a date, if the school configured one. */
    public function termForDate(int $yearId, string $date): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, name_en, name_ar, term_number, start_date, end_date
             FROM academic_terms
             WHERE academic_year_id = :year AND :date BETWEEN start_date AND end_date
             ORDER BY term_number ASC LIMIT 1'
        );
        $stmt->execute(['year' => $yearId, 'date' => $date]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** The teacher the grid already assigns to this class and subject. */
    public function teacherFor(int $classId, int $subjectId, int $yearId): ?int
    {
        $stmt = Database::connection()->prepare(
            "SELECT teacher_id FROM teacher_assignments
             WHERE class_id = :class AND subject_id = :subject AND academic_year_id = :year
               AND status = 'active'
             ORDER BY id ASC LIMIT 1"
        );
        $stmt->execute(['class' => $classId, 'subject' => $subjectId, 'year' => $yearId]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (int) $value;
    }

    /** True when this exact slot is already recorded (duplicate prevention). */
    public function slotExists(int $yearId, int $classId, int $subjectId, string $type, string $date): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM assessments
             WHERE academic_year_id = :year AND class_id = :class AND subject_id = :subject
               AND assessment_type = :type AND assessment_date = :date
             LIMIT 1'
        );
        $stmt->execute([
            'year' => $yearId, 'class' => $classId, 'subject' => $subjectId,
            'type' => $type, 'date' => $date,
        ]);
        return $stmt->fetchColumn() !== false;
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO assessments
                (academic_year_id, term_id, class_id, subject_id, curriculum_lesson_id, teacher_id, assessment_type,
                 title, assessment_date, week_number, max_score, learning_outcomes, notes, created_by)
             VALUES
                (:year, :term, :class, :subject, :lesson, :teacher, :type,
                 :title, :date, :week, :max, :outcomes, :notes, :created_by)'
        );
        $stmt->execute([
            'year'       => $data['academic_year_id'],
            'term'       => $data['term_id'],
            'class'      => $data['class_id'],
            'subject'    => $data['subject_id'],
            'lesson'     => $data['curriculum_lesson_id'] ?? null,
            'teacher'    => $data['teacher_id'],
            'type'       => $data['assessment_type'],
            'title'      => $data['title'],
            'date'       => $data['assessment_date'],
            'week'       => $data['week_number'],
            'max'        => $data['max_score'],
            'outcomes'   => $data['learning_outcomes'],
            'notes'      => $data['notes'],
            'created_by' => $data['created_by'],
        ]);
        return (int) $pdo->lastInsertId();
    }

    /**
     * The highest score actually recorded for an assessment, or null when no
     * student has a score yet. Editing the maximum downward below this would
     * leave stored results outside their own scale, so the service refuses it.
     */
    public function highestScore(int $assessmentId): ?float
    {
        $stmt = Database::connection()->prepare(
            "SELECT MAX(score) FROM assessment_scores WHERE assessment_id = :id AND status = 'scored'"
        );
        $stmt->execute(['id' => $assessmentId]);
        $value = $stmt->fetchColumn();
        return $value === null || $value === false ? null : (float) $value;
    }

    /** Correct the editable metadata. Class, subject, type and date are the slot identity and stay fixed. */
    public function updateMeta(int $id, ?string $title, float $maxScore, ?string $outcomes, ?string $notes, ?int $lessonId = null): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE assessments
                SET title = :title, max_score = :max, learning_outcomes = :outcomes,
                    notes = :notes, curriculum_lesson_id = :lesson
              WHERE id = :id'
        );
        $stmt->execute([
            'title'    => $title,
            'max'      => $maxScore,
            'outcomes' => $outcomes,
            'notes'    => $notes,
            'lesson'   => $lessonId,
            'id'       => $id,
        ]);
    }

    /**
     * Students genuinely enrolled in the class for the year -- the
     * authoritative list a score sheet may write to.
     *
     * @return list<array<string,mixed>>
     */
    public function studentsForClass(int $classId, int $yearId): array
    {
        // One roster query for every class-scoped write (attendance, weekly
        // assessments, homework) instead of one slightly different copy each.
        return (new EnrollmentRepository())->studentsForClass($classId, $yearId);
    }

    /** The year label a figure set belongs to, so a screen or report can say which year it covers. */
    public function yearLabel(int $yearId): string
    {
        $stmt = Database::connection()->prepare('SELECT label FROM academic_years WHERE id = :id');
        $stmt->execute(['id' => $yearId]);
        $label = $stmt->fetchColumn();

        return $label === false ? '' : (string) $label;
    }

    /**
     * One student's recorded assessment outcomes for a year, newest first.
     * Only rows that exist are returned: a student with no entry is absent
     * from this list, which is different from an absence (a recorded status).
     *
     * @return list<array<string,mixed>>
     */
    public function forStudent(int $studentId, int $yearId, int $limit = 10): array
    {
        $limit = max(1, min($limit, 50));
        $stmt = Database::connection()->prepare(
            "SELECT a.id, a.assessment_date, a.assessment_type, a.title, a.max_score, a.week_number,
                    s.code AS subject_code, s.name_en AS subject_en, s.name_ar AS subject_ar,
                    c.name AS class_name,
                    sc.status, sc.score, sc.feedback
             FROM assessment_scores sc
             JOIN assessments a ON a.id = sc.assessment_id
             JOIN subjects s ON s.id = a.subject_id
             JOIN classes c ON c.id = a.class_id
             WHERE sc.student_id = :student AND a.academic_year_id = :year
             ORDER BY a.assessment_date DESC, a.id DESC
             LIMIT :limit"
        );
        $stmt->bindValue(':student', $studentId, PDO::PARAM_INT);
        $stmt->bindValue(':year', $yearId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll() ?: [];
    }

    /**
     * Per-subject assessment coverage for one class: how many assessments were
     * recorded, how many student results exist, and the average result as a
     * percentage of each assessment's own maximum.
     *
     * The base is the class's active subject assignments, so a subject with no
     * recorded assessment still appears with a zero count instead of vanishing.
     *
     * @return list<array<string,mixed>>
     */
    public function coverageForClass(int $classId, int $yearId): array
    {
        // Base the coverage on the assessments that actually exist, not on the
        // teacher assignments. An archived assignment used to drop a subject
        // out of the headline while its recorded assessments still appeared in
        // the list below, so the summary contradicted the table. Both the
        // coverage and `allForYear()` now read the same table, which makes the
        // totals a sum of the rows on screen by construction. Staffing is a
        // separate question and is shown from the assignment repository.
        $stmt = Database::connection()->prepare(
            "SELECT s.id AS subject_id, s.code, s.name_en, s.name_ar,
                    COUNT(DISTINCT a.id) AS assessment_count,
                    COUNT(sc.id) AS entered_count,
                    SUM(CASE WHEN sc.status = 'scored' THEN 1 ELSE 0 END) AS scored_count,
                    AVG(CASE WHEN sc.status = 'scored' THEN (sc.score / a.max_score) * 100 END) AS average_percent
             FROM assessments a
             JOIN subjects s ON s.id = a.subject_id
             LEFT JOIN assessment_scores sc ON sc.assessment_id = a.id
             WHERE a.class_id = :class AND a.academic_year_id = :year
             GROUP BY s.id, s.code, s.name_en, s.name_ar
             ORDER BY s.name_en ASC"
        );
        $stmt->execute(['class' => $classId, 'year' => $yearId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, array<string,mixed>> scores keyed by student id */
    public function scoresFor(int $assessmentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM assessment_scores WHERE assessment_id = :id'
        );
        $stmt->execute(['id' => $assessmentId]);
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[(int) $row['student_id']] = $row;
        }
        return $rows;
    }

    public function upsertScore(int $assessmentId, int $studentId, string $status, ?float $score, ?string $feedback): void
    {
        $pdo = Database::connection();
        $isPgsql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';

        // MySQL ON DUPLICATE KEY, Postgres ON CONFLICT -- same contract.
        $stmt = $pdo->prepare(
            $isPgsql
                ? 'INSERT INTO assessment_scores (assessment_id, student_id, status, score, feedback)
                   VALUES (:assessment, :student, :status, :score, :feedback)
                   ON CONFLICT (assessment_id, student_id) DO UPDATE
                     SET status = EXCLUDED.status, score = EXCLUDED.score, feedback = EXCLUDED.feedback'
                : 'INSERT INTO assessment_scores (assessment_id, student_id, status, score, feedback)
                   VALUES (:assessment, :student, :status, :score, :feedback)
                   ON DUPLICATE KEY UPDATE status = VALUES(status), score = VALUES(score), feedback = VALUES(feedback)'
        );
        $stmt->execute([
            'assessment' => $assessmentId,
            'student'    => $studentId,
            'status'     => $status,
            'score'      => $score,
            'feedback'   => $feedback,
        ]);
    }

    /** Clearing one row returns the student to "not entered yet". */
    public function deleteScore(int $assessmentId, int $studentId): void
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM assessment_scores WHERE assessment_id = :assessment AND student_id = :student'
        );
        $stmt->execute(['assessment' => $assessmentId, 'student' => $studentId]);
    }
}
