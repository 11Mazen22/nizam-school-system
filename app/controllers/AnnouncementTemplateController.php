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
 * The bilingual template library. A template is a reusable AR/EN pair, so a
 * routine notice is never written in one language and remembered later.
 */
final class AnnouncementTemplateController extends Controller
{
    public function __construct(
        private readonly AnnouncementService $service = new AnnouncementService(),
        private readonly AnnouncementRepository $repo = new AnnouncementRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $this->view('announcements/templates', [
            'rows' => $this->repo->templates(false),
            'audiences' => AnnouncementService::AUDIENCES,
            'canManage' => hasPermission('announcements.templates'),
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('announcements/template-form', [
            'template' => null,
            'audiences' => AnnouncementService::AUDIENCES,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $created = $this->service->createTemplate($this->input($request), $this->actorId());
            Flash::set('success', __('announcements.templates_flash_created', ['code' => $created['code']]));
            $this->redirect('/announcements/templates');
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/announcements/templates/create');
        }
    }

    public function toggle(Request $request): void
    {
        $template = $this->load($request);
        try {
            $active = (string) $request->post('active', '1') === '1';
            $this->service->setTemplateActive($template, $active, $this->actorId());
            Flash::success(__($active ? 'announcements.templates_flash_active' : 'announcements.templates_flash_inactive'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/announcements/templates');
    }

    /** @return array<string,mixed> */
    private function input(Request $request): array
    {
        return [
            'name_en' => $request->post('name_en', ''),
            'name_ar' => $request->post('name_ar', ''),
            'audience' => $request->post('audience', 'all'),
            'title_en' => $request->post('title_en', ''),
            'title_ar' => $request->post('title_ar', ''),
            'body_en' => $request->post('body_en', ''),
            'body_ar' => $request->post('body_ar', ''),
        ];
    }

    private function load(Request $request): array
    {
        $template = $this->repo->findTemplate((int) $request->paramInt('id'));
        if ($template === null) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $template;
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function message(RuntimeException $e): string
    {
        $key = match ($e->getMessage()) {
            'name_en_required' => 'announcements.error_name_en',
            'name_ar_required' => 'announcements.error_name_ar',
            'title_en_required' => 'announcements.error_title_en',
            'title_ar_required' => 'announcements.error_title_ar',
            'body_en_required' => 'announcements.error_body_en',
            'body_ar_required' => 'announcements.error_body_ar',
            'invalid_audience' => 'announcements.error_audience',
            'title_too_long', 'field_too_long' => 'announcements.error_too_long',
            default => 'announcements.error_generic',
        };

        return __($key);
    }
}
