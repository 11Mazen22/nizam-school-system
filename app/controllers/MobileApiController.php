<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Middleware\AcademicYearContext;
use App\Middleware\DeviceAuthMiddleware;
use App\Repositories\AdmissionsRepository;
use App\Repositories\FinanceGovernanceRepository;
use App\Repositories\FinanceRepository;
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
use App\Services\AdmissionDocumentService;
use App\Services\DashboardStatsService;
use App\Services\GatewayBridgeService;
use App\Services\HomeworkService;
use App\Services\LocaleService;
use App\Services\MissionService;
use App\Services\ModuleManager;
use App\Services\PasswordHasher;
use App\Services\PasswordPolicyService;
use App\Services\PortalService;
use App\Services\RecoveryCodeService;
use App\Services\RecoveryRequestService;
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

    /**
     * GET /api/v1/homework/queue -- the signed-in teacher's own review queue,
     * produced by the same HomeworkService query the web portal uses. An
     * account that is not an assigned teacher has no queue: administration
     * reviews individual sheets rather than owning another teacher's work.
     */
    public function homeworkQueue(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        $user = $context['user'];
        $permissions = (new UserRepository())->permissionCodesFor((int) $user['id']);
        if (!in_array('homework.view', $permissions, true) || !in_array('homework.manage', $permissions, true)) {
            $this->fail('forbidden', 403);
            return;
        }
        $teacher = (new TeacherRepository())->findForUser((int) $user['id']);
        if ($teacher === null) {
            $this->fail('teacher_required', 403);
            return;
        }

        $yearId = AcademicYearContext::activeYearId();
        $rows = $yearId === null
            ? []
            : (new HomeworkService())->reviewQueue((int) $teacher['id'], $yearId);

        $this->ok([
            'assignments' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'status' => (string) $row['status'],
                'class_id' => (int) $row['class_id'],
                'class_name' => (string) $row['class_name'],
                'due_on' => (string) $row['due_on'],
                'expected' => (int) $row['expected'],
                'entered' => (int) $row['entered'],
                'unreviewed' => (int) $row['unreviewed'],
                'days_overdue' => (int) $row['days_overdue'],
            ], $rows),
            'teacher' => [
                'id' => (int) $teacher['id'],
                'full_name' => (string) $teacher['full_name'],
            ],
            'year' => $yearId !== null ? ['id' => $yearId, 'label' => AcademicYearContext::label()] : null,
        ]);
    }

    /**
     * GET /api/v1/homework/{id}/review -- one assignment's review sheet: the
     * class roster with each learner's recorded outcome, exactly the shape the
     * web screen renders.
     */
    public function homeworkSheet(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->fail('not_found', 404);
            return;
        }
        $permissions = (new UserRepository())->permissionCodesFor((int) $context['user']['id']);
        $assignment = $this->reviewableHomework($context['user'], $permissions, $id);
        if ($assignment === null) {
            return; // response already sent
        }

        try {
            $sheet = (new HomeworkService())->sheet($id);
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage(), 404);
            return;
        }

        $this->ok($this->reviewSheetPayload($sheet, $request));
    }

    /**
     * POST /api/v1/homework/{id}/review -- record statuses, scores and feedback.
     * The same HomeworkService rules apply as on the web: a draft cannot be
     * reviewed, an off-roster learner is refused, and a score must be numeric
     * and within the assignment's maximum. Nothing is accepted on trust.
     */
    public function homeworkReview(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->fail('not_found', 404);
            return;
        }
        $permissions = (new UserRepository())->permissionCodesFor((int) $context['user']['id']);
        $assignment = $this->reviewableHomework($context['user'], $permissions, $id);
        if ($assignment === null) {
            return; // response already sent
        }

        $body = $this->jsonBody();
        $rows = $body['rows'] ?? null;
        if (!is_array($rows) || $rows === []) {
            $this->fail('invalid_rows', 400);
            return;
        }

        $statuses = [];
        $scores = [];
        $feedback = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                $this->fail('invalid_rows', 400);
                return;
            }
            $studentId = (int) ($row['student_id'] ?? 0);
            if ($studentId <= 0) {
                $this->fail('invalid_rows', 400);
                return;
            }
            $statuses[$studentId] = (string) ($row['status'] ?? '');
            if (array_key_exists('score', $row) && $row['score'] !== null && $row['score'] !== '') {
                $scores[$studentId] = (string) $row['score'];
            }
            if (array_key_exists('feedback', $row) && $row['feedback'] !== null) {
                $feedback[$studentId] = mb_substr((string) $row['feedback'], 0, 255);
            }
        }

        try {
            $sheet = (new HomeworkService())->saveReview($id, $statuses, $scores, $feedback);
        } catch (RuntimeException $e) {
            $code = $e->getMessage();
            $status = match ($code) {
                HomeworkService::ERR_NOT_FOUND => 404,
                HomeworkService::ERR_STATE => 409,
                default => 422,
            };
            $this->fail($code, $status);
            return;
        }

        $this->ok($this->reviewSheetPayload($sheet, $request));
    }

    // -------------------------------------------------------------------
    // Admissions office (web: /admissions) -- the same pipeline service,
    // the same module gate and the same permission split as the browser.
    // -------------------------------------------------------------------

    /** GET /api/v1/admissions[?status=&locale=] -- the office queue. */
    public function admissionsQueue(Request $request): void
    {
        $context = $this->staffContext(['admissions.view'], 'admissions');
        if ($context === null) {
            return;
        }
        $status = trim((string) $request->query('status', ''));
        if ($status !== '' && !in_array($status, AdmissionsRepository::STATUSES, true)) {
            $this->fail('invalid_status', 422);
            return;
        }

        $repo = new AdmissionsRepository();
        $arabic = LocaleService::normalize((string) $request->query('locale', '')) === 'ar';
        $rows = $repo->all($status === '' ? null : $status);

        $this->ok([
            'applications' => array_map(
                fn (array $row): array => $this->admissionPayload($row, $arabic),
                $rows
            ),
            'counts' => $repo->countByStatus(),
            'statuses' => AdmissionsRepository::STATUSES,
            'can_manage' => in_array('admissions.manage', $context['permissions'], true),
        ]);
    }

    /** GET /api/v1/admissions/{id} -- one file: checklist, trail, decision state. */
    public function admissionSheet(Request $request): void
    {
        $context = $this->staffContext(['admissions.view'], 'admissions');
        if ($context === null) {
            return;
        }
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->fail('not_found', 404);
            return;
        }
        $this->respondAdmission($id, $request, $context['permissions']);
    }

    /** POST /api/v1/admissions/{id}/stage -- move the pipeline forward. */
    public function admissionStage(Request $request): void
    {
        $context = $this->staffContext(['admissions.manage'], 'admissions');
        if ($context === null) {
            return;
        }
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->fail('not_found', 404);
            return;
        }
        $body = $this->jsonBody();
        $note = trim((string) ($body['note'] ?? '')) ?: null;

        try {
            (new AdmissionDocumentService())->moveStage(
                $id,
                (string) ($body['status'] ?? ''),
                $note,
                (int) $context['user']['id']
            );
        } catch (RuntimeException $e) {
            $this->failAdmission($e);
            return;
        }

        $this->respondAdmission($id, $request, $context['permissions']);
    }

    /** POST /api/v1/admissions/{id}/decision -- offer, waitlist or reject. */
    public function admissionDecision(Request $request): void
    {
        $context = $this->staffContext(['admissions.manage'], 'admissions');
        if ($context === null) {
            return;
        }
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->fail('not_found', 404);
            return;
        }
        $body = $this->jsonBody();
        $note = trim((string) ($body['note'] ?? '')) ?: null;

        try {
            (new AdmissionDocumentService())->decide(
                $id,
                (string) ($body['decision'] ?? ''),
                $note,
                (int) $context['user']['id']
            );
        } catch (RuntimeException $e) {
            $this->failAdmission($e);
            return;
        }

        $this->respondAdmission($id, $request, $context['permissions']);
    }

    // -------------------------------------------------------------------
    // School-assisted recovery queue (web: /recovery-queue). Verification
    // and approval stay two different officers, enforced by the service.
    // -------------------------------------------------------------------

    /** GET /api/v1/recovery-queue -- the officer queue and its counts. */
    public function recoveryQueue(Request $request): void
    {
        $context = $this->staffContext(['users.manage'], null);
        if ($context === null) {
            return;
        }

        $service = new RecoveryRequestService();
        $actorId = (int) $context['user']['id'];
        $rows = $service->queue();

        $this->ok([
            'requests' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'reference' => (string) $row['reference'],
                'status' => (string) $row['status'],
                'effective_status' => (string) $row['effective_status'],
                'claimed_identifier' => (string) $row['claimed_identifier'],
                'requester_name' => $row['requester_name'] === null ? null : (string) $row['requester_name'],
                'contact_note' => $row['contact_note'] === null ? null : (string) $row['contact_note'],
                'reason' => $row['reason'] === null ? null : (string) $row['reason'],
                'requested_at' => (string) $row['requested_at'],
                'username' => $row['username'] === null ? null : (string) $row['username'],
                'full_name' => $row['full_name'] === null ? null : (string) $row['full_name'],
                'verified_at' => $row['verified_at'] === null ? null : (string) $row['verified_at'],
                'verified_by_me' => $row['verified_by'] !== null && (int) $row['verified_by'] === $actorId,
                'approvable_by_me' => (string) $row['status'] === 'verified'
                    && $row['verified_by'] !== null
                    && (int) $row['verified_by'] !== $actorId,
                'token_prefix' => $row['token_prefix'] === null ? null : (string) $row['token_prefix'],
                'token_expires_at' => $row['token_expires_at'] === null ? null : (string) $row['token_expires_at'],
            ], $rows),
            'counts' => $service->counts(),
        ]);
    }

    /** POST /api/v1/recovery-queue/{id}/verify -- record the identity proof. */
    public function recoveryVerify(Request $request): void
    {
        $context = $this->staffContext(['users.manage'], null);
        if ($context === null) {
            return;
        }
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->fail('not_found', 404);
            return;
        }
        $body = $this->jsonBody();
        $result = (new RecoveryRequestService())->verify(
            $id,
            (int) $context['user']['id'],
            (string) ($body['username'] ?? ''),
            (string) ($body['note'] ?? '')
        );
        if ($result['status'] !== 'ok') {
            $this->fail($result['status'], $this->recoveryStatus($result['status']));
            return;
        }

        $this->ok(['status' => 'ok', 'username' => $result['username']]);
    }

    /** POST /api/v1/recovery-queue/{id}/approve -- mint the one-time code. */
    public function recoveryApprove(Request $request): void
    {
        $context = $this->staffContext(['users.manage'], null);
        if ($context === null) {
            return;
        }
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->fail('not_found', 404);
            return;
        }
        $result = (new RecoveryRequestService())->approve($id, (int) $context['user']['id']);
        if ($result['status'] !== 'ok') {
            $this->fail($result['status'], $this->recoveryStatus($result['status']));
            return;
        }

        // The code crosses the wire once, for the officer to hand over offline.
        // Only its digest and prefix persist -- nothing here is stored.
        $this->ok([
            'status' => 'ok',
            'code' => $result['code'],
            'code_prefix' => $result['code_prefix'],
            'expires_at' => $result['expires_at'],
            'username' => $result['username'],
            'full_name' => $result['full_name'],
        ]);
    }

    /** POST /api/v1/recovery-queue/{id}/reject -- with the officer's reason. */
    public function recoveryReject(Request $request): void
    {
        $context = $this->staffContext(['users.manage'], null);
        if ($context === null) {
            return;
        }
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->fail('not_found', 404);
            return;
        }
        $body = $this->jsonBody();
        $result = (new RecoveryRequestService())->reject(
            $id,
            (int) $context['user']['id'],
            (string) ($body['reason'] ?? '')
        );
        if ($result['status'] !== 'ok') {
            $this->fail($result['status'], $this->recoveryStatus($result['status']));
            return;
        }

        $this->ok(['status' => 'ok']);
    }

    // -------------------------------------------------------------------
    // Finance (web: /finance). Staff holding finance.view see the year's
    // books; anyone else with a learner link sees only their own balance,
    // computed by the same PortalService the family portal uses.
    // -------------------------------------------------------------------

    /** GET /api/v1/finance -- staff books or the member's own balance. */
    public function finance(Request $request): void
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return;
        }
        $userId = (int) $context['user']['id'];
        $permissions = (new UserRepository())->permissionCodesFor($userId);
        $yearId = AcademicYearContext::activeYearId();

        if (in_array('finance.view', $permissions, true)) {
            if (!(new ModuleManager())->isEnabled('finance')) {
                $this->fail('module_disabled', 409);
                return;
            }
            $repo = new FinanceRepository();
            $recent = $repo->allInvoices($yearId);

            $this->ok([
                'mode' => 'staff',
                'year' => $yearId !== null ? ['id' => $yearId, 'label' => AcademicYearContext::label()] : null,
                'summary' => $repo->getSummary($yearId),
                'invoices' => array_map(
                    fn (array $row): array => $this->invoicePayload($row),
                    array_slice($recent, 0, 10)
                ),
                'can_manage' => in_array('finance.manage', $permissions, true),
            ]);
            return;
        }

        $student = (new StudentRepository())->findForUser($userId);
        $guardians = (new GuardianRepository())->forUser($userId);
        if ($yearId === null || ($student === null && $guardians === [])) {
            $this->fail('forbidden', 403);
            return;
        }

        $portals = new PortalService();
        $members = [];
        if ($student !== null) {
            $profile = $portals->childProfile((int) $student['id'], $yearId, null);
            $members[] = $this->familyMember((int) $student['id'], (string) $student['full_name'], $profile);
        }
        $guardianRepo = new GuardianRepository();
        foreach ($guardians as $guardian) {
            foreach ($guardianRepo->getStudentsForGuardian((int) $guardian['id'], true) as $child) {
                $profile = $portals->childProfile((int) $child['id'], $yearId, $userId);
                $members[] = $this->familyMember((int) $child['id'], (string) $child['full_name'], $profile);
            }
        }

        $this->ok([
            'mode' => 'family',
            'year' => ['id' => $yearId, 'label' => AcademicYearContext::label()],
            'members' => $members,
        ]);
    }

    /** GET /api/v1/finance/invoices[?status=] -- the invoice register. */
    public function financeInvoices(Request $request): void
    {
        $context = $this->staffContext(['finance.view'], 'finance');
        if ($context === null) {
            return;
        }
        $status = trim((string) $request->query('status', ''));
        if ($status !== '' && !in_array($status, ['pending', 'partial', 'paid', 'cancelled'], true)) {
            $this->fail('invalid_status', 422);
            return;
        }

        $rows = (new FinanceRepository())->allInvoices(
            AcademicYearContext::activeYearId(),
            null,
            $status === '' ? null : $status
        );

        $this->ok([
            'invoices' => array_map(fn (array $row): array => $this->invoicePayload($row), $rows),
            'can_manage' => in_array('finance.manage', $context['permissions'], true),
        ]);
    }

    /** GET /api/v1/finance/invoices/{id} -- invoice, receipts and waivers. */
    public function financeInvoice(Request $request): void
    {
        $context = $this->staffContext(['finance.view'], 'finance');
        if ($context === null) {
            return;
        }
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->fail('not_found', 404);
            return;
        }

        $repo = new FinanceRepository();
        $invoice = $repo->findInvoice($id);
        if ($invoice === null) {
            $this->fail('not_found', 404);
            return;
        }

        $payments = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'receipt_number' => (string) $row['receipt_number'],
            'amount' => (float) $row['amount'],
            'payment_date' => (string) $row['payment_date'],
            'payment_method' => (string) $row['payment_method'],
            'reference_number' => $row['reference_number'] === null ? null : (string) $row['reference_number'],
            'notes' => $row['notes'] === null ? null : (string) $row['notes'],
            'recorded_by' => $row['recorded_by_name'] === null ? null : (string) $row['recorded_by_name'],
        ], $repo->getPayments($id));

        $waivers = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'amount' => (float) $row['amount'],
            'reason' => (string) $row['reason'],
            'status' => (string) $row['status'],
            'requester' => $row['requester_name'] === null ? null : (string) $row['requester_name'],
            'decider' => $row['decider_name'] === null ? null : (string) $row['decider_name'],
            'created_at' => (string) $row['created_at'],
        ], (new FinanceGovernanceRepository())->waiversForInvoice($id));

        $this->ok([
            'invoice' => $this->invoicePayload($invoice),
            'payments' => $payments,
            'waivers' => $waivers,
            'can_manage' => in_array('finance.manage', $context['permissions'], true),
            'can_approve_waivers' => in_array('finance.approve', $context['permissions'], true),
        ]);
    }

    /** POST /api/v1/finance/invoices/{id}/payments -- record a receipt. */
    public function financePayment(Request $request): void
    {
        $context = $this->staffContext(['finance.manage'], 'finance');
        if ($context === null) {
            return;
        }
        $id = $request->paramInt('id');
        if ($id === null) {
            $this->fail('not_found', 404);
            return;
        }

        $body = $this->jsonBody();
        $amount = round((float) ($body['amount'] ?? 0), 2);
        if ($amount <= 0) {
            $this->fail('invalid_payment_amount', 422);
            return;
        }
        $method = (string) ($body['payment_method'] ?? 'cash');
        if (!in_array($method, ['cash', 'bank_transfer', 'card', 'cheque'], true)) {
            $this->fail('invalid_payment_method', 422);
            return;
        }
        $date = trim((string) ($body['payment_date'] ?? '')) ?: date('Y-m-d');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $this->fail('invalid_payment_date', 422);
            return;
        }

        $receipt = 'REC-' . date('Y') . '-' . str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);

        try {
            (new FinanceRepository())->recordPayment([
                'invoice_id' => $id,
                'receipt_number' => $receipt,
                'amount' => $amount,
                'payment_date' => $date,
                'payment_method' => $method,
                'reference_number' => trim((string) ($body['reference_number'] ?? '')) ?: null,
                'notes' => trim((string) ($body['notes'] ?? '')) ?: null,
                'recorded_by' => (int) $context['user']['id'],
            ]);
        } catch (RuntimeException $e) {
            $code = $e->getMessage();
            $status = match ($code) {
                'invoice_not_found' => 404,
                'period_locked', 'invoice_cancelled', 'invoice_already_paid', 'payment_exceeds_balance' => 409,
                default => 422,
            };
            $this->fail($code, $status);
            return;
        }

        $invoice = (new FinanceRepository())->findInvoice($id);
        $this->ok([
            'receipt_number' => $receipt,
            'invoice' => $invoice === null ? null : $this->invoicePayload($invoice),
        ]);
    }

    /**
     * Bearer-auth staff context for a web destination: module gate first
     * (exactly the web middleware order), then the route's permission.
     *
     * @param string[] $required
     * @return array{user:array<string,mixed>, permissions:string[]}|null
     */
    private function staffContext(array $required, ?string $module): ?array
    {
        $this->jsonHeaders();
        $context = DeviceAuthMiddleware::context();
        if ($context === null) {
            $this->fail('unauthorized', 401);
            return null;
        }
        if ($module !== null && !(new ModuleManager())->isEnabled($module)) {
            $this->fail('module_disabled', 409);
            return null;
        }
        $permissions = (new UserRepository())->permissionCodesFor((int) $context['user']['id']);
        foreach ($required as $code) {
            if (!in_array($code, $permissions, true)) {
                $this->fail('forbidden', 403);
                return null;
            }
        }

        return ['user' => $context['user'], 'permissions' => $permissions];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function admissionPayload(array $row, bool $arabic): array
    {
        $grade = $arabic && (string) ($row['grade_name_ar'] ?? '') !== ''
            ? (string) $row['grade_name_ar']
            : (string) ($row['grade_name_en'] ?? '');

        return [
            'id' => (int) $row['id'],
            'application_number' => (string) $row['application_number'],
            'applicant_name' => (string) $row['applicant_name'],
            'gender' => (string) $row['gender'],
            'date_of_birth' => (string) $row['date_of_birth'],
            'status' => (string) $row['status'],
            'grade_id' => (int) $row['grade_id'],
            'grade_name' => $grade,
            'academic_year_label' => (string) ($row['academic_year_label'] ?? ''),
            'guardian' => [
                'name' => (string) $row['guardian_name'],
                'phone' => (string) $row['guardian_phone'],
                'email' => $row['guardian_email'] === null || $row['guardian_email'] === ''
                    ? null
                    : (string) $row['guardian_email'],
                'relationship' => (string) ($row['guardian_relationship'] ?? ''),
            ],
            'assessment' => [
                'date' => $row['assessment_date'] === null ? null : (string) $row['assessment_date'],
                'score' => $row['assessment_score'] === null ? null : (float) $row['assessment_score'],
                'notes' => $row['assessment_notes'] === null || $row['assessment_notes'] === ''
                    ? null
                    : (string) $row['assessment_notes'],
            ],
            'decision' => [
                'date' => $row['decision_date'] === null ? null : (string) $row['decision_date'],
                'notes' => $row['decision_notes'] === null || $row['decision_notes'] === ''
                    ? null
                    : (string) $row['decision_notes'],
            ],
            'enrolled_student_id' => $row['enrolled_student_id'] === null ? null : (int) $row['enrolled_student_id'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    /** @param string[] $permissions */
    private function respondAdmission(int $id, Request $request, array $permissions): void
    {
        try {
            $sheet = (new AdmissionDocumentService())->sheet($id);
        } catch (RuntimeException $e) {
            $this->failAdmission($e);
            return;
        }

        $arabic = LocaleService::normalize((string) $request->query('locale', '')) === 'ar';
        $this->ok([
            'application' => $this->admissionPayload($sheet['application'], $arabic),
            'documents' => array_map(static fn (array $row): array => [
                'kind' => (string) $row['kind'],
                'received' => (int) $row['is_received'] === 1,
                'received_on' => $row['received_on'] === null ? null : (string) $row['received_on'],
                'file_name' => $row['original_name'] === null ? null : (string) $row['original_name'],
                'notes' => $row['notes'] === null ? null : (string) $row['notes'],
            ], $sheet['documents']),
            'completeness' => $sheet['completeness'],
            'history' => array_map(static fn (array $row): array => [
                'from' => $row['from_status'] === null ? null : (string) $row['from_status'],
                'to' => (string) $row['to_status'],
                'note' => $row['note'] === null ? null : (string) $row['note'],
                'actor' => $row['actor_name'] === null ? null : (string) $row['actor_name'],
                'created_at' => (string) $row['created_at'],
            ], $sheet['history']),
            'decidable' => (bool) $sheet['decidable'],
            'statuses' => AdmissionsRepository::STATUSES,
            'can_manage' => in_array('admissions.manage', $permissions, true),
        ]);
    }

    private function failAdmission(RuntimeException $e): void
    {
        $code = $e->getMessage();
        $status = match ($code) {
            AdmissionDocumentService::ERR_NOT_FOUND => 404,
            AdmissionDocumentService::ERR_STATUS, AdmissionDocumentService::ERR_DECISION => 422,
            AdmissionDocumentService::ERR_RECEIVED => 409,
            default => 422,
        };
        $this->fail($code, $status);
    }

    private function recoveryStatus(string $code): int
    {
        return match ($code) {
            'not_found' => 404,
            'unavailable' => 503,
            'not_pending', 'not_verified', 'needs_independent_approver', 'conflict' => 409,
            default => 422,
        };
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function invoicePayload(array $row): array
    {
        $net = round(
            (float) $row['total_amount'] - (float) $row['discount_amount'] - (float) $row['paid_amount'],
            2
        );

        return [
            'id' => (int) $row['id'],
            'invoice_number' => (string) $row['invoice_number'],
            'student_id' => (int) $row['student_id'],
            'student_name' => isset($row['student_name']) ? (string) $row['student_name'] : null,
            'student_code' => isset($row['student_code']) ? (string) $row['student_code'] : null,
            'title' => (string) $row['title'],
            'total_amount' => (float) $row['total_amount'],
            'discount_amount' => (float) $row['discount_amount'],
            'paid_amount' => (float) $row['paid_amount'],
            'balance' => $net,
            'status' => (string) $row['status'],
            'due_date' => (string) $row['due_date'],
        ];
    }

    /** @param array<string,mixed> $profile @return array<string,mixed> */
    private function familyMember(int $studentId, string $name, array $profile): array
    {
        return [
            'student_id' => $studentId,
            'full_name' => $name,
            'balance' => (float) $profile['balance'],
            'invoices' => array_map(
                fn (array $row): array => $this->invoicePayload($row),
                $profile['invoices']
            ),
        ];
    }

    /**
     * The assignment, if this member may review it, or null after a JSON error
     * has been sent. A teacher reviews their own homework; an administrator
     * holding settings.manage may review any sheet in the school. Both also
     * need the web route's own grants, so mobile can never exceed the browser.
     *
     * @param array<string,mixed> $user
     * @param string[] $permissions
     * @return array<string,mixed>|null
     */
    private function reviewableHomework(array $user, array $permissions, int $id): ?array
    {
        if (!in_array('homework.view', $permissions, true) || !in_array('homework.manage', $permissions, true)) {
            $this->fail('forbidden', 403);
            return null;
        }
        $homework = (new HomeworkService())->find($id);
        if ($homework === null) {
            $this->fail('not_found', 404);
            return null;
        }
        $teacher = (new TeacherRepository())->findForUser((int) $user['id']);
        $owned = $teacher !== null && (int) $teacher['id'] === (int) ($homework['teacher_id'] ?? 0);
        if (!$owned && !in_array('settings.manage', $permissions, true)) {
            $this->fail('forbidden', 403);
            return null;
        }

        return $homework;
    }

    /**
     * @param array<string,mixed> $sheet
     * @return array<string,mixed>
     */
    private function reviewSheetPayload(array $sheet, Request $request): array
    {
        $assignment = $sheet['assignment'];
        $arabic = LocaleService::normalize((string) $request->query('locale', '')) === 'ar';
        $subject = $arabic && (string) ($assignment['subject_ar'] ?? '') !== ''
            ? (string) $assignment['subject_ar']
            : (string) ($assignment['subject_en'] ?? '');

        return [
            'assignment' => [
                'id' => (int) $assignment['id'],
                'title' => (string) $assignment['title'],
                'status' => (string) $assignment['status'],
                'class_id' => (int) $assignment['class_id'],
                'class_name' => (string) $assignment['class_name'],
                'subject' => $subject,
                'due_on' => (string) $assignment['due_on'],
                'max_score' => $assignment['max_score'] === null ? null : (float) $assignment['max_score'],
            ],
            'rows' => array_map(static fn (array $row): array => [
                'student_id' => (int) $row['student_id'],
                'full_name' => (string) $row['full_name'],
                'student_code' => (string) $row['student_code'],
                'status' => (string) $row['status'],
                'recorded' => (bool) $row['recorded'],
                'score' => $row['score'] === null ? null : (float) $row['score'],
                'feedback' => (string) $row['feedback'],
                'percent' => $row['percent'] === null ? null : (float) $row['percent'],
            ], $sheet['rows']),
            'summary' => $sheet['summary'],
            'recording' => (bool) $sheet['recording'],
        ];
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