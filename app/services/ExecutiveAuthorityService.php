<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ExecutiveDelegationRepository;

/**
 * Effective Executive Office authority for the current request.
 *
 * Role permissions remain the source of ordinary authority. An approved,
 * in-date delegation adds only the permissions in its scope, and only while
 * both memberships are active. Because this is queried live on every
 * protected request, revocation or expiry denies access immediately with no
 * session refresh or background worker.
 */
final class ExecutiveAuthorityService
{
    private const SCOPE_PERMISSIONS = [
        'tasks' => ['executive.tasks.manage', 'executive.tasks.review'],
        'approvals' => ['executive.decisions.view', 'executive.decisions.approve', 'executive.requests.process'],
        'all' => [
            'executive.tasks.manage', 'executive.tasks.review',
            'executive.decisions.view', 'executive.decisions.approve', 'executive.requests.process',
        ],
    ];

    /** @var array<int, array<string, mixed>>|null */
    private ?array $delegations = null;

    public function __construct(
        private readonly ExecutiveDelegationRepository $repo = new ExecutiveDelegationRepository(),
    ) {
    }

    public function can(string $permission): bool
    {
        return hasPermission($permission) || in_array($permission, $this->delegatedPermissions(), true);
    }

    /**
     * The delegation that grants a permission, or null when the authority is
     * the user's own role. Used to attribute approvals and verification.
     *
     * @return array<string, mixed>|null
     */
    public function context(string $permission): ?array
    {
        if (hasPermission($permission)) {
            return null;
        }
        foreach ($this->activeDelegations() as $delegation) {
            if (in_array($permission, self::SCOPE_PERMISSIONS[$delegation['scope']] ?? [], true)) {
                return $delegation;
            }
        }
        return null;
    }

    /** @return string[] */
    public function delegatedPermissions(): array
    {
        $permissions = [];
        foreach ($this->activeDelegations() as $delegation) {
            foreach (self::SCOPE_PERMISSIONS[$delegation['scope']] ?? [] as $permission) {
                $permissions[$permission] = true;
            }
        }
        return array_keys($permissions);
    }

    /** @return array<int, array<string, mixed>> */
    public function activeDelegations(): array
    {
        if ($this->delegations === null) {
            $userId = (int) ($_SESSION['user_id'] ?? 0);
            $this->delegations = $userId > 0 ? $this->repo->activeForUser($userId) : [];
        }
        return $this->delegations;
    }

    /** @return string[] */
    public static function permissionsForScope(string $scope): array
    {
        return self::SCOPE_PERMISSIONS[$scope] ?? [];
    }
}
