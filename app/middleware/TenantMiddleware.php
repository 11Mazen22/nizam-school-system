<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Flash;
use App\Repositories\UserRepository;
use App\Request;
use App\Response;
use App\Services\TenantContext;

/**
 * Resolve the request's school from the signed-in account on every request.
 *
 * The tenant is never taken from the URL, a hidden field or a header. It is a
 * property of the account row, re-read here (like RoleGuard re-reads the role)
 * so that moving an account to another school, suspending a school or
 * promoting someone to platform operator takes effect on their next request
 * rather than at some later login.
 */
final class TenantMiddleware implements MiddlewareInterface
{
    public function handle(Request $request): bool
    {
        TenantContext::reset();

        if (empty($_SESSION['user_id'])) {
            TenantContext::set(1, false);

            return true;
        }

        $user = (new UserRepository())->find((int) $_SESSION['user_id']);
        if ($user === null) {
            // RoleGuard owns the sign-out for a missing/inactive account.
            return true;
        }

        $platform = dbBool($user['is_platform_admin'] ?? false);
        $schoolId = isset($user['school_id']) && $user['school_id'] !== null
            ? (int) $user['school_id']
            : null;

        if (!$platform && $schoolId === null) {
            // A pre-116 account whose row was never backfilled. Single-school
            // installations resolve to their only school, never to all rows.
            $schoolId = 1;
        }

        TenantContext::set($schoolId, $platform);
        $_SESSION['school_id'] = $schoolId;
        $_SESSION['is_platform_admin'] = $platform;

        if ($schoolId !== null) {
            $school = TenantContext::school();
            if ($school === null || (string) ($school['status'] ?? 'active') !== 'active') {
                try {
                    \App\Services\ActivityLogger::log(
                        'tenant.blocked', 'schools', $schoolId,
                        'Sign-in refused: the school is not active'
                    );
                } catch (\Throwable) {
                    // The refusal is the security control; logging must not
                    // turn it into a 500 if the audit table is unavailable.
                }
                $_SESSION = [];
                session_regenerate_id(true);
                Flash::error(__('platform.school_suspended'));
                Response::redirect('/login');

                return false;
            }
        }

        return true;
    }
}
