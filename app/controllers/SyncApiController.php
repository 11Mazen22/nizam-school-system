<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Middleware\DeviceAuthMiddleware;
use App\Repositories\UserRepository;
use App\Request;
use App\Response;
use App\Services\ActivityLogger;
use App\Services\GatewayBridgeService;
use App\Services\LoginThrottleService;
use App\Services\MfaService;
use App\Services\PasswordHasher;
use App\Services\SyncDeviceService;
use App\Services\SyncGatewayService;
use App\Services\SyncPullService;
use App\Services\SyncPushService;
use App\Services\SyncRelayService;
use App\Services\TenantContext;
use RuntimeException;

/**
 * Nizam -- the unified sync API.
 *
 * Two doors, one engine: native apps and the school gateway authenticate
 * with a bearer device token (DeviceAuthMiddleware), the installable PWA
 * rides the ordinary session + CSRF middleware. Both reach the same
 * SyncDeviceService / SyncPullService / SyncPushService, so there is exactly
 * one implementation of leases, change capture and conflict rules.
 *
 * /api/v1/auth/login mirrors AuthService's credential checks (same throttle,
 * same generic invalid answer, same MFA gate) without creating a PHP
 * session; the caller receives a one-time device token instead.
 */
final class SyncApiController extends Controller
{
    private const MAX_BODY_BYTES = 262144;

    public function login(Request $request): void
    {
        $this->jsonHeaders();
        if (GatewayBridgeService::enabled()) {
            // A gateway serves previously provisioned devices; new device
            // registration happens against the cloud, never the replica.
            $this->fail('gateway_mode', 403);
            return;
        }
        $body = $this->jsonBody();
        $ip = $request->ip();

        $username = trim((string) ($body['username'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        $deviceUid = (string) ($body['device_uid'] ?? '');
        $deviceName = (string) ($body['device_name'] ?? 'Mobile device');
        $platform = (string) ($body['platform'] ?? 'android');

        if (!in_array($platform, ['android', 'gateway'], true)) {
            $this->fail('invalid_platform', 400);
            return;
        }

        $users = new UserRepository();
        $throttle = new LoginThrottleService();

        if ($throttle->isIpThrottled($ip)) {
            $this->fail('throttled', 429);
            return;
        }

        $user = $users->findByUsername($username);
        if ($user === null || (int) $user['is_active'] !== 1) {
            PasswordHasher::burnDummyVerification($password);
            $throttle->recordUnknownUsername($username, $ip);
            $this->fail('invalid', 401);
            return;
        }
        if ($throttle->isAccountLocked($user)) {
            $this->fail('locked', 423);
            return;
        }
        if (!PasswordHasher::verify($password, (string) $user['password_hash'])) {
            $throttle->recordFailure($user, $ip);
            $this->fail('invalid', 401);
            return;
        }
        if (empty($user['activated_at'])) {
            $throttle->recordFailure($user, $ip);
            $this->fail('pending', 403);
            return;
        }
        if (PasswordHasher::needsRehash((string) $user['password_hash'])) {
            $users->rehashPassword((int) $user['id'], PasswordHasher::hash($password));
        }

        $mfa = new MfaService();
        if ($mfa->enabled($user)) {
            $code = trim((string) ($body['mfa_code'] ?? ''));
            if ($code === '') {
                $this->fail('mfa_required', 401);
                return;
            }
            if (!$mfa->verify($user, $code)) {
                $throttle->recordFailure($user, $ip);
                $this->fail('invalid', 401);
                return;
            }
        }

        if (dbBool($user['must_change_password'] ?? false)) {
            $this->fail('password_change_required', 403);
            return;
        }

        $devices = new SyncDeviceService();
        try {
            $registered = $devices->register($user, $deviceUid, $deviceName, $platform);
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage(), 400);
            return;
        }
        if ($registered === null) {
            $this->fail('device_revoked', 403);
            return;
        }

        $throttle->recordSuccess($user, $ip);
        $_SESSION['user_id'] = (int) $user['id']; // in-memory actor for ActivityLogger only
        ActivityLogger::log('login', 'users', (int) $user['id'], "User '{$user['username']}' signed in on a sync device");

        $this->ok([
            'user' => $this->publicUser($user),
            'device' => $this->publicDevice($registered['device']),
            'token' => $registered['token'],
            'lease' => $registered['lease'],
        ]);
    }

    public function logout(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        (new SyncDeviceService())->revoke((int) $context['device']['id'], (int) $context['user']['id']);
        $this->ok(['revoked' => true]);
    }

    public function devices(Request $request): void
    {
        $this->jsonHeaders();
        $context = $this->context($request);
        if ($context === null) {
            return;
        }
        ['device' => $device, 'user' => $user] = $context;
        $devices = new SyncDeviceService();

        if (DeviceAuthMiddleware::context() !== null) {
            $lease = $devices->refreshLease((int) $device['id'], $user);
            $this->ok(['device' => $this->publicDevice($devices->find((int) $device['id']) ?? $device), 'lease' => $lease]);
            return;
        }

        $body = $this->jsonBody();
        try {
            $registered = $devices->register(
                $user,
                (string) ($body['device_uid'] ?? $request->post('device_uid', '')),
                (string) ($body['name'] ?? $request->post('name', 'Web browser')),
                'pwa'
            );
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage(), 400);
            return;
        }
        if ($registered === null) {
            $this->fail('device_revoked', 403);
            return;
        }
        $this->ok(['device' => $this->publicDevice($registered['device']), 'lease' => $registered['lease']]);
    }

    public function pull(Request $request): void
    {
        $this->jsonHeaders();
        $context = $this->context($request);
        if ($context === null) {
            return;
        }
        ['device' => $device, 'user' => $user] = $context;
        if ($user['school_id'] === null) {
            $this->fail('no_school', 400);
            return;
        }

        $since = max(0, (int) $request->query('since', '0'));
        $limit = (int) $request->query('limit', '200');
        if ((string) $request->query('mode', '') === 'full') {
            $gateway = $this->gatewayContext();
            if ($gateway === null) {
                return;
            }
            $result = (new SyncGatewayService())->fullPull($gateway['user'], $since, $limit);
            (new SyncDeviceService())->touch((int) $gateway['device']['id'], $result['sequence']);
            $this->ok($result);
            return;
        }
        $permissions = (new UserRepository())->permissionCodesFor((int) $user['id']);
        $result = (new SyncPullService())->pull($user, $permissions, $since, $limit);
        (new SyncDeviceService())->touch((int) $device['id'], $result['sequence']);

        // Cloud and gateway keep separate change-log sequence spaces; clients
        // must re-baseline (since=0) when the answering installation changes.
        $this->ok($result + [
            'lease_expires_at' => $device['lease_expires_at'],
            'origin' => GatewayBridgeService::enabled() ? 'gateway' : 'cloud',
        ]);
    }

    public function push(Request $request): void
    {
        $this->jsonHeaders();
        $context = $this->context($request);
        if ($context === null) {
            return;
        }
        ['device' => $device, 'user' => $user] = $context;
        if ($user['school_id'] === null) {
            $this->fail('no_school', 400);
            return;
        }

        if (DeviceAuthMiddleware::context() !== null) {
            $body = $this->jsonBody();
            $operations = $body['operations'] ?? null;
        } else {
            $raw = $request->post('operations', '');
            $operations = json_decode((string) $raw, true);
        }
        if (!is_array($operations)) {
            $this->fail('invalid_operations', 400);
            return;
        }

        $results = (new SyncPushService())->push($device, $user, $operations);
        $this->ok(['results' => $results]);
    }

    public function status(Request $request): void
    {
        $this->jsonHeaders();
        $context = $this->context($request);
        if ($context === null) {
            return;
        }
        ['device' => $device, 'user' => $user] = $context;

        $sequence = (new SyncPullService())->schoolSequence(
            $user['school_id'] !== null ? (int) $user['school_id'] : null
        );

        $this->ok([
            'device' => $this->publicDevice($device),
            'operations' => (new SyncPullService())->operationCounts((int) $device['id']),
            'sequence' => $sequence,
            'lease_expires_at' => $device['lease_expires_at'],
        ]);
    }

    public function resolve(Request $request): void
    {
        $this->jsonHeaders();
        $context = $this->context($request);
        if ($context === null) {
            return;
        }
        ['user' => $user] = $context;

        $permissions = (new UserRepository())->permissionCodesFor((int) $user['id']);
        if (!in_array('settings.manage', $permissions, true)) {
            $this->fail('forbidden', 403);
            return;
        }

        $body = DeviceAuthMiddleware::context() !== null
            ? $this->jsonBody()
            : ['operation_id' => $request->post('operation_id', ''), 'resolution' => $request->post('resolution', '')];
        try {
            $result = (new SyncPushService())->resolve(
                (string) ($body['operation_id'] ?? ''),
                (string) ($body['resolution'] ?? ''),
                $user
            );
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage(), 400);
            return;
        }
        $this->ok($result);
    }

    public function workspace(Request $request): void
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $permissions = (new UserRepository())->permissionCodesFor($userId);
        $this->view('sync/workspace', [
            'canResolve' => in_array('settings.manage', $permissions, true),
        ]);
    }

    /** Gateway-only: identity/reference tables for the local replica. */
    public function reference(Request $request): void
    {
        $this->jsonHeaders();
        $gateway = $this->gatewayContext();
        if ($gateway === null) {
            return;
        }
        $this->ok((new SyncGatewayService())->reference($gateway['user']));
    }

    /** Gateway-only: one current row, for reconciling a relayed operation. */
    public function entity(Request $request): void
    {
        $this->jsonHeaders();
        $gateway = $this->gatewayContext();
        if ($gateway === null) {
            return;
        }
        try {
            $row = (new SyncGatewayService())->entityRow(
                $gateway['user'],
                (string) $request->query('type', ''),
                (int) $request->query('id', '0')
            );
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage(), 400);
            return;
        }
        $this->ok(['entity' => $row]);
    }

    /** Gateway-only: forward LAN operations, judged per owner on the cloud. */
    public function relay(Request $request): void
    {
        $this->jsonHeaders();
        $gateway = $this->gatewayContext();
        if ($gateway === null) {
            return;
        }
        $body = $this->jsonBody();
        $operations = $body['operations'] ?? null;
        if (!is_array($operations)) {
            $this->fail('invalid_operations', 400);
            return;
        }
        try {
            $results = (new SyncRelayService())->relay($gateway['device'], $gateway['user'], $operations);
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage(), 403);
            return;
        }
        $this->ok(['results' => $results]);
    }

    /**
     * Bearer context restricted to a gateway device held by a settings.manage
     * member. Fails closed with a JSON error already sent when null.
     *
     * @return array{device: array<string,mixed>, user: array<string,mixed>}|null
     */
    private function gatewayContext(): ?array
    {
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return null;
        }
        try {
            SyncGatewayService::guard($context['device'], $context['user']);
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage(), 403);
            return null;
        }
        return $context;
    }

    /**
     * Bearer context when present, otherwise the session member plus their
     * PWA device (auto-registered on first use). Fails closed with a JSON
     * error already sent when it returns null.
     *
     * @return array{device: array<string,mixed>, user: array<string,mixed>}|null
     */
    private function context(Request $request): ?array
    {
        $bearer = DeviceAuthMiddleware::context();
        if ($bearer !== null) {
            return $bearer;
        }

        $userId = (int) ($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            $this->fail('unauthorized', 401);
            return null;
        }
        $user = (new UserRepository())->findForAuth($userId);
        if ($user === null || (int) $user['is_active'] !== 1) {
            $this->fail('unauthorized', 401);
            return null;
        }
        TenantContext::fromUser($user);

        $deviceUid = (string) ($request->query('device_uid', '') ?: $request->post('device_uid', ''));
        $devices = new SyncDeviceService();
        $device = $deviceUid !== '' ? $devices->findForUser($userId, $deviceUid) : null;
        if ($device === null && $deviceUid !== '') {
            try {
                $registered = $devices->register($user, $deviceUid, 'Web browser', 'pwa');
            } catch (RuntimeException $e) {
                $this->fail($e->getMessage(), 400);
                return null;
            }
            if ($registered === null) {
                $this->fail('device_revoked', 403);
                return null;
            }
            $device = $registered['device'];
        }
        if ($device === null) {
            $this->fail('device_uid_required', 400);
            return null;
        }
        if ($device['revoked_at'] !== null) {
            $this->fail('device_revoked', 403);
            return null;
        }

        return ['device' => $device, 'user' => $user];
    }

    /** @return array<string,mixed> */
    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input', false, null, 0, self::MAX_BODY_BYTES + 1);
        if ($raw === false || strlen($raw) > self::MAX_BODY_BYTES) {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @return array<string,mixed> */
    private function publicUser(array $user): array
    {
        return [
            'id' => (int) $user['id'],
            'username' => (string) $user['username'],
            'full_name' => (string) $user['full_name'],
            'role_code' => (string) ($user['role_code'] ?? ''),
            'school_id' => $user['school_id'] !== null ? (int) $user['school_id'] : null,
        ];
    }

    /** @return array<string,mixed> */
    private function publicDevice(array $device): array
    {
        return [
            'id' => (int) $device['id'],
            'device_uid' => (string) $device['device_uid'],
            'name' => (string) $device['name'],
            'platform' => (string) $device['platform'],
            'lease_expires_at' => $device['lease_expires_at'],
            'last_sync_seq' => (int) ($device['last_sync_seq'] ?? 0),
            'created_at' => $device['created_at'] ?? null,
        ];
    }

    private function jsonHeaders(): void
    {
        Response::noStore();
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
    }

    private function ok(array $payload): void
    {
        echo json_encode(['ok' => true] + $payload, JSON_UNESCAPED_UNICODE);
    }

    private function fail(string $error, int $status): void
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    }
}