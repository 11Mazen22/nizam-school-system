<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\OperatingCalendarRepository;
use RuntimeException;

/**
 * REQ-A.3 -- the operating calendar: from one day to the whole year.
 *
 * The school's pattern is configuration, not a constant in the code:
 *
 *   * which weekdays the school operates (per academic year);
 *   * which processes repeat every week (assembly, duty, staff meeting).
 *
 * Deliberate limits:
 *
 *   * nothing is seeded. A year that was never configured reports the documented
 *     default school week (Saturday to Thursday) and says so, instead of
 *     pretending the school chose it;
 *   * a routine must land on a weekday the school operates;
 *   * teaching days are operating days minus whole-school holidays and closures,
 *     which are read from the calendar the school already keeps;
 *   * a routine is deactivated, never deleted.
 */
final class OperatingCalendarService
{
    /** ISO-8601 weekdays. The existing calendar renders Saturday first. */
    public const DEFAULT_OPERATING = [6, 7, 1, 2, 3, 4];

    public function __construct(
        private readonly OperatingCalendarRepository $repo = new OperatingCalendarRepository(),
    ) {
    }

    /**
     * Seven rows, Monday first, for the configuration screen.
     *
     * @return list<array{weekday:int,is_operating:bool,configured:bool}>
     */
    public function weekdays(int $yearId): array
    {
        $configured = $this->repo->configuredWeekdays($yearId);
        $rows = [];
        for ($weekday = 1; $weekday <= 7; $weekday++) {
            $rows[] = [
                'weekday' => $weekday,
                'is_operating' => $configured[$weekday] ?? in_array($weekday, self::DEFAULT_OPERATING, true),
                'configured' => array_key_exists($weekday, $configured),
            ];
        }

        return $rows;
    }

    public function isConfigured(int $yearId): bool
    {
        return $this->repo->configuredWeekdays($yearId) !== [];
    }

    /** @return list<int> */
    public function operatingWeekdays(int $yearId): array
    {
        $days = [];
        foreach ($this->weekdays($yearId) as $row) {
            if ($row['is_operating']) {
                $days[] = $row['weekday'];
            }
        }

        return $days;
    }

    /**
     * @param array<int|string,bool|int|string> $weekdays weekday => on/off
     * @throws RuntimeException no_operating_day
     */
    public function saveWeekdays(int $yearId, array $weekdays, ?int $actorId): void
    {
        $operating = [];
        for ($weekday = 1; $weekday <= 7; $weekday++) {
            $operating[$weekday] = filter_var($weekdays[$weekday] ?? false, FILTER_VALIDATE_BOOLEAN);
        }
        if (!in_array(true, $operating, true)) {
            throw new RuntimeException('no_operating_day');
        }

        DbTransaction::run(function () use ($yearId, $operating, $actorId): void {
            $at = date('Y-m-d H:i:s');
            foreach ($operating as $weekday => $isOperating) {
                $this->repo->saveWeekday($yearId, $weekday, $isOperating, $actorId, $at);
            }
        });
    }

    /** @return list<array<string,mixed>> */
    public function routines(int $yearId, bool $activeOnly = false): array
    {
        return $this->repo->routines($yearId, $activeOnly);
    }

    /**
     * @throws RuntimeException title_required|weekday_invalid|weekday_not_operating|invalid_type|invalid_audience
     */
    public function createRoutine(
        int $yearId,
        ?string $titleEn,
        ?string $titleAr,
        int $weekday,
        string $eventType,
        string $audience,
        ?string $notes,
        ?int $actorId
    ): int {
        $titleEn = trim((string) $titleEn);
        $titleAr = trim((string) $titleAr);
        if ($titleEn === '' || $titleAr === '') {
            throw new RuntimeException('title_required');
        }
        if ($weekday < 1 || $weekday > 7) {
            throw new RuntimeException('weekday_invalid');
        }
        if (!in_array($weekday, $this->operatingWeekdays($yearId), true)) {
            throw new RuntimeException('weekday_not_operating');
        }
        if (!in_array($eventType, CalendarService::EVENT_TYPES, true)) {
            throw new RuntimeException('invalid_type');
        }
        if (!in_array($audience, CalendarService::AUDIENCES, true)) {
            throw new RuntimeException('invalid_audience');
        }

        return $this->repo->createRoutine([
            'academic_year_id' => $yearId,
            'title_en' => $titleEn,
            'title_ar' => $titleAr,
            'weekday' => $weekday,
            'event_type' => $eventType,
            'audience' => $audience,
            'notes' => $notes === null || trim($notes) === '' ? null : trim($notes),
            'created_by' => $actorId,
            'now' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @throws RuntimeException routine_not_found */
    public function toggleRoutine(int $routineId, bool $active): void
    {
        if ($this->repo->findRoutine($routineId) === null) {
            throw new RuntimeException('routine_not_found');
        }
        $this->repo->setRoutineActive($routineId, $active);
    }

    /**
     * The annual roll-up. Every figure is counted from dates, not estimated.
     *
     * @return array<string,int|string|bool>
     */
    public function summary(int $yearId): array
    {
        $year = $this->repo->year($yearId);
        if ($year === null) {
            return [
                'from' => '', 'to' => '', 'total_days' => 0, 'operating_days' => 0,
                'closure_days' => 0, 'teaching_days' => 0, 'term_days' => 0,
                'routines' => 0, 'configured' => false,
            ];
        }

        $from = (string) $year['start_date'];
        $to = (string) $year['end_date'];
        $operating = $this->operatingWeekdays($yearId);
        $closures = array_fill_keys($this->repo->closureDates($yearId, $from, $to), true);

        $total = 0;
        $operatingDays = 0;
        $closureDays = 0;
        $day = new \DateTimeImmutable($from);
        $end = new \DateTimeImmutable($to);
        while ($day <= $end) {
            $total++;
            $iso = (int) $day->format('N');
            if (in_array($iso, $operating, true)) {
                $operatingDays++;
                if (isset($closures[$day->format('Y-m-d')])) {
                    $closureDays++;
                }
            }
            $day = $day->modify('+1 day');
        }

        $termDays = 0;
        foreach ($this->repo->termSpans($yearId) as $term) {
            $start = max((string) $term['start_date'], $from);
            $finish = min((string) $term['end_date'], $to);
            if ($start <= $finish) {
                $termDays += (int) (new \DateTimeImmutable($start))
                    ->diff(new \DateTimeImmutable($finish))->days + 1;
            }
        }

        return [
            'from' => $from,
            'to' => $to,
            'total_days' => $total,
            'operating_days' => $operatingDays,
            'closure_days' => $closureDays,
            'teaching_days' => max(0, $operatingDays - $closureDays),
            'term_days' => $termDays,
            'routines' => count($this->routines($yearId, true)),
            'configured' => $this->isConfigured($yearId),
        ];
    }

    /**
     * Expand the active routines over a window: one entry per operating day,
     * skipping whole-school holidays and closures.
     *
     * @return list<array{date:string,title_en:string,title_ar:string,event_type:string,audience:string,routine_id:int}>
     */
    public function occurrences(int $yearId, string $from, string $to): array
    {
        $routines = $this->routines($yearId, true);
        if ($routines === []) {
            return [];
        }

        $operating = $this->operatingWeekdays($yearId);
        $closures = array_fill_keys($this->repo->closureDates($yearId, $from, $to), true);
        $byWeekday = [];
        foreach ($routines as $routine) {
            $byWeekday[(int) $routine['weekday']][] = $routine;
        }

        $out = [];
        $day = new \DateTimeImmutable($from);
        $end = new \DateTimeImmutable($to);
        while ($day <= $end) {
            $iso = (int) $day->format('N');
            $key = $day->format('Y-m-d');
            if (in_array($iso, $operating, true) && !isset($closures[$key]) && isset($byWeekday[$iso])) {
                foreach ($byWeekday[$iso] as $routine) {
                    $out[] = [
                        'date' => $key,
                        'title_en' => (string) $routine['title_en'],
                        'title_ar' => (string) $routine['title_ar'],
                        'event_type' => (string) $routine['event_type'],
                        'audience' => (string) $routine['audience'],
                        'routine_id' => (int) $routine['id'],
                    ];
                }
            }
            $day = $day->modify('+1 day');
        }

        return $out;
    }
}
