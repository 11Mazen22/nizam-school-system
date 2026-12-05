<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Request;
use App\Response;
use App\Services\SyncDeviceService;
use App\Services\TenantContext;

/**
 * Nizam -- bearer authentication for native-app and gateway sync traffic.
 *
 * Stateless by design, like the Recovery Console API: no session cookie, no
 * CSRF token (a browser form cannot forge an Authorization header). The
 * device service fails closed on revocation, epoch mismatch and lease
 * expiry; this middleware only transports that verdict.
 */
final class DeviceAuthMiddleware implements MiddlewareInterface
{
    /** @var array{device: array<string,mixed>, user: array<string,mixed>}|null */
    private static ?array $context = null;

    /** @return array{device: array<string,mixed>, user: array<string,mixed>}|null */
    public static function context(): ?array
    {
        return self::$context;
    }

    public function handle(Request $request): bool
    {
        self::$context = null;

        $header = $request->header('Authorization') ?? '';
        if (!preg_match('/^Bearer ([0-9a-f]{64})$/i', $header, $m)) {
            $this->deny();
            return false;
        }

        $context = (new SyncDeviceService())->authenticate(strtolower($m[1]));
        if ($context === null) {
            $this->deny();
            return false;
        }

        self::$context = $context;
        TenantContext::fromUser($context['user']);
        // ActivityLogger reads the actor from $_SESSION; on a stateless
        // bearer request there is no session, so the superglobal is populated
        // in-memory only (session_start is never called, nothing persists).
        $_SESSION['user_id'] = (int) $context['user']['id'];

        return true;
    }

    private function deny(): void
    {
        http_response_code(401);
        Response::noStore();
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode(['error' => 'unauthorized']);
    }
}