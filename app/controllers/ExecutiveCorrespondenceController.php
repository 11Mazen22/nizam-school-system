<?php

declare(strict_types=1);

namespace App\Controllers;

use App\ErrorHandler;
use App\Flash;
use App\Repositories\ExecutiveCorrespondenceRepository;
use App\Repositories\ExecutiveDocumentRepository;
use App\Repositories\ExecutiveRepository;
use App\Request;
use App\Services\ExecutiveCorrespondenceService;
use RuntimeException;

final class ExecutiveCorrespondenceController extends ExecutiveBaseController
{
    public function __construct(
        private readonly ExecutiveCorrespondenceRepository $repo = new ExecutiveCorrespondenceRepository(),
        private readonly ExecutiveRepository $org = new ExecutiveRepository(),
        private readonly ExecutiveDocumentRepository $documents = new ExecutiveDocumentRepository(),
        private readonly ExecutiveCorrespondenceService $service = new ExecutiveCorrespondenceService(),
        private readonly \App\Services\ExecutiveDocumentService $documentService = new \App\Services\ExecutiveDocumentService(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'direction' => (string) ($request->query('direction') ?? ''),
            'status' => (string) ($request->query('status') ?? ''),
            'q' => (string) ($request->query('q') ?? ''),
        ];
        $result = $this->repo->paginate($filters, max(1, (int) ($request->query('page') ?? 1)));
        $this->view('executive/correspondence/index', [
            'records' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'departments' => $this->org->departments(true),
            'canManage' => hasPermission('executive.correspondence.manage'),
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $id = $this->service->create([
                'direction' => (string) $request->post('direction', 'incoming'),
                'subject' => (string) $request->post('subject', ''),
                'sender' => (string) $request->post('sender', ''),
                'recipient' => (string) $request->post('recipient', ''),
                'doc_date' => (string) $request->post('doc_date', ''),
                'department_id' => $request->post('department_id'),
                'confidentiality' => (string) $request->post('confidentiality', 'normal'),
                'body' => (string) $request->post('body', ''),
            ]);
            Flash::success(__('executive.correspondence.created'));
            $this->redirect('/executive/correspondence/' . $id);
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/correspondence#register');
        }
    }

    public function show(Request $request): void
    {
        $record = $this->load($request);
        $this->view('executive/correspondence/show', [
            'record' => $record,
            'canManage' => hasPermission('executive.correspondence.manage'),
            'documents' => hasPermission('executive.documents.view') ? $this->documents->forEntity('correspondence', (int) $record['id']) : [],
            'canAttach' => hasPermission('executive.documents.manage'),
            'attachCategories' => \App\Services\ExecutiveDocumentService::CATEGORIES,
        ]);
    }

    /** Attach a file straight to this letter, so its scan lives with it. */
    public function attach(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->documentService->attachToMatter('correspondence', (int) $record['id'], [
                'title' => (string) $request->post('title', ''),
                'description' => (string) $request->post('description', ''),
                'category' => (string) $request->post('category', 'correspondence'),
                'confidentiality' => (string) $request->post('confidentiality', 'normal'),
                'owner_membership_id' => $request->post('owner_membership_id'),
                'department_id' => $request->post('department_id'),
            ], $request->file('file') ?? []);
            Flash::success(__('executive.documents.attached'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/correspondence/' . (int) $record['id'] . '#documents');
            return;
        }
        \App\Response::redirect('/executive/correspondence/' . (int) $record['id'] . '#documents');
    }

    public function status(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->setStatus($record, (string) $request->post('status', 'registered'));
            Flash::success(__('executive.correspondence.updated'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/correspondence/' . (int) $record['id']);
            return;
        }
        $this->redirect('/executive/correspondence/' . (int) $record['id']);
    }

    /** Record that the letter left the office. */
    public function dispatch(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->dispatch(
                $record,
                (string) $request->post('dispatched_on', ''),
                $request->post('note'),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
            Flash::success(__('executive.correspondence.dispatched'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/correspondence/' . (int) $record['id'] . '#dispatch');
            return;
        }
        $this->redirect('/executive/correspondence/' . (int) $record['id'] . '#dispatch');
    }

    /** Record the other side's confirmation that the letter arrived. */
    public function acknowledge(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->acknowledge(
                $record,
                (string) $request->post('acknowledged_on', ''),
                $request->post('reference'),
                $request->post('note'),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
            Flash::success(__('executive.correspondence.acknowledged'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/correspondence/' . (int) $record['id'] . '#dispatch');
            return;
        }
        $this->redirect('/executive/correspondence/' . (int) $record['id'] . '#dispatch');
    }

    private function load(Request $request): array
    {
        $record = $this->repo->find((int) $request->paramInt('id'));
        if ($record === null) {
            ErrorHandler::renderNotFound();
            exit;
        }
        return $record;
    }
}
