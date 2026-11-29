<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Repositories\AccessGovernanceRepository;
use App\Request;
use App\Services\OffboardingService;
use RuntimeException;

/**
 * Offboarding cases and their checklist. Completion performs the revocation;
 * the controller only routes.
 */
final class OffboardingController extends Controller
{
    public function __construct(
        private readonly OffboardingService $service = new OffboardingService(),
        private readonly AccessGovernanceRepository $repo = new AccessGovernanceRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'q' => trim((string) ($request->query('q') ?? '')),
            'status' => $this->oneOf($request->query('status'), OffboardingService::STATUSES),
        ];
        $result = $this->repo->paginateCases($filters, max(1, (int) ($request->query('page') ?? 1)));

        $this->view('offboarding/index', [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'summary' => $this->repo->caseSummary(),
            'statuses' => OffboardingService::STATUSES,
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('offboarding/form', [
            'users' => $this->repo->activeUsers(),
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $created = $this->service->open(
                (int) ($request->post('user_id') ?? 0),
                (string) ($request->post('reason') ?? ''),
                $request->post('last_working_day'),
                null,
                $this->actorId()
            );
            Flash::success(__('offboarding.flash_opened', ['reference' => $created['reference']]));
            $this->redirect('/offboarding/' . $created['id']);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/offboarding/create');
        }
    }

    public function show(Request $request): void
    {
        $case = $this->load($request);
        $this->view('offboarding/show', [
            'case' => $case,
            'tasks' => $this->repo->tasks((int) $case['id']),
            'humanTasks' => OffboardingService::HUMAN_TASKS,
            'isOpen' => (string) $case['status'] === 'open',
        ]);
    }

    public function tick(Request $request): void
    {
        $case = $this->load($request);
        try {
            $this->service->tick(
                $case,
                (string) ($request->post('task_key') ?? ''),
                (string) ($request->post('done') ?? '1') === '1',
                $request->post('note'),
                $this->actorId()
            );
            Flash::success(__('offboarding.flash_task'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/offboarding/' . (int) $case['id']);
    }

    public function complete(Request $request): void
    {
        $case = $this->load($request);
        try {
            $this->service->complete($case, $this->actorId());
            Flash::success(__('offboarding.flash_completed'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/offboarding/' . (int) $case['id']);
    }

    public function cancel(Request $request): void
    {
        $case = $this->load($request);
        try {
            $this->service->cancel($case, (string) ($request->post('cancel_reason') ?? ''), $this->actorId());
            Flash::success(__('offboarding.flash_cancelled'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/offboarding/' . (int) $case['id']);
    }

    private function load(Request $request): array
    {
        $case = $this->repo->findCase((int) $request->paramInt('id'));
        if ($case === null) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $case;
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
            'reason_required' => 'offboarding.error_reason',
            'cancel_reason_required' => 'offboarding.error_cancel_reason',
            'unknown_user' => 'offboarding.error_user',
            'already_inactive' => 'offboarding.error_inactive',
            'open_case_exists' => 'offboarding.error_open_case',
            'invalid_date' => 'offboarding.error_date',
            'unknown_task' => 'offboarding.error_task',
            'automatic_task' => 'offboarding.error_automatic',
            'checklist_incomplete' => 'offboarding.error_incomplete',
            'field_too_long' => 'offboarding.error_too_long',
            'invalid_transition' => 'offboarding.error_transition',
            'case_not_found' => 'offboarding.error_not_found',
            default => 'offboarding.error_generic',
        };

        return __($key);
    }
}
