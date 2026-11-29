<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TripRepository;
use App\Repositories\StudentRepository;
use RuntimeException;

/**
 * Trips, visits and activities.
 *
 * The school plans the outing; a linked guardian decides whether the learner
 * attends. The rules:
 *
 *  - a trip names a title, a destination, a real start and end (end after
 *    start), and a lead;
 *  - a participant is a real active student, invited once;
 *  - a consent decision names a guardian who is actually linked to that
 *    student, and is recorded once per invited participant;
 *  - a withdrawal is reasoned and final;
 *  - approval names the approver; a trip cannot complete while any participant
 *    is still merely invited, and must have at least one consent;
 *  - cancellation is reasoned and one-way.
 *
 * No trip, destination, cost or consent is seeded.
 */
final class TripService
{
    public const STATUSES = ['planned', 'approved', 'completed', 'cancelled'];
    public const PARTICIPANT_STATUSES = ['invited', 'consented', 'declined', 'withdrawn'];

    public function __construct(
        private readonly TripRepository $repo = new TripRepository(),
        private readonly StudentRepository $students = new StudentRepository(),
    ) {
    }

    /**
     * @return array{id:int,reference:string}
     */
    public function create(
        string $title,
        string $destination,
        ?string $purpose,
        string $startsAt,
        string $endsAt,
        ?string $cost,
        ?int $leadId,
        ?int $actorId
    ): array {
        if (!hasPermission('trips.manage')) {
            throw new RuntimeException('forbidden');
        }
        $title = trim($title);
        $destination = trim($destination);
        if (mb_strlen($title) < 5 || mb_strlen($title) > 190) {
            throw new RuntimeException('title_required');
        }
        if (mb_strlen($destination) < 2 || mb_strlen($destination) > 190) {
            throw new RuntimeException('destination_required');
        }
        $purpose = $purpose === null ? null : trim($purpose);
        if ($purpose !== null && mb_strlen($purpose) > 4000) {
            throw new RuntimeException('field_too_long');
        }
        $start = $this->dateTime($startsAt);
        $end = $this->dateTime($endsAt);
        if ($end <= $start) {
            throw new RuntimeException('end_before_start');
        }
        $costValue = $this->cost($cost);

        $reference = '';
        $id = DbTransaction::run(function () use ($title, $destination, $purpose, $start, $end, $costValue, $leadId, $actorId, &$reference): int {
            $id = $this->repo->create([
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'title' => $title,
                'destination' => $destination,
                'purpose' => $purpose === '' ? null : $purpose,
                'starts_at' => $start,
                'ends_at' => $end,
                'lead_user_id' => $leadId ?? $actorId,
                'cost_per_student' => $costValue,
                'status' => 'planned',
                'created_by' => $actorId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $reference = sprintf('TR-%s-%04d', date('Y'), $id);
            $this->repo->setReference($id, $reference);

            return $id;
        });

        ActivityLogger::log('trip.created', 'trip', $id, 'Trip planned', [
            'reference' => $reference,
            'destination' => $destination,
        ]);

        return ['id' => $id, 'reference' => $reference];
    }

    /** @param array<string,mixed> $trip */
    public function addParticipant(array $trip, string $studentCode, ?string $medicalNote, ?int $actorId): int
    {
        if (!hasPermission('trips.manage')) {
            throw new RuntimeException('forbidden');
        }
        $trip = $this->loadOpenTrip((int) ($trip['id'] ?? 0));
        $studentCode = trim($studentCode);
        if ($studentCode === '') {
            throw new RuntimeException('student_required');
        }
        $student = $this->students->findActiveByCode($studentCode);
        if ($student === null) {
            throw new RuntimeException('unknown_student');
        }
        if (in_array((int) $student['id'], $this->repo->participantStudentIds((int) $trip['id']), true)) {
            throw new RuntimeException('already_invited');
        }
        $medicalNote = $medicalNote === null ? null : trim($medicalNote);
        if ($medicalNote !== null && mb_strlen($medicalNote) > 1000) {
            throw new RuntimeException('field_too_long');
        }

        $id = $this->repo->addParticipant((int) $trip['id'], [
            'student_id' => (int) $student['id'],
            'status' => 'invited',
            'medical_note' => $medicalNote === '' ? null : $medicalNote,
            'created_by' => $actorId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log('trip.participant_invited', 'trip_participant', $id, 'Trip participant invited', [
            'trip_id' => (int) $trip['id'],
            'student_id' => (int) $student['id'],
        ]);

        return $id;
    }

    /** @param array<string,mixed> $participant */
    public function recordDecision(
        array $participant,
        string $decision,
        ?int $guardianId,
        ?string $note,
        ?int $actorId
    ): void {
        if (!hasPermission('trips.manage')) {
            throw new RuntimeException('forbidden');
        }
        $participant = $this->repo->findParticipant((int) ($participant['id'] ?? 0)) ?? throw new RuntimeException('participant_not_found');
        if (!in_array((string) $participant['trip_status'], ['planned', 'approved'], true)) {
            throw new RuntimeException('trip_closed');
        }
        if ((string) $participant['status'] !== 'invited') {
            throw new RuntimeException('invalid_transition');
        }
        if (!in_array($decision, ['consented', 'declined'], true)) {
            throw new RuntimeException('invalid_decision');
        }
        if ($guardianId === null || $guardianId <= 0) {
            throw new RuntimeException('guardian_required');
        }
        if (!$this->repo->isGuardianOf($guardianId, (int) $participant['student_id'])) {
            throw new RuntimeException('guardian_not_linked');
        }
        $note = $note === null ? null : trim($note);
        if ($note !== null && mb_strlen($note) > 500) {
            throw new RuntimeException('field_too_long');
        }
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }

        $this->repo->recordDecision(
            (int) $participant['id'],
            $decision,
            $guardianId,
            $note === '' ? null : $note,
            $actorId,
            date('Y-m-d H:i:s')
        );
        ActivityLogger::log('trip.consent_recorded', 'trip_participant', (int) $participant['id'], 'Guardian decision recorded', [
            'decision' => $decision,
            'guardian_id' => $guardianId,
        ]);
    }

    /** @param array<string,mixed> $participant */
    public function withdraw(array $participant, string $reason, ?int $actorId): void
    {
        if (!hasPermission('trips.manage')) {
            throw new RuntimeException('forbidden');
        }
        $participant = $this->repo->findParticipant((int) ($participant['id'] ?? 0)) ?? throw new RuntimeException('participant_not_found');
        if (!in_array((string) $participant['trip_status'], ['planned', 'approved'], true)) {
            throw new RuntimeException('trip_closed');
        }
        if ((string) $participant['status'] === 'withdrawn') {
            throw new RuntimeException('invalid_transition');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new RuntimeException('reason_required');
        }
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }

        $this->repo->withdraw((int) $participant['id'], $reason, $actorId, date('Y-m-d H:i:s'));
        ActivityLogger::log('trip.participant_withdrawn', 'trip_participant', (int) $participant['id'], 'Trip participant withdrawn', [
            'reason' => $reason,
        ]);
    }

    /** @param array<string,mixed> $trip */
    public function approve(array $trip, ?int $actorId): void
    {
        if (!hasPermission('trips.approve')) {
            throw new RuntimeException('forbidden');
        }
        $trip = $this->loadTrip((int) ($trip['id'] ?? 0));
        if ((string) $trip['status'] !== 'planned') {
            throw new RuntimeException('invalid_transition');
        }
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
        $this->repo->approve((int) $trip['id'], $actorId, date('Y-m-d H:i:s'));
        ActivityLogger::log('trip.approved', 'trip', (int) $trip['id'], 'Trip approved', [
            'reference' => (string) $trip['reference'],
        ]);
    }

    /** @param array<string,mixed> $trip */
    public function complete(array $trip, ?int $actorId): void
    {
        if (!hasPermission('trips.approve')) {
            throw new RuntimeException('forbidden');
        }
        $trip = $this->loadTrip((int) ($trip['id'] ?? 0));
        if ((string) $trip['status'] !== 'approved') {
            throw new RuntimeException('invalid_transition');
        }
        if ((int) $trip['participant_count'] < 1) {
            throw new RuntimeException('participants_required');
        }
        if ((int) $trip['pending_count'] > 0) {
            throw new RuntimeException('consent_outstanding');
        }
        if ((int) $trip['consented_count'] < 1) {
            throw new RuntimeException('no_consented_participant');
        }
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
        $this->repo->complete((int) $trip['id'], $actorId, date('Y-m-d H:i:s'));
        ActivityLogger::log('trip.completed', 'trip', (int) $trip['id'], 'Trip completed', [
            'reference' => (string) $trip['reference'],
        ]);
    }

    /** @param array<string,mixed> $trip */
    public function cancel(array $trip, string $reason, ?int $actorId): void
    {
        if (!hasPermission('trips.approve')) {
            throw new RuntimeException('forbidden');
        }
        $trip = $this->loadTrip((int) ($trip['id'] ?? 0));
        if (!in_array((string) $trip['status'], ['planned', 'approved'], true)) {
            throw new RuntimeException('invalid_transition');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw new RuntimeException('reason_required');
        }
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
        $this->repo->cancel((int) $trip['id'], $actorId, $reason, date('Y-m-d H:i:s'));
        ActivityLogger::log('trip.cancelled', 'trip', (int) $trip['id'], 'Trip cancelled', [
            'reason' => $reason,
        ]);
    }

    /** @return array<string,mixed> */
    private function loadTrip(int $id): array
    {
        return $this->repo->find($id) ?? throw new RuntimeException('trip_not_found');
    }

    /** @return array<string,mixed> */
    private function loadOpenTrip(int $id): array
    {
        $trip = $this->loadTrip($id);
        if (!in_array((string) $trip['status'], ['planned', 'approved'], true)) {
            throw new RuntimeException('trip_closed');
        }

        return $trip;
    }

    private function dateTime(string $value): string
    {
        $value = trim($value);
        foreach (['Y-m-d\TH:i', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        throw new RuntimeException('invalid_date');
    }

    private function cost(?string $cost): ?float
    {
        $cost = trim((string) $cost);
        if ($cost === '') {
            return null;
        }
        if (!is_numeric($cost)) {
            throw new RuntimeException('invalid_cost');
        }
        $amount = round((float) $cost, 2);
        if ($amount < 0 || $amount > 1000000) {
            throw new RuntimeException('invalid_cost');
        }

        return $amount;
    }
}
