<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

/**
 * Nizam -- classroom-performance rubrics.
 *
 * Read and write only the rubric tables. Rosters, classes and subjects are read
 * from the repositories that already own them, so an observation cannot invent
 * a student who is not in the class on that day.
 */
final class RubricRepository
{
    private const TEMPLATE_SELECT = "SELECT r.*,
                sub.name_en AS subject_en, sub.name_ar AS subject_ar,
                g.name_en AS grade_name_en, g.name_ar AS grade_name_ar,
                (SELECT COUNT(*) FROM rubric_criteria c WHERE c.rubric_id = r.id) AS criteria_count,
                (SELECT COUNT(*) FROM rubric_observations o WHERE o.rubric_id = r.id) AS observation_count
         FROM rubric_templates r
         LEFT JOIN subjects sub ON sub.id = r.subject_id
         LEFT JOIN grades g ON g.id = r.grade_id";

    private const OBSERVATION_SELECT = "SELECT o.*, r.name_en AS rubric_en, r.name_ar AS rubric_ar,
                c.name AS class_name,
                sub.name_en AS subject_en, sub.name_ar AS subject_ar,
                t.full_name AS teacher_name,
                u.full_name AS observer_name,
                (SELECT COUNT(DISTINCT s.student_id) FROM rubric_observation_scores s
                  WHERE s.observation_id = o.id) AS scored_students,
                (SELECT AVG(s.score) FROM rubric_observation_scores s
                  WHERE s.observation_id = o.id) AS avg_score
         FROM rubric_observations o
         JOIN rubric_templates r ON r.id = o.rubric_id
         JOIN classes c ON c.id = o.class_id
         LEFT JOIN subjects sub ON sub.id = o.subject_id
         LEFT JOIN teachers t ON t.id = o.teacher_id
         LEFT JOIN users u ON u.id = o.created_by";

    /** @return list<array<string,mixed>> */
    public function templatesForYear(int $yearId, bool $activeOnly = false): array
    {
        $sql = self::TEMPLATE_SELECT . ' WHERE r.academic_year_id = :year';
        if ($activeOnly) {
            $sql .= ' AND r.is_active = 1';
        }
        $sql .= ' ORDER BY r.is_active DESC, r.name_en ASC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findTemplate(int $id): ?array
    {
        $stmt = Database::connection()->prepare(self::TEMPLATE_SELECT . ' WHERE r.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function criteriaFor(int $rubricId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM rubric_criteria WHERE rubric_id = :id ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute(['id' => $rubricId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function levelsFor(int $rubricId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM rubric_levels WHERE rubric_id = :id ORDER BY score ASC'
        );
        $stmt->execute(['id' => $rubricId]);

        return $stmt->fetchAll() ?: [];
    }

    public function createTemplate(array $data): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO rubric_templates
                (academic_year_id, name_en, name_ar, description_en, description_ar,
                 subject_id, grade_id, is_active, created_by)
             VALUES (:year, :name_en, :name_ar, :desc_en, :desc_ar, :subject, :grade, 1, :created_by)'
        );
        $stmt->execute($data);

        return (int) Database::connection()->lastInsertId();
    }

    public function addCriterion(int $rubricId, int $order, string $nameEn, string $nameAr): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO rubric_criteria (rubric_id, sort_order, name_en, name_ar)
             VALUES (:rubric, :sort, :en, :ar)'
        );
        $stmt->execute(['rubric' => $rubricId, 'sort' => $order, 'en' => $nameEn, 'ar' => $nameAr]);
    }

    public function addLevel(int $rubricId, string $code, string $nameEn, string $nameAr, int $score): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO rubric_levels (rubric_id, code, name_en, name_ar, score)
             VALUES (:rubric, :code, :en, :ar, :score)'
        );
        $stmt->execute([
            'rubric' => $rubricId,
            'code' => $code,
            'en' => $nameEn,
            'ar' => $nameAr,
            'score' => $score,
        ]);
    }

    public function setTemplateActive(int $rubricId, bool $active): void
    {
        $stmt = Database::connection()->prepare('UPDATE rubric_templates SET is_active = :active WHERE id = :id');
        $stmt->execute(['active' => $active ? 1 : 0, 'id' => $rubricId]);
    }

    /** @return list<array<string,mixed>> */
    public function observationsForYear(int $yearId, ?int $classId = null, ?int $rubricId = null): array
    {
        $sql = self::OBSERVATION_SELECT . ' WHERE o.academic_year_id = :year';
        $params = ['year' => $yearId];
        if ($classId !== null) {
            $sql .= ' AND o.class_id = :class';
            $params['class'] = $classId;
        }
        if ($rubricId !== null) {
            $sql .= ' AND o.rubric_id = :rubric';
            $params['rubric'] = $rubricId;
        }
        $sql .= ' ORDER BY o.observed_on DESC, o.id DESC LIMIT 200';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findObservation(int $id): ?array
    {
        $stmt = Database::connection()->prepare(self::OBSERVATION_SELECT . ' WHERE o.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function createObservation(array $data): int
    {
        $stmt = Database::connection()->prepare(
            "INSERT INTO rubric_observations
                (academic_year_id, rubric_id, class_id, subject_id, curriculum_lesson_id, teacher_id, observed_on, notes, status, created_by)
             VALUES (:year, :rubric, :class, :subject, :lesson, :teacher, :observed, :notes, 'draft', :created_by)"
        );
        $stmt->execute($data);

        return (int) Database::connection()->lastInsertId();
    }

    /** @return list<array<string,mixed>> */
    public function scoresFor(int $observationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT s.*, c.name_en AS criterion_en, c.name_ar AS criterion_ar,
                    l.code AS level_code, l.name_en AS level_en, l.name_ar AS level_ar
             FROM rubric_observation_scores s
             JOIN rubric_criteria c ON c.id = s.criterion_id
             JOIN rubric_levels l ON l.id = s.level_id
             WHERE s.observation_id = :id'
        );
        $stmt->execute(['id' => $observationId]);

        return $stmt->fetchAll() ?: [];
    }

    /** Replace one student's scores inside the caller's transaction. */
    public function replaceStudentScores(int $observationId, int $studentId, array $scores): void
    {
        $pdo = Database::connection();
        $delete = $pdo->prepare(
            'DELETE FROM rubric_observation_scores WHERE observation_id = :obs AND student_id = :student'
        );
        $delete->execute(['obs' => $observationId, 'student' => $studentId]);

        $insert = $pdo->prepare(
            'INSERT INTO rubric_observation_scores (observation_id, student_id, criterion_id, level_id, score)
             VALUES (:obs, :student, :criterion, :level, :score)'
        );
        foreach ($scores as $criterionId => $scoreRow) {
            $insert->execute([
                'obs' => $observationId,
                'student' => $studentId,
                'criterion' => (int) $criterionId,
                'level' => (int) $scoreRow['level_id'],
                'score' => (int) $scoreRow['score'],
            ]);
        }
    }

    public function finalise(int $id, ?int $userId): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE rubric_observations
             SET status = 'final', finalised_at = NOW(), finalised_by = :user
             WHERE id = :id AND status = 'draft'"
        );
        $stmt->execute(['user' => $userId, 'id' => $id]);
    }

    /**
     * One student's observed history for a year, grouped per observation.
     *
     * @return list<array<string,mixed>>
     */
    public function forStudent(int $studentId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT o.id AS observation_id, o.observed_on, o.status,
                    r.name_en AS rubric_en, r.name_ar AS rubric_ar,
                    c.name AS class_name,
                    AVG(s.score) AS avg_score, COUNT(s.id) AS criteria_scored,
                    (SELECT MAX(l.score) FROM rubric_levels l WHERE l.rubric_id = r.id) AS max_score
             FROM rubric_observation_scores s
             JOIN rubric_observations o ON o.id = s.observation_id
             JOIN rubric_templates r ON r.id = o.rubric_id
             JOIN classes c ON c.id = o.class_id
             WHERE s.student_id = :student AND o.academic_year_id = :year
             GROUP BY o.id, o.observed_on, o.status, r.name_en, r.name_ar, c.name, r.id
             ORDER BY o.observed_on DESC, o.id DESC"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /** Whether a student is on the class roster for that year. */
    public function studentInClass(int $studentId, int $classId, int $yearId): bool
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM student_enrollments
             WHERE student_id = :student AND class_id = :class AND academic_year_id = :year
               AND status IN ('active', 'repeated')"
        );
        $stmt->execute(['student' => $studentId, 'class' => $classId, 'year' => $yearId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /** @return array<int,bool> level ids that belong to this rubric */
    public function levelIds(int $rubricId): array
    {
        $stmt = Database::connection()->prepare('SELECT id FROM rubric_levels WHERE rubric_id = :id');
        $stmt->execute(['id' => $rubricId]);

        $ids = [];
        foreach ($stmt->fetchAll() as $row) {
            $ids[(int) $row['id']] = true;
        }

        return $ids;
    }

    /** @return list<int> criterion ids of this rubric, in order */
    public function criterionIds(int $rubricId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM rubric_criteria WHERE rubric_id = :id ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute(['id' => $rubricId]);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }
}
