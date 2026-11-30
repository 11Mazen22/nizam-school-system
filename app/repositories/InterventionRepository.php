<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

/**
 * Nizam -- intervention plan persistence.
 *
 * Records only. The evidence a plan refers to (attendance, assessment
 * outcomes, incident reports) is read from the modules that own it; nothing
 * here copies those numbers into a second, drifting table.
 */
final class InterventionRepository
{
    private const SELECT = "SELECT p.*, s.full_name, s.student_code,
                c.name AS class_name, g.name_en AS grade_name_en, g.name_ar AS grade_name_ar,
                sub.name_en AS subject_en, sub.name_ar AS subject_ar,
                u.full_name AS owner_name,
                (SELECT COUNT(*) FROM intervention_updates iu WHERE iu.intervention_id = p.id) AS update_count,
                (SELECT MAX(iu.recorded_on) FROM intervention_updates iu WHERE iu.intervention_id = p.id) AS last_update_on
         FROM intervention_plans p
         JOIN students s ON s.id = p.student_id
         LEFT JOIN classes c ON c.id = p.class_id
         LEFT JOIN grades g ON g.id = c.grade_id
         LEFT JOIN subjects sub ON sub.id = p.subject_id
         LEFT JOIN users u ON u.id = p.owner_user_id";

    /** @return list<array<string,mixed>> */
    public function allForYear(int $yearId, ?string $status = null, ?string $reason = null, ?int $classId = null): array
    {
        $sql = self::SELECT . ' WHERE p.academic_year_id = :year';
        $params = ['year' => $yearId];
        if ($status !== null) {
            $sql .= ' AND p.status = :status';
            $params['status'] = $status;
        }
        if ($reason !== null) {
            $sql .= ' AND p.reason = :reason';
            $params['reason'] = $reason;
        }
        if ($classId !== null) {
            $sql .= ' AND p.class_id = :class';
            $params['class'] = $classId;
        }
        $sql .= " ORDER BY CASE p.status WHEN 'open' THEN 1 WHEN 'monitoring' THEN 2
                               WHEN 'achieved' THEN 3 WHEN 'closed' THEN 4 ELSE 5 END,
                           p.review_on IS NULL, p.review_on ASC, p.id DESC
                  LIMIT 300";

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function forStudent(int $studentId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            self::SELECT . ' WHERE p.student_id = :student AND p.academic_year_id = :year
             ORDER BY CASE p.status WHEN \'open\' THEN 1 WHEN \'monitoring\' THEN 2
                           WHEN \'achieved\' THEN 3 WHEN \'closed\' THEN 4 ELSE 5 END, p.id DESC'
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(self::SELECT . ' WHERE p.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function updatesFor(int $interventionId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT iu.*, u.full_name AS recorded_by_name
             FROM intervention_updates iu
             LEFT JOIN users u ON u.id = iu.recorded_by
             WHERE iu.intervention_id = :id
             ORDER BY iu.recorded_on ASC, iu.id ASC'
        );
        $stmt->execute(['id' => $interventionId]);

        return $stmt->fetchAll() ?: [];
    }

    /** The student's class for the year, used to snapshot the plan's context. */
    public function classForStudent(int $studentId, int $yearId): ?int
    {
        $stmt = Database::connection()->prepare(
            "SELECT class_id FROM student_enrollments
             WHERE student_id = :student AND academic_year_id = :year
               AND status IN ('active', 'repeated')
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);
        $classId = $stmt->fetchColumn();

        return $classId === false || $classId === null ? null : (int) $classId;
    }

    public function userExists(int $userId): bool
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM users WHERE id = :id');
        $stmt->execute(['id' => $userId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(array $data): int
    {
        $stmt = Database::connection()->prepare(
            "INSERT INTO intervention_plans
                (academic_year_id, student_id, class_id, subject_id, reason, concern, baseline, target,
                 owner_user_id, started_on, review_on, status, created_by)
             VALUES
                (:year, :student, :class, :subject, :reason, :concern, :baseline, :target,
                 :owner, :started, :review, 'open', :created_by)"
        );
        $stmt->execute($data);

        return (int) Database::connection()->lastInsertId();
    }

    /** One open plan per student, subject and reason: a second identical plan helps nobody. */
    public function hasOpenPlan(int $studentId, int $yearId, ?int $subjectId, string $reason): bool
    {
        $sql = "SELECT COUNT(*) FROM intervention_plans
                WHERE student_id = :student AND academic_year_id = :year
                  AND reason = :reason AND status IN ('open', 'monitoring')";
        $params = ['student' => $studentId, 'year' => $yearId, 'reason' => $reason];
        if ($subjectId === null) {
            $sql .= ' AND subject_id IS NULL';
        } else {
            $sql .= ' AND subject_id = :subject';
            $params['subject'] = $subjectId;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Correct the plan's own wording and review date. The follow-up log is a
     * separate append-only table and is never touched here.
     */
    public function updateFields(int $id, string $concern, string $target, ?string $reviewOn): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE intervention_plans
             SET concern = :concern, target = :target, review_on = :review
             WHERE id = :id'
        );
        $stmt->execute([
            'concern' => $concern,
            'target' => $target,
            'review' => $reviewOn,
            'id' => $id,
        ]);
    }

    /**
     * Open plans whose review date has passed, across every year, with the
     * person accountable for them. Drives the notification sweep.
     *
     * @return list<array<string,mixed>>
     */
    public function openOverdue(string $today): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT id, academic_year_id, student_id, owner_user_id, review_on
             FROM intervention_plans
             WHERE status IN ('open', 'monitoring')
               AND review_on IS NOT NULL AND review_on < :today
             ORDER BY review_on ASC, id ASC"
        );
        $stmt->execute(['today' => $today]);

        return $stmt->fetchAll() ?: [];
    }

    public function addUpdate(int $interventionId, string $note, string $progress, string $date, ?int $userId): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO intervention_updates (intervention_id, note, progress, recorded_on, recorded_by)
             VALUES (:plan, :note, :progress, :date, :user)'
        );
        $stmt->execute([
            'plan' => $interventionId,
            'note' => $note,
            'progress' => $progress,
            'date' => $date,
            'user' => $userId,
        ]);
    }

    public function setStatus(int $id, string $status): void
    {
        $stmt = Database::connection()->prepare('UPDATE intervention_plans SET status = :status WHERE id = :id');
        $stmt->execute(['status' => $status, 'id' => $id]);
    }

    public function close(int $id, string $status, string $outcome, string $date): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE intervention_plans
             SET status = :status, outcome = :outcome, closed_on = :closed
             WHERE id = :id'
        );
        $stmt->execute(['status' => $status, 'outcome' => $outcome, 'closed' => $date, 'id' => $id]);
    }

    /** @return array<string,int> */
    public function countsForYear(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT status, COUNT(*) AS total FROM intervention_plans
             WHERE academic_year_id = :year GROUP BY status"
        );
        $stmt->execute(['year' => $yearId]);

        $counts = ['open' => 0, 'monitoring' => 0, 'achieved' => 0, 'closed' => 0];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        return $counts;
    }
}
