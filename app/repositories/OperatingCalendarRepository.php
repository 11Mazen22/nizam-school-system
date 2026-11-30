<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * REQ-A.3 -- operating pattern and recurring processes.
 *
 * The pattern is configuration, not code: which weekdays the school operates,
 * and which processes repeat every week. Nothing here is seeded, and routines
 * are deactivated rather than deleted.
 */
final class OperatingCalendarRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return array<int,bool> weekday => is_operating, only for configured rows */
    public function configuredWeekdays(int $yearId): array
    {
        $stmt = $this->db->prepare(
            'SELECT weekday, is_operating FROM operating_weekdays WHERE academic_year_id = :year'
        );
        $stmt->execute(['year' => $yearId]);

        $out = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $out[(int) $row['weekday']] = (bool) $row['is_operating'];
        }

        return $out;
    }

    public function saveWeekday(int $yearId, int $weekday, bool $operating, ?int $actorId, string $at): void
    {
        // Portable upsert: MariaDB and PostgreSQL share neither `ON DUPLICATE
        // KEY` nor `ON CONFLICT … DO UPDATE` syntax, so the row is found first.
        $find = $this->db->prepare(
            'SELECT id FROM operating_weekdays WHERE academic_year_id = :year AND weekday = :weekday'
        );
        $find->execute(['year' => $yearId, 'weekday' => $weekday]);
        $id = $find->fetchColumn();

        if ($id !== false && $id !== null) {
            $update = $this->db->prepare(
                'UPDATE operating_weekdays
                    SET is_operating = :operating, updated_by = :actor, updated_at = :at
                  WHERE id = :id'
            );
            $update->execute([
                'operating' => $operating ? 1 : 0,
                'actor' => $actorId,
                'at' => $at,
                'id' => (int) $id,
            ]);

            return;
        }

        $insert = $this->db->prepare(
            'INSERT INTO operating_weekdays (academic_year_id, weekday, is_operating, updated_by, updated_at)
             VALUES (:year, :weekday, :operating, :actor, :at)'
        );
        $insert->execute([
            'year' => $yearId,
            'weekday' => $weekday,
            'operating' => $operating ? 1 : 0,
            'actor' => $actorId,
            'at' => $at,
        ]);
    }

    public function clearWeekdays(int $yearId): void
    {
        $stmt = $this->db->prepare('DELETE FROM operating_weekdays WHERE academic_year_id = :year');
        $stmt->execute(['year' => $yearId]);
    }

    /** @return list<array<string,mixed>> */
    public function routines(int $yearId, bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM calendar_routines WHERE academic_year_id = :year';
        if ($activeOnly) {
            // is_active is native BOOLEAN on PostgreSQL and TINYINT on MySQL;
            // TRUE is 1 on MySQL and the only valid literal on PostgreSQL.
            $sql .= ' AND is_active = TRUE';
        }
        $sql .= ' ORDER BY weekday ASC, title_en ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findRoutine(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM calendar_routines WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->fetch() ?: null;
    }

    public function createRoutine(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO calendar_routines
                (academic_year_id, title_en, title_ar, weekday, event_type, audience, notes, is_active, created_by, created_at)
             VALUES (:year, :en, :ar, :weekday, :type, :audience, :notes, 1, :actor, :at)'
        );
        $stmt->execute([
            'year' => $data['academic_year_id'],
            'en' => $data['title_en'],
            'ar' => $data['title_ar'],
            'weekday' => $data['weekday'],
            'type' => $data['event_type'],
            'audience' => $data['audience'],
            'notes' => $data['notes'],
            'actor' => $data['created_by'],
            'at' => $data['now'],
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function setRoutineActive(int $id, bool $active): void
    {
        $stmt = $this->db->prepare('UPDATE calendar_routines SET is_active = :active WHERE id = :id');
        $stmt->execute(['active' => $active ? 1 : 0, 'id' => $id]);
    }

    /** The year row itself, so the annual summary never assumes a window. */
    public function year(int $yearId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM academic_years WHERE id = :id');
        $stmt->execute(['id' => $yearId]);

        return $stmt->fetch() ?: null;
    }

    /**
     * Dates inside the year that a whole-school holiday or closure covers, so
     * teaching days are not counted on a day the school is shut.
     *
     * @return list<string>
     */
    public function closureDates(int $yearId, string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            "SELECT starts_on, ends_on
               FROM calendar_events
              WHERE academic_year_id = :year
                AND event_type IN ('holiday', 'closure')
                AND class_id IS NULL
                AND grade_id IS NULL
                AND starts_on <= :to
                AND COALESCE(ends_on, starts_on) >= :from"
        );
        $stmt->execute(['year' => $yearId, 'from' => $from, 'to' => $to]);

        $dates = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $start = new \DateTimeImmutable((string) $row['starts_on']);
            $end = new \DateTimeImmutable((string) ($row['ends_on'] ?? $row['starts_on']));
            if ($end < $start) {
                $end = $start;
            }
            for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
                $key = $day->format('Y-m-d');
                // The event window may extend beyond the year; only where the
                // school would otherwise be open does the closure matter.
                if ($key >= $from && $key <= $to) {
                    $dates[$key] = true;
                }
            }
        }

        return array_keys($dates);
    }

    /** @return list<array{start_date:string,end_date:string}> */
    public function termSpans(int $yearId): array
    {
        $stmt = $this->db->prepare(
            'SELECT start_date, end_date FROM academic_terms WHERE academic_year_id = :year ORDER BY term_number ASC'
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }
}
