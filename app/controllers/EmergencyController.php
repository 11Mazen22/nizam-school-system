<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Repositories\EmergencyRepository;
use App\Request;
use App\Services\EmergencyService;
use RuntimeException;

/**
 * Emergency plans and drills. Reading needs emergency.view; creating and
 * recording drills need emergency.manage; approval and retirement need
 * emergency.approve.
 */
final class EmergencyController extends Controller
{
    public function __construct(
        private readonly EmergencyService $service = new EmergencyService(),
        private readonly EmergencyRepository $repo = new EmergencyRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'q' => trim((string) ($request->query('q') ?? '')),
            'status' => $this->oneOf($request->query('status'), EmergencyService::PLAN_STATUSES),
            'type' => $this->oneOf($request->query('type'), EmergencyService::PLAN_TYPES),
        ];
        $result = $this->repo->paginatePlans($filters, max(1, (int) ($request->query('page') ?? 1)));

        $this->view('emergency/index', [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'summary' => $this->repo->summary(),
            'statuses' => EmergencyService::PLAN_STATUSES,
            'types' => EmergencyService::PLAN_TYPES,
            'today' => date('Y-m-d'),
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('emergency/form', [
            'types' => EmergencyService::PLAN_TYPES,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $created = $this->service->createPlan(
                (string) ($request->post('title') ?? ''),
                (string) ($request->post('plan_type') ?? ''),
                $request->post('scope'),
                $request->post('summary'),
                (int) ($request->post('version') ?? 1),
                $request->post('next_review_on'),
                $this->actorId()
            );
            Flash::success(__('emergency.flash_created', ['reference' => $created['reference']]));
            $this->redirect('/emergency/' . $created['id']);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/emergency/create');
        }
    }

    public function show(Request $request): void
    {
        $plan = $this->load($request);

        $this->view('emergency/show', [
            'plan' => $plan,
            'drills' => $this->repo->drillsForPlan((int) $plan['id']),
            'outcomes' => EmergencyService::OUTCOMES,
            'canManage' => hasPermission('emergency.manage'),
            'canApprove' => hasPermission('emergency.approve'),
            'today' => date('Y-m-d'),
        ]);
    }

    public function approve(Request $request): void
    {
        $plan = $this->load($request);
        try {
            $this->service->approve($plan, $this->actorId());
            Flash::success(__('emergency.flash_approved'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/emergency/' . (int) $plan['id']);
    }

    public function retire(Request $request): void
    {
        $plan = $this->load($request);
        try {
            $this->service->retire($plan, (string) ($request->post('reason') ?? ''), $this->actorId());
            Flash::success(__('emergency.flash_retired'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/emergency/' . (int) $plan['id']);
    }

    public function addDrill(Request $request): void
    {
        $plan = $this->load($request);
        try {
            $this->service->addDrill(
                $plan,
                (string) ($request->post('drilled_on') ?? ''),
                (string) ($request->post('outcome') ?? ''),
                $this->intOrNull($request->post('duration_minutes')),
                $this->intOrNull($request->post('participants')),
                $request->post('zones'),
                $request->post('findings'),
                $request->post('follow_up'),
                $this->actorId()
            );
            Flash::success(__('emergency.flash_drill_added'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/emergency/' . (int) $plan['id']);
    }

    private function load(Request $request): array
    {
        $plan = $this->repo->findPlan((int) $request->paramInt('id'));
        if ($plan === null) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $plan;
    }

    private function oneOf(?string $value, array $allowed): string
    {
        return in_array((string) $value, $allowed, true) ? (string) $value : '';
    }

    private function intOrNull(mixed $value): ?int
    {
        $value = trim((string) $value);

        return $value === '' ? null : (int) $value;
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function message(RuntimeException $e): string
    {
        $key = match ($e->getMessage()) {
            'title_required' => 'emergency.error_title',
            'invalid_type' => 'emergency.error_type',
            'invalid_version' => 'emergency.error_version',
            'invalid_date' => 'emergency.error_date',
            'future_drill' => 'emergency.error_future',
            'invalid_outcome' => 'emergency.error_outcome',
            'invalid_duration' => 'emergency.error_duration',
            'invalid_participants' => 'emergency.error_participants',
            'findings_required' => 'emergency.error_findings',
            'plan_not_approved' => 'emergency.error_not_approved',
            'approver_required' => 'emergency.error_approver',
            'retire_reason_required' => 'emergency.error_retire_reason',
            'invalid_transition' => 'emergency.error_transition',
            'field_too_long' => 'emergency.error_too_long',
            'plan_not_found' => 'emergency.error_not_found',
            default => 'emergency.error_generic',
        };

        return __($key);
    }
}
