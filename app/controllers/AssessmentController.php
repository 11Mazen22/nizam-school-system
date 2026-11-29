<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Database;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Response;
use App\Services\AcademicRulesService;
use App\Services\WeeklyAssessmentService;
use RuntimeException;

/**
 * Nizam -- weekly assessments.
 *
 * Two distinct things live under one module because they answer two halves of
 * the same question:
 *
 *  - the official A1-A9 distribution (what is assessed on which weekday),
 *    imported verbatim from the 2026/2027 school package and read-only;
 *  - the assessments the school actually recorded, with every student's
 *    outcome. That is the layer the rules engine, interventions and reports
 *    consume.
 *
 * Every write here is permission-gated on the route, validated in the
 * service, and audited by the service after the change commits.
 */
final class AssessmentController extends Controller
{
    private WeeklyAssessmentService $weekly;

    public function __construct(?WeeklyAssessmentService $weekly = null)
    {
        $this->weekly = $weekly ?? new WeeklyAssessmentService();
    }

    /** Official weekly assessment distribution (read-only source). */
    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();

        $byClass = [];
        if ($yearId !== null) {
            $stmt = Database::connection()->prepare(
                'SELECT a.class_id, a.day_of_week, a.sequence, a.subjects_raw, a.no_assessment,
                        a.source_document, c.name AS class_name, c.pathway_ar,
                        g.name_ar AS grade_name_ar, g.sort_order
                 FROM assessment_schedules a
                 JOIN classes c ON c.id = a.class_id
                 JOIN grades g ON g.id = c.grade_id
                 WHERE a.academic_year_id = :year
                 ORDER BY g.sort_order ASC, c.name ASC, a.sequence ASC'
            );
            $stmt->execute(['year' => $yearId]);
            foreach ($stmt->fetchAll() as $row) {
                $byClass[(string) $row['class_name']][] = $row;
            }
        }

        $yearWork = null;
        if ($yearId !== null) {
            $label = (string) (AcademicYearContext::label() ?? '');
            $yearWork = [
                'year' => $label,
                'grade11' => AcademicRulesService::yearWorkRules('BACCALAUREATE', 2, $label),
                'grade12' => AcademicRulesService::yearWorkRules('BACCALAUREATE', 3, $label),
                'tracks11' => AcademicRulesService::tracksForGrade(2, $label),
                'tracks12' => AcademicRulesService::tracksForGrade(3, $label),
            ];
        }

        $this->view('assessments/index', [
            'byClass' => $byClass,
            'hasActiveYear' => $yearId !== null,
            'yearWork' => $yearWork,
        ]);
    }

    /** Recorded assessments for the active year. */
    public function weekly(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $classId = (int) ($request->query('class_id') ?? 0);
        $subjectId = (int) ($request->query('subject_id') ?? 0);

        $records = $yearId === null
            ? []
            : $this->weekly->listForYear($yearId, $classId > 0 ? $classId : null, $subjectId > 0 ? $subjectId : null);

        $this->view('assessments/weekly', [
            'records'       => $records,
            'hasActiveYear' => $yearId !== null,
            'classes'       => $yearId === null ? [] : $this->weekly->classesForYear($yearId),
            'subjects'      => $this->weekly->subjects(),
            'activeClass'   => $classId,
            'activeSubject' => $subjectId,
        ]);
    }

    /** Create form. */
    public function createWeekly(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('assessments.err_no_year'));
            Response::redirect('/assessments/weekly');
            return;
        }

        $classes = $this->weekly->classesForYear($yearId);
        if ($classes === []) {
            Flash::error(__('assessments.err_no_classes'));
            Response::redirect('/assessments/weekly');
            return;
        }

        $this->view('assessments/weekly-create', [
            'classes'  => $classes,
            'subjects' => $this->weekly->subjects(),
            'lessons'  => (new \App\Repositories\CurriculumRepository())->lessonOptionsForYear($yearId),
            'today'    => date('Y-m-d'),
        ]);
    }

    /** Persist one assessment and open its score sheet. */
    public function storeWeekly(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('assessments.err_no_year'));
            Response::redirect('/assessments/weekly');
            return;
        }

        try {
            $id = $this->weekly->create($yearId, [
                'class_id'          => $request->post('class_id'),
                'subject_id'        => $request->post('subject_id'),
                'assessment_type'   => $request->post('assessment_type', 'weekly'),
                'assessment_date'   => $request->post('assessment_date'),
                'max_score'         => $request->post('max_score', '20'),
                'title'             => $request->post('title'),
                'learning_outcomes' => $request->post('learning_outcomes'),
                'notes'             => $request->post('notes'),
                'curriculum_lesson_id' => $request->post('curriculum_lesson_id'),
            ], isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
        } catch (RuntimeException $e) {
            $this->fail($e, '/assessments/weekly/create');
            return;
        }

        Flash::success(__('assessments.record_created'));
        Response::redirect('/assessments/weekly/' . $id);
    }

    /** The score sheet for one assessment. */
    public function sheet(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/assessments/weekly');
            return;
        }

        try {
            $sheet = $this->weekly->sheet($id);
        } catch (RuntimeException) {
            Flash::error(__('assessments.err_not_found'));
            Response::redirect('/assessments/weekly');
            return;
        }

        $this->view('assessments/weekly-sheet', $sheet + ['canManage' => hasPermission('exams.manage')]);
    }

    /** Correction form for the assessment's own metadata (not the results). */
    public function editWeekly(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/assessments/weekly');
            return;
        }

        try {
            $sheet = $this->weekly->sheet($id);
        } catch (RuntimeException) {
            Flash::error(__('assessments.err_not_found'));
            Response::redirect('/assessments/weekly');
            return;
        }

        $sheet['lessons'] = AcademicYearContext::activeYearId() === null
            ? []
            : (new \App\Repositories\CurriculumRepository())->lessonOptionsForYear((int) AcademicYearContext::activeYearId());

        $this->view('assessments/weekly-edit', $sheet);
    }

    /** Apply a correction. */
    public function updateWeekly(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/assessments/weekly');
            return;
        }

        try {
            $this->weekly->update($id, [
                'max_score'         => $request->post('max_score'),
                'title'             => $request->post('title'),
                'learning_outcomes' => $request->post('learning_outcomes'),
                'notes'             => $request->post('notes'),
                'curriculum_lesson_id' => $request->post('curriculum_lesson_id'),
            ]);
        } catch (RuntimeException $e) {
            $this->fail($e, '/assessments/weekly/' . $id . '/edit');
            return;
        }

        Flash::success(__('assessments.record_updated'));
        Response::redirect('/assessments/weekly/' . $id);
    }

    /**
     * Cancel a scheduled assessment without deleting it.
     *
     * Cancellation is not deletion: the row, its recorded outcomes and its
     * audit entry stay, and the completion condition stops counting it.
     */
    public function cancelWeekly(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/assessments/weekly');
            return;
        }

        try {
            $this->weekly->cancel(
                $id,
                (string) ($request->post('reason') ?? ''),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
        } catch (RuntimeException $e) {
            $this->fail($e, '/assessments/weekly/' . $id);
            return;
        }

        Flash::success(__('assessments.cancelled_notice'));
        Response::redirect('/assessments/weekly/' . $id);
    }

    /** Save the whole sheet. */
    public function saveWeeklyScores(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/assessments/weekly');
            return;
        }

        $statuses = $request->postMap('status');
        if ($statuses === []) {
            Flash::error(__('assessments.err_nothing'));
            Response::redirect('/assessments/weekly/' . $id);
            return;
        }

        try {
            $this->weekly->saveScores($id, $statuses, $request->postMap('score'), $request->postMap('feedback'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/assessments/weekly/' . $id);
            return;
        }

        Flash::success(__('assessments.scores_saved'));
        Response::redirect('/assessments/weekly/' . $id);
    }

    /**
     * One place that turns a service error code into a translated message and
     * sends the user back. Without this, every write action would repeat the
     * same key-with-fallback dance and could drift.
     */
    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'assessments.err_' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('assessments.err_generic') : $message);
        Response::redirect($back);
    }
}
