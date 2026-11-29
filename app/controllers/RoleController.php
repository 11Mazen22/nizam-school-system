<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\RoleRepository;
use App\Request;
use App\Services\RoleService;
use RuntimeException;

final class RoleController extends Controller
{
    public function __construct(
        private readonly RoleRepository $roles = new RoleRepository(),
        private readonly RoleService $service = new RoleService(),
    ) {
    }

    public function index(Request $request): void
    {
        $roles = $this->roles->all();
        $selectedId = (int) ($request->query('role') ?? ($roles[0]['id'] ?? 0));
        $selected = $selectedId > 0 ? $this->roles->find($selectedId) : null;
        if ($selected === null && $roles !== []) {
            $selected = $this->roles->find((int) $roles[0]['id']);
        }
        $permissions = $this->roles->permissions();
        $grouped = [];
        foreach ($permissions as $permission) {
            $grouped[(string) $permission['module']][] = $permission;
        }
        $this->view('settings/roles', [
            'roles' => $roles,
            'selected' => $selected,
            'permissions' => $permissions,
            'groupedPermissions' => $grouped,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $copyId = (int) $request->post('copy_role_id', '0');
            $permissions = $copyId > 0 ? $this->roles->permissionIds($copyId) : [];
            $id = $this->service->create(
                (string) $request->post('code', ''),
                (string) $request->post('name_en', ''),
                (string) $request->post('name_ar', ''),
                $permissions
            );
            Flash::success(__('roles.saved'));
            $this->redirect('/settings/roles?role=' . $id);
        } catch (RuntimeException $e) {
            Flash::error($this->message($e->getMessage()));
            $this->redirect('/settings/roles#new-role');
        }
    }

    public function update(Request $request): void
    {
        $id = (int) ($request->paramInt('id') ?? 0);
        try {
            $this->service->update(
                $id,
                (string) $request->post('name_en', ''),
                (string) $request->post('name_ar', ''),
                $request->postArray('permissions')
            );
            Flash::success(__('roles.saved'));
        } catch (RuntimeException $e) {
            Flash::error($this->message($e->getMessage()));
        }
        $this->redirect('/settings/roles?role=' . $id);
    }

    private function message(string $code): string
    {
        return match ($code) {
            RoleService::ERR_CODE => __('roles.error.code'),
            RoleService::ERR_NAME => __('roles.error.name'),
            RoleService::ERR_DUPLICATE => __('roles.error.duplicate'),
            RoleService::ERR_NOT_FOUND => __('roles.error.not_found'),
            default => __('error.500.title'),
        };
    }
}
