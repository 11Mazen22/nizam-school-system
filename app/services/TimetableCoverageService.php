<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\RoomRepository;
use App\Repositories\TeacherAssignmentRepository;
use RuntimeException;

/**
 * Nizam -- timetable coverage and room quality.
 *
 * Two questions the grid could not answer before:
 *
 *  1. Is the timetable COMPLETE? The school declares a weekly load per
 *     (teacher, subject, class) on the assignment screen. The grid should
 *     contain exactly that many cells. A shortfall is an unfilled lesson; a
 *     surplus is a lesson nobody declared, which is usually a typo.
 *
 *  2. Is the timetable PLACEABLE? A lesson in a room smaller than the class, or
 *     a room booked twice at the same time, is a real scheduling fault even
 *     though the class and teacher constraints are satisfied.
 *
 * Both are read-only reports. Fixing coverage happens on the grid or the
 * assignment screen; fixing rooms happens in the room list. Nothing here writes
 * a lesson of its own -- an automatic fill would invent decisions the school
 * never made.
 */
final class TimetableCoverageService
{
    public const ERR_CODE = 'code';
    public const ERR_NAME = 'name';
    public const ERR_DUPLICATE = 'duplicate';
    public const ERR_CAPACITY = 'capacity';
    public const ERR_KIND = 'kind';
    public const ERR_NOT_FOUND = 'not_found';
    public const ERR_ROOM = 'room';
    public const ERR_ROOM_TAKEN = 'room_taken';
    public const ERR_ROOM_INACTIVE = 'room_inactive';

    public const ROOM_KINDS = ['classroom', 'lab', 'library', 'gym', 'hall', 'office', 'other'];

    public function __construct(
        private readonly RoomRepository $rooms = new RoomRepository(),
        private readonly TeacherAssignmentRepository $assignments = new TeacherAssignmentRepository(),
    ) {
    }

    /**
     * Declared load vs cells actually on the grid.
     *
     * @return array{
     *   rows:list<array<string,mixed>>,
     *   gaps:int,surplus:int,complete:int,total_declared:int,total_placed:int,
     *   placed_without_declaration:list<array<string,mixed>>
     * }
     */
    public function coverage(int $yearId): array
    {
        $declared = $this->declaredLoads($yearId);
        $placed = $this->placedLoads($yearId);

        $rows = [];
        $gaps = 0;
        $surplus = 0;
        $complete = 0;
        $totalDeclared = 0;
        $totalPlaced = 0;

        foreach ($declared as $key => $row) {
            $cells = $placed[$key]['lessons'] ?? 0;
            $expected = (int) $row['weekly_periods'];
            $totalDeclared += $expected;
            $totalPlaced += $cells;

            $state = 'complete';
            if ($cells < $expected) {
                $state = 'gap';
                $gaps++;
            } elseif ($cells > $expected) {
                $state = 'surplus';
                $surplus++;
            } else {
                $complete++;
            }

            $rows[] = [
                'teacher_id' => (int) $row['teacher_id'],
                'teacher_name' => (string) $row['teacher_name'],
                'class_id' => (int) $row['class_id'],
                'class_name' => (string) $row['class_name'],
                'subject_id' => (int) $row['subject_id'],
                'subject_en' => (string) $row['subject_en'],
                'subject_ar' => (string) $row['subject_ar'],
                'expected' => $expected,
                'placed' => $cells,
                'difference' => $cells - $expected,
                'state' => $state,
            ];
            unset($placed[$key]);
        }

        // A lesson on the grid with no assignment row at all: the grid carries
        // work the school never declared, so its load report is wrong.
        $undeclared = [];
        foreach ($placed as $leftover) {
            $undeclared[] = [
                'teacher_id' => (int) $leftover['teacher_id'],
                'teacher_name' => (string) $leftover['teacher_name'],
                'class_id' => (int) $leftover['class_id'],
                'class_name' => (string) $leftover['class_name'],
                'subject_id' => (int) $leftover['subject_id'],
                'subject_en' => (string) $leftover['subject_en'],
                'subject_ar' => (string) $leftover['subject_ar'],
                'lessons' => (int) $leftover['lessons'],
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [$a['state'] === 'complete', abs($b['difference']), $a['class_name']]
            <=> [$b['state'] === 'complete', abs($a['difference']), $b['class_name']]);

        return [
            'rows' => $rows,
            'gaps' => $gaps,
            'surplus' => $surplus,
            'complete' => $complete,
            'total_declared' => $totalDeclared,
            'total_placed' => $totalPlaced,
            'placed_without_declaration' => $undeclared,
        ];
    }

    /**
     * One teacher's own coverage: the same comparison, narrowed so a teacher
     * can see their own shortfall without reading the whole school.
     *
     * @return array{totals:array{expected:int,placed:int},rows:list<array<string,mixed>>}
     */
    public function coverageForTeacher(int $yearId, int $teacherId): array
    {
        $all = $this->coverage($yearId);
        $rows = array_values(array_filter(
            $all['rows'],
            static fn (array $row): bool => $row['teacher_id'] === $teacherId
        ));
        $expected = array_sum(array_column($rows, 'expected'));
        $placed = array_sum(array_column($rows, 'placed'));

        return ['totals' => ['expected' => $expected, 'placed' => $placed], 'rows' => $rows];
    }

    /**
     * Everything wrong with the "where" of the timetable.
     *
     * @return array{
     *   unplaced:int, capacity:list<array<string,mixed>>, unplaced_lessons:list<array<string,mixed>>,
     *   rooms:list<array<string,mixed>>
     * }
     */
    public function roomReport(int $yearId): array
    {
        $lessonsByRoom = $this->rooms->lessonsByRoom($yearId);
        $rooms = $this->rooms->all(true);
        foreach ($rooms as &$room) {
            $room['lessons'] = $lessonsByRoom[(int) $room['id']] ?? 0;
        }
        unset($room);

        $stmt = Database::connection()->prepare(
            "SELECT t.id, t.day_of_week, t.period_number, c.name AS class_name,
                    s.name_en AS subject_en, s.name_ar AS subject_ar, te.full_name AS teacher_name
             FROM timetables t
             JOIN classes c ON c.id = t.class_id
             JOIN subjects s ON s.id = t.subject_id
             LEFT JOIN teachers te ON te.id = t.teacher_id
             WHERE t.academic_year_id = :year AND t.room_id IS NULL
             ORDER BY t.day_of_week ASC, t.period_number ASC, c.name ASC"
        );
        $stmt->execute(['year' => $yearId]);
        $unplacedLessons = $stmt->fetchAll() ?: [];

        return [
            'unplaced' => count($unplacedLessons),
            'capacity' => $this->rooms->capacityWarnings($yearId),
            'unplaced_lessons' => $unplacedLessons,
            'rooms' => $rooms,
        ];
    }

    /**
     * Which rooms are free at one exact day+period, so the grid can offer a
     * real choice instead of a free-text box.
     *
     * @return list<array<string,mixed>>
     */
    public function freeRooms(int $yearId, int $day, int $period, ?int $excludeTimetableId = null): array
    {
        $free = [];
        foreach ($this->rooms->all(true) as $room) {
            if ($this->rooms->slotTaken($yearId, (int) $room['id'], $day, $period, $excludeTimetableId)) {
                continue;
            }
            $free[] = $room;
        }

        return $free;
    }

    /** @param array<string,mixed> $input */
    public function createRoom(array $input): int
    {
        $data = $this->roomInput($input, null);
        if ($this->rooms->findByCode((string) $data['code']) !== null) {
            throw new RuntimeException(self::ERR_DUPLICATE);
        }
        $id = $this->rooms->create($data);
        ActivityLogger::log('timetable.room_created', 'rooms', $id, 'Room added: ' . $data['code']);

        return $id;
    }

    /** @param array<string,mixed> $input */
    public function updateRoom(int $id, array $input): void
    {
        $existing = $this->rooms->find($id);
        if ($existing === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        $data = $this->roomInput($input, $existing);
        $sameCode = $this->rooms->findByCode((string) $data['code']);
        if ($sameCode !== null && (int) $sameCode['id'] !== $id) {
            throw new RuntimeException(self::ERR_DUPLICATE);
        }
        $this->rooms->update($id, $data);
        ActivityLogger::log('timetable.room_updated', 'rooms', $id, 'Room corrected: ' . $data['code']);
    }

    /**
     * Deactivate rather than delete: a room that carried lessons is part of the
     * record of where those lessons happened.
     */
    public function deactivateRoom(int $id): void
    {
        $existing = $this->rooms->find($id);
        if ($existing === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        $this->rooms->deactivate($id);
        ActivityLogger::log('timetable.room_deactivated', 'rooms', $id, 'Room deactivated: ' . (string) $existing['code']);
    }

    /** @return array<string,mixed>|null */
    public function findRoom(int $id): ?array
    {
        return $this->rooms->find($id);
    }

    /** @return list<array<string,mixed>> */
    public function rooms(bool $activeOnly = true): array
    {
        return $this->rooms->all($activeOnly);
    }

    public function roomSlotTaken(int $yearId, int $roomId, int $day, int $period, ?int $excludeTimetableId = null): bool
    {
        return $this->rooms->slotTaken($yearId, $roomId, $day, $period, $excludeTimetableId);
    }

    /** @param array<string,mixed>|null $existing */
    private function roomInput(array $input, ?array $existing): array
    {
        $code = strtoupper(trim((string) ($input['code'] ?? '')));
        if ($code === '' || mb_strlen($code) > 30 || preg_match('/^[A-Z0-9][A-Z0-9._\-\/ ]*$/', $code) !== 1) {
            throw new RuntimeException(self::ERR_CODE);
        }
        $nameEn = trim((string) ($input['name_en'] ?? ''));
        $nameAr = trim((string) ($input['name_ar'] ?? ''));
        if (mb_strlen($nameEn) < 2 || mb_strlen($nameAr) < 2) {
            throw new RuntimeException(self::ERR_NAME);
        }
        $kind = (string) ($input['kind'] ?? 'classroom');
        if (!in_array($kind, self::ROOM_KINDS, true)) {
            throw new RuntimeException(self::ERR_KIND);
        }
        $capacity = trim((string) ($input['capacity'] ?? ''));
        if ($capacity !== '') {
            if (preg_match('/^\d+$/', $capacity) !== 1) {
                throw new RuntimeException(self::ERR_CAPACITY);
            }
            $capacity = (int) $capacity;
            if ($capacity < 1 || $capacity > 2000) {
                throw new RuntimeException(self::ERR_CAPACITY);
            }
        } else {
            $capacity = null;
        }

        $building = trim((string) ($input['building'] ?? ''));
        $isActive = array_key_exists('is_active', $input)
            ? ($input['is_active'] === '1' ? 1 : 0)
            : (int) ($existing['is_active'] ?? 1);

        return [
            'code' => $code,
            'name_en' => mb_substr($nameEn, 0, 120),
            'name_ar' => mb_substr($nameAr, 0, 120),
            'capacity' => $capacity,
            'building' => $building === '' ? null : mb_substr($building, 0, 80),
            'kind' => $kind,
            'is_active' => $isActive,
        ];
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function declaredLoads(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT a.teacher_id, te.full_name AS teacher_name, a.class_id, c.name AS class_name,
                    a.subject_id, s.name_en AS subject_en, s.name_ar AS subject_ar, a.weekly_periods
             FROM teacher_assignments a
             JOIN teachers te ON te.id = a.teacher_id
             JOIN classes c ON c.id = a.class_id
             JOIN subjects s ON s.id = a.subject_id
             WHERE a.academic_year_id = :year AND a.status = 'active'"
        );
        $stmt->execute(['year' => $yearId]);

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[$this->key($row)] = $row;
        }

        return $rows;
    }

    /** @return array<string,array<string,mixed>> */
    private function placedLoads(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT t.teacher_id, te.full_name AS teacher_name, t.class_id, c.name AS class_name,
                    t.subject_id, s.name_en AS subject_en, s.name_ar AS subject_ar, COUNT(*) AS lessons
             FROM timetables t
             JOIN teachers te ON te.id = t.teacher_id
             JOIN classes c ON c.id = t.class_id
             JOIN subjects s ON s.id = t.subject_id
             WHERE t.academic_year_id = :year AND t.teacher_id IS NOT NULL
             GROUP BY t.teacher_id, te.full_name, t.class_id, c.name, t.subject_id, s.name_en, s.name_ar"
        );
        $stmt->execute(['year' => $yearId]);

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[$this->key($row)] = $row;
        }

        return $rows;
    }

    /** @param array<string,mixed> $row */
    private function key(array $row): string
    {
        return (int) $row['teacher_id'] . ':' . (int) $row['class_id'] . ':' . (int) $row['subject_id'];
    }
}
