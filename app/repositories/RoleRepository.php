<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class RoleRepository
{
    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return Database::connection()->query(
            'SELECT r.*,
                    (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS user_count,
                    (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS permission_count
             FROM roles r
             ORDER BY CASE WHEN r.code = \'admin\' THEN 0 WHEN r.code = \'owner\' THEN 1 ELSE 2 END,
                      r.name_en ASC, r.id ASC'
        )->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.*,
                    (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS user_count
             FROM roles r WHERE r.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $role = $stmt->fetch();
        if ($role === false) {
            return null;
        }
        $role['permission_ids'] = $this->permissionIds($id);
        return $role;
    }

    /** @return list<array{id:int,code:string,name_en:string,name_ar:string,module:string}> */
    public function permissions(): array
    {
        return Database::connection()->query(
            'SELECT id, code, name_en, name_ar, module FROM permissions ORDER BY module ASC, code ASC'
        )->fetchAll() ?: [];
    }

    /** @return list<int> */
    public function permissionIds(int $roleId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT permission_id FROM role_permissions WHERE role_id = :role ORDER BY permission_id'
        );
        $stmt->execute(['role' => $roleId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    /** @param list<int> $ids @return list<int> */
    public function existingPermissionIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $stmt = Database::connection()->prepare(
            'SELECT id FROM permissions WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id'
        );
        $stmt->execute($ids);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    /** @return list<int> */
    public function allPermissionIds(): array
    {
        return array_map('intval', Database::connection()->query('SELECT id FROM permissions ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    public function codeExists(string $code): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM roles WHERE code = :code');
        $stmt->execute(['code' => $code]);
        return $stmt->fetchColumn() !== false;
    }

    public function create(string $code, string $nameEn, string $nameAr): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO roles (code, name_en, name_ar) VALUES (:code, :en, :ar)'
        );
        $stmt->execute(['code' => $code, 'en' => $nameEn, 'ar' => $nameAr]);
        return (int) Database::connection()->lastInsertId();
    }

    public function updateNames(int $id, string $nameEn, string $nameAr): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE roles SET name_en = :en, name_ar = :ar WHERE id = :id'
        );
        $stmt->execute(['en' => $nameEn, 'ar' => $nameAr, 'id' => $id]);
    }

    /** @param list<int> $permissionIds */
    public function syncPermissions(int $roleId, array $permissionIds): void
    {
        $pdo = Database::connection();
        $delete = $pdo->prepare('DELETE FROM role_permissions WHERE role_id = :role');
        $delete->execute(['role' => $roleId]);
        if ($permissionIds === []) {
            return;
        }
        $insert = $pdo->prepare(
            'INSERT INTO role_permissions (role_id, permission_id) VALUES (:role, :permission)'
        );
        foreach ($permissionIds as $permissionId) {
            $insert->execute(['role' => $roleId, 'permission' => $permissionId]);
        }
    }
}
