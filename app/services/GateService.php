<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\GateRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Gate and pickup authorization.
 *
 * The rule the whole module exists for: **a learner is released only to a
 * person who is authorized today, or to a linked guardian, or on a documented
 * exceptional approval by someone senior enough to give one.** There is no
 * "type the name and press release" path.
 *
 * Additional rules that are easy to get wrong and are therefore enforced here:
 *  - a custody restriction blocks every ordinary release, including a guardian's,
 *    and the reason is never shown on the gate screen;
 *  - an authorization is bound to an effective window; an expired or
 *    not-yet-effective authorization is refused with its own error, not treated
 *    as missing;
 *  - revocation takes effect immediately (the active filter is `is_active` and
 *    `revoked_at`), and a revoked authorization cannot release anyone;
 *  - a learner cannot be released twice on the same day without an explicit
 *    exceptional reason.
 */
final class GateService
{
    public const BASES = ['authorization', 'guardian', 'exceptional'];

    public function __construct(
        private readonly GateRepository $repo = new GateRepository(),
    ) {
    }

    /** @return array<int, array<string, mixed>> */
    public function search(string $term, int $academicYearId): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }

        return $this->repo->searchStudents($term, $academicYearId);
    }

    public function student(int $id, int $academicYearId): array
    {
        $student = $this->repo->findStudent($id, $academicYearId);
        if ($student === null) {
            throw new RuntimeException('student_not_found');
        }

        return $student;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int}
     */
    public function addAuthorization(int $studentId, array $input, ?int $actorId): array
    {
        $name = trim((string) ($input['person_name'] ?? ''));
        $relationship = trim((string) ($input['relationship'] ?? ''));
        $from = trim((string) ($input['effective_from'] ?? ''));
        $to = trim((string) ($input['effective_to'] ?? ''));

        if (mb_strlen($name) < 3 || mb_strlen($name) > 150) {
            throw new RuntimeException('invalid_person_name');
        }
        if ($relationship === '' || mb_strlen($relationship) > 60) {
            throw new RuntimeException('invalid_relationship');
        }
        if (!$this->isDate($from)) {
            throw new RuntimeException('invalid_effective_from');
        }
        if ($to !== '' && !$this->isDate($to)) {
            throw new RuntimeException('invalid_effective_to');
        }
        if ($to !== '' && $to < $from) {
            throw new RuntimeException('invalid_effective_range');
        }

        $document = $this->nullable($input['id_document'] ?? null, 60);

        // One active row per person document for the same learner. A guardian
        // without a document is matched on name + relationship instead, so a
        // school without scanned IDs is not blocked from recording authority.
        foreach ($this->repo->authorizations($studentId, false) as $existing) {
            $samePerson = $document !== null && !empty($existing['id_document'])
                ? $existing['id_document'] === $document
                : (mb_strtolower((string) $existing['person_name']) === mb_strtolower($name)
                    && (string) $existing['relationship'] === $relationship);
            if ($samePerson) {
                throw new RuntimeException('duplicate_authorization');
            }
        }

        $id = $this->repo->createAuthorization([
            'student_id' => $studentId,
            'guardian_id' => ((int) ($input['guardian_id'] ?? 0)) ?: null,
            'person_name' => $name,
            'relationship' => $relationship,
            'id_document' => $document,
            'phone' => $this->nullable($input['phone'] ?? null, 40),
            'effective_from' => $from,
            'effective_to' => $to !== '' ? $to : null,
            'created_by' => $actorId,
            'now' => date('Y-m-d H:i:s'),
            'now2' => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log('gate.authorization.created', 'pickup_authorization', $id, 'Pickup authorization recorded', [
            'student_id' => $studentId, 'person' => $name, 'relationship' => $relationship,
        ]);

        return ['id' => $id];
    }

    public function revokeAuthorization(int $authorizationId, string $reason, ?int $actorId): void
    {
        $authorization = $this->repo->findAuthorization($authorizationId);
        if ($authorization === null) {
            throw new RuntimeException('authorization_not_found');
        }
        if ((int) $authorization['is_active'] !== 1) {
            throw new RuntimeException('already_revoked');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new RuntimeException('revoke_reason_required');
        }
        if (mb_strlen($reason) > 500) {
            throw new RuntimeException('revoke_reason_too_long');
        }

        $this->repo->revokeAuthorization($authorizationId, $reason, $actorId);
        ActivityLogger::log('gate.authorization.revoked', 'pickup_authorization', $authorizationId, 'Pickup authorization revoked', [
            'reason' => $reason,
        ]);
    }

    public function setRestriction(
        int $studentId,
        bool $restricted,
        ?string $note,
        ?string $from,
        ?string $to,
        ?int $actorId
    ): void {
        $note = $note === null ? null : trim($note);
        if ($restricted) {
            if ($note === null || mb_strlen($note) < 5) {
                throw new RuntimeException('restriction_note_required');
            }
        }
        if ($from !== null && $from !== '' && !$this->isDate($from)) {
            throw new RuntimeException('invalid_effective_from');
        }
        if ($to !== null && $to !== '' && !$this->isDate($to)) {
            throw new RuntimeException('invalid_effective_to');
        }
        if ($from && $to && $to < $from) {
            throw new RuntimeException('invalid_effective_range');
        }

        $this->repo->saveRestriction(
            $studentId,
            $restricted,
            $restricted ? $note : null,
            $from !== '' ? $from : null,
            $to !== '' ? $to : null,
            $actorId
        );
        ActivityLogger::log(
            $restricted ? 'gate.restriction.set' : 'gate.restriction.cleared',
            'student',
            $studentId,
            $restricted ? 'Confidential pickup restriction set' : 'Pickup restriction cleared'
        );
    }

    /**
     * Release a learner at the gate.
     *
     * @param array<string, mixed> $input
     * @return array{id:int,basis:string}
     */
    public function release(
        int $studentId,
        array $input,
        ?int $actorId,
        bool $canOverride,
        int $academicYearId
    ): array {
        $student = $this->repo->findStudent($studentId, $academicYearId);
        if ($student === null) {
            throw new RuntimeException('student_not_found');
        }

        $basis = (string) ($input['basis'] ?? 'authorization');
        if (!in_array($basis, self::BASES, true)) {
            throw new RuntimeException('invalid_basis');
        }
        $reason = $this->nullable($input['reason'] ?? null, 500);
        $notes = $this->nullable($input['notes'] ?? null, 500);
        $today = date('Y-m-d');

        $restriction = $this->repo->restriction($studentId, false);
        if ($restriction !== null
            && (int) $restriction['is_restricted'] === 1
            && $this->restrictionInForce($restriction, $today)
            && $basis !== 'exceptional'
        ) {
            // Deliberately no detail: the gate is told to contact the office.
            throw new RuntimeException('restricted_student');
        }

        if ($this->repo->releasedToday($studentId, $today) && $basis !== 'exceptional') {
            throw new RuntimeException('already_released');
        }

        $authorizationId = null;
        $releasedTo = '';
        $relationship = null;
        $document = null;

        if ($basis === 'authorization') {
            $authorizationId = (int) ($input['authorization_id'] ?? 0);
            $authorization = $this->repo->findAuthorization($authorizationId);
            if ($authorization === null || (int) $authorization['student_id'] !== $studentId) {
                throw new RuntimeException('invalid_authorization');
            }
            if ((int) $authorization['is_active'] !== 1) {
                throw new RuntimeException('revoked_authorization');
            }
            if ((string) $authorization['effective_from'] > $today
                || (!empty($authorization['effective_to']) && (string) $authorization['effective_to'] < $today)) {
                throw new RuntimeException('expired_authorization');
            }
            $releasedTo = (string) $authorization['person_name'];
            $relationship = (string) $authorization['relationship'];
            $document = $authorization['id_document'] ?? null;
        } elseif ($basis === 'guardian') {
            $link = $this->repo->findGuardianLink($studentId, (int) ($input['guardian_id'] ?? 0));
            if ($link === null) {
                throw new RuntimeException('invalid_guardian');
            }
            if ((int) $link['can_pickup'] !== 1) {
                throw new RuntimeException('guardian_not_permitted');
            }
            $releasedTo = (string) $link['full_name'];
            $relationship = (string) $link['relationship'];
        } else {
            if (!$canOverride) {
                throw new RuntimeException('override_forbidden');
            }
            if ($reason === null || mb_strlen($reason) < 10) {
                throw new RuntimeException('override_reason_required');
            }
            $releasedTo = trim((string) ($input['released_to_name'] ?? ''));
            if (mb_strlen($releasedTo) < 3) {
                throw new RuntimeException('released_to_required');
            }
            $relationship = $this->nullable($input['relationship'] ?? null, 60);
            $document = $this->nullable($input['id_document'] ?? null, 60);
        }

        $attendance = $this->repo->attendanceOn($studentId, $today);
        $now = date('Y-m-d H:i:s');

        $id = $this->repo->createDeparture([
            'student_id' => $studentId,
            'academic_year_id' => $academicYearId,
            'attendance_record_id' => $attendance !== null ? (int) $attendance['id'] : null,
            'departed_at' => $now,
            'released_to_name' => $releasedTo,
            'relationship' => $relationship,
            'id_document' => $document,
            'pickup_authorization_id' => $authorizationId,
            'basis' => $basis,
            'reason' => $reason,
            'gate_staff_id' => $actorId,
            'notes' => $notes,
            'created_at' => $now,
        ]);

        ActivityLogger::log('gate.departure.recorded', 'student_departure', $id, 'Learner released at the gate', [
            'student_id' => $studentId, 'basis' => $basis, 'released_to' => $releasedTo,
        ]);

        return ['id' => $id, 'basis' => $basis];
    }

    /**
     * The effective authorizations usable right now, plus expired-but-active
     * ones clearly marked, so the gate sees why a person cannot collect today.
     *
     * @return list<array<string, mixed>>
     */
    public function usableAuthorizations(int $studentId): array
    {
        $today = date('Y-m-d');
        $out = [];
        foreach ($this->repo->authorizations($studentId, false) as $authorization) {
            $from = (string) $authorization['effective_from'];
            $to = $authorization['effective_to'] !== null ? (string) $authorization['effective_to'] : null;
            $state = 'usable';
            if ($from > $today) {
                $state = 'not_yet';
            } elseif ($to !== null && $to < $today) {
                $state = 'expired';
            }
            $authorization['state'] = $state;
            $out[] = $authorization;
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    public function authorizations(int $studentId, bool $includeRevoked = true): array
    {
        return $this->repo->authorizations($studentId, $includeRevoked);
    }

    /** @return array<int, array<string, mixed>> */
    public function guardians(int $studentId): array
    {
        return $this->repo->guardiansFor($studentId);
    }

    public function restriction(int $studentId, bool $includeNote): ?array
    {
        return $this->repo->restriction($studentId, $includeNote);
    }

    public function attendanceOn(int $studentId, string $date): ?array
    {
        return $this->repo->attendanceOn($studentId, $date);
    }

    /** @return array<int, array<string, mixed>> */
    public function departuresOn(string $date): array
    {
        return $this->repo->departuresOn($date);
    }

    /** @return array<int, array<string, mixed>> */
    public function departuresForStudent(int $studentId): array
    {
        return $this->repo->departuresForStudent($studentId);
    }

    private function restrictionInForce(array $restriction, string $today): bool
    {
        $from = $restriction['effective_from'] ?? null;
        $to = $restriction['effective_to'] ?? null;
        if ($from !== null && $from !== '' && (string) $from > $today) {
            return false;
        }
        if ($to !== null && $to !== '' && (string) $to < $today) {
            return false;
        }

        return true;
    }

    private function isDate(string $value): bool
    {
        $value = trim($value);

        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
            && DateTimeImmutable::createFromFormat('Y-m-d', $value) !== false;
    }

    private function nullable(mixed $value, int $max): ?string
    {
        $value = $value === null ? null : trim((string) $value);
        if ($value === null || $value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            throw new RuntimeException('field_too_long');
        }

        return $value;
    }
}
