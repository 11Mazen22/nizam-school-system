<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\LoginAttemptRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use Throwable;

/**
 * Printed Recovery Cards.
 *
 * A card is a physical credential the school manager keeps in a drawer. It
 * carries the account username, a ~96-bit key and the installation's site
 * code. The key is never stored: the database keeps a SHA-256 lookup digest
 * plus password_hash() for defence in depth, exactly like the older
 * server-issued recovery code.
 *
 * One active card per account is enforced by the (user_id, active_slot)
 * unique pair. A password reset consumes the card and, in the same
 * transaction, mints its replacement so the success screen can offer a fresh
 * print. No recovery secret is ever placed in a URL, a log or an email.
 */
final class RecoveryKeyService
{
    /** Crockford-style base32: no I, L, O or U. */
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /**
     * Number of random characters in the payload.
     * 28 * 5 bits = 140 bits, above the 128-bit floor for a bearer
     * credential that can reset an administrator password.
     */
    private const PAYLOAD_LENGTH = 28;

    public const PREFIX = 'NZM';

    /** Sentinel login_attempts username: ':' cannot appear in a real username. */
    public const THROTTLE_SENTINEL = 'recovery:*';

    /** Five structurally valid failures per IP in the rolling window. */
    public const MAX_FAILURES = 5;
    public const FAILURE_WINDOW_MINUTES = 15;

    private static ?bool $available = null;

    public function __construct(
        private readonly LoginAttemptRepository $attempts = new LoginAttemptRepository(),
    ) {
    }

    /** True when migration 065 has been applied to this database. */
    public static function available(): bool
    {
        if (self::$available !== null) {
            return self::$available;
        }
        try {
            Database::connection()->query('SELECT 1 FROM user_recovery_keys LIMIT 1');
            return self::$available = true;
        } catch (Throwable) {
            return self::$available = false;
        }
    }

    /**
     * Issue (or replace) the account's active card.
     *
     * @return array{status:'ok', key:string, key_prefix:string, expires_at:?string}|array{status:'unavailable'}
     */
    public function generateForUser(int $userId, ?int $createdBy = null, ?int $ttlDays = null): array
    {
        if (!self::available()) {
            return ['status' => 'unavailable'];
        }

        $pdo = Database::connection();
        $expiresAt = $ttlDays !== null && $ttlDays > 0
            ? time() + $ttlDays * 86400
            : null;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $key = self::generateKey();
            $normalized = self::normalize($key);

            try {
                $pdo->beginTransaction();

                $revoke = $pdo->prepare(
                    'UPDATE user_recovery_keys
                     SET active_slot = NULL, revoked_at = :now, revoked_by = :by
                     WHERE user_id = :user AND active_slot = 1'
                );
                $revoke->execute([
                    'now' => self::timestamp(time()),
                    'by' => $createdBy,
                    'user' => $userId,
                ]);

                Database::insert(
                    $pdo,
                    'INSERT INTO user_recovery_keys
                        (user_id, key_prefix, key_digest, key_hash, active_slot, created_by, expires_at)
                     VALUES (:user, :prefix, :digest, :hash, 1, :by, :expires)',
                    [
                        'user' => $userId,
                        'prefix' => self::displayPrefix($normalized),
                        'digest' => hash('sha256', $normalized),
                        'hash' => password_hash($normalized, PASSWORD_DEFAULT),
                        'by' => $createdBy,
                        'expires' => $expiresAt === null ? null : self::timestamp($expiresAt),
                    ]
                );

                $pdo->commit();

                return [
                    'status' => 'ok',
                    'key' => $key,
                    'key_prefix' => self::displayPrefix($normalized),
                    'expires_at' => $expiresAt === null ? null : date('Y-m-d H:i:s', $expiresAt),
                ];
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                // A digest collision is the only ordinary unique-key failure
                // here, and regenerating is the correct response. Anything
                // else is a real storage problem.
                if (!str_contains($e->getMessage(), 'uq_user_recovery_keys_digest')) {
                    throw $e;
                }
            }
        }

        throw new \RuntimeException('Could not allocate a recovery key');
    }

    /** Constant work whether or not the digest matched a row. */
    private const DUMMY_HASH = '$2y$10$B.SHslrJtargRrLPpLjStOMLxoCa7Dc26ccDsiamW14pCj4L2pBZ.';

    /**
     * Check a pasted key without consuming it.
     *
     * Invalid, expired and revoked keys deliberately collapse to one neutral
     * result so the page cannot be used to test whether a card existed.
     *
     * @return array{status:'ok', key_id:int, user_id:int, username:string, full_name:string, role_code:string, key_prefix:string}
     *     |array{status:'invalid'|'inactive'|'throttled'|'unavailable'}
     */
    public function verify(string $key, string $ip): array
    {
        if (!self::available()) {
            return ['status' => 'unavailable'];
        }

        $normalized = self::normalize($key);
        if (!self::isWellFormed($normalized)) {
            return ['status' => 'invalid'];
        }

        if ($this->isThrottled($ip)) {
            return ['status' => 'throttled'];
        }

        $digest = hash('sha256', $normalized);

        try {
            $stmt = Database::connection()->prepare(
                'SELECT k.id AS key_id, k.user_id, k.key_prefix, k.key_hash,
                        k.expires_at, k.active_slot, k.revoked_at,
                        u.username, u.full_name, u.is_active, r.code AS role_code
                 FROM user_recovery_keys k
                 JOIN users u ON u.id = k.user_id
                 JOIN roles r ON r.id = u.role_id
                 WHERE k.key_digest = :digest
                 LIMIT 1'
            );
            $stmt->execute(['digest' => $digest]);
            $row = $stmt->fetch();
        } catch (Throwable) {
            return ['status' => 'unavailable'];
        }

        $valid = $row !== false
            && (int) $row['active_slot'] === 1
            && $row['revoked_at'] === null
            && ($row['expires_at'] === null || strtotime((string) $row['expires_at']) > time())
            && password_verify($normalized, (string) $row['key_hash']);

        if ($row === false) {
            // Burn the same bcrypt cost a real row would take, so a wrong key
            // and a nonexistent digest are not distinguishable by response
            // time (the digest itself is 140-bit, but defence in depth).
            password_verify($normalized, self::DUMMY_HASH);
        }

        if (!$valid) {
            $this->recordFailure($ip);
            return ['status' => 'invalid'];
        }

        $this->attempts->record(self::THROTTLE_SENTINEL, $ip, true);

        if (dbBool($row['is_active']) !== true) {
            // A valid card proves possession; only then is it safe to say
            // the account itself is disabled.
            return ['status' => 'inactive'];
        }

        return [
            'status' => 'ok',
            'key_id' => (int) $row['key_id'],
            'user_id' => (int) $row['user_id'],
            'username' => (string) $row['username'],
            'full_name' => (string) $row['full_name'],
            'role_code' => (string) $row['role_code'],
            'key_prefix' => (string) $row['key_prefix'],
        ];
    }

    /**
     * Replace the password, revoke every session, consume the card and mint
     * its replacement in one short row-locked transaction.
     *
     * @return array{status:'ok', user_id:int, username:string, full_name:string, new_key:string, new_key_prefix:string}
     *     |array{status:'invalid'|'inactive'|'throttled'|'unavailable'|'storage_error'}
     */
    public function resetWithKey(string $key, string $password, string $ip): array
    {
        $verified = $this->verify($key, $ip);
        if ($verified['status'] !== 'ok') {
            return $verified;
        }

        $normalized = self::normalize($key);
        $digest = hash('sha256', $normalized);
        $pdo = Database::connection();
        $userId = $verified['user_id'];

        try {
            $pdo->beginTransaction();

            $lock = $pdo->prepare(
                'SELECT k.id AS key_id, k.key_hash, k.expires_at, k.active_slot, k.revoked_at,
                        u.username, u.full_name, u.is_active
                 FROM user_recovery_keys k
                 JOIN users u ON u.id = k.user_id
                 WHERE k.key_digest = :digest AND k.user_id = :user
                 FOR UPDATE'
            );
            $lock->execute(['digest' => $digest, 'user' => $userId]);
            $row = $lock->fetch();

            if ($row === false
                || (int) $row['active_slot'] !== 1
                || $row['revoked_at'] !== null
                || ($row['expires_at'] !== null && strtotime((string) $row['expires_at']) <= time())
                || !password_verify($normalized, (string) $row['key_hash'])) {
                $pdo->rollBack();
                return ['status' => 'invalid'];
            }

            if (dbBool($row['is_active']) !== true) {
                $pdo->rollBack();
                return ['status' => 'inactive'];
            }

            $update = $pdo->prepare(
                'UPDATE users
                 SET password_hash = :hash,
                     failed_attempts = 0,
                     locked_until = NULL,
                     must_change_password = ' . self::falseLiteral($pdo) . ',
                     session_epoch = session_epoch + 1
                 WHERE id = :id AND is_active = 1'
            );
            $update->execute([
                'hash' => password_hash($password, PASSWORD_DEFAULT),
                'id' => $userId,
            ]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                return ['status' => 'inactive'];
            }

            $consume = $pdo->prepare(
                'UPDATE user_recovery_keys
                 SET active_slot = NULL, revoked_at = :now,
                     last_used_at = :used_at, last_used_ip = :ip,
                     use_count = use_count + 1
                 WHERE id = :id AND active_slot = 1'
            );
            $consume->execute([
                'now' => self::timestamp(time()),
                'used_at' => self::timestamp(time()),
                'ip' => $ip,
                'id' => (int) $row['key_id'],
            ]);
            if ($consume->rowCount() !== 1) {
                $pdo->rollBack();
                return ['status' => 'invalid'];
            }

            $replacement = self::generateKey();
            $replacementNormalized = self::normalize($replacement);
            Database::insert(
                $pdo,
                'INSERT INTO user_recovery_keys
                    (user_id, key_prefix, key_digest, key_hash, active_slot, created_by)
                 VALUES (:user, :prefix, :digest, :hash, 1, :by)',
                [
                    'user' => $userId,
                    'prefix' => self::displayPrefix($replacementNormalized),
                    'digest' => hash('sha256', $replacementNormalized),
                    'hash' => password_hash($replacementNormalized, PASSWORD_DEFAULT),
                    'by' => null,
                ]
            );

            $pdo->commit();

            self::audit('recovery.card_used', $userId, null, [
                'key_prefix' => $verified['key_prefix'],
                'ip' => $ip,
            ]);

            return [
                'status' => 'ok',
                'user_id' => $userId,
                'username' => $verified['username'],
                'full_name' => $verified['full_name'],
                'new_key' => $replacement,
                'new_key_prefix' => self::displayPrefix($replacementNormalized),
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // The page shows a neutral message; an operator can opt into the
            // technical detail without exposing it to the manager.
            if (getenv('NIZAM_DEBUG_RECOVERY') === '1') {
                error_log('recovery.card_reset_failed: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            }
            return ['status' => 'storage_error'];
        }
    }

    /** @return array{key_prefix:string, created_at:string, last_used_at:?string, expires_at:?string, use_count:int}|null */
    public function statusForUser(int $userId): ?array
    {
        if (!self::available()) {
            return null;
        }
        try {
            $stmt = Database::connection()->prepare(
                'SELECT key_prefix, created_at, last_used_at, expires_at, use_count
                 FROM user_recovery_keys
                 WHERE user_id = :user AND active_slot = 1
                 LIMIT 1'
            );
            $stmt->execute(['user' => $userId]);
            $row = $stmt->fetch();
        } catch (Throwable) {
            return null;
        }

        return $row === false ? null : [
            'key_prefix' => (string) $row['key_prefix'],
            'created_at' => (string) $row['created_at'],
            'last_used_at' => $row['last_used_at'] === null ? null : (string) $row['last_used_at'],
            'expires_at' => $row['expires_at'] === null ? null : (string) $row['expires_at'],
            'use_count' => (int) $row['use_count'],
        ];
    }

    /** @return array<int, array{key_prefix:string, created_at:string, last_used_at:?string, expires_at:?string, use_count:int}> keyed by user id */
    public function statusesForUsers(array $userIds): array
    {
        if ($userIds === [] || !self::available()) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        try {
            $stmt = Database::connection()->prepare(
                'SELECT user_id, key_prefix, created_at, last_used_at, expires_at, use_count
                 FROM user_recovery_keys
                 WHERE active_slot = 1 AND user_id IN (' . $placeholders . ')'
            );
            $stmt->execute(array_values(array_map('intval', $userIds)));
            $rows = $stmt->fetchAll();
        } catch (Throwable) {
            return [];
        }

        $statuses = [];
        foreach ($rows as $row) {
            $statuses[(int) $row['user_id']] = [
                'key_prefix' => (string) $row['key_prefix'],
                'created_at' => (string) $row['created_at'],
                'last_used_at' => $row['last_used_at'] === null ? null : (string) $row['last_used_at'],
                'expires_at' => $row['expires_at'] === null ? null : (string) $row['expires_at'],
                'use_count' => (int) $row['use_count'],
            ];
        }

        return $statuses;
    }

    public function revokeForUser(int $userId, ?int $actorId = null): bool
    {
        if (!self::available()) {
            return false;
        }
        try {
            $stmt = Database::connection()->prepare(
                'UPDATE user_recovery_keys
                 SET active_slot = NULL, revoked_at = :now, revoked_by = :by
                 WHERE user_id = :user AND active_slot = 1'
            );
            $stmt->execute([
                'now' => self::timestamp(time()),
                'by' => $actorId,
                'user' => $userId,
            ]);
            $revoked = $stmt->rowCount() > 0;
            if ($revoked) {
                self::audit('recovery.card_revoked', $userId, $actorId, null);
            }
            return $revoked;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Normalize a pasted key. Case, spaces, any dash style and the common
     * look-alike substitutions are forgiven; the key's entropy is unchanged.
     */
    public static function normalize(string $key): string
    {
        $key = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $key));
        return strtr($key, ['O' => '0', 'I' => '1', 'L' => '1', 'U' => 'V']);
    }

    /** Structural check only; no database access. */
    public static function isWellFormed(string $normalized): bool
    {
        $length = strlen(self::PREFIX) + self::PAYLOAD_LENGTH + 1;
        if (strlen($normalized) !== $length || !str_starts_with($normalized, self::PREFIX)) {
            return false;
        }
        $payload = substr($normalized, strlen(self::PREFIX), self::PAYLOAD_LENGTH);
        if (strspn($payload, self::ALPHABET) !== self::PAYLOAD_LENGTH) {
            return false;
        }

        return self::checksum($payload) === substr($normalized, -1);
    }

    /** Human-readable card form: NZM-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-C */
    public static function format(string $normalized): string
    {
        $payload = substr($normalized, strlen(self::PREFIX), self::PAYLOAD_LENGTH);
        $groups = str_split($payload, 4);
        return self::PREFIX . '-' . implode('-', $groups) . '-' . substr($normalized, -1);
    }

    private static function generateKey(): string
    {
        $payload = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < self::PAYLOAD_LENGTH; $i++) {
            $payload .= self::ALPHABET[random_int(0, $max)];
        }

        return self::format(self::PREFIX . $payload . self::checksum($payload));
    }

    private static function checksum(string $payload): string
    {
        $sum = 0;
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0, $length = strlen($payload); $i < $length; $i++) {
            $sum += (int) strpos(self::ALPHABET, $payload[$i]);
        }

        return self::ALPHABET[$sum % ($max + 1)];
    }

    private static function displayPrefix(string $normalized): string
    {
        return 'NZM-' . substr($normalized, strlen(self::PREFIX), 4);
    }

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
            if ($this->attempts->recentFailedCountForUsernameAndIp(
                self::THROTTLE_SENTINEL,
                $ip,
                self::FAILURE_WINDOW_MINUTES
            ) >= self::MAX_FAILURES) {
                self::audit('recovery.throttled', null, null, ['ip' => $ip]);
            }
        } catch (Throwable) {
            // Throttle bookkeeping must never make the page fatal.
        }
    }

    private static function falseLiteral(PDO $pdo): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'FALSE' : '0';
    }

    private static function timestamp(int $timestamp): string
    {
        $driver = Database::connection()->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'pgsql') {
            return (new DateTimeImmutable('@' . $timestamp))
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:sP');
        }

        return date('Y-m-d H:i:s', $timestamp);
    }

    /** @param array<string,mixed> $metadata */
    private static function audit(string $action, ?int $userId, ?int $actorId, ?array $metadata): void
    {
        try {
            (new \App\Repositories\ActivityLogRepository())->insert(
                $actorId,
                $action,
                'users',
                $userId,
                null,
                $metadata ?? [],
                (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')
            );
        } catch (Throwable) {
            // The credential change is already committed; audit failure is
            // not a reason to show the manager an error page.
        }
    }
}
