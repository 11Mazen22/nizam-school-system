<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Request;
use App\Response;
use App\Repositories\StudentRepository;
use App\Repositories\TransportRepository;
use App\Services\TransportService;

final class TransportController extends Controller
{
    private TransportRepository $repository;
    private TransportService $service;

    public function __construct(?TransportRepository $repository = null)
    {
        $this->repository = $repository ?? new TransportRepository();
        $this->service = new TransportService($this->repository);
    }

    public function index(Request $request): void
    {
        $routes = $this->repository->allRoutes();
        $this->view('transport/index', ['routes' => $routes]);
    }

    public function show(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/transport');
            return;
        }
        $route = $this->repository->findRoute($id);
        if ($route === null) {
            Flash::error(__('transport.not_found'));
            Response::redirect('/transport');
            return;
        }

        $students = $this->repository->getStudentsForRoute((int) $id);
        $allStudents = (new StudentRepository())->all();

        $this->view('transport/show', [
            'route'       => $route,
            'students'    => $students,
            'allStudents' => $allStudents,
            'stops'       => $this->repository->stopsForRoute((int) $id),
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('transport/create');
    }

    public function store(Request $request): void
    {
        $name = trim((string) $request->post('route_name'));
        $vehicle = trim((string) $request->post('vehicle_number'));
        $driver = trim((string) $request->post('driver_name'));
        $phone = trim((string) $request->post('driver_phone'));

        if ($name === '' || $vehicle === '' || $driver === '' || $phone === '') {
            Flash::error(__('transport.missing_fields'));
            Response::redirect('/transport/create');
            return;
        }

        $id = $this->repository->createRoute([
            'route_name'     => $name,
            'vehicle_number' => $vehicle,
            'driver_name'    => $driver,
            'driver_phone'   => $phone,
            'capacity'       => (int) $request->post('capacity', 30),
            'fee_amount'     => (float) $request->post('fee_amount', 0.0),
        ]);

        Flash::success(__('transport.created_success'));
        Response::redirect('/transport/' . $id);
    }

    public function assign(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/transport');
            return;
        }
        $studentId = (int) $request->post('student_id');
        $stopId = (int) ($request->post('stop_id', '0') ?? '0');
        $pickup = trim((string) $request->post('pickup_point')) ?: null;
        $dropoff = trim((string) $request->post('dropoff_point')) ?: null;

        if ($studentId > 0) {
            try {
                $this->service->assignStudent($studentId, (int) $id, $stopId > 0 ? $stopId : null, $pickup, $dropoff);
                Flash::success(__('transport.assigned_success'));
            } catch (\RuntimeException $e) {
                $key = 'transport.' . $e->getMessage();
                $message = __($key);
                Flash::error($message === $key ? __('transport.missing_fields') : $message);
            }
        }

        Response::redirect('/transport/' . $id);
    }

    /** POST /transport/{id}/stops -- add an ordered stop to a route. */
    public function storeStop(Request $request): void
    {
        $routeId = $request->paramInt('id') ?? 0;
        try {
            $this->service->addStop(
                $routeId,
                (string) ($request->post('name', '') ?? ''),
                (int) ($request->post('sequence_no', '0') ?? '0') ?: null,
                $request->post('pickup_time'),
                $request->post('dropoff_time'),
                $request->post('fee_amount') === null || $request->post('fee_amount') === ''
                    ? null
                    : (float) $request->post('fee_amount'),
            );
            Flash::success(__('transport.stop_added'));
        } catch (\RuntimeException $e) {
            Flash::error($this->stopError($e->getMessage()));
        }
        Response::redirect('/transport/' . $routeId);
    }

    /** POST /transport/stops/{stopId}/deactivate */
    public function deactivateStop(Request $request): void
    {
        $stopId = $request->paramInt('stopId') ?? 0;
        $stop = $this->repository->findStop($stopId);
        $routeId = $stop === null ? 0 : (int) $stop['route_id'];
        try {
            $this->service->deactivateStop($stopId);
            Flash::success(__('transport.stop_deactivated'));
        } catch (\RuntimeException $e) {
            Flash::error($this->stopError($e->getMessage()));
        }
        Response::redirect('/transport/' . $routeId);
    }

    /** POST /transport/stops/{stopId}/reactivate */
    public function reactivateStop(Request $request): void
    {
        $stopId = $request->paramInt('stopId') ?? 0;
        $stop = $this->repository->findStop($stopId);
        $routeId = $stop === null ? 0 : (int) $stop['route_id'];
        try {
            $this->service->reactivateStop($stopId);
            Flash::success(__('transport.stop_reactivated'));
        } catch (\RuntimeException $e) {
            Flash::error($this->stopError($e->getMessage()));
        }
        Response::redirect('/transport/' . $routeId);
    }

    /** POST /transport/{id}/stops/reorder -- sequence[stopId] = position. */
    public function reorderStops(Request $request): void
    {
        $routeId = $request->paramInt('id') ?? 0;
        $sequence = $request->postMap('sequence') ?? [];
        asort($sequence, SORT_NUMERIC);
        $ids = array_map('intval', array_keys($sequence));
        try {
            $this->service->reorder($routeId, $ids);
            Flash::success(__('transport.stops_reordered'));
        } catch (\RuntimeException $e) {
            Flash::error($this->stopError($e->getMessage()));
        }
        Response::redirect('/transport/' . $routeId);
    }

    private function stopError(string $code): string
    {
        $key = 'transport.' . $code;
        $message = __($key);

        return $message === $key ? __('transport.missing_fields') : $message;
    }
}
