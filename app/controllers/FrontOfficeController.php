<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Repositories\FrontOfficeRepository;
use App\Request;
use App\Services\FrontOfficeService;
use App\Services\RequestDeskService;
use RuntimeException;

/**
 * Front office: intake, SLA-tracked handling and the visitor log.
 *
 * The controller only shapes input and renders; every rule about a legal
 * transition, the SLA clock and what counts as a resolution lives in
 * FrontOfficeService.
 */
final class FrontOfficeController extends Controller
{
    public function __construct(
        private readonly FrontOfficeService $service = new FrontOfficeService(),
        private readonly FrontOfficeRepository $repo = new FrontOfficeRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $status = (string) ($request->query('status') ?? '');
        $category = (string) ($request->query('category') ?? '');
        $channel = (string) ($request->query('channel') ?? '');
        $priority = (string) ($request->query('priority') ?? '');
        $filters = [
            'status' => in_array($status, FrontOfficeService::STATUSES, true) ? $status : '',
            'category' => in_array($category, FrontOfficeService::CATEGORIES, true) ? $category : '',
            'channel' => in_array($channel, FrontOfficeService::CHANNELS, true) ? $channel : '',
            'priority' => in_array($priority, FrontOfficeService::PRIORITIES, true) ? $priority : '',
            'overdue' => $request->query('overdue') === '1',
            'q' => trim((string) ($request->query('q') ?? '')),
        ];

        $result = $this->repo->paginateRequests($filters, max(1, (int) ($request->query('page') ?? 1)));

        $this->view('front-office/index', [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'summary' => $this->service->summary(),
            'overdueRows' => $this->repo->overdueRequests(5),
            'statuses' => FrontOfficeService::STATUSES,
            'categories' => FrontOfficeService::CATEGORIES,
            'channels' => FrontOfficeService::CHANNELS,
            'priorities' => FrontOfficeService::PRIORITIES,
        ]);
    }

    /** GET /requests -- one read model over the front-office and executive registers. */
    public function desk(Request $request): void
    {
        $q = trim((string) ($request->query('q') ?? ''));
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $includeExecutive = hasPermission('executive.requests.view');
        $result = (new RequestDeskService())->unified(
            $q,
            $userId,
            $includeExecutive,
            hasPermission('executive.requests.process')
        );

        $this->view('front-office/desk', [
            'rows' => $result['rows'],
            'frontTotal' => $result['front_total'],
            'executiveTotal' => $result['executive_total'],
            'q' => $q,
            'includeExecutive' => $includeExecutive,
            'canManage' => hasPermission('front_office.manage'),
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('front-office/form', [
            'channels' => FrontOfficeService::CHANNELS,
            'categories' => FrontOfficeService::CATEGORIES,
            'priorities' => FrontOfficeService::PRIORITIES,
            'slaHours' => FrontOfficeService::SLA_HOURS,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $created = $this->service->submit([
                'subject' => $request->post('subject', ''),
                'body' => $request->post('body'),
                'channel' => $request->post('channel', 'counter'),
                'category' => $request->post('category', 'general'),
                'priority' => $request->post('priority', 'normal'),
                'requester_name' => $request->post('requester_name', ''),
                'requester_phone' => $request->post('requester_phone'),
                'requester_email' => $request->post('requester_email'),
                'student_code' => $request->post('student_code'),
            ], $this->actorId());
            Flash::set('success', __('front_office.flash_submitted', ['reference' => $created['reference']]));
            $this->redirect('/front-office/requests/' . $created['id']);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/front-office/requests/create');
        }
    }

    public function show(Request $request): void
    {
        $record = $this->load($request);
        $this->view('front-office/show', [
            'requestRecord' => $record,
            'events' => $this->repo->events((int) $record['id']),
            'users' => $this->repo->selectableUsers(),
            'managers' => $this->repo->escalationManagers(),
            'canManage' => hasPermission('front_office.manage'),
            'isOverdue' => $record['due_at'] !== null
                && (string) $record['due_at'] < date('Y-m-d H:i:s')
                && !in_array((string) $record['status'], ['resolved', 'closed'], true),
            'priorities' => FrontOfficeService::PRIORITIES,
            'slaHours' => FrontOfficeService::SLA_HOURS,
        ]);
    }

    public function assign(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->assign(
                $record,
                (int) ($request->post('assignee_id') ?? 0),
                $request->post('priority'),
                $this->actorId()
            );
            Flash::success(__('front_office.flash_assigned'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/front-office/requests/' . (int) $record['id']);
    }

    public function start(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->start($record, $this->actorId());
            Flash::success(__('front_office.flash_started'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/front-office/requests/' . (int) $record['id']);
    }

    public function resolve(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->resolve($record, (string) ($request->post('resolution_note') ?? ''), $this->actorId());
            Flash::success(__('front_office.flash_resolved'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/front-office/requests/' . (int) $record['id']);
    }

    public function close(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->close($record, $this->actorId());
            Flash::success(__('front_office.flash_closed'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/front-office/requests/' . (int) $record['id']);
    }

    public function escalate(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->escalate(
                $record,
                (int) ($request->post('manager_id') ?? 0),
                (string) ($request->post('escalation_reason') ?? ''),
                $this->actorId()
            );
            Flash::success(__('front_office.flash_escalated'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/front-office/requests/' . (int) $record['id']);
    }

    public function visitors(Request $request): void
    {
        $status = (string) ($request->query('status') ?? '');
        $filters = [
            'status' => in_array($status, ['on_site', 'checked_out', 'expected', 'cancelled'], true) ? $status : '',
            'q' => trim((string) ($request->query('q') ?? '')),
        ];
        $this->view('front-office/visitors', [
            'visitors' => $this->repo->visitors($filters),
            'filters' => $filters,
            'users' => $this->repo->selectableUsers(),
            'summary' => $this->service->summary(),
            'canManage' => hasPermission('front_office.manage'),
        ]);
    }

    public function storeVisitor(Request $request): void
    {
        try {
            $created = $this->service->checkInVisitor([
                'full_name' => $request->post('full_name', ''),
                'id_document' => $request->post('id_document'),
                'phone' => $request->post('phone'),
                'organization' => $request->post('organization'),
                'host_user_id' => $request->post('host_user_id'),
                'purpose' => $request->post('purpose', ''),
                'expected_out_at' => $request->post('expected_out_at'),
                'notes' => $request->post('notes'),
            ], $this->actorId());
            Flash::set('success', __('front_office.flash_visitor_in', ['badge' => $created['badge']]));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/front-office/visitors');
    }

    public function checkoutVisitor(Request $request): void
    {
        try {
            $this->service->checkOutVisitor((int) $request->paramInt('id'), $this->actorId());
            Flash::success(__('front_office.flash_visitor_out'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/front-office/visitors');
    }

    private function load(Request $request): array
    {
        $record = $this->repo->findRequest((int) $request->paramInt('id'));
        if ($record === null) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $record;
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function message(RuntimeException $e): string
    {
        $key = match ($e->getMessage()) {
            'invalid_subject' => 'front_office.error_subject',
            'invalid_requester' => 'front_office.error_requester',
            'invalid_channel' => 'front_office.error_channel',
            'invalid_category' => 'front_office.error_category',
            'invalid_priority' => 'front_office.error_priority',
            'invalid_email' => 'front_office.error_email',
            'unknown_student' => 'front_office.error_student',
            'field_too_long' => 'front_office.error_too_long',
            'invalid_assignee' => 'front_office.error_assignee',
            'resolution_required' => 'front_office.error_resolution',
            'resolution_too_long' => 'front_office.error_resolution_long',
            'invalid_transition' => 'front_office.error_transition',
            'invalid_visitor_name' => 'front_office.error_visitor_name',
            'invalid_purpose' => 'front_office.error_purpose',
            'visitor_not_found', 'already_checked_out' => 'front_office.error_visitor_state',
            'not_overdue' => 'front_office.error_not_overdue',
            'invalid_escalation_target' => 'front_office.error_escalation_target',
            'already_escalated' => 'front_office.error_already_escalated',
            'escalation_reason_required' => 'front_office.error_escalation_reason',
            default => 'front_office.error_generic',
        };

        return __($key);
    }
}
