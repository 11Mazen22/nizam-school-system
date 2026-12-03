<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Repositories\GuardianRepository;
use App\Repositories\StudentRepository;
use App\Repositories\TeacherRepository;
use App\Request;
use App\Response;
use App\Services\HomeworkService;
use App\Services\PortalService;
use App\Services\TeacherInsightService;
use App\Services\TimetableService;
use App\Services\UploadService;
use RuntimeException;

/**
 * The portal controller resolves *who* is looking and *which* record they are
 * allowed to see. It holds no academic query of its own: every section comes
 * from PortalService, which composes the module that owns the fact.
 *
 * Authorisation is explicit here because this is the only place a portal
 * identity is chosen:
 *  - a portal user gets the record linked to their account;
 *  - an administrator (`users.manage`) may switch identity for support, and
 *    every switch still goes through the same permission gate on the route;
 *  - a guardian may only choose among the children the relationship table
 *    returns for that guardian, never an id from the query string.
 */
final class PortalController extends Controller
{
    public function __construct(
        private readonly PortalService $portals = new PortalService(),
    ) {
    }

    /** GET /portal â€” one hub for every workspace this account may open. */
    public function hub(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $year = $yearId !== null
            ? (new \App\Repositories\AcademicYearRepository())->find($yearId)
            : null;

        $this->view('portal/hub', [
            'yearLabel' => $year['label'] ?? null,
            'yearId' => $yearId,
        ]);
    }

    /** GET /portal/teacher â€” teacher workspace. */
    public function teacher(Request $request): void
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $activeYearId = AcademicYearContext::activeYearId();
        $teacherRepo = new TeacherRepository();
        $canSwitchIdentity = hasPermission('users.manage');
        $teachers = $canSwitchIdentity ? $teacherRepo->all() : [];
        if ($canSwitchIdentity) {
            $requested = (int) ($request->query('teacher_id') ?? 0);
            $teacher = $requested > 0 ? $teacherRepo->find($requested) : ($teachers[0] ?? null);
            if ($teacher !== null && (string) $teacher['status'] !== 'active') {
                $teacher = null;
            }
        } else {
            $teacher = $teacherRepo->findForUser($userId);
        }

        $workspace = ($teacher !== null && $activeYearId !== null)
            ? $this->portals->teacherWorkspace((int) $teacher['id'], $activeYearId)
            : null;
        // Educational attention is computed beside the workspace, not inside
        // it: the workspace is the day's operational view and keeps its own
        // query budget, while the insight pass reads the assessment history.
        $insights = ($teacher !== null && $activeYearId !== null)
            ? (new TeacherInsightService())->forTeacher((int) $teacher['id'], $activeYearId)
            : null;

        $this->view('portal/teacher', [
            'teacher' => $teacher,
            'workspace' => $workspace,
            'insights' => $insights,
            'teachers' => $teachers,
            'canSwitchIdentity' => $canSwitchIdentity,
            'dayLabels' => (new TimetableService())->getDayLabels(),
        ]);
    }

    /** GET /portal/family â€” multi-child guardian portal. */
    public function family(Request $request): void
    {
        $guardianRepo = new GuardianRepository();
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $canSwitchIdentity = hasPermission('users.manage');
        $guardians = $canSwitchIdentity ? $guardianRepo->all() : $guardianRepo->forUser($userId);
        $allowedGuardianIds = array_map(static fn (array $row): int => (int) $row['id'], $guardians);
        $selectedGuardianId = (int) ($request->query('guardian_id') ?? 0);
        if (!in_array($selectedGuardianId, $allowedGuardianIds, true)) {
            $selectedGuardianId = $allowedGuardianIds[0] ?? 0;
        }

        $guardian = $selectedGuardianId > 0 ? $guardianRepo->find($selectedGuardianId) : null;
        // Portal access is the verified relationship set, never the draft list.
        $children = $selectedGuardianId > 0 ? $guardianRepo->getStudentsForGuardian($selectedGuardianId, true) : [];

        // The allowed set is the relationship table's answer. A student id in
        // the query string that is not in it is ignored, never fetched.
        $allowedStudentIds = array_map(static fn (array $row): int => (int) $row['id'], $children);
        $selectedStudentId = (int) ($request->query('student_id') ?? 0);
        if (!in_array($selectedStudentId, $allowedStudentIds, true)) {
            $selectedStudentId = $allowedStudentIds[0] ?? 0;
        }

        $activeYearId = AcademicYearContext::activeYearId();
        $guardianUserId = $guardian !== null && isset($guardian['user_id'])
            ? (int) $guardian['user_id']
            : null;

        $profiles = [];
        if ($activeYearId !== null) {
            foreach ($allowedStudentIds as $childId) {
                $profiles[$childId] = $this->portals->childProfile($childId, $activeYearId, $guardianUserId);
            }
        }

        $student = null;
        if ($selectedStudentId > 0) {
            $student = [];
            foreach ($children as $child) {
                if ((int) $child['id'] === $selectedStudentId) {
                    $student = $child;
                    break;
                }
            }
            $student = $student === [] ? null : $student;
        }

        // REQ-P.9: the guardian sees the same computed academic explanation
        // the learner sees, with staff notes withheld, and only when the
        // school's policy setting allows it. The setting is off by default:
        // the school decides whether families see the calculation (D-016
        // sibling decision, recorded in docs/decisions-and-blockers.md).
        $familyReadiness = null;
        if ($student !== null && $activeYearId !== null
            && (bool) \App\Services\SettingsService::get('academic.guardian_readiness_visible', false)) {
            try {
                $familyReadiness = $this->portals->studentAcademicLife((int) $student['id'], $activeYearId);
            } catch (\Throwable) {
                $familyReadiness = null;
            }
        }

        $this->view('portal/family', [
            'guardians' => $guardians,
            'guardian' => $guardian,
            'children' => $children,
            'student' => $student,
            'profiles' => $profiles,
            'profile' => $profiles[$selectedStudentId] ?? null,
            'familyReadiness' => $familyReadiness,
            'canSwitchIdentity' => $canSwitchIdentity,
            'dayLabels' => (new TimetableService())->getDayLabels(),
        ]);
    }

    /** GET /portal/student â€” the learner's own workspace. */
    public function student(Request $request): void
    {
        $studentRepo = new StudentRepository();
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $canSwitchIdentity = hasPermission('users.manage');
        $students = $canSwitchIdentity ? $studentRepo->all() : [];
        if ($canSwitchIdentity) {
            $allowedIds = array_map(static fn (array $row): int => (int) $row['id'], $students);
            $selectedStudentId = (int) ($request->query('student_id') ?? 0);
            if (!in_array($selectedStudentId, $allowedIds, true)) {
                $selectedStudentId = $allowedIds[0] ?? 0;
            }
            $student = $selectedStudentId > 0 ? $studentRepo->find($selectedStudentId) : null;
        } else {
            $student = $studentRepo->findForUser($userId);
        }

        $activeYearId = AcademicYearContext::activeYearId();
        $workspace = ($student !== null && $activeYearId !== null)
            ? $this->portals->studentWorkspace((int) $student['id'], $activeYearId)
            : null;

        // Framework, subjects, attempts and eligibility from the readiness
        // engine. Null when the learner has no enrollment this year.
        $academicLife = ($student !== null && $activeYearId !== null)
            ? $this->portals->studentAcademicLife((int) $student['id'], $activeYearId)
            : null;

        $this->view('portal/student', [
            'students' => $students,
            'student' => $student,
            'workspace' => $workspace,
            'academicLife' => $academicLife,
            'canSwitchIdentity' => $canSwitchIdentity,
            'dayLabels' => (new TimetableService())->getDayLabels(),
        ]);
    }

    /**
     * GET /portal/teacher/student/{id} -- one learner's educational picture,
     * with the evidence behind their attention status.
     *
     * The teacher identity is resolved exactly like /portal/teacher (the
     * account's own link, or an administrator's explicit switch). The service
     * then proves the learner is in one of that teacher's classes; a student id
     * from the URL is never trusted on its own.
     */
    public function teacherStudent(Request $request): void
    {
        $teacher = $this->currentTeacher($request);
        $studentId = $request->paramInt('id');
        $yearId = AcademicYearContext::activeYearId();
        if ($teacher === null || $studentId === null || $yearId === null) {
            Response::redirect('/portal/teacher');

            return;
        }

        $insights = new TeacherInsightService();
        $insight = $insights->studentInsight((int) $teacher['id'], $studentId, $yearId);
        if ($insight === null) {
            \App\ErrorHandler::renderNotFound();

            return;
        }

        $this->view('portal/teacher-student', [
            'teacher' => $teacher,
            'insight' => $insight,
            'observations' => $insights->observationsFor($studentId, $yearId),
            'thresholds' => $insights->thresholds(),
        ]);
    }

    /** POST /portal/teacher/student/{id}/observations */
    public function storeObservation(Request $request): void
    {
        $teacher = $this->currentTeacher($request);
        $studentId = $request->paramInt('id');
        $yearId = AcademicYearContext::activeYearId();
        if ($teacher === null || $studentId === null || $yearId === null) {
            Response::redirect('/portal/teacher');

            return;
        }

        try {
            (new TeacherInsightService())->recordObservation(
                (int) $teacher['id'],
                $studentId,
                $yearId,
                [
                    'category' => (string) $request->post('category', 'academic'),
                    'observation' => (string) $request->post('observation', ''),
                    'action_taken' => (string) $request->post('action_taken', ''),
                    'follow_up_on' => (string) $request->post('follow_up_on', ''),
                ],
                (int) ($_SESSION['user_id'] ?? 0) ?: null
            );
            Flash::success(__('teacher.observation_saved'));
        } catch (RuntimeException $e) {
            Flash::error($e->getMessage() === 'not_authorised'
                ? __('teacher.not_authorised')
                : __('teacher.observation_invalid'));
        }

        $back = '/portal/teacher/student/' . $studentId
            . (hasPermission('users.manage') ? '?teacher_id=' . (int) $teacher['id'] : '');
        Response::redirect($back);
    }

    /** POST /portal/teacher/observations/{id}/follow-up */
    public function followUpObservation(Request $request): void
    {
        $teacher = $this->currentTeacher($request);
        $observationId = $request->paramInt('id');
        if ($teacher === null || $observationId === null) {
            Response::redirect('/portal/teacher');

            return;
        }

        try {
            (new TeacherInsightService())->updateFollowUp(
                $observationId,
                (int) $teacher['id'],
                (string) $request->post('outcome', ''),
                (string) $request->post('status', 'monitoring'),
                (string) $request->post('follow_up_on', '')
            );
            Flash::success(__('teacher.follow_up_saved'));
        } catch (RuntimeException $e) {
            Flash::error($e->getMessage() === 'not_authorised'
                ? __('teacher.not_authorised')
                : __('teacher.observation_invalid'));
        }

        Response::redirect('/portal/teacher' . (hasPermission('users.manage') ? '?teacher_id=' . (int) $teacher['id'] : ''));
    }

    /**
     * The signed-in teacher, or the administrator's explicitly selected one.
     * Never "the first teacher" for an ordinary account.
     *
     * @return array<string,mixed>|null
     */
    private function currentTeacher(Request $request): ?array
    {
        $repo = new TeacherRepository();
        if (hasPermission('users.manage')) {
            $requested = (int) ($request->query('teacher_id') ?? 0);
            $teacher = $requested > 0
                ? $repo->find($requested)
                : ($repo->all()[0] ?? null);

            return $teacher !== null && (string) $teacher['status'] === 'active' ? $teacher : null;
        }

        return $repo->findForUser((int) ($_SESSION['user_id'] ?? 0));
    }

    /**
     * POST /portal/homework/{id}/submit -- a learner hands in their own work.
     *
     * The signed-in account resolves to its own student record; the class
     * roster check and the "teacher already decided" rules live in
     * HomeworkService, so a forged assignment id cannot submit for someone
     * else. Any stored file is removed again if the database write fails.
     */
    public function submitHomework(Request $request): void
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $student = (new StudentRepository())->findForUser($userId);
        $id = $request->paramInt('id');
        if ($student === null || $id === null) {
            Response::redirect('/portal/student');
            return;
        }

        $stored = null;
        $uploads = new UploadService();
        try {
            $file = $request->file('file');
            // A file input that was left empty still arrives as an array with
            // UPLOAD_ERR_NO_FILE; only a chosen file is stored, so a note-only
            // hand-in is not refused as a broken upload.
            if ($file !== null && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $stored = $uploads->storeDocument($file, 'homework_student');
            }
            $result = (new HomeworkService())->submitByStudent(
                $id,
                (int) $student['id'],
                $stored,
                $request->post('note'),
                $userId > 0 ? $userId : null
            );
            Flash::success(__($result['late'] ? 'portal.hw_submitted_late' : 'portal.hw_submitted'));
        } catch (RuntimeException $e) {
            if ($stored !== null) {
                $uploads->delete((string) ($stored['stored_name'] ?? ''));
            }
            Flash::error(__($this->submissionMessage($e->getMessage())));
        }

        Response::redirect('/portal/student#homework');
    }

    private function submissionMessage(string $code): string
    {
        return match ($code) {
            HomeworkService::ERR_SUBMISSION_CLOSED => 'portal.hw_closed',
            HomeworkService::ERR_SUBMISSION_LOCKED => 'portal.hw_locked',
            HomeworkService::ERR_SUBMISSION_EMPTY => 'portal.hw_empty',
            HomeworkService::ERR_STUDENT => 'portal.hw_not_yours',
            HomeworkService::ERR_NOT_FOUND => 'portal.hw_not_found',
            'too_large' => 'portal.hw_too_large',
            'invalid_type' => 'portal.hw_invalid_type',
            default => 'portal.hw_error',
        };
    }
}
