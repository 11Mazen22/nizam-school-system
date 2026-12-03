<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class ModuleRepository
{
    /**
     * @return array<int, array{
     *   id: int,
     *   module_key: string,
     *   name_en: string,
     *   name_ar: string,
     *   description_en: ?string,
     *   description_ar: ?string,
     *   category: string,
     *   is_enabled: int|bool,
     *   is_core: int|bool,
     *   settings: ?string,
     *   installed_at: string,
     *   updated_at: string
     * }>
     */
    public function all(): array
    {
        $stmt = Database::connection()->query(
            'SELECT id, module_key, name_en, name_ar, description_en, description_ar,
                    category, is_enabled, is_core, settings, installed_at, updated_at
             FROM installed_modules
             ORDER BY is_core DESC, id ASC'
        );
        return $stmt->fetchAll() ?: [];
    }

    public function find(string $moduleKey): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, module_key, name_en, name_ar, description_en, description_ar,
                    category, is_enabled, is_core, settings, installed_at, updated_at
             FROM installed_modules
             WHERE module_key = :key
             LIMIT 1'
        );
        $stmt->execute(['key' => $moduleKey]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function isEnabled(string $moduleKey): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT is_enabled FROM installed_modules WHERE module_key = :key LIMIT 1'
        );
        $stmt->execute(['key' => $moduleKey]);
        $val = $stmt->fetchColumn();
        return $val !== false && dbBool($val);
    }

    /**
     * The module catalog as one school sees it: the catalog's own defaults,
     * overridden by that school's explicit activation rows. A school that has
     * never touched a module inherits the catalog default, so an upgrade never
     * silently switches a capability off.
     *
     * @return array<int,array<string,mixed>>
     */
    public function allForSchool(int $schoolId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.id, m.module_key, m.name_en, m.name_ar, m.description_en, m.description_ar,
                    m.category, COALESCE(sm.is_enabled, m.is_enabled) AS is_enabled,
                    m.is_core, m.settings, m.installed_at, m.updated_at
             FROM installed_modules m
             LEFT JOIN school_modules sm
                    ON sm.module_key = m.module_key AND sm.school_id = :school
             ORDER BY m.is_core DESC, m.id ASC'
        );
        $stmt->execute(['school' => $schoolId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,bool> */
    public function enabledMapForSchool(int $schoolId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.module_key, COALESCE(sm.is_enabled, m.is_enabled) AS is_enabled
             FROM installed_modules m
             LEFT JOIN school_modules sm
                    ON sm.module_key = m.module_key AND sm.school_id = :school'
        );
        $stmt->execute(['school' => $schoolId]);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(string) $row['module_key']] = dbBool($row['is_enabled']);
        }

        return $map;
    }

    /**
     * Activate/deactivate one module for one school. The upsert is the same
     * contract on both engines; the table is the record of who changed it and
     * when, which the platform audit trail references.
     */
    public function setEnabledForSchool(int $schoolId, string $moduleKey, bool $enabled, ?int $actorId): void
    {
        $pdo = Database::connection();
        $value = $enabled ? 1 : 0;
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? 'INSERT INTO school_modules (school_id, module_key, is_enabled, updated_by, updated_at)
               VALUES (:school, :key, :enabled, :actor, :now)
               ON CONFLICT (school_id, module_key) DO UPDATE
                 SET is_enabled = EXCLUDED.is_enabled, updated_by = EXCLUDED.updated_by, updated_at = EXCLUDED.updated_at'
            : 'INSERT INTO school_modules (school_id, module_key, is_enabled, updated_by, updated_at)
               VALUES (:school, :key, :enabled, :actor, :now)
               ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled),
                 updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)';
        $pdo->prepare($sql)->execute([
            'school' => $schoolId,
            'key' => $moduleKey,
            'enabled' => $value,
            'actor' => $actorId,
            'now' => date('Y-m-d H:i:s'),
        ]);
    }

    /** Seed a newly provisioned school with the catalog's own defaults. */
    public function seedDefaultsForSchool(int $schoolId, ?int $actorId = null): void
    {
        $pdo = Database::connection();
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? 'INSERT INTO school_modules (school_id, module_key, is_enabled, updated_by, updated_at)
               SELECT :school, m.module_key, CASE WHEN m.is_enabled THEN 1 ELSE 0 END, :actor, :now
               FROM installed_modules m
               ON CONFLICT (school_id, module_key) DO NOTHING'
            : 'INSERT IGNORE INTO school_modules (school_id, module_key, is_enabled, updated_by, updated_at)
               SELECT :school, m.module_key, m.is_enabled, :actor, :now FROM installed_modules m';
        $pdo->prepare($sql)->execute([
            'school' => $schoolId,
            'actor' => $actorId,
            'now' => date('Y-m-d H:i:s'),
        ]);
    }

    public function setEnabled(string $moduleKey, bool $enabled): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE installed_modules
             SET is_enabled = ' . ($enabled ? 'TRUE' : 'FALSE') . ', updated_at = :now
             WHERE module_key = :key AND is_core = FALSE'
        );
        $stmt->execute([
            'now'     => date('Y-m-d H:i:s'),
            'key'     => $moduleKey,
        ]);
    }
}
