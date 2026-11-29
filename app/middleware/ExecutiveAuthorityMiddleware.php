<?php

declare(strict_types=1);

namespace App\Middleware;

use App\ErrorHandler;
use App\Repositories\UserRepository;
use App\Request;
use App\Response;
use App\Services\ExecutiveAuthorityService;

/**
 * Executive Office route gate. It refreshes the account and role permissions
 * exactly like RoleGuardMiddleware, then also accepts an approved, in-date
 * delegation that covers the requested permission. Record-level checks still
 * run in the controllers/services, so this is a first gate, not the only one.
 */
final class ExecutiveAuthorityMiddleware implements MiddlewareInterface
{
    private function __construct(private readonly string $permission)
    {
    }

    public static function requires(string $permission): self
    {
        return new self($permission);
    }

    public function handle(Request $request): bool
    {
        if (empty($_SESSION['user_id'])) {
            Response::redirect('/login');
            return false;
        }

        $users = new UserRepository();
        $user = $users->find((int) $_SESSION['user_id']);
        if ($user === null || (int) $user['is_active'] !== 1) {
            $_SESSION = [];
            Response::redirect('/login');
            return false;
        }
        $_SESSION['permissions'] = $users->permissionCodesFor((int) $user['id']);
        $_SESSION['role_code'] = $user['role_code'];

        if (!(new ExecutiveAuthorityService())->can($this->permission)) {
            ErrorHandler::renderForbidden();
            return false;
        }
        return true;
    }
}
