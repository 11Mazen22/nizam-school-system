<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Flash;
use App\Repositories\ExecutiveDecisionRepository;
use App\Repositories\ExecutiveMeetingRepository;
use App\Repositories\ExecutiveRepository;
use App\Repositories\ExecutiveRequestRepository;
use App\Repositories\ExecutiveTaskRepository;
use App\Request;
use App\Response;
use App\Services\ExecutiveService;
use App\Services\ExecutiveSetupService;
use RuntimeException;

/** Executive overview, follow-up, calendar, reports and configuration. */
final class ExecutiveController extends ExecutiveBaseController
{
    public function __construct(
        private readonly ExecutiveRepository $repo = new ExecutiveRepository(),
        private readonly ExecutiveTaskRepository $tasks = new ExecutiveTaskRepository(),
        private readonly ExecutiveDecisionRepository $decisions = new ExecutiveDecisionRepository(),
        private readonly ExecutiveMeetingRepository $meetings = new ExecutiveMeetingRepository(),
        private readonly ExecutiveRequestRepository $requests = new ExecutiveRequestRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
    ) {
    }

    public function overview(Request $request): void
    {
        $all = $this->executive->canViewAll();
        $membershipId = $this->executive->membershipId();
        $this->view('executive/overview', [
            'stats' => $this->repo->stats($this->executive->userId(), $membershipId, $all),
            'openTasks' => $this->tasks->openForUser($this->executive->userId(), $membershipId, 7),
            'upcomingMeetings' => $all ? $this->meetings->upcoming(6) : $this->meetings->upcomingForUser($membershipId, 6),
            'recentDecisions' => $all ? $this->decisions->recent(5) : [],
            'recentRequests' => $this->requests->recent($this->executive->userId(), $all, 5),
            'activity' => $all ? $this->repo->recentActivity(10) : [],
            'membership' => $this->executive->membership(),
            'isManager' => $all,
            // Managers see progress (or a reminder) of the guided activation;
            // ordinary members are never shown configuration state.
            'setup' => $all ? (new ExecutiveSetupService())->state() : null,
        ]);
    }

    public function followUp(Request $request): void
    {
        $all = $this->executive->canViewAll();
        $this->view('executive/follow-up', [
            'tasks' => $this->tasks->followUp($this->executive->userId(), $this->executive->membershipId(), $all),
            'decisions' => $all ? $this->decisions->followUp() : [],
            'requests' => $this->requests->followUp($this->executive->userId(), $all),
            'isManager' => $all,
        ]);
    }

    public function runReminders(Request $request): void
    {
        $this->forbidUnless($this->executive->isManager());
        try {
            $sent = $this->executive->runReminders();
            Flash::success(__('executive.followup.reminders_sent', ['count' => (string) $sent]));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/follow-up');
            return;
        }
        $this->redirect('/executive/follow-up');
    }

    public function calendar(Request $request): void
    {
        $month = (string) ($request->query('month') ?? date('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }
        $first = $month . '-01';
        $last = date('Y-m-t', strtotime($first));
        $events = $this->repo->calendarEvents(
            $first,
            $last,
            $this->executive->userId(),
            $this->executive->membershipId(),
            $this->executive->canViewAll()
        );
        $byDay = [];
        foreach ($events as $event) {
            $byDay[(string) $event['date']][] = $event;
        }
        $this->view('executive/calendar', [
            'month' => $month,
            'first' => $first,
            'last' => $last,
            'byDay' => $byDay,
            'prevMonth' => date('Y-m', strtotime($first . ' -1 month')),
            'nextMonth' => date('Y-m', strtotime($first . ' +1 month')),
            'isManager' => $this->executive->canViewAll(),
        ]);
    }

    public function reports(Request $request): void
    {
        $this->forbidUnless(hasPermission('executive.reports.view'));
        [$from, $to, $departmentId] = $this->reportWindow($request);
        $this->view('executive/reports', [
            'from' => $from,
            'to' => $to,
            'departmentId' => $departmentId,
            'departments' => $this->repo->departments(true),
            'metrics' => $this->repo->report($from, $to, $departmentId),
            'workload' => $this->repo->departmentWorkload($from, $to),
        ]);
    }

    public function reportsCsv(Request $request): void
    {
        $this->forbidUnless(hasPermission('executive.reports.view'));
        [$from, $to, $departmentId] = $this->reportWindow($request);
        $metrics = $this->repo->report($from, $to, $departmentId);
        $workload = $this->repo->departmentWorkload($from, $to);

        $lines = [];
        $lines[] = ['Executive Office report', $from, $to];
        $lines[] = [];
        $lines[] = ['Metric', 'Value'];
        foreach ($metrics as $key => $value) {
            $lines[] = [__('executive.reports.metric.' . $key), $value === null ? '' : (string) $value];
        }
        $lines[] = [];
        $lines[] = ['Department', 'Tasks', 'Completed', 'Overdue'];
        foreach ($workload as $row) {
            $lines[] = [
                currentLocale() === 'ar' ? $row['department_ar'] : $row['department_en'],
                (string) $row['total'], (string) $row['completed'], (string) $row['overdue'],
            ];
        }
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            $this->redirect('/executive/reports');
            return;
        }
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($handle, $line);
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);
        Response::download($csv, 'executive-report-' . $from . '-to-' . $to . '.csv', 'text/csv; charset=UTF-8');
    }

    public function audit(Request $request): void
    {
        $this->forbidUnless($this->executive->can('executive.manage'));
        $filters = [
            'q' => trim((string) ($request->query('q') ?? '')),
            'action' => trim((string) ($request->query('action') ?? '')),
            'entity_type' => trim((string) ($request->query('entity_type') ?? '')),
            'from' => $this->validDate((string) ($request->query('from') ?? '')),
            'to' => $this->validDate((string) ($request->query('to') ?? '')),
        ];
        if ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to']) {
            [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
        }
        $result = $this->repo->audit($filters, max(1, (int) ($request->query('page') ?? 1)));

        $this->view('executive/audit', [
            'entries' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'facets' => $this->repo->auditFacets(),
        ]);
    }

    public function configuration(Request $request): void
    {
        $this->forbidUnless(hasPermission('executive.configure'));
        $memberships = $this->repo->memberships('all');
        $this->view('executive/configuration', [
            'positions' => $this->repo->positions(false),
            'departments' => $this->repo->departments(false),
            'memberships' => $memberships,
            'chart' => $this->repo->organisationChart(true),
            'users' => $this->repo->selectableUsers(),
            'teachers' => $this->repo->selectableTeachers(),
            'activeMembers' => count(array_filter($memberships, static fn (array $m): bool => $m['status'] === 'active')),
            'departmentsCount' => count($this->repo->departments(true)),
        ]);
    }

    private function validDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value ? $value : '';
    }

    public function storePosition(Request $request): void
    {
        $this->forbidUnless(hasPermission('executive.configure'));
        $id = $request->post('id');
        try {
            $this->executive->savePosition(
                $id !== null && $id !== '' ? (int) $id : null,
                (string) $request->post('name_en', ''),
                (string) $request->post('name_ar', ''),
                (string) $request->post('code', ''),
                (int) $request->post('rank', '100'),
                $request->post('is_executive') === '1',
                $request->post('is_active') === '1'
            );
            Flash::success(__('executive.config.position_saved'));
        } catch (RuntimeException $e) {
            $this->fail($e, $this->configReturn($request, 'organisation', 'positions'));
            return;
        }
        $this->redirect($this->configReturn($request, 'organisation', 'positions'));
    }

    public function storeDepartment(Request $request): void
    {
        $this->forbidUnless(hasPermission('executive.configure'));
        $id = $request->post('id');
        $parent = $request->post('parent_id');
        try {
            $this->executive->saveDepartment(
                $id !== null && $id !== '' ? (int) $id : null,
                (string) $request->post('name_en', ''),
                (string) $request->post('name_ar', ''),
                (string) $request->post('code', ''),
                $parent !== null && $parent !== '' ? (int) $parent : null,
                $request->post('is_active') === '1'
            );
            Flash::success(__('executive.config.department_saved'));
        } catch (RuntimeException $e) {
            $this->fail($e, $this->configReturn($request, 'organisation', 'departments'));
            return;
        }
        $this->redirect($this->configReturn($request, 'organisation', 'departments'));
    }

    public function storeMembership(Request $request): void
    {
        $this->forbidUnless(hasPermission('executive.configure'));
        $id = $request->post('id');
        $userId = $request->post('user_id');
        $teacherId = $request->post('teacher_id');
        $departmentId = $request->post('department_id');
        try {
            $this->executive->saveMembership(
                $id !== null && $id !== '' ? (int) $id : null,
                $userId !== null && $userId !== '' ? (int) $userId : null,
                $teacherId !== null && $teacherId !== '' ? (int) $teacherId : null,
                (int) $request->post('position_id', '0'),
                $departmentId !== null && $departmentId !== '' ? (int) $departmentId : null,
                (string) $request->post('starts_on', date('Y-m-d')),
                $request->post('ends_on'),
                (string) $request->post('status', 'active'),
                (string) $request->post('notes', '')
            );
            Flash::success(__('executive.config.membership_saved'));
        } catch (RuntimeException $e) {
            $this->fail($e, $this->configReturn($request, 'members', 'members'));
            return;
        }
        $this->redirect($this->configReturn($request, 'members', 'members'));
    }

    /**
     * Edit an existing membership. The wizard links here too, so the return
     * target is carried in `from` rather than inferred from the referrer.
     */
    public function editMembership(Request $request): void
    {
        $this->forbidUnless(hasPermission('executive.configure'));
        $membership = $this->repo->membership((int) $request->paramInt('id'));
        if ($membership === null) {
            Flash::error(__('executive.error.not_found'));
            $this->redirect('/executive/configuration#members');
            return;
        }
        $this->view('executive/membership-edit', [
            'membership' => $membership,
            'positions' => $this->repo->positions(false),
            'departments' => $this->repo->departments(false),
            'fromSetup' => $request->query('from') === 'setup',
        ]);
    }

    public function endMembership(Request $request): void
    {
        $this->forbidUnless(hasPermission('executive.configure'));
        try {
            $this->executive->endMembership((int) $request->paramInt('id'));
            Flash::success(__('executive.config.membership_ended'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/configuration#members');
            return;
        }
        $this->redirect('/executive/configuration#members');
    }

    /**
     * The configuration forms are shared with the guided setup wizard; a form
     * submitted from the wizard returns to its step, everything else returns
     * to the configuration screen it came from.
     */
    private function configReturn(Request $request, string $step, string $anchor): string
    {
        return $request->post('redirect') === 'setup'
            ? '/executive/setup?step=' . $step
            : '/executive/configuration#' . $anchor;
    }

    /** @return array{0:string,1:string,2:?int} */
    private function reportWindow(Request $request): array
    {
        $from = (string) ($request->query('from') ?? date('Y-m-01'));
        $to = (string) ($request->query('to') ?? date('Y-m-t'));
        if (\DateTimeImmutable::createFromFormat('Y-m-d', $from) === false) {
            $from = date('Y-m-01');
        }
        if (\DateTimeImmutable::createFromFormat('Y-m-d', $to) === false || $to < $from) {
            $to = date('Y-m-t');
        }
        $department = $request->query('department');
        return [$from, $to, $department !== null && $department !== '' ? (int) $department : null];
    }
}
