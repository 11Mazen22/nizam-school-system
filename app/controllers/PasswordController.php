<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Request;
use App\Response;
use App\Repositories\UserRepository;
use App\Services\AccountMailService;
use App\Services\ActivityLogger;
use App\Services\PasswordHasher;
use App\Services\PasswordPolicyService;

/**
 * Changing one's own password. Reachable both voluntarily and on the legacy
 * forced path for an account that still carries must_change_password from an
 * older installation.
 *
 * The current password is always required, including on the forced path:
 * requiring it costs nothing and keeps a stolen session from silently taking
 * over the account.
 */
final class PasswordController extends Controller
{
    public function show(Request $request): void
    {
        Response::noStore();
        $this->view('auth/password-change', [
            'error' => null,
            'forced' => dbBool((new UserRepository())->find((int) $_SESSION['user_id'])['must_change_password'] ?? false),
        ]);
    }

    public function update(Request $request): void
    {
        Response::noStore();

        $current = (string) ($request->post('current_password', '') ?? '');
        $password = (string) ($request->post('password', '') ?? '');
        $confirm = (string) ($request->post('password_confirm', '') ?? '');

        $users = new UserRepository();
        $user = $users->findForAuth((int) $_SESSION['user_id']);
        if ($user === null || (int) $user['is_active'] !== 1) {
            $this->redirect('/login');
            return;
        }
        $forced = dbBool($user['must_change_password'] ?? false);

        if ($current === '') {
            $this->renderError(__('password.error.current_required'), $forced);
            return;
        }
        if (!PasswordHasher::verify($current, (string) $user['password_hash'])) {
            ActivityLogger::log('password.change_failed', 'users', (int) $user['id'], 'Current password rejected');
            $this->renderError(__('password.error.current_wrong'), $forced);
            return;
        }

        $error = PasswordPolicyService::validate(
            $password,
            $confirm,
            (string) $user['username'],
            (string) $user['full_name'],
            (string) $user['password_hash']
        );
        if ($error !== null) {
            $this->renderError(PasswordPolicyService::message($error), $forced);
            return;
        }

        $epoch = $users->replacePassword((int) $user['id'], PasswordHasher::hash($password), false);

        // This session performed the change, so it adopts the new epoch and
        // stays signed in. Every other session is refused on its next request.
        $_SESSION['session_epoch'] = $epoch;
        $_SESSION['must_change_password'] = false;

        ActivityLogger::log('password.changed', 'users', (int) $user['id'], 'Password changed by the account holder');
        (new AccountMailService())->passwordChanged((int) $user['id']);
        Flash::set('success', __('password.changed'));
        $this->redirect('/dashboard');
    }

    private function renderError(string $message, bool $forced): void
    {
        $this->view('auth/password-change', ['error' => $message, 'forced' => $forced]);
    }
}
