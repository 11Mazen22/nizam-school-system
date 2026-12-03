<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\PersonAccountLinkRepository;
use App\Repositories\UserRepository;
use App\Request;
use App\Services\AccountActivationService;
use App\Services\AccountProvisioningService;
use App\Services\AssistedRecoveryService;
use App\Services\RecoveryKeyService;
use App\Services\RecoverySettingsService;
use App\Services\UserService;
use RuntimeException;

/**
 * §Q screen inventory: "Users | List, Add/Edit (Administrator only)" — entirely
 * gated on users.manage, no separate view permission (§J lists only the one
 * code).
 *
 * Add is no longer a free-text account form. An account is provisioned from
 * a teacher, student or guardian record the school already holds; the
 * administrator assigns a role and the holder chooses their own password by
 * redeeming a single-use activation code. No password is ever entered here.
 */
final class UserController extends Controller
{
    public function __construct(
        private readonly UserRepository $users = new UserRepository(),
        private readonly UserService $service = new UserService(),
        private readonly PersonAccountLinkRepository $links = new PersonAccountLinkRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $users = $this->users->all();
        $this->view('users/index', [
            'users' => $users,
            'roles' => array_values(array_filter(
                $this->users->allRoles(),
                static fn (array $role): bool => $role['code'] !== 'platform_admin'
            )),
            'personChoices' => $this->links->selectablePersons(),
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
        $person = (string) ($request->post('person', '') ?: '');
        $roleCode = (string) ($request->post('role_code', '') ?: '');
        $username = trim((string) ($request->post('username', '') ?: ''));
        $email = trim((string) ($request->post('email', '') ?: ''));

        if (!preg_match('/^(teacher|student|guardian):([1-9][0-9]*)$/', $person, $matches)) {
            Flash::set('danger', __('users.error.person_required'));
            $this->redirect('/users');
            return;
        }

        try {
            $result = (new AccountProvisioningService())->provision(
                $matches[1],
                (int) $matches[2],
                $roleCode,
                $username !== '' ? $username : null,
                $email !== '' ? $email : null,
                (int) ($_SESSION['user_id'] ?? 0)
            );
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->errorMessage($e->getMessage()));
            $this->redirect('/users');
            return;
        }

        if ($result['code'] === '') {
            Flash::set('warning', __('users.created_no_code'));
            $this->redirect('/users');
            return;
        }

        $this->view('users/activation-code', [
            'code' => $result['code'],
            'code_prefix' => $result['code_prefix'],
            'purpose' => AccountActivationService::PURPOSE_ACTIVATION,
            'username' => $result['username'],
            'full_name' => $result['full_name'],
            'expires_at' => $result['expires_at'],
            'backUrl' => '/users',
            'backLabel' => __('users.back_to_list'),
        ]);
    }

    public function update(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null || $this->users->find($id) === null) {
            $this->redirect('/users');
            return;
        }

        $fields = $this->fields($request);
        if ($fields['error'] !== null) {
            Flash::set('danger', $fields['error']);
            $this->redirect('/users');
            return;
        }

        try {
            $this->service->update($id, $fields['username'], $fields['full_name'], $fields['role_code'], $fields['email']);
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
     * Issue the one-time code that lets the holder choose a new password.
     *
     * A pending account gets an `activation` code; an account that has signed
     * in before gets a `recovery` code. Either way the administrator only
     * hands over a code — never a password — and the code is shown exactly
     * once, in this response. It is not stored, logged or put in the session.
     */
    public function resetPassword(Request $request): void
    {
        $id = $request->paramInt('id');
        $user = $id === null ? null : $this->users->find($id);
        if ($user === null) {
            $this->redirect('/users');
            return;
        }

        $purpose = empty($user['activated_at'])
            ? AccountActivationService::PURPOSE_ACTIVATION
            : AccountActivationService::PURPOSE_RECOVERY;

        $result = (new AssistedRecoveryService())->issueCode(
            $id,
            (int) ($_SESSION['user_id'] ?? 0),
            $purpose
        );
        if ($result['status'] !== 'ok') {
            Flash::set('danger', $result['status'] === 'unavailable'
                ? __('users.error.recovery_unavailable')
                : __('users.error.cannot_recover'));
            $this->redirect('/users');
            return;
        }

        $this->view('users/activation-code', [
            'code' => $result['code'],
            'code_prefix' => $result['code_prefix'],
            'purpose' => $purpose,
            'username' => (string) $user['username'],
            'full_name' => (string) $user['full_name'],
            'expires_at' => $result['expires_at'],
            'backUrl' => '/users',
            'backLabel' => __('users.back_to_list'),
        ]);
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

    /** @return array{username:string, full_name:string, role_code:string, email:?string, error:?string} */
    private function fields(Request $request): array
    {
        $username = $request->post('username', '') ?: '';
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
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = __('validation.email_format');
        }

        return ['username' => $username, 'full_name' => $fullName, 'role_code' => $roleCode, 'email' => $email !== '' ? $email : null, 'error' => $error];
    }

    private function errorMessage(string $code): string
    {
        return match ($code) {
            'username_taken' => __('users.error.username_taken'),
            'username_format' => __('users.error.username_format'),
            'email_format' => __('validation.email_format'),
            'invalid_role' => __('users.error.invalid_role'),
            'role_person_mismatch' => __('users.error.role_person_mismatch'),
            'person_not_found' => __('users.error.person_not_found'),
            'person_inactive' => __('users.error.person_inactive'),
            'person_already_linked' => __('users.error.person_already_linked'),
            'tenant_required' => __('users.error.tenant_required'),
            'invalid_person_type' => __('users.error.person_required'),
            'last_admin' => __('users.error.last_admin'),
            default => __('error.500.title'),
        };
    }
}
