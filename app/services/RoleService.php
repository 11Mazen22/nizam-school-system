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

    /**
     * Permission codes that belong to the learner alone and are never part of
     * the administrator's recovery catalogue (migration 113). A learner writes
     * their own reflection; an adult account must not be able to author one on
     * a learner's behalf, even through the "restore the administrator" path.
     */
    private const LEARNER_EXCLUSIVE = ['reflections.write'];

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
        $permissions = $code === 'platform_admin'
            ? $this->roles->existingPermissionIds(array_map('intval', $permissionIds))
            : $this->withoutPlatform($this->roles->existingPermissionIds(array_map('intval', $permissionIds)));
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
        // out of its own installation -- but "complete" excludes the codes the
        // catalogue reserves to the learner (migration 113), which no role edit
        // may hand back to an adult.
        $permissions = (string) $role['code'] === 'admin'
            ? $this->administratorCatalogue()
            : $this->roles->existingPermissionIds(array_map('intval', $permissionIds));
        if ((string) $role['code'] !== 'platform_admin') {
            $permissions = $this->withoutPlatform($permissions);
        }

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
     * The administrator's recovery catalogue: every permission except the codes
     * reserved to the learner. Filtering by code rather than by hard-coded id
     * keeps this correct on an installation whose catalogue grew or was rebuilt.
     *
     * @return list<int>
     */
    /**
     * School roles may never hold a platform permission: operating the
     * registry is a separate identity (platform_admin) with no school
     * membership, not a checkbox on a school administrator.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    private function withoutPlatform(array $ids): array
    {
        $platform = [];
        foreach ($this->roles->permissions() as $permission) {
            if (str_starts_with((string) $permission['code'], 'platform.')) {
                $platform[] = (int) $permission['id'];
            }
        }

        return array_values(array_diff($ids, $platform));
    }

    private function administratorCatalogue(): array
    {
        $excluded = [];
        foreach ($this->roles->permissions() as $permission) {
            $code = (string) $permission['code'];
            if (in_array($code, self::LEARNER_EXCLUSIVE, true) || str_starts_with($code, 'platform.')) {
                $excluded[] = (int) $permission['id'];
            }
        }

        return array_values(array_filter(
            $this->roles->allPermissionIds(),
            static fn (int $id): bool => !in_array($id, $excluded, true)
        ));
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
