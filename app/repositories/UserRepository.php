<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

final class UserRepository
{
    /**
     * Security columns are selected everywhere a user row is read so that the
     * one place that enforces "password changed elsewhere" (RoleGuardMiddleware)
     * never has to issue a second query.
     */
    private const SECURITY_COLUMNS = 'u.id, u.username, u.password_hash, u.full_name, u.role_id, u.is_active,
                    u.school_id, u.is_platform_admin, u.activated_at,
                    u.failed_attempts, u.locked_until, u.mfa_secret, u.mfa_enabled_at,
                    u.session_epoch, u.must_change_password';

    public function findByUsername(string $username): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::SECURITY_COLUMNS . ', r.code AS role_code
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.username = :username'
        );
        $stmt->execute(['username' => $username]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array|null the auth row plus session_epoch / must_change_password */
    public function findForAuth(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::SECURITY_COLUMNS . ', r.code AS role_code
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function permissionCodesFor(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.code
             FROM permissions p
             JOIN role_permissions rp ON rp.permission_id = p.id
             JOIN users u ON u.role_id = rp.role_id
             WHERE u.id = :id'
        );
        $stmt->execute(['id' => $userId]);
        return array_column($stmt->fetchAll(), 'code');
    }

    public function recordFailedAttempt(int $userId, int $newCount, ?string $lockedUntil): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET failed_attempts = :count, locked_until = :locked WHERE id = :id'
        );
        $stmt->execute(['count' => $newCount, 'locked' => $lockedUntil, 'id' => $userId]);
    }

    public function recordSuccessfulLogin(int $userId): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = :id'
        );
        $stmt->execute(['id' => $userId]);
    }

    /** §Q "Users | List" -- newest first isn't meaningful for a handful of staff accounts; alphabetical by name is what a short admin-facing list actually wants. */
    public function all(): array
    {
        $schoolId = \App\Services\TenantContext::schoolId();
        // A platform operator has no school membership. The platform console
        // lists schools, never a school's staff accounts; returning an empty
        // set here is the fail-closed answer if a route ever reaches this
        // method without a tenant.
        if ($schoolId === null) {
            return [];
        }
        $sql = 'SELECT u.id, u.username, u.full_name, u.email, u.role_id, u.is_active, u.last_login_at,
                       u.school_id, u.is_platform_admin, u.activated_at,
                       r.code AS role_code, r.name_en AS role_name_en, r.name_ar AS role_name_ar
                FROM users u JOIN roles r ON r.id = u.role_id
                WHERE u.school_id = :school';
        $params = ['school' => $schoolId];
        $sql .= ' ORDER BY u.full_name ASC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.username, u.full_name, u.email, u.role_id, u.is_active,
                    u.school_id, u.is_platform_admin, u.activated_at,
                    u.mfa_secret, u.mfa_enabled_at, u.session_epoch, u.must_change_password,
                    r.code AS role_code
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Replace a password and invalidate every existing session in one write.
     *
     * $mustChange is a legacy upgrade flag from an older installation and
     * false for every password the account holder chose, including activation
     * and recovery. Both paths increment session_epoch: a signed-in session
     * carries the epoch it was created with, so every other session is refused
     * on its next request.
     *
     * @return int the new session_epoch
     */
    public function replacePassword(int $id, string $passwordHash, bool $mustChange): int
    {
        $pdo = Database::connection();
        $false = $this->booleanLiteral(false);
        $true = $this->booleanLiteral(true);
        $stmt = $pdo->prepare(
            'UPDATE users
             SET password_hash = :hash,
                 must_change_password = ' . ($mustChange ? $true : $false) . ',
                 failed_attempts = 0,
                 locked_until = NULL,
                 session_epoch = session_epoch + 1
             WHERE id = :id'
        );
        $stmt->execute(['hash' => $passwordHash, 'id' => $id]);

        $epoch = $pdo->prepare('SELECT session_epoch FROM users WHERE id = :id');
        $epoch->execute(['id' => $id]);
        return (int) $epoch->fetchColumn();
    }

    /** Administrator sets a password directly: same revocation as recovery. */
    public function updatePassword(int $id, string $passwordHash): void
    {
        $this->replacePassword($id, $passwordHash, false);
    }

    public function clearMustChangePassword(int $id): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'UPDATE users SET must_change_password = ' . $this->booleanLiteral(false) . '
             WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);

        $epoch = $pdo->prepare('SELECT session_epoch FROM users WHERE id = :id');
        $epoch->execute(['id' => $id]);
        return (int) $epoch->fetchColumn();
    }

    public function unlock(int $id): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
    }

    private function booleanLiteral(bool $value): string
    {
        return Database::connection()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? ($value ? 'TRUE' : 'FALSE')
            : ($value ? '1' : '0');
    }

    public function usernameExists(string $username, ?int $excludeId = null): bool
    {
        $sql = 'SELECT 1 FROM users WHERE username = :username';
        $params = ['username' => $username];
        if ($excludeId !== null) {
            $sql .= ' AND id != :excludeId';
            $params['excludeId'] = $excludeId;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Create an account row.
     *
     * `$activatedAt === null` creates a pending account: the person and the
     * explicit link exist, but nobody can sign in until a single-use
     * activation code is redeemed and the holder chooses a password. An
     * active timestamp is used only for the bootstrap administrator and for
     * accounts that already existed before the lifecycle was introduced.
     */
    public function create(
        string $username,
        string $passwordHash,
        string $fullName,
        int $roleId,
        ?string $email = null,
        ?string $activatedAt = null,
        bool $pending = false
    ): int {
        $schoolId = \App\Services\TenantContext::schoolId();
        $stmt = Database::connection()->prepare(
            'INSERT INTO users (username, password_hash, full_name, email, role_id, is_active, school_id, activated_at)
             VALUES (:username, :hash, :name, :email, :role, 1, :school, :activated)'
        );
        $stmt->execute([
            'username' => $username, 'hash' => $passwordHash, 'name' => $fullName,
            'email' => $email, 'role' => $roleId, 'school' => $schoolId,
            'activated' => $pending ? null : ($activatedAt ?? date('Y-m-d H:i:s')),
        ]);
        return (int) Database::connection()->lastInsertId();
    }

    /**
     * Force a credential change on next sign-in. This flag never carries a
     * password; it only makes the account holder choose one.
     */
    public function requirePasswordChange(int $id): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'UPDATE users SET must_change_password = ' . $this->booleanLiteral(true) . ',
                    session_epoch = session_epoch + 1
              WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
    }

    /** Mark a provisioned account as activated after its holder chose a password. */
    public function markActivated(int $id): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET activated_at = COALESCE(activated_at, :now) WHERE id = :id'
        );
        $stmt->execute(['now' => date('Y-m-d H:i:s'), 'id' => $id]);
    }

    /**
     * Replace only the hash after a successful sign-in with an older
     * algorithm. The session epoch is deliberately untouched: this is not a
     * credential change, so other sessions must not be signed out.
     */
    public function rehashPassword(int $id, string $passwordHash): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET password_hash = :hash WHERE id = :id'
        );
        $stmt->execute(['hash' => $passwordHash, 'id' => $id]);
    }

    public function update(int $id, string $username, string $fullName, int $roleId, ?string $email = null): void
    {
        // Scoped to the caller's school: an id in a form is not permission to
        // edit another tenant's account.
        $stmt = Database::connection()->prepare(
            'UPDATE users SET username = :username, full_name = :name, email = :email, role_id = :role
              WHERE id = :id AND school_id = :school'
        );
        $stmt->execute([
            'username' => $username, 'name' => $fullName, 'email' => $email,
            'role' => $roleId, 'id' => $id, 'school' => \App\Services\TenantContext::schoolId() ?? 1,
        ]);
    }

    public function setActive(int $id, bool $active): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET is_active = :active WHERE id = :id AND school_id = :school'
        );
        $stmt->execute([
            'active' => $active ? 1 : 0, 'id' => $id,
            'school' => \App\Services\TenantContext::schoolId() ?? 1,
        ]);
    }

    /** O-5's own restore invariant ("at least one active Administrator") re-used here as the same guard on every Users write that could ever violate it -- archiving, or editing a role away from admin. */
    public function countActiveAdmins(?int $excludingUserId = null): int
    {
        $sql = "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
                WHERE r.code = 'admin' AND u.is_active = 1";
        $schoolId = \App\Services\TenantContext::schoolId();
        if ($schoolId !== null) {
            $sql .= ' AND u.school_id = ' . $schoolId;
        }
        $params = [];
        if ($excludingUserId !== null) {
            $sql .= ' AND u.id != :excludeId';
            $params['excludeId'] = $excludingUserId;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<int, array{id:int, code:string, name_en:string, name_ar:string}> the fixed, code-defined roles table (admin/staff) -- for the Add/Edit form's role dropdown. */
    public function allRoles(): array
    {
        return Database::connection()->query('SELECT id, code, name_en, name_ar FROM roles ORDER BY id ASC')->fetchAll();
    }

    public function roleIdForCode(string $code): ?int
    {
        $stmt = Database::connection()->prepare('SELECT id FROM roles WHERE code = :code');
        $stmt->execute(['code' => $code]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }
}
