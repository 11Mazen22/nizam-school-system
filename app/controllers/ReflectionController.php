<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Repositories\ReflectionRepository;
use App\Request;
use App\Services\ReflectionService;
use RuntimeException;

/**
 * Student reflections. The learner's page resolves the student from the
 * signed-in account, never from posted input. The staff page lists only
 * reflections the learner chose to share.
 */
final class ReflectionController extends Controller
{
    public function __construct(
        private readonly ReflectionService $service = new ReflectionService(),
        private readonly ReflectionRepository $repo = new ReflectionRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $student = $this->student();
        if ($student === null) {
            ErrorHandler::renderForbidden();
            exit;
        }

        $this->view('reflections/index', [
            'student' => $student,
            'reflections' => $this->repo->forStudent((int) $student['id']),
        ]);
    }

    public function store(Request $request): void
    {
        $student = $this->student();
        if ($student === null) {
            ErrorHandler::renderForbidden();
            exit;
        }
        try {
            $this->service->write(
                (int) $student['id'],
                (string) ($request->post('title') ?? ''),
                (string) ($request->post('body') ?? ''),
                (string) ($request->post('share_with_tutor') ?? '') === '1',
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
            Flash::success(__('reflections.flash_saved'));
            $this->redirect('/reflections');
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/reflections');
        }
    }

    public function shared(Request $request): void
    {
        $this->view('reflections/shared', [
            'reflections' => $this->repo->shared(),
            'summary' => $this->repo->summary(),
        ]);
    }

    private function student(): ?array
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        return $userId > 0 ? $this->service->resolveStudent($userId) : null;
    }

    private function message(RuntimeException $e): string
    {
        $key = match ($e->getMessage()) {
            'unknown_student' => 'reflections.error_student',
            'title_required' => 'reflections.error_title',
            'body_required' => 'reflections.error_body',
            'field_too_long' => 'reflections.error_too_long',
            default => 'reflections.error_generic',
        };

        return __($key);
    }
}
