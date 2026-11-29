<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\RoleRepository;
use RuntimeException;

final class RoleService
{
    public const ERR_CODE = 'invalid_code';
    public const ERR_NAME = 'invalid_name';
    public const ERR_DUPLICATE = 'duplicate';
    public const ERR_NOT_FOUND = 'not_found';

    public function __construct(private readonly RoleRepository $roles = new RoleRepository())
    {
    }

    /** @param list<int|string> $permissionIds */
    public function create(string $code, string $nameEn, string $nameAr, array $permissionIds = []): int
    {
        $code = strtolower(trim($code));
        [$nameEn, $nameAr] = $this->names($nameEn, $nameAr);
        if (!preg_match('/^[a-z][a-z0-9_]{2,39}$/', $code)) {
            throw new RuntimeException(self::ERR_CODE);
        }
        if ($this->roles->codeExists($code)) {
            throw new RuntimeException(self::ERR_DUPLICATE);
        }
        $permissions = $this->roles->existingPermissionIds(array_map('intval', $permissionIds));
        $id = DbTransaction::run(function () use ($code, $nameEn, $nameAr, $permissions): int {
            $id = $this->roles->create($code, $nameEn, $nameAr);
            $this->roles->syncPermissions($id, $permissions);
            return $id;
        });
        ActivityLogger::log('role.created', 'roles', $id, 'Role created: ' . $code, ['permission_count' => count($permissions)]);
        return $id;
    }

    /** @param list<int|string> $permissionIds */
    public function update(int $id, string $nameEn, string $nameAr, array $permissionIds): void
    {
        $role = $this->roles->find($id);
        if ($role === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        [$nameEn, $nameAr] = $this->names($nameEn, $nameAr);
        // Administrator is the recovery authority. Its complete catalogue is
        // an invariant, not a collection of checkboxes that can lock the school
        // out of its own installation.
        $permissions = (string) $role['code'] === 'admin'
            ? $this->roles->allPermissionIds()
            : $this->roles->existingPermissionIds(array_map('intval', $permissionIds));

        // A permission change is an authority change. An auditor reading the
        // log must be able to see exactly which codes were granted or removed,
        // not merely that "the count changed" -- two edits can leave the same
        // count while moving real authority between people.
        $before = $this->codes($this->roles->permissionIds($id));
        $after = $this->codes($permissions);
        $added = array_values(array_diff($after, $before));
        $removed = array_values(array_diff($before, $after));

        DbTransaction::run(function () use ($id, $nameEn, $nameAr, $permissions): void {
            $this->roles->updateNames($id, $nameEn, $nameAr);
            $this->roles->syncPermissions($id, $permissions);
        });
        ActivityLogger::log('role.updated', 'roles', $id, 'Role authority updated', [
            'code' => (string) $role['code'],
            'permission_count' => count($permissions),
            'before_count' => count($before),
            'added' => $added,
            'removed' => $removed,
            'name_changed' => (string) $role['name_en'] !== $nameEn || (string) $role['name_ar'] !== $nameAr,
        ]);
    }

    /**
     * Map permission ids to their stable codes, preserving catalogue order so
     * the audit diff reads the same way every time.
     *
     * @param list<int> $ids
     * @return list<string>
     */
    private function codes(array $ids): array
    {
        $byId = [];
        foreach ($this->roles->permissions() as $permission) {
            $byId[(int) $permission['id']] = (string) $permission['code'];
        }
        $codes = [];
        foreach ($ids as $id) {
            if (isset($byId[(int) $id])) {
                $codes[] = $byId[(int) $id];
            }
        }

        return array_values(array_unique($codes));
    }

    /** @return array{string,string} */
    private function names(string $nameEn, string $nameAr): array
    {
        $nameEn = trim($nameEn);
        $nameAr = trim($nameAr);
        if (mb_strlen($nameEn) < 2 || mb_strlen($nameEn) > 60 || mb_strlen($nameAr) < 2 || mb_strlen($nameAr) > 60) {
            throw new RuntimeException(self::ERR_NAME);
        }
        return [$nameEn, $nameAr];
    }
}
