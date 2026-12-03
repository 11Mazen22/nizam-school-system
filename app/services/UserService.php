<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\UserRepository;
use RuntimeException;

/**
 * Nizam -- account administration.
 *
 * An account is never created here with an administrator-chosen password.
 * Provisioning from an authoritative person record lives in
 * AccountProvisioningService; this class owns the edits that can safely be
 * made to an existing account (name, username, role, status) and the
 * invariant that at least one active Administrator always remains.
 *
 * Removing a password from the edit path is deliberate: an administrator can
 * correct a person's details, but only the account holder can set a
 * credential. A lost credential is handled by a one-time activation code.
 */
final class UserService
{
    public function __construct(private readonly UserRepository $users = new UserRepository())
    {
    }

    /**
     * Update profile fields. The password is intentionally not a parameter:
     * an administrator must never choose or set another person's password.
     *
     * @throws RuntimeException 'username_taken'|'invalid_role'|'last_admin'
     */
    public function update(int $id, string $username, string $fullName, string $roleCode, ?string $email = null): void
    {
        if ($this->users->usernameExists($username, $id)) {
            throw new RuntimeException('username_taken');
        }
        $roleId = $this->users->roleIdForCode($roleCode);
        if ($roleId === null) {
            throw new RuntimeException('invalid_role');
        }
        if ($roleCode !== 'admin' && $this->wouldRemoveLastAdmin($id)) {
            throw new RuntimeException('last_admin');
        }

        $this->users->update($id, $username, $fullName, $roleId, $email);
        ActivityLogger::log('user.update', 'users', $id, "User '{$username}' updated");
    }

    /** @throws RuntimeException 'last_admin' */
    public function archive(int $id): void
    {
        if ($this->wouldRemoveLastAdmin($id)) {
            throw new RuntimeException('last_admin');
        }
        $this->users->setActive($id, false);
        ActivityLogger::log('user.archive', 'users', $id, null);
    }

    public function restore(int $id): void
    {
        $this->users->setActive($id, true);
        // A re-enabled account must choose a fresh credential before it can
        // reach any other screen. This is a flag, not a password: the holder
        // still chooses the value.
        $this->users->requirePasswordChange($id);
        ActivityLogger::log('user.restore', 'users', $id, 'Account re-enabled; a password change is required');
    }

    /** True only if $id is itself a currently-active Administrator and no OTHER active Administrator exists. */
    private function wouldRemoveLastAdmin(int $id): bool
    {
        $user = $this->users->find($id);
        if ($user === null || $user['role_code'] !== 'admin' || (int) $user['is_active'] !== 1) {
            return false;
        }

        return $this->users->countActiveAdmins(excludingUserId: $id) === 0;
    }
}
