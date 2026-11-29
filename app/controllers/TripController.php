<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Repositories\TripRepository;
use App\Request;
use App\Services\TripService;
use RuntimeException;

/**
 * Trips and activities. Reading needs trips.view; planning and consent need
 * trips.manage; approval, completion and cancellation need trips.approve.
 */
final class TripController extends Controller
{
    public function __construct(
        private readonly TripService $service = new TripService(),
        private readonly TripRepository $repo = new TripRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'q' => trim((string) ($request->query('q') ?? '')),
            'status' => $this->oneOf($request->query('status'), TripService::STATUSES),
        ];
        $result = $this->repo->paginate($filters, max(1, (int) ($request->query('page') ?? 1)));

        $this->view('trips/index', [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'summary' => $this->repo->summary(),
            'statuses' => TripService::STATUSES,
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('trips/form', [
            'defaultStart' => date('Y-m-d\TH:i', strtotime('+7 days 08:00')),
            'defaultEnd' => date('Y-m-d\TH:i', strtotime('+7 days 14:00')),
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $created = $this->service->create(
                (string) ($request->post('title') ?? ''),
                (string) ($request->post('destination') ?? ''),
                $request->post('purpose'),
                (string) ($request->post('starts_at') ?? ''),
                (string) ($request->post('ends_at') ?? ''),
                $request->post('cost_per_student'),
                $this->actorId(),
                $this->actorId()
            );
            Flash::success(__('trips.flash_created', ['reference' => $created['reference']]));
            $this->redirect('/trips/' . $created['id']);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/trips/create');
        }
    }

    public function show(Request $request): void
    {
        $trip = $this->load($request);
        $participants = $this->repo->participants((int) $trip['id']);
        $studentIds = array_map(static fn (array $row): int => (int) $row['student_id'], $participants);

        $this->view('trips/show', [
            'trip' => $trip,
            'participants' => $participants,
            'guardians' => $this->repo->guardiansForStudents($studentIds),
            'canManage' => hasPermission('trips.manage'),
            'canApprove' => hasPermission('trips.approve'),
        ]);
    }

    public function addParticipant(Request $request): void
    {
        $trip = $this->load($request);
        try {
            $this->service->addParticipant(
                $trip,
                (string) ($request->post('student_code') ?? ''),
                $request->post('medical_note'),
                $this->actorId()
            );
            Flash::success(__('trips.flash_invited'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/trips/' . (int) $trip['id'] . '#participants');
    }

    public function decide(Request $request): void
    {
        $trip = $this->load($request);
        $participant = $this->loadParticipant($request, (int) $trip['id']);
        try {
            $this->service->recordDecision(
                $participant,
                (string) ($request->post('decision') ?? ''),
                $this->intOrNull($request->post('guardian_id')),
                $request->post('note'),
                $this->actorId()
            );
            Flash::success(__('trips.flash_decided'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/trips/' . (int) $trip['id'] . '#participants');
    }

    public function withdraw(Request $request): void
    {
        $trip = $this->load($request);
        $participant = $this->loadParticipant($request, (int) $trip['id']);
        try {
            $this->service->withdraw($participant, (string) ($request->post('reason') ?? ''), $this->actorId());
            Flash::success(__('trips.flash_withdrawn'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/trips/' . (int) $trip['id'] . '#participants');
    }

    public function approve(Request $request): void
    {
        $trip = $this->load($request);
        try {
            $this->service->approve($trip, $this->actorId());
            Flash::success(__('trips.flash_approved'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/trips/' . (int) $trip['id']);
    }

    public function complete(Request $request): void
    {
        $trip = $this->load($request);
        try {
            $this->service->complete($trip, $this->actorId());
            Flash::success(__('trips.flash_completed'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/trips/' . (int) $trip['id']);
    }

    public function cancel(Request $request): void
    {
        $trip = $this->load($request);
        try {
            $this->service->cancel($trip, (string) ($request->post('reason') ?? ''), $this->actorId());
            Flash::success(__('trips.flash_cancelled'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/trips/' . (int) $trip['id']);
    }

    private function load(Request $request): array
    {
        $trip = $this->repo->find((int) $request->paramInt('id'));
        if ($trip === null) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $trip;
    }

    private function loadParticipant(Request $request, int $tripId): array
    {
        $participant = $this->repo->findParticipant((int) $request->paramInt('participantId'));
        if ($participant === null || (int) $participant['trip_id'] !== $tripId) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $participant;
    }

    private function oneOf(?string $value, array $allowed): string
    {
        return in_array((string) $value, $allowed, true) ? (string) $value : '';
    }

    private function intOrNull(mixed $value): ?int
    {
        $value = trim((string) $value);

        return $value === '' ? null : (int) $value;
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function message(RuntimeException $e): string
    {
        $key = match ($e->getMessage()) {
            'title_required' => 'trips.error_title',
            'destination_required' => 'trips.error_destination',
            'invalid_date' => 'trips.error_date',
            'end_before_start' => 'trips.error_order',
            'invalid_cost' => 'trips.error_cost',
            'student_required' => 'trips.error_student',
            'unknown_student' => 'trips.error_unknown_student',
            'already_invited' => 'trips.error_duplicate',
            'guardian_required' => 'trips.error_guardian',
            'guardian_not_linked' => 'trips.error_guardian_link',
            'invalid_decision' => 'trips.error_decision',
            'participants_required' => 'trips.error_participants',
            'consent_outstanding' => 'trips.error_consent_outstanding',
            'no_consented_participant' => 'trips.error_no_consent',
            'trip_closed' => 'trips.error_closed',
            'reason_required' => 'trips.error_reason',
            'invalid_transition' => 'trips.error_transition',
            'field_too_long' => 'trips.error_too_long',
            'trip_not_found', 'participant_not_found' => 'trips.error_not_found',
            default => 'trips.error_generic',
        };

        return __($key);
    }
}
