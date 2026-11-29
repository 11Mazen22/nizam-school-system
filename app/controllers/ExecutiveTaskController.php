<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Flash;
use App\Repositories\ExecutiveDocumentRepository;
use App\Repositories\ExecutiveRepository;
use App\Repositories\ExecutiveTaskRepository;
use App\Request;
use App\Services\ExecutiveService;
use App\Services\ExecutiveTaskService;
use RuntimeException;

final class ExecutiveTaskController extends ExecutiveBaseController
{
    public function __construct(
        private readonly ExecutiveTaskRepository $repo = new ExecutiveTaskRepository(),
        private readonly ExecutiveRepository $org = new ExecutiveRepository(),
        private readonly ExecutiveDocumentRepository $documents = new ExecutiveDocumentRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
        private readonly ExecutiveTaskService $service = new ExecutiveTaskService(),
        private readonly \App\Services\ExecutiveDocumentService $documentService = new \App\Services\ExecutiveDocumentService(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'status' => (string) ($request->query('status') ?? ''),
            'priority' => (string) ($request->query('priority') ?? ''),
            'department' => (int) ($request->query('department') ?? 0),
            'assignee' => (int) ($request->query('assignee') ?? 0),
            'due' => (string) ($request->query('due') ?? ''),
            'q' => (string) ($request->query('q') ?? ''),
        ];
        $page = max(1, (int) ($request->query('page') ?? 1));
        $result = $this->repo->paginate(
            $filters,
            $this->executive->userId(),
            $this->executive->membershipId(),
            $this->executive->canViewAll(),
            $page
        );
        $this->view('executive/tasks/index', [
            'tasks' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'departments' => $this->org->departments(true),
            'members' => $this->executive->can('executive.tasks.manage') ? $this->org->assignableMemberships() : [],
            'isManager' => $this->executive->isManager(),
            'canManage' => $this->executive->can('executive.tasks.manage'),
        ]);
    }

    public function create(Request $request): void
    {
        $this->forbidUnless($this->executive->can('executive.tasks.manage'));
        $this->view('executive/tasks/form', [
            'departments' => $this->org->departments(true),
            'members' => $this->org->assignableMemberships(),
        ]);
    }

    public function store(Request $request): void
    {
        $this->forbidUnless($this->executive->can('executive.tasks.manage'));
        try {
            $id = $this->service->create([
                'title' => (string) $request->post('title', ''),
                'description' => (string) $request->post('description', ''),
                'priority' => (string) $request->post('priority', 'normal'),
                'department_id' => $request->post('department_id'),
                'assignee_membership_id' => $request->post('assignee_membership_id'),
                'start_on' => $request->post('start_on'),
                'due_on' => $request->post('due_on'),
            ]);
            Flash::success(__('executive.tasks.created'));
            $this->redirect('/executive/tasks/' . $id);
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/tasks/create');
        }
    }

    public function show(Request $request): void
    {
        $task = $this->repo->find((int) $request->paramInt('id'));
        if ($task === null) {
            \App\ErrorHandler::renderNotFound();
            return;
        }
        if (!$this->service->canView($task)) {
            $this->forbidUnless(false);
        }
        $this->view('executive/tasks/show', [
            'task' => $task,
            'updates' => $this->repo->updates((int) $task['id']),
            'members' => $this->executive->can('executive.tasks.manage') ? $this->org->assignableMemberships() : [],
            'departments' => $this->org->departments(true),
            'isManager' => $this->executive->isManager(),
            'canManage' => $this->executive->can('executive.tasks.manage'),
            'canReview' => $this->executive->can('executive.tasks.review'),
            'isAssignee' => (int) ($task['assignee_user_id'] ?? 0) === $this->executive->userId(),
            'documents' => $this->executive->can('executive.documents.view') ? $this->documents->forEntity('task', (int) $task['id']) : [],
            'canAttach' => $this->executive->can('executive.documents.manage'),
            'attachCategories' => \App\Services\ExecutiveDocumentService::CATEGORIES,
        ]);
    }

    /** Attach a file straight to this task: one step, no separate document detour. */
    public function attach(Request $request): void
    {
        $task = $this->load($request);
        try {
            $this->documentService->attachToMatter('task', (int) $task['id'], [
                'title' => (string) $request->post('title', ''),
                'description' => (string) $request->post('description', ''),
                'category' => (string) $request->post('category', 'general'),
                'confidentiality' => (string) $request->post('confidentiality', 'normal'),
                'owner_membership_id' => $request->post('owner_membership_id'),
                'department_id' => $request->post('department_id'),
            ], $request->file('file') ?? []);
            Flash::success(__('executive.documents.attached'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/tasks/' . (int) $task['id'] . '#documents');
            return;
        }
        \App\Response::redirect('/executive/tasks/' . (int) $task['id'] . '#documents');
    }

    public function update(Request $request): void
    {
        $task = $this->load($request);
        try {
            $this->service->updateDetails($task, [
                'title' => (string) $request->post('title', ''),
                'description' => (string) $request->post('description', ''),
                'priority' => (string) $request->post('priority', 'normal'),
                'department_id' => $request->post('department_id'),
                'start_on' => $request->post('start_on'),
                'due_on' => $request->post('due_on'),
            ]);
            Flash::success(__('executive.tasks.updated'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/tasks/' . (int) $task['id']);
            return;
        }
        $this->redirect('/executive/tasks/' . (int) $task['id']);
    }

    public function assign(Request $request): void
    {
        $task = $this->load($request);
        $assignee = $request->post('assignee_membership_id');
        try {
            $this->service->assign($task, $assignee !== null && $assignee !== '' ? (int) $assignee : null);
            Flash::success(__('executive.tasks.assigned'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/tasks/' . (int) $task['id']);
            return;
        }
        $this->redirect('/executive/tasks/' . (int) $task['id']);
    }

    public function status(Request $request): void
    {
        $task = $this->load($request);
        try {
            $this->service->changeStatus($task, (string) $request->post('status', ''), (string) $request->post('comment', ''));
            Flash::success(__('executive.tasks.status_updated'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/tasks/' . (int) $task['id']);
            return;
        }
        $this->redirect('/executive/tasks/' . (int) $task['id']);
    }

    public function progress(Request $request): void
    {
        $task = $this->load($request);
        try {
            $this->service->updateProgress($task, (int) $request->post('progress', '0'), (string) $request->post('note', ''));
            Flash::success(__('executive.tasks.progress_updated'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/tasks/' . (int) $task['id']);
            return;
        }
        $this->redirect('/executive/tasks/' . (int) $task['id']);
    }

    public function comment(Request $request): void
    {
        $task = $this->load($request);
        try {
            $this->service->addComment($task, (string) $request->post('comment', ''));
            Flash::success(__('executive.tasks.comment_added'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/tasks/' . (int) $task['id']);
            return;
        }
        $this->redirect('/executive/tasks/' . (int) $task['id']);
    }

    public function verify(Request $request): void
    {
        $task = $this->load($request);
        try {
            $this->service->verify($task, (string) $request->post('note', ''));
            Flash::success(__('executive.tasks.verified'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/tasks/' . (int) $task['id']);
            return;
        }
        $this->redirect('/executive/tasks/' . (int) $task['id']);
    }

    private function load(Request $request): array
    {
        $task = $this->repo->find((int) $request->paramInt('id'));
        if ($task === null) {
            \App\ErrorHandler::renderNotFound();
            exit;
        }
        if (!$this->service->canView($task)) {
            $this->forbidUnless(false);
        }
        return $task;
    }
}
