<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\SourceRegistryRepository;
use App\Request;
use App\Response;
use App\Services\SourceRegistryService;
use RuntimeException;

/**
 * Institutional source registry (REQ-26.1).
 *
 * The register is the school's answer to "where does our data live?"; the
 * screen only records it. Reading needs sources.view, changing needs
 * sources.manage, and the service re-checks the permission.
 */
final class SourceRegistryController extends Controller
{
    public function __construct(
        private readonly SourceRegistryRepository $repo = new SourceRegistryRepository(),
        private readonly SourceRegistryService $service = new SourceRegistryService(),
    ) {
    }

    public function index(Request $request): void
    {
        $status = (string) ($request->query('status') ?? '');
        $this->view('sources/index', [
            'counts' => $this->repo->counts(),
            'sources' => $this->repo->all(in_array($status, ['active', 'retired'], true) ? $status : null),
            'kinds' => SourceRegistryService::KINDS,
            'status' => $status,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $this->service->register(
                (string) ($request->post('name') ?? ''),
                (string) ($request->post('kind') ?? ''),
                (string) ($request->post('owner_name') ?? ''),
                (string) ($request->post('location') ?? ''),
                (bool) $request->post('contains_personal_data'),
                $request->post('data_categories'),
                $request->post('access_method'),
                (string) ($request->post('last_reviewed_on') ?? ''),
                $request->post('next_review_on'),
                $request->post('notes'),
                $this->actorId()
            );
            Flash::success(__('sources.saved'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/sources#new');
            return;
        }
        Response::redirect('/sources');
    }

    public function review(Request $request): void
    {
        $source = $this->repo->find((int) $request->paramInt('id'));
        if ($source === null) {
            Flash::error(__('sources.not_found'));
            Response::redirect('/sources');
            return;
        }
        try {
            $this->service->review(
                $source,
                (string) ($request->post('last_reviewed_on') ?? ''),
                $request->post('next_review_on'),
                $request->post('notes'),
                $this->actorId()
            );
            Flash::success(__('sources.reviewed'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/sources');
            return;
        }
        Response::redirect('/sources');
    }

    public function retire(Request $request): void
    {
        $source = $this->repo->find((int) $request->paramInt('id'));
        if ($source === null) {
            Flash::error(__('sources.not_found'));
            Response::redirect('/sources');
            return;
        }
        try {
            $this->service->retire(
                $source,
                (string) ($request->post('retired_on') ?? date('Y-m-d')),
                (string) ($request->post('reason') ?? ''),
                $this->actorId()
            );
            Flash::success(__('sources.retired'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/sources');
            return;
        }
        Response::redirect('/sources');
    }

    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'sources.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('sources.generic') : $message);
        Response::redirect($back);
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }
}
