<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Request;
use App\Response;
use App\Services\ModuleManager;
use App\Services\PlatformService;
use App\Services\TenantContext;
use InvalidArgumentException;
use RuntimeException;

/**
 * The platform console: the operator's view of the schools this installation
 * serves.
 *
 * It is deliberately NOT a super-administrator screen. It can register a
 * school, suspend one and set its module entitlements; it cannot open a
 * student record, an examination result or a family's invoice. A platform
 * account has no school_id, so the tenant-scoped screens have nothing to
 * resolve and refuse it.
 */
final class PlatformController extends Controller
{
    public function __construct(
        private readonly PlatformService $platform = new PlatformService(),
    ) {
    }

    /** GET /platform */
    public function index(Request $request): void
    {
        $this->guardPlatform();

        $this->view('platform/index', [
            'schools' => $this->platform->schools(),
            'statistics' => $this->platform->statistics(),
            'audit' => $this->platform->audit(8),
        ]);
    }

    /** GET /platform/schools/create */
    public function create(Request $request): void
    {
        $this->guardPermission('platform.manage');

        $this->view('platform/create', [
            'old' => [],
            'error' => null,
        ]);
    }

    /** POST /platform/schools */
    public function store(Request $request): void
    {
        $this->guardPermission('platform.manage');

        $input = [
            'name' => (string) $request->post('name', ''),
            'name_ar' => (string) $request->post('name_ar', ''),
            'slug' => (string) $request->post('slug', ''),
            'default_locale' => (string) $request->post('default_locale', 'ar'),
            'admin_full_name' => (string) $request->post('admin_full_name', ''),
            'admin_username' => (string) $request->post('admin_username', ''),
            'admin_email' => (string) $request->post('admin_email', ''),
        ];

        try {
            $result = $this->platform->provision($input, (int) ($_SESSION['user_id'] ?? 0) ?: null);
        } catch (InvalidArgumentException $e) {
            $this->view('platform/create', [
                'old' => $input,
                'error' => $e->getMessage(),
            ]);
            return;
        } catch (RuntimeException $e) {
            $this->view('platform/create', [
                'old' => $input,
                'error' => 'provision_failed',
            ]);
            return;
        }

        if (($result['code'] ?? '') === '') {
            Flash::success(__('platform.created', ['name' => $input['name']]));
            Response::redirect('/platform/schools/' . $result['school_id']);
            return;
        }

        $this->view('users/activation-code', [
            'code' => $result['code'],
            'code_prefix' => $result['code_prefix'],
            'purpose' => \App\Services\AccountActivationService::PURPOSE_ACTIVATION,
            'username' => $result['admin_username'],
            'full_name' => $result['admin_full_name'],
            'expires_at' => $result['expires_at'],
            'backUrl' => '/platform/schools/' . $result['school_id'],
            'backLabel' => __('platform.back_to_school'),
        ]);
    }

    /** GET /platform/schools/{id} */
    public function show(Request $request): void
    {
        $this->guardPlatform();

        $id = $request->paramInt('id');
        $school = $id === null ? null : $this->platform->find($id);
        if ($school === null) {
            Response::redirect('/platform');

            return;
        }

        $this->view('platform/show', [
            'school' => $school,
            'modules' => ModuleManager::forSchool((int) $school['id'])->all(),
            'audit' => $this->platform->audit(30),
        ]);
    }

    /** POST /platform/schools/{id} */
    public function update(Request $request): void
    {
        $this->guardPermission('platform.manage');

        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/platform');

            return;
        }

        try {
            $this->platform->update($id, [
                'name' => (string) $request->post('name', ''),
                'name_ar' => (string) $request->post('name_ar', ''),
                'slug' => (string) $request->post('slug', ''),
                'default_locale' => (string) $request->post('default_locale', 'ar'),
            ], (int) ($_SESSION['user_id'] ?? 0) ?: null);
            Flash::success(__('platform.saved'));
        } catch (InvalidArgumentException $e) {
            Flash::error(__('platform.invalid_input'));
        } catch (RuntimeException $e) {
            Flash::error(__('platform.invalid_input'));
        }

        Response::redirect('/platform/schools/' . $id);
    }

    /** POST /platform/schools/{id}/status */
    public function setStatus(Request $request): void
    {
        $this->guardPermission('platform.manage');

        $id = $request->paramInt('id');
        $status = (string) $request->post('status', '');
        if ($id === null) {
            Response::redirect('/platform');

            return;
        }

        try {
            $this->platform->setStatus($id, $status, (int) ($_SESSION['user_id'] ?? 0) ?: null);
            Flash::success(__('platform.status_saved'));
        } catch (InvalidArgumentException $e) {
            Flash::error(__('platform.invalid_input'));
        }

        Response::redirect('/platform/schools/' . $id);
    }

    /** POST /platform/schools/{id}/modules/{key} */
    public function toggleModule(Request $request): void
    {
        $this->guardPermission('platform.manage');

        $id = $request->paramInt('id');
        $key = $request->paramString('key');
        if ($id === null || $key === null) {
            Response::redirect('/platform');

            return;
        }

        $enable = (bool) $request->post('enable', false);
        $result = ModuleManager::forSchool($id)->setEnabled($key, $enable);
        if ($result['success']) {
            $this->platform->logAudit(
                (int) ($_SESSION['user_id'] ?? 0) ?: null,
                'school.module',
                $id,
                ($enable ? 'Enabled' : 'Disabled') . ' ' . $key
            );
            Flash::success(__('platform.module_toggled', ['module' => moduleLabel($key)]));
        } else {
            Flash::error(__('platform.module_error', ['reason' => (string) ($result['error'] ?? '')]));
        }

        Response::redirect('/platform/schools/' . $id);
    }

    private function guardPlatform(): void
    {
        if (!TenantContext::multiSchoolEnabled()) {
            http_response_code(404);
            require dirname(__DIR__, 2) . '/views/errors/404.php';
            exit;
        }
        if (!TenantContext::isPlatformAdmin()) {
            http_response_code(403);
            require dirname(__DIR__, 2) . '/views/errors/403.php';
            exit;
        }
    }

    private function guardPermission(string $code): void
    {
        $this->guardPlatform();
        if (!hasPermission($code)) {
            http_response_code(403);
            require dirname(__DIR__, 2) . '/views/errors/403.php';
            exit;
        }
    }
}
