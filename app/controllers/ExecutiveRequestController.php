<?php

declare(strict_types=1);

namespace App\Controllers;

use App\ErrorHandler;
use App\Flash;
use App\Repositories\ExecutiveDocumentRepository;
use App\Repositories\ExecutiveRepository;
use App\Repositories\ExecutiveRequestRepository;
use App\Request;
use App\Services\ExecutiveRequestService;
use App\Services\ExecutiveService;
use RuntimeException;

final class ExecutiveRequestController extends ExecutiveBaseController
{
    public function __construct(
        private readonly ExecutiveRequestRepository $repo = new ExecutiveRequestRepository(),
        private readonly ExecutiveRepository $org = new ExecutiveRepository(),
        private readonly ExecutiveDocumentRepository $documents = new ExecutiveDocumentRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
        private readonly ExecutiveRequestService $service = new ExecutiveRequestService(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'status' => (string) ($request->query('status') ?? ''),
            'category' => (string) ($request->query('category') ?? ''),
            'q' => (string) ($request->query('q') ?? ''),
        ];
        $result = $this->repo->paginate(
            $filters,
            $this->executive->userId(),
            $this->executive->isManager() || $this->executive->can('executive.requests.process'),
            max(1, (int) ($request->query('page') ?? 1))
        );
        $this->view('executive/requests/index', [
            'requests' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'categories' => ExecutiveRequestService::CATEGORIES,
            'canProcess' => hasPermission('executive.requests.process'),
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('executive/requests/form', [
            'departments' => $this->org->departments(true),
            'categories' => ExecutiveRequestService::CATEGORIES,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $id = $this->service->create([
                'subject' => (string) $request->post('subject', ''),
                'description' => (string) $request->post('description', ''),
                'category' => (string) $request->post('category', 'administrative'),
                'department_id' => $request->post('department_id'),
                'due_on' => $request->post('due_on'),
                'priority' => (string) $request->post('priority', 'normal'),
            ]);
            Flash::success(__('executive.requests.created'));
            $this->redirect('/executive/requests/' . $id);
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/requests/create');
        }
    }

    public function show(Request $request): void
    {
        $record = $this->load($request);
        $this->view('executive/requests/show', [
            'requestRecord' => $record,
            'users' => $this->executive->can('executive.requests.process') ? $this->org->selectableUsers() : [],
            'canProcess' => $this->executive->can('executive.requests.process'),
            'documents' => $this->executive->can('executive.documents.view') ? $this->documents->forEntity('request', (int) $record['id']) : [],
        ]);
    }

    public function assign(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->assign($record, (int) $request->post('assignee_id', '0'));
            Flash::success(__('executive.requests.assigned'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/requests/' . (int) $record['id']);
            return;
        }
        $this->redirect('/executive/requests/' . (int) $record['id']);
    }

    public function decide(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->decide($record, $request->post('decision') === 'approve', (string) $request->post('note', ''));
            Flash::success(__('executive.requests.decided'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/requests/' . (int) $record['id']);
            return;
        }
        $this->redirect('/executive/requests/' . (int) $record['id']);
    }

    public function advance(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->advance($record, (string) $request->post('status', ''));
            Flash::success(__('executive.requests.updated'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/requests/' . (int) $record['id']);
            return;
        }
        $this->redirect('/executive/requests/' . (int) $record['id']);
    }

    private function load(Request $request): array
    {
        $record = $this->repo->find((int) $request->paramInt('id'));
        if ($record === null) {
            ErrorHandler::renderNotFound();
            exit;
        }
        if (!$this->service->canView($record)) {
            $this->forbidUnless(false);
        }
        return $record;
    }
}
