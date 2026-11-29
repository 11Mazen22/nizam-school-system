<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Request;
use App\Services\WelfareService;
use App\Repositories\StudentRepository;
use RuntimeException;

final class WelfareController extends Controller
{
    public function __construct(
        private readonly WelfareService    $service  = new WelfareService(),
        private readonly StudentRepository $students = new StudentRepository(),
    ) {
    }

    /** GET /welfare/discipline — school-wide discipline log. */
    public function discipline(Request $request): void
    {
        $type     = $request->query('type')     ?: null;
        $severity = $request->query('severity') ?: null;
        $records  = $this->service->getAllDisciplinary($type, $severity);
        $this->view('welfare/discipline', compact('records', 'type', 'severity'));
    }

    /** POST /welfare/discipline — log a new discipline record. */
    public function storeDiscipline(Request $request): void
    {
        $studentId  = (int) ($request->post('student_id', '0') ?? '0');
        $date       = $request->post('incident_date', date('Y-m-d')) ?? date('Y-m-d');
        $type       = $request->post('type', 'infraction') ?? 'infraction';
        $severity   = $request->post('severity', 'low') ?? 'low';
        $title      = $request->post('title', '') ?? '';
        $description= $request->post('description', '') ?? '';
        $action     = $request->post('action_taken', '') ?: null;
        $userId     = (int) ($_SESSION['user_id'] ?? 0);

        try {
            $this->service->logDisciplinary($studentId, $date, $type, $severity,
                $title, $description, $action, $userId ?: null);
            Flash::set('success', __('welfare.discipline_logged'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $e->getMessage() === 'no_active_year'
                ? __('students.no_active_year') : __('validation.required'));
        }
        $this->redirect('/welfare/discipline');
    }

    /** GET /welfare/discipline/{id} — one incident and its append-only history. */
    public function showDiscipline(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->redirect('/welfare/discipline');

            return;
        }
        $record = $this->service->findDisciplinary($id);
        if ($record === null) {
            http_response_code(404);
            $this->view('errors/404');
            return;
        }
        $events = $this->service->incidentHistory($id);
        $next = $this->service->nextStates((string) $record['status']);
        $this->view('welfare/incident', compact('record', 'events', 'next'));
    }

    /** POST /welfare/discipline/{id}/transition */
    public function transitionDiscipline(Request $request): void
    {
        $id = $request->paramInt('id');
        $to = $request->post('to', '') ?? '';
        $note = $request->post('note', '') ?? '';
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        if ($id === null) {
            $this->redirect('/welfare/discipline');

            return;
        }
        try {
            $this->service->transitionDisciplinary($id, $to, $note, $userId ?: null);
            Flash::set('success', __('welfare.transition_saved'));
        } catch (RuntimeException $e) {
            $key = match ($e->getMessage()) {
                'illegal_transition' => 'welfare.illegal_transition',
                'note_required'      => 'welfare.note_required',
                default              => 'validation.required',
            };
            Flash::set('danger', __($key));
        }
        $this->redirect('/welfare/discipline/' . $id);
    }

    /** GET /welfare/health — school-wide health log. */
    public function health(Request $request): void
    {
        $type    = $request->query('type') ?: null;
        $records = $this->service->getAllHealth($type);
        $this->view('welfare/health', compact('records', 'type'));
    }

    /** POST /welfare/health — log a new health record. */
    public function storeHealth(Request $request): void
    {
        $studentId  = (int) ($request->post('student_id', '0') ?? '0');
        $recordType = $request->post('record_type', 'clinic_visit') ?? 'clinic_visit';
        $date       = $request->post('date_logged', date('Y-m-d')) ?? date('Y-m-d');
        $title      = $request->post('title', '') ?? '';
        $details    = $request->post('details', '') ?? '';
        $userId     = (int) ($_SESSION['user_id'] ?? 0);

        try {
            $this->service->logHealth($studentId, $recordType, $date, $title, $details, $userId ?: null);
            Flash::set('success', __('welfare.health_logged'));
        } catch (RuntimeException) {
            Flash::set('danger', __('validation.required'));
        }
        $this->redirect('/welfare/health');
    }

    /** POST /welfare/health/{id}/void */
    public function voidHealth(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id !== null) {
            try {
                $this->service->voidHealth(
                    $id,
                    (string) ($request->post('reason') ?? ''),
                    isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
                );
                Flash::set('success', __('welfare.health_voided'));
            } catch (RuntimeException $e) {
                $key = 'welfare.err_' . $e->getMessage();
                $message = __($key);
                Flash::set('danger', $message === $key ? __('validation.required') : $message);
            }
        }
        $this->redirect('/welfare/health');
    }
}
