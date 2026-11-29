<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Response;
use App\Services\CalendarService;
use App\Services\OperatingCalendarService;
use RuntimeException;

/**
 * Nizam -- unified school calendar.
 *
 * Read-heavy by design: the only writes are the school's own calendar entries
 * (holidays, closures, events). Everything else on the calendar belongs to the
 * module that owns it and is changed there; the calendar links to that screen.
 */
final class CalendarController extends Controller
{
    private CalendarService $calendar;

    public function __construct(?CalendarService $calendar = null)
    {
        $this->calendar = $calendar ?? new CalendarService();
    }

    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            $this->view('calendar/index', [
                'hasActiveYear' => false,
                'view' => 'month',
                'items' => [],
                'days' => [],
                'counts' => array_fill_keys(CalendarService::SOURCES, 0),
                'month' => date('Y-m'),
                'gridStart' => null,
                'gridEnd' => null,
                'activeSources' => CalendarService::SOURCES,
                'anchor' => date('Y-m-d'),
                'nav' => ['label' => '', 'prev' => '#', 'next' => '#', 'today' => '#'],
                'weekdays' => $this->weekdays(),
                'canManage' => hasPermission('calendar.manage'),
                'classes' => [],
            ]);
            return;
        }

        $mode = (string) ($request->query('view') ?? 'month');
        if (!in_array($mode, ['month', 'week', 'day', 'list'], true)) {
            $mode = 'month';
        }
        $anchorDate = $this->anchorDate((string) ($request->query('anchor') ?? ''));
        $anchor = $anchorDate->format('Y-m-d');

        [$from, $to, $month] = $this->window($mode, $anchorDate);
        $sources = $this->requestedSources($request);

        $items = $this->calendar->between($yearId, $from, $to, $sources);
        $nav = $this->navigation($mode, $anchorDate, $from, $to);

        $this->view('calendar/index', [
            'hasActiveYear' => true,
            'view' => $mode,
            'items' => $items,
            'days' => $this->calendar->byDay($items),
            'counts' => $this->calendar->countBySource($items),
            'month' => $month,
            'gridStart' => $from,
            'gridEnd' => $to,
            'activeSources' => $sources,
            'anchor' => $anchor,
            'nav' => $nav,
            'weekdays' => $this->weekdays(),
            'canManage' => hasPermission('calendar.manage'),
            'classes' => $this->calendar->classesForYear($yearId),
        ]);
    }

    public function create(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('calendar.err_year'));
            Response::redirect('/calendar');
            return;
        }

        $this->view('calendar/form', [
            'event' => null,
            'classes' => $this->calendar->classesForYear($yearId),
            'grades' => $this->calendar->grades(),
            'types' => CalendarService::EVENT_TYPES,
            'audiences' => CalendarService::AUDIENCES,
            'today' => date('Y-m-d'),
            'preset' => (string) ($request->query('date') ?? ''),
        ]);
    }

    public function store(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('calendar.err_year'));
            Response::redirect('/calendar');
            return;
        }
        try {
            $this->calendar->createEvent($yearId, $this->input($request), $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/calendar/create');
            return;
        }
        Flash::success(__('calendar.created'));
        Response::redirect('/calendar');
    }

    public function edit(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/calendar');
            return;
        }
        $yearId = AcademicYearContext::activeYearId();
        $event = $this->calendar->findEventPublic($id);
        if ($yearId === null || $event === null) {
            Flash::error(__('calendar.err_not_found'));
            Response::redirect('/calendar');
            return;
        }

        $this->view('calendar/form', [
            'event' => $event,
            'classes' => $this->calendar->classesForYear($yearId),
            'grades' => $this->calendar->grades(),
            'types' => CalendarService::EVENT_TYPES,
            'audiences' => CalendarService::AUDIENCES,
            'today' => date('Y-m-d'),
            'preset' => '',
        ]);
    }

    public function update(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/calendar');
            return;
        }
        try {
            $this->calendar->updateEvent($id, $this->input($request), $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/calendar/' . $id . '/edit');
            return;
        }
        Flash::success(__('calendar.updated'));
        Response::redirect('/calendar');
    }

    public function delete(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/calendar');
            return;
        }
        try {
            $this->calendar->deleteEvent($id, $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/calendar');
            return;
        }
        Flash::success(__('calendar.deleted'));
        Response::redirect('/calendar');
    }

    /**
     * The window to read for a mode. A month view is padded to whole weeks; a
     * day view is exactly one day.
     *
     * @return array{0:string,1:string,2:string}
     */
    private function window(string $mode, \DateTimeImmutable $date): array
    {
        $month = $date->format('Y-m');

        return match ($mode) {
            'day' => [$date->format('Y-m-d'), $date->format('Y-m-d'), $month],
            'week' => $this->weekWindow($date),
            'list' => [$date->format('Y-m-01'), $date->modify('last day of this month')->format('Y-m-d'), $month],
            default => [...$this->calendar->monthWindow($month), $month],
        };
    }

    /**
     * Previous/next/today targets and a human label for the current window.
     * The step follows the mode: one month, one week, one day.
     *
     * @return array{label:string,prev:string,next:string,today:string}
     */
    private function navigation(string $mode, \DateTimeImmutable $date, string $from, string $to): array
    {
        $step = match ($mode) {
            'day' => '-1 day',
            'week' => '-7 days',
            default => '-1 month',
        };
        $forward = match ($mode) {
            'day' => '+1 day',
            'week' => '+7 days',
            default => '+1 month',
        };

        $prevDate = $mode === 'month' ? $date->modify('first day of this month')->modify($step) : $date->modify($step);
        $nextDate = $mode === 'month' ? $date->modify('first day of this month')->modify($forward) : $date->modify($forward);

        return [
            'label' => $this->rangeLabel($mode, $from, $to),
            'prev' => $this->calendarUrl($mode, $prevDate),
            'next' => $this->calendarUrl($mode, $nextDate),
            'today' => $this->calendarUrl($mode, new \DateTimeImmutable('today')),
        ];
    }

    private function calendarUrl(string $mode, \DateTimeImmutable $date): string
    {
        return '/calendar?view=' . rawurlencode($mode) . '&anchor=' . rawurlencode($date->format('Y-m-d'));
    }

    /** A month name in the reader's calendar, not a locale-less date stamp. */
    private function rangeLabel(string $mode, string $from, string $to): string
    {
        $start = new \DateTimeImmutable($from);
        $end = new \DateTimeImmutable($to);

        if ($mode === 'day') {
            return $this->formatDate($start, 'EEEE d MMMM y');
        }
        if ($mode === 'month') {
            return $this->formatDate($start, 'MMMM y');
        }
        if ($start->format('Y-m') === $end->format('Y-m')) {
            return $this->formatDate($start, 'd') . ' – ' . $this->formatDate($end, 'd MMMM y');
        }

        return $this->formatDate($start, 'd MMMM y') . ' – ' . $this->formatDate($end, 'd MMMM y');
    }

    private function formatDate(\DateTimeImmutable $date, string $pattern): string
    {
        if (class_exists(\IntlDateFormatter::class)) {
            $formatter = new \IntlDateFormatter(
                currentLocale() === 'ar' ? 'ar_EG' : 'en_US',
                \IntlDateFormatter::NONE,
                \IntlDateFormatter::NONE,
                null,
                null,
                $pattern
            );
            $formatted = $formatter->format($date);
            if (is_string($formatted) && $formatted !== '') {
                return $formatted;
            }
        }

        return $date->format($pattern === 'MMMM y' ? 'F Y' : 'Y-m-d');
    }

    /**
     * Saturday -> Thursday, the school week. Rendered as seven column heads.
     *
     * @return list<array{key:string,label:string}>
     */
    private function weekdays(): array
    {
        $rows = [];
        foreach (['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday'] as $key) {
            $rows[] = ['key' => $key, 'label' => __('weekday.' . $key)];
        }

        return $rows;
    }

    private function anchorDate(string $raw): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        if ($date === false || $date->format('Y-m-d') !== $raw) {
            return new \DateTimeImmutable('today');
        }

        return $date;
    }

    /** @return array{0:string,1:string,2:string} */
    private function weekWindow(\DateTimeImmutable $date): array
    {
        $dow = (int) $date->format('N');
        $back = ($dow - 6 + 7) % 7;
        $start = $date->modify('-' . $back . ' days');
        $end = $start->modify('+6 days');

        return [$start->format('Y-m-d'), $end->format('Y-m-d'), $date->format('Y-m')];
    }

    /** @return list<string> */
    private function requestedSources(Request $request): array
    {
        $raw = $request->query('sources');
        if ($raw === null || $raw === '') {
            return CalendarService::SOURCES;
        }
        $requested = array_values(array_intersect(explode(',', (string) $raw), CalendarService::SOURCES));

        return $requested === [] ? CalendarService::SOURCES : $requested;
    }

    /** @return array<string,mixed> */
    private function input(Request $request): array
    {
        return [
            'title_en' => $request->post('title_en'),
            'title_ar' => $request->post('title_ar'),
            'description_en' => $request->post('description_en'),
            'description_ar' => $request->post('description_ar'),
            'event_type' => $request->post('event_type', 'event'),
            'starts_on' => $request->post('starts_on'),
            'ends_on' => $request->post('ends_on', ''),
            'all_day' => $request->post('all_day'),
            'audience' => $request->post('audience', 'all'),
            'class_id' => $request->post('class_id'),
            'grade_id' => $request->post('grade_id'),
        ];
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    // ------------------------------------------------- operating calendar (REQ-A.3)

    public function operating(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('calendar.err_year'));
            Response::redirect('/calendar');
            return;
        }

        $operating = new OperatingCalendarService();
        $this->view('calendar/operating', [
            'weekdays' => $operating->weekdays($yearId),
            'summary' => $operating->summary($yearId),
            'routines' => $operating->routines($yearId),
            'eventTypes' => CalendarService::EVENT_TYPES,
            'audiences' => CalendarService::AUDIENCES,
        ]);
    }

    public function saveOperatingWeekdays(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('calendar.err_year'));
            Response::redirect('/calendar');
            return;
        }

        $selected = [];
        foreach ((array) ($request->post('weekday') ?? []) as $key => $value) {
            $selected[(int) $key] = true;
        }
        try {
            (new OperatingCalendarService())->saveWeekdays($yearId, $selected, $this->actorId());
            Flash::success(__('calendar.operating_saved'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/calendar/operating');
            return;
        }
        Response::redirect('/calendar/operating');
    }

    public function storeRoutine(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('calendar.err_year'));
            Response::redirect('/calendar');
            return;
        }
        try {
            (new OperatingCalendarService())->createRoutine(
                $yearId,
                $request->post('title_en'),
                $request->post('title_ar'),
                (int) ($request->post('weekday') ?? 0),
                (string) ($request->post('event_type') ?? 'event'),
                (string) ($request->post('audience') ?? 'all'),
                $request->post('notes'),
                $this->actorId()
            );
            Flash::success(__('calendar.routine_created'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/calendar/operating');
            return;
        }
        Response::redirect('/calendar/operating');
    }

    public function toggleRoutine(Request $request): void
    {
        try {
            (new OperatingCalendarService())->toggleRoutine(
                (int) $request->paramInt('id'),
                (string) ($request->post('state') ?? 'off') === 'on'
            );
            Flash::success(__('calendar.routine_updated'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/calendar/operating');
            return;
        }
        Response::redirect('/calendar/operating');
    }

    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'calendar.err_' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('calendar.err_generic') : $message);
        Response::redirect($back);
    }
}
