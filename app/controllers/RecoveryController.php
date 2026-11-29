<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Database;
use App\Request;
use App\Response;
use App\Services\PasswordPolicyService;
use App\Services\RecoveryConsoleTokenService;
use App\Services\RecoveryKeyService;
use App\Services\RecoverySettingsService;
use App\Services\RecoveryTokenService;
use App\Repositories\UserRepository;
use Throwable;

/**
 * Self-service account recovery with a printed Recovery Card.
 *
 * This is the manager-facing path: no shell, no server access, no email or
 * SMS. The card is a physical credential, so the page asks for exactly what
 * the card carries (the key; the username is printed on it too) and nothing
 * that would let a stranger recover an account.
 *
 * Two operations share one form:
 *   - "Show my username" never consumes the card. It exists because people
 *     forget the username long before they lose the card.
 *   - "Set a new password" consumes the card and issues its replacement.
 *
 * The page is deliberately usable without JavaScript and works in Arabic
 * (RTL) and English (LTR) from the same markup.
 */
final class RecoveryController extends Controller
{
    public function show(Request $request): void
    {
        Response::noStore();
        $this->renderIndex();
    }

    public function revealUsername(Request $request): void
    {
        Response::noStore();

        $key = (string) ($request->post('recovery_key', '') ?? '');

        // A support-issued one-time code has a different shape from a card
        // key. Sending it to the card verifier can only ever say "invalid",
        // which is a dead end for the person holding a perfectly good code.
        if ($key !== '' && RecoveryTokenService::looksLikeCode($key)) {
            $this->sendToOperatorPage($key);
            return;
        }

        if ($key !== '' && RecoveryConsoleTokenService::looksLikeCode($key)) {
            // This code is for the desktop Recovery Console's API mode, not
            // for a browser form. Say so instead of "invalid".
            $this->renderIndex([
                'error' => __('recovery.error.console_code'),
                'errorField' => 'recovery_key',
            ]);
            return;
        }

        $result = (new RecoveryKeyService())->verify($key, $request->ip());

        if ($result['status'] === 'ok') {
            $this->renderIndex([
                'keyValue' => $key,
                'revealed' => [
                    'username' => $result['username'],
                    'full_name' => $result['full_name'],
                ],
            ]);
            return;
        }

        $this->renderIndex([
            'keyValue' => $key,
            'error' => $this->errorFor($result['status']),
            'errorField' => 'recovery_key',
        ]);
    }

    public function resetPassword(Request $request): void
    {
        Response::noStore();

        $key = (string) ($request->post('recovery_key', '') ?? '');
        $password = (string) ($request->post('password', '') ?? '');
        $confirm = (string) ($request->post('password_confirm', '') ?? '');

        if ($key === '') {
            $this->renderIndex([
                'error' => __('recovery.error.key_required'),
                'errorField' => 'recovery_key',
            ]);
            return;
        }

        if (RecoveryTokenService::looksLikeCode($key)) {
            $this->sendToOperatorPage($key);
            return;
        }

        if (RecoveryConsoleTokenService::looksLikeCode($key)) {
            $this->renderIndex([
                'error' => __('recovery.error.console_code'),
                'errorField' => 'recovery_key',
            ]);
            return;
        }

        // Verify once to learn whose card this is, because the password
        // policy refuses a password built from the account's own name. The
        // card is not consumed by verification.
        $service = new RecoveryKeyService();
        $verified = $service->verify($key, $request->ip());
        if ($verified['status'] !== 'ok') {
            $this->renderIndex([
                'keyValue' => $key,
                'error' => $this->errorFor($verified['status']),
                'errorField' => 'recovery_key',
            ]);
            return;
        }

        $currentHash = null;
        try {
            $currentHash = (new UserRepository())->findForAuth($verified['user_id'])['password_hash'] ?? null;
        } catch (Throwable) {
            $currentHash = null;
        }

        $policyError = PasswordPolicyService::validate(
            $password,
            $confirm,
            $verified['username'],
            $verified['full_name'],
            is_string($currentHash) ? $currentHash : null
        );
        if ($policyError !== null) {
            $this->renderIndex([
                'keyValue' => $key,
                'error' => PasswordPolicyService::message($policyError),
                'errorField' => 'password',
            ]);
            return;
        }

        $result = $service->resetWithKey($key, $password, $request->ip());
        if ($result['status'] !== 'ok') {
            $this->renderIndex([
                'keyValue' => $key,
                'error' => $this->errorFor($result['status']),
                'errorField' => 'recovery_key',
            ]);
            return;
        }

        // The new card is rendered once, directly in this response. It is
        // never stored in the session, a URL or a log; refreshing the page
        // re-submits, which cannot reveal it again because the old card is
        // already consumed.
        $this->view('recovery/card-ready', [
            'username' => $result['username'],
            'fullName' => $result['full_name'],
            'newKey' => $result['new_key'],
            'keyPrefix' => $result['new_key_prefix'],
            'siteCode' => RecoverySettingsService::siteCode(),
            'supportPhone' => RecoverySettingsService::supportPhone(),
            'supportEmail' => RecoverySettingsService::supportEmail(),
            'recoverUrl' => RecoverySettingsService::recoverUrl(),
        ]);
    }

    /**
     * Carry the code across the redirect in the session, never in the URL, so
     * it cannot land in browser history, a proxy log, or a Referer header.
     */
    private function sendToOperatorPage(string $value): void
    {
        $_SESSION['recovery_operator_prefill'] = strtoupper(
            (string) preg_replace('/[^A-Za-z0-9]/', '', $value)
        );
        $this->redirect('/setup/recover-admin');
    }

    /** @param array<string,mixed> $overrides */
    private function renderIndex(array $overrides = []): void    {
        $this->view('recovery/index', $overrides + [
            'error' => null,
            'errorField' => null,
            'keyValue' => '',
            'revealed' => null,
            'siteCode' => RecoverySettingsService::siteCode(),
            'supportPhone' => RecoverySettingsService::supportPhone(),
            'supportEmail' => RecoverySettingsService::supportEmail(),
            'recoverUrl' => RecoverySettingsService::recoverUrl(),
            'keysAvailable' => RecoveryKeyService::available(),
            'usersExist' => $this->usersExist(),
        ]);
    }

    private function errorFor(string $status): string
    {
        return match ($status) {
            'throttled' => __('recovery.error.throttled'),
            'inactive' => __('recovery.error.inactive'),
            'unavailable' => __('recovery.error.unavailable'),
            'storage_error' => __('recovery.error.storage'),
            default => __('recovery.error.invalid'),
        };
    }

    private function usersExist(): bool
    {
        try {
            return (int) Database::connection()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }
}
