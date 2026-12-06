<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Request;
use App\Response;
use App\Services\AccountActivationService;
use App\Services\AccountMailService;
use App\Services\ActivityLogger;
use App\Services\PasswordHasher;
use App\Services\PasswordPolicyService;
use App\Services\RecoveryCodeService;
use App\Repositories\UserRepository;

/**
 * Reset with a member-held recovery code.
 *
 * The member types one of the ten codes they were given at activation. The
 * code alone identifies the account, is spent on the spot, and only then is
 * the holder asked to choose a new password. A code can never reset a
 * different account and can never be replayed.
 */
final class RecoveryCodeController extends Controller
{
    private const PENDING_KEY = 'recovery_code_user';
    private const PENDING_AT = 'recovery_code_at';
    private const PENDING_TTL = 900;

    public function show(Request $request): void
    {
        Response::noStore();
        $this->clearPending();
        $this->view('recovery/code', ['error' => null, 'stage' => 'code', 'username' => '']);
    }

    public function verify(Request $request): void
    {
        Response::noStore();

        $code = (string) ($request->post('code', '') ?? '');
        $result = (new RecoveryCodeService())->consume($code, $request->ip());

        if ($result['status'] !== 'ok') {
            $this->view('recovery/code', [
                'error' => $result['status'] === 'throttled'
                    ? __('recovery.code.throttled')
                    : __('recovery.code.invalid'),
                'stage' => 'code',
                'username' => '',
            ]);

            return;
        }

        $user = (new UserRepository())->findForAuth((int) $result['user_id']);
        if ($user === null || (int) $user['is_active'] !== 1) {
            $this->view('recovery/code', [
                'error' => __('recovery.code.unavailable'),
                'stage' => 'code',
                'username' => '',
            ]);

            return;
        }

        // The code has been consumed. Start a fresh session before recording
        // the pending authorization so a session fixed before this moment
        // cannot be used to finish the reset.
        session_regenerate_id(true);
        $_SESSION[self::PENDING_KEY] = (int) $user['id'];
        $_SESSION[self::PENDING_AT] = time();

        $this->view('recovery/code', [
            'error' => null,
            'stage' => 'password',
            'username' => (string) $user['username'],
            'fullName' => (string) $user['full_name'],
        ]);
    }

    public function reset(Request $request): void
    {
        Response::noStore();

        $userId = (int) ($_SESSION[self::PENDING_KEY] ?? 0);
        $issuedAt = (int) ($_SESSION[self::PENDING_AT] ?? 0);
        if ($userId <= 0 || $issuedAt <= 0 || (time() - $issuedAt) > self::PENDING_TTL) {
            $this->clearPending();
            $this->view('recovery/code', [
                'error' => __('recovery.code.expired'),
                'stage' => 'code',
                'username' => '',
            ]);

            return;
        }

        $users = new UserRepository();
        $user = $users->findForAuth($userId);
        if ($user === null || (int) $user['is_active'] !== 1) {
            $this->clearPending();
            $this->view('recovery/code', ['error' => __('recovery.code.unavailable'), 'stage' => 'code', 'username' => '']);
            return;
        }

        $password = (string) ($request->post('password', '') ?? '');
        $confirm = (string) ($request->post('password_confirm', '') ?? '');
        $error = PasswordPolicyService::validate($password, $confirm, (string) $user['username'], (string) $user['full_name'], (string) $user['password_hash']);
        if ($error !== null) {
            $this->view('recovery/code', [
                'error' => PasswordPolicyService::message($error),
                'stage' => 'password',
                'username' => (string) $user['username'],
                'fullName' => (string) $user['full_name'],
            ]);

            return;
        }

        $users->replacePassword($userId, PasswordHasher::hash($password), false);

        // Every outstanding one-time code for this account dies with the old
        // password, so an intercepted slip cannot be used afterwards.
        (new AccountActivationService())->revokeAll($userId);

        $set = (new RecoveryCodeService())->issue($userId, $userId);
        ActivityLogger::log('account.recovery_code_reset', 'users', $userId, 'Password reset with a member-held recovery code');
        (new AccountMailService())->passwordChanged($userId);

        $this->clearPending();
        $this->view('recovery/code-complete', [
            'username' => (string) $user['username'],
            'codes' => $set['status'] === 'ok' ? $set['codes'] : [],
        ]);
    }

    private function clearPending(): void
    {
        unset($_SESSION[self::PENDING_KEY], $_SESSION[self::PENDING_AT]);
    }
}
