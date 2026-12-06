<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\UserRepository;
use App\Request;
use App\Response;
use App\Services\AccountMailService;
use App\Services\ActivityLogger;
use App\Services\PasswordHasher;
use App\Services\RecoveryCodeService;
use App\Services\RecoveryKeyService;

/**
 * The member's own Security & Recovery center.
 *
 * Everything a person needs to keep their account safe, in one place and in
 * ordinary language: password, recovery codes, the printed Recovery Card,
 * enrolled second factor, and recent security activity. Administrators see
 * none of this, and nobody can read a recovery code back after it is shown.
 */
final class SecurityController extends Controller
{
    public function index(Request $request): void
    {
        Response::noStore();

        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $user = (new UserRepository())->findForAuth($userId);
        $codes = new RecoveryCodeService();

        $this->view('security/index', [
            'username' => $user['username'] ?? '',
            'fullName' => $user['full_name'] ?? '',
            'activeCodes' => $codes->activeCount($userId),
            'lastGenerated' => $codes->lastIssuedAt($userId),
            'setSize' => RecoveryCodeService::SET_SIZE,
            'codesAvailable' => RecoveryCodeService::available(),
            'mfaEnabled' => !empty($user['mfa_enabled_at']),
            'cardAvailable' => RecoveryKeyService::available(),
            'events' => $this->securityEvents($userId),
        ]);
    }

    /** Replace the set after confirming the current password. */
    public function generateCodes(Request $request): void
    {
        Response::noStore();

        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $user = (new UserRepository())->findForAuth($userId);
        if ($user === null) {
            $this->redirect('/login');
            return;
        }

        $current = (string) ($request->post('current_password', '') ?? '');
        if ($current === '' || !PasswordHasher::verify($current, (string) $user['password_hash'])) {
            Flash::set('danger', __('security.error.current_password'));
            $this->redirect('/security');
            return;
        }

        $set = (new RecoveryCodeService())->issue($userId, $userId);
        if ($set['status'] !== 'ok') {
            Flash::set('danger', __('security.error.unavailable'));
            $this->redirect('/security');
            return;
        }

        (new AccountMailService())->recoveryCodesIssued($userId, RecoveryCodeService::SET_SIZE);

        $this->view('security/codes', [
            'codes' => $set['codes'],
            'generatedAt' => $set['generated_at'],
            'backUrl' => '/security',
            'backLabel' => __('security.back'),
        ]);
    }

    /** @return list<array{action:string, description:string, created_at:string}> */
    private function securityEvents(int $userId): array
    {
        try {
            return array_map(
                static fn (array $row): array => [
                    'action' => (string) $row['action'],
                    'description' => (string) ($row['description'] ?? ''),
                    'created_at' => (string) $row['created_at'],
                ],
                ActivityLogger::recentForUser($userId, [
                    'login',
                    'logout',
                    'password.change',
                    'password.change_failed',
                    'account.recovery_codes_generated',
                    'account.recovery_code_used',
                    'account.recovery_code_reset',
                    'mfa.enabled',
                    'mfa.disabled',
                ])
            );
        } catch (\Throwable) {
            return [];
        }
    }
}
