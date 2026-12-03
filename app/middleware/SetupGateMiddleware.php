<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Request;
use App\Response;
use App\Services\SetupStatusService;

/**
 * Nizam -- Setup Wizard gate (DISABLED for Hadaba Al-Ahram deployment).
 * 
 * This deployment is hardcoded for "هضبة الأهرام الثانوية / Hadaba Al-Ahram 
 * Language School" with no setup wizard. School data is pre-populated in
 * database migrations. Setup routes are blocked entirely - users go 
 * straight to /login.
 * 
 * Exception: /setup/recover-admin still works for emergency admin recovery.
 */
final class SetupGateMiddleware implements MiddlewareInterface
{
    public function handle(Request $request): bool
    {
        $path = $request->path();
        
        // Emergency admin recovery bypasses the setup gate entirely. The
        // prefix check matters: the reset POST lives at
        // /setup/recover-admin/reset, and an exact-match exemption silently
        // redirected that POST to /login before the controller ever ran.
        $isRecovery = $path === '/setup/recover-admin' || str_starts_with($path, '/setup/recover-admin/');
        if ($isRecovery) {
            return true;
        }

        // Self-service account recovery must remain reachable even when the
        // setup-completed flag is wrong or a restored database brought its
        // own users: it is the one screen that exists precisely for the case
        // where the normal flow cannot get in.
        if ($path === '/recover' || str_starts_with($path, '/recover/')) {
            return true;
        }
        // First-time activation is the other pre-sign-in screen: a provisioned
        // account must be able to redeem its code on a fresh installation.
        if ($path === '/activate' || str_starts_with($path, '/activate/')) {
            return true;
        }
        if (str_starts_with($path, '/recovery-console/')) {
            return true;
        }
        
        $completed = (new SetupStatusService())->isCompleted();
        $isSetupPath = $path === '/setup' || str_starts_with($path, '/setup/');

        // Hadaba Al-Ahram: If database not ready, allow setup wizard to run migrations
        // Once complete, block setup routes and redirect to login
        if (!$completed && !$isSetupPath && $path !== '/lang') {
            Response::redirect('/setup');
            return false;
        }

        // Setup complete: block the wizard, redirect to login. The one
        // exception is the wizard's own confirmation step: creating the
        // first administrator already makes currentStep() report DONE, so
        // without this the installer is bounced to /login before they can
        // acknowledge the screen that writes system.setup_completed and its
        // audit entry. It stays closed to anonymous visitors, and the
        // endpoint below is idempotent, so a signed-in account replaying it
        // cannot re-open or re-run the installer.
        if ($completed && $isSetupPath && !$isRecovery) {
            $isCompletionStep = $path === '/setup' || $path === '/setup/complete';
            $isInstaller = ($_SESSION['role_code'] ?? '') === 'admin';
            if (!$isCompletionStep || !$isInstaller) {
                Response::redirect('/login');
                return false;
            }
        }

        return true;
    }
}
