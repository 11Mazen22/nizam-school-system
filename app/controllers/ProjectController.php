<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Response;
use App\Services\ProjectService;
use RuntimeException;

/**
 * Nizam -- projects and project-based learning.
 *
 * The controller validates the shape of the request and passes capabilities in;
 * the service owns the lifecycle rules. Downloads of evidence go through a
 * permission-checked route and are streamed with an explicit content type,
 * never served from a public path.
 */
final class ProjectController extends Controller
{
    private ProjectService $projects;

    public function __construct(?ProjectService $projects = null)
    {
        $this->projects = $projects ?? new ProjectService();
    }

    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $status = (string) ($request->query('status') ?? '');
        if (!in_array($status, ProjectService::FILTER_STATUSES, true)) {
            $status = '';
        }
        $type = (string) ($request->query('type') ?? '');
        if (!in_array($type, ProjectService::TYPES, true)) {
            $type = '';
        }
        $classId = (int) ($request->query('class_id') ?? 0) ?: null;

        $data = $yearId === null
            ? ['projects' => [], 'counts' => array_fill_keys(ProjectService::STATUSES, 0)]
            : $this->projects->index($yearId, $status ?: null, $classId, $type ?: null);

        $this->view('projects/index', $data + [
            'hasActiveYear' => $yearId !== null,
            'classes' => $yearId === null ? [] : $this->projects->classesForYear($yearId),
            'statuses' => ProjectService::FILTER_STATUSES,
            'types' => ProjectService::TYPES,
            'activeStatus' => $status,
            'activeType' => $type,
            'activeClass' => $classId,
            'canManage' => hasPermission('projects.manage'),
            'attention' => $yearId === null ? [] : $this->projects->needingAttention($yearId),
        ]);
    }

    public function create(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('projects.err_year'));
            Response::redirect('/projects');
            return;
        }

        $this->view('projects/form', [
            'project' => null,
            'classes' => $this->projects->classesForYear($yearId),
            'subjects' => $this->projects->subjects(),
            'rubrics' => $this->projects->activeRubrics($yearId),
            'teachers' => $this->projects->teachers(),
            'types' => ProjectService::TYPES,
            'statuses' => ProjectService::FILTER_STATUSES,
            'objectiveRows' => array_fill(0, 3, ['objective_en' => '', 'objective_ar' => '']),
            'milestoneRows' => array_fill(0, 3, ['title_en' => '', 'title_ar' => '', 'due_on' => '']),
        ]);
    }

    public function store(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('projects.err_year'));
            Response::redirect('/projects');
            return;
        }

        try {
            $id = $this->projects->create($yearId, $this->formInput($request), $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/projects/create');
            return;
        }

        Flash::success(__('projects.created'));
        Response::redirect('/projects/' . $id);
    }

    public function show(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/projects');
            return;
        }

        try {
            $sheet = $this->projects->sheet($id, hasPermission('projects.manage'), hasPermission('projects.evaluate'));
        } catch (RuntimeException) {
            Flash::error(__('projects.err_not_found'));
            Response::redirect('/projects');
            return;
        }

        $this->view('projects/show', $sheet + [
            'roster' => $sheet['project']['class_id'] === null
                ? []
                : $this->projects->roster((int) $sheet['project']['class_id'], (int) $sheet['project']['academic_year_id']),
        ]);
    }

    public function edit(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/projects');
            return;
        }
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('projects.err_year'));
            Response::redirect('/projects');
            return;
        }
        try {
            $sheet = $this->projects->sheet($id, true, false);
        } catch (RuntimeException) {
            Flash::error(__('projects.err_not_found'));
            Response::redirect('/projects');
            return;
        }

        $this->view('projects/form', [
            'project' => $sheet['project'],
            'classes' => $this->projects->classesForYear($yearId),
            'subjects' => $this->projects->subjects(),
            'rubrics' => $this->projects->activeRubrics($yearId),
            'teachers' => $this->projects->teachers(),
            'types' => ProjectService::TYPES,
            'statuses' => ProjectService::FILTER_STATUSES,
            'objectiveRows' => array_fill(0, 3, ['objective_en' => '', 'objective_ar' => '']),
            'milestoneRows' => [],
        ]);
    }

    public function update(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/projects');
            return;
        }

        try {
            $this->projects->update($id, $this->formInput($request), $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/projects/' . $id . '/edit');
            return;
        }

        Flash::success(__('projects.updated'));
        Response::redirect('/projects/' . $id);
    }

    public function activate(Request $request): void
    {
        $this->transition($request, 'activate', 'projects.activated', '/projects/');
    }

    public function submit(Request $request): void
    {
        $this->transition($request, 'submit', 'projects.submitted', '/projects/');
    }

    public function complete(Request $request): void
    {
        $this->transition($request, 'complete', 'projects.completed', '/projects/');
    }

    public function archive(Request $request): void
    {
        $this->transition($request, 'archive', 'projects.archived', '/projects');
    }

    public function addMember(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/projects');
            return;
        }
        $studentId = (int) $request->post('student_id');
        try {
            $this->projects->addMember(
                $id,
                $studentId,
                (int) $request->post('team_id') ?: null,
                $request->post('role'),
                $request->post('contribution'),
                $this->actorId()
            );
        } catch (RuntimeException $e) {
            $this->fail($e, '/projects/' . $id);
            return;
        }
        Flash::success(__('projects.member_added'));
        Response::redirect('/projects/' . $id . '#members');
    }

    public function updateMember(Request $request): void
    {
        $id = $request->paramInt('id');
        $studentId = (int) $request->post('student_id');
        if ($id === null || $studentId <= 0) {
            Response::redirect('/projects');
            return;
        }
        try {
            $this->projects->updateMember(
                $id,
                $studentId,
                (int) $request->post('team_id') ?: null,
                $request->post('role'),
                $request->post('contribution'),
                $this->actorId()
            );
        } catch (RuntimeException $e) {
            $this->fail($e, '/projects/' . $id . '#members');
            return;
        }
        Flash::success(__('projects.member_updated'));
        Response::redirect('/projects/' . $id . '#members');
    }

    public function removeMember(Request $request): void
    {
        $id = $request->paramInt('id');
        $studentId = (int) $request->post('student_id');
        if ($id === null || $studentId <= 0) {
            Response::redirect('/projects');
            return;
        }
        try {
            $this->projects->removeMember($id, $studentId, $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/projects/' . $id . '#members');
            return;
        }
        Flash::success(__('projects.member_removed'));
        Response::redirect('/projects/' . $id . '#members');
    }

    public function addTeam(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/projects');
            return;
        }
        try {
            $this->projects->createTeam($id, (string) $request->post('team_name', ''), $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/projects/' . $id . '#members');
            return;
        }
        Flash::success(__('projects.team_created'));
        Response::redirect('/projects/' . $id . '#members');
    }

    public function addMilestone(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/projects');
            return;
        }
        try {
            $this->projects->addMilestone($id, (string) $request->post('title_en', ''), (string) $request->post('title_ar', ''), $request->post('due_on'), $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/projects/' . $id . '#milestones');
            return;
        }
        Flash::success(__('projects.milestone_added'));
        Response::redirect('/projects/' . $id . '#milestones');
    }

    public function milestone(Request $request): void
    {
        $id = $request->paramInt('id');
        $milestoneId = (int) $request->post('milestone_id');
        if ($id === null || $milestoneId <= 0) {
            Response::redirect('/projects');
            return;
        }
        try {
            $this->projects->setMilestoneDone($id, $milestoneId, (string) $request->post('done', '') === '1', $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/projects/' . $id . '#milestones');
            return;
        }
        Flash::success(__('projects.milestone_updated'));
        Response::redirect('/projects/' . $id . '#milestones');
    }

    public function addProgress(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/projects');
            return;
        }
        $pctRaw = $request->post('progress_pct');
        try {
            $this->projects->addProgress(
                $id,
                (string) $request->post('note', ''),
                $pctRaw === null || $pctRaw === '' ? null : (int) $pctRaw,
                $request->post('recorded_on'),
                $this->actorId()
            );
        } catch (RuntimeException $e) {
            $this->fail($e, '/projects/' . $id . '#progress');
            return;
        }
        Flash::success(__('projects.progress_added'));
        Response::redirect('/projects/' . $id . '#progress');
    }

    public function upload(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/projects');
            return;
        }
        $file = $request->file('file');
        if ($file === null) {
            Flash::error(__('projects.err_attachment'));
            Response::redirect('/projects/' . $id . '#evidence');
            return;
        }
        try {
            $stored = (new \App\Services\UploadService())->storeDocument($file, 'project_evidence');
            (new \App\Repositories\ProjectRepository())->addAttachment([
                'project' => $id,
                'original' => $stored['original_name'],
                'stored' => $stored['stored_name'],
                'mime' => $stored['mime_type'],
                'size' => $stored['size_bytes'],
                'checksum' => $stored['checksum_sha256'],
                'user' => $this->actorId(),
            ]);
            \App\Services\ActivityLogger::log('project.attachment', 'projects', $id, 'Project evidence uploaded', [
                'file' => $stored['original_name'], 'actor' => $this->actorId(),
            ]);
        } catch (RuntimeException $e) {
            Flash::error($this->attachmentMessage($e));
            Response::redirect('/projects/' . $id . '#evidence');
            return;
        }
        Flash::success(__('projects.attachment_uploaded'));
        Response::redirect('/projects/' . $id . '#evidence');
    }

    /** Stream one stored evidence file. Permission is checked before any byte is sent. */
    public function download(Request $request): void
    {
        $id = $request->paramInt('id');
        $attachmentId = $request->paramInt('attachmentId');
        if ($id === null || $attachmentId === null) {
            \App\ErrorHandler::renderNotFound();
            return;
        }
        $attachment = $this->projects->findAttachment($attachmentId);
        if ($attachment === null || (int) $attachment['project_id'] !== $id) {
            \App\ErrorHandler::renderNotFound();
            return;
        }
        $bytes = \App\Services\UploadService::retrieve((string) $attachment['stored_name']);
        if ($bytes === null) {
            \App\ErrorHandler::renderNotFound();
            return;
        }
        Response::downloadFile($bytes, (string) $attachment['original_name'], (string) $attachment['mime_type']);
    }

    public function evaluate(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/projects');
            return;
        }
        $studentRaw = $request->post('student_id');
        $scoreRaw = $request->post('score');
        $levels = [];
        foreach ($request->postNested('levels') as $criterionId => $levelId) {
            if ($levelId !== '') {
                $levels[$criterionId] = $levelId;
            }
        }

        try {
            $this->projects->evaluate(
                $id,
                $studentRaw === null || $studentRaw === '' ? null : (int) $studentRaw,
                $scoreRaw === null || $scoreRaw === '' ? null : (float) $scoreRaw,
                $request->post('feedback'),
                $levels,
                $this->actorId()
            );
        } catch (RuntimeException $e) {
            $this->fail($e, '/projects/' . $id . '#evaluation');
            return;
        }
        Flash::success(__('projects.evaluation_saved'));
        Response::redirect('/projects/' . $id . '#evaluation');
    }

    public function finaliseEvaluation(Request $request): void
    {
        $id = $request->paramInt('id');
        $evaluationId = $request->paramInt('evaluationId');
        if ($id === null || $evaluationId === null || $evaluationId <= 0) {
            Response::redirect('/projects');
            return;
        }
        try {
            $this->projects->finaliseEvaluation($id, $evaluationId, $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/projects/' . $id . '#evaluation');
            return;
        }
        Flash::success(__('projects.evaluation_finalised'));
        Response::redirect('/projects/' . $id . '#evaluation');
    }

    /** @return array<string,mixed> */
    private function formInput(Request $request): array
    {
        $objectives = [];
        $objEn = $request->postArray('objective_en');
        $objAr = $request->postArray('objective_ar');
        foreach ($objEn as $index => $value) {
            $objectives[] = ['objective_en' => $value, 'objective_ar' => $objAr[$index] ?? ''];
        }
        $milestones = [];
        $msEn = $request->postArray('milestone_en');
        $msAr = $request->postArray('milestone_ar');
        $msDue = $request->postArray('milestone_due');
        foreach ($msEn as $index => $value) {
            $milestones[] = [
                'title_en' => $value,
                'title_ar' => $msAr[$index] ?? '',
                'due_on' => $msDue[$index] ?? '',
            ];
        }

        return [
            'title_en' => $request->post('title_en'),
            'title_ar' => $request->post('title_ar'),
            'description_en' => $request->post('description_en'),
            'description_ar' => $request->post('description_ar'),
            'project_type' => $request->post('project_type', 'group'),
            'class_id' => $request->post('class_id'),
            'grade_id' => $request->post('grade_id'),
            'subject_id' => $request->post('subject_id'),
            'rubric_id' => $request->post('rubric_id'),
            'supervisor_teacher_id' => $request->post('supervisor_teacher_id'),
            'supervisor_user_id' => $request->post('supervisor_user_id'),
            'starts_on' => $request->post('starts_on'),
            'due_on' => $request->post('due_on'),
            'objectives' => $objectives,
            'milestones' => $milestones,
        ];
    }

    private function transition(Request $request, string $method, string $successKey, string $back): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/projects');
            return;
        }
        try {
            $this->projects->{$method}($id, $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, $back === '/projects' ? '/projects' : $back . $id);
            return;
        }
        Flash::success(__($successKey));
        Response::redirect($back === '/projects' ? '/projects' : '/projects/' . $id);
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'projects.err_' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('projects.err_generic') : $message);
        Response::redirect($back);
    }

    private function attachmentMessage(RuntimeException $e): string
    {
        $key = 'projects.err_' . match ($e->getMessage()) {
            'no_file' => 'no_file',
            'upload_error' => 'upload_error',
            'too_large' => 'too_large',
            'invalid_type' => 'invalid_type',
            default => 'attachment',
        };
        $message = __($key);

        return $message === $key ? __('projects.err_attachment') : $message;
    }
}
