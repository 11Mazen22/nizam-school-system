<?php

declare(strict_types=1);

namespace NizamRecovery\Engine;

use NizamRecovery\Support\Config;
use NizamRecovery\Support\Db;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Recovery Engine.
 *
 * The only class allowed to decide which account a card belongs to and to
 * write a new password. The web pages call it and never build SQL.
 *
 * Guarantees:
 *   - a card resolves to exactly one account; the browser can never name a
 *     target account;
 *   - the password hash is produced with password_hash(PASSWORD_DEFAULT), the
 *     same call the application's login verifies;
 *   - consuming the card, resetting the password, bumping session_epoch and
 *     minting the replacement happen in one row-locked transaction;
 *   - an invalid, expired, revoked or already-used card is indistinguishable
 *     from a made-up one.
 */
final class RecoveryEngine
{
    public const OK = 'ok';
    public const INVALID = 'invalid';
    public const INACTIVE = 'inactive';
    public const NOT_ELIGIBLE = 'not_eligible';
    public const THROTTLED = 'throttled';
    public const UNAVAILABLE = 'unavailable';
    public const STORAGE_ERROR = 'storage_error';

    /** A real bcrypt hash, used to spend the same work on a miss. */
    private const DUMMY_HASH = '$2y$10$B.SHslrJtargRrLPpLjStOMLxoCa7Dc26ccDsiamW14pCj4L2pBZ.';

    private readonly Throttle $throttle;
    private readonly Audit $audit;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
    ) {
        $pepper = $config->string('security.pepper', '');
        $this->throttle = Throttle::fromConfig($pdo, $config);
        $this->audit = new Audit($pdo, $config->string('tool_version', RC_VERSION), $pepper);
    }

    public function throttle(): Throttle
    {
        return $this->throttle;
    }

    public function audit(): Audit
    {
        return $this->audit;
    }

    /** @return list<string> */
    public function allowedRoles(): array
    {
        $roles = $this->config->list('security.allowed_roles');

        return $roles === [] ? ['admin', 'owner', 'principal', 'director'] : $roles;
    }

    public function isEligibleRole(string $roleCode): bool
    {
        return in_array($roleCode, $this->allowedRoles(), true);
    }

    /** True when migration 065/066 (or setup/install-recovery-schema.sql) ran. */
    public function schemaReady(): bool
    {
        try {
            $this->pdo->query('SELECT 1 FROM recovery_attempts LIMIT 1');
            $this->pdo->query('SELECT delivered_at FROM user_recovery_keys LIMIT 1');
            $this->pdo->query('SELECT 1 FROM recovery_events LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Check a card without consuming it.
     *
     * @return array{status:string,retry_after?:int,key_id?:int,user_id?:int,username?:string,full_name?:string,role_code?:string,key_prefix?:string}
     */
    public function verify(string $code, string $ip): array
    {
        if (!$this->schemaReady()) {
            return ['status' => self::UNAVAILABLE];
        }

        $normalized = KeyFormat::normalize($code);
        if (!KeyFormat::isWellFormed($normalized)) {
            return ['status' => self::INVALID];
        }

        $retry = $this->throttle->retryAfter($ip);
        if ($retry > 0) {
            return ['status' => self::THROTTLED, 'retry_after' => $retry];
        }

        $digest = hash('sha256', $normalized);
        try {
            $stmt = $this->pdo->prepare(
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
        } catch (Throwable $e) {
            $this->log($e);
            return ['status' => self::UNAVAILABLE];
        }

        $valid = $row !== false
            && (int) $row['active_slot'] === 1
            && $row['revoked_at'] === null
            && ($row['expires_at'] === null || strtotime((string) $row['expires_at']) > time())
            && password_verify($normalized, (string) $row['key_hash']);

        if ($row === false) {
            password_verify($normalized, self::DUMMY_HASH);
        }

        if (!$valid) {
            $this->throttle->record($ip, false);
            $this->audit->record('center.card_rejected', false, null, null, $ip);
            return ['status' => self::INVALID];
        }

        $this->throttle->record($ip, true);

        if (!Db::bool($row['is_active'])) {
            $this->audit->record('center.card_inactive', false, (int) $row['user_id'], (string) $row['key_prefix'], $ip);
            return ['status' => self::INACTIVE];
        }

        if (!$this->isEligibleRole((string) $row['role_code'])) {
            $this->audit->record('center.card_not_eligible', false, (int) $row['user_id'], (string) $row['key_prefix'], $ip);
            return ['status' => self::NOT_ELIGIBLE];
        }

        $this->audit->record('center.card_verified', true, (int) $row['user_id'], (string) $row['key_prefix'], $ip);

        return [
            'status' => self::OK,
            'key_id' => (int) $row['key_id'],
            'user_id' => (int) $row['user_id'],
            'username' => (string) $row['username'],
            'full_name' => (string) $row['full_name'],
            'role_code' => (string) $row['role_code'],
            'key_prefix' => (string) $row['key_prefix'],
        ];
    }

    /**
     * Atomically set a new password, sign out every session, consume the old
     * card and mint its replacement.
     *
     * @return array{status:string,error?:string,retry_after?:int,user_id?:int,username?:string,full_name?:string,new_key?:string,new_key_prefix?:string,key_id?:int}
     */
    public function reset(string $code, string $password, string $confirm, string $ip): array
    {
        $verified = $this->verify($code, $ip);
        if ($verified['status'] !== self::OK) {
            return $verified;
        }

        $normalized = KeyFormat::normalize($code);
        $digest = hash('sha256', $normalized);
        $userId = (int) $verified['user_id'];

        try {
            $this->pdo->beginTransaction();

            $lock = $this->pdo->prepare(
                'SELECT k.id AS key_id, k.key_hash, k.expires_at, k.active_slot, k.revoked_at,
                        k.key_prefix, u.username, u.full_name, u.password_hash, u.is_active, r.code AS role_code
                 FROM user_recovery_keys k
                 JOIN users u ON u.id = k.user_id
                 JOIN roles r ON r.id = u.role_id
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
                $this->pdo->rollBack();
                $this->throttle->record($ip, false);
                return ['status' => self::INVALID];
            }

            if (!Db::bool($row['is_active']) || !$this->isEligibleRole((string) $row['role_code'])) {
                $this->pdo->rollBack();
                return ['status' => self::INACTIVE];
            }

            // The identity rule uses the account's real values; the manager
            // never typed a username to get here.
            $policyError = PasswordPolicy::validate(
                $password,
                $confirm,
                (string) $row['username'],
                (string) $row['full_name'],
                (string) $row['password_hash']
            );
            if ($policyError !== null) {
                $this->pdo->rollBack();
                $this->audit->record('center.reset_refused_policy', false, $userId, (string) $row['key_prefix'], $ip);
                return ['status' => 'policy', 'error' => $policyError];
            }

            $update = $this->pdo->prepare(
                'UPDATE users
                 SET password_hash = :hash,
                     failed_attempts = 0,
                     locked_until = NULL,
                     must_change_password = ' . Db::falseLiteral($this->pdo) . ',
                     session_epoch = session_epoch + 1
                 WHERE id = :id AND is_active = 1'
            );
            $update->execute([
                'hash' => password_hash($password, PASSWORD_DEFAULT),
                'id' => $userId,
            ]);
            if ($update->rowCount() !== 1) {
                $this->pdo->rollBack();
                return ['status' => self::INACTIVE];
            }

            $now = Db::timestamp($this->pdo, time());
            $consume = $this->pdo->prepare(
                'UPDATE user_recovery_keys
                 SET active_slot = NULL, revoked_at = :now,
                     last_used_at = :used_at, last_used_ip = :ip,
                     use_count = use_count + 1
                 WHERE id = :id AND active_slot = 1'
            );
            $consume->execute([
                'now' => $now,
                'used_at' => $now,
                'ip' => $ip,
                'id' => (int) $row['key_id'],
            ]);
            if ($consume->rowCount() !== 1) {
                // Another window redeemed the same card between verify and
                // this lock. Roll back rather than reset twice.
                $this->pdo->rollBack();
                return ['status' => self::INVALID];
            }

            [$replacement, $replacementNormalized] = $this->freshKey();
            $this->insertKey($userId, $replacementNormalized, null, null);

            $this->audit->record(
                'center.reset_ok',
                true,
                $userId,
                (string) $row['key_prefix'],
                $ip
            );

            $this->pdo->commit();

            return [
                'status' => self::OK,
                'user_id' => $userId,
                'username' => (string) $row['username'],
                'full_name' => (string) $row['full_name'],
                'new_key' => $replacement,
                'new_key_prefix' => KeyFormat::prefix($replacementNormalized),
                'key_id' => (int) $row['key_id'],
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->log($e);
            return ['status' => self::STORAGE_ERROR];
        }
    }

    /**
     * Owner-side provisioning. $actorId is the signed-in administrator in the
     * application; the standalone CLI passes null.
     *
     * @return array{status:string,key?:string,key_prefix?:string,user_id?:int,username?:string,expires_at?:?string}
     */
    public function issue(int $userId, ?int $actorId = null, ?int $ttlDays = null): array
    {
        if (!$this->schemaReady()) {
            return ['status' => self::UNAVAILABLE];
        }

        try {
            $stmt = $this->pdo->prepare(
                'SELECT u.id, u.username, u.full_name, u.is_active, r.code AS role_code
                 FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE u.id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $userId]);
            $user = $stmt->fetch();
        } catch (Throwable $e) {
            $this->log($e);
            return ['status' => self::UNAVAILABLE];
        }

        if ($user === false || !Db::bool($user['is_active'])) {
            return ['status' => self::INACTIVE];
        }
        if (!$this->isEligibleRole((string) $user['role_code'])) {
            return ['status' => self::NOT_ELIGIBLE];
        }

        $expiresAt = $ttlDays !== null && $ttlDays > 0 ? time() + $ttlDays * 86400 : null;

        try {
            $this->pdo->beginTransaction();

            $now = Db::timestamp($this->pdo, time());
            if ($actorId !== null) {
                $revoke = $this->pdo->prepare(
                    'UPDATE user_recovery_keys
                     SET active_slot = NULL, revoked_at = :now, revoked_by = :by
                     WHERE user_id = :user AND active_slot = 1'
                );
                $revoke->execute(['now' => $now, 'by' => $actorId, 'user' => $userId]);
            } else {
                $revoke = $this->pdo->prepare(
                    'UPDATE user_recovery_keys
                     SET active_slot = NULL, revoked_at = :now
                     WHERE user_id = :user AND active_slot = 1'
                );
                $revoke->execute(['now' => $now, 'user' => $userId]);
            }

            [$key, $normalized] = $this->freshKey();
            $this->insertKey(
                $userId,
                $normalized,
                $actorId,
                $expiresAt === null ? null : Db::timestamp($this->pdo, $expiresAt)
            );

            $this->audit->record(
                $actorId === null ? 'center.card_issued_cli' : 'center.card_issued',
                true,
                $userId,
                KeyFormat::prefix($normalized),
                '127.0.0.1'
            );

            $this->pdo->commit();

            return [
                'status' => self::OK,
                'key' => $key,
                'key_prefix' => KeyFormat::prefix($normalized),
                'user_id' => $userId,
                'username' => (string) $user['username'],
                'expires_at' => $expiresAt === null ? null : date('Y-m-d', $expiresAt),
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->log($e);
            return ['status' => self::STORAGE_ERROR];
        }
    }

    public function revoke(int $userId): bool
    {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE user_recovery_keys
                 SET active_slot = NULL, revoked_at = :now
                 WHERE user_id = :user AND active_slot = 1'
            );
            $stmt->execute(['now' => Db::timestamp($this->pdo, time()), 'user' => $userId]);
            $revoked = $stmt->rowCount() > 0;
            if ($revoked) {
                $this->audit->record('center.card_revoked_cli', true, $userId, null, '127.0.0.1');
            }
            return $revoked;
        } catch (Throwable $e) {
            $this->log($e);
            return false;
        }
    }

    /** @return array{key_prefix:string,created_at:string,expires_at:?string,last_used_at:?string,use_count:int,delivered_at:?string}|null */
    public function status(int $userId): ?array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT key_prefix, created_at, expires_at, last_used_at, use_count, delivered_at
                 FROM user_recovery_keys
                 WHERE user_id = :user AND active_slot = 1
                 LIMIT 1'
            );
            $stmt->execute(['user' => $userId]);
            $row = $stmt->fetch();
        } catch (Throwable) {
            return null;
        }
        if ($row === false) {
            return null;
        }

        return [
            'key_prefix' => (string) $row['key_prefix'],
            'created_at' => (string) $row['created_at'],
            'expires_at' => $row['expires_at'] === null ? null : (string) $row['expires_at'],
            'last_used_at' => $row['last_used_at'] === null ? null : (string) $row['last_used_at'],
            'use_count' => (int) $row['use_count'],
            'delivered_at' => $row['delivered_at'] === null ? null : (string) $row['delivered_at'],
        ];
    }

    /**
     * A replacement key was minted but the success screen may never have been
     * seen (power cut, browser crash). Such a key is active but unusable by
     * the manager because neither they nor the database knows the plaintext.
     * The owner reissues; this list is what the owner looks at.
     *
     * @return list<array{user_id:int,username:string,key_prefix:string,created_at:string}>
     */
    public function undelivered(int $olderThanMinutes = 10): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT k.user_id, k.key_prefix, k.created_at, u.username
                 FROM user_recovery_keys k
                 JOIN users u ON u.id = k.user_id
                 WHERE k.active_slot = 1 AND k.delivered_at IS NULL AND k.created_at < :before
                 ORDER BY k.created_at'
            );
            $stmt->execute(['before' => Db::timestamp($this->pdo, time() - $olderThanMinutes * 60)]);
            $rows = $stmt->fetchAll();
        } catch (Throwable) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'user_id' => (int) $row['user_id'],
            'username' => (string) $row['username'],
            'key_prefix' => (string) $row['key_prefix'],
            'created_at' => (string) $row['created_at'],
        ], $rows);
    }

    public function markDelivered(int $userId): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE user_recovery_keys SET delivered_at = :now
                 WHERE user_id = :user AND active_slot = 1 AND delivered_at IS NULL'
            );
            $stmt->execute(['now' => Db::timestamp($this->pdo, time()), 'user' => $userId]);
        } catch (Throwable) {
            // Not fatal: the owner's undelivered list is the safety net.
        }
    }

    /** @return list<array{id:int,username:string,full_name:string,role_code:string}> */
    public function listRecoverableAccounts(): array
    {
        $roles = $this->allowedRoles();
        $placeholders = [];
        $params = [];
        foreach ($roles as $index => $role) {
            $name = 'role' . $index;
            $placeholders[] = ':' . $name;
            $params[$name] = $role;
        }
        if ($placeholders === []) {
            return [];
        }

        try {
            $stmt = $this->pdo->prepare(
                'SELECT u.id, u.username, u.full_name, r.code AS role_code
                 FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE u.is_active = 1 AND r.code IN (' . implode(',', $placeholders) . ')
                 ORDER BY u.username'
            );
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
        } catch (Throwable) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'username' => (string) $row['username'],
            'full_name' => (string) $row['full_name'],
            'role_code' => (string) $row['role_code'],
        ], $rows);
    }

    private function insertKey(int $userId, string $normalized, ?int $createdBy, ?string $expiresAt): void
    {
        Db::insert(
            $this->pdo,
            'INSERT INTO user_recovery_keys
                (user_id, key_prefix, key_digest, key_hash, active_slot, created_by, expires_at, delivered_at)
             VALUES (:user, :prefix, :digest, :hash, 1, :by, :expires, NULL)',
            [
                'user' => $userId,
                'prefix' => KeyFormat::prefix($normalized),
                'digest' => hash('sha256', $normalized),
                'hash' => password_hash($normalized, PASSWORD_DEFAULT),
                'by' => $createdBy,
                'expires' => $expiresAt,
            ]
        );
    }

    /** @return array{0:string,1:string} printed key, normalized key */
    private function freshKey(): array
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $key = KeyFormat::generate();
            $normalized = KeyFormat::normalize($key);
            $digest = hash('sha256', $normalized);
            $stmt = $this->pdo->prepare('SELECT 1 FROM user_recovery_keys WHERE key_digest = :digest');
            $stmt->execute(['digest' => $digest]);
            if ($stmt->fetchColumn() === false) {
                return [$key, $normalized];
            }
        }

        throw new RuntimeException('Could not allocate a recovery card');
    }

    private function log(Throwable $error): void
    {
        error_log('recovery-center: ' . $error->getMessage());
    }
}
