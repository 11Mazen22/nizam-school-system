<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Middleware\AcademicYearContext;
use App\Middleware\DeviceAuthMiddleware;
use App\Repositories\GuardianRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\SchoolRepository;
use App\Repositories\StudentRepository;
use App\Repositories\TeacherRepository;
use App\Repositories\UserRepository;
use App\Request;
use App\Response;
use App\Services\AccountActivationService;
use App\Services\ActivityLogger;
use App\Services\DashboardStatsService;
use App\Services\GatewayBridgeService;
use App\Services\LocaleService;
use App\Services\MissionService;
use App\Services\PasswordHasher;
use App\Services\PasswordPolicyService;
use App\Services\PortalService;
use App\Services\RecoveryCodeService;
use App\Services\SyncDeviceService;
use RuntimeException;

/**
 * Nizam -- the mobile product API (Flutter client).
 *
 * Bearer device authentication only (DeviceAuthMiddleware): the same device
 * tokens, leases and epoch binding the sync engine uses. Every workspace is
 * computed by the SAME services the web portals use (PortalService,
 * DashboardStatsService) -- no business logic is duplicated here, and no
 * endpoint trusts a client-supplied identity: student/teacher/guardian links
 * are resolved server-side from person_account_links, exactly like the web.
 *
 * Online-only by design: security operations (password, recovery codes) and
 * account activation never run against a gateway replica.
 */
final class MobileApiController extends Controller
{
    private const MAX_BODY_BYTES = 262144;

    /** GET /api/v1/me -- identity, permissions, linked personas, school. */
    public function me(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        ['device' => $device, 'user' => $user] = $context;
        $userId = (int) $user['id'];

        $school = null;
        if ($user['school_id'] !== null) {
            $row = (new SchoolRepository())->find((int) $user['school_id']);
            if ($row !== null) {
                $school = [
                    'id' => (int) $row['id'],
                    'name' => (string) $row['name'],
                    'name_ar' => (string) ($row['name_ar'] ?? ''),
                    'default_locale' => (string) ($row['default_locale'] ?? 'ar'),
                    'timezone' => (string) ($row['timezone'] ?? ''),
                ];
            }
        }

        $student = (new StudentRepository())->findForUser($userId);
        $teacher = (new TeacherRepository())->findForUser($userId);
        $guardians = (new GuardianRepository())->forUser($userId);

        $this->ok([
            'user' => [
                'id' => $userId,
                'username' => (string) $user['username'],
                'full_name' => (string) $user['full_name'],
                'role_code' => (string) ($user['role_code'] ?? ''),
                'school_id' => $user['school_id'] !== null ? (int) $user['school_id'] : null,
            ],
            'permissions' => (new UserRepository())->permissionCodesFor($userId),
            'school' => $school,
            'identities' => [
                'student' => $student !== null ? ['id' => (int) $student['id'], 'full_name' => (string) $student['full_name']] : null,
                'teacher' => $teacher !== null ? ['id' => (int) $teacher['id'], 'full_name' => (string) $teacher['full_name']] : null,
                'guardians' => array_map(static fn (array $g): array => [
                    'id' => (int) $g['id'],
                    'full_name' => (string) ($g['full_name'] ?? ''),
                ], $guardians),
            ],
            'device' => [
                'id' => (int) $device['id'],
                'name' => (string) $device['name'],
                'platform' => (string) $device['platform'],
                'lease_expires_at' => $device['lease_expires_at'],
            ],
        ]);
    }

    /**
     * GET /api/v1/workspace[?kind=student|teacher|guardian|staff] -- the same
     * computed workspaces the web portals render, resolved from server-side
     * identity links. `kind` may only select among the caller's own links.
     */
    public function workspace(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        $user = $context['user'];
        $userId = (int) $user['id'];

        $yearId = AcademicYearContext::activeYearId();

        $student = (new StudentRepository())->findForUser($userId);
        $teacher = (new TeacherRepository())->findForUser($userId);
        $guardians = (new GuardianRepository())->forUser($userId);

        $available = [];
        if ($student !== null) {
            $available[] = 'student';
        }
        if ($teacher !== null) {
            $available[] = 'teacher';
        }
        if ($guardians !== []) {
            $available[] = 'guardian';
        }
        $available[] = 'staff';

        $kind = (string) $request->query('kind', '');
        if ($kind === '') {
            $kind = $available[0];
        }
        if (!in_array($kind, $available, true)) {
            $this->fail('forbidden_kind', 403);
            return;
        }

        $portals = new PortalService();
        $payload = null;
        if ($kind === 'student' && $yearId !== null) {
            $payload = [
                'student' => ['id' => (int) $student['id'], 'full_name' => (string) $student['full_name']],
                'workspace' => $portals->studentWorkspace((int) $student['id'], $yearId),
                'academic_life' => $portals->studentAcademicLife((int) $student['id'], $yearId),
            ];
        } elseif ($kind === 'teacher' && $yearId !== null) {
            $payload = [
                'teacher' => ['id' => (int) $teacher['id'], 'full_name' => (string) $teacher['full_name']],
                'workspace' => $portals->teacherWorkspace((int) $teacher['id'], $yearId),
            ];
        } elseif ($kind === 'guardian' && $yearId !== null) {
            $repo = new GuardianRepository();
            $children = [];
            $profiles = [];
            foreach ($guardians as $guardian) {
                // Verified relationships only -- the same rule as the family portal.
                foreach ($repo->getStudentsForGuardian((int) $guardian['id'], true) as $child) {
                    $children[] = ['id' => (int) $child['id'], 'full_name' => (string) $child['full_name']];
                    $profiles[(string) $child['id']] = $portals->childProfile((int) $child['id'], $yearId, $userId);
                }
            }
            $payload = ['children' => $children, 'profiles' => $profiles];
        } elseif ($kind === 'staff') {
            $payload = ['stats' => (new DashboardStatsService())->build()];
        }

        $this->ok([
            'kind' => $kind,
            'available' => $available,
            'year' => $yearId !== null ? ['id' => $yearId, 'label' => AcademicYearContext::label()] : null,
            'payload' => $payload,
        ]);
    }

    /**
     * GET /api/v1/missions[?locale=ar|en] -- the same personal mission center
     * the web renders, computed by the SAME MissionService from live records.
     * The account's grants are passed explicitly because a bearer request has
     * no PHP session, and every generator is still gated by the permission its
     * web destination enforces. Nothing is invented for the mobile client.
     */
    public function missions(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        $user = $context['user'];
        $userId = (int) $user['id'];
        $yearId = AcademicYearContext::activeYearId();

        $locale = (string) $request->query('locale', '');
        if ($locale !== '') {
            // Mission titles embed record data, so they are localized at
            // projection time; a session is only the locale carrier here.
            $_SESSION['locale'] = LocaleService::normalize($locale);
        }

        $permissions = (new UserRepository())->permissionCodesFor($userId);
        $result = (new MissionService())->forUser($userId, $yearId, null, $permissions);

        $this->ok([
            'missions' => $result['missions'],
            'summary' => $result['summary'],
            'by_role' => $result['byRole'],
            'failed' => $result['failed'],
            'partial' => $result['partial'],
            'year' => $yearId !== null
                ? ['id' => $yearId, 'label' => AcademicYearContext::label()]
                : null,
        ]);
    }

    /** GET /api/v1/notifications -- the member's own in-app notifications. */
    public function notifications(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        $userId = (int) $context['user']['id'];
        $limit = max(1, min(100, (int) $request->query('limit', '30')));
        $repo = new NotificationRepository();
        $this->ok([
            'unread' => $repo->unreadCount($userId),
            'notifications' => $repo->recent($userId, $limit),
        ]);
    }

    /** POST /api/v1/notifications/read -- {id} or {all:true}. Ownership enforced by the repository. */
    public function readNotifications(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        $userId = (int) $context['user']['id'];
        $body = $this->jsonBody();
        $repo = new NotificationRepository();
        if (!empty($body['all'])) {
            $repo->markAllRead($userId);
        } else {
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0 || $repo->findForUser($id, $userId) === null) {
                $this->fail('not_found', 404);
                return;
            }
            $repo->markRead($id, $userId);
        }
        $this->ok(['unread' => $repo->unreadCount($userId)]);
    }

    /** GET /api/v1/security -- the Security & Recovery center, same data as /security. */
    public function security(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        $userId = (int) $context['user']['id'];
        // The bearer context is minimized (no password hash, no MFA fields);
        // the security center re-reads the full auth row like the web does.
        $user = (new UserRepository())->findForAuth($userId);
        if ($user === null || (int) $user['is_active'] !== 1) {
            $this->fail('unauthorized', 401);
            return;
        }
        $codes = new RecoveryCodeService();
        $this->ok([
            'active_codes' => $codes->activeCount($userId),
            'set_size' => RecoveryCodeService::SET_SIZE,
            'last_generated' => $codes->lastIssuedAt($userId),
            'codes_available' => RecoveryCodeService::available(),
            'mfa_enabled' => !empty($user['mfa_enabled_at']),
            'events' => $this->securityEvents($userId),
        ]);
    }

    /** POST /api/v1/security/recovery-codes -- replace the set after the current password. Codes shown once. */
    public function recoveryCodes(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        $userId = (int) $context['user']['id'];
        $user = (new UserRepository())->findForAuth($userId);
        if ($user === null || (int) $user['is_active'] !== 1) {
            $this->fail('unauthorized', 401);
            return;
        }
        $body = $this->jsonBody();
        $current = (string) ($body['current_password'] ?? '');
        if ($current === '' || !PasswordHasher::verify($current, (string) $user['password_hash'])) {
            $this->fail('current_password_required', 403);
            return;
        }
        $set = (new RecoveryCodeService())->issue($userId, $userId);
        if ($set['status'] !== 'ok') {
            $this->fail('unavailable', 503);
            return;
        }
        $this->ok(['codes' => $set['codes'], 'generated_at' => $set['generated_at']]);
    }

    /**
     * POST /api/v1/security/password -- change own password. The epoch bump
     * invalidates every other session/device; THIS device is re-registered
     * with the new epoch so the holder stays signed in, exactly like the web
     * session adopts the new epoch.
     */
    public function changePassword(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        ['device' => $device] = $context;
        $user = (new UserRepository())->findForAuth((int) $context['user']['id']);
        if ($user === null || (int) $user['is_active'] !== 1) {
            $this->fail('unauthorized', 401);
            return;
        }
        $body = $this->jsonBody();
        $current = (string) ($body['current_password'] ?? '');
        $password = (string) ($body['password'] ?? '');
        $confirm = (string) ($body['password_confirm'] ?? '');

        if ($current === '' || !PasswordHasher::verify($current, (string) $user['password_hash'])) {
            ActivityLogger::log('password.change_failed', 'users', (int) $user['id'], 'Current password rejected (mobile)');
            $this->fail('current_password_required', 403);
            return;
        }
        $error = PasswordPolicyService::validate(
            $password,
            $confirm,
            (string) $user['username'],
            (string) $user['full_name'],
            (string) $user['password_hash']
        );
        if ($error !== null) {
            $this->fail('policy:' . $error, 400);
            return;
        }

        $users = new UserRepository();
        $users->replacePassword((int) $user['id'], PasswordHasher::hash($password), false);
        $fresh = $users->findForAuth((int) $user['id']);
        if ($fresh === null) {
            $this->fail('unavailable', 503);
            return;
        }
        $registered = (new SyncDeviceService())->register(
            $fresh,
            (string) $device['device_uid'],
            (string) $device['name'],
            (string) $device['platform']
        );
        if ($registered === null) {
            $this->fail('device_revoked', 403);
            return;
        }
        ActivityLogger::log('password.changed', 'users', (int) $user['id'], 'Password changed by the account holder (mobile)');
        $this->ok([
            'token' => $registered['token'],
            'lease' => $registered['lease'],
            'device' => [
                'id' => (int) $registered['device']['id'],
                'lease_expires_at' => $registered['device']['lease_expires_at'],
            ],
        ]);
    }

    /** GET /api/v1/devices -- the member's own registered devices. */
    public function devices(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        $current = (int) $context['device']['id'];
        $rows = (new SyncDeviceService())->forUser((int) $context['user']['id']);
        $this->ok(['devices' => array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'platform' => (string) $row['platform'],
            'lease_expires_at' => $row['lease_expires_at'],
            'last_seen_at' => $row['last_seen_at'],
            'revoked_at' => $row['revoked_at'],
            'created_at' => $row['created_at'],
            'current' => (int) $row['id'] === $current,
        ], $rows)]);
    }

    /** POST /api/v1/devices/revoke -- {device_id}. Own devices only; the current device signs out via logout. */
    public function revokeDevice(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        $body = $this->jsonBody();
        $deviceId = (int) ($body['device_id'] ?? 0);
        $devices = new SyncDeviceService();
        $target = $deviceId > 0 ? $devices->find($deviceId) : null;
        if ($target === null || (int) $target['user_id'] !== (int) $context['user']['id']) {
            $this->fail('not_found', 404);
            return;
        }
        if ($deviceId === (int) $context['device']['id']) {
            $this->fail('current_device', 400);
            return;
        }
        $devices->revoke($deviceId, (int) $context['user']['id']);
        $this->ok(['revoked' => true]);
    }

    /**
     * POST /api/v1/auth/activate -- stateless activation for the mobile app:
     * slip code + the holder's own new password, then device registration and
     * the one-time recovery-code set, mirroring the web activation journey.
     * Cloud only: a gateway replica never activates accounts.
     */
    public function activate(Request $request): void
    {
        $this->jsonHeaders();
        if (GatewayBridgeService::enabled()) {
            $this->fail('gateway_mode', 403);
            return;
        }
        $body = $this->jsonBody();
        $code = (string) ($body['code'] ?? '');
        $password = (string) ($body['password'] ?? '');
        $confirm = (string) ($body['password_confirm'] ?? '');
        $deviceUid = (string) ($body['device_uid'] ?? '');
        $deviceName = (string) ($body['device_name'] ?? 'Mobile device');

        $service = new AccountActivationService();
        $verified = $service->verify($code, $request->ip());
        if ($verified['status'] !== 'ok') {
            $this->fail('activation:' . $verified['status'], 400);
            return;
        }
        $result = $service->redeem($code, $password, $confirm, $request->ip());
        if ($result['status'] === 'password_rejected') {
            $this->fail('policy:' . (string) ($result['error'] ?? ''), 400);
            return;
        }
        if ($result['status'] !== 'ok') {
            $this->fail('activation:' . $result['status'], 400);
            return;
        }

        $user = (new UserRepository())->findForAuth((int) $result['user_id']);
        if ($user === null) {
            $this->fail('unavailable', 503);
            return;
        }
        try {
            $registered = (new SyncDeviceService())->register($user, $deviceUid, $deviceName, 'android');
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage(), 400);
            return;
        }
        if ($registered === null) {
            $this->fail('device_revoked', 403);
            return;
        }
        $set = (new RecoveryCodeService())->issue((int) $user['id'], (int) $user['id']);

        $this->ok([
            'user' => [
                'id' => (int) $user['id'],
                'username' => (string) $user['username'],
                'full_name' => (string) $user['full_name'],
                'role_code' => (string) ($user['role_code'] ?? ''),
                'school_id' => $user['school_id'] !== null ? (int) $user['school_id'] : null,
            ],
            'device' => [
                'id' => (int) $registered['device']['id'],
                'device_uid' => (string) $registered['device']['device_uid'],
                'lease_expires_at' => $registered['device']['lease_expires_at'],
            ],
            'token' => $registered['token'],
            'lease' => $registered['lease'],
            'recovery_codes' => $set['status'] === 'ok' ? $set['codes'] : [],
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