<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Repositories\ImprovementRepository;
use App\Request;
use App\Services\ImprovementService;
use RuntimeException;

/**
 * School improvement plans: list, plan sheet, and the action/review commands.
 * Every rule lives in ImprovementService; this class resolves inputs, maps
 * refusals to messages and redirects back to the plan sheet.
 */
final class ImprovementController extends Controller
{
    public function __construct(
        private readonly ImprovementService $service = new ImprovementService(),
        private readonly ImprovementRepository $repo = new ImprovementRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'q' => trim((string) ($request->query('q') ?? '')),
            'status' => $this->oneOf($request->query('status'), ImprovementService::PLAN_STATUSES),
        ];
        $result = $this->repo->paginatePlans($filters, max(1, (int) ($request->query('page') ?? 1)));

        $this->view('improvement/index', [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'summary' => $this->repo->planSummary(),
            'statuses' => ImprovementService::PLAN_STATUSES,
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('improvement/form', [
            'users' => $this->repo->activeUsers(),
            'years' => $this->repo->academicYears(),
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $created = $this->service->createPlan(
                (string) ($request->post('title') ?? ''),
                $request->post('summary'),
                (int) ($request->post('academic_year_id') ?? 0) ?: null,
                (int) ($request->post('owner_id') ?? 0) ?: null,
                $this->actorId()
            );
            Flash::success(__('improvement.flash_created', ['reference' => $created['reference']]));
            $this->redirect('/improvement/' . $created['id']);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/improvement/create');
        }
    }

    public function show(Request $request): void
    {
        $plan = $this->load($request);
        $goals = $this->repo->goals((int) $plan['id']);
        $actions = $this->repo->actionsForPlan((int) $plan['id']);
        $evidence = [];
        foreach ($this->repo->evidenceForPlan((int) $plan['id']) as $row) {
            $evidence[(int) $row['action_id']][] = $row;
        }

        $this->view('improvement/show', [
            'plan' => $plan,
            'goals' => $goals,
            'actions' => $actions,
            'evidence' => $evidence,
            'users' => $this->repo->activeUsers(),
            'canManage' => hasPermission('improvement.manage'),
            'canReview' => hasPermission('improvement.review'),
        ]);
    }

    public function addGoal(Request $request): void
    {
        $plan = $this->load($request);
        try {
            $this->service->addGoal(
                $plan,
                (string) ($request->post('title') ?? ''),
                $request->post('baseline'),
                (string) ($request->post('target') ?? ''),
                $request->post('measure'),
                $request->post('due_on'),
                $this->actorId()
            );
            Flash::success(__('improvement.flash_goal_added'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/improvement/' . (int) $plan['id']);
    }

    public function addAction(Request $request): void
    {
        $plan = $this->load($request);
        $goal = $this->loadGoal($request, (int) $plan['id']);
        try {
            $this->service->addAction(
                $goal,
                (string) ($request->post('description') ?? ''),
                (int) ($request->post('owner_id') ?? 0) ?: null,
                $request->post('due_on'),
                $this->actorId()
            );
            Flash::success(__('improvement.flash_action_added'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/improvement/' . (int) $plan['id']);
    }

    public function startAction(Request $request): void
    {
        $this->actionCommand($request, 'start');
    }

    public function completeAction(Request $request): void
    {
        $this->actionCommand($request, 'done');
    }

    public function cancelAction(Request $request): void
    {
        $this->actionCommand($request, 'cancel');
    }

    public function addEvidence(Request $request): void
    {
        $plan = $this->load($request);
        $action = $this->loadAction($request, (int) $plan['id']);
        try {
            $this->service->addEvidence($action, (string) ($request->post('note') ?? ''), $this->actorId());
            Flash::success(__('improvement.flash_evidence_added'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/improvement/' . (int) $plan['id']);
    }

    public function reviewGoal(Request $request): void
    {
        $plan = $this->load($request);
        $goal = $this->loadGoal($request, (int) $plan['id']);
        try {
            $this->service->reviewGoal(
                $goal,
                (string) ($request->post('verdict') ?? ''),
                (string) ($request->post('note') ?? ''),
                $this->actorId()
            );
            Flash::success(__('improvement.flash_goal_reviewed'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/improvement/' . (int) $plan['id']);
    }

    public function activate(Request $request): void
    {
        $plan = $this->load($request);
        try {
            $this->service->activate($plan, $this->actorId());
            Flash::success(__('improvement.flash_activated'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/improvement/' . (int) $plan['id']);
    }

    public function complete(Request $request): void
    {
        $plan = $this->load($request);
        try {
            $this->service->complete($plan, $this->actorId());
            Flash::success(__('improvement.flash_completed'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/improvement/' . (int) $plan['id']);
    }

    public function cancel(Request $request): void
    {
        $plan = $this->load($request);
        try {
            $this->service->cancel($plan, (string) ($request->post('reason') ?? ''), $this->actorId());
            Flash::success(__('improvement.flash_cancelled'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/improvement/' . (int) $plan['id']);
    }

    private function actionCommand(Request $request, string $command): void
    {
        $plan = $this->load($request);
        $action = $this->loadAction($request, (int) $plan['id']);
        try {
            if ($command === 'start') {
                $this->service->startAction($action, $this->actorId());
                Flash::success(__('improvement.flash_action_started'));
            } elseif ($command === 'done') {
                $this->service->completeAction($action, $this->actorId());
                Flash::success(__('improvement.flash_action_completed'));
            } else {
                $this->service->cancelAction(
                    $action,
                    (string) ($request->post('reason') ?? ''),
                    $this->actorId()
                );
                Flash::success(__('improvement.flash_action_cancelled'));
            }
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/improvement/' . (int) $plan['id']);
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

    private function loadGoal(Request $request, int $planId): array
    {
        $goal = $this->repo->findGoal((int) $request->paramInt('goalId'));
        if ($goal === null || (int) $goal['plan_id'] !== $planId) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $goal;
    }

    private function loadAction(Request $request, int $planId): array
    {
        $action = $this->repo->findAction((int) $request->paramInt('actionId'));
        if ($action === null || (int) $action['plan_id'] !== $planId) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $action;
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
            'title_required' => 'improvement.error_title',
            'goal_title_required' => 'improvement.error_goal_title',
            'target_required' => 'improvement.error_target',
            'action_required' => 'improvement.error_action',
            'title_too_long', 'field_too_long' => 'improvement.error_too_long',
            'unknown_owner' => 'improvement.error_owner',
            'unknown_year' => 'improvement.error_year',
            'invalid_date' => 'improvement.error_date',
            'plan_not_active' => 'improvement.error_plan_not_active',
            'goal_reviewed' => 'improvement.error_goal_reviewed',
            'evidence_required' => 'improvement.error_evidence',
            'evidence_needs_work' => 'improvement.error_evidence_state',
            'cancel_reason_required' => 'improvement.error_cancel_reason',
            'review_note_required' => 'improvement.error_review_note',
            'invalid_verdict' => 'improvement.error_verdict',
            'no_goals' => 'improvement.error_no_goals',
            'no_actions' => 'improvement.error_no_actions',
            'actions_open' => 'improvement.error_actions_open',
            'no_delivered_action' => 'improvement.error_no_delivered',
            'goals_unreviewed' => 'improvement.error_goals_unreviewed',
            'invalid_transition' => 'improvement.error_transition',
            'goal_not_found', 'action_not_found' => 'improvement.error_not_found',
            default => 'improvement.error_generic',
        };

        return __($key);
    }
}
