<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Request;
use App\Response;
use App\Services\PasswordPolicyService;
use App\Services\PasswordResetService;
use App\Services\Mail\MailConfiguration;

/**
 * Forgot-password by e-mail.
 *
 * GET /forgot-password asks for the address; POST always answers with the
 * same notice so the form cannot be used to test whether an address has an
 * account. GET /reset-password inspects the link before showing the form;
 * POST spends it, replaces the password and sends a confirmation message.
 */
final class PasswordResetController extends Controller
{
    private const PENDING_KEY = 'password_reset_token';

    public function showRequest(Request $request): void
    {
        Response::noStore();
        unset($_SESSION[self::PENDING_KEY]);

        $mailReady = MailConfiguration::fromEnvironment()->isEnabled();

        $this->view('auth/forgot-password', [
            'error' => null,
            'notice' => $mailReady ? null : __('auth.forgot.unavailable'),
            'noticeTone' => 'info',
            'email' => '',
        ]);
    }

    public function sendRequest(Request $request): void
    {
        Response::noStore();

        $email = (string) ($request->post('email', '') ?? '');
        $service = new PasswordResetService();
        $result = $service->request($email, $request->ip(), $this->baseUrl($request), currentLocale());

        if ($result['status'] === 'unavailable') {
            $this->view('auth/forgot-password', [
                'error' => __('auth.forgot.unavailable'),
                'notice' => null,
                'email' => $email,
            ]);

            return;
        }

        if ($result['status'] === 'throttled') {
            $this->view('auth/forgot-password', [
                'error' => __('auth.forgot.throttled'),
                'notice' => null,
                'email' => $email,
            ]);

            return;
        }

        $mailReady = MailConfiguration::fromEnvironment()->isEnabled();
        $notice = $mailReady
            ? __('auth.forgot.sent_notice')
            : __('auth.forgot.unavailable');

        $this->view('auth/forgot-password', [
            'error' => null,
            'notice' => $notice,
            'noticeTone' => $mailReady ? 'success' : 'info',
            'email' => $email,
        ]);
    }

    public function showReset(Request $request): void
    {
        Response::noStore();

        $token = (string) ($request->query('token', '') ?? '');
        $account = (new PasswordResetService())->inspect($token);

        if ($account === null) {
            $this->view('auth/reset-password', [
                'stage' => 'invalid',
                'token' => '',
                'username' => '',
                'fullName' => '',
                'error' => __('auth.reset.invalid_link'),
            ]);

            return;
        }

        $_SESSION[self::PENDING_KEY] = PasswordResetService::normalizeToken($token);

        $this->view('auth/reset-password', [
            'stage' => 'form',
            'token' => (string) $_SESSION[self::PENDING_KEY],
            'username' => $account['username'],
            'fullName' => $account['full_name'],
            'error' => null,
        ]);
    }

    public function reset(Request $request): void
    {
        Response::noStore();

        $token = (string) ($request->post('token', '') ?? '');
        if ($token === '') {
            $token = (string) ($_SESSION[self::PENDING_KEY] ?? '');
        }

        $password = (string) ($request->post('password', '') ?? '');
        $confirm = (string) ($request->post('password_confirm', '') ?? '');

        $service = new PasswordResetService();
        $account = $service->inspect($token);
        if ($account === null) {
            unset($_SESSION[self::PENDING_KEY]);
            $this->view('auth/reset-password', [
                'stage' => 'invalid',
                'token' => '',
                'username' => '',
                'fullName' => '',
                'error' => __('auth.reset.invalid_link'),
            ]);

            return;
        }

        $result = $service->reset($token, $password, $confirm, currentLocale());

        if ($result['status'] === 'password_rejected') {
            $this->view('auth/reset-password', [
                'stage' => 'form',
                'token' => PasswordResetService::normalizeToken($token),
                'username' => $account['username'],
                'fullName' => $account['full_name'],
                'error' => PasswordPolicyService::message((string) ($result['error'] ?? '')),
            ]);

            return;
        }

        if ($result['status'] !== 'ok') {
            unset($_SESSION[self::PENDING_KEY]);
            $this->view('auth/reset-password', [
                'stage' => 'invalid',
                'token' => '',
                'username' => '',
                'fullName' => '',
                'error' => __('auth.reset.invalid_link'),
            ]);

            return;
        }

        unset($_SESSION[self::PENDING_KEY]);
        Flash::success(__('auth.reset.completed_flash', ['username' => $result['username']]));
        $this->redirect('/login');
    }

    private function baseUrl(Request $request): string
    {
        $host = $request->host();
        if ($host === '' || preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host) !== 1) {
            $host = '127.0.0.1:8093';
        }

        return ($request->isSecure() ? 'https://' : 'http://') . $host;
    }
}
