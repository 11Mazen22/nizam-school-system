<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\LoginAttemptRepository;
use PDO;
use Throwable;

/**
 * Member-held recovery codes.
 *
 * A small set of one-time codes a person keeps themselves: ten at a time,
 * each usable once, each bound to one account. The school never sees them and
 * no administrator can retrieve them. They are the ordinary self-service
 * factor; the printed Recovery Card and school-assisted recovery remain the
 * paths when the codes themselves are lost.
 *
 * Only a SHA-256 lookup digest and a password_hash() live in the database.
 * Redemption is one conditional UPDATE, so the same code cannot be spent
 * twice even under concurrent requests.
 */
final class RecoveryCodeService
{
    /** Crockford-style base32: no I, L, O or U. */
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** 16 characters * 5 bits = 80 bits per code. */
    private const CODE_LENGTH = 16;
    private const GROUP_LENGTH = 4;

    public const PREFIX = 'NZC';
    public const SET_SIZE = 10;

    /** A saved set stays usable for one year, then the member generates a new one. */
    public const TTL_DAYS = 365;

    /** Sentinel login_attempts username: ':' cannot appear in a real username. */
    public const THROTTLE_SENTINEL = 'recovery-code:*';
    public const MAX_FAILURES = 5;
    public const FAILURE_WINDOW_MINUTES = 15;

    private static ?bool $available = null;

    public function __construct(
        private readonly ?PDO $db = null,
        private readonly LoginAttemptRepository $attempts = new LoginAttemptRepository(),
    ) {
    }

    public static function available(): bool
    {
        if (self::$available !== null) {
            return self::$available;
        }
        try {
            Database::connection()->query('SELECT 1 FROM account_recovery_codes LIMIT 1');

            return self::$available = true;
        } catch (Throwable) {
            return self::$available = false;
        }
    }

    /**
     * Replace the member's unused codes with a fresh set.
     *
     * @return array{status:'ok', codes:list<string>, batch:string, generated_at:string,
     *               expires_at:string}
     *     |array{status:'unavailable'}
     */
    public function issue(int $userId, ?int $actorId = null): array
    {
        if (!self::available() || $userId <= 0) {
            return ['status' => 'unavailable'];
        }

        $pdo = $this->db ?? Database::connection();
        $batch = bin2hex(random_bytes(16));
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', time() + self::TTL_DAYS * 86400);
        $codes = [];

        DbTransaction::run(function () use ($pdo, $userId, $actorId, $batch, $now, $expiresAt, &$codes): void {
            $revoke = $pdo->prepare(
                'UPDATE account_recovery_codes
                    SET revoked_at = :now
                  WHERE user_id = :user AND used_at IS NULL AND revoked_at IS NULL'
            );
            $revoke->execute(['now' => $now, 'user' => $userId]);

            $insert = $pdo->prepare(
                'INSERT INTO account_recovery_codes
                    (user_id, batch, position, code_digest, created_by, created_at, expires_at)
                 VALUES (:user, :batch, :position, :digest, :by, :now, :expires)'
            );

            for ($i = 1; $i <= self::SET_SIZE; $i++) {
                $plain = self::generate();
                $codes[] = $plain;
                $insert->execute([
                    'user' => $userId,
                    'batch' => $batch,
                    'position' => $i,
                    'digest' => hash('sha256', self::normalize($plain)),
                    'by' => $actorId,
                    'now' => $now,
                    'expires' => $expiresAt,
                ]);
            }
        });

        ActivityLogger::log(
            'account.recovery_codes_generated',
            'users',
            $userId,
            'A new set of ' . self::SET_SIZE . ' recovery codes replaced the previous unused codes'
        );

        return [
            'status' => 'ok',
            'codes' => $codes,
            'batch' => $batch,
            'generated_at' => $now,
            'expires_at' => $expiresAt,
        ];
    }

    /** How many codes the member can still use. */
    public function activeCount(int $userId): int
    {
        if (!self::available()) {
            return 0;
        }
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM account_recovery_codes
              WHERE user_id = :user AND used_at IS NULL AND revoked_at IS NULL
                AND expires_at > :now'
        );
        $stmt->execute(['user' => $userId, 'now' => date('Y-m-d H:i:s')]);

        return (int) $stmt->fetchColumn();
    }

    /** When the current usable set expires, or null when none is usable. */
    public function expiresAt(int $userId): ?string
    {
        if (!self::available()) {
            return null;
        }
        $stmt = Database::connection()->prepare(
            'SELECT MAX(expires_at) FROM account_recovery_codes
              WHERE user_id = :user AND used_at IS NULL AND revoked_at IS NULL
                AND expires_at > :now'
        );
        $stmt->execute(['user' => $userId, 'now' => date('Y-m-d H:i:s')]);
        $value = $stmt->fetchColumn();

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function lastIssuedAt(int $userId): ?string
    {
        if (!self::available()) {
            return null;
        }
        $stmt = Database::connection()->prepare(
            'SELECT MAX(created_at) FROM account_recovery_codes WHERE user_id = :user'
        );
        $stmt->execute(['user' => $userId]);
        $value = $stmt->fetchColumn();

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Spend one code. The UPDATE is the lock: affected rows of 1 is the only
     * way a code is accepted, so a replay or a concurrent second attempt
     * changes nothing.
     *
     * @return array{status:'ok', user_id:int}
     *     |array{status:'invalid'|'throttled'|'unavailable'}
     */
    public function consume(string $code, string $ip): array
    {
        if (!self::available()) {
            return ['status' => 'unavailable'];
        }
        $normalized = self::normalize($code);
        if (!preg_match('/^NZC[0-9A-Z]{16}$/', $normalized)) {
            $this->recordFailure($ip);
            PasswordHasher::burnDummyVerification($normalized);

            return ['status' => 'invalid'];
        }

        if ($this->isThrottled($ip)) {
            return ['status' => 'throttled'];
        }

        $pdo = Database::connection();
        $now = date('Y-m-d H:i:s');
        try {
            $update = $pdo->prepare(
                'UPDATE account_recovery_codes
                    SET used_at = :now, used_ip = :ip
                  WHERE code_digest = :digest AND used_at IS NULL AND revoked_at IS NULL
                    AND expires_at > :current'
            );
            $update->execute([
                'now' => $now,
                'current' => $now,
                'ip' => substr($ip, 0, 45),
                'digest' => hash('sha256', $normalized),
            ]);
        } catch (Throwable) {
            return ['status' => 'unavailable'];
        }

        if ($update->rowCount() !== 1) {
            $this->recordFailure($ip);
            PasswordHasher::burnDummyVerification($normalized);

            return ['status' => 'invalid'];
        }

        $find = $pdo->prepare('SELECT user_id FROM account_recovery_codes WHERE code_digest = :digest LIMIT 1');
        $find->execute(['digest' => hash('sha256', $normalized)]);
        $userId = (int) $find->fetchColumn();

        try {
            $this->attempts->record(self::THROTTLE_SENTINEL, $ip, true);
        } catch (Throwable) {
            // The code is already spent; a throttle-history write failure must
            // not turn a successful redemption into an error for the member.
        }

        ActivityLogger::log('account.recovery_code_used', 'users', $userId, 'A recovery code was redeemed');

        return ['status' => 'ok', 'user_id' => $userId];
    }

    /** Count only guesses against this endpoint, never ordinary login failures. */
    private function isThrottled(string $ip): bool
    {
        $max = (int) SettingsService::get('security.login_max_attempts', self::MAX_FAILURES);
        $minutes = (int) SettingsService::get('security.lockout_minutes', self::FAILURE_WINDOW_MINUTES);
        $max = max(1, $max);
        $minutes = max(1, $minutes);

        return $this->attempts->recentFailedCountForUsernameAndIp(
            self::THROTTLE_SENTINEL,
            $ip,
            $minutes
        ) >= $max;
    }

    private function recordFailure(string $ip): void
    {
        try {
            $this->attempts->record(self::THROTTLE_SENTINEL, $ip, false);
        } catch (Throwable) {
            // Redemption still fails safely; losing the counter only weakens
            // the rate limit, it never accepts a bad code.
        }
    }

    public static function normalize(string $code): string
    {
        return preg_replace('/[^0-9A-Z]/', '', strtoupper(trim($code))) ?? '';
    }

    private static function generate(): string
    {
        $chars = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $chars .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return self::PREFIX . '-' . implode('-', str_split($chars, self::GROUP_LENGTH));
    }
}
