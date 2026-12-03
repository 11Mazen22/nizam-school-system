<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use App\Services\TenantContext;
use PDO;

/**
 * Settings are per school.
 *
 * The key space is still the documented catalog, but ownership is the tenant:
 * two schools may both have `finance.currency_position` and they do not share
 * a value. A platform operator has no school and therefore no settings row to
 * read; callers on the platform console read the school's row explicitly.
 */
final class SettingsRepository
{
    public function find(string $key): ?array
    {
        $schoolId = TenantContext::schoolId() ?? 1;
        $stmt = Database::connection()->prepare(
            'SELECT setting_key, value, value_type FROM settings
              WHERE school_id = :school AND setting_key = :key'
        );
        $stmt->execute(['school' => $schoolId, 'key' => $key]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function findForSchool(int $schoolId, string $key): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT setting_key, value, value_type FROM settings
              WHERE school_id = :school AND setting_key = :key'
        );
        $stmt->execute(['school' => $schoolId, 'key' => $key]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Insert a default only when the key has no row for this school. Used for
     * generated, stable values (the recovery site code) where two first
     * visitors must converge on one value instead of overwriting each other.
     */
    public function setIfAbsent(string $key, string $value, string $valueType): void
    {
        $pdo = Database::connection();
        $schoolId = TenantContext::schoolId() ?? 1;
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? 'INSERT INTO settings (school_id, setting_key, value, value_type)
               VALUES (:school, :key, :value, :type)
               ON CONFLICT (school_id, setting_key) DO NOTHING'
            : 'INSERT IGNORE INTO settings (school_id, setting_key, value, value_type)
               VALUES (:school, :key, :value, :type)';
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['school' => $schoolId, 'key' => $key, 'value' => $value, 'type' => $valueType]);
    }

    public function set(string $key, string $value, string $valueType): void
    {
        $pdo = Database::connection();
        $schoolId = TenantContext::schoolId() ?? 1;
        // Same upsert, two dialects -- see SubjectStaffingRequirementRepository::upsert()'s note.
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? 'INSERT INTO settings (school_id, setting_key, value, value_type)
               VALUES (:school, :key, :value, :type)
               ON CONFLICT (school_id, setting_key)
               DO UPDATE SET value = :value2, value_type = :type2'
            : 'INSERT INTO settings (school_id, setting_key, value, value_type)
               VALUES (:school, :key, :value, :type)
               ON DUPLICATE KEY UPDATE value = :value2, value_type = :type2';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'school' => $schoolId, 'key' => $key, 'value' => $value, 'type' => $valueType,
            'value2' => $value, 'type2' => $valueType,
        ]);
    }
}
