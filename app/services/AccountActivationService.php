<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\LoginAttemptRepository;
use PDOException;
use Throwable;

/**
 * First-time activation and school-assisted recovery, without e-mail.
 *
 * A code is a one-time hand-over credential. It is issued to an administrator
 * who already holds `users.manage`, printed or spoken once, and given to the
 * account holder offline. It is deliberately *not* a password:
 *
 *  - the account holder chooses their own password when redeeming it;
 *  - the administrator never sees or chooses a password;
 *  - only a SHA-256 lookup digest and a password_hash() of the code exist in
 *    the database, never the code itself;
 *  - one active code per (account, purpose), single use, expiring, with a
 *    small attempt counter and an IP throttle;
 *  - redeeming it raises users.session_epoch, ending every other session.
 *
 * No SMTP server, no URL token, no e-mail address is required. That is what
 * makes the same flow work in a disconnected offline installation and on
 * Railway.
 */
final class AccountActivationService
{
    /** Crockford-style base32: no I, L, O or U. */
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** 20 * 5 bits = 100 bits of entropy, comfortably above a guessable code. */
    private const CODE_LENGTH = 20;
    private const GROUP_LENGTH = 4;

    public const PURPOSE_ACTIVATION = 'activation';
    public const PURPOSE_RECOVERY = 'recovery';
    public const PURPOSES = [self::PURPOSE_ACTIVATION, self::PURPOSE_RECOVERY];

    public const PREFIX_ACTIVATION = 'NZA';
    public const PREFIX_RECOVERY = 'NZR';

    public const DEFAULT_ACTIVATION_HOURS = 72;
    public const DEFAULT_RECOVERY_HOURS = 24;

    /** Sentinel login_attempts username: ':' cannot appear in a real username. */
    public const THROTTLE_SENTINEL = 'activation:*';
    public const MAX_FAILURES = 5;
    public const FAILURE_WINDOW_MINUTES = 15;
    public const MAX_TOKEN_ATTEMPTS = 10;

    private static ?bool $available = null;

    public function __construct(
        private readonly LoginAttemptRepository $attempts = new LoginAttemptRepository(),
    ) {
    }

    public static function available(): bool
    {
        if (self::$available !== null) {
            return self::$available;
        }
        try {
            \App\Database::connection()->query('SELECT 1 FROM account_activation_tokens LIMIT 1');

            return self::$available = true;
        } catch (Throwable) {
            return self::$available = false;
        }
    }

    /**
     * Issue (or replace) the single active code for an account and purpose.
     *
     * The plaintext code is returned exactly once, for the response that hands
     * it over. It is never written to a log, a session, a URL or an e-mail.
     *
     * @return array{status:'ok', code:string, code_prefix:string, purpose:string,
     *               expires_at:string, user_id:int}
     *     |array{status:'unavailable'|'not_found'|'invalid_purpose'}
     */
    public function issue(int $userId, ?int $actorId = null, string $purpose = self::PURPOSE_ACTIVATION, ?int $ttlHours = null): array
    {
        if (!self::available()) {
            return ['status' => 'unavailable'];
        }
        if (!in_array($purpose, self::PURPOSES, true)) {
            return ['status' => 'invalid_purpose'];
        }

        $ttl = $ttlHours ?? ($purpose === self::PURPOSE_RECOVERY
            ? self::DEFAULT_RECOVERY_HOURS
            : self::DEFAULT_ACTIVATION_HOURS);
        $ttl = max(1, min(24 * 30, $ttl));
        $expiresAt = time() + $ttl * 3600;

        $pdo = \App\Database::connection();

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $code = self::generateCode($purpose);
            $normalized = self::normalize($code);

            try {
                DbTransaction::run(function () use ($pdo, $userId, $purpose, $normalized, $expiresAt, $actorId): void {
                    $revoke = $pdo->prepare(
                        'UPDATE account_activation_tokens
                            SET active_slot = NULL, revoked_at = :now, revoked_by = :by
                          WHERE user_id = :user AND purpose = :purpose AND active_slot = 1'
                    );
                    $revoke->execute([
                        'now' => self::timestamp(time()),
                        'by' => $actorId,
                        'user' => $userId,
                        'purpose' => $purpose,
                    ]);

                    $insert = $pdo->prepare(
                        'INSERT INTO account_activation_tokens
                            (user_id, purpose, code_prefix, code_digest, code_hash, active_slot,
                             issued_at, expires_at, created_by)
                         VALUES (:user, :purpose, :prefix, :digest, :hash, 1,
                                 :issued, :expires, :by)'
                    );
                    $insert->execute([
                        'user' => $userId,
                        'purpose' => $purpose,
                        'prefix' => self::displayPrefix($normalized),
                        'digest' => hash('sha256', $normalized),
                        'hash' => PasswordHasher::hash($normalized),
                        'issued' => self::timestamp(time()),
                        'expires' => self::timestamp($expiresAt),
                        'by' => $actorId,
                    ]);
                });

                $this->audit('account.' . $purpose . '_code_issued', $userId, $actorId, [
                    'code_prefix' => self::displayPrefix($normalized),
                    'expires_at' => date('Y-m-d H:i:s', $expiresAt),
                ]);

                return [
                    'status' => 'ok',
                    'code' => $code,
                    'code_prefix' => self::displayPrefix($normalized),
                    'purpose' => $purpose,
                    'expires_at' => date('Y-m-d H:i:s', $expiresAt),
                    'user_id' => $userId,
                ];
            } catch (PDOException $e) {
                if (!str_contains($e->getMessage(), 'uq_activation_code_digest')) {
                    throw $e;
                }
            }
        }

        throw new \RuntimeException('Could not allocate an activation code');
    }

    /**
     * Check a code without consuming it, so the page can greet the holder by
     * name before asking for a password.
     *
     * @return array{status:'ok', token_id:int, user_id:int, username:string,
     *               full_name:string, purpose:string, code_prefix:string, expires_at:string}
     *     |array{status:'invalid'|'inactive'|'throttled'|'unavailable'|'expired'}
     */
    public function verify(string $code, string $ip): array
    {
        if (!self::available()) {
            return ['status' => 'unavailable'];
        }

        $normalized = self::normalize($code);
        if (!self::isWellFormed($normalized)) {
            $this->recordFailure($ip);

            return ['status' => 'invalid'];
        }

        if ($this->isThrottled($ip)) {
            return ['status' => 'throttled'];
        }

        $digest = hash('sha256', $normalized);

        try {
            $stmt = \App\Database::connection()->prepare(
                'SELECT t.id AS token_id, t.user_id, t.purpose, t.code_prefix, t.code_hash,
                        t.expires_at, t.active_slot, t.revoked_at, t.used_at, t.attempts,
                        u.username, u.full_name, u.is_active, u.activated_at
                   FROM account_activation_tokens t
                   JOIN users u ON u.id = t.user_id
                  WHERE t.code_digest = :digest
                  LIMIT 1'
            );
            $stmt->execute(['digest' => $digest]);
            $row = $stmt->fetch();
        } catch (Throwable) {
            return ['status' => 'unavailable'];
        }

        if ($row === false) {
            PasswordHasher::burnDummyVerification($normalized);
            $this->recordFailure($ip);

            return ['status' => 'invalid'];
        }

        $valid = (int) $row['active_slot'] === 1
            && $row['revoked_at'] === null
            && $row['used_at'] === null
            && (int) $row['attempts'] < self::MAX_TOKEN_ATTEMPTS
            && strtotime((string) $row['expires_at']) > time()
            && PasswordHasher::verify($normalized, (string) $row['code_hash']);

        if (!$valid) {
            $this->recordFailure($ip);

            return ['status' => strtotime((string) $row['expires_at']) <= time() ? 'expired' : 'invalid'];
        }

        $this->attempts->record(self::THROTTLE_SENTINEL, $ip, true);

        if (dbBool($row['is_active']) !== true) {
            return ['status' => 'inactive'];
        }

        return [
            'status' => 'ok',
            'token_id' => (int) $row['token_id'],
            'user_id' => (int) $row['user_id'],
            'username' => (string) $row['username'],
            'full_name' => (string) $row['full_name'],
            'purpose' => (string) $row['purpose'],
            'code_prefix' => (string) $row['code_prefix'],
            'expires_at' => (string) $row['expires_at'],
        ];
    }

    /**
     * Consume the code and let the account holder choose a password.
     *
     * @return array{status:'ok', user_id:int, username:string, full_name:string,
     *               purpose:string}
     *     |array{status:string, error?:string}
     */
    public function redeem(string $code, string $password, string $confirm, string $ip): array
    {
        $verified = $this->verify($code, $ip);
        if ($verified['status'] !== 'ok') {
            return $verified;
        }

        $pdo = \App\Database::connection();
        $userId = (int) $verified['user_id'];

        $currentHash = null;
        try {
            $hashStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
            $hashStmt->execute(['id' => $userId]);
            $currentHash = $hashStmt->fetchColumn();
        } catch (Throwable) {
            $currentHash = null;
        }

        $policyError = PasswordPolicyService::validate(
            $password,
            $confirm,
            (string) $verified['username'],
            (string) $verified['full_name'],
            is_string($currentHash) ? $currentHash : null
        );
        if ($policyError !== null) {
            return ['status' => 'password_rejected', 'error' => $policyError];
        }

        $normalized = self::normalize($code);
        $digest = hash('sha256', $normalized);
        $now = self::timestamp(time());

        $outcome = DbTransaction::run(function () use ($pdo, $digest, $userId, $normalized, $password, $now, $ip): array {
                $lock = $pdo->prepare(
                    'SELECT id, code_hash, expires_at, active_slot, revoked_at, used_at, attempts
                       FROM account_activation_tokens
                      WHERE code_digest = :digest AND user_id = :user
                      FOR UPDATE'
                );
                $lock->execute(['digest' => $digest, 'user' => $userId]);
                $row = $lock->fetch();

                if ($row === false
                    || (int) $row['active_slot'] !== 1
                    || $row['revoked_at'] !== null
                    || $row['used_at'] !== null
                    || (int) $row['attempts'] >= self::MAX_TOKEN_ATTEMPTS
                    || strtotime((string) $row['expires_at']) <= time()
                    || !PasswordHasher::verify($normalized, (string) $row['code_hash'])) {
                    return ['status' => 'invalid'];
                }

                $update = $pdo->prepare(
                    'UPDATE users
                        SET password_hash = :hash,
                            activated_at = COALESCE(activated_at, :now),
                            must_change_password = ' . self::falseLiteral($pdo) . ',
                            failed_attempts = 0,
                            locked_until = NULL,
                            session_epoch = session_epoch + 1
                      WHERE id = :id AND is_active = 1'
                );
                $update->execute([
                    'hash' => PasswordHasher::hash($password),
                    'now' => $now,
                    'id' => $userId,
                ]);
                if ($update->rowCount() !== 1) {
                    return ['status' => 'inactive'];
                }

                $consume = $pdo->prepare(
                    'UPDATE account_activation_tokens
                        SET active_slot = NULL, used_at = :now, used_ip = :ip,
                            attempts = attempts + 1
                      WHERE id = :id AND active_slot = 1'
                );
                $consume->execute([
                    'now' => $now,
                    'ip' => $ip,
                    'id' => (int) $row['id'],
                ]);
                if ($consume->rowCount() !== 1) {
                    return ['status' => 'invalid'];
                }

                return ['status' => 'ok'];
        });

        if ($outcome['status'] !== 'ok') {
            return $outcome;
        }

        $this->audit('account.' . $verified['purpose'] . '_completed', $userId, null, [
            'code_prefix' => $verified['code_prefix'],
            'ip' => $ip,
        ]);

        return [
            'status' => 'ok',
            'user_id' => $userId,
            'username' => $verified['username'],
            'full_name' => $verified['full_name'],
            'purpose' => $verified['purpose'],
        ];
    }

    public function revoke(int $userId, string $purpose = self::PURPOSE_ACTIVATION, ?int $actorId = null): void
    {
        if (!self::available()) {
            return;
        }
        $stmt = \App\Database::connection()->prepare(
            'UPDATE account_activation_tokens
                SET active_slot = NULL, revoked_at = :now, revoked_by = :by
              WHERE user_id = :user AND purpose = :purpose AND active_slot = 1'
        );
        $stmt->execute([
            'now' => self::timestamp(time()),
            'by' => $actorId,
            'user' => $userId,
            'purpose' => $purpose,
        ]);
    }

    /**
     * Revoke every active one-time code for an account, whatever its purpose.
     *
     * A completed password reset must invalidate both an unused activation
     * slip and any outstanding recovery authorization, so neither can be
     * replayed against the newly chosen password.
     */
    public function revokeAll(int $userId, ?int $actorId = null): void
    {
        foreach (self::PURPOSES as $purpose) {
            $this->revoke($userId, $purpose, $actorId);
        }
    }

    /** The single active code row for an account, without its secret. */
    public function activeFor(int $userId, string $purpose = self::PURPOSE_ACTIVATION): ?array
    {
        if (!self::available()) {
            return null;
        }
        $stmt = \App\Database::connection()->prepare(
            'SELECT id, purpose, code_prefix, issued_at, expires_at, attempts
               FROM account_activation_tokens
              WHERE user_id = :user AND purpose = :purpose AND active_slot = 1
                AND used_at IS NULL AND revoked_at IS NULL
              LIMIT 1'
        );
        $stmt->execute(['user' => $userId, 'purpose' => $purpose]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    // ---------------------------------------------------------------- shapes

    public static function normalize(string $code): string
    {
        $value = strtoupper(trim($code));
        $value = (string) preg_replace('/[^A-Z0-9]+/', '', $value);

        return strtr($value, ['O' => '0', 'I' => '1', 'L' => '1', 'U' => 'V']);
    }

    public static function format(string $normalized): string
    {
        $prefix = substr($normalized, 0, 3);
        $payload = substr($normalized, 3);

        return $payload === ''
            ? $prefix
            : $prefix . '-' . implode('-', str_split($payload, self::GROUP_LENGTH));
    }

    public static function isWellFormed(string $normalized): bool
    {
        if (!preg_match('/^(NZA|NZR)[0-9A-Z]{' . self::CODE_LENGTH . '}$/', $normalized)) {
            return false;
        }

        return strspn(substr($normalized, 3), self::ALPHABET) === self::CODE_LENGTH;
    }

    /** Loose routing check for a field that may hold a different credential. */
    public static function looksLikeCode(string $value): bool
    {
        $normalized = self::normalize($value);

        return str_starts_with($normalized, 'NZA') || str_starts_with($normalized, 'NZR');
    }

    public static function generateCode(string $purpose = self::PURPOSE_ACTIVATION): string
    {
        $prefix = $purpose === self::PURPOSE_RECOVERY ? self::PREFIX_RECOVERY : self::PREFIX_ACTIVATION;
        $max = strlen(self::ALPHABET) - 1;
        $payload = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $payload .= self::ALPHABET[random_int(0, $max)];
        }

        return self::format($prefix . $payload);
    }

    private static function displayPrefix(string $normalized): string
    {
        return substr($normalized, 0, 3) . '-' . substr($normalized, 3, 4);
    }

    // ------------------------------------------------------------- throttle

    private function isThrottled(string $ip): bool
    {
        return $this->attempts->recentFailedCountForUsernameAndIp(
            self::THROTTLE_SENTINEL,
            $ip,
            self::FAILURE_WINDOW_MINUTES
        ) >= self::MAX_FAILURES;
    }

    private function recordFailure(string $ip): void
    {
        try {
            $this->attempts->record(self::THROTTLE_SENTINEL, $ip, false);
        } catch (Throwable) {
            // Throttle bookkeeping must never make the page fatal.
        }
    }

    private static function timestamp(int $unix): string
    {
        return date('Y-m-d H:i:s', $unix);
    }

    private static function falseLiteral(\PDO $pdo): string
    {
        return $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'FALSE' : '0';
    }

    /** @param array<string,mixed> $metadata */
    private function audit(string $action, int $userId, ?int $actorId, array $metadata): void
    {
        try {
            (new \App\Repositories\ActivityLogRepository())->insert(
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
            // a successful issue/redeem into an error page.
        }
    }
}
