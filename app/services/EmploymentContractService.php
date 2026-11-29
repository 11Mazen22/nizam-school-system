<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\EmploymentContractRepository;
use RuntimeException;

/**
 * REQ-9.4 / REQ-K.1 -- the employment relationship.
 *
 * Rules (no invented HR policy):
 *
 *   * a contract starts as a draft and only a draft can be activated;
 *   * one teacher holds at most one active contract at a time;
 *   * a fixed-term contract must carry an end date; an open-ended one must not
 *     be forced to invent one;
 *   * the end date cannot precede the start date;
 *   * ending or terminating needs a written reason and takes effect on the date
 *     the school records;
 *   * nothing is deleted -- every move appends an event.
 */
final class EmploymentContractService
{
    public function __construct(
        private readonly EmploymentContractRepository $repo = new EmploymentContractRepository(),
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        $contracts = $this->repo->all();
        foreach ($contracts as $index => $contract) {
            $contracts[$index]['events'] = $this->repo->events((int) $contract['id']);
            $contracts[$index]['assignments'] = $this->repo->assignmentsForTeacher((int) $contract['teacher_id']);
        }

        return $contracts;
    }

    /** @return array<string,int> */
    public function summary(): array
    {
        return $this->repo->summary();
    }

    /** @return list<array<string,mixed>> */
    public function assignments(int $teacherId): array
    {
        return $this->repo->assignmentsForTeacher($teacherId);
    }

    /** @return list<array<string,mixed>> */
    public function events(int $contractId): array
    {
        return $this->repo->events($contractId);
    }

    /**
     * @throws RuntimeException teacher_not_found|invalid_type|number_required|number_taken
     *                          |start_required|invalid_dates|end_date_required
     */
    public function create(
        int $teacherId,
        string $contractNumber,
        string $contractType,
        string $startDate,
        ?string $endDate,
        ?string $jobTitle,
        ?string $signedOn,
        ?string $notes,
        ?int $actorId
    ): int {
        if ($this->repo->activeTeacher($teacherId) === null) {
            throw new RuntimeException('teacher_not_found');
        }
        if (!in_array($contractType, EmploymentContractRepository::TYPES, true)) {
            throw new RuntimeException('invalid_type');
        }
        $contractNumber = trim($contractNumber);
        if ($contractNumber === '') {
            throw new RuntimeException('number_required');
        }
        if ($this->repo->numberExists($contractNumber)) {
            throw new RuntimeException('number_taken');
        }
        $startDate = trim($startDate);
        if ($startDate === '' || !strtotime($startDate)) {
            throw new RuntimeException('start_required');
        }
        $endDate = $endDate === null || trim($endDate) === '' ? null : trim($endDate);
        if ($endDate !== null) {
            if (!strtotime($endDate)) {
                throw new RuntimeException('invalid_dates');
            }
            if ($endDate < $startDate) {
                throw new RuntimeException('invalid_dates');
            }
        }
        if ($contractType === 'fixed_term' && $endDate === null) {
            throw new RuntimeException('end_date_required');
        }

        return DbTransaction::run(function () use (
            $teacherId, $contractNumber, $contractType, $startDate, $endDate, $jobTitle, $signedOn, $notes, $actorId
        ): int {
            $now = date('Y-m-d H:i:s');
            $id = $this->repo->create([
                'teacher_id' => $teacherId,
                'contract_number' => $contractNumber,
                'job_title' => $jobTitle === null || trim($jobTitle) === '' ? null : trim($jobTitle),
                'contract_type' => $contractType,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'signed_on' => $signedOn === null || trim($signedOn) === '' ? null : trim($signedOn),
                'notes' => $notes === null || trim($notes) === '' ? null : trim($notes),
                'created_by' => $actorId,
                'now' => $now,
            ]);
            $this->repo->appendEvent($id, 'created', $actorId, null, $now);

            return $id;
        });
    }

    /** @throws RuntimeException contract_not_found|not_draft|already_active_contract */
    public function activate(int $contractId, ?int $actorId): void
    {
        $contract = $this->repo->find($contractId);
        if ($contract === null) {
            throw new RuntimeException('contract_not_found');
        }
        if ((string) $contract['status'] !== 'draft') {
            throw new RuntimeException('not_draft');
        }
        if ($this->repo->activeForTeacher((int) $contract['teacher_id']) !== null) {
            throw new RuntimeException('already_active_contract');
        }

        DbTransaction::run(function () use ($contractId, $actorId): void {
            $now = date('Y-m-d H:i:s');
            $this->repo->markActive($contractId, $now);
            $this->repo->appendEvent($contractId, 'activated', $actorId, null, $now);
        });
    }

    /** @throws RuntimeException contract_not_found|not_active|ended_on_required|reason_required|invalid_end_date */
    public function close(int $contractId, string $endedOn, string $reason, ?int $actorId, bool $terminate = false): void
    {
        $contract = $this->repo->find($contractId);
        if ($contract === null) {
            throw new RuntimeException('contract_not_found');
        }
        if ((string) $contract['status'] !== 'active') {
            throw new RuntimeException('not_active');
        }
        $endedOn = trim($endedOn);
        if ($endedOn === '' || !strtotime($endedOn)) {
            throw new RuntimeException('ended_on_required');
        }
        if ($endedOn < (string) $contract['start_date']) {
            throw new RuntimeException('invalid_end_date');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('reason_required');
        }
        $status = $terminate ? 'terminated' : 'ended';

        DbTransaction::run(function () use ($contractId, $status, $endedOn, $reason, $actorId): void {
            $now = date('Y-m-d H:i:s');
            $this->repo->markClosed($contractId, $status, $endedOn, $reason, $now);
            $this->repo->appendEvent($contractId, $status, $actorId, $reason, $now);
        });
    }
}
