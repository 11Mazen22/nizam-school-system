<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class ExamRepository
{
    // ── Exams ────────────────────────────────────────────────────────────────

    public function allForYear(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM exams WHERE academic_year_id = :year ORDER BY term ASC, id ASC'
        );
        $stmt->execute(['year' => $yearId]);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM exams WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(int $yearId, string $nameEn, string $nameAr, int $term, float $maxScore, float $weight): int
    {
        $pdo  = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO exams (academic_year_id, name_en, name_ar, term, max_score, weight, is_active)
             VALUES (:year, :en, :ar, :term, :max, :weight, 0)'
        );
        $stmt->execute(['year' => $yearId, 'en' => $nameEn, 'ar' => $nameAr,
                        'term' => $term, 'max' => $maxScore, 'weight' => $weight]);
        return (int) $pdo->lastInsertId();
    }

    public function update(int $id, string $nameEn, string $nameAr, int $term, float $maxScore, float $weight): void
    {
        Database::connection()->prepare(
            'UPDATE exams SET name_en=:en, name_ar=:ar, term=:term, max_score=:max, weight=:weight WHERE id=:id'
        )->execute(['en' => $nameEn, 'ar' => $nameAr, 'term' => $term,
                    'max' => $maxScore, 'weight' => $weight, 'id' => $id]);
    }

    /**
     * Publication control for portals: an exam's results are visible to
     * learners and guardians only while this flag is on.
     */
    public function setActive(int $id, bool $active): void
    {
        $stmt = Database::connection()->prepare('UPDATE exams SET is_active = :active WHERE id = :id');
        $stmt->execute(['active' => $active ? 1 : 0, 'id' => $id]);
    }

    /**
     * REQ-32.8: does this exam already carry a result that must survive?
     * Marks, base scores and retake attempts all count.
     */
    public function hasRecordedResults(int $examId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT
                (SELECT COUNT(*) FROM exam_scores WHERE exam_id = :exam) +
                (SELECT COUNT(*) FROM exam_attempts WHERE exam_id = :exam2) AS n'
        );
        $stmt->execute(['exam' => $examId, 'exam2' => $examId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM exams WHERE id = :id')->execute(['id' => $id]);
    }

    // ── Scores ───────────────────────────────────────────────────────────────

    /**
     * All scores for one exam + class, joined with student info.
     * Returns rows keyed by student_id for fast lookup.
     * @return array<int, array<string,mixed>>
     */
    public function scoresForExamClass(int $examId, int $classId, ?int $subjectId = null): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT es.*, s.id as actual_student_id, s.full_name, s.student_code
             FROM student_enrollments e
             JOIN students s ON s.id = e.student_id
             JOIN exams exam ON exam.id = :exam AND exam.academic_year_id = e.academic_year_id
             LEFT JOIN exam_scores es ON es.student_id = e.student_id AND es.exam_id = exam.id AND es.subject_id = :subject
             WHERE e.class_id = :class AND e.status = 'active'
             ORDER BY s.full_name ASC"
        );
        $stmt->execute(['exam' => $examId, 'class' => $classId, 'subject' => $subjectId]);
        $rows = $stmt->fetchAll();
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['actual_student_id']] = $row;
        }
        return $map;
    }

    /**
     * Upsert a score (MySQL ON DUPLICATE KEY, Postgres ON CONFLICT).
     *
     * `source` records how the mark arrived -- 'manual' from the score sheet,
     * 'import' from an Excel workbook -- and `importBatch` ties an imported
     * mark to the file that produced it.
     */
    /**
     * The marks already on record for an exam, keyed student:subject.
     *
     * @return array<string,float|null>
     */
    public function currentScores(int $examId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT student_id, subject_id, score FROM exam_scores WHERE exam_id = :e'
        );
        $stmt->execute(['e' => $examId]);

        $scores = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $scores[(int) $row['student_id'] . ':' . (int) $row['subject_id']] =
                $row['score'] === null ? null : (float) $row['score'];
        }

        return $scores;
    }

    /**
     * Append-only record of a changed mark: what it was, what it is, why.
     */
    public function logCorrection(
        int $examId,
        int $studentId,
        int $subjectId,
        ?float $oldScore,
        ?float $newScore,
        string $reason,
        ?int $userId
    ): void {
        $stmt = Database::connection()->prepare(
            'INSERT INTO exam_score_corrections
                (exam_id, student_id, subject_id, old_score, new_score, reason, corrected_by, created_at)
             VALUES (:e, :s, :sub, :old, :new, :reason, :by, NOW())'
        );
        $stmt->execute([
            'e' => $examId,
            's' => $studentId,
            'sub' => $subjectId,
            'old' => $oldScore,
            'new' => $newScore,
            'reason' => $reason,
            'by' => $userId,
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function correctionsFor(int $examId, ?int $studentId = null): array
    {
        $sql = 'SELECT c.*, s.full_name AS student_name, sub.name_en AS subject_en, sub.name_ar AS subject_ar,
                       u.full_name AS corrected_by_name
                FROM exam_score_corrections c
                JOIN students s ON s.id = c.student_id
                JOIN subjects sub ON sub.id = c.subject_id
                LEFT JOIN users u ON u.id = c.corrected_by
                WHERE c.exam_id = :e';
        $params = ['e' => $examId];
        if ($studentId !== null) {
            $sql .= ' AND c.student_id = :s';
            $params['s'] = $studentId;
        }
        $sql .= ' ORDER BY c.created_at DESC, c.id DESC LIMIT 100';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    public function upsertScore(
        int $examId,
        int $studentId,
        int $subjectId,
        ?float $score,
        ?string $notes,
        ?int $recordedBy,
        string $source = 'manual',
        ?string $importBatch = null,
    ): void {
        $pdo     = Database::connection();
        $isPgsql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';

        if ($isPgsql) {
            $stmt = $pdo->prepare(
                'INSERT INTO exam_scores (exam_id, student_id, subject_id, score, notes, recorded_by, source, import_batch)
                 VALUES (:exam, :student, :subject, :score, :notes, :by, :source, :batch)
                 ON CONFLICT (exam_id, student_id, subject_id) DO UPDATE
                   SET score=EXCLUDED.score, notes=EXCLUDED.notes,
                       recorded_by=EXCLUDED.recorded_by, source=EXCLUDED.source,
                       import_batch=EXCLUDED.import_batch, updated_at=CURRENT_TIMESTAMP'
            );
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO exam_scores (exam_id, student_id, subject_id, score, notes, recorded_by, source, import_batch)
                 VALUES (:exam, :student, :subject, :score, :notes, :by, :source, :batch)
                 ON DUPLICATE KEY UPDATE
                   score=VALUES(score), notes=VALUES(notes), recorded_by=VALUES(recorded_by),
                   source=VALUES(source), import_batch=VALUES(import_batch)'
            );
        }
        $stmt->execute([
            'exam' => $examId, 'student' => $studentId, 'subject' => $subjectId,
            'score' => $score, 'notes' => $notes, 'by' => $recordedBy,
            'source' => $source, 'batch' => $importBatch,
        ]);
    }

    /**
     * Full score grid for a student across all exams in a year per subject.
     * Returns [ subjectId => [ examId => scoreRow ] ]
     * @return array<int, array<int, array<string,mixed>>>
     */
    public function scoreGridForStudent(int $studentId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT es.*, e.name_en, e.name_ar, e.term, e.max_score, e.weight,
                    sub.name_en AS subject_en, sub.name_ar AS subject_ar
             FROM exam_scores es
             JOIN exams e ON e.id = es.exam_id
             JOIN subjects sub ON sub.id = es.subject_id
             WHERE es.student_id = :sid AND e.academic_year_id = :year
             ORDER BY sub.name_en ASC, e.term ASC'
        );
        $stmt->execute(['sid' => $studentId, 'year' => $yearId]);
        $grid = [];
        foreach ($stmt->fetchAll() as $row) {
            $grid[(int)$row['subject_id']][(int)$row['exam_id']] = $row;
        }
        return $grid;
    }

    /**
     * Every actively enrolled student in the class, whether or not any mark
     * has been entered. The ranking is a roster document: a student without
     * scores must still appear (and say so), never silently disappear from
     * the class list or be treated as a zero.
     *
     * @return list<array{student_id:int,full_name:string,student_code:string}>
     */
    public function rosterForClass(int $classId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT s.id AS student_id, s.full_name, s.student_code
             FROM student_enrollments en
             JOIN students s ON s.id = en.student_id
             WHERE en.class_id = :class AND en.academic_year_id = :year
               AND en.status = 'active'
             ORDER BY s.full_name ASC, s.id ASC"
        );
        $stmt->execute(['class' => $classId, 'year' => $yearId]);

        return $stmt->fetchAll();
    }

    /**
     * Raw marked rows for class ranking, one row per exam score.
     *
     * Deliberately unaggregated: the weighted-average formula lives in
     * AcademicCalculationService, never in SQL. A second formula here would
     * let the ranking screen and the report card disagree about the same
     * student's average, which is exactly the class of bug this replaced.
     *
     * Only marked rows are returned; ExamService starts from the full roster
     * and merges these in, so an unmarked student is a visible row with no
     * average rather than a missing inner join.
     *
     * @return array<int, array<string,mixed>>
     */
    public function rankingRows(int $classId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT s.id AS student_id, s.full_name, s.student_code,
                    e.id AS exam_id, e.weight, e.max_score, es.score
             FROM student_enrollments en
             JOIN students s ON s.id = en.student_id
             JOIN exam_scores es ON es.student_id = s.id
             JOIN exams e ON e.id = es.exam_id
             WHERE en.class_id = :class AND en.academic_year_id = :enrolled_year
               AND en.status = 'active'
               AND e.academic_year_id = :exam_year AND es.score IS NOT NULL
             ORDER BY s.full_name ASC, e.id ASC"
        );
        $stmt->execute(['class' => $classId, 'enrolled_year' => $yearId, 'exam_year' => $yearId]);
        return $stmt->fetchAll();
    }

    /** Subjects for a class (via teacher_assignments). */
    public function subjectsForClass(int $classId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT DISTINCT sub.id, sub.name_en, sub.name_ar
             FROM teacher_assignments ta
             JOIN subjects sub ON sub.id = ta.subject_id
             WHERE ta.class_id = :class AND ta.academic_year_id = :year AND ta.status = 'active'
             ORDER BY sub.name_en ASC"
        );
        $stmt->execute(['class' => $classId, 'year' => $yearId]);
        return $stmt->fetchAll() ?: [];
    }

    // ── Attempts and retakes (REQ-5.5) ──────────────────────────────────────

    /**
     * First-sitting marks for an exam, keyed student:subject. A legacy row
     * without base_score falls back to its stored score, so no result is lost.
     *
     * @return array<string,float|null>
     */
    public function currentBaseScores(int $examId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT student_id, subject_id, COALESCE(base_score, score) AS base
               FROM exam_scores WHERE exam_id = :e'
        );
        $stmt->execute(['e' => $examId]);
        $scores = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $scores[(int) $row['student_id'] . ':' . (int) $row['subject_id']] =
                $row['base'] === null ? null : (float) $row['base'];
        }

        return $scores;
    }

    public function setBaseScore(int $examId, int $studentId, int $subjectId, ?float $score): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE exam_scores SET base_score = :score
              WHERE exam_id = :e AND student_id = :s AND subject_id = :sub'
        );
        $stmt->execute(['score' => $score, 'e' => $examId, 's' => $studentId, 'sub' => $subjectId]);
    }

    public function baseScoreFor(int $examId, int $studentId, int $subjectId): ?float
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(base_score, score) FROM exam_scores
              WHERE exam_id = :e AND student_id = :s AND subject_id = :sub'
        );
        $stmt->execute(['e' => $examId, 's' => $studentId, 'sub' => $subjectId]);
        $value = $stmt->fetchColumn();

        return $value === false || $value === null ? null : (float) $value;
    }

    /** Freeze the first sitting before the first retake, once. */
    public function freezeBase(int $examId, int $studentId, int $subjectId): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE exam_scores SET base_score = COALESCE(base_score, score)
              WHERE exam_id = :e AND student_id = :s AND subject_id = :sub'
        );
        $stmt->execute(['e' => $examId, 's' => $studentId, 'sub' => $subjectId]);
    }

    /** Write the selected (effective) result without touching the notes. */
    public function setEffectiveScore(int $examId, int $studentId, int $subjectId, ?float $score, ?int $actorId): void
    {
        $pdo = Database::connection();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
            $stmt = $pdo->prepare(
                "INSERT INTO exam_scores (exam_id, student_id, subject_id, score, source, recorded_by)
                 VALUES (:e, :s, :sub, :score, 'retake', :by)
                 ON CONFLICT (exam_id, student_id, subject_id) DO UPDATE
                   SET score = EXCLUDED.score, updated_at = CURRENT_TIMESTAMP"
            );
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO exam_scores (exam_id, student_id, subject_id, score, source, recorded_by)
                 VALUES (:e, :s, :sub, :score, 'retake', :by)
                 ON DUPLICATE KEY UPDATE score = VALUES(score), updated_at = NOW()"
            );
        }
        $stmt->execute(['e' => $examId, 's' => $studentId, 'sub' => $subjectId, 'score' => $score, 'by' => $actorId]);
    }

    public function maxAttemptNumber(int $examId, int $studentId, int $subjectId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(MAX(attempt_number), 1) FROM exam_attempts
              WHERE exam_id = :e AND student_id = :s AND subject_id = :sub'
        );
        $stmt->execute(['e' => $examId, 's' => $studentId, 'sub' => $subjectId]);

        return (int) $stmt->fetchColumn();
    }

    public function appendAttempt(
        int $examId,
        int $studentId,
        int $subjectId,
        int $attemptNumber,
        float $score,
        ?string $notes,
        ?int $actorId,
    ): int {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO exam_attempts
                (exam_id, student_id, subject_id, attempt_number, score, notes, recorded_by, recorded_at)
             VALUES (:e, :s, :sub, :number, :score, :notes, :by, NOW())'
        );
        $stmt->execute([
            'e' => $examId, 's' => $studentId, 'sub' => $subjectId,
            'number' => $attemptNumber, 'score' => $score,
            'notes' => $notes, 'by' => $actorId,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /** @return list<array<string,mixed>> */
    public function attemptsForPair(int $examId, int $studentId, int $subjectId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM exam_attempts
              WHERE exam_id = :e AND student_id = :s AND subject_id = :sub
              ORDER BY attempt_number ASC'
        );
        $stmt->execute(['e' => $examId, 's' => $studentId, 'sub' => $subjectId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> every retake in one exam/class */
    public function attemptsForExamClass(int $examId, int $classId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT a.*, s.full_name, s.student_code, u.full_name AS recorded_by_name
               FROM exam_attempts a
               JOIN students s ON s.id = a.student_id
               JOIN student_enrollments en
                 ON en.student_id = a.student_id AND en.class_id = :class AND en.status = \'active\'
               LEFT JOIN users u ON u.id = a.recorded_by
              WHERE a.exam_id = :exam
              ORDER BY s.full_name ASC, a.subject_id ASC, a.attempt_number ASC'
        );
        $stmt->execute(['class' => $classId, 'exam' => $examId]);

        return $stmt->fetchAll() ?: [];
    }

    /** The class a student is actively enrolled in for a year, or null. */
    public function studentClassInYear(int $studentId, int $yearId): ?int
    {
        $stmt = Database::connection()->prepare(
            "SELECT class_id FROM student_enrollments
              WHERE student_id = :s AND academic_year_id = :year AND status = 'active'
              ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute(['s' => $studentId, 'year' => $yearId]);
        $classId = $stmt->fetchColumn();

        return $classId === false ? null : (int) $classId;
    }

    /**
     * Every effective-score row of a year, for recomputing after the school
     * changes its retake rule.
     *
     * @return list<array<string,mixed>>
     */
    public function scoreRowsForYear(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT es.exam_id, es.student_id, es.subject_id, es.score,
                    COALESCE(es.base_score, es.score) AS base_score
               FROM exam_scores es
               JOIN exams e ON e.id = es.exam_id
              WHERE e.academic_year_id = :year'
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }
}
