<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

/**
 * Nizam -- unified school calendar.
 *
 * Every query here reads a date from the module that OWNS it. The calendar
 * never caches or copies those dates, so correcting a due date in homework
 * corrects it in the calendar on the same screen refresh.
 */
final class CalendarRepository
{
    /** @return list<array<string,mixed>> */
    public function events(int $yearId, string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT * FROM calendar_events
             WHERE academic_year_id = :year
               AND starts_on <= :to
               AND COALESCE(ends_on, starts_on) >= :from
             ORDER BY starts_on ASC, id ASC"
        );
        $stmt->execute(['year' => $yearId, 'from' => $from, 'to' => $to]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findEvent(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM calendar_events WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<string,mixed> $data */
    public function createEvent(array $data): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO calendar_events (academic_year_id, title_en, title_ar, description_en, description_ar,
                event_type, starts_on, ends_on, all_day, audience, class_id, grade_id, created_by)
             VALUES (:year, :title_en, :title_ar, :desc_en, :desc_ar, :type, :starts, :ends, :all_day,
                :audience, :class_id, :grade_id, :created_by)'
        );
        $stmt->execute($data);

        return (int) Database::connection()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function updateEvent(int $id, array $data): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE calendar_events SET title_en = :title_en, title_ar = :title_ar,
                description_en = :desc_en, description_ar = :desc_ar, event_type = :type,
                starts_on = :starts, ends_on = :ends, all_day = :all_day, audience = :audience,
                class_id = :class_id, grade_id = :grade_id
             WHERE id = :id'
        );
        $stmt->execute($data + ['id' => $id]);
    }

    public function deleteEvent(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM calendar_events WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    // -------------------------------------------------- module-owned date sources

    /** Academic terms: the authoritative term boundaries. @return list<array<string,mixed>> */
    public function terms(int $yearId, string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, name_en, name_ar, term_number, start_date, end_date
             FROM academic_terms
             WHERE academic_year_id = :year AND start_date <= :to AND end_date >= :from
             ORDER BY start_date ASC'
        );
        $stmt->execute(['year' => $yearId, 'from' => $from, 'to' => $to]);

        return $stmt->fetchAll() ?: [];
    }

    /** Recorded assessments. @return list<array<string,mixed>> */
    public function assessments(int $yearId, string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT a.id, a.title, a.assessment_date AS on_date, a.assessment_type,
                    c.name AS class_name, s.name_en AS subject_en, s.name_ar AS subject_ar
             FROM assessments a
             LEFT JOIN classes c ON c.id = a.class_id
             LEFT JOIN subjects s ON s.id = a.subject_id
             WHERE a.academic_year_id = :year AND a.assessment_date BETWEEN :from AND :to
             ORDER BY a.assessment_date ASC, a.id ASC"
        );
        $stmt->execute(['year' => $yearId, 'from' => $from, 'to' => $to]);

        return $stmt->fetchAll() ?: [];
    }

    /** Homework deadlines (published and closed only: a draft is not the class's workload). @return list<array<string,mixed>> */
    public function homework(int $yearId, string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT h.id, h.title, h.due_on AS on_date, h.homework_type AS kind,
                    c.name AS class_name, s.name_en AS subject_en, s.name_ar AS subject_ar
             FROM homework_assignments h
             LEFT JOIN classes c ON c.id = h.class_id
             LEFT JOIN subjects s ON s.id = h.subject_id
             WHERE h.academic_year_id = :year AND h.due_on BETWEEN :from AND :to
               AND h.status IN ('published', 'closed')
             ORDER BY h.due_on ASC, h.id ASC"
        );
        $stmt->execute(['year' => $yearId, 'from' => $from, 'to' => $to]);

        return $stmt->fetchAll() ?: [];
    }

    /** Project deadlines and milestones. @return list<array<string,mixed>> */
    public function projects(int $yearId, string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.id, p.title_en, p.title_ar, p.due_on AS on_date, p.status,
                    c.name AS class_name, 'deadline' AS kind
             FROM projects p
             LEFT JOIN classes c ON c.id = p.class_id
             WHERE p.academic_year_id = :year AND p.due_on BETWEEN :from AND :to
               AND p.status NOT IN ('archived')
             ORDER BY p.due_on ASC"
        );
        $stmt->execute(['year' => $yearId, 'from' => $from, 'to' => $to]);
        $rows = $stmt->fetchAll() ?: [];

        $stmt = Database::connection()->prepare(
            "SELECT ms.id, ms.id AS milestone_id, ms.title_en, ms.title_ar, ms.due_on AS on_date, ms.status,
                    p.id AS project_id, p.title_en AS project_en, p.title_ar AS project_ar,
                    c.name AS class_name, 'milestone' AS kind
             FROM project_milestones ms
             JOIN projects p ON p.id = ms.project_id
             LEFT JOIN classes c ON c.id = p.class_id
             WHERE p.academic_year_id = :year AND ms.due_on BETWEEN :from AND :to
               AND p.status NOT IN ('archived')
             ORDER BY ms.due_on ASC"
        );
        $stmt->execute(['year' => $yearId, 'from' => $from, 'to' => $to]);

        return array_merge($rows, $stmt->fetchAll() ?: []);
    }

    /** Open Executive Office tasks by due date. @return list<array<string,mixed>> */
    public function executiveTasks(string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT t.id, t.reference, t.title, t.due_on AS on_date, t.priority, t.status
             FROM executive_tasks t
             WHERE t.due_on BETWEEN :from AND :to
               AND t.status NOT IN ('completed', 'cancelled')
             ORDER BY t.due_on ASC"
        );
        $stmt->execute(['from' => $from, 'to' => $to]);

        return $stmt->fetchAll() ?: [];
    }

    /** Scheduled Executive Office meetings. @return list<array<string,mixed>> */
    public function executiveMeetings(string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT id, title, CAST(scheduled_at AS DATE) AS on_date, CAST(scheduled_at AS TIME) AS at_time,
                    location, status
             FROM executive_meetings
             WHERE CAST(scheduled_at AS DATE) BETWEEN :from AND :to
             ORDER BY scheduled_at ASC"
        );
        $stmt->execute(['from' => $from, 'to' => $to]);

        return $stmt->fetchAll() ?: [];
    }

    /** Support-plan review dates. @return list<array<string,mixed>> */
    public function supportReviews(int $yearId, string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.id, p.reason, p.review_on AS on_date, s.full_name, s.id AS student_id
             FROM intervention_plans p
             JOIN students s ON s.id = p.student_id
             WHERE p.academic_year_id = :year AND p.review_on BETWEEN :from AND :to
               AND p.status IN ('open', 'monitoring')
             ORDER BY p.review_on ASC"
        );
        $stmt->execute(['year' => $yearId, 'from' => $from, 'to' => $to]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function classesForYear(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.name FROM classes c WHERE c.academic_year_id = :year AND c.is_active = 1 ORDER BY c.name ASC'
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function grades(): array
    {
        return Database::connection()->query('SELECT id, name_en, name_ar FROM grades ORDER BY sort_order ASC')
            ->fetchAll() ?: [];
    }
}
