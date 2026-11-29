<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\FinanceGovernanceRepository;
use RuntimeException;

/**
 * Separation of duties and period locking for the school's money.
 *
 * The rules, and nothing invented:
 *
 *  - The school defines its own dated periods. A payment dated inside a closed
 *    period is refused; a waiver decision inside a closed period is refused.
 *  - The school records each approver's own limit. An approver with no limit
 *    cannot approve a waiver; an amount above the limit is refused.
 *  - A waiver is requested by one officer and decided by another. The requester
 *    is never allowed to decide their own waiver.
 *  - A discount entered while creating an invoice is itself an authorisation:
 *    only a finance approver may enter it, and only within their own limit.
 *  - Approval applies the waiver to the invoice once, under a row lock, and
 *    never beyond the remaining balance.
 *
 * No period, limit or waiver is seeded.
 */
final class FinanceGovernanceService
{
    public function __construct(
        private readonly FinanceGovernanceRepository $repo = new FinanceGovernanceRepository(),
    ) {
    }

    // ------------------------------------------------------------- periods

    public function createPeriod(string $label, string $startsOn, string $endsOn, ?int $actorId): int
    {
        if (!hasPermission('finance.manage')) {
            throw new RuntimeException('forbidden');
        }
        $label = trim($label);
        if (mb_strlen($label) < 3 || mb_strlen($label) > 120) {
            throw new RuntimeException('label_required');
        }
        $startsOn = $this->date($startsOn);
        $endsOn = $this->date($endsOn);
        if ($endsOn < $startsOn) {
            throw new RuntimeException('end_before_start');
        }
        if ($this->repo->overlappingPeriod($startsOn, $endsOn) !== null) {
            throw new RuntimeException('period_overlap');
        }
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }

        $id = $this->repo->createPeriod([
            'label' => $label,
            'starts' => $startsOn,
            'ends' => $endsOn,
            'status' => 'open',
            'actor' => $actorId,
            'now' => date('Y-m-d H:i:s'),
        ]);
        ActivityLogger::log('finance.period_opened', 'finance_period', $id, 'Finance period opened', [
            'label' => $label,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
        ]);

        return $id;
    }

    public function closePeriod(array $period, string $reason, ?int $actorId): void
    {
        if (!hasPermission('finance.approve')) {
            throw new RuntimeException('forbidden');
        }
        $period = $this->repo->findPeriod((int) ($period['id'] ?? 0)) ?? throw new RuntimeException('period_not_found');
        if ((string) $period['status'] !== 'open') {
            throw new RuntimeException('invalid_transition');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw new RuntimeException('reason_required');
        }
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }

        $this->repo->closePeriod((int) $period['id'], $actorId, $reason, date('Y-m-d H:i:s'));
        ActivityLogger::log('finance.period_closed', 'finance_period', (int) $period['id'], 'Finance period closed', [
            'reason' => $reason,
        ]);
    }

    // -------------------------------------------------------------- limits

    public function setLimit(int $userId, string $maxAmount, ?int $actorId): void
    {
        if (!hasPermission('finance.approve')) {
            throw new RuntimeException('forbidden');
        }
        if ($userId <= 0) {
            throw new RuntimeException('user_required');
        }
        $amount = trim($maxAmount);
        if (!is_numeric($amount)) {
            throw new RuntimeException('invalid_amount');
        }
        $value = round((float) $amount, 2);
        if ($value < 0 || $value > 100000000) {
            throw new RuntimeException('invalid_amount');
        }
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }

        $this->repo->upsertLimit($userId, $value, $actorId);
        ActivityLogger::log('finance.limit_set', 'user', $userId, 'Finance approval limit set', [
            'max_amount' => $value,
        ]);
    }

    // ------------------------------------------------------------- waivers

    /** @param array<string,mixed> $invoice */
    public function requestWaiver(array $invoice, string $amount, string $reason, ?int $actorId): int
    {
        if (!hasPermission('finance.manage')) {
            throw new RuntimeException('forbidden');
        }
        $invoiceId = (int) ($invoice['id'] ?? 0);
        if ($invoiceId <= 0) {
            throw new RuntimeException('invoice_not_found');
        }
        if ((string) ($invoice['status'] ?? '') === 'cancelled') {
            throw new RuntimeException('invoice_cancelled');
        }
        $value = $this->amount($amount);
        if ($value <= 0.0) {
            throw new RuntimeException('invalid_amount');
        }
        $remaining = round(
            (float) $invoice['total_amount'] - (float) $invoice['discount_amount'] - (float) $invoice['paid_amount'],
            2
        );
        if ($remaining <= 0.0) {
            throw new RuntimeException('nothing_outstanding');
        }
        if ($value > $remaining + 0.001) {
            throw new RuntimeException('waiver_exceeds_balance');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw new RuntimeException('reason_required');
        }
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }

        $id = $this->repo->createWaiver($invoiceId, $value, $reason, $actorId);
        ActivityLogger::log('finance.waiver_requested', 'finance_waiver', $id, 'Invoice waiver requested', [
            'invoice_id' => $invoiceId,
            'amount' => $value,
        ]);

        return $id;
    }

    public function approveWaiver(array $waiver, ?string $note, ?int $actorId): void
    {
        $this->decide($waiver, true, $note, $actorId);
    }

    public function rejectWaiver(array $waiver, string $note, ?int $actorId): void
    {
        $this->decide($waiver, false, $note, $actorId);
    }

    /**
     * A discount typed while creating an invoice must come from an approver and
     * stay inside that approver's own limit.
     */
    public function authorizeDiscount(string $amount, ?int $actorId): void
    {
        $value = $this->amount($amount);
        if ($value <= 0.0) {
            return;
        }
        if (!hasPermission('finance.approve')) {
            throw new RuntimeException('discount_requires_approval');
        }
        $this->assertWithinLimit($value, $actorId);
    }

    private function decide(array $waiver, bool $approve, ?string $note, ?int $actorId): void
    {
        if (!hasPermission('finance.approve')) {
            throw new RuntimeException('forbidden');
        }
        $waiver = $this->repo->findWaiver((int) ($waiver['id'] ?? 0)) ?? throw new RuntimeException('waiver_not_found');
        if ((string) $waiver['status'] !== 'pending') {
            throw new RuntimeException('invalid_transition');
        }
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
        if ((int) $waiver['requested_by'] === $actorId) {
            throw new RuntimeException('self_approval');
        }
        $amount = (float) $waiver['amount'];
        $this->assertWithinLimit($amount, $actorId);

        if ($this->repo->isDateLocked(date('Y-m-d'))) {
            throw new RuntimeException('period_locked');
        }

        $note = $note === null ? null : trim($note);
        if ($note !== null && mb_strlen($note) > 500) {
            throw new RuntimeException('note_too_long');
        }
        if (!$approve && ($note === null || $note === '')) {
            throw new RuntimeException('rejection_reason_required');
        }

        DbTransaction::run(function () use ($waiver, $approve, $note, $actorId, $amount): void {
            $this->repo->markDecided(
                (int) $waiver['id'],
                $approve ? 'approved' : 'rejected',
                $actorId,
                $note === '' ? null : $note
            );
            if ($approve) {
                $this->repo->applyWaiver((int) $waiver['invoice_id'], $amount);
            }
        });

        ActivityLogger::log(
            $approve ? 'finance.waiver_approved' : 'finance.waiver_rejected',
            'finance_waiver',
            (int) $waiver['id'],
            $approve ? 'Invoice waiver approved' : 'Invoice waiver rejected',
            ['amount' => $amount, 'invoice_id' => (int) $waiver['invoice_id']]
        );
    }

    private function assertWithinLimit(float $amount, ?int $actorId): void
    {
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
        $limit = $this->repo->findLimit($actorId);
        if ($limit === null) {
            throw new RuntimeException('no_limit_configured');
        }
        if ($amount > (float) $limit['max_amount'] + 0.001) {
            throw new RuntimeException('over_limit');
        }
    }

    private function amount(string $value): float
    {
        $value = trim($value);
        if (!is_numeric($value)) {
            throw new RuntimeException('invalid_amount');
        }
        $amount = round((float) $value, 2);
        if ($amount < 0.0) {
            throw new RuntimeException('invalid_amount');
        }

        return $amount;
    }

    private function date(string $value): string
    {
        $value = trim($value);
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new RuntimeException('invalid_date');
        }

        return $value;
    }
}
