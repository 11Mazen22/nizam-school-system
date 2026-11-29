<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

/**
 * Nizam -- curriculum persistence.
 *
 * Four tables only: plans, units, lessons and dated teaching records. Every
 * aggregate a screen needs (lesson counts, planned periods, taught periods) is
 * computed by the database in the same statement as the plan, so a curriculum
 * overview stays a constant number of round trips no matter how many plans or
 * units the school has.
 *
 * Coverage itself is never stored. "Taught 6 of 10 periods" is a fact about
 * the current plan and the current records; caching it in a column would let
 * the two disagree the moment a teacher edits a unit.
 */
final class CurriculumRepository
{
    /**
     * Plan row plus its plan-level totals. The two derived tables aggregate
     * lessons and records separately so a plan with many records does not
     * multiply its unit counts.
     */
    private const PLAN_SELECT = "SELECT p.*,
                g.name_en AS grade_name_en, g.name_ar AS grade_name_ar,
                s.name_en AS subject_name_en, s.name_ar AS subject_name_ar, s.code AS subject_code,
                COALESCE(u.unit_count, 0) AS unit_count,
                COALESCE(u.lesson_count, 0) AS lesson_count,
                COALESCE(u.planned_periods, 0) AS planned_periods,
                COALESCE(t.taught_periods, 0) AS taught_periods,
                u.last_end_week,
                ay.label AS year_label,
                cu.full_name AS creator_name,
                au.full_name AS approver_name
         FROM curriculum_plans p
         JOIN grades g ON g.id = p.grade_id
         JOIN subjects s ON s.id = p.subject_id
         JOIN academic_years ay ON ay.id = p.academic_year_id
         LEFT JOIN users cu ON cu.id = p.created_by
         LEFT JOIN users au ON au.id = p.approved_by
         LEFT JOIN (
             SELECT un.plan_id,
                    COUNT(DISTINCT un.id) AS unit_count,
                    COUNT(le.id) AS lesson_count,
                    COALESCE(SUM(le.planned_periods), 0) AS planned_periods,
                    MAX(un.end_week) AS last_end_week
             FROM curriculum_units un
             LEFT JOIN curriculum_lessons le ON le.unit_id = un.id
             GROUP BY un.plan_id
         ) u ON u.plan_id = p.id
         LEFT JOIN (
             SELECT un.plan_id, COALESCE(SUM(r.periods), 0) AS taught_periods
             FROM curriculum_units un
             JOIN curriculum_lessons le ON le.unit_id = un.id
             JOIN curriculum_lesson_records r ON r.lesson_id = le.id
             GROUP BY un.plan_id
         ) t ON t.plan_id = p.id";

    /** @return list<array<string,mixed>> */
    public function allForYear(int $yearId, ?int $gradeId = null, ?int $subjectId = null, ?string $status = null): array
    {
        $sql = self::PLAN_SELECT . ' WHERE p.academic_year_id = :year';
        $params = ['year' => $yearId];

        if ($gradeId !== null) {
            $sql .= ' AND p.grade_id = :grade';
            $params['grade'] = $gradeId;
        }
        if ($subjectId !== null) {
            $sql .= ' AND p.subject_id = :subject';
            $params['subject'] = $subjectId;
        }
        if ($status !== null) {
            $sql .= ' AND p.status = :status';
            $params['status'] = $status;
        }

        $sql .= ' ORDER BY g.sort_order, s.name_en, p.term_no';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(self::PLAN_SELECT . ' WHERE p.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Units of a plan with their own lesson/coverage totals.
     *
     * @return list<array<string,mixed>>
     */
    public function units(int $planId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT un.*,
                    COALESCE(le.lesson_count, 0) AS lesson_count,
                    COALESCE(le.planned_periods, 0) AS planned_periods,
                    COALESCE(rec.taught_periods, 0) AS taught_periods
             FROM curriculum_units un
             LEFT JOIN (
                 SELECT unit_id, COUNT(*) AS lesson_count, COALESCE(SUM(planned_periods), 0) AS planned_periods
                 FROM curriculum_lessons GROUP BY unit_id
             ) le ON le.unit_id = un.id
             LEFT JOIN (
                 SELECT le2.unit_id, COALESCE(SUM(r.periods), 0) AS taught_periods
                 FROM curriculum_lessons le2
                 JOIN curriculum_lesson_records r ON r.lesson_id = le2.id
                 GROUP BY le2.unit_id
             ) rec ON rec.unit_id = un.id
             WHERE un.plan_id = :plan
             ORDER BY un.sequence_no"
        );
        $stmt->execute(['plan' => $planId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Every lesson of a plan, with its unit, planned periods, taught periods,
     * how many classes have had it, and when it was last taught.
     *
     * @return list<array<string,mixed>>
     */
    public function lessons(int $planId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT le.*, un.sequence_no AS unit_sequence, un.title_en AS unit_title_en, un.title_ar AS unit_title_ar,
                    COALESCE(rec.taught_periods, 0) AS taught_periods,
                    COALESCE(rec.class_count, 0) AS class_count,
                    rec.last_taught_on
             FROM curriculum_lessons le
             JOIN curriculum_units un ON un.id = le.unit_id
             LEFT JOIN (
                 SELECT r.lesson_id, COALESCE(SUM(r.periods), 0) AS taught_periods,
                        COUNT(DISTINCT r.class_id) AS class_count, MAX(r.taught_on) AS last_taught_on
                 FROM curriculum_lesson_records r GROUP BY r.lesson_id
             ) rec ON rec.lesson_id = le.id
             WHERE un.plan_id = :plan
             ORDER BY un.sequence_no, le.sequence_no"
        );
        $stmt->execute(['plan' => $planId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array{start_date:string|null,end_date:string|null,label:string}|null */
    public function yearWindow(int $yearId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT start_date, end_date, label FROM academic_years WHERE id = :id'
        );
        $stmt->execute(['id' => $yearId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Every lesson of an approved plan in this year, with enough context for a
     * single "which lesson does this assess?" select. Capped: a school has a
     * few thousand lesson rows at most, and a select is not a browsing screen.
     *
     * @return list<array<string,mixed>>
     */
    public function lessonOptionsForYear(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT le.id, le.title AS lesson_title, le.sequence_no AS lesson_sequence,
                    un.title_en AS unit_title_en, un.title_ar AS unit_title_ar,
                    p.id AS plan_id, p.subject_id, p.grade_id,
                    s.name_en AS subject_name_en, s.name_ar AS subject_name_ar,
                    g.name_en AS grade_name_en, g.name_ar AS grade_name_ar
             FROM curriculum_lessons le
             JOIN curriculum_units un ON un.id = le.unit_id
             JOIN curriculum_plans p ON p.id = un.plan_id
             JOIN subjects s ON s.id = p.subject_id
             JOIN grades g ON g.id = p.grade_id
             WHERE p.academic_year_id = :year AND p.status = 'approved'
             ORDER BY g.sort_order, s.name_en, un.sequence_no, le.sequence_no
             LIMIT 1000"
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * The plan context of one lesson, for validating an assessment link.
     *
     * @return array<string,mixed>|null
     */
    public function lessonContext(int $lessonId): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT le.id, p.id AS plan_id, p.academic_year_id, p.grade_id, p.subject_id, p.status,
                    le.title AS lesson_title
             FROM curriculum_lessons le
             JOIN curriculum_units un ON un.id = le.unit_id
             JOIN curriculum_plans p ON p.id = un.plan_id
             WHERE le.id = :id"
        );
        $stmt->execute(['id' => $lessonId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * How many recorded assessments point at each lesson of a plan.
     *
     * @return array<int,int> lesson id => count
     */
    public function assessmentCounts(int $planId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT le.id AS lesson_id, COUNT(a.id) AS assessment_count
             FROM curriculum_lessons le
             JOIN curriculum_units un ON un.id = le.unit_id
             LEFT JOIN assessments a ON a.curriculum_lesson_id = le.id
             WHERE un.plan_id = :plan
             GROUP BY le.id'
        );
        $stmt->execute(['plan' => $planId]);

        $counts = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $counts[(int) $row['lesson_id']] = (int) $row['assessment_count'];
        }

        return $counts;
    }

    /**
     * How many classroom observations point at each lesson of a plan.
     *
     * @return array<int,int> lesson id => count
     */
    public function observationCounts(int $planId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT le.id AS lesson_id, COUNT(o.id) AS observation_count
             FROM curriculum_lessons le
             JOIN curriculum_units un ON un.id = le.unit_id
             LEFT JOIN rubric_observations o ON o.curriculum_lesson_id = le.id
             WHERE un.plan_id = :plan
             GROUP BY le.id'
        );
        $stmt->execute(['plan' => $planId]);

        $counts = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $counts[(int) $row['lesson_id']] = (int) $row['observation_count'];
        }

        return $counts;
    }

    /** @return list<array<string,mixed>> */
    public function reviewsFor(int $planId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.*, u.full_name AS created_by_name, c.full_name AS completed_by_name
             FROM curriculum_reviews r
             LEFT JOIN users u ON u.id = r.created_by
             LEFT JOIN users c ON c.id = r.completed_by
             WHERE r.plan_id = :plan
             ORDER BY r.review_date DESC, r.id DESC'
        );
        $stmt->execute(['plan' => $planId]);

        return $stmt->fetchAll() ?: [];
    }

    public function createReview(array $data): int
    {
        $stmt = Database::connection()->prepare(
            "INSERT INTO curriculum_reviews
                (plan_id, academic_year_id, review_date, findings_en, findings_ar, actions_en, actions_ar, created_by)
             VALUES (:plan, :year, :review_date, :findings_en, :findings_ar, :actions_en, :actions_ar, :created_by)"
        );
        $stmt->execute($data);

        return (int) Database::connection()->lastInsertId();
    }

    public function findReview(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM curriculum_reviews WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function completeReview(int $id, int $coverage, ?int $userId): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE curriculum_reviews
             SET status = 'completed', coverage_snapshot = :coverage, completed_at = NOW(), completed_by = :by
             WHERE id = :id AND status = 'draft'"
        );
        $stmt->execute(['coverage' => max(0, min(100, $coverage)), 'by' => $userId, 'id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function classesFor(int $yearId, int $gradeId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, name FROM classes
             WHERE academic_year_id = :year AND grade_id = :grade
             ORDER BY name'
        );
        $stmt->execute(['year' => $yearId, 'grade' => $gradeId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @param array{start_date?:string|null,end_date?:string|null} $row */
    public function createPlan(int $yearId, int $gradeId, int $subjectId, int $termNo, ?string $title, ?int $userId): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO curriculum_plans (academic_year_id, grade_id, subject_id, term_no, title, created_by)
             VALUES (:year, :grade, :subject, :term, :title, :user)'
        );
        $stmt->execute([
            'year' => $yearId,
            'grade' => $gradeId,
            'subject' => $subjectId,
            'term' => $termNo,
            'title' => $title,
            'user' => $userId,
        ]);

        return (int) Database::connection()->lastInsertId();
    }

    public function updateTitle(int $planId, ?string $title): void
    {
        $stmt = Database::connection()->prepare('UPDATE curriculum_plans SET title = :title WHERE id = :id');
        $stmt->execute(['title' => $title, 'id' => $planId]);
    }

    public function setStatus(int $planId, string $status, ?int $userId): void
    {
        if ($status === 'approved') {
            $stmt = Database::connection()->prepare(
                'UPDATE curriculum_plans
                    SET status = :status, approved_by = :user, approved_at = CURRENT_TIMESTAMP
                  WHERE id = :id'
            );
            $stmt->execute(['status' => $status, 'user' => $userId, 'id' => $planId]);
            return;
        }

        $stmt = Database::connection()->prepare('UPDATE curriculum_plans SET status = :status WHERE id = :id');
        $stmt->execute(['status' => $status, 'id' => $planId]);
    }

    public function nextUnitSequence(int $planId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(MAX(sequence_no), 0) + 1 FROM curriculum_units WHERE plan_id = :plan'
        );
        $stmt->execute(['plan' => $planId]);

        return (int) $stmt->fetchColumn();
    }

    public function addUnit(int $planId, int $sequence, string $titleEn, ?string $titleAr, ?string $objectives, ?string $competencies, int $plannedPeriods, ?int $startWeek, ?int $endWeek): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO curriculum_units
                (plan_id, sequence_no, title_en, title_ar, objectives, competencies, planned_periods, start_week, end_week)
             VALUES (:plan, :seq, :en, :ar, :objectives, :competencies, :periods, :start, :end)'
        );
        $stmt->execute([
            'plan' => $planId,
            'seq' => $sequence,
            'en' => $titleEn,
            'ar' => $titleAr,
            'objectives' => $objectives,
            'competencies' => $competencies,
            'periods' => $plannedPeriods,
            'start' => $startWeek,
            'end' => $endWeek,
        ]);

        return (int) Database::connection()->lastInsertId();
    }

    public function nextLessonSequence(int $unitId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(MAX(sequence_no), 0) + 1 FROM curriculum_lessons WHERE unit_id = :unit'
        );
        $stmt->execute(['unit' => $unitId]);

        return (int) $stmt->fetchColumn();
    }

    public function addLesson(int $unitId, int $sequence, string $title, ?string $objectives, ?string $resources, int $plannedPeriods): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO curriculum_lessons (unit_id, sequence_no, title, objectives, resources, planned_periods)
             VALUES (:unit, :seq, :title, :objectives, :resources, :periods)'
        );
        $stmt->execute([
            'unit' => $unitId,
            'seq' => $sequence,
            'title' => $title,
            'objectives' => $objectives,
            'resources' => $resources,
            'periods' => $plannedPeriods,
        ]);

        return (int) Database::connection()->lastInsertId();
    }

    /** @return array<string,mixed>|null */
    public function unit(int $unitId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM curriculum_units WHERE id = :id');
        $stmt->execute(['id' => $unitId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    public function lessonWithPlan(int $lessonId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT le.*, un.plan_id, un.title_en AS unit_title_en
             FROM curriculum_lessons le
             JOIN curriculum_units un ON un.id = le.unit_id
             WHERE le.id = :id'
        );
        $stmt->execute(['id' => $lessonId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    public function classRow(int $classId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, name, grade_id, academic_year_id FROM classes WHERE id = :id'
        );
        $stmt->execute(['id' => $classId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Record one lesson for one class on one date. The unique key is what makes
     * a double-posted form a rejected duplicate instead of doubled coverage;
     * the caller maps the resulting integrity error.
     */
    public function recordTeaching(int $lessonId, int $classId, string $taughtOn, int $periods, string $coverage, ?string $notes, ?int $userId): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO curriculum_lesson_records
                (lesson_id, class_id, taught_on, periods, coverage, notes, recorded_by)
             VALUES (:lesson, :class, :date, :periods, :coverage, :notes, :user)'
        );
        $stmt->execute([
            'lesson' => $lessonId,
            'class' => $classId,
            'date' => $taughtOn,
            'periods' => $periods,
            'coverage' => $coverage,
            'notes' => $notes,
            'user' => $userId,
        ]);

        return (int) Database::connection()->lastInsertId();
    }

    /** @return list<array<string,mixed>> */
    public function recordsForLesson(int $lessonId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.*, c.name AS class_name, c.section AS class_section, u.full_name AS recorder_name
             FROM curriculum_lesson_records r
             JOIN classes c ON c.id = r.class_id
             LEFT JOIN users u ON u.id = r.recorded_by
             WHERE r.lesson_id = :lesson
             ORDER BY r.taught_on DESC, r.id DESC'
        );
        $stmt->execute(['lesson' => $lessonId]);

        return $stmt->fetchAll() ?: [];
    }
}
