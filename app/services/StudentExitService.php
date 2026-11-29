<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\StudentExitRepository;
use App\Repositories\StudentRepository;
use RuntimeException;

/**
 * REQ-6.2 -- closing the learner lifecycle.
 *
 * An exit is recorded once, with a reason and a date, and it ends portal access
 * because the portal already requires an active learner. Reversing an exit is
 * possible, but only as a written correction that leaves the original row in
 * place.
 *
 * Deliberate limits:
 *
 *   * no exit reason is inferred: the operator chooses one and writes why;
 *   * the exit date is the school's own record, not a computed anniversary;
 *   * a learner with an unreversed exit cannot be exited again;
 *   * reversing an exit returns the learner to the roll but never erases the
 *     exit row or its reason.
 */
final class StudentExitService
{
    public function __construct(
        private readonly StudentExitRepository $exits = new StudentExitRepository(),
        private readonly StudentRepository $students = new StudentRepository(),
        private readonly StudentService $lifecycle = new StudentService(),
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function register(string $type = '', int $yearId = 0): array
    {
        return $this->exits->register($type, $yearId);
    }

    /** @return list<array<string,mixed>> */
    public function alumni(string $term = ''): array
    {
        return $this->exits->alumni($term);
    }

    /** @return list<array<string,mixed>> */
    public function forStudent(int $studentId): array
    {
        return $this->exits->forStudent($studentId);
    }

    /** @return array<string,int> */
    public function summary(int $yearId): array
    {
        return $this->exits->summary($yearId);
    }

    /**
     * @throws RuntimeException student_not_found|invalid_type|date_required|reason_required|already_exited
     */
    public function record(
        int $studentId,
        string $type,
        string $exitDate,
        ?string $destination,
        string $reason,
        ?int $yearId,
        ?int $actorId
    ): int {
        $student = $this->students->find($studentId);
        if ($student === null) {
            throw new RuntimeException('student_not_found');
        }
        if (!in_array($type, StudentExitRepository::TYPES, true)) {
            throw new RuntimeException('invalid_type');
        }
        $exitDate = trim($exitDate);
        if ($exitDate === '' || !strtotime($exitDate)) {
            throw new RuntimeException('date_required');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('reason_required');
        }
        if ($this->exits->openForStudent($studentId) !== null) {
            throw new RuntimeException('already_exited');
        }

        return DbTransaction::run(function () use (
            $studentId, $type, $exitDate, $destination, $reason, $yearId, $actorId
        ): int {
            $id = $this->exits->create([
                'student_id' => $studentId,
                'exit_type' => $type,
                'exit_date' => $exitDate,
                'destination' => $destination === null || trim($destination) === '' ? null : trim($destination),
                'reason' => $reason,
                'academic_year_id' => $yearId,
                'recorded_by' => $actorId,
                'now' => date('Y-m-d H:i:s'),
            ]);

            // The learner leaves the roll through the same path every other
            // archive uses, so enrollment and student status never disagree.
            $fresh = $this->students->find($studentId);
            if ($fresh !== null && (string) $fresh['status'] === 'active') {
                $this->lifecycle->archive($studentId);
            }

            return $id;
        });
    }

    /** @throws RuntimeException exit_not_found|already_reversed|reason_required */
    public function reverse(int $exitId, string $reason, int $actorId): void
    {
        $exit = $this->exits->find($exitId);
        if ($exit === null) {
            throw new RuntimeException('exit_not_found');
        }
        if ($exit['reversed_at'] !== null) {
            throw new RuntimeException('already_reversed');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('reason_required');
        }

        DbTransaction::run(function () use ($exit, $exitId, $reason, $actorId): void {
            $this->exits->reverse($exitId, $reason, $actorId, date('Y-m-d H:i:s'));
            $student = $this->students->find((int) $exit['student_id']);
            if ($student !== null && (string) $student['status'] === 'archived') {
                $this->lifecycle->restore((int) $exit['student_id']);
            }
        });
    }
}
