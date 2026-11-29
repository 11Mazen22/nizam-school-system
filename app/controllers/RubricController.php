<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Response;
use App\Services\RubricService;
use RuntimeException;

/**
 * Nizam -- classroom-performance rubrics.
 *
 * A rubric is configured once (criteria + named levels), then used to record
 * observations of a class on a date. Observations are draft until finalised;
 * a final observation is history. Nothing here produces a subject mark.
 *
 * Authorization is decided here, not inside the service: the controller reads
 * the current user's permission and passes the resulting capability in.
 */
final class RubricController extends Controller
{
    private RubricService $rubrics;

    public function __construct(?RubricService $rubrics = null)
    {
        $this->rubrics = $rubrics ?? new RubricService();
    }

    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $classId = (int) ($request->query('class_id') ?? 0) ?: null;
        $rubricId = (int) ($request->query('rubric_id') ?? 0) ?: null;

        $data = $yearId === null
            ? ['templates' => [], 'observations' => []]
            : $this->rubrics->index($yearId, $classId, $rubricId);

        $this->view('rubrics/index', $data + [
            'hasActiveYear' => $yearId !== null,
            'classes' => $yearId === null ? [] : $this->rubrics->classesForYear($yearId),
            'subjects' => $yearId === null ? [] : $this->rubrics->subjects(),
            'templates' => $data['templates'],
            'observations' => $data['observations'],
            'activeClass' => $classId,
            'activeRubric' => $rubricId,
            'today' => date('Y-m-d'),
            'canManage' => hasPermission('rubrics.manage'),
            'levels' => RubricService::LEVELS,
            'maxCriteria' => RubricService::MAX_CRITERIA,
        ]);
    }

    public function create(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('rubrics.err_year'));
            Response::redirect('/rubrics');
            return;
        }

        $this->view('rubrics/form', [
            'subjects' => $this->rubrics->subjects(),
            'grades' => $this->rubrics->grades(),
            'levels' => RubricService::LEVELS,
            'maxCriteria' => RubricService::MAX_CRITERIA,
            'criteriaRows' => array_fill(0, RubricService::MAX_CRITERIA, ['name_en' => '', 'name_ar' => '']),
        ]);
    }

    public function store(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('rubrics.err_year'));
            Response::redirect('/rubrics');
            return;
        }

        $criteria = [];
        $namesEn = $request->postArray('criterion_en');
        $namesAr = $request->postArray('criterion_ar');
        foreach ($namesEn as $index => $nameEn) {
            $criteria[] = ['name_en' => $nameEn, 'name_ar' => $namesAr[$index] ?? ''];
        }

        try {
            $id = $this->rubrics->createTemplate($yearId, [
                'name_en' => $request->post('name_en'),
                'name_ar' => $request->post('name_ar'),
                'description_en' => $request->post('description_en'),
                'description_ar' => $request->post('description_ar'),
                'subject_id' => $request->post('subject_id'),
                'grade_id' => $request->post('grade_id'),
                'criteria' => $criteria,
            ], $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/rubrics/create');
            return;
        }

        Flash::success(__('rubrics.created'));
        Response::redirect('/rubrics#' . $id);
    }

    public function archive(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/rubrics');
            return;
        }

        try {
            $this->rubrics->archive($id, $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/rubrics');
            return;
        }

        Flash::success(__('rubrics.archived'));
        Response::redirect('/rubrics');
    }

    public function observe(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('rubrics.err_year'));
            Response::redirect('/rubrics');
            return;
        }

        $this->view('rubrics/observe', [
            'templates' => $this->rubrics->index($yearId)['templates'],
            'classes' => $this->rubrics->classesForYear($yearId),
            'subjects' => $this->rubrics->subjects(),
            'lessons' => (new \App\Repositories\CurriculumRepository())->lessonOptionsForYear($yearId),
            'teachers' => $this->rubrics->teachers(),
            'today' => date('Y-m-d'),
        ]);
    }

    public function storeObservation(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('rubrics.err_year'));
            Response::redirect('/rubrics');
            return;
        }

        try {
            $id = $this->rubrics->createObservation($yearId, [
                'rubric_id' => $request->post('rubric_id'),
                'class_id' => $request->post('class_id'),
                'subject_id' => $request->post('subject_id'),
                'curriculum_lesson_id' => $request->post('curriculum_lesson_id'),
                'teacher_id' => $request->post('teacher_id'),
                'observed_on' => $request->post('observed_on'),
                'notes' => $request->post('notes'),
            ], $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/rubrics/observe');
            return;
        }

        Flash::success(__('rubrics.observation_created'));
        Response::redirect('/rubrics/observations/' . $id);
    }

    public function show(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/rubrics');
            return;
        }

        try {
            $sheet = $this->rubrics->sheet($id, hasPermission('rubrics.manage'));
        } catch (RuntimeException) {
            Flash::error(__('rubrics.err_not_found'));
            Response::redirect('/rubrics');
            return;
        }

        $this->view('rubrics/observation', $sheet);
    }

    public function saveScores(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/rubrics');
            return;
        }

        $levels = [];
        foreach ($request->postNested('levels') as $studentId => $criteria) {
            $levels[$studentId] = [];
            foreach ($criteria as $criterionId => $levelId) {
                if ($levelId !== '') {
                    $levels[$studentId][$criterionId] = $levelId;
                }
            }
        }

        try {
            $saved = $this->rubrics->saveScores($id, $levels, $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/rubrics/observations/' . $id);
            return;
        }

        Flash::success(__('rubrics.scores_saved', ['count' => (string) $saved]));
        Response::redirect('/rubrics/observations/' . $id);
    }

    public function finalise(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/rubrics');
            return;
        }

        try {
            $this->rubrics->finalise($id, $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/rubrics/observations/' . $id);
            return;
        }

        Flash::success(__('rubrics.finalised'));
        Response::redirect('/rubrics/observations/' . $id);
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'rubrics.err_' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('rubrics.err_generic') : $message);
        Response::redirect($back);
    }
}
