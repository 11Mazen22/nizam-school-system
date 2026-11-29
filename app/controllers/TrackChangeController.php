<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Repositories\StudentRepository;
use App\Request;
use App\Response;
use App\Services\TrackChangeService;
use RuntimeException;

/**
 * Nizam -- Baccalaureate track change (Decision 150/2026, Articles 6 and 9).
 *
 * Read and write in one screen: the learner's current pathway, the pathways
 * their inclusion category allows, the prerequisite statement the school must
 * record, and the append-only history of every previous change.
 */
final class TrackChangeController extends Controller
{
    public function __construct(
        private readonly TrackChangeService $service = new TrackChangeService(),
        private readonly StudentRepository $students = new StudentRepository(),
    ) {
    }

    /** GET /students/{id}/track-change */
    public function show(Request $request): void
    {
        $studentId = $request->paramInt('id');
        $yearId = AcademicYearContext::activeYearId();
        if ($studentId === null || $yearId === null) {
            Response::redirect('/students');
            return;
        }

        $student = $this->students->find($studentId);
        if ($student === null) {
            Flash::error(__('students.not_found'));
            Response::redirect('/students');
            return;
        }

        try {
            $data = $this->service->view($studentId, $yearId);
        } catch (RuntimeException) {
            Flash::error(__('track_change.err_track_student_not_found'));
            Response::redirect('/students/' . $studentId);
            return;
        }

        $this->view('students/track-change', [
            'student' => $student,
            'studentId' => $studentId,
            'data' => $data,
        ]);
    }

    /** POST /students/{id}/track-change */
    public function store(Request $request): void
    {
        $studentId = $request->paramInt('id');
        $yearId = AcademicYearContext::activeYearId();
        if ($studentId === null || $yearId === null) {
            Response::redirect('/students');
            return;
        }

        try {
            $this->service->change(
                $studentId,
                $yearId,
                (int) ($request->post('to_class_id') ?? 0),
                (string) ($request->post('prerequisites') ?? ''),
                (string) ($request->post('evidence') ?? ''),
                (string) ($request->post('reason') ?? ''),
                (string) ($request->post('changed_on') ?? date('Y-m-d')),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
        } catch (RuntimeException $e) {
            $key = 'track_change.err_' . $e->getMessage();
            $message = __($key);
            Flash::error($message === $key ? __('track_change.err_generic') : $message);
            Response::redirect('/students/' . $studentId . '/track-change');
            return;
        }

        Flash::success(__('track_change.saved'));
        Response::redirect('/students/' . $studentId . '/track-change');
    }

    /** POST /students/{id}/inclusion -- Article 9 category. */
    public function setInclusion(Request $request): void
    {
        $studentId = $request->paramInt('id');
        if ($studentId === null) {
            Response::redirect('/students');
            return;
        }

        try {
            $this->service->setInclusion(
                $studentId,
                (string) ($request->post('inclusion_category') ?? 'none'),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
        } catch (RuntimeException $e) {
            $key = 'track_change.err_' . $e->getMessage();
            $message = __($key);
            Flash::error($message === $key ? __('track_change.err_generic') : $message);
            Response::redirect('/students/' . $studentId . '/track-change');
            return;
        }

        Flash::success(__('track_change.inclusion_saved'));
        Response::redirect('/students/' . $studentId . '/track-change');
    }
}
