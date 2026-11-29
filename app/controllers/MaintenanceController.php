<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Repositories\AssetRepository;
use App\Request;
use App\Services\AssetService;
use RuntimeException;

/**
 * Maintenance requests: report -> assign -> repair -> resolve -> verify.
 *
 * A verified repair is the only state that returns an item to service.
 * Cancellation is reasoned and restores the item only when no other open
 * request remains.
 */
final class MaintenanceController extends Controller
{
    public function __construct(
        private readonly AssetService $service = new AssetService(),
        private readonly AssetRepository $repo = new AssetRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'q' => trim((string) ($request->query('q') ?? '')),
            'status' => $this->oneOf($request->query('status'), AssetService::REQUEST_STATUSES),
            'priority' => $this->oneOf($request->query('priority'), AssetService::PRIORITIES),
            'overdue' => $request->query('overdue') === '1',
        ];
        $result = $this->repo->paginateRequests($filters, max(1, (int) ($request->query('page') ?? 1)));

        $this->view('maintenance/index', [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'summary' => $this->service->summary(),
            'statuses' => AssetService::REQUEST_STATUSES,
            'priorities' => AssetService::PRIORITIES,
            'canManage' => hasPermission('maintenance.manage'),
        ]);
    }

    public function create(Request $request): void
    {
        $assetId = (int) ($request->query('asset_id') ?? 0);
        $this->view('maintenance/form', [
            'assets' => $this->repo->assetsForSelect(),
            'assetId' => $assetId,
            'priorities' => AssetService::PRIORITIES,
            'slaHours' => AssetService::SLA_HOURS,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $created = $this->service->report(
                (int) ($request->post('asset_id') ?? 0),
                [
                    'problem' => $request->post('problem', ''),
                    'priority' => $request->post('priority', 'normal'),
                ],
                $this->actorId()
            );
            Flash::set('success', __('maintenance.flash_reported', ['reference' => $created['reference']]));
            $this->redirect('/maintenance/' . $created['id']);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/maintenance/create');
        }
    }

    public function show(Request $request): void
    {
        $record = $this->load($request);
        $this->view('maintenance/show', [
            'record' => $record,
            'events' => $this->repo->events((int) $record['id']),
            'users' => $this->repo->selectableUsers(),
            'priorities' => AssetService::PRIORITIES,
            'slaHours' => AssetService::SLA_HOURS,
            'canManage' => hasPermission('maintenance.manage'),
        ]);
    }

    public function assign(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->assign(
                (int) $record['id'],
                (int) ($request->post('assignee_id') ?? 0),
                $request->post('priority'),
                $this->actorId()
            );
            Flash::success(__('maintenance.flash_assigned'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/maintenance/' . (int) $record['id']);
    }

    public function start(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->start((int) $record['id'], $this->actorId());
            Flash::success(__('maintenance.flash_started'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/maintenance/' . (int) $record['id']);
    }

    public function resolve(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->resolve(
                (int) $record['id'],
                (string) ($request->post('resolution') ?? ''),
                $request->post('repair_cost'),
                $this->actorId()
            );
            Flash::success(__('maintenance.flash_resolved'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/maintenance/' . (int) $record['id']);
    }

    public function verify(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->verify((int) $record['id'], $this->actorId());
            Flash::success(__('maintenance.flash_verified'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/maintenance/' . (int) $record['id']);
    }

    public function cancel(Request $request): void
    {
        $record = $this->load($request);
        try {
            $this->service->cancel((int) $record['id'], (string) ($request->post('cancel_reason') ?? ''), $this->actorId());
            Flash::success(__('maintenance.flash_cancelled'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/maintenance/' . (int) $record['id']);
    }

    private function load(Request $request): array
    {
        $record = $this->repo->findRequest((int) $request->paramInt('id'));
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
            'asset_not_found' => 'maintenance.error_asset',
            'asset_retired' => 'maintenance.error_asset_retired',
            'problem_required' => 'maintenance.error_problem',
            'invalid_priority' => 'maintenance.error_priority',
            'invalid_assignee' => 'maintenance.error_assignee',
            'resolution_required' => 'maintenance.error_resolution',
            'cancel_reason_required' => 'maintenance.error_cancel_reason',
            'invalid_cost' => 'maintenance.error_cost',
            'invalid_transition' => 'maintenance.error_transition',
            'request_not_found' => 'maintenance.error_not_found',
            'field_too_long' => 'maintenance.error_too_long',
            default => 'maintenance.error_generic',
        };

        return __($key);
    }
}
