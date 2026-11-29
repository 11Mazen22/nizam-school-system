<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\FacilityRepository;
use App\Request;
use App\Response;
use App\Services\FacilityService;
use RuntimeException;

/**
 * The physical school model: buildings, floors and where each room sits.
 * Viewing needs facilities.view; every write needs facilities.manage (enforced
 * by the route middleware, not by this class).
 */
final class FacilityController extends Controller
{
    public function __construct(
        private readonly FacilityRepository $repo = new FacilityRepository(),
        private readonly FacilityService $service = new FacilityService(),
    ) {
    }

    public function index(Request $request): void
    {
        $buildings = $this->repo->buildings();
        $floors = $this->repo->floors();
        $rooms = $this->repo->rooms();

        $placed = 0;
        foreach ($rooms as $room) {
            if ($room['building_id'] !== null) {
                $placed++;
            }
        }

        $this->view('facilities/index', [
            'buildings' => $buildings,
            'floors' => $floors,
            'rooms' => $rooms,
            'placed_rooms' => $placed,
            'unplaced_rooms' => count($rooms) - $placed,
        ]);
    }

    public function storeBuilding(Request $request): void
    {
        try {
            $this->service->createBuilding(
                (string) ($request->post('code') ?? ''),
                (string) ($request->post('name_en') ?? ''),
                (string) ($request->post('name_ar') ?? ''),
                (string) ($request->post('address') ?? '')
            );
            Flash::success(__('facilities.building_saved'));
        } catch (RuntimeException $e) {
            $this->fail($e);
            return;
        }
        Response::redirect('/facilities#buildings');
    }

    public function updateBuilding(Request $request): void
    {
        $building = $this->repo->findBuilding((int) $request->paramInt('id'));
        if ($building === null) {
            Flash::error(__('facilities.building_not_found'));
            Response::redirect('/facilities#buildings');
            return;
        }

        try {
            $this->service->updateBuilding(
                $building,
                (string) ($request->post('code') ?? ''),
                (string) ($request->post('name_en') ?? ''),
                (string) ($request->post('name_ar') ?? ''),
                (string) ($request->post('address') ?? '')
            );
            Flash::success(__('facilities.building_updated'));
        } catch (RuntimeException $e) {
            $this->fail($e);
            return;
        }
        Response::redirect('/facilities#buildings');
    }

    public function toggleBuilding(Request $request): void
    {
        $building = $this->repo->findBuilding((int) $request->paramInt('id'));
        if ($building === null) {
            Flash::error(__('facilities.building_not_found'));
            Response::redirect('/facilities#buildings');
            return;
        }

        try {
            $this->service->setBuildingActive($building, (int) $building['is_active'] !== 1);
            Flash::success(__('facilities.building_status_changed'));
        } catch (RuntimeException $e) {
            $this->fail($e);
            return;
        }
        Response::redirect('/facilities#buildings');
    }

    public function storeFloor(Request $request): void
    {
        try {
            $this->service->createFloor(
                (int) ($request->post('building_id') ?? 0),
                (string) ($request->post('code') ?? ''),
                (string) ($request->post('name_en') ?? ''),
                (string) ($request->post('name_ar') ?? ''),
                (int) ($request->post('floor_level') ?? 0)
            );
            Flash::success(__('facilities.floor_saved'));
        } catch (RuntimeException $e) {
            $this->fail($e);
            return;
        }
        Response::redirect('/facilities#floors');
    }

    public function updateFloor(Request $request): void
    {
        $floor = $this->repo->findFloor((int) $request->paramInt('id'));
        if ($floor === null) {
            Flash::error(__('facilities.floor_not_found'));
            Response::redirect('/facilities#floors');
            return;
        }

        try {
            $this->service->updateFloor(
                $floor,
                (string) ($request->post('code') ?? ''),
                (string) ($request->post('name_en') ?? ''),
                (string) ($request->post('name_ar') ?? ''),
                (int) ($request->post('floor_level') ?? 0)
            );
            Flash::success(__('facilities.floor_updated'));
        } catch (RuntimeException $e) {
            $this->fail($e);
            return;
        }
        Response::redirect('/facilities#floors');
    }

    public function toggleFloor(Request $request): void
    {
        $floor = $this->repo->findFloor((int) $request->paramInt('id'));
        if ($floor === null) {
            Flash::error(__('facilities.floor_not_found'));
            Response::redirect('/facilities#floors');
            return;
        }

        try {
            $this->service->setFloorActive($floor, (int) $floor['is_active'] !== 1);
            Flash::success(__('facilities.floor_status_changed'));
        } catch (RuntimeException $e) {
            $this->fail($e);
            return;
        }
        Response::redirect('/facilities#floors');
    }

    public function assignRoom(Request $request): void
    {
        $room = $this->repo->findRoom((int) $request->paramInt('id'));
        if ($room === null) {
            Flash::error(__('facilities.room_not_found'));
            Response::redirect('/facilities#rooms');
            return;
        }

        $buildingId = (int) ($request->post('building_id') ?? 0);
        $floorId = (int) ($request->post('floor_id') ?? 0);

        try {
            $this->service->assignRoom(
                $room,
                $buildingId > 0 ? $buildingId : null,
                $floorId > 0 ? $floorId : null
            );
            Flash::success(__('facilities.room_placed'));
        } catch (RuntimeException $e) {
            $this->fail($e);
            return;
        }
        Response::redirect('/facilities#rooms');
    }

    private function fail(RuntimeException $e): void
    {
        $key = 'facilities.error.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('facilities.error.generic') : $message);
        Response::redirect('/facilities');
    }
}
