<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CalendarRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Nizam -- unified school calendar.
 *
 * One screen that answers "what is happening, and when", assembled from the
 * modules that already own each date. Nothing is copied: a corrected homework
 * deadline, a moved assessment or a rescheduled meeting appears in the calendar
 * on the next request because the calendar reads the source row, not a copy of
 * it.
 *
 * Each entry therefore carries:
 *   source  -- which module owns it (term, assessment, homework, project, ...)
 *   href    -- where to go to change it (or null for a read-only source)
 *   date    -- the single date it hangs on
 */
final class CalendarService
{
    public const ERR_YEAR         = 'year';
    public const ERR_TITLE        = 'title';
    public const ERR_DATES        = 'dates';
    public const ERR_TYPE         = 'type';
    public const ERR_AUDIENCE     = 'audience';
    public const ERR_CLASS        = 'class';
    public const ERR_NOT_FOUND    = 'not_found';

    public const EVENT_TYPES = ['holiday', 'closure', 'event', 'meeting', 'deadline', 'note'];
    public const AUDIENCES = ['all', 'staff', 'students', 'families'];

    /** The module sources a caller may filter to. */
    public const SOURCES = ['term', 'assessment', 'homework', 'project', 'task', 'meeting', 'review', 'event', 'routine'];

    private CalendarRepository $repository;

    public function __construct(?CalendarRepository $repository = null)
    {
        $this->repository = $repository ?? new CalendarRepository();
    }

    /**
     * Every dated item in a window, normalised into one shape.
     *
     * @return list<array<string,mixed>>
     */
    public function between(int $yearId, string $from, string $to, ?array $sources = null): array
    {
        $sources = $sources ?? self::SOURCES;
        $items = [];

        if (in_array('term', $sources, true)) {
            foreach ($this->repository->terms($yearId, $from, $to) as $row) {
                // A term is a span, not a point, so it is reported on its own
                // start date and again on its end date rather than being
                // flattened into one arbitrary day. A boundary outside the
                // requested window is not moved into it: showing "term ends"
                // on a day it does not end would be a lie.
                $start = (string) $row['start_date'];
                $end = (string) $row['end_date'];
                if ($start >= $from && $start <= $to) {
                    $items[] = $this->item('term_start', $start, $row['name_en'], $row['name_ar'], (int) $row['id'], null, ['term' => (int) $row['term_number']]);
                }
                if ($end >= $from && $end <= $to) {
                    $items[] = $this->item('term_end', $end, $row['name_en'], $row['name_ar'], (int) $row['id'], null, ['term' => (int) $row['term_number']]);
                }
            }
        }

        if (in_array('assessment', $sources, true)) {
            foreach ($this->repository->assessments($yearId, $from, $to) as $row) {
                $items[] = $this->item(
                    'assessment',
                    (string) $row['on_date'],
                    trim((string) $row['title']) !== '' ? (string) $row['title'] : (string) $row['subject_en'],
                    trim((string) $row['title']) !== '' ? (string) $row['title'] : (string) $row['subject_ar'],
                    (int) $row['id'],
                    '/assessments/weekly/' . (int) $row['id'],
                    ['class' => $row['class_name'], 'type' => $row['assessment_type']]
                );
            }
        }

        if (in_array('homework', $sources, true)) {
            foreach ($this->repository->homework($yearId, $from, $to) as $row) {
                $items[] = $this->item(
                    'homework',
                    (string) $row['on_date'],
                    (string) $row['title'],
                    (string) $row['title'],
                    (int) $row['id'],
                    '/homework/' . (int) $row['id'],
                    ['class' => $row['class_name'], 'subject' => $row['subject_en']]
                );
            }
        }

        if (in_array('project', $sources, true)) {
            foreach ($this->repository->projects($yearId, $from, $to) as $row) {
                $isMilestone = (string) $row['kind'] === 'milestone';
                $items[] = $this->item(
                    (string) $row['kind'],
                    (string) $row['on_date'],
                    (string) ($row['title_en'] ?? $row['project_en'] ?? ''),
                    (string) ($row['title_ar'] ?? $row['project_ar'] ?? ''),
                    // A milestone keeps its own identity (so two milestones due on
                    // the same day are two entries) but always links to its
                    // project, which is the screen that owns it.
                    $isMilestone ? (int) $row['milestone_id'] : (int) $row['id'],
                    '/projects/' . (int) ($row['project_id'] ?? $row['id']),
                    ['class' => $row['class_name'], 'project' => $row['project_en'] ?? null]
                );
            }
        }

        if (in_array('task', $sources, true)) {
            foreach ($this->repository->executiveTasks($from, $to) as $row) {
                $items[] = $this->item(
                    'task',
                    (string) $row['on_date'],
                    (string) $row['title'],
                    (string) $row['title'],
                    (int) $row['id'],
                    '/executive/tasks/' . (int) $row['id'],
                    ['priority' => $row['priority'], 'reference' => $row['reference']]
                );
            }
        }

        if (in_array('meeting', $sources, true)) {
            foreach ($this->repository->executiveMeetings($from, $to) as $row) {
                $items[] = $this->item(
                    'meeting',
                    (string) $row['on_date'],
                    (string) $row['title'],
                    (string) $row['title'],
                    (int) $row['id'],
                    '/executive/meetings/' . (int) $row['id'],
                    ['time' => substr((string) $row['at_time'], 0, 5), 'location' => $row['location']]
                );
            }
        }

        if (in_array('review', $sources, true)) {
            foreach ($this->repository->supportReviews($yearId, $from, $to) as $row) {
                $items[] = $this->item(
                    'review',
                    (string) $row['on_date'],
                    (string) $row['full_name'],
                    (string) $row['full_name'],
                    (int) $row['id'],
                    '/interventions/' . (int) $row['id'],
                    ['reason' => $row['reason'], 'student_id' => (int) $row['student_id']]
                );
            }
        }

        if (in_array('routine', $sources, true)) {
            // REQ-A.3: the school's recurring weekly processes are a source of
            // their own, expanded over the operating days in the window.
            foreach ((new OperatingCalendarService())->occurrences($yearId, $from, $to) as $row) {
                $items[] = $this->item(
                    'routine',
                    $row['date'],
                    $row['title_en'],
                    $row['title_ar'],
                    $row['routine_id'],
                    '/calendar/operating',
                    ['event_type' => $row['event_type'], 'audience' => $row['audience'], 'recurring' => true]
                );
            }
        }

        if (in_array('event', $sources, true)) {
            foreach ($this->repository->events($yearId, $from, $to) as $row) {
                // A holiday that began last month is still happening today, so it
                // is pinned to the first day of the requested window instead of
                // silently falling outside it.
                $onDate = (string) $row['starts_on'];
                $continuesFrom = false;
                if ($onDate < $from) {
                    $onDate = $from;
                    $continuesFrom = true;
                }
                $items[] = $this->item(
                    'event',
                    $onDate,
                    (string) $row['title_en'],
                    (string) $row['title_ar'],
                    (int) $row['id'],
                    '/calendar/' . (int) $row['id'] . '/edit',
                    [
                        'event_type' => $row['event_type'],
                        'starts_on' => $row['starts_on'],
                        'ends_on' => $row['ends_on'],
                        'audience' => $row['audience'],
                        'span_days' => $this->spanDays((string) $row['starts_on'], $row['ends_on'] === null ? null : (string) $row['ends_on']),
                        'ongoing' => $continuesFrom,
                    ]
                );
            }
        }

        usort($items, static function (array $a, array $b): int {
            return [$a['date'], $a['source'], $a['id']] <=> [$b['date'], $b['source'], $b['id']];
        });

        return $items;
    }

    /**
     * Group entries by day, so a month or week view renders once per date
     * rather than asking the template to bucket them.
     *
     * @param list<array<string,mixed>> $items
     * @return array<string,list<array<string,mixed>>>
     */
    public function byDay(array $items): array
    {
        $days = [];
        foreach ($items as $item) {
            $days[(string) $item['date']][] = $item;
        }

        return $days;
    }

    /** @return array<string,int> counts per source, for the filter chips */
    public function countBySource(array $items): array
    {
        $counts = array_fill_keys(self::SOURCES, 0);
        foreach ($items as $item) {
            $source = (string) ($item['source'] ?? 'event');
            $bucket = match ($source) {
                'term_start', 'term_end' => 'term',
                'milestone', 'deadline' => 'project',
                default => $source,
            };
            $counts[$bucket] = ($counts[$bucket] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * One school-owned entry, for the edit screen.
     *
     * @return array<string,mixed>|null
     */
    public function findEventPublic(int $id): ?array
    {
        return $this->repository->findEvent($id);
    }

    /** @param array<string,mixed> $input */
    public function createEvent(int $yearId, array $input, ?int $actorId): int
    {
        $titleEn = $this->text($input['title_en'] ?? '', 180);
        $titleAr = $this->text($input['title_ar'] ?? '', 180);
        if ($titleEn === null || mb_strlen($titleEn) < 2 || $titleAr === null || mb_strlen($titleAr) < 2) {
            throw new RuntimeException(self::ERR_TITLE);
        }

        $type = (string) ($input['event_type'] ?? 'event');
        if (!in_array($type, self::EVENT_TYPES, true)) {
            throw new RuntimeException(self::ERR_TYPE);
        }
        $audience = (string) ($input['audience'] ?? 'all');
        if (!in_array($audience, self::AUDIENCES, true)) {
            throw new RuntimeException(self::ERR_AUDIENCE);
        }

        [$starts, $ends] = $this->dates($input['starts_on'] ?? '', $input['ends_on'] ?? '');
        $classId = (int) ($input['class_id'] ?? 0) ?: null;
        if ($classId !== null && !$this->classInYear($classId, $yearId)) {
            throw new RuntimeException(self::ERR_CLASS);
        }

        $id = $this->repository->createEvent([
            'year' => $yearId,
            'title_en' => $titleEn,
            'title_ar' => $titleAr,
            'desc_en' => $this->text($input['description_en'] ?? '', 2000),
            'desc_ar' => $this->text($input['description_ar'] ?? '', 2000),
            'type' => $type,
            'starts' => $starts,
            'ends' => $ends,
            'all_day' => isset($input['all_day']) && (string) $input['all_day'] === '1' ? 1 : 0,
            'audience' => $audience,
            'class_id' => $classId,
            'grade_id' => (int) ($input['grade_id'] ?? 0) ?: null,
            'created_by' => $actorId,
        ]);

        ActivityLogger::log('calendar.create', 'calendar_events', $id, sprintf('Calendar entry added: %s', $titleEn), [
            'type' => $type, 'starts_on' => $starts, 'ends_on' => $ends,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $input */
    public function updateEvent(int $id, array $input, ?int $actorId): void
    {
        $existing = $this->repository->findEvent($id);
        if ($existing === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        $titleEn = $this->text($input['title_en'] ?? '', 180);
        $titleAr = $this->text($input['title_ar'] ?? '', 180);
        if ($titleEn === null || mb_strlen($titleEn) < 2 || $titleAr === null || mb_strlen($titleAr) < 2) {
            throw new RuntimeException(self::ERR_TITLE);
        }
        $type = (string) ($input['event_type'] ?? 'event');
        if (!in_array($type, self::EVENT_TYPES, true)) {
            throw new RuntimeException(self::ERR_TYPE);
        }
        $audience = (string) ($input['audience'] ?? 'all');
        if (!in_array($audience, self::AUDIENCES, true)) {
            throw new RuntimeException(self::ERR_AUDIENCE);
        }
        [$starts, $ends] = $this->dates($input['starts_on'] ?? '', $input['ends_on'] ?? '');
        $classId = (int) ($input['class_id'] ?? 0) ?: null;
        if ($classId !== null && !$this->classInYear($classId, (int) $existing['academic_year_id'])) {
            throw new RuntimeException(self::ERR_CLASS);
        }

        $before = [
            'title_en' => (string) $existing['title_en'],
            'event_type' => (string) $existing['event_type'],
            'starts_on' => (string) $existing['starts_on'],
            'ends_on' => $existing['ends_on'],
        ];

        $this->repository->updateEvent($id, [
            'title_en' => $titleEn,
            'title_ar' => $titleAr,
            'desc_en' => $this->text($input['description_en'] ?? '', 2000),
            'desc_ar' => $this->text($input['description_ar'] ?? '', 2000),
            'type' => $type,
            'starts' => $starts,
            'ends' => $ends,
            'all_day' => isset($input['all_day']) && (string) $input['all_day'] === '1' ? 1 : 0,
            'audience' => $audience,
            'class_id' => $classId,
            'grade_id' => (int) ($input['grade_id'] ?? 0) ?: null,
        ]);

        $after = ['title_en' => $titleEn, 'event_type' => $type, 'starts_on' => $starts, 'ends_on' => $ends];
        if ($before != $after) {
            ActivityLogger::log('calendar.update', 'calendar_events', $id, 'Calendar entry corrected', [
                'from' => $before, 'to' => $after, 'actor' => $actorId,
            ]);
        }
    }

    public function deleteEvent(int $id, ?int $actorId): void
    {
        $existing = $this->repository->findEvent($id);
        if ($existing === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        $this->repository->deleteEvent($id);
        ActivityLogger::log('calendar.delete', 'calendar_events', $id, 'Calendar entry removed', [
            'title_en' => $existing['title_en'], 'starts_on' => $existing['starts_on'], 'actor' => $actorId,
        ]);
    }

    /** Month boundaries for a calendar grid, padded to whole weeks. @return array{0:string,1:string} */
    public function monthWindow(string $month): array
    {
        $first = DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01');
        if ($first === false) {
            $first = new DateTimeImmutable('first day of this month');
        }
        // Start the grid on the Saturday on or before the first of the month
        // and close it on the Friday on or after the last, so the grid is
        // always whole Saturday -> Friday weeks with no ragged final row. The
        // school's teaching week is Saturday -> Thursday; Friday is the weekly
        // column that carries no lessons.
        $startDow = (int) $first->format('N'); // 6 = Saturday
        $back = ($startDow - 6 + 7) % 7;
        $gridStart = $first->modify('-' . $back . ' days');
        $gridEnd = $first->modify('last day of this month');
        $gridEndDow = (int) $gridEnd->format('N');
        $forward = (5 - $gridEndDow + 7) % 7; // 5 = Friday
        $gridEnd = $gridEnd->modify('+' . $forward . ' days');

        return [$gridStart->format('Y-m-d'), $gridEnd->format('Y-m-d')];
    }

    /** @return list<array<string,mixed>> */
    public function classesForYear(int $yearId): array
    {
        return $this->repository->classesForYear($yearId);
    }

    /** @return list<array<string,mixed>> */
    public function grades(): array
    {
        return $this->repository->grades();
    }

    /** @return array{0:string,1:?string} */
    private function dates(string $starts, string $ends): array
    {
        $this->assertDate($starts);
        if ($ends === '') {
            return [$starts, null];
        }
        $this->assertDate($ends);
        if ($ends < $starts) {
            throw new RuntimeException(self::ERR_DATES);
        }

        return [$starts, $ends];
    }

    private function assertDate(string $value): void
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new RuntimeException(self::ERR_DATES);
        }
    }

    private function spanDays(string $start, ?string $end): int
    {
        if ($end === null) {
            return 1;
        }
        $a = new DateTimeImmutable($start);
        $b = new DateTimeImmutable($end);

        return (int) $a->diff($b)->days + 1;
    }

    private function classInYear(int $classId, int $yearId): bool
    {
        $stmt = \App\Database::connection()->prepare(
            'SELECT COUNT(*) FROM classes WHERE id = :id AND academic_year_id = :year AND is_active = 1'
        );
        $stmt->execute(['id' => $classId, 'year' => $yearId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function text(mixed $raw, int $limit): ?string
    {
        $value = trim((string) $raw);

        return $value === '' ? null : mb_substr($value, 0, $limit);
    }

    /**
     * @param array<string,mixed> $meta
     * @return array<string,mixed>
     */
    private function item(string $source, string $date, string $titleEn, string $titleAr, int $id, ?string $href, array $meta = []): array
    {
        return [
            'source' => $source,
            'date' => $date,
            'title_en' => $titleEn,
            'title_ar' => $titleAr,
            'id' => $id,
            'href' => $href,
            'meta' => $meta,
        ];
    }
}
