<?php

declare(strict_types=1);

namespace App\Controllers;

use App\ErrorHandler;
use App\Flash;
use App\Repositories\ExecutiveDocumentRepository;
use App\Repositories\ExecutiveRepository;
use App\Request;
use App\Response;
use App\Services\ExecutiveDocumentService;
use App\Services\ExecutiveService;
use RuntimeException;

final class ExecutiveDocumentController extends ExecutiveBaseController
{
    public function __construct(
        private readonly ExecutiveDocumentRepository $repo = new ExecutiveDocumentRepository(),
        private readonly ExecutiveRepository $org = new ExecutiveRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
        private readonly ExecutiveDocumentService $service = new ExecutiveDocumentService(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'status' => (string) ($request->query('status') ?? 'active'),
            'category' => (string) ($request->query('category') ?? ''),
            'q' => (string) ($request->query('q') ?? ''),
            'allow_restricted' => $this->executive->can('executive.documents.confidential'),
        ];
        $result = $this->repo->paginate($filters, max(1, (int) ($request->query('page') ?? 1)));
        $this->view('executive/documents/index', [
            'documents' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'categories' => ExecutiveDocumentService::CATEGORIES,
            'canManage' => $this->service->canManage(),
            'canConfidential' => $this->executive->can('executive.documents.confidential'),
            'members' => $this->service->canManage() ? $this->org->assignableMemberships() : [],
            'departments' => $this->org->departments(true),
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $id = $this->service->create([
                'title' => (string) $request->post('title', ''),
                'description' => (string) $request->post('description', ''),
                'category' => (string) $request->post('category', 'general'),
                'confidentiality' => (string) $request->post('confidentiality', 'normal'),
                'owner_membership_id' => $request->post('owner_membership_id'),
                'department_id' => $request->post('department_id'),
            ], $_FILES['file'] ?? []);
            Flash::success(__('executive.documents.created'));
            $this->redirect('/executive/documents/' . $id);
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/documents');
        }
    }

    public function show(Request $request): void
    {
        $document = $this->load($request);
        if (!$this->service->canView($document)) {
            $this->forbidUnless(false);
        }
        $links = [];
        foreach ($this->repo->links((int) $document['id']) as $link) {
            $link['label'] = $this->repo->entityLabel((string) $link['entity_type'], (int) $link['entity_id']);
            $links[] = $link;
        }
        $this->view('executive/documents/show', [
            'document' => $document,
            'versions' => $this->repo->versions((int) $document['id']),
            'links' => $links,
            'linkable' => $this->service->canManage() ? $this->repo->linkableEntities() : [],
            'members' => $this->service->canManage() ? $this->org->assignableMemberships() : [],
            'departments' => $this->org->departments(true),
            'canManage' => $this->service->canManage(),
            'canConfidential' => $this->executive->can('executive.documents.confidential'),
        ]);
    }

    public function update(Request $request): void
    {
        $document = $this->load($request);
        try {
            $this->service->updateMeta($document, [
                'title' => (string) $request->post('title', ''),
                'description' => (string) $request->post('description', ''),
                'category' => (string) $request->post('category', 'general'),
                'confidentiality' => (string) $request->post('confidentiality', 'normal'),
                'owner_membership_id' => $request->post('owner_membership_id'),
                'department_id' => $request->post('department_id'),
            ]);
            Flash::success(__('executive.documents.updated'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/documents/' . (int) $document['id']);
            return;
        }
        $this->redirect('/executive/documents/' . (int) $document['id']);
    }

    public function version(Request $request): void
    {
        $document = $this->load($request);
        try {
            $version = $this->service->addVersion($document, $_FILES['file'] ?? []);
            Flash::success(__('executive.documents.version_added', ['version' => $version]));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/documents/' . (int) $document['id']);
            return;
        }
        $this->redirect('/executive/documents/' . (int) $document['id'] . '#versions');
    }

    public function archive(Request $request): void
    {
        $document = $this->load($request);
        try {
            $this->service->setArchived($document, true);
            Flash::success(__('executive.documents.archived'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/documents/' . (int) $document['id']);
            return;
        }
        $this->redirect('/executive/documents/' . (int) $document['id']);
    }

    public function restore(Request $request): void
    {
        $document = $this->load($request);
        try {
            $this->service->setArchived($document, false);
            Flash::success(__('executive.documents.restored'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/documents/' . (int) $document['id']);
            return;
        }
        $this->redirect('/executive/documents/' . (int) $document['id']);
    }

    public function link(Request $request): void
    {
        $document = $this->load($request);
        [$type, $entityId] = $this->entityPair((string) $request->post('entity', ''));
        try {
            $this->service->link($document, $type, $entityId);
            Flash::success(__('executive.documents.linked'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/documents/' . (int) $document['id']);
            return;
        }
        $this->redirect('/executive/documents/' . (int) $document['id'] . '#links');
    }

    public function unlink(Request $request): void
    {
        $document = $this->load($request);
        [$type, $entityId] = $this->entityPair((string) $request->post('entity', ''));
        try {
            $this->service->unlink($document, $type, $entityId);
            Flash::success(__('executive.documents.unlinked'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/documents/' . (int) $document['id']);
            return;
        }
        $this->redirect('/executive/documents/' . (int) $document['id'] . '#links');
    }

    public function download(Request $request): void
    {
        $document = $this->load($request);
        try {
            $version = $request->query('version');
            $file = $this->service->download($document, $version !== null && $version !== '' ? (int) $version : null);
        } catch (RuntimeException $e) {
            if ($e->getMessage() === 'forbidden') {
                ErrorHandler::renderForbidden();
            } else {
                ErrorHandler::renderNotFound();
            }
            return;
        }
        Response::downloadFile($file['bytes'], $file['filename'], $file['mime']);
    }

    private function load(Request $request): array
    {
        $document = $this->repo->find((int) $request->paramInt('id'));
        if ($document === null) {
            ErrorHandler::renderNotFound();
            exit;
        }
        return $document;
    }

    /** @return array{0:string,1:int} */
    private function entityPair(string $value): array
    {
        [$type, $id] = array_pad(explode(':', $value, 2), 2, '0');
        return [(string) $type, (int) $id];
    }
}
