<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Database;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Response;
use App\Services\InterventionService;
use RuntimeException;

/**
 * Nizam -- academic support / intervention plans.
 *
 * Detection already exists (the dashboard's at-risk list). This is the screen
 * where a named person takes responsibility for a named student: concern,
 * target, follow-up dates, progress log, outcome. It writes only to its own
 * two tables -- the evidence stays in attendance, assessments and behaviour.
 */
final class InterventionController extends Controller
{
    private InterventionService $interventions;

    public function __construct(?InterventionService $interventions = null)
    {
        $this->interventions = $interventions ?? new InterventionService();
    }

    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $status = (string) ($request->query('status') ?? '');
        if (!in_array($status, InterventionService::FILTER_STATUSES, true)) {
            $status = '';
        }
        $reason = (string) ($request->query('reason') ?? '');
        if (!in_array($reason, InterventionService::REASONS, true)) {
            $reason = '';
        }
        $classId = (int) ($request->query('class_id') ?? 0) ?: null;

        if ($yearId !== null) {
            $this->interventions->syncOverdueNotifications();
        }

        $this->view('interventions/index', [
            'hasActiveYear' => $yearId !== null,
            'rows' => $yearId === null ? [] : $this->interventions->index($yearId, $status ?: null, $reason ?: null, $classId),
            'summary' => $yearId === null ? null : $this->interventions->summary($yearId),
            'classes' => $yearId === null ? [] : $this->classes($yearId),
            'reasons' => InterventionService::REASONS,
            'statuses' => InterventionService::FILTER_STATUSES,
            'activeStatus' => $status,
            'activeReason' => $reason,
            'activeClass' => $classId,
        ]);
    }

    public function create(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('interventions.err_no_year'));
            Response::redirect('/interventions');
            return;
        }

        $this->view('interventions/form', [
            'students' => $this->students($yearId),
            'subjects' => $this->subjects(),
            'owners' => $this->owners(),
            'reasons' => InterventionService::REASONS,
            'preselectStudent' => (int) ($request->query('student_id') ?? 0),
        ]);
    }

    public function store(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('interventions.err_no_year'));
            Response::redirect('/interventions');
            return;
        }

        try {
            $id = $this->interventions->create($yearId, [
                'student_id' => $request->post('student_id'),
                'subject_id' => $request->post('subject_id'),
                'reason' => $request->post('reason', 'performance'),
                'concern' => $request->post('concern'),
                'baseline' => $request->post('baseline'),
                'target' => $request->post('target'),
                'owner_user_id' => $request->post('owner_user_id'),
                'started_on' => $request->post('started_on'),
                'review_on' => $request->post('review_on'),
            ], $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/interventions/create');
            return;
        }

        Flash::success(__('interventions.created'));
        Response::redirect('/interventions/' . $id);
    }

    public function show(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/interventions');
            return;
        }

        // Idempotent: visiting the plan list, the plan or the inbox makes the
        // overdue warnings match reality without ever stacking duplicates.
        $this->interventions->syncOverdueNotifications();

        try {
            $sheet = $this->interventions->sheet($id, hasPermission('welfare.manage'));
        } catch (RuntimeException) {
            Flash::error(__('interventions.err_not_found'));
            Response::redirect('/interventions');
            return;
        }

        $this->view('interventions/show', $sheet + [
            'progressOptions' => InterventionService::PROGRESS,
        ]);
    }

    public function edit(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/interventions');
            return;
        }

        $plan = $this->interventions->find($id);
        if ($plan === null) {
            Flash::error(__('interventions.err_not_found'));
            Response::redirect('/interventions');
            return;
        }
        if (!$plan['is_open']) {
            Flash::error(__('interventions.err_state'));
            Response::redirect('/interventions/' . $id);
            return;
        }

        $this->view('interventions/edit', ['plan' => $plan]);
    }

    public function update(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/interventions');
            return;
        }

        try {
            $changed = $this->interventions->update($id, [
                'concern' => $request->post('concern'),
                'target' => $request->post('target'),
                'review_on' => $request->post('review_on'),
            ], $this->actorId());
        } catch (RuntimeException $e) {
            $this->handle($e, $id);
            return;
        }

        Flash::success($changed === [] ? __('interventions.edit_unchanged') : __('interventions.edit_saved'));
        Response::redirect('/interventions/' . $id);
    }

    public function addUpdate(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/interventions');
            return;
        }

        try {
            $this->interventions->addUpdate($id, [
                'note' => $request->post('note'),
                'progress' => $request->post('progress', 'on_track'),
                'recorded_on' => $request->post('recorded_on'),
            ], $this->actorId());
        } catch (RuntimeException $e) {
            $this->handle($e, $id);
            return;
        }

        Flash::success(__('interventions.update_saved'));
        Response::redirect('/interventions/' . $id);
    }

    public function close(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/interventions');
            return;
        }

        try {
            $this->interventions->close($id, [
                'outcome' => $request->post('outcome'),
                'result' => $request->post('result', 'closed'),
                'closed_on' => $request->post('closed_on'),
            ], $this->actorId());
        } catch (RuntimeException $e) {
            $this->handle($e, $id);
            return;
        }

        Flash::success(__('interventions.closed'));
        Response::redirect('/interventions/' . $id);
    }

    /** @return list<array<string,mixed>> */
    private function students(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT s.id, s.student_code, s.full_name, c.name AS class_name
             FROM students s
             JOIN student_enrollments e ON e.student_id = s.id
             JOIN classes c ON c.id = e.class_id
             WHERE e.academic_year_id = :year AND e.status IN ('active', 'repeated')
             ORDER BY c.name ASC, s.full_name ASC"
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    private function classes(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.name, g.name_en AS grade_name_en, g.name_ar AS grade_name_ar
             FROM classes c JOIN grades g ON g.id = c.grade_id
             WHERE c.academic_year_id = :year AND c.is_active = 1
             ORDER BY g.sort_order ASC, c.name ASC'
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    private function subjects(): array
    {
        $stmt = Database::connection()->query('SELECT id, name_en, name_ar FROM subjects WHERE is_active = 1 ORDER BY name_en ASC');

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    private function owners(): array
    {
        $stmt = Database::connection()->query(
            'SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name ASC LIMIT 200'
        );

        return $stmt->fetchAll() ?: [];
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function handle(RuntimeException $e, int $id): void
    {
        if ($e->getMessage() === InterventionService::ERR_NOT_FOUND) {
            Flash::error(__('interventions.err_not_found'));
            Response::redirect('/interventions');
            return;
        }
        $this->fail($e, '/interventions/' . $id);
    }

    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'interventions.err_' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('interventions.err_generic') : $message);
        Response::redirect($back);
    }
}
