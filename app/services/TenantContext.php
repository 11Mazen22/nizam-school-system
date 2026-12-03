<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;

/**
 * The tenant a request belongs to.
 *
 * Nizam serves one installation per school offline and many schools from one
 * deployment online. In both cases every request must answer one question
 * before it reads a record: *which school is this?* This class is that single
 * answer. It is populated exactly once per request by TenantMiddleware from the
 * signed-in account (never from a query string, header or form field), and read
 * by repositories, the module gate and the layout.
 *
 * Two deliberate rules:
 *
 *  - A platform operator has NO school id. Operating the platform is not a
 *    licence to read a school's students; those screens require a school
 *    membership and a school permission.
 *  - A request with no authenticated account (login, setup, recovery) resolves
 *    to the installation's first school. That preserves every existing
 *    single-school deployment exactly as it was, and those routes cannot read
 *    school data anyway.
 */
final class TenantContext
{
    private static bool $resolved = false;
    private static ?int $schoolId = null;
    private static bool $platformAdmin = false;
    /** @var array<string,mixed>|null */
    private static ?array $school = null;

    /**
     * Shared multi-school operation is opt-in.
     *
     * A single-school installation is the default and the only deployment the
     * project has proven end to end. The platform console and school
     * provisioning stay unreachable until the operator explicitly enables
     * NIZAM_MULTI_SCHOOL=1, which is the documented signal that the remaining
     * cross-tenant query audit for that deployment has been completed.
     */
    public static function multiSchoolEnabled(): bool
    {
        return in_array(strtolower(trim((string) getenv('NIZAM_MULTI_SCHOOL'))), ['1', 'true', 'yes', 'on'], true);
    }

    public static function reset(): void
    {
        self::$resolved = false;
        self::$schoolId = null;
        self::$platformAdmin = false;
        self::$school = null;
    }

    public static function set(?int $schoolId, bool $platformAdmin = false): void
    {
        self::$resolved = true;
        self::$schoolId = $schoolId !== null && $schoolId > 0 ? $schoolId : null;
        self::$platformAdmin = $platformAdmin;
        self::$school = null;
    }

    /** Populate from an already-loaded users row (login, tests). */
    public static function fromUser(array $user): void
    {
        $schoolId = isset($user['school_id']) && $user['school_id'] !== null
            ? (int) $user['school_id']
            : null;
        self::set($schoolId, dbBool($user['is_platform_admin'] ?? false));
    }

    public static function isPlatformAdmin(): bool
    {
        self::resolve();

        return self::$platformAdmin;
    }

    /**
     * The active school id, or null for a platform operator.
     *
     * A legacy installation that has not been through migration 116's backfill
     * still resolves to school 1, never to "all schools".
     */
    public static function schoolId(): ?int
    {
        self::resolve();
        if (self::$schoolId !== null) {
            return self::$schoolId;
        }

        return self::$platformAdmin ? null : 1;
    }

    public static function requireSchoolId(): int
    {
        $id = self::schoolId();
        if ($id === null) {
            throw new \RuntimeException('tenant_required');
        }

        return $id;
    }

    /** @return array<string,mixed>|null */
    public static function school(): ?array
    {
        self::resolve();
        $id = self::schoolId();
        if ($id === null) {
            return null;
        }
        if (self::$school === null) {
            $stmt = Database::connection()->prepare(
                'SELECT * FROM schools WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch();
            self::$school = $row === false ? null : $row;
        }

        return self::$school;
    }

    private static function resolve(): void
    {
        if (self::$resolved) {
            return;
        }
        self::$resolved = true;

        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            if (array_key_exists('school_id', $_SESSION) || !empty($_SESSION['is_platform_admin'])) {
                self::$schoolId = isset($_SESSION['school_id']) && $_SESSION['school_id'] !== null
                    ? (int) $_SESSION['school_id']
                    : null;
                self::$platformAdmin = !empty($_SESSION['is_platform_admin']);

                return;
            }
            if (!empty($_SESSION['user_id'])) {
                $stmt = Database::connection()->prepare(
                    'SELECT school_id, is_platform_admin FROM users WHERE id = :id LIMIT 1'
                );
                $stmt->execute(['id' => (int) $_SESSION['user_id']]);
                $row = $stmt->fetch();
                if ($row !== false) {
                    self::$schoolId = $row['school_id'] === null ? null : (int) $row['school_id'];
                    self::$platformAdmin = dbBool($row['is_platform_admin']);
                }
            }
        }
    }
}
