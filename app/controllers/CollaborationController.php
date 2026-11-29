<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Repositories\CollaborationRepository;
use App\Request;
use App\Services\CollaborationService;
use RuntimeException;

/**
 * Teacher collaboration: shared department planning spaces.
 *
 * Reading is open to collaboration.view; contributing needs
 * collaboration.post; opening, closing and pinning need collaboration.manage.
 * Every decision lives in CollaborationService.
 */
final class CollaborationController extends Controller
{
    public function __construct(
        private readonly CollaborationService $service = new CollaborationService(),
        private readonly CollaborationRepository $repo = new CollaborationRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'q' => trim((string) ($request->query('q') ?? '')),
            'active' => in_array($request->query('active'), ['0', '1'], true) ? (string) $request->query('active') : '',
        ];

        $this->view('collaboration/index', [
            'spaces' => $this->repo->spaces($filters),
            'filters' => $filters,
            'summary' => $this->repo->summary(),
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('collaboration/form', [
            'subjects' => $this->repo->subjects(),
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $created = $this->service->createSpace(
                (string) ($request->post('code') ?? ''),
                (string) ($request->post('name_en') ?? ''),
                (string) ($request->post('name_ar') ?? ''),
                (int) ($request->post('subject_id') ?? 0) ?: null,
                $request->post('description'),
                $this->actorId()
            );
            Flash::success(__('collaboration.flash_space_created', ['code' => $created['code']]));
            $this->redirect('/collaboration/' . $created['id']);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/collaboration/create');
        }
    }

    public function show(Request $request): void
    {
        $space = $this->loadSpace($request);
        $notes = $this->repo->notes((int) $space['id']);
        $replies = [];
        foreach ($this->repo->repliesForSpace((int) $space['id']) as $reply) {
            $replies[(int) $reply['note_id']][] = $reply;
        }

        $this->view('collaboration/show', [
            'space' => $space,
            'notes' => $notes,
            'replies' => $replies,
            'canPost' => hasPermission('collaboration.post'),
            'canManage' => hasPermission('collaboration.manage'),
        ]);
    }

    public function addNote(Request $request): void
    {
        $space = $this->loadSpace($request);
        try {
            $this->service->addNote(
                $space,
                (string) ($request->post('title') ?? ''),
                (string) ($request->post('body') ?? ''),
                $this->actorId()
            );
            Flash::success(__('collaboration.flash_note_added'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/collaboration/' . (int) $space['id']);
    }

    public function addReply(Request $request): void
    {
        $space = $this->loadSpace($request);
        $note = $this->loadNote($request, (int) $space['id']);
        try {
            $this->service->addReply($space, $note, (string) ($request->post('body') ?? ''), $this->actorId());
            Flash::success(__('collaboration.flash_reply_added'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/collaboration/' . (int) $space['id']);
    }

    public function pin(Request $request): void
    {
        $this->pinCommand($request, true);
    }

    public function unpin(Request $request): void
    {
        $this->pinCommand($request, false);
    }

    public function activate(Request $request): void
    {
        $this->activeCommand($request, true);
    }

    public function deactivate(Request $request): void
    {
        $this->activeCommand($request, false);
    }

    private function pinCommand(Request $request, bool $pinned): void
    {
        $space = $this->loadSpace($request);
        $note = $this->loadNote($request, (int) $space['id']);
        try {
            $this->service->pin($space, $note, $pinned, $this->actorId());
            Flash::success(__($pinned ? 'collaboration.flash_pinned' : 'collaboration.flash_unpinned'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/collaboration/' . (int) $space['id']);
    }

    private function activeCommand(Request $request, bool $active): void
    {
        $space = $this->loadSpace($request);
        try {
            $this->service->setActive($space, $active, $this->actorId());
            Flash::success(__($active ? 'collaboration.flash_activated' : 'collaboration.flash_deactivated'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/collaboration/' . (int) $space['id']);
    }

    private function loadSpace(Request $request): array
    {
        $space = $this->repo->findSpace((int) $request->paramInt('id'));
        if ($space === null) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $space;
    }

    private function loadNote(Request $request, int $spaceId): array
    {
        $note = $this->repo->findNote((int) $request->paramInt('noteId'));
        if ($note === null || (int) $note['space_id'] !== $spaceId) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $note;
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function message(RuntimeException $e): string
    {
        $key = match ($e->getMessage()) {
            'invalid_code' => 'collaboration.error_code',
            'duplicate_code' => 'collaboration.error_duplicate',
            'name_required' => 'collaboration.error_name',
            'unknown_subject' => 'collaboration.error_subject',
            'title_required' => 'collaboration.error_title',
            'body_required' => 'collaboration.error_body',
            'reply_required' => 'collaboration.error_reply',
            'space_inactive' => 'collaboration.error_inactive',
            'field_too_long' => 'collaboration.error_too_long',
            'unknown_note' => 'collaboration.error_note',
            default => 'collaboration.error_generic',
        };

        return __($key);
    }
}
