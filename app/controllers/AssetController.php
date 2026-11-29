<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Repositories\AssetRepository;
use App\Repositories\RoomRepository;
use App\Request;
use App\Services\AssetService;
use RuntimeException;

/**
 * The asset register: what the school owns, where it is, who is responsible
 * and what condition it is in. Repair work lives in MaintenanceController.
 *
 * The controller shapes input and renders; every rule about a legal status
 * change lives in AssetService.
 */
final class AssetController extends Controller
{
    public function __construct(
        private readonly AssetService $service = new AssetService(),
        private readonly AssetRepository $repo = new AssetRepository(),
        private readonly RoomRepository $rooms = new RoomRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'q' => trim((string) ($request->query('q') ?? '')),
            'category' => $this->oneOf($request->query('category'), AssetService::CATEGORIES),
            'status' => $this->oneOf($request->query('status'), AssetService::ASSET_STATUSES),
            'condition' => $this->oneOf($request->query('condition'), AssetService::CONDITIONS),
        ];
        $result = $this->repo->paginateAssets($filters, max(1, (int) ($request->query('page') ?? 1)));

        $this->view('assets/index', [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'summary' => $this->service->summary(),
            'categories' => AssetService::CATEGORIES,
            'conditions' => AssetService::CONDITIONS,
            'statuses' => AssetService::ASSET_STATUSES,
            'canManage' => hasPermission('assets.manage'),
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('assets/form', [
            'asset' => null,
            'rooms' => $this->rooms->all(true),
            'users' => $this->repo->selectableUsers(),
            'categories' => AssetService::CATEGORIES,
            'conditions' => AssetService::CONDITIONS,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $created = $this->service->register($this->input($request), $this->actorId());
            Flash::set('success', __('assets.flash_created', ['code' => $created['code']]));
            $this->redirect('/assets/' . $created['id']);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/assets/create');
        }
    }

    public function show(Request $request): void
    {
        $asset = $this->load($request);
        $maintenance = $this->repo->paginateRequests(['asset_id' => (int) $asset['id']], 1, 50);

        $this->view('assets/show', [
            'asset' => $asset,
            'requests' => $maintenance['rows'],
            'rooms' => $this->rooms->all(true),
            'users' => $this->repo->selectableUsers(),
            'categories' => AssetService::CATEGORIES,
            'conditions' => AssetService::CONDITIONS,
            'canManage' => hasPermission('assets.manage'),
            'canMaintain' => hasPermission('maintenance.manage'),
            'retired' => in_array((string) $asset['status'], ['retired', 'disposed'], true),
        ]);
    }

    public function update(Request $request): void
    {
        $asset = $this->load($request);
        try {
            $this->service->update($asset, $this->input($request), $this->actorId());
            Flash::success(__('assets.flash_updated'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/assets/' . (int) $asset['id']);
    }

    public function retire(Request $request): void
    {
        $asset = $this->load($request);
        try {
            $this->service->retire($asset, (string) ($request->post('retire_reason') ?? ''), $this->actorId());
            Flash::success(__('assets.flash_retired'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/assets/' . (int) $asset['id']);
    }

    /** @return array<string,mixed> */
    private function input(Request $request): array
    {
        return [
            'name' => $request->post('name', ''),
            'category' => $request->post('category', 'other'),
            'serial_no' => $request->post('serial_no'),
            'room_id' => $request->post('room_id'),
            'custodian_user_id' => $request->post('custodian_user_id'),
            'purchase_date' => $request->post('purchase_date'),
            'purchase_cost' => $request->post('purchase_cost'),
            'condition_state' => $request->post('condition_state', 'good'),
            'notes' => $request->post('notes'),
        ];
    }

    private function load(Request $request): array
    {
        $asset = $this->repo->findAsset((int) $request->paramInt('id'));
        if ($asset === null) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $asset;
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
            'invalid_name' => 'assets.error_name',
            'invalid_category' => 'assets.error_category',
            'invalid_condition' => 'assets.error_condition',
            'unknown_room' => 'assets.error_room',
            'unknown_custodian' => 'assets.error_custodian',
            'invalid_purchase_date' => 'assets.error_purchase_date',
            'invalid_cost' => 'assets.error_cost',
            'asset_not_editable' => 'assets.error_not_editable',
            'retire_reason_required' => 'assets.error_retire_reason',
            'open_maintenance' => 'assets.error_open_maintenance',
            'invalid_transition' => 'assets.error_transition',
            'field_too_long' => 'assets.error_too_long',
            'asset_not_found' => 'assets.error_not_found',
            default => 'assets.error_generic',
        };

        return __($key);
    }
}
