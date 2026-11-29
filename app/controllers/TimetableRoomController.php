<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Response;
use App\Services\TimetableCoverageService;
use App\Services\TimetableService;
use RuntimeException;

/**
 * Nizam -- the "where" and "is it complete" half of the timetable.
 *
 * Three screens, one module: the room list, the coverage report (declared
 * weekly load vs cells actually on the grid), and the room report (lessons with
 * no room, rooms too small for their class). Rooms are managed here; assigning
 * a room to a lesson goes through TimetableService so the room double-booking
 * check lives in the same place as the class and teacher checks.
 */
final class TimetableRoomController extends Controller
{
    public function __construct(
        private readonly TimetableCoverageService $coverage = new TimetableCoverageService(),
        private readonly TimetableService $timetable = new TimetableService(),
    ) {
    }

    /** GET /timetable/rooms */
    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $this->view('timetable/rooms', [
            'hasActiveYear' => $yearId !== null,
            'rooms' => $this->coverage->rooms(false),
            'kinds' => TimetableCoverageService::ROOM_KINDS,
            'canManage' => hasPermission('timetable.rooms'),
            'report' => $yearId === null ? null : $this->coverage->roomReport($yearId),
        ]);
    }

    /** GET /timetable/rooms/create */
    public function create(Request $request): void
    {
        $this->view('timetable/room-form', [
            'room' => null,
            'kinds' => TimetableCoverageService::ROOM_KINDS,
        ]);
    }

    /** POST /timetable/rooms */
    public function store(Request $request): void
    {
        try {
            $this->coverage->createRoom($this->input($request));
        } catch (RuntimeException $e) {
            $this->fail($e, '/timetable/rooms/create');
            return;
        }
        Flash::success(__('timetable.room_created'));
        Response::redirect('/timetable/rooms');
    }

    /** GET /timetable/rooms/{id}/edit */
    public function edit(Request $request): void
    {
        $id = $request->paramInt('id');
        $room = $id === null ? null : $this->coverage->findRoom($id);
        if ($id === null || $room === null) {
            Flash::error(__('timetable.room_err_not_found'));
            Response::redirect('/timetable/rooms');
            return;
        }
        $this->view('timetable/room-form', [
            'room' => $room,
            'kinds' => TimetableCoverageService::ROOM_KINDS,
        ]);
    }

    /** POST /timetable/rooms/{id} */
    public function update(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/timetable/rooms');
            return;
        }
        try {
            $this->coverage->updateRoom($id, $this->input($request));
        } catch (RuntimeException $e) {
            $this->fail($e, '/timetable/rooms/' . $id . '/edit');
            return;
        }
        Flash::success(__('timetable.room_saved'));
        Response::redirect('/timetable/rooms');
    }

    /** POST /timetable/rooms/{id}/deactivate */
    public function deactivate(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id !== null) {
            try {
                $this->coverage->deactivateRoom($id);
                Flash::success(__('timetable.room_deactivated'));
            } catch (RuntimeException $e) {
                $this->fail($e, '/timetable/rooms');
                return;
            }
        }
        Response::redirect('/timetable/rooms');
    }

    /** GET /timetable/coverage -- declared load vs the grid. */
    public function coverage(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $this->view('timetable/coverage', [
            'hasActiveYear' => $yearId !== null,
            'report' => $yearId === null ? null : $this->coverage->coverage($yearId),
        ]);
    }

    /** POST /timetable/{id}/room -- put a lesson in a room, or take it out. */
    public function assignRoom(Request $request): void
    {
        $id = $request->paramInt('id');
        $classId = (int) ($request->post('class_id', '0') ?? '0');
        $raw = trim((string) ($request->post('room_id', '') ?? ''));
        $roomId = $raw === '' ? null : (int) $raw;

        if ($id !== null) {
            try {
                $this->timetable->assignRoom($id, $roomId);
                Flash::success($roomId === null ? __('timetable.room_cleared') : __('timetable.room_assigned'));
            } catch (RuntimeException $e) {
                $message = match ($e->getMessage()) {
                    'room_conflict' => __('timetable.room_err_taken'),
                    'room_invalid' => __('timetable.room_err_inactive'),
                    'not_found' => __('timetable.room_err_not_found'),
                    'year_closed' => __('academic_years.year_closed'),
                    default => __('timetable.room_err_generic'),
                };
                Flash::set('danger', $message);
            }
        }

        Response::redirect('/timetable?class_id=' . $classId);
    }

    /** @return array<string,string> */
    private function input(Request $request): array
    {
        return [
            'code' => (string) ($request->post('code', '') ?? ''),
            'name_en' => (string) ($request->post('name_en', '') ?? ''),
            'name_ar' => (string) ($request->post('name_ar', '') ?? ''),
            'capacity' => (string) ($request->post('capacity', '') ?? ''),
            'building' => (string) ($request->post('building', '') ?? ''),
            'kind' => (string) ($request->post('kind', 'classroom') ?? 'classroom'),
            'is_active' => $request->post('is_active') === '1' ? '1' : '0',
        ];
    }

    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'timetable.room_err_' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('timetable.room_err_generic') : $message);
        Response::redirect($back);
    }
}
