<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ActivityLogRepository;
use App\Repositories\UserRepository;
use Throwable;

/**
 * The assisted path: an administrator who is already signed in gives a
 * colleague a one-time temporary password.
 *
 * The temporary password is deliberately readable and typeable (no
 * ambiguous characters) because it will be spoken over the phone or written
 * on a slip of paper. It is shown exactly once; the account must replace it
 * before it can reach any other screen, and every existing session for that
 * account is signed out at the same moment.
 *
 * This is not a recovery *secret*: it is a credential, so it is never stored
 * in plaintext, never logged, and never placed in a URL.
 */
final class AssistedRecoveryService
{
    /** No I, L, O, U; grouped for reading aloud. */
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    private const GROUPS = 4;
    private const GROUP_LENGTH = 4;

    public function __construct(
        private readonly UserRepository $users = new UserRepository(),
    ) {
    }

    /**
     * @return array{status:'ok', password:string, username:string, full_name:string, user_id:int}
     *     |array{status:'not_found'|'inactive'}
     */
    public function issueTemporaryPassword(int $userId, ?int $actorId = null): array
    {
        $user = $this->users->find($userId);
        if ($user === null) {
            return ['status' => 'not_found'];
        }
        if ((int) $user['is_active'] !== 1) {
            return ['status' => 'inactive'];
        }

        $password = self::temporaryPassword();
        $this->users->replacePassword($userId, password_hash($password, PASSWORD_BCRYPT), true);
        $this->users->unlock($userId);

        $this->audit('recovery.admin_reset', $userId, $actorId, [
            'username' => (string) $user['username'],
        ]);

        return [
            'status' => 'ok',
            'password' => $password,
            'username' => (string) $user['username'],
            'full_name' => (string) $user['full_name'],
            'user_id' => $userId,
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

    /**
     * A temporary password with ~80 bits of entropy, in five readable groups.
     * Example: NZT-7K2P-9QRS-4M6X-8V3B
     */
    public static function temporaryPassword(): string
    {
        $bytes = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < self::GROUPS * self::GROUP_LENGTH; $i++) {
            $bytes .= self::ALPHABET[random_int(0, $max)];
        }

        return 'NZT-' . implode('-', str_split($bytes, self::GROUP_LENGTH));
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
            // The credential change is already committed; a failed audit row
            // must not turn a successful reset into an error page.
        }
    }
}
