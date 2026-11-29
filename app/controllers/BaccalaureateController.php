<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Repositories\StudentRepository;
use App\Request;
use App\Services\BaccalaureateReadinessService;
use RuntimeException;

/**
 * Nizam -- Baccalaureate readiness.
 *
 * Read-only by design. The screen exists to make one decision explainable:
 * whether a student has completed the year work the policy requires. Every
 * number on it comes from an assessment, homework or project record that a
 * teacher already entered; nothing is computed twice and nothing is guessed.
 */
final class BaccalaureateController extends Controller
{
    public function __construct(
        private readonly BaccalaureateReadinessService $readiness = new BaccalaureateReadinessService(),
        private readonly StudentRepository $students = new StudentRepository(),
    ) {
    }

    /** GET /baccalaureate?class_id=N&q=... */
    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $classId = (int) ($request->query('class_id') ?? 0);
        $search = trim((string) ($request->query('q') ?? ''));

        $data = $yearId === null
            ? ['classes' => [], 'rows' => [], 'summary' => [], 'policies' => [], 'required_percent' => null]
            : $this->readiness->readiness($yearId, $classId > 0 ? $classId : null, $search);

        $this->view('baccalaureate/index', [
            'hasActiveYear' => $yearId !== null,
            'classes' => $data['classes'],
            'rows' => $data['rows'],
            'summary' => $data['summary'],
            'policies' => $data['policies'],
            'requiredPercent' => $data['required_percent'],
            'activeClass' => $classId,
            'q' => $search,
        ]);
    }

    /** GET /baccalaureate/{id} */
    public function show(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $studentId = $request->paramInt('id');
        $student = $studentId === null ? null : $this->students->find($studentId);

        if ($yearId === null || $student === null) {
            $this->redirect('/baccalaureate');
            return;
        }

        try {
            $detail = $this->readiness->student($studentId, $yearId);
        } catch (RuntimeException) {
            // A student with no enrollment this year has no Baccalaureate
            // record to explain; the roster is the honest destination.
            Flash::set('danger', __('baccalaureate.not_enrolled'));
            $this->redirect('/baccalaureate');
            return;
        }

        $this->view('baccalaureate/show', [
            'student' => $student,
            'detail' => $detail,
        ]);
    }
}
