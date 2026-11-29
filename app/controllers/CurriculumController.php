<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Repositories\GradeRepository;
use App\Repositories\SubjectRepository;
use App\Request;
use App\Services\CurriculumService;
use RuntimeException;

/**
 * Nizam -- curriculum management.
 *
 * Thin on purpose: the controller resolves the active year, sanitises the
 * shape of the request and hands it to CurriculumService. Every rule about
 * what a plan, an approval, a unit or a teaching record may be lives in the
 * service, so the same rules apply to a form post and to a call from a test.
 */
final class CurriculumController extends Controller
{
    public function __construct(
        private readonly CurriculumService $service = new CurriculumService(),
    ) {
    }

    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            $this->view('curriculum/index', [
                'hasActiveYear' => false,
                'rows' => [],
                'summary' => ['plans' => 0, 'approved' => 0, 'delayed' => 0, 'lessons' => 0, 'average_coverage' => 0],
                'week' => 0,
                'grades' => [],
                'subjects' => [],
                'filters' => ['grade_id' => null, 'subject_id' => null, 'status' => null],
                'statuses' => CurriculumService::STATUSES,
            ]);
            return;
        }

        $status = (string) ($request->query('status') ?? '');
        if (!in_array($status, CurriculumService::STATUSES, true)) {
            $status = '';
        }

        $filters = [
            'grade_id' => (int) ($request->query('grade_id') ?? 0) ?: null,
            'subject_id' => (int) ($request->query('subject_id') ?? 0) ?: null,
            'status' => $status === '' ? null : $status,
        ];

        $data = $this->service->overview($yearId, $filters);
        $data['grades'] = (new GradeRepository())->all(true);
        $data['subjects'] = (new SubjectRepository())->all(true);
        $data['filters'] = $filters;
        $data['statuses'] = CurriculumService::STATUSES;

        $this->view('curriculum/index', $data);
    }

    public function create(Request $request): void
    {
        if (AcademicYearContext::activeYearId() === null) {
            Flash::set('warning', __('curriculum.no_active_year'));
            $this->redirect('/curriculum');
            return;
        }

        $this->view('curriculum/create', [
            'grades' => (new GradeRepository())->all(true),
            'subjects' => (new SubjectRepository())->all(true),
            'terms' => [0 => __('curriculum.term.year'), 1 => __('curriculum.term.1'), 2 => __('curriculum.term.2'), 3 => __('curriculum.term.3')],
            'old' => [],
        ]);
    }

    public function store(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            $this->redirect('/curriculum');
            return;
        }

        $gradeId = (int) ($request->post('grade_id') ?? 0);
        $subjectId = (int) ($request->post('subject_id') ?? 0);
        $termNo = (int) ($request->post('term_no') ?? 0);
        $title = $request->post('title');
        $title = $title === null ? null : (string) $title;

        if ($gradeId <= 0 || $subjectId <= 0) {
            Flash::set('danger', __('curriculum.error_grade_subject'));
            $this->redirect('/curriculum/create');
            return;
        }

        try {
            $id = $this->service->createPlan(
                $yearId,
                $gradeId,
                $subjectId,
                $termNo,
                $title,
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
            );
            Flash::set('success', __('curriculum.flash_created'));
            $this->redirect('/curriculum/' . $id);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/curriculum/create');
        }
    }

    public function show(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->redirect('/curriculum');
            return;
        }

        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            $this->redirect('/curriculum');
            return;
        }

        try {
            $data = $this->service->detail((int) $id, $yearId);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/curriculum');
            return;
        }

        $data['coverageTypes'] = CurriculumService::COVERAGE_TYPES;
        $data['canApprove'] = hasPermission('curriculum.approve');
        $data['canManage'] = hasPermission('curriculum.manage');
        $this->view('curriculum/show', $data);
    }

    public function rename(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->redirect('/curriculum');
            return;
        }

        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            $this->redirect('/curriculum');
            return;
        }

        try {
            $title = $request->post('title');
            $this->service->renamePlan((int) $id, $yearId, $title === null ? null : (string) $title);
            Flash::set('success', __('curriculum.flash_renamed'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }

        $this->redirect('/curriculum/' . (int) $id);
    }

    public function addReview(Request $request): void
    {
        $id = $request->paramInt('id');
        $yearId = AcademicYearContext::activeYearId();
        if ($id === null || $yearId === null) {
            $this->redirect('/curriculum');
            return;
        }

        try {
            $this->service->addReview($id, $yearId, [
                'review_date' => $request->post('review_date'),
                'findings_en' => $request->post('findings_en'),
                'findings_ar' => $request->post('findings_ar'),
                'actions_en' => $request->post('actions_en'),
                'actions_ar' => $request->post('actions_ar'),
            ], isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
            Flash::success(__('curriculum.review_added'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/curriculum/' . $id);
            return;
        }

        $this->redirect('/curriculum/' . $id);
    }

    public function completeReview(Request $request): void
    {
        $id = $request->paramInt('id');
        $reviewId = $request->paramInt('reviewId');
        $yearId = AcademicYearContext::activeYearId();
        if ($id === null || $reviewId === null || $yearId === null) {
            $this->redirect('/curriculum');
            return;
        }

        try {
            $this->service->completeReview($id, $reviewId, $yearId, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
            Flash::success(__('curriculum.review_completed_flash'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }

        $this->redirect('/curriculum/' . $id);
    }

    public function approve(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->redirect('/curriculum');
            return;
        }

        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            $this->redirect('/curriculum');
            return;
        }

        try {
            $this->service->approve(
                (int) $id,
                $yearId,
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
            );
            Flash::set('success', __('curriculum.flash_approved'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }

        $this->redirect('/curriculum/' . (int) $id);
    }

    public function archive(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->redirect('/curriculum');
            return;
        }

        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            $this->redirect('/curriculum');
            return;
        }

        try {
            $this->service->archive((int) $id, $yearId);
            Flash::set('success', __('curriculum.flash_archived'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }

        $this->redirect('/curriculum/' . (int) $id);
    }

    public function storeUnit(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->redirect('/curriculum');
            return;
        }

        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            $this->redirect('/curriculum');
            return;
        }

        $start = $this->optionalInt($request->post('start_week'));
        $end = $this->optionalInt($request->post('end_week'));

        try {
            $this->service->addUnit(
                (int) $id,
                $yearId,
                (string) ($request->post('title_en') ?? ''),
                $this->optionalString($request->post('title_ar')),
                $this->optionalString($request->post('objectives')),
                $this->optionalString($request->post('competencies')),
                (int) ($request->post('planned_periods') ?? 0),
                $start,
                $end,
            );
            Flash::set('success', __('curriculum.flash_unit_added'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }

        $this->redirect('/curriculum/' . (int) $id . '#units');
    }

    public function storeLesson(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->redirect('/curriculum');
            return;
        }

        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            $this->redirect('/curriculum');
            return;
        }

        try {
            $this->service->addLesson(
                (int) $id,
                $yearId,
                (int) ($request->post('unit_id') ?? 0),
                (string) ($request->post('title') ?? ''),
                $this->optionalString($request->post('objectives')),
                $this->optionalString($request->post('resources')),
                (int) ($request->post('planned_periods') ?? 1),
            );
            Flash::set('success', __('curriculum.flash_lesson_added'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }

        $this->redirect('/curriculum/' . (int) $id . '#units');
    }

    public function recordTeaching(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->redirect('/curriculum');
            return;
        }

        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            $this->redirect('/curriculum');
            return;
        }

        $lessonId = (int) ($request->post('lesson_id') ?? 0);

        try {
            $this->service->recordTeaching(
                (int) $id,
                $yearId,
                $lessonId,
                (int) ($request->post('class_id') ?? 0),
                (string) ($request->post('taught_on') ?? ''),
                (int) ($request->post('periods') ?? 1),
                (string) ($request->post('coverage') ?? 'full'),
                $this->optionalString($request->post('notes')),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
            );
            Flash::set('success', __('curriculum.flash_recorded'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }

        $this->redirect('/curriculum/' . (int) $id . '#lesson-' . $lessonId);
    }

    private function message(RuntimeException $e): string
    {
        $key = match ($e->getMessage()) {
            'plan_not_found' => 'curriculum.error_plan_missing',
            'unit_not_found' => 'curriculum.error_unit_missing',
            'lesson_not_found' => 'curriculum.error_lesson_missing',
            'duplicate_plan' => 'curriculum.error_duplicate_plan',
            'duplicate_record' => 'curriculum.error_duplicate_record',
            'invalid_term', 'invalid_title' => 'curriculum.error_invalid_plan',
            'invalid_unit_title' => 'curriculum.error_invalid_unit',
            'invalid_lesson_title' => 'curriculum.error_invalid_lesson',
            'invalid_periods' => 'curriculum.error_invalid_periods',
            'invalid_week', 'invalid_week_range' => 'curriculum.error_invalid_week',
            'invalid_date', 'future_date' => 'curriculum.error_invalid_date',
            'class_not_in_grade' => 'curriculum.error_class',
            'plan_not_approved' => 'curriculum.error_not_approved',
            'empty_plan' => 'curriculum.error_empty_plan',
            'already_approved' => 'curriculum.error_already_approved',
            'not_approved' => 'curriculum.error_archive_only_approved',
            'archived_plan' => 'curriculum.error_archived',
            'review_findings' => 'curriculum.error_review_findings',
            'review_not_found' => 'curriculum.error_review_missing',
            'review_completed' => 'curriculum.error_review_completed',
            default => 'curriculum.error_generic',
        };

        return __($key);
    }

    private function optionalInt(mixed $value): ?int
    {
        $value = is_string($value) ? trim($value) : $value;
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        return (int) $value;
    }

    private function optionalString(mixed $value): ?string
    {
        $value = $value === null ? null : trim((string) $value);

        return $value === '' ? null : $value;
    }
}
