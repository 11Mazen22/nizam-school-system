<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\HelpRepository;
use App\Request;
use App\Response;
use App\Services\HelpService;
use RuntimeException;

/**
 * In-app help and feedback. Every signed-in person can submit; reading the
 * queue needs help.manage.
 */
final class HelpController extends Controller
{
    public function __construct(
        private readonly HelpRepository $repo = new HelpRepository(),
        private readonly HelpService $service = new HelpService(),
    ) {
    }

    public function index(Request $request): void
    {
        $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
        $this->view('help/index', [
            'categories' => HelpService::CATEGORIES,
            'mine' => $userId > 0 ? $this->repo->mine($userId) : [],
            'pagePath' => (string) ($request->query('page') ?? ''),
        ]);
    }

    public function submit(Request $request): void
    {
        try {
            $this->service->submit(
                (string) ($request->post('category') ?? ''),
                (string) ($request->post('subject') ?? ''),
                (string) ($request->post('message') ?? ''),
                $request->post('page_path'),
                $this->actorId()
            );
            Flash::success(__('help.submitted'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/help#feedback');
            return;
        }
        Response::redirect('/help#mine');
    }

    public function queue(Request $request): void
    {
        $this->view('help/queue', [
            'entries' => $this->repo->queue(),
        ]);
    }

    public function review(Request $request): void
    {
        $this->decide($request, true);
    }

    public function close(Request $request): void
    {
        $this->decide($request, false);
    }

    private function decide(Request $request, bool $review): void
    {
        $entry = $this->repo->find((int) $request->paramInt('id'));
        if ($entry === null) {
            Flash::error(__('help.entry_not_found'));
            Response::redirect('/help/feedback');
            return;
        }
        try {
            if ($review) {
                $this->service->review($entry, $request->post('note'), $this->actorId());
                Flash::success(__('help.reviewed'));
            } else {
                $this->service->close($entry, (string) ($request->post('note') ?? ''), $this->actorId());
                Flash::success(__('help.closed'));
            }
        } catch (RuntimeException $e) {
            $this->fail($e, '/help/feedback');
            return;
        }
        Response::redirect('/help/feedback');
    }

    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'help.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('help.generic') : $message);
        Response::redirect($back);
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }
}
