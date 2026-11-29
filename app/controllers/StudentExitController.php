<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Repositories\StudentExitRepository;
use App\Repositories\StudentRepository;
use App\Request;
use App\Response;
use App\Services\StudentExitService;
use RuntimeException;

/**
 * REQ-6.2 -- the exit end of the learner lifecycle and the alumni register.
 */
final class StudentExitController extends Controller
{
    public function __construct(
        private readonly StudentExitService $exits = new StudentExitService(),
        private readonly StudentRepository $students = new StudentRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId() ?? 0;
        $type = (string) ($request->query('type') ?? '');

        $this->view('students/exits', [
            'exits' => $this->exits->register($type, (int) ($request->query('year') ?? 0)),
            'alumni' => $this->exits->alumni(),
            'types' => StudentExitRepository::TYPES,
            'type' => $type,
            'summary' => $this->exits->summary($yearId),
        ]);
    }

    public function alumni(Request $request): void
    {
        $this->view('students/alumni', [
            'alumni' => $this->exits->alumni((string) ($request->query('q') ?? '')),
            'term' => (string) ($request->query('q') ?? ''),
        ]);
    }

    public function record(Request $request): void
    {
        $studentId = (int) $request->paramInt('id');
        try {
            $this->exits->record(
                $studentId,
                (string) ($request->post('exit_type') ?? ''),
                (string) ($request->post('exit_date') ?? ''),
                $request->post('destination'),
                (string) ($request->post('reason') ?? ''),
                AcademicYearContext::activeYearId(),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
            Flash::success(__('students.exit_recorded'));
        } catch (RuntimeException $e) {
            $this->fail($e);
            return;
        }
        Response::redirect('/students/' . $studentId);
    }

    public function reverse(Request $request): void
    {
        $studentId = (int) $request->post('student_id');
        try {
            $this->exits->reverse(
                (int) $request->post('exit_id'),
                (string) ($request->post('reverse_reason') ?? ''),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
            Flash::success(__('students.exit_reversed'));
        } catch (RuntimeException $e) {
            $this->fail($e);
            return;
        }
        Response::redirect('/students/' . $studentId);
    }

    private function fail(RuntimeException $e): void
    {
        $key = 'students.exit_error.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('students.exit_error.generic') : $message);
        Response::redirect('/students');
    }
}
