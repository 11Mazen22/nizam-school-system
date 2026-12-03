<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PersonAccountLinkRepository;
use App\Repositories\UserRepository;
use RuntimeException;

/**
 * Provision a school account from an authoritative person record.
 *
 * This is the only path that creates a new school login. There is no public
 * registration and no free-text account creation:
 *
 *   person record (teacher / student / guardian)
 *        + explicit role selected by an authorised administrator
 *        + an explicit, auditable identity link
 *        = one pending account with a single-use activation code.
 *
 * The administrator never supplies a password. The account is created with a
 * random, unguessable placeholder hash and `activated_at = NULL`; it cannot
 * sign in until the holder redeems the code and chooses a password.
 *
 * Role assignment is checked again here, server-side. A student record can
 * only receive the `student` role and a guardian record only `parent`; a
 * teacher may receive a staff role, but never the platform-operator role.
 */
final class AccountProvisioningService
{
    private const PLATFORM_ROLE = 'platform_admin';
    private const USERNAME_PATTERN = '/^[a-zA-Z0-9_.\-]{3,50}$/';

    public function __construct(
        private readonly UserRepository $users = new UserRepository(),
        private readonly PersonAccountLinkRepository $links = new PersonAccountLinkRepository(),
        private readonly IdentityLinkService $identity = new IdentityLinkService(),
        private readonly AccountActivationService $activation = new AccountActivationService(),
    ) {
    }

    /**
     * @return array{status:'ok', user_id:int, username:string, full_name:string,
     *               person_type:string, role_code:string, code:string,
     *               code_prefix:string, expires_at:string}
     * @throws RuntimeException with a stable code on refusal
     */
    public function provision(
        string $personType,
        int $personId,
        string $roleCode,
        ?string $username,
        ?string $email,
        int $actorId,
        bool $issueCode = true
    ): array {
        if (!in_array($personType, IdentityLinkService::TYPES, true)) {
            throw new RuntimeException('invalid_person_type');
        }

        $schoolId = TenantContext::schoolId();
        if ($schoolId === null) {
            throw new RuntimeException('tenant_required');
        }

        $person = $this->links->personLoginDetails($personType, $personId, $schoolId);
        if ($person === null) {
            throw new RuntimeException('person_not_found');
        }
        if (($person['status'] ?? 'active') !== 'active') {
            throw new RuntimeException('person_inactive');
        }

        $roleId = $this->users->roleIdForCode($roleCode);
        if ($roleId === null) {
            throw new RuntimeException('invalid_role');
        }
        if ($roleCode === self::PLATFORM_ROLE) {
            throw new RuntimeException('invalid_role');
        }
        $this->assertRoleMatchesPerson($personType, $roleCode);

        if ($this->links->activeForPerson($personType, $personId) !== null) {
            throw new RuntimeException('person_already_linked');
        }

        $username = trim((string) ($username ?? ''));
        if ($username === '') {
            $username = (string) $person['login_code'];
        }
        if (!preg_match(self::USERNAME_PATTERN, $username)) {
            throw new RuntimeException('username_format');
        }
        if ($this->users->usernameExists($username)) {
            throw new RuntimeException('username_taken');
        }

        $email = $email !== null && trim($email) !== '' ? trim($email) : $person['email'];
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('email_format');
        }

        // A random placeholder the holder will replace on activation. It is
        // never displayed, logged or returned, so it is not a credential.
        $placeholder = PasswordHasher::hash(bin2hex(random_bytes(32)));

        $userId = DbTransaction::run(function () use (
            $username,
            $placeholder,
            $person,
            $roleId,
            $email,
            $personType,
            $personId,
            $actorId
        ): int {
            $userId = $this->users->create(
                $username,
                $placeholder,
                (string) $person['full_name'],
                $roleId,
                $email,
                null,
                true
            );

            $at = date('Y-m-d H:i:s');
            $linkId = $this->links->create($userId, $personType, $personId, $actorId, $at);
            $this->links->appendEvent(
                $linkId,
                'linked',
                $actorId,
                'Account provisioned from the authoritative person record',
                $at
            );

            return $userId;
        });

        ActivityLogger::log(
            'user.provisioned',
            'users',
            $userId,
            "Account '{$username}' provisioned from {$personType} record #{$personId}"
        );

        $code = $issueCode
            ? $this->activation->issue($userId, $actorId, AccountActivationService::PURPOSE_ACTIVATION)
            : ['status' => 'unavailable'];
        if ($code['status'] !== 'ok') {
            // The account and its link are valid; only the one-time code could
            // not be minted. The caller can reissue it from the account list.
            return [
                'status' => 'ok',
                'user_id' => $userId,
                'username' => $username,
                'full_name' => (string) $person['full_name'],
                'person_type' => $personType,
                'role_code' => $roleCode,
                'code' => '',
                'code_prefix' => '',
                'expires_at' => '',
            ];
        }

        return [
            'status' => 'ok',
            'user_id' => $userId,
            'username' => $username,
            'full_name' => (string) $person['full_name'],
            'person_type' => $personType,
            'role_code' => $roleCode,
            'code' => $code['code'],
            'code_prefix' => $code['code_prefix'],
            'expires_at' => $code['expires_at'],
        ];
    }

    /**
     * Reissue a first-time activation or recovery code for an existing
     * account. The code is returned once; it is never stored in plaintext.
     *
     * @return array{status:'ok', code:string, code_prefix:string, expires_at:string}
     *     |array{status:string}
     */
    public function reissue(int $userId, int $actorId, string $purpose = AccountActivationService::PURPOSE_RECOVERY): array
    {
        $user = $this->users->find($userId);
        if ($user === null) {
            return ['status' => 'not_found'];
        }
        if ((int) $user['is_active'] !== 1) {
            return ['status' => 'inactive'];
        }

        $result = $this->activation->issue($userId, $actorId, $purpose);
        if ($result['status'] === 'ok') {
            ActivityLogger::log(
                'account.code_reissued',
                'users',
                $userId,
                "A one-time {$purpose} code was issued for '{$user['username']}'"
            );
        }

        return $result;
    }

    /** A student record only ever gets the learner role; a guardian only the parent role. */
    private function assertRoleMatchesPerson(string $personType, string $roleCode): void
    {
        if ($personType === 'student' && $roleCode !== 'student') {
            throw new RuntimeException('role_person_mismatch');
        }
        if ($personType === 'guardian' && $roleCode !== 'parent') {
            throw new RuntimeException('role_person_mismatch');
        }
        if ($personType === 'teacher' && in_array($roleCode, ['student', 'parent'], true)) {
            throw new RuntimeException('role_person_mismatch');
        }
    }
}
