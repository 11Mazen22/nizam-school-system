<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\UserRepository;
use PDO;

/**
 * Nizam -- registered sync devices and their offline leases.
 *
 * A device is the unit that holds local data: a browser PWA, a native app,
 * or the school gateway. Mobile/gateway devices authenticate with a 256-bit
 * bearer token of which only the SHA-256 digest is stored -- the plaintext
 * is returned exactly once, at registration, and never again. PWA devices
 * ride the ordinary PHP session and carry no token.
 *
 * The lease is what makes offline use honest: it expires, it is bound to
 * the account's current session epoch (a password reset kills every lease),
 * and it carries a snapshot of roles/permissions/permitted operations. The
 * snapshot lets a disconnected device know what it may queue; it NEVER
 * grants anything at push time -- SyncPushService re-reads the member's
 * current permissions from the database for every operation.
 */
final class SyncDeviceService
{
    public const LEASE_SECONDS = 604800; // 7 days
    public const PLATFORMS = ['pwa', 'android', 'gateway'];

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /**
     * The operations a member may queue offline, derived from permissions.
     * Kept deliberately small: sync carries the same acts the web product
     * supports, never a parallel write path.
     *
     * @param string[] $permissions
     * @return string[]
     */
    public static function operationsFor(array $permissions): array
    {
        $ops = ['notification.read'];
        if (in_array('attendance.manage', $permissions, true)) {
            $ops[] = 'attendance.record';
        }
        if (in_array('homework.manage', $permissions, true)) {
            $ops[] = 'homework.create';
        }
        if (in_array('announcements.manage', $permissions, true)) {
            $ops[] = 'announcement.create';
            $ops[] = 'announcement.update';
        }
        if (in_array('settings.manage', $permissions, true)) {
            $ops[] = 'sync.resolve';
        }
        return $ops;
    }

    /**
     * Register (or re-register) a device. Returns the stored row, the lease,
     * and -- for token platforms only, only on this call -- the plaintext
     * token. A revoked device_uid cannot be revived; the client must mint a
     * new uid, which is what makes revocation stick.
     *
     * @return array{device: array<string,mixed>, lease: array<string,mixed>, token: ?string}|null
     */
    public function register(array $user, string $deviceUid, string $name, string $platform): ?array
    {
        $deviceUid = strtolower(trim($deviceUid));
        $name = trim($name);
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $deviceUid)) {
            throw new \RuntimeException('invalid_device_uid');
        }
        if (!in_array($platform, self::PLATFORMS, true)) {
            throw new \RuntimeException('invalid_platform');
        }
        if ($name === '' || mb_strlen($name) > 120) {
            throw new \RuntimeException('invalid_device_name');
        }

        $existing = $this->findForUser((int) $user['id'], $deviceUid);
        if ($existing !== null && $existing['revoked_at'] !== null) {
            return null;
        }

        $token = null;
        $digest = null;
        if ($platform !== 'pwa') {
            $token = bin2hex(random_bytes(32));
            $digest = hash('sha256', $token);
        }

        $lease = $this->leaseFor($user);
        $params = [
            'user_id' => (int) $user['id'],
            'school_id' => $user['school_id'] !== null ? (int) $user['school_id'] : null,
            'device_uid' => $deviceUid,
            'name' => $name,
            'platform' => $platform,
            'token_digest' => $digest,
            'session_epoch' => (int) ($user['session_epoch'] ?? 0),
            'lease_expires_at' => $lease['expires_at'],
            'lease_roles' => json_encode($lease['roles'], JSON_UNESCAPED_UNICODE),
            'lease_permissions' => json_encode($lease['permissions'], JSON_UNESCAPED_UNICODE),
            'lease_operations' => json_encode($lease['operations'], JSON_UNESCAPED_UNICODE),
        ];

        if ($existing !== null) {
            $stmt = $this->db->prepare(
                'UPDATE sync_devices SET school_id = :school_id, name = :name, platform = :platform,
                        token_digest = :token_digest, session_epoch = :session_epoch,
                        lease_expires_at = :lease_expires_at, lease_roles = :lease_roles,
                        lease_permissions = :lease_permissions, lease_operations = :lease_operations,
                        last_seen_at = CURRENT_TIMESTAMP
                 WHERE id = :id'
            );
            $stmt->execute([
                'school_id' => $params['school_id'],
                'name' => $params['name'],
                'platform' => $params['platform'],
                'token_digest' => $params['token_digest'],
                'session_epoch' => $params['session_epoch'],
                'lease_expires_at' => $params['lease_expires_at'],
                'lease_roles' => $params['lease_roles'],
                'lease_permissions' => $params['lease_permissions'],
                'lease_operations' => $params['lease_operations'],
                'id' => (int) $existing['id'],
            ]);
            $deviceId = (int) $existing['id'];
        } else {
            // Database::insert, not lastInsertId(): PDO::lastInsertId() without
            // a sequence name returns 0 on PostgreSQL, which would silently
            // register the device and then lose its id.
            $deviceId = Database::insert(
                $this->db,
                'INSERT INTO sync_devices
                   (user_id, school_id, device_uid, name, platform, token_digest, session_epoch,
                    lease_expires_at, lease_roles, lease_permissions, lease_operations, last_seen_at)
                 VALUES
                   (:user_id, :school_id, :device_uid, :name, :platform, :token_digest, :session_epoch,
                    :lease_expires_at, :lease_roles, :lease_permissions, :lease_operations, CURRENT_TIMESTAMP)',
                $params
            );
        }

        return [
            'device' => $this->find($deviceId) ?? [],
            'lease' => $lease,
            'token' => $token,
        ];
    }

    /** @return array{expires_at: string, roles: string[], permissions: string[], operations: string[]} */
    public function leaseFor(array $user): array
    {
        $permissions = (new UserRepository())->permissionCodesFor((int) $user['id']);
        return [
            'expires_at' => date('Y-m-d H:i:s', time() + self::LEASE_SECONDS),
            'roles' => [(string) ($user['role_code'] ?? '')],
            'permissions' => $permissions,
            'operations' => self::operationsFor($permissions),
        ];
    }

    /**
     * Bearer-token authentication. Fails closed on every axis: unknown digest,
     * deactivated account, revoked device, epoch mismatch (password reset),
     * expired lease, or an account still forced to change its password.
     *
     * @return array{device: array<string,mixed>, user: array<string,mixed>}|null
     */
    public function authenticate(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        $stmt = $this->db->prepare(
            'SELECT d.*, u.username, u.full_name, r.code AS role_code, u.school_id, u.is_platform_admin,
                    u.is_active, u.must_change_password, u.session_epoch AS user_epoch
             FROM sync_devices d
             JOIN users u ON u.id = d.user_id
             JOIN roles r ON r.id = u.role_id
             WHERE d.token_digest = :digest'
        );
        $stmt->execute(['digest' => hash('sha256', $token)]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        if ((int) $row['is_active'] !== 1
            || $row['revoked_at'] !== null
            || (int) $row['session_epoch'] !== (int) $row['user_epoch']
            || strtotime((string) $row['lease_expires_at']) <= time()
            || dbBool($row['must_change_password'] ?? false)
        ) {
            return null;
        }

        $device = $row;
        $user = [
            'id' => (int) $row['user_id'],
            'username' => $row['username'],
            'full_name' => $row['full_name'],
            'role_code' => $row['role_code'],
            'school_id' => $row['school_id'] !== null ? (int) $row['school_id'] : null,
            'is_platform_admin' => $row['is_platform_admin'],
            'session_epoch' => (int) $row['user_epoch'],
        ];
        unset($device['username'], $device['full_name'], $device['role_code'], $device['school_id'],
            $device['is_platform_admin'], $device['is_active'], $device['must_change_password'], $device['user_epoch']);

        return ['device' => $device, 'user' => $user];
    }

    /** @return array<string,mixed> */
    public function refreshLease(int $deviceId, array $user): array
    {
        $lease = $this->leaseFor($user);
        $this->db->prepare(
            'UPDATE sync_devices SET lease_expires_at = :expires, lease_roles = :roles,
                    lease_permissions = :permissions, lease_operations = :operations,
                    session_epoch = :epoch, last_seen_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        )->execute([
            'expires' => $lease['expires_at'],
            'roles' => json_encode($lease['roles'], JSON_UNESCAPED_UNICODE),
            'permissions' => json_encode($lease['permissions'], JSON_UNESCAPED_UNICODE),
            'operations' => json_encode($lease['operations'], JSON_UNESCAPED_UNICODE),
            'epoch' => (int) ($user['session_epoch'] ?? 0),
            'id' => $deviceId,
        ]);
        return $lease;
    }

    public function revoke(int $deviceId, ?int $byUserId): void
    {
        $this->db->prepare(
            'UPDATE sync_devices SET revoked_at = CURRENT_TIMESTAMP, revoked_by = :by, token_digest = NULL WHERE id = :id'
        )->execute(['by' => $byUserId, 'id' => $deviceId]);
    }

    public function touch(int $deviceId, int $seq): void
    {
        $this->db->prepare(
            'UPDATE sync_devices SET last_seen_at = CURRENT_TIMESTAMP,
                    last_sync_seq = GREATEST(last_sync_seq, :seq) WHERE id = :id'
        )->execute(['seq' => $seq, 'id' => $deviceId]);
    }

    /** @return array<string,mixed>|null */
    public function find(int $deviceId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM sync_devices WHERE id = :id');
        $stmt->execute(['id' => $deviceId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<string,mixed>|null */
    public function findForUser(int $userId, string $deviceUid): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM sync_devices WHERE user_id = :user AND device_uid = :uid');
        $stmt->execute(['user' => $userId, 'uid' => strtolower(trim($deviceUid))]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function forUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, device_uid, name, platform, lease_expires_at, last_seen_at,
                    last_sync_seq, revoked_at, created_at
             FROM sync_devices WHERE user_id = :user ORDER BY created_at DESC'
        );
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function findByOperationId(string $operationId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM sync_operations WHERE operation_id = :op');
        $stmt->execute(['op' => strtolower(trim($operationId))]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}