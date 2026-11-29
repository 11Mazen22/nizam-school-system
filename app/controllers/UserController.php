<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\UserRepository;
use App\Request;
use App\Services\AssistedRecoveryService;
use App\Services\RecoveryKeyService;
use App\Services\RecoverySettingsService;
use App\Services\UserService;
use RuntimeException;

/** §Q screen inventory: "Users | List, Add/Edit (Administrator only)" -- entirely gated on users.manage, no separate view permission (§J lists only the one code). */
final class UserController extends Controller
{
    public function __construct(
        private readonly UserRepository $users = new UserRepository(),
        private readonly UserService $service = new UserService(),
    ) {
    }

    public function index(Request $request): void
    {
        $users = $this->users->all();
        $this->view('users/index', [
            'users' => $users,
            'roles' => $this->users->allRoles(),
            'recoveryStatuses' => (new RecoveryKeyService())->statusesForUsers(array_map(
                static fn (array $user): int => (int) $user['id'],
                $users
            )),
            'recoveryAvailable' => RecoveryKeyService::available(),
            'siteCode' => RecoverySettingsService::siteCode(),
        ]);
    }

    public function store(Request $request): void
    {
        $fields = $this->fields($request, requirePassword: true);
        if ($fields['error'] !== null) {
            Flash::set('danger', $fields['error']);
            $this->redirect('/users');
            return;
        }

        try {
            $this->service->create($fields['username'], $fields['password'], $fields['full_name'], $fields['role_code'], $fields['email']);
            Flash::set('success', __('users.created'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->errorMessage($e->getMessage()));
        }
        $this->redirect('/users');
    }

    public function update(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null || $this->users->find($id) === null) {
            $this->redirect('/users');
            return;
        }

        $fields = $this->fields($request, requirePassword: false);
        if ($fields['error'] !== null) {
            Flash::set('danger', $fields['error']);
            $this->redirect('/users');
            return;
        }

        try {
            $this->service->update($id, $fields['username'], $fields['full_name'], $fields['role_code'], $fields['password'], $fields['email']);
            Flash::set('success', __('users.updated'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->errorMessage($e->getMessage()));
        }
        $this->redirect('/users');
    }

    public function archive(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id !== null && $this->users->find($id) !== null) {
            try {
                $this->service->archive($id);
                Flash::set('success', __('users.archived'));
            } catch (RuntimeException $e) {
                Flash::set('danger', $this->errorMessage($e->getMessage()));
            }
        }
        $this->redirect('/users');
    }

    public function restore(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id !== null && $this->users->find($id) !== null) {
            $this->service->restore($id);
            Flash::set('success', __('users.restored'));
        }
        $this->redirect('/users');
    }

    /**
     * Assisted recovery: issue a one-time temporary password.
     *
     * The plaintext password is rendered exactly once, in this response. It is
     * not stored, not logged, and not put in the session.
     */
    public function resetPassword(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null || $this->users->find($id) === null) {
            $this->redirect('/users');
            return;
        }

        $result = (new AssistedRecoveryService())->issueTemporaryPassword(
            $id,
            (int) ($_SESSION['user_id'] ?? 0)
        );
        if ($result['status'] !== 'ok') {
            Flash::set('danger', __('users.error.cannot_recover'));
            $this->redirect('/users');
            return;
        }

        $this->view('users/temp-password', $result);
    }

    /** Issue (or replace) an account's printed Recovery Card. */
    public function issueRecoveryCard(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null || $this->users->find($id) === null) {
            $this->redirect('/users');
            return;
        }

        $result = (new AssistedRecoveryService())->issueCard($id, (int) ($_SESSION['user_id'] ?? 0));
        if ($result['status'] !== 'ok') {
            Flash::set('danger', $result['status'] === 'unavailable'
                ? __('users.error.recovery_unavailable')
                : __('users.error.cannot_recover'));
            $this->redirect('/users');
            return;
        }

        $this->view('recovery/card-ready', [
            'username' => (string) $this->users->find($id)['username'],
            'fullName' => (string) $this->users->find($id)['full_name'],
            'newKey' => $result['key'],
            'keyPrefix' => $result['key_prefix'],
            'siteCode' => RecoverySettingsService::siteCode(),
            'supportPhone' => RecoverySettingsService::supportPhone(),
            'supportEmail' => RecoverySettingsService::supportEmail(),
            'recoverUrl' => RecoverySettingsService::recoverUrl(),
            'backUrl' => '/users',
            'backLabel' => __('users.back_to_list'),
        ]);
    }

    public function revokeRecoveryCard(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id !== null && $this->users->find($id) !== null) {
            (new AssistedRecoveryService())->revokeCard($id, (int) ($_SESSION['user_id'] ?? 0));
            Flash::set('success', __('users.card_revoked'));
        }
        $this->redirect('/users');
    }

    /** @return array{username:string, password:string, full_name:string, role_code:string, error:?string} */
    private function fields(Request $request, bool $requirePassword): array
    {
        $username = $request->post('username', '') ?: '';
        $password = $request->post('password', '') ?: '';
        $fullName = $request->post('full_name', '') ?: '';
        $roleCode = $request->post('role_code', '') ?: '';
        $email = $request->post('email', '') ?: '';

        $error = null;
        if (!preg_match('/^[a-zA-Z0-9_.\-]{3,50}$/', $username)) {
            $error = __('users.error.username_format');
        } elseif (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) {
            $error = __('validation.required');
        } elseif ($this->users->roleIdForCode($roleCode) === null) {
            $error = __('users.error.invalid_role');
        } elseif ($requirePassword && $password === '') {
            $error = __('validation.required');
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = __('validation.email_format');
        }

        return ['username' => $username, 'password' => $password, 'full_name' => $fullName, 'role_code' => $roleCode, 'email' => $email !== '' ? $email : null, 'error' => $error];
    }

    private function errorMessage(string $code): string
    {
        return match ($code) {
            'username_taken' => __('users.error.username_taken'),
            'password_too_short' => __('users.error.password_too_short'),
            'password_common' => __('users.error.password_common'),
            'password_weak' => __('users.error.password_weak'),
            'invalid_role' => __('users.error.invalid_role'),
            'last_admin' => __('users.error.last_admin'),
            default => __('error.500.title'),
        };
    }
}
