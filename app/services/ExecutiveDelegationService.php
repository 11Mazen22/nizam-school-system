<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ExecutiveDelegationRepository;
use App\Repositories\ExecutiveRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Delegated executive authority.
 *
 * A delegation can never exceed the delegator's own role authority: every
 * permission in the chosen scope is checked against the delegator's account
 * before the row is written. The authority service then evaluates the
 * delegation live on every request, so revocation or the end date closes
 * access immediately.
 */
final class ExecutiveDelegationService
{
    public const SCOPES = ['tasks', 'approvals', 'all'];

    public function __construct(
        private readonly ExecutiveDelegationRepository $repo = new ExecutiveDelegationRepository(),
        private readonly ExecutiveRepository $org = new ExecutiveRepository(),
        private readonly UserRepository $users = new UserRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
        private readonly ExecutiveAuthorityService $authority = new ExecutiveAuthorityService(),
    ) {
    }

    public function canManage(): bool
    {
        return $this->executive->can('executive.delegations.manage');
    }

    /** @return array<int, array<string, mixed>> */
    public function visible(): array
    {
        if ($this->canManage()) {
            return $this->repo->all();
        }
        return $this->repo->all(null, $this->executive->userId());
    }

    public function create(array $input): int
    {
        if (!$this->canManage()) {
            throw new RuntimeException('forbidden');
        }
        $delegatorId = (int) ($input['delegator_membership_id'] ?? 0);
        $delegateId = (int) ($input['delegate_membership_id'] ?? 0);
        $scope = (string) ($input['scope'] ?? 'tasks');
        $startsOn = trim((string) ($input['starts_on'] ?? ''));
        $endsOn = trim((string) ($input['ends_on'] ?? ''));
        if (!in_array($scope, self::SCOPES, true) || $delegatorId <= 0 || $delegateId <= 0 || $delegatorId === $delegateId) {
            throw new RuntimeException('validation');
        }

        $delegator = $this->org->membership($delegatorId);
        $delegate = $this->org->membership($delegateId);
        if ($delegator === null || $delegate === null
            || $delegator['status'] !== 'active' || $delegate['status'] !== 'active'
            || empty($delegator['user_id']) || empty($delegate['user_id'])) {
            throw new RuntimeException('validation');
        }

        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $startsOn);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $endsOn);
        $today = new DateTimeImmutable('today');
        if ($start === false || $end === false || $end < $start || $start < $today || $start->diff($end)->days > 366) {
            throw new RuntimeException('validation');
        }

        // The authority being delegated must already belong to the delegator.
        $delegatorPermissions = $this->users->permissionCodesFor((int) $delegator['user_id']);
        foreach (ExecutiveAuthorityService::permissionsForScope($scope) as $permission) {
            if (!in_array($permission, $delegatorPermissions, true)) {
                throw new RuntimeException('forbidden');
            }
        }

        if ($this->repo->hasOverlap($delegateId, $scope, $start->format('Y-m-d'), $end->format('Y-m-d'))) {
            throw new RuntimeException('duplicate');
        }

        $id = $this->repo->create([
            'delegator' => $delegatorId,
            'delegate' => $delegateId,
            'scope' => $scope,
            'starts' => $start->format('Y-m-d'),
            'ends' => $end->format('Y-m-d'),
            'status' => $start <= $today ? 'active' : 'pending',
            'reason' => trim((string) ($input['reason'] ?? '')) ?: null,
            'created_by' => $this->executive->userId(),
            'approved_by' => $this->executive->userId(),
            'approved_at' => date('Y-m-d H:i:s'),
        ]);
        ActivityLogger::log('executive.delegation.created', 'executive_delegation', $id, 'Executive authority delegated', [
            'delegator_membership_id' => $delegatorId,
            'delegate_membership_id' => $delegateId,
            'scope' => $scope,
            'starts_on' => $start->format('Y-m-d'),
            'ends_on' => $end->format('Y-m-d'),
        ]);
        $this->executive->notifyMembership(
            $delegateId,
            'Executive authority delegated to you',
            'تم تفويض صلاحية تنفيذية إليك',
            'You may act within the ' . $scope . ' scope from ' . $start->format('Y-m-d') . ' to ' . $end->format('Y-m-d') . '.',
            'يمكنك العمل ضمن نطاق ' . $scope . ' من ' . $start->format('Y-m-d') . ' حتى ' . $end->format('Y-m-d') . '.',
            '/executive/delegations'
        );
        return $id;
    }

    public function revoke(int $id, string $reason): void
    {
        if (!$this->canManage()) {
            throw new RuntimeException('forbidden');
        }
        $delegation = $this->repo->find($id);
        if ($delegation === null) {
            throw new RuntimeException('not_found');
        }
        if ($delegation['status'] === 'revoked') {
            throw new RuntimeException('invalid_transition');
        }
        if (trim($reason) === '') {
            throw new RuntimeException('reason_required');
        }
        $this->repo->revoke($id, $this->executive->userId(), trim($reason));
        ActivityLogger::log('executive.delegation.revoked', 'executive_delegation', $id, 'Executive delegation revoked', [
            'reason' => $reason,
        ]);
        $this->executive->notifyMembership(
            (int) $delegation['delegate_membership_id'],
            'Executive delegation revoked',
            'تم إلغاء التفويض التنفيذي',
            'Your delegated authority ended on ' . date('Y-m-d') . '.',
            'انتهت صلاحيتك المفوضة في ' . date('Y-m-d') . '.',
            '/executive/delegations',
            'high'
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function active(): array
    {
        return $this->authority->activeDelegations();
    }

    public static function statusKey(string $status): string
    {
        return 'executive.delegations.status.' . $status;
    }

    public static function scopeKey(string $scope): string
    {
        return 'executive.delegations.scope.' . $scope;
    }
}
