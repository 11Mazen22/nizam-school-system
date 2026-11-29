<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Services\GateService;
use RuntimeException;

/**
 * Gate board and the per-learner pickup record.
 *
 * Confidentiality is decided here, once: the restriction NOTE is only read when
 * the signed-in user holds `pickup.manage`. A gate officer with `gate.view`
 * receives the boolean flag and nothing else.
 */
final class GateController extends Controller
{
    public function __construct(
        private readonly GateService $service = new GateService(),
    ) {
    }

    public function board(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $term = trim((string) ($request->query('q') ?? ''));

        $this->view('gate/board', [
            'hasActiveYear' => $yearId !== null,
            'term' => $term,
            'results' => $yearId === null ? [] : $this->service->search($term, $yearId),
            'today' => date('Y-m-d'),
            'departures' => $this->service->departuresOn(date('Y-m-d')),
            'canRelease' => hasPermission('gate.manage'),
        ]);
    }

    public function student(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::set('warning', __('gate.no_active_year'));
            $this->redirect('/gate');
            return;
        }

        $id = (int) $request->paramInt('id');
        try {
            $student = $this->service->student($id, $yearId);
        } catch (RuntimeException $e) {
            ErrorHandler::renderNotFound();
            exit;
        }

        $canManageAuthorizations = hasPermission('pickup.manage');
        $restriction = $this->service->restriction($id, $canManageAuthorizations);

        $this->view('gate/student', [
            'student' => $student,
            'authorizations' => $this->service->authorizations($id),
            'usable' => $this->service->usableAuthorizations($id),
            'guardians' => $this->service->guardians($id),
            'restriction' => $restriction,
            'attendance' => $this->service->attendanceOn($id, date('Y-m-d')),
            'departures' => $this->service->departuresForStudent($id),
            'releasedToday' => $this->service->departuresOn(date('Y-m-d')) !== [],
            'canRelease' => hasPermission('gate.manage'),
            'canManageAuthorizations' => $canManageAuthorizations,
            'today' => date('Y-m-d'),
        ]);
    }

    public function storeAuthorization(Request $request): void
    {
        $id = (int) $request->paramInt('id');
        try {
            $this->service->addAuthorization($id, [
                'person_name' => $request->post('person_name', ''),
                'relationship' => $request->post('relationship', ''),
                'id_document' => $request->post('id_document'),
                'phone' => $request->post('phone'),
                'guardian_id' => $request->post('guardian_id'),
                'effective_from' => $request->post('effective_from', date('Y-m-d')),
                'effective_to' => $request->post('effective_to'),
            ], $this->actorId());
            Flash::success(__('gate.flash_authorization_added'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/gate/students/' . $id . '#pickup');
    }

    public function revokeAuthorization(Request $request): void
    {
        $id = (int) $request->paramInt('id');
        $authorizationId = (int) $request->paramInt('authorizationId');
        try {
            $this->service->revokeAuthorization($authorizationId, (string) ($request->post('reason') ?? ''), $this->actorId());
            Flash::success(__('gate.flash_authorization_revoked'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/gate/students/' . $id . '#pickup');
    }

    public function setRestriction(Request $request): void
    {
        $id = (int) $request->paramInt('id');
        try {
            $this->service->setRestriction(
                $id,
                $request->post('is_restricted') === '1',
                $request->post('confidential_note'),
                $request->post('effective_from'),
                $request->post('effective_to'),
                $this->actorId()
            );
            Flash::success(__('gate.flash_restriction_saved'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/gate/students/' . $id . '#restriction');
    }

    public function release(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            $this->redirect('/gate');
            return;
        }
        $id = (int) $request->paramInt('id');
        try {
            $this->service->release($id, [
                'basis' => $request->post('basis', 'authorization'),
                'authorization_id' => $request->post('authorization_id'),
                'guardian_id' => $request->post('guardian_id'),
                'released_to_name' => $request->post('released_to_name'),
                'relationship' => $request->post('relationship'),
                'id_document' => $request->post('id_document'),
                'reason' => $request->post('reason'),
                'notes' => $request->post('notes'),
            ], $this->actorId(), hasPermission('pickup.manage'), $yearId);
            Flash::success(__('gate.flash_released'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/gate/students/' . $id);
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function message(RuntimeException $e): string
    {
        $key = match ($e->getMessage()) {
            'student_not_found' => 'gate.error_student',
            'invalid_person_name' => 'gate.error_person_name',
            'invalid_relationship' => 'gate.error_relationship',
            'invalid_effective_from' => 'gate.error_effective_from',
            'invalid_effective_to', 'invalid_effective_range' => 'gate.error_effective_range',
            'duplicate_authorization' => 'gate.error_duplicate',
            'authorization_not_found' => 'gate.error_authorization_missing',
            'already_revoked' => 'gate.error_already_revoked',
            'revoke_reason_required' => 'gate.error_revoke_reason',
            'revoke_reason_too_long', 'field_too_long' => 'gate.error_too_long',
            'restriction_note_required' => 'gate.error_restriction_note',
            'invalid_basis' => 'gate.error_basis',
            'restricted_student' => 'gate.error_restricted',
            'already_released' => 'gate.error_already_released',
            'invalid_authorization' => 'gate.error_authorization_invalid',
            'revoked_authorization' => 'gate.error_authorization_revoked',
            'expired_authorization' => 'gate.error_authorization_expired',
            'invalid_guardian' => 'gate.error_guardian',
            'guardian_not_permitted' => 'gate.error_guardian_pickup',
            'override_forbidden' => 'gate.error_override_forbidden',
            'override_reason_required' => 'gate.error_override_reason',
            'released_to_required' => 'gate.error_released_to',
            default => 'gate.error_generic',
        };

        return __($key);
    }
}
