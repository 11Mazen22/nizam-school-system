<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

/**
 * Nizam -- rooms and the timetable quality signals that depend on them.
 *
 * Rooms are a first-class list because a timetable without "where" is only half
 * a timetable, and because capacity and double-booking are questions about a
 * room, not about a class.
 */
final class RoomRepository
{
    /** @return list<array<string,mixed>> */
    public function all(bool $activeOnly = true): array
    {
        $sql = 'SELECT * FROM rooms' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY code ASC, id ASC';

        return Database::connection()->query($sql)->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM rooms WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    public function findByCode(string $code): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM rooms WHERE code = :code');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO rooms (code, name_en, name_ar, capacity, building, kind, is_active)
             VALUES (:code, :name_en, :name_ar, :capacity, :building, :kind, :is_active)'
        );
        $stmt->execute($data);

        return (int) Database::connection()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE rooms SET code = :code, name_en = :name_en, name_ar = :name_ar, capacity = :capacity,
                building = :building, kind = :kind, is_active = :is_active
             WHERE id = :id'
        );
        $stmt->execute($data + ['id' => $id]);
    }

    /**
     * A room with lessons on the current grid is deactivated, never deleted --
     * deleting it would quietly empty those cells and lose the evidence that a
     * lesson was ever scheduled there.
     */
    public function deactivate(int $id): void
    {
        Database::connection()->prepare('UPDATE rooms SET is_active = 0 WHERE id = :id')->execute(['id' => $id]);
    }

    public function lessonCount(int $roomId, int $yearId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM timetables WHERE room_id = :room AND academic_year_id = :year'
        );
        $stmt->execute(['room' => $roomId, 'year' => $yearId]);

        return (int) $stmt->fetchColumn();
    }

    /** @return array<int,int> room_id => lessons on the grid this year */
    public function lessonsByRoom(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT room_id, COUNT(*) AS lessons FROM timetables
             WHERE academic_year_id = :year AND room_id IS NOT NULL
             GROUP BY room_id'
        );
        $stmt->execute(['year' => $yearId]);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['room_id']] = (int) $row['lessons'];
        }

        return $map;
    }

    /** Is this room already booked by another lesson at that time? */
    public function slotTaken(int $yearId, int $roomId, int $day, int $period, ?int $excludeTimetableId = null): bool
    {
        $sql = 'SELECT id FROM timetables
                WHERE academic_year_id = :year AND room_id = :room AND day_of_week = :day AND period_number = :period';
        $params = ['year' => $yearId, 'room' => $roomId, 'day' => $day, 'period' => $period];
        if ($excludeTimetableId !== null) {
            $sql .= ' AND id <> :excl';
            $params['excl'] = $excludeTimetableId;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Rooms whose lessons exceed the class enrolled size. Joined to the live
     * enrollment count, so a class that grew after the timetable was written is
     * reported rather than assumed fine.
     *
     * @return list<array<string,mixed>>
     */
    public function capacityWarnings(int $yearId): array
    {
        // PostgreSQL refuses a select-list alias in HAVING and has no SIGNED
        // cast, so the grouped result is filtered and ordered in an outer
        // query. Both engines accept this shape.
        $stmt = Database::connection()->prepare(
            "SELECT * FROM (
                 SELECT r.id AS room_id, r.code AS room_code, r.name_en, r.name_ar, r.capacity,
                        c.id AS class_id, c.name AS class_name,
                        COUNT(*) AS lessons,
                        (SELECT COUNT(*) FROM student_enrollments e
                         WHERE e.class_id = c.id AND e.academic_year_id = :year2 AND e.status = 'active') AS enrolled
                 FROM timetables t
                 JOIN rooms r ON r.id = t.room_id
                 JOIN classes c ON c.id = t.class_id
                 WHERE t.academic_year_id = :year
                   AND r.capacity IS NOT NULL
                 GROUP BY r.id, r.code, r.name_en, r.name_ar, r.capacity, c.id, c.name
             ) warnings
             WHERE warnings.enrolled > warnings.capacity
             ORDER BY (warnings.enrolled - warnings.capacity) DESC, warnings.room_code ASC"
        );
        $stmt->execute(['year' => $yearId, 'year2' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }
}
