<?php

declare(strict_types=1);

namespace App\Controllers;

use App\ErrorHandler;
use App\Flash;
use App\Repositories\ExecutiveDecisionRepository;
use App\Repositories\ExecutiveDocumentRepository;
use App\Repositories\ExecutiveMeetingRepository;
use App\Repositories\ExecutiveRepository;
use App\Request;
use App\Services\ExecutiveDecisionService;
use App\Services\ExecutiveService;
use RuntimeException;

final class ExecutiveDecisionController extends ExecutiveBaseController
{
    public function __construct(
        private readonly ExecutiveDecisionRepository $repo = new ExecutiveDecisionRepository(),
        private readonly ExecutiveRepository $org = new ExecutiveRepository(),
        private readonly ExecutiveDocumentRepository $documents = new ExecutiveDocumentRepository(),
        private readonly ExecutiveMeetingRepository $meetings = new ExecutiveMeetingRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
        private readonly ExecutiveDecisionService $service = new ExecutiveDecisionService(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'status' => (string) ($request->query('status') ?? ''),
            'department' => (int) ($request->query('department') ?? 0),
            'q' => (string) ($request->query('q') ?? ''),
        ];
        $result = $this->repo->paginate($filters, max(1, (int) ($request->query('page') ?? 1)));
        $this->view('executive/decisions/index', [
            'decisions' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'departments' => $this->org->departments(true),
            'canApprove' => $this->executive->can('executive.decisions.approve'),
        ]);
    }

    public function create(Request $request): void
    {
        $this->forbidUnless($this->executive->isManager());
        $meetingId = $request->query('meeting');
        $this->view('executive/decisions/form', [
            'departments' => $this->org->departments(true),
            'members' => $this->org->assignableMemberships(),
            'meetingId' => $meetingId !== null ? (int) $meetingId : null,
        ]);
    }

    public function store(Request $request): void
    {
        $this->forbidUnless($this->executive->isManager());
        try {
            $id = $this->service->create([
                'subject' => (string) $request->post('subject', ''),
                'body' => (string) $request->post('body', ''),
                'department_id' => $request->post('department_id'),
                'owner_membership_id' => $request->post('owner_membership_id'),
                'effective_on' => $request->post('effective_on'),
                'due_on' => $request->post('due_on'),
                'source_meeting_id' => $request->post('source_meeting_id'),
            ]);
            Flash::success(__('executive.decisions.created'));
            $this->redirect('/executive/decisions/' . $id);
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/decisions/create');
        }
    }

    public function show(Request $request): void
    {
        $decision = $this->load($request);
        $this->view('executive/decisions/show', [
            'decision' => $decision,
            'actions' => $this->repo->actions((int) $decision['id']),
            'members' => $this->org->assignableMemberships(),
            'canApprove' => $this->executive->can('executive.decisions.approve'),
            'isManager' => $this->executive->isManager(),
            'documents' => $this->executive->can('executive.documents.view') ? $this->documents->forEntity('decision', (int) $decision['id']) : [],
        ]);
    }

    public function act(Request $request): void
    {
        $decision = $this->load($request);
        $action = (string) $request->paramString('action');
        try {
            $this->service->act($decision, $action, (string) $request->post('comment', ''));
            Flash::success(__('executive.decisions.updated'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/decisions/' . (int) $decision['id']);
            return;
        }
        $this->redirect('/executive/decisions/' . (int) $decision['id']);
    }

    public function createTask(Request $request): void
    {
        $decision = $this->load($request);
        try {
            $taskId = $this->service->createImplementationTask($decision, [
                'assignee_membership_id' => $request->post('assignee_membership_id'),
                'due_on' => $request->post('due_on'),
                'priority' => $request->post('priority', 'high'),
                'description' => $request->post('description'),
            ]);
            Flash::success(__('executive.decisions.task_created'));
            $this->redirect('/executive/tasks/' . $taskId);
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/decisions/' . (int) $decision['id']);
        }
    }

    private function load(Request $request): array
    {
        $decision = $this->repo->find((int) $request->paramInt('id'));
        if ($decision === null) {
            ErrorHandler::renderNotFound();
            exit;
        }
        return $decision;
    }
}
