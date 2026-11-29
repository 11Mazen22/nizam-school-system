<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\RetentionRepository;
use RuntimeException;

/**
 * Retention policy, legal hold and disposal.
 *
 * What this service refuses to do is as important as what it does:
 *
 *  - It never supplies a retention period. The school states the value, the
 *    unit and the written basis; without all three there is no policy.
 *  - It never disposes of academic, financial, HR or audit records. Only the
 *    transient technical classes named in RetentionRepository::DISPOSABLE can
 *    be reached, and the cutoff always comes from the school's own policy.
 *  - A legal hold covering the class stops both preparing and executing a
 *    disposal. A hold on "all classes" covers every class.
 *  - One officer prepares a disposal and a different officer approves it. The
 *    approver executes inside a locked transaction and the number actually
 *    removed is written down.
 */
final class RetentionService
{
    public const UNITS = ['days', 'months', 'years'];

    public function __construct(
        private readonly RetentionRepository $repo = new RetentionRepository(),
    ) {
    }

    /** @return array<string, array{table: string, date: string}> */
    public static function domains(): array
    {
        return RetentionRepository::DISPOSABLE;
    }

    public function createPolicy(
        string $domain,
        string $label,
        string $value,
        string $unit,
        string $basis,
        ?int $actorId
    ): int {
        $this->requireManage();
        if (!isset(RetentionRepository::DISPOSABLE[$domain])) {
            throw new RuntimeException('invalid_domain');
        }
        $label = trim($label);
        if (mb_strlen($label) < 3 || mb_strlen($label) > 120) {
            throw new RuntimeException('label_required');
        }
        $value = trim($value);
        if ($value === '' || !ctype_digit($value)) {
            throw new RuntimeException('invalid_retention');
        }
        $retention = (int) $value;
        if ($retention < 1 || $retention > 6000) {
            throw new RuntimeException('invalid_retention');
        }
        if (!in_array($unit, self::UNITS, true)) {
            throw new RuntimeException('invalid_unit');
        }
        $basis = trim($basis);
        if (mb_strlen($basis) < 5 || mb_strlen($basis) > 500) {
            throw new RuntimeException('basis_required');
        }
        $this->requireActor($actorId);
        if ($this->repo->findPolicyByDomain($domain) !== null) {
            throw new RuntimeException('domain_exists');
        }

        $id = $this->repo->createPolicy([
            'domain' => $domain,
            'label' => $label,
            'value' => $retention,
            'unit' => $unit,
            'basis' => $basis,
            'status' => 'active',
            'actor' => $actorId,
            'now' => $this->now(),
        ]);
        ActivityLogger::log('records.policy_created', 'retention_policy', $id, 'Retention policy recorded', [
            'domain' => $domain,
            'retention' => $retention . ' ' . $unit,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $policy */
    public function retirePolicy(array $policy, string $reason, ?int $actorId): void
    {
        $this->requireManage();
        $policy = $this->repo->findPolicy((int) ($policy['id'] ?? 0)) ?? throw new RuntimeException('policy_not_found');
        if ((string) $policy['status'] !== 'active') {
            throw new RuntimeException('invalid_transition');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw new RuntimeException('reason_required');
        }
        $this->requireActor($actorId);
        if ($this->repo->pendingForPolicy((int) $policy['id']) !== null) {
            throw new RuntimeException('pending_disposition');
        }

        $this->repo->retirePolicy((int) $policy['id'], $actorId, $reason, $this->now());
        ActivityLogger::log('records.policy_retired', 'retention_policy', (int) $policy['id'], 'Retention policy retired', [
            'reason' => $reason,
        ]);
    }

    public function placeHold(?string $domain, string $reason, string $authority, ?int $actorId): int
    {
        $this->requireManage();
        $domain = $domain === null ? '' : trim($domain);
        if ($domain === '' || $domain === 'all') {
            $domain = null;
        } elseif (!isset(RetentionRepository::DISPOSABLE[$domain])) {
            throw new RuntimeException('invalid_domain');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw new RuntimeException('reason_required');
        }
        $authority = trim($authority);
        if (mb_strlen($authority) > 200) {
            throw new RuntimeException('authority_too_long');
        }
        $this->requireActor($actorId);

        $duplicate = $domain === null
            ? $this->repo->anyActiveHold()
            : $this->repo->activeHoldCovering($domain);
        if ($duplicate !== null) {
            throw new RuntimeException('hold_exists');
        }

        $id = $this->repo->placeHold($domain === '' ? null : $domain, $reason, $authority === '' ? null : $authority, $actorId, $this->now());
        ActivityLogger::log('records.hold_placed', 'legal_hold', $id, 'Legal hold placed', [
            'domain' => $domain,
            'authority' => $authority,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $hold */
    public function releaseHold(array $hold, string $reason, ?int $actorId): void
    {
        $this->requireManage();
        $hold = $this->repo->findHold((int) ($hold['id'] ?? 0)) ?? throw new RuntimeException('hold_not_found');
        if ((string) $hold['status'] !== 'active') {
            throw new RuntimeException('invalid_transition');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw new RuntimeException('reason_required');
        }
        $this->requireActor($actorId);

        $this->repo->releaseHold((int) $hold['id'], $actorId, $reason, $this->now());
        ActivityLogger::log('records.hold_released', 'legal_hold', (int) $hold['id'], 'Legal hold released', [
            'reason' => $reason,
        ]);
    }

    /** @param array<string,mixed> $policy */
    public function prepareDisposition(array $policy, ?int $actorId): int
    {
        $this->requireManage();
        $policy = $this->repo->findPolicy((int) ($policy['id'] ?? 0)) ?? throw new RuntimeException('policy_not_found');
        if ((string) $policy['status'] !== 'active') {
            throw new RuntimeException('invalid_transition');
        }
        $this->requireActor($actorId);
        $domain = (string) $policy['domain'];
        if ($this->repo->activeHoldCovering($domain) !== null) {
            throw new RuntimeException('legal_hold');
        }
        if ($this->repo->pendingForPolicy((int) $policy['id']) !== null) {
            throw new RuntimeException('pending_exists');
        }

        $cutoff = $this->cutoffFor($policy);
        $count = $this->repo->countOlderThan($domain, $cutoff);
        if ($count <= 0) {
            throw new RuntimeException('nothing_eligible');
        }

        $id = $this->repo->createDisposition((int) $policy['id'], $domain, $cutoff, $count, $actorId, $this->now());
        ActivityLogger::log('records.disposal_prepared', 'retention_disposition', $id, 'Retention disposal prepared', [
            'domain' => $domain,
            'cutoff' => $cutoff,
            'eligible' => $count,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $disposition */
    public function approveDisposition(array $disposition, ?string $note, ?int $actorId): void
    {
        $this->requireApprove();
        $disposition = $this->repo->findDisposition((int) ($disposition['id'] ?? 0))
            ?? throw new RuntimeException('disposition_not_found');
        if ((string) $disposition['status'] !== 'pending') {
            throw new RuntimeException('invalid_transition');
        }
        $this->requireActor($actorId);
        if ((int) $disposition['requested_by'] === $actorId) {
            throw new RuntimeException('self_approval');
        }
        $note = $note === null ? null : trim($note);
        if ($note !== null && mb_strlen($note) > 500) {
            throw new RuntimeException('note_too_long');
        }

        $domain = (string) $disposition['domain'];
        $cutoff = (string) $disposition['cutoff_date'];
        $disposed = DbTransaction::run(function () use ($disposition, $domain, $cutoff, $actorId, $note): int {
            $locked = $this->repo->lockDisposition((int) $disposition['id']);
            if ($locked === null) {
                throw new RuntimeException('disposition_not_found');
            }
            if ((string) $locked['status'] !== 'pending') {
                throw new RuntimeException('invalid_transition');
            }
            if ($this->repo->activeHoldCovering($domain) !== null) {
                throw new RuntimeException('legal_hold');
            }
            $removed = $this->repo->deleteOlderThan($domain, $cutoff);
            if ($removed <= 0) {
                throw new RuntimeException('nothing_eligible');
            }
            $this->repo->markCompleted(
                (int) $locked['id'],
                $actorId,
                $note === '' ? null : $note,
                $removed,
                $this->now()
            );

            return $removed;
        });

        ActivityLogger::log('records.disposed', 'retention_disposition', (int) $disposition['id'], 'Retention disposal executed', [
            'domain' => $domain,
            'cutoff' => $cutoff,
            'disposed' => $disposed,
        ]);
    }

    /** @param array<string,mixed> $disposition */
    public function rejectDisposition(array $disposition, string $note, ?int $actorId): void
    {
        $this->requireApprove();
        $disposition = $this->repo->findDisposition((int) ($disposition['id'] ?? 0))
            ?? throw new RuntimeException('disposition_not_found');
        if ((string) $disposition['status'] !== 'pending') {
            throw new RuntimeException('invalid_transition');
        }
        $this->requireActor($actorId);
        if ((int) $disposition['requested_by'] === $actorId) {
            throw new RuntimeException('self_approval');
        }
        $note = trim($note);
        if (mb_strlen($note) < 5 || mb_strlen($note) > 500) {
            throw new RuntimeException('rejection_reason_required');
        }

        $this->repo->markRejected((int) $disposition['id'], $actorId, $note, $this->now());
        ActivityLogger::log('records.disposal_rejected', 'retention_disposition', (int) $disposition['id'], 'Retention disposal rejected', [
            'reason' => $note,
        ]);
    }

    /** @param array<string,mixed> $policy */
    public function cutoffFor(array $policy): string
    {
        $value = (int) $policy['retention_value'];
        $unit = (string) $policy['retention_unit'];
        if ($value < 1 || !in_array($unit, self::UNITS, true)) {
            throw new RuntimeException('invalid_retention');
        }
        $timestamp = strtotime('-' . $value . ' ' . $unit);
        if ($timestamp === false) {
            throw new RuntimeException('invalid_retention');
        }

        return date('Y-m-d', $timestamp);
    }

    private function requireManage(): void
    {
        if (!hasPermission('records.manage')) {
            throw new RuntimeException('forbidden');
        }
    }

    private function requireApprove(): void
    {
        if (!hasPermission('records.approve')) {
            throw new RuntimeException('forbidden');
        }
    }

    private function requireActor(?int $actorId): void
    {
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
