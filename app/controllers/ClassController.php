<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Repositories\ClassRepository;
use App\Repositories\GradeRepository;
use App\Repositories\TeacherAssignmentRepository;
use App\Request;
use App\Services\ClassService;
use App\Services\WeeklyAssessmentService;
use RuntimeException;

final class ClassController extends Controller
{
    public function __construct(
        private readonly ClassRepository $classes = new ClassRepository(),
        private readonly GradeRepository $grades = new GradeRepository(),
        private readonly ClassService $service = new ClassService(),
    ) {
    }

    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $rows = $yearId === null ? [] : $this->classes->allForYear($yearId);
        foreach ($rows as &$row) {
            $row['enrolled'] = $this->classes->activeEnrollmentCount((int) $row['id']);
        }
        unset($row);
        $this->view('classes/index', [
            'classes' => $rows,
            'hasActiveYear' => $yearId !== null,
            'grades' => $yearId === null ? [] : $this->grades->all(true),
        ]);
    }

    /**
     * Class academic overview: who is enrolled, who teaches what, and how much
     * of the recorded assessment work is actually entered. Assessment figures
     * are computed by the assessment service, never in the template, and are
     * hidden unless the viewer holds the assessment permission.
     */
    public function overview(Request $request): void
    {
        $id = $request->paramInt('id');
        $class = $id === null ? null : $this->classes->find($id);
        if ($class === null) {
            $this->redirect('/classes');
            return;
        }

        $yearId = (int) $class['academic_year_id'];
        $assessments = hasPermission('exams.view')
            ? (new WeeklyAssessmentService())->forClass($id, $yearId)
            : null;

        $this->view('classes/show', [
            'class' => $class,
            'enrolled' => $this->classes->activeEnrollmentCount($id),
            'assignments' => (new TeacherAssignmentRepository())->forClass($id, $yearId),
            'assessments' => $assessments,
        ]);
    }

    public function store(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            $this->redirect('/classes');
            return;
        }

        [$gradeId, $name, $capacity, $error] = $this->fields($request);
        if ($error === null) {
            try {
                $this->service->create($gradeId, $yearId, $name, $capacity);
            } catch (RuntimeException $e) {
                $error = $e->getMessage() === 'year_closed' ? __('academic_years.year_closed') : __('classes.duplicate_name');
            }
        }

        if ($error !== null) {
            Flash::set('danger', $error);
        } else {
            Flash::set('success', __('classes.created'));
        }
        $this->redirect('/classes');
    }

    public function update(Request $request): void
    {
        $id = $request->paramInt('id');
        $class = $id === null ? null : $this->classes->find($id);
        if ($class === null) {
            $this->redirect('/classes');
            return;
        }

        [, $name, $capacity, $error] = $this->fields($request, requireGrade: false);

        // A class's grade/year are fixed at creation (student_enrollments' composite
        // FK is built against them) -- edit only ever touches name/capacity.
        if ($error === null) {
            try {
                $this->service->update($id, (int) $class['grade_id'], (int) $class['academic_year_id'], $name, $capacity);
            } catch (RuntimeException $e) {
                $error = $e->getMessage() === 'year_closed' ? __('academic_years.year_closed') : __('classes.duplicate_name');
            }
        }

        if ($error !== null) {
            Flash::set('danger', $error);
        } else {
            Flash::set('success', __('classes.updated'));
        }
        $this->redirect('/classes');
    }

    public function archive(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id !== null && $this->classes->find($id) !== null) {
            $this->service->setActive($id, false);
            Flash::set('success', __('classes.archived'));
        }
        $this->redirect('/classes');
    }

    public function restore(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id !== null && $this->classes->find($id) !== null) {
            $this->service->setActive($id, true);
            Flash::set('success', __('classes.restored'));
        }
        $this->redirect('/classes');
    }

    /** @return array{0:int,1:string,2:?int,3:?string} */
    private function fields(Request $request, bool $requireGrade = true): array
    {
        $gradeId = (int) ($request->post('grade_id', '') ?: 0);
        $name = $request->post('name', '') ?: '';
        $capacityRaw = $request->post('capacity', '') ?: '';
        $capacity = $capacityRaw !== '' ? (int) $capacityRaw : null;

        if (($requireGrade && $gradeId <= 0) || $name === '') {
            return [$gradeId, $name, $capacity, __('validation.required')];
        }
        if ($capacity !== null && $capacity <= 0) {
            return [$gradeId, $name, $capacity, __('classes.invalid_capacity')];
        }
        return [$gradeId, $name, $capacity, null];
    }
}
