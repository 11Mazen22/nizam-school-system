<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Repositories\AnnouncementRepository;
use App\Request;
use App\Services\AnnouncementService;
use RuntimeException;

/**
 * The announcement board: controlled publication, bilingual content and a
 * stored acknowledgement per reader.
 */
final class AnnouncementController extends Controller
{
    public function __construct(
        private readonly AnnouncementService $service = new AnnouncementService(),
        private readonly AnnouncementRepository $repo = new AnnouncementRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $now = date('Y-m-d H:i:s');
        $this->service->releaseDue();
        $filters = [
            'q' => trim((string) ($request->query('q') ?? '')),
            'status' => $this->oneOf($request->query('status'), AnnouncementService::STATUSES),
            'audience' => $this->oneOf($request->query('audience'), AnnouncementService::AUDIENCES),
        ];
        $canManage = hasPermission('announcements.manage');
        $viewerId = $this->actorId() ?? 0;
        $result = $this->repo->paginate($filters, $canManage, $viewerId, max(1, (int) ($request->query('page') ?? 1)));

        $this->view('announcements/index', [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'summary' => $this->repo->summary($now),
            'audiences' => AnnouncementService::AUDIENCES,
            'statuses' => AnnouncementService::STATUSES,
            'canManage' => $canManage,
            'canTemplates' => hasPermission('announcements.templates'),
        ]);
    }

    public function create(Request $request): void
    {
        $templateId = (int) ($request->query('template') ?? 0);
        $template = $templateId > 0 ? $this->repo->findTemplate($templateId) : null;
        $prefill = $template === null ? null : [
            'template_id' => (int) $template['id'],
            'title_en' => (string) $template['title_en'],
            'title_ar' => (string) $template['title_ar'],
            'body_en' => (string) $template['body_en'],
            'body_ar' => (string) $template['body_ar'],
            'audience' => (string) $template['audience'],
            'priority' => 'normal',
            'audience_class_id' => null,
        ];

        $this->view('announcements/form', [
            'announcement' => $prefill,
            'templates' => $this->repo->templates(true),
            'classes' => $this->repo->classesForSelect(),
            'audiences' => AnnouncementService::AUDIENCES,
            'priorities' => AnnouncementService::PRIORITIES,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $created = $this->service->saveDraft($this->input($request), $this->actorId());
            Flash::set('success', __('announcements.flash_drafted', ['reference' => $created['reference']]));
            $this->redirect('/announcements/' . $created['id']);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/announcements/create');
        }
    }

    public function edit(Request $request): void
    {
        $record = $this->load($request);
        $this->view('announcements/form', [
            'announcement' => $record,
            'templates' => $this->repo->templates(true),
            'classes' => $this->repo->classesForSelect(),
            'audiences' => AnnouncementService::AUDIENCES,
            'priorities' => AnnouncementService::PRIORITIES,
        ]);
    }

    public function show(Request $request): void
    {
        $record = $this->load($request);
        $viewerId = $this->actorId() ?? 0;
        $this->view('announcements/show', [
            'announcement' => $record,
            'templates' => $this->repo->templates(true),
            'classes' => $this->repo->classesForSelect(),
            'audiences' => AnnouncementService::AUDIENCES,
            'priorities' => AnnouncementService::PRIORITIES,
            'acknowledged' => $viewerId > 0 && $this->repo->hasAcknowledged((int) $record['id'], $viewerId),
            'acknowledgements' => hasPermission('announcements.manage')
                ? $this->repo->acknowledgements((int) $record['id'])
                : [],
            'canManage' => hasPermission('announcements.manage'),
            'canTemplates' => hasPermission('announcements.templates'),
        ]);
    }

    public function update(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->updateDraft($record, $this->input($request), $this->actorId());
            Flash::success(__('announcements.flash_updated'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/announcements/' . (int) $record['id']);
    }

    public function publish(Request $request): void
    {
        $record = $this->load($request);
        try {
            $state = $this->service->publish($record, $request->post('publish_at'), $this->actorId());
            Flash::success(__($state === 'scheduled' ? 'announcements.flash_scheduled' : 'announcements.flash_published'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/announcements/' . (int) $record['id']);
    }

    public function withdraw(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->withdraw($record, (string) ($request->post('withdraw_reason') ?? ''), $this->actorId());
            Flash::success(__('announcements.flash_withdrawn'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/announcements/' . (int) $record['id']);
    }

    public function acknowledge(Request $request): void
    {
        $record = $this->load($request);
        try {
            $recorded = $this->service->acknowledge($record, (int) ($this->actorId() ?? 0));
            Flash::success(__($recorded ? 'announcements.flash_acknowledged' : 'announcements.flash_already_acknowledged'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/announcements/' . (int) $record['id']);
    }

    /** @return array<string,mixed> */
    private function input(Request $request): array
    {
        return [
            'template_id' => $request->post('template_id'),
            'title_en' => $request->post('title_en', ''),
            'title_ar' => $request->post('title_ar', ''),
            'body_en' => $request->post('body_en', ''),
            'body_ar' => $request->post('body_ar', ''),
            'audience' => $request->post('audience', 'all'),
            'audience_class_id' => $request->post('audience_class_id'),
            'priority' => $request->post('priority', 'normal'),
            'publish_at' => $request->post('publish_at'),
            'expires_at' => $request->post('expires_at'),
        ];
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

    private function oneOf(?string $value, array $allowed): string
    {
        return in_array((string) $value, $allowed, true) ? (string) $value : '';
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function message(RuntimeException $e): string
    {
        $key = match ($e->getMessage()) {
            'title_en_required' => 'announcements.error_title_en',
            'title_ar_required' => 'announcements.error_title_ar',
            'body_en_required' => 'announcements.error_body_en',
            'body_ar_required' => 'announcements.error_body_ar',
            'title_too_long' => 'announcements.error_title_long',
            'field_too_long' => 'announcements.error_too_long',
            'invalid_audience' => 'announcements.error_audience',
            'invalid_priority' => 'announcements.error_priority',
            'class_required', 'unknown_class' => 'announcements.error_class',
            'unknown_template' => 'announcements.error_template',
            'invalid_datetime' => 'announcements.error_datetime',
            'expiry_before_publish' => 'announcements.error_expiry',
            'not_editable' => 'announcements.error_not_editable',
            'incomplete_announcement' => 'announcements.error_incomplete',
            'invalid_transition' => 'announcements.error_transition',
            'withdraw_reason_required' => 'announcements.error_withdraw_reason',
            'not_published' => 'announcements.error_not_published',
            'unknown_reader' => 'announcements.error_reader',
            'announcement_not_found' => 'announcements.error_not_found',
            default => 'announcements.error_generic',
        };

        return __($key);
    }
}
