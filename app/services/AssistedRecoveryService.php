<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ActivityLogRepository;
use App\Repositories\UserRepository;
use Throwable;

/**
 * The assisted path: an administrator who is already signed in gives the
 * account holder a one-time code.
 *
 * The administrator never chooses, sees or resets a password. The system
 * mints a code for an existing account; the holder redeems it at /activate
 * and chooses their own password. The code is shown exactly once, for offline
 * hand-over, and only a SHA-256 lookup digest plus password_hash() are stored.
 *
 * The printed Recovery Card remains a separate credential for the case where
 * no administrator is available.
 */
final class AssistedRecoveryService
{
    public function __construct(
        private readonly UserRepository $users = new UserRepository(),
    ) {
    }

    /**
     * Issue a single-use activation or recovery code for an existing account.
     *
     * @return array{status:'ok', code:string, code_prefix:string, purpose:string,
     *               expires_at:string, user_id:int, username:string, full_name:string}
     *     |array{status:'unavailable'|'not_found'|'inactive'|'invalid_purpose'}
     */
    public function issueCode(
        int $userId,
        ?int $actorId = null,
        string $purpose = AccountActivationService::PURPOSE_RECOVERY
    ): array {
        $user = $this->users->find($userId);
        if ($user === null) {
            return ['status' => 'not_found'];
        }
        if ((int) $user['is_active'] !== 1) {
            return ['status' => 'inactive'];
        }

        $result = (new AccountActivationService())->issue($userId, $actorId, $purpose);
        if ($result['status'] !== 'ok') {
            return $result;
        }

        $this->audit('recovery.code_issued', $userId, $actorId, [
            'username' => (string) $user['username'],
            'purpose' => $purpose,
            'code_prefix' => $result['code_prefix'],
        ]);

        return $result + [
            'username' => (string) $user['username'],
            'full_name' => (string) $user['full_name'],
        ];
    }

    /**
     * @return array{status:'ok', key:string, key_prefix:string, expires_at:?string}
     *     |array{status:'unavailable'|'not_found'}
     */
    public function issueCard(int $userId, ?int $actorId = null, ?int $ttlDays = null): array
    {
        $user = $this->users->find($userId);
        if ($user === null) {
            return ['status' => 'not_found'];
        }

        $result = (new RecoveryKeyService())->generateForUser($userId, $actorId, $ttlDays);
        if ($result['status'] === 'ok') {
            $this->audit('recovery.card_issued', $userId, $actorId, [
                'username' => (string) $user['username'],
                'key_prefix' => $result['key_prefix'],
            ]);
        }

        return $result;
    }

    public function revokeCard(int $userId, ?int $actorId = null): bool
    {
        return (new RecoveryKeyService())->revokeForUser($userId, $actorId);
    }

    /** @param array<string,mixed> $metadata */
    private function audit(string $action, int $userId, ?int $actorId, array $metadata): void
    {
        try {
            (new ActivityLogRepository())->insert(
                $actorId,
                $action,
                'users',
                $userId,
                null,
                $metadata,
                (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')
            );
        } catch (Throwable) {
            // The code is already committed; a failed audit row must not turn
            // a successful issue into an error page.
        }
    }
}
