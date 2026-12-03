<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

/**
 * Platform operation: registering schools, their first administrator and their
 * module entitlements.
 *
 * This is the only code path that creates a school. It runs as one transaction:
 * a half-provisioned school (a registry row with no administrator, or modules
 * with no school) would be a support incident, so either every step commits or
 * none does. The platform operator never becomes a member of the school.
 */
final class PlatformService
{
    public const STATUSES = ['provisioning', 'active', 'suspended'];

    /**
     * The registry, with the population each school actually holds. Counts are
     * read from the tenant rows themselves, not from a cached number, so the
     * console cannot claim a school has 400 students after they were archived.
     *
     * @return list<array<string,mixed>>
     */
    public function schools(): array
    {
        $rows = Database::connection()->query(
            'SELECT s.id, s.name, s.name_ar, s.slug, s.status, s.created_at, s.provisioned_at,
                    (SELECT COUNT(*) FROM students st WHERE st.school_id = s.id AND st.status = \'active\') AS students,
                    (SELECT COUNT(*) FROM teachers t WHERE t.school_id = s.id AND t.status = \'active\') AS teachers,
                    (SELECT COUNT(*) FROM users u WHERE u.school_id = s.id AND u.is_active = 1) AS accounts,
                    (SELECT COUNT(*) FROM academic_years y WHERE y.school_id = s.id AND y.is_active = 1) AS active_years
             FROM schools s
             ORDER BY s.id ASC'
        )->fetchAll() ?: [];

        foreach ($rows as &$row) {
            $row['students'] = (int) $row['students'];
            $row['teachers'] = (int) $row['teachers'];
            $row['accounts'] = (int) $row['accounts'];
            $row['active_years'] = (int) $row['active_years'];
        }
        unset($row);

        return $rows;
    }

    public function find(int $schoolId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM schools WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $schoolId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Register a school, its first administrator and its module entitlements.
     *
     * The administrator is a member of the new school and receives the ordinary
     * `admin` role. The platform operator is recorded in the audit trail and
     * gains no membership.
     *
     * @param array<string,mixed> $input
     * @return array{school_id:int, admin_id:int}
     * @throws InvalidArgumentException validation code
     * @throws RuntimeException provisioning failure code
     */
    public function provision(array $input, ?int $actorId): array
    {
        if (!\App\Services\TenantContext::multiSchoolEnabled()) {
            throw new \RuntimeException('Shared multi-school provisioning is disabled on this installation.');
        }

        $name = trim((string) ($input['name'] ?? ''));
        $nameAr = trim((string) ($input['name_ar'] ?? ''));
        $slug = strtolower(trim((string) ($input['slug'] ?? '')));
        $adminName = trim((string) ($input['admin_full_name'] ?? ''));
        $adminUsername = trim((string) ($input['admin_username'] ?? ''));
        $adminEmail = trim((string) ($input['admin_email'] ?? ''));
        $locale = (string) ($input['default_locale'] ?? 'ar');

        if ($name === '' || mb_strlen($name) > 150) {
            throw new InvalidArgumentException('name');
        }
        if ($nameAr === '' || mb_strlen($nameAr) > 150) {
            throw new InvalidArgumentException('name_ar');
        }
        if (preg_match('/^[a-z0-9](?:[a-z0-9-]{1,78}[a-z0-9])$/', $slug) !== 1) {
            throw new InvalidArgumentException('slug');
        }
        if ($adminName === '' || mb_strlen($adminName) > 150) {
            throw new InvalidArgumentException('admin_name');
        }
        if (preg_match('/^[A-Za-z0-9._-]{3,50}$/', $adminUsername) !== 1) {
            throw new InvalidArgumentException('admin_username');
        }
        if ($adminEmail !== '' && filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('admin_email');
        }
        if (!in_array($locale, ['ar', 'en'], true)) {
            throw new InvalidArgumentException('locale');
        }

        $pdo = Database::connection();
        if ((new \App\Repositories\SchoolRepository())->slugExists($slug)) {
            throw new InvalidArgumentException('slug_taken');
        }
        if ((new \App\Repositories\UserRepository())->usernameExists($adminUsername)) {
            throw new InvalidArgumentException('username_taken');
        }

        $adminRoleId = (new \App\Repositories\UserRepository())->roleIdForCode('admin');
        if ($adminRoleId === null) {
            throw new RuntimeException('admin_role_missing');
        }

        $pdo->beginTransaction();
        try {
            $schoolId = Database::insert(
                $pdo,
                'INSERT INTO schools (slug, name, name_ar, default_locale, status)
                 VALUES (:slug, :name, :name_ar, :locale, :status)',
                [
                    'slug' => $slug, 'name' => $name, 'name_ar' => $nameAr,
                    'locale' => $locale, 'status' => 'provisioning',
                ]
            );

            // The new school starts with the installation's configured defaults
            // (working week, currency, thresholds) and can then diverge. Copying
            // is deliberate: a blank settings row would make attendance and
            // finance screens fall back to hardcoded guesses.
            $copy = $pdo->prepare(
                'INSERT INTO settings (school_id, setting_key, value, value_type)
                 SELECT :new, setting_key, value, value_type FROM settings WHERE school_id = 1'
            );
            $copy->execute(['new' => $schoolId]);

            (new \App\Repositories\ModuleRepository())->seedDefaultsForSchool($schoolId, $actorId);

            // The first administrator chooses their own password when they
            // redeem a one-time activation code. The platform operator never
            // supplies or sees one, and the account starts pending.
            $placeholder = PasswordHasher::hash(bin2hex(random_bytes(32)));
            $adminId = Database::insert(
                $pdo,
                'INSERT INTO users (school_id, username, password_hash, full_name, email, role_id, is_active, is_platform_admin, activated_at)
                 VALUES (:school, :username, :hash, :name, :email, :role, 1, 0, NULL)',
                [
                    'school' => $schoolId,
                    'username' => $adminUsername,
                    'hash' => $placeholder,
                    'name' => $adminName,
                    'email' => $adminEmail === '' ? null : $adminEmail,
                    'role' => $adminRoleId,
                ]
            );

            $now = date('Y-m-d H:i:s');
            $pdo->prepare('UPDATE schools SET status = :status, provisioned_at = :now WHERE id = :id')
                ->execute(['status' => 'active', 'now' => $now, 'id' => $schoolId]);

            $this->recordAudit(
                $pdo,
                $actorId,
                'school.provisioned',
                $schoolId,
                sprintf('Registered %s (%s) with administrator %s', $name, $slug, $adminUsername)
            );

            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            throw new RuntimeException('provision_failed', 0, $e);
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        // The school and its pending administrator are committed. Mint the
        // one-time code the platform operator will hand to that administrator.
        $code = (new AccountActivationService())->issue(
            $adminId,
            $actorId,
            AccountActivationService::PURPOSE_ACTIVATION
        );

        return [
            'school_id' => $schoolId,
            'admin_id' => $adminId,
            'admin_username' => $adminUsername,
            'admin_full_name' => $adminName,
            'code' => $code['status'] === 'ok' ? $code['code'] : '',
            'code_prefix' => $code['status'] === 'ok' ? $code['code_prefix'] : '',
            'expires_at' => $code['status'] === 'ok' ? $code['expires_at'] : '',
        ];
    }

    /**
     * Edit a school's registry identity. Academic data, modules and users are
     * untouched: this changes how the school is named and addressed, not what
     * it contains.
     *
     * @param array<string,mixed> $input
     * @throws InvalidArgumentException validation code
     */
    public function update(int $schoolId, array $input, ?int $actorId): void
    {
        $school = $this->find($schoolId);
        if ($school === null) {
            throw new InvalidArgumentException('not_found');
        }

        $name = trim((string) ($input['name'] ?? ''));
        $nameAr = trim((string) ($input['name_ar'] ?? ''));
        $slug = strtolower(trim((string) ($input['slug'] ?? '')));
        $locale = (string) ($input['default_locale'] ?? 'ar');

        if ($name === '' || mb_strlen($name) > 150) {
            throw new InvalidArgumentException('name');
        }
        if ($nameAr === '' || mb_strlen($nameAr) > 150) {
            throw new InvalidArgumentException('name_ar');
        }
        if (preg_match('/^[a-z0-9](?:[a-z0-9-]{1,78}[a-z0-9])$/', $slug) !== 1) {
            throw new InvalidArgumentException('slug');
        }
        if (!in_array($locale, ['ar', 'en'], true)) {
            throw new InvalidArgumentException('locale');
        }
        if ((new \App\Repositories\SchoolRepository())->slugExists($slug, $schoolId)) {
            throw new InvalidArgumentException('slug_taken');
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE schools SET name = :name, name_ar = :name_ar, slug = :slug, default_locale = :locale
                  WHERE id = :id'
            )->execute([
                'name' => $name, 'name_ar' => $nameAr, 'slug' => $slug,
                'locale' => $locale, 'id' => $schoolId,
            ]);
            $this->recordAudit(
                $pdo,
                $actorId,
                'school.updated',
                $schoolId,
                sprintf('Updated identity for %s (%s)', $name, $slug)
            );
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Suspend or reactivate a school.
     *
     * Suspension stops sign-in (TenantMiddleware refuses the session) but
     * deletes nothing: attendance, results, invoices and audit history remain
     * intact for the day the school returns or its records are exported.
     */
    public function setStatus(int $schoolId, string $status, ?int $actorId): void
    {
        if (!in_array($status, self::STATUSES, true) || $status === 'provisioning') {
            throw new InvalidArgumentException('status');
        }
        $school = $this->find($schoolId);
        if ($school === null) {
            throw new InvalidArgumentException('not_found');
        }

        $pdo = Database::connection();
        $pdo->prepare('UPDATE schools SET status = :status WHERE id = :id')
            ->execute(['status' => $status, 'id' => $schoolId]);
        // Suspension is enforced by TenantMiddleware against the school row,
        // not by mass-disabling accounts: reactivating a school must not also
        // revive accounts an administrator had deliberately switched off.

        $this->recordAudit(
            $pdo,
            $actorId,
            'school.status',
            $schoolId,
            sprintf('%s -> %s', (string) $school['status'], $status)
        );
    }

    /**
     * Append one operator action outside an existing service transaction.
     * Controllers call this instead of touching the audit table directly.
     */
    public function logAudit(?int $actorId, string $action, ?int $schoolId, string $detail): void
    {
        $this->recordAudit(Database::connection(), $actorId, $action, $schoolId, $detail);
    }

    public function recordAudit(\PDO $pdo, ?int $actorId, string $action, ?int $schoolId, string $detail): void
    {
        $pdo->prepare(
            'INSERT INTO platform_audit_events (actor_user_id, action, school_id, detail, happened_at)
             VALUES (:actor, :action, :school, :detail, :now)'
        )->execute([
            'actor' => $actorId,
            'action' => $action,
            'school' => $schoolId,
            'detail' => $detail,
            'now' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function audit(int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));
        $stmt = Database::connection()->prepare(
            'SELECT e.*, u.full_name AS actor_name, s.name AS school_name
             FROM platform_audit_events e
             LEFT JOIN users u ON u.id = e.actor_user_id
             LEFT JOIN schools s ON s.id = e.school_id
             ORDER BY e.happened_at DESC, e.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed> */
    public function statistics(): array
    {
        return [
            'schools' => (int) Database::connection()->query('SELECT COUNT(*) FROM schools')->fetchColumn(),
            'active_schools' => (int) Database::connection()->query(
                "SELECT COUNT(*) FROM schools WHERE status = 'active'"
            )->fetchColumn(),
            'students' => (int) Database::connection()->query(
                "SELECT COUNT(*) FROM students WHERE status = 'active'"
            )->fetchColumn(),
            'teachers' => (int) Database::connection()->query(
                "SELECT COUNT(*) FROM teachers WHERE status = 'active'"
            )->fetchColumn(),
            'accounts' => (int) Database::connection()->query(
                'SELECT COUNT(*) FROM users WHERE is_active = 1'
            )->fetchColumn(),
        ];
    }
}
