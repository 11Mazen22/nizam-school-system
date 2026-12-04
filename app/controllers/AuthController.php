<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\CsrfMiddleware;
use App\Request;
use App\Response;
use App\Services\AccountActivationService;
use App\Services\AuthService;

final class AuthController extends Controller
{
    public function showLogin(Request $request): void
    {
        Response::noStore();

        if (!empty($_SESSION['user_id'])) {
            $this->redirect('/dashboard');
            return;
        }

        // The login page has no app shell (layout/start.php), so it never
        // otherwise calls Flash::consume() -- a message set right before a
        // forced-logout redirect here (e.g. Phase 8 restore) would
        // otherwise sit unseen until whatever page the user lands on next
        // *after* logging back in. Only the first message is shown: nothing
        // currently sets more than one flash before landing on this page.
        $notice = Flash::consume()[0]['message'] ?? null;
        $username = isset($_SESSION['_recovered_username'])
            ? (string) $_SESSION['_recovered_username']
            : '';
        unset($_SESSION['_recovered_username']);

        $this->view('auth/login', [
            'error' => null,
            'notice' => $notice,
            'username' => $username,
            'recoveredUsername' => $username !== '' ? $username : null,
        ]);
    }

    public function login(Request $request): void
    {
        Response::noStore();

        $username = $request->post('username', '') ?? '';
        $password = $request->post('password', '') ?? '';

        $result = (new AuthService())->attempt($username, $password, $request->ip());

        if ($result['status'] === 'ok') {
            // A legacy account still carrying a forced password change cannot
            // reach the dashboard until it replaces the password first.
            if (!empty($_SESSION['must_change_password'])) {
                $this->redirect('/password/change');
                return;
            }
            $this->redirect('/dashboard');
            return;
        }

        if ($result['status'] === 'mfa_required') {
            $this->redirect('/login/mfa');
            return;
        }

        $error = match ($result['status']) {
            'locked' => __('auth.login.locked', ['minutes' => $this->minutesUntil($result['lockedUntil'] ?? null)]),
            'throttled' => __('auth.login.throttled'),
            'pending' => __('auth.login.pending'),
            default => __('auth.login.invalid'),
        };

        $this->view('auth/login', [
            'error' => $error,
            'notice' => null,
            'username' => $username,
            'recoveredUsername' => null,
        ]);
    }

    /** First-time activation: enter the single-use code issued by the school. */
    public function showActivate(Request $request): void
    {
        Response::noStore();
        $this->clearActivationPending();

        $this->view('auth/activate', [
            'stage' => 'code',
            'error' => null,
            'username' => '',
            'fullName' => '',
        ]);
    }

    /** Check the code and greet the holder before asking for a password. */
    public function verifyActivation(Request $request): void
    {
        Response::noStore();

        $code = (string) ($request->post('code', '') ?? '');
        $result = (new AccountActivationService())->verify($code, $request->ip());

        if ($result['status'] === 'ok') {
            $_SESSION['activation_pending_code'] = AccountActivationService::normalize($code);
            $_SESSION['activation_pending_at'] = time();

            $this->view('auth/activate', [
                'stage' => 'password',
                'error' => null,
                'username' => $result['username'],
                'fullName' => $result['full_name'],
            ]);

            return;
        }

        $this->view('auth/activate', [
            'stage' => 'code',
            'error' => $this->activationError($result['status']),
            'username' => '',
            'fullName' => '',
        ]);
    }

    /** The holder chooses their own password; the school never sets it. */
    public function completeActivation(Request $request): void
    {
        Response::noStore();

        $code = (string) ($_SESSION['activation_pending_code'] ?? '');
        $issuedAt = (int) ($_SESSION['activation_pending_at'] ?? 0);
        if ($code === '' || $issuedAt === 0 || (time() - $issuedAt) > 600) {
            $this->clearActivationPending();
            $this->view('auth/activate', [
                'stage' => 'code',
                'error' => __('auth.activate.expired'),
                'username' => '',
                'fullName' => '',
            ]);

            return;
        }

        $password = (string) ($request->post('password', '') ?? '');
        $confirm = (string) ($request->post('password_confirm', '') ?? '');

        // Ask the verifier for the name so the page can re-render with it.
        $service = new AccountActivationService();
        $verified = $service->verify($code, $request->ip());
        if ($verified['status'] !== 'ok') {
            $this->clearActivationPending();
            $this->view('auth/activate', [
                'stage' => 'code',
                'error' => $this->activationError($verified['status']),
                'username' => '',
                'fullName' => '',
            ]);

            return;
        }

        $result = $service->redeem($code, $password, $confirm, $request->ip());

        if ($result['status'] === 'ok') {
            $this->clearActivationPending();
            // A new account leaves this screen with the one thing that makes
            // self-service recovery possible: its own code set, shown once.
            $set = (new \App\Services\RecoveryCodeService())->issue((int) $result['user_id'], (int) $result['user_id']);
            $this->view('auth/activate-complete', [
                'username' => $result['username'],
                'fullName' => $result['full_name'],
                'codes' => $set['status'] === 'ok' ? $set['codes'] : [],
            ]);

            return;
        }

        if ($result['status'] === 'password_rejected') {
            $this->view('auth/activate', [
                'stage' => 'password',
                'error' => \App\Services\PasswordPolicyService::message((string) ($result['error'] ?? '')),
                'username' => $verified['username'],
                'fullName' => $verified['full_name'],
            ]);

            return;
        }

        $this->clearActivationPending();
        $this->view('auth/activate', [
            'stage' => 'code',
            'error' => $this->activationError($result['status']),
            'username' => '',
            'fullName' => '',
        ]);
    }

    public function cancelActivation(Request $request): void
    {
        $this->clearActivationPending();
        $this->redirect('/login');
    }

    private function clearActivationPending(): void
    {
        unset($_SESSION['activation_pending_code'], $_SESSION['activation_pending_at']);
    }

    private function activationError(string $status): string
    {
        return match ($status) {
            'throttled' => __('auth.activate.throttled'),
            'expired' => __('auth.activate.expired'),
            'inactive' => __('auth.activate.inactive'),
            'unavailable' => __('auth.activate.unavailable'),
            default => __('auth.activate.invalid'),
        };
    }

    public function showMfa(Request $request): void
    {
        Response::noStore();

        if (!(new AuthService())->hasPendingMfa()) {
            $this->redirect('/login');
            return;
        }

        $this->view('auth/mfa', ['error' => null]);
    }

    public function verifyMfa(Request $request): void
    {
        Response::noStore();

        $code = (string) ($request->post('code', '') ?? '');
        $result = (new AuthService())->verifyMfa($code, $request->ip());

        if ($result['status'] === 'ok') {
            $this->redirect('/dashboard');
            return;
        }

        $error = match ($result['status']) {
            'locked' => __('auth.mfa.locked', ['minutes' => $this->minutesUntil($result['lockedUntil'] ?? null)]),
            'expired' => __('auth.mfa.expired'),
            default => __('auth.mfa.invalid'),
        };

        $this->view('auth/mfa', ['error' => $error]);
    }

    public function cancelMfa(Request $request): void
    {
        (new AuthService())->clearPendingMfa();
        $this->redirect('/login');
    }

    public function logout(Request $request): void
    {
        (new AuthService())->logout();
        $this->redirect('/login');
    }

    private function minutesUntil(?string $timestamp): int
    {
        if ($timestamp === null) {
            return 0;
        }
        return max(1, (int) ceil((strtotime($timestamp) - time()) / 60));
    }
}
