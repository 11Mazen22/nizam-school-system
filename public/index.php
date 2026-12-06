<?php

declare(strict_types=1);

// Production error policy for a school server: never print PHP warnings,
// paths or SQL text into a page staff are using -- log them instead, and let
// ErrorHandler render the friendly reference page. NIZAM_DEBUG=1 restores
// on-screen errors for local development only.
ini_set('display_errors', getenv('NIZAM_DEBUG') === '1' ? '1' : '0');
ini_set('log_errors', '1');

// Only relevant under `php -S ... public/index.php` (local dev/testing) --
// PHP's built-in server routes *every* request through this script when
// invoked this way, unlike Apache/XAMPP (production), whose own
// mod_rewrite (public/.htaccess) already serves a real file directly and
// never reaches this script for one. Without this, a vendored CSS/JS asset
// 404s through the application router instead of being served as-is.
// PHP_SAPI is never 'cli-server' under Apache/php-fpm, so this is inert in
// the shipped deployment target.
if (PHP_SAPI === 'cli-server') {
    $assetPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $assetFile = __DIR__ . $assetPath;
    if ($assetPath !== '/' && is_file($assetFile)) {
        return false;
    }
}

// Platform health check (Railway/Render) -- deliberately answered here,
// before bootstrap.php, config, or any database/session code runs at all.
// A health check exists to answer one question only ("is this container
// alive"), not "is the database reachable" (already covered by this app's
// own extensive testing) or "does this route return exactly 200 for an
// unauthenticated request." Found live: pointing the platform healthcheck
// at /login instead left the deployment stuck indefinitely -- every check
// got a 302 (showLogin() redirecting somewhere), which is a perfectly
// correct response for a browser but which the platform's checker doesn't
// follow and doesn't accept as healthy.
if (($_SERVER['REQUEST_URI'] ?? '') === '/healthz') {
    http_response_code(200);
    header('Content-Type: text/plain');
    echo 'ok';
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

// Deep readiness probe for operators/uptime monitors. Unlike /healthz this
// deliberately exercises generated config + database connectivity; Railway's
// deployment health check remains /healthz so a transient database incident
// cannot create a restart loop that makes recovery harder.
if ((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) === '/readyz') {
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    try {
        $pdo = \App\Database::connection();
        $pdo->query('SELECT 1')->fetchColumn();

        // A reachable database with an old schema still breaks screens (the
        // assessments page 500s when migration 032 has not run). Readiness
        // must mean "this build's schema is present", not just "MySQL answers".
        $migrationsDir = dirname(__DIR__) . '/database/' . ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'migrations-pg' : 'migrations');
        $pending = (new \App\Services\MigrationService())->pendingCountReadOnly($pdo, $migrationsDir);
        if ($pending > 0) {
            http_response_code(503);
            echo 'schema_pending:' . $pending;
            exit;
        }

        http_response_code(200);
        echo 'ready';
    } catch (\Throwable) {
        http_response_code(503);
        echo 'not_ready';
    }
    exit;
}

use App\Controllers\AcademicYearController;
use App\Controllers\AccessReviewController;
use App\Controllers\ActivityLogController;
use App\Controllers\AdmissionsController;
use App\Controllers\AdmissionDocumentController;
use App\Controllers\AssignmentController;
use App\Controllers\AssessmentController;
use App\Controllers\AnnouncementController;
use App\Controllers\AnnouncementTemplateController;
use App\Controllers\ApprovalController;
use App\Controllers\AssetController;
use App\Controllers\BaccalaureateController;
use App\Controllers\TrackChangeController;
use App\Controllers\BaccalaureateExceptionController;
use App\Controllers\HomeworkController;
use App\Controllers\InterventionController;
use App\Controllers\ImprovementController;
use App\Controllers\OffboardingController;
use App\Controllers\AttendanceController;
use App\Controllers\AttendancePolicyController;
use App\Controllers\AuthController;
use App\Controllers\BackupController;
use App\Controllers\CalendarController;
use App\Controllers\ClassController;
use App\Controllers\CollaborationController;
use App\Controllers\CsrfController;
use App\Controllers\CurriculumController;
use App\Controllers\FrontOfficeController;
use App\Controllers\GateController;
use App\Controllers\DashboardController;
use App\Controllers\DataQualityController;
use App\Controllers\DocumentController;
use App\Controllers\EmergencyController;
use App\Controllers\ExamController;
use App\Controllers\ExamSittingController;
use App\Controllers\FinanceController;
use App\Controllers\CommitteeController;
use App\Controllers\DataGovernanceController;
use App\Controllers\PrivacyController;
use App\Controllers\SourceRegistryController;
use App\Controllers\FacilityController;
use App\Controllers\HelpController;
use App\Controllers\RetentionController;
use App\Controllers\GradeController;
use App\Controllers\GuardianController;
use App\Controllers\HrController;
use App\Controllers\ImportController;
use App\Controllers\IdentityController;
use App\Controllers\LibraryController;
use App\Controllers\MaintenanceController;
use App\Controllers\MfaController;
use App\Controllers\MetricController;
use App\Controllers\ModuleController;
use App\Controllers\NotificationController;
use App\Controllers\PasswordController;
use App\Controllers\SafetyController;
use App\Controllers\TripController;
use App\Controllers\ReflectionController;
use App\Controllers\PasswordResetController;
use App\Controllers\PlatformController;
use App\Controllers\MissionController;
use App\Controllers\PortalController;
use App\Controllers\ProjectController;
use App\Controllers\PromotionController;
use App\Controllers\ResendWebhookController;
use App\Controllers\RecoveryController;
use App\Controllers\RecoveryRequestController;
use App\Controllers\RecoveryConsoleApiController;
use App\Controllers\ReportController;
use App\Controllers\MobileApiController;
use App\Controllers\SyncApiController;
use App\Controllers\RoleController;
use App\Controllers\RubricController;
use App\Controllers\RosterVerificationController;
use App\Controllers\ScheduledController;
use App\Controllers\SettingsController;
use App\Controllers\SetupController;
use App\Controllers\RosterImportController;
use App\Controllers\StudentController;
use App\Controllers\StudentExitController;
use App\Controllers\SubjectController;
use App\Controllers\TeacherController;
use App\Controllers\TimetableController;
use App\Controllers\TimetableGapController;
use App\Controllers\TimetableRoomController;
use App\Controllers\LessonCoverController;
use App\Controllers\TransportController;
use App\Controllers\UserController;
use App\Controllers\SecurityController;
use App\Controllers\RecoveryCodeController;
use App\Controllers\BulkOnboardingController;
use App\Controllers\UpgradeController;
use App\Controllers\StudentAffairsController;
use App\Controllers\WelfareController;
use App\Controllers\ExecutiveApprovalController;
use App\Controllers\ExecutiveController;
use App\Controllers\ExecutiveTaskController;
use App\Controllers\ExecutiveDecisionController;
use App\Controllers\ExecutiveMeetingController;
use App\Controllers\ExecutiveRequestController;
use App\Controllers\ExecutiveCorrespondenceController;
use App\Controllers\ExecutiveDocumentController;
use App\Controllers\ExecutiveSetupController;
use App\Controllers\ExecutiveDelegationController;
use App\Middleware\AcademicYearContextMiddleware;
use App\Middleware\ExecutiveAuthorityMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\DeviceAuthMiddleware;
use App\Middleware\ModuleGateMiddleware;
use App\Controllers\AcademicConfigController;
use App\Middleware\RoleGuardMiddleware;
use App\Middleware\SessionMiddleware;
use App\Middleware\TenantMiddleware;
use App\Middleware\SetupGateMiddleware;
use App\Request;
use App\Response;
use App\Router;

Response::securityHeaders();

$session = new SessionMiddleware();
$csrf = new CsrfMiddleware();
$yearContext = new AcademicYearContextMiddleware();
$setupGate = new SetupGateMiddleware();
$tenant = new TenantMiddleware();

$request = new Request();

// The session starts before the Setup Wizard gate because the gate's one
// completed-installation exception (the wizard's own confirmation step) has
// to read the signed-in role. Guarded inside the gate: nothing but /setup/*
// and /lang is reachable before installation, and afterwards /setup/* is
// closed to everyone except the administrator finishing that confirmation.
$session->handle($request);
if (!$setupGate->handle($request)) {
    exit;
}

// The tenant is resolved from the signed-in account on every request, never
// from the URL. It runs before the router so a suspended school cannot reach
// a single controller, and so every query below runs inside the right school.
if (!$tenant->handle($request)) {
    exit;
}

// Locale switch -- infrastructure-level i18n foundation (§C). The actual
// Bootstrap RTL/LTR stylesheet swap is a vendored public/ asset; this is
// the session-side half: which language is active.
if ($request->path() === '/lang') {
    $session->handle($request);
    $to = $request->query('to', 'ar');
    \App\Services\LocaleService::setActive((string) $to);
    // Redirect back to where the request came from -- but ONLY the path,
    // and ONLY if it's actually this same site. Blindly trusting the
    // Referer header as a redirect target is an open-redirect vector: a
    // link on an attacker's page that points here would carry that page as
    // the Referer, and redirecting there verbatim would bounce the victim
    // back to it looking like it came from a trusted flow.
    $back = '/login';
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    // PHP_URL_HOST never includes the port (it's a separate URL component),
    // but $_SERVER['HTTP_HOST'] does (e.g. "127.0.0.1:8080") -- comparing
    // them directly would reject even a genuinely same-origin Referer.
    $currentHost = explode(':', $_SERVER['HTTP_HOST'] ?? '', 2)[0];
    if ($referer !== '' && parse_url($referer, PHP_URL_HOST) === $currentHost) {
        $back = (parse_url($referer, PHP_URL_PATH) ?: '/login');
    }
    Response::redirect($back);
    exit;
}

$router = new Router();

if ($request->path() === '/') {
    Response::redirect('/login');
    exit;
}

// ---------------------------------------------------------------- Setup
$router->get('/setup', [SetupController::class, 'show'], [$session, $csrf]);
$router->post('/setup/database', [SetupController::class, 'saveDatabase'], [$session, $csrf]);
$router->post('/setup/schema', [SetupController::class, 'runSchema'], [$session, $csrf]);
$router->post('/setup/school', [SetupController::class, 'saveSchool'], [$session, $csrf]);
$router->post('/setup/year', [SetupController::class, 'saveYear'], [$session, $csrf]);
$router->post('/setup/admin', [SetupController::class, 'saveAdmin'], [$session, $csrf]);
$router->post('/setup/complete', [SetupController::class, 'complete'], [$session, $csrf]);

// Emergency admin recovery (NOT gated by SetupGateMiddleware — only accessible when users table is empty)
$router->get('/setup/recover-admin', [SetupController::class, 'showRecoverAdmin'], [$session, $csrf]);
$router->post('/setup/recover-admin', [SetupController::class, 'recoverAdmin'], [$session, $csrf]);
$router->post('/setup/recover-admin/reset', [SetupController::class, 'resetAdmin'], [$session, $csrf]);

// ---------------------------------------------------------------- Auth
$router->get('/login', [AuthController::class, 'showLogin'], [$session, $csrf]);
$router->post('/login', [AuthController::class, 'login'], [$session, $csrf]);
$router->get('/login/mfa', [AuthController::class, 'showMfa'], [$session, $csrf]);
$router->post('/login/mfa', [AuthController::class, 'verifyMfa'], [$session, $csrf]);
$router->post('/login/mfa/cancel', [AuthController::class, 'cancelMfa'], [$session, $csrf]);
$router->post('/logout', [AuthController::class, 'logout'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);

// E-mail password reset. The request form always answers the same way, so it
// cannot be used to discover which addresses have accounts; the link carries
// a single-use 256-bit token that expires after 30 minutes.
$router->get('/forgot-password', [PasswordResetController::class, 'showRequest'], [$session, $csrf]);
$router->post('/forgot-password', [PasswordResetController::class, 'sendRequest'], [$session, $csrf]);
$router->get('/reset-password', [PasswordResetController::class, 'showReset'], [$session, $csrf]);
$router->post('/reset-password', [PasswordResetController::class, 'reset'], [$session, $csrf]);

// First-time activation. Public by design: the account holder is not signed
// in yet. The single-use code is checked and redeemed here; no e-mail is sent.
$router->get('/activate', [AuthController::class, 'showActivate'], [$session, $csrf]);
$router->post('/activate', [AuthController::class, 'verifyActivation'], [$session, $csrf]);
$router->post('/activate/password', [AuthController::class, 'completeActivation'], [$session, $csrf]);
$router->post('/activate/cancel', [AuthController::class, 'cancelActivation'], [$session, $csrf]);

// ------------------------------------------------------- Account recovery
// Self-service recovery with a printed Recovery Card. Public by design (the
// person cannot sign in), but every action is CSRF-checked, rate-limited and
// carries no secret in the URL. SetupGateMiddleware explicitly exempts it.
$router->get('/recover', [RecoveryController::class, 'show'], [$session, $csrf]);
$router->post('/recover/username', [RecoveryController::class, 'revealUsername'], [$session, $csrf]);
$router->post('/recover/reset', [RecoveryController::class, 'resetPassword'], [$session, $csrf]);

// A member's own recovery-code set: one code identifies the account, then the
// holder chooses a new password. A wrong code is simply refused.
$router->get('/recover/code', [RecoveryCodeController::class, 'show'], [$session, $csrf]);
$router->post('/recover/code', [RecoveryCodeController::class, 'verify'], [$session, $csrf]);
$router->post('/recover/code/reset', [RecoveryCodeController::class, 'reset'], [$session, $csrf]);

// School-assisted recovery request (Route C). Public by design -- the person
// cannot sign in -- but it files a request only: no credential is accepted or
// issued here, and the page cannot confirm whether an account exists.
$router->get('/recover/request', [RecoveryRequestController::class, 'showRequest'], [$session, $csrf]);
$router->post('/recover/request', [RecoveryRequestController::class, 'submit'], [$session, $csrf]);

// Optional API mode for the portable Recovery Console (token-authenticated,
// stateless). Exempt from the setup gate; see RecoveryConsoleApiController.
$router->post('/recovery-console/api', [RecoveryConsoleApiController::class, 'handle'], []);

// Resend delivery events (delivered / bounced / complained). The Svix
// signature over the raw body is the only authentication this route needs.
$router->post('/webhooks/resend', [ResendWebhookController::class, 'handle'], []);

// Unified sync engine (migration 121). Bearer door for the native app and
// the school gateway; session+CSRF door for the installable PWA. Both reach
// the same services -- see SyncApiController.
$deviceAuth = new DeviceAuthMiddleware();
$router->post('/api/v1/auth/login', [SyncApiController::class, 'login'], []);
$router->post('/api/v1/auth/logout', [SyncApiController::class, 'logout'], [$deviceAuth]);
$router->post('/api/v1/devices', [SyncApiController::class, 'devices'], [$deviceAuth]);
$router->get('/api/v1/sync/pull', [SyncApiController::class, 'pull'], [$deviceAuth]);
$router->post('/api/v1/sync/push', [SyncApiController::class, 'push'], [$deviceAuth]);
$router->get('/api/v1/sync/status', [SyncApiController::class, 'status'], [$deviceAuth]);
$router->post('/api/v1/sync/resolve', [SyncApiController::class, 'resolve'], [$deviceAuth]);
// Gateway bridge doors (migration 122): full-row replication, reference
// refresh and per-owner relay. Bearer + gateway platform + settings.manage,
// enforced inside the controller.
$router->get('/api/v1/sync/reference', [SyncApiController::class, 'reference'], [$deviceAuth]);
$router->get('/api/v1/sync/entity', [SyncApiController::class, 'entity'], [$deviceAuth]);
$router->post('/api/v1/sync/relay', [SyncApiController::class, 'relay'], [$deviceAuth]);
// Mobile product API (Flutter client): identity-linked workspaces computed by
// the same portal services as the web, notifications, and the online-only
// security center. Bearer device auth; activation is stateless and cloud-only.
$router->post('/api/v1/auth/activate', [MobileApiController::class, 'activate'], []);
$router->get('/api/v1/me', [MobileApiController::class, 'me'], [$deviceAuth]);
$router->get('/api/v1/workspace', [MobileApiController::class, 'workspace'], [$deviceAuth, $yearContext]);
$router->get('/api/v1/missions', [MobileApiController::class, 'missions'], [$deviceAuth, $yearContext]);
$router->get('/api/v1/homework/queue', [MobileApiController::class, 'homeworkQueue'], [$deviceAuth, $yearContext]);
$router->get('/api/v1/homework/{id}/review', [MobileApiController::class, 'homeworkSheet'], [$deviceAuth, $yearContext]);
$router->post('/api/v1/homework/{id}/review', [MobileApiController::class, 'homeworkReview'], [$deviceAuth, $yearContext]);
// The web-only office destinations, served to the same permission holders.
$router->get('/api/v1/admissions', [MobileApiController::class, 'admissionsQueue'], [$deviceAuth, $yearContext]);
$router->get('/api/v1/admissions/{id}', [MobileApiController::class, 'admissionSheet'], [$deviceAuth, $yearContext]);
$router->post('/api/v1/admissions/{id}/stage', [MobileApiController::class, 'admissionStage'], [$deviceAuth, $yearContext]);
$router->post('/api/v1/admissions/{id}/decision', [MobileApiController::class, 'admissionDecision'], [$deviceAuth, $yearContext]);
$router->get('/api/v1/recovery-queue', [MobileApiController::class, 'recoveryQueue'], [$deviceAuth]);
$router->post('/api/v1/recovery-queue/{id}/verify', [MobileApiController::class, 'recoveryVerify'], [$deviceAuth]);
$router->post('/api/v1/recovery-queue/{id}/approve', [MobileApiController::class, 'recoveryApprove'], [$deviceAuth]);
$router->post('/api/v1/recovery-queue/{id}/reject', [MobileApiController::class, 'recoveryReject'], [$deviceAuth]);
$router->get('/api/v1/finance', [MobileApiController::class, 'finance'], [$deviceAuth, $yearContext]);
$router->get('/api/v1/finance/invoices', [MobileApiController::class, 'financeInvoices'], [$deviceAuth, $yearContext]);
$router->get('/api/v1/finance/invoices/{id}', [MobileApiController::class, 'financeInvoice'], [$deviceAuth, $yearContext]);
$router->post('/api/v1/finance/invoices/{id}/payments', [MobileApiController::class, 'financePayment'], [$deviceAuth, $yearContext]);
$router->get('/api/v1/notifications', [MobileApiController::class, 'notifications'], [$deviceAuth]);
$router->post('/api/v1/notifications/read', [MobileApiController::class, 'readNotifications'], [$deviceAuth]);
$router->get('/api/v1/security', [MobileApiController::class, 'security'], [$deviceAuth]);
$router->post('/api/v1/security/recovery-codes', [MobileApiController::class, 'recoveryCodes'], [$deviceAuth]);
$router->post('/api/v1/security/password', [MobileApiController::class, 'changePassword'], [$deviceAuth]);
$router->get('/api/v1/devices', [MobileApiController::class, 'devices'], [$deviceAuth]);
$router->post('/api/v1/devices/revoke', [MobileApiController::class, 'revokeDevice'], [$deviceAuth]);
$router->post('/sync/devices', [SyncApiController::class, 'devices'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);
$router->get('/sync/pull', [SyncApiController::class, 'pull'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);
$router->post('/sync/push', [SyncApiController::class, 'push'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);
$router->get('/sync/status', [SyncApiController::class, 'status'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);
$router->post('/sync/resolve', [SyncApiController::class, 'resolve'], [$session, $csrf, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/sync/workspace', [SyncApiController::class, 'workspace'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);

// Forced/voluntary password change for a signed-in account.
$router->get('/password/change', [PasswordController::class, 'show'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);
$router->post('/password/change', [PasswordController::class, 'update'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);

// Security & Recovery center for the signed-in member.
$router->get('/security', [SecurityController::class, 'index'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);
$router->post('/security/recovery-codes', [SecurityController::class, 'generateCodes'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);

// --------------------------------------------------- Own two-factor setup
$router->get('/mfa', [MfaController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->post('/mfa/setup', [MfaController::class, 'start'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->post('/mfa/enable', [MfaController::class, 'enable'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->post('/mfa/disable', [MfaController::class, 'disable'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);

// ---------------------------------------------------------------- Dashboard
$router->get('/dashboard', [DashboardController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);

// -------------------------------------------------------- Platform console
// Platform operators register and operate schools. These routes carry the
// platform permission, NOT a school permission, and the console never opens a
// school's student, result or finance record.
$router->get('/platform', [PlatformController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('platform.schools.view')]);
$router->get('/platform/schools/create', [PlatformController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('platform.manage')]);
$router->post('/platform/schools', [PlatformController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('platform.manage')]);
$router->get('/platform/schools/{id}', [PlatformController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('platform.schools.view')]);
$router->post('/platform/schools/{id}/status', [PlatformController::class, 'setStatus'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('platform.manage')]);
$router->post('/platform/schools/{id}', [PlatformController::class, 'update'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('platform.manage')]);
$router->post('/platform/schools/{id}/modules/{key}', [PlatformController::class, 'toggleModule'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('platform.manage')]);

// --------------------------------------------------------- Executive Office
// Every route is permission-gated. Record-level scoping (a staff member sees
// only their own assignments/requests) is enforced again in the services.
$router->get('/executive', [ExecutiveController::class, 'overview'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->get('/executive/approvals', [ExecutiveApprovalController::class, 'index'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->get('/executive/follow-up', [ExecutiveController::class, 'followUp'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->post('/executive/follow-up/reminders', [ExecutiveController::class, 'runReminders'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.manage')]);
$router->get('/executive/calendar', [ExecutiveController::class, 'calendar'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->get('/executive/reports', [ExecutiveController::class, 'reports'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.reports.view')]);
$router->get('/executive/reports/export', [ExecutiveController::class, 'reportsCsv'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.reports.view')]);
$router->get('/executive/audit', [ExecutiveController::class, 'audit'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.manage')]);
$router->get('/executive/configuration', [ExecutiveController::class, 'configuration'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.configure')]);
$router->post('/executive/configuration/positions', [ExecutiveController::class, 'storePosition'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.configure')]);
$router->post('/executive/configuration/departments', [ExecutiveController::class, 'storeDepartment'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.configure')]);
$router->post('/executive/configuration/memberships', [ExecutiveController::class, 'storeMembership'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.configure')]);
$router->get('/executive/configuration/memberships/{id}/edit', [ExecutiveController::class, 'editMembership'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.configure')]);
$router->post('/executive/configuration/memberships/{id}/end', [ExecutiveController::class, 'endMembership'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.configure')]);

$router->get('/executive/setup', [ExecutiveSetupController::class, 'index'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.configure')]);
$router->post('/executive/setup/settings', [ExecutiveSetupController::class, 'saveSettings'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.configure')]);
$router->post('/executive/setup/complete', [ExecutiveSetupController::class, 'complete'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.configure')]);

$router->get('/executive/documents', [ExecutiveDocumentController::class, 'index'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.documents.view')]);
$router->post('/executive/documents', [ExecutiveDocumentController::class, 'store'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.documents.manage')]);
$router->get('/executive/documents/{id}', [ExecutiveDocumentController::class, 'show'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.documents.view')]);
$router->post('/executive/documents/{id}', [ExecutiveDocumentController::class, 'update'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.documents.manage')]);
$router->post('/executive/documents/{id}/version', [ExecutiveDocumentController::class, 'version'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.documents.manage')]);
$router->post('/executive/documents/{id}/archive', [ExecutiveDocumentController::class, 'archive'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.documents.manage')]);
$router->post('/executive/documents/{id}/restore', [ExecutiveDocumentController::class, 'restore'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.documents.manage')]);
$router->post('/executive/documents/{id}/link', [ExecutiveDocumentController::class, 'link'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.documents.manage')]);
$router->post('/executive/documents/{id}/unlink', [ExecutiveDocumentController::class, 'unlink'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.documents.manage')]);
$router->get('/executive/documents/{id}/download', [ExecutiveDocumentController::class, 'download'], [$session, ExecutiveAuthorityMiddleware::requires('executive.documents.view')]);

$router->get('/executive/delegations', [ExecutiveDelegationController::class, 'index'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.delegations.view')]);
$router->post('/executive/delegations', [ExecutiveDelegationController::class, 'store'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.delegations.manage')]);
$router->post('/executive/delegations/{id}/revoke', [ExecutiveDelegationController::class, 'revoke'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.delegations.manage')]);

$router->get('/executive/tasks', [ExecutiveTaskController::class, 'index'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->get('/executive/tasks/create', [ExecutiveTaskController::class, 'create'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.tasks.manage')]);
$router->post('/executive/tasks', [ExecutiveTaskController::class, 'store'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.tasks.manage')]);
$router->get('/executive/tasks/{id}', [ExecutiveTaskController::class, 'show'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->post('/executive/tasks/{id}', [ExecutiveTaskController::class, 'update'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.tasks.manage')]);
$router->post('/executive/tasks/{id}/assign', [ExecutiveTaskController::class, 'assign'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.tasks.manage')]);
$router->post('/executive/tasks/{id}/status', [ExecutiveTaskController::class, 'status'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->post('/executive/tasks/{id}/progress', [ExecutiveTaskController::class, 'progress'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->post('/executive/tasks/{id}/comment', [ExecutiveTaskController::class, 'comment'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->post('/executive/tasks/{id}/verify', [ExecutiveTaskController::class, 'verify'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.tasks.review')]);
// Evidence attaches from the task itself rather than a separate document detour.
$router->post('/executive/tasks/{id}/attach', [ExecutiveTaskController::class, 'attach'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.documents.manage')]);

$router->get('/executive/decisions', [ExecutiveDecisionController::class, 'index'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.decisions.view')]);
$router->get('/executive/decisions/create', [ExecutiveDecisionController::class, 'create'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.manage')]);
$router->post('/executive/decisions', [ExecutiveDecisionController::class, 'store'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.manage')]);
$router->get('/executive/decisions/{id}', [ExecutiveDecisionController::class, 'show'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.decisions.view')]);
$router->post('/executive/decisions/{id}/act/{action}', [ExecutiveDecisionController::class, 'act'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.decisions.approve')]);
$router->post('/executive/decisions/{id}/task', [ExecutiveDecisionController::class, 'createTask'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.tasks.manage')]);

$router->get('/executive/meetings', [ExecutiveMeetingController::class, 'index'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.meetings.view')]);
$router->get('/executive/meetings/create', [ExecutiveMeetingController::class, 'create'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.meetings.manage')]);
$router->post('/executive/meetings', [ExecutiveMeetingController::class, 'store'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.meetings.manage')]);
$router->get('/executive/meetings/{id}', [ExecutiveMeetingController::class, 'show'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.meetings.view')]);
$router->post('/executive/meetings/{id}/attendance', [ExecutiveMeetingController::class, 'attendance'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.meetings.manage')]);
$router->post('/executive/meetings/{id}/held', [ExecutiveMeetingController::class, 'held'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.meetings.manage')]);
$router->post('/executive/meetings/{id}/minutes', [ExecutiveMeetingController::class, 'minutes'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.meetings.manage')]);
$router->post('/executive/meetings/{id}/minutes/approve', [ExecutiveMeetingController::class, 'approveMinutes'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.meetings.manage')]);
$router->post('/executive/meetings/{id}/decision', [ExecutiveMeetingController::class, 'decision'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.meetings.manage')]);
$router->post('/executive/meetings/{id}/action', [ExecutiveMeetingController::class, 'action'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.tasks.manage')]);

$router->get('/executive/requests', [ExecutiveRequestController::class, 'index'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->get('/executive/requests/create', [ExecutiveRequestController::class, 'create'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->post('/executive/requests', [ExecutiveRequestController::class, 'store'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->get('/executive/requests/{id}', [ExecutiveRequestController::class, 'show'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.view')]);
$router->post('/executive/requests/{id}/assign', [ExecutiveRequestController::class, 'assign'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.requests.process')]);
$router->post('/executive/requests/{id}/decide', [ExecutiveRequestController::class, 'decide'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.requests.process')]);
$router->post('/executive/requests/{id}/advance', [ExecutiveRequestController::class, 'advance'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.requests.process')]);

$router->get('/executive/correspondence', [ExecutiveCorrespondenceController::class, 'index'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.correspondence.view')]);
$router->post('/executive/correspondence', [ExecutiveCorrespondenceController::class, 'store'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.correspondence.manage')]);
$router->get('/executive/correspondence/{id}', [ExecutiveCorrespondenceController::class, 'show'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.correspondence.view')]);
$router->post('/executive/correspondence/{id}/status', [ExecutiveCorrespondenceController::class, 'status'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.correspondence.manage')]);
$router->post('/executive/correspondence/{id}/dispatch', [ExecutiveCorrespondenceController::class, 'dispatch'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.correspondence.manage')]);
$router->post('/executive/correspondence/{id}/acknowledge', [ExecutiveCorrespondenceController::class, 'acknowledge'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.correspondence.manage')]);
// The letter's own scan lives with the letter.
$router->post('/executive/correspondence/{id}/attach', [ExecutiveCorrespondenceController::class, 'attach'], [$session, $csrf, $yearContext, ExecutiveAuthorityMiddleware::requires('executive.documents.manage')]);

// ---------------------------------------------------------------- Phase 6
// Every module below follows §Q's plain-CRUD route convention (GET
// /{module}, GET /{module}/create + POST /{module}, GET /{module}/{id}/edit
// + POST /{module}/{id}, POST /{module}/{id}/archive + /restore); the
// workflow-specific routes (promotion, activate/close/reopen,
// reassign-class) are the ones §Q's route table names explicitly. Every
// route carries $yearContext -- Phase 6 is where AcademicYearContext
// actually starts mattering beyond the dashboard -- and the exact §J
// permission code for that action, never a bare requiresAuth().

// Academic Years -- academic_years.view / .manage / .close
$router->get('/academic-years', [AcademicYearController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('academic_years.view')]);
$router->get('/academic-years/create', [AcademicYearController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('academic_years.manage')]);
$router->post('/academic-years', [AcademicYearController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('academic_years.manage')]);
$router->post('/academic-years/{id}/activate', [AcademicYearController::class, 'activate'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('academic_years.manage')]);
$router->post('/academic-years/{id}/close', [AcademicYearController::class, 'close'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('academic_years.close')]);
$router->post('/academic-years/{id}/reopen', [AcademicYearController::class, 'reopen'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('academic_years.close')]);
$router->get('/academic-years/{id}/edit', [AcademicYearController::class, 'edit'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('academic_years.manage')]);
$router->post('/academic-years/{id}', [AcademicYearController::class, 'update'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('academic_years.manage')]);

// Grades -- grades.view / .manage (§Q screen inventory: "Grades list" only, inline add/edit)
$router->get('/grades', [GradeController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('grades.view')]);
$router->post('/grades', [GradeController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('grades.manage')]);
$router->post('/grades/{id}', [GradeController::class, 'update'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('grades.manage')]);
$router->post('/grades/{id}/archive', [GradeController::class, 'archive'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('grades.manage')]);
$router->post('/grades/{id}/restore', [GradeController::class, 'restore'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('grades.manage')]);

// Subjects -- subjects.view / .manage
$router->get('/subjects', [SubjectController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('subjects.view')]);
$router->get('/subjects/create', [SubjectController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('subjects.manage')]);
$router->post('/subjects', [SubjectController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('subjects.manage')]);
$router->get('/subjects/{id}/edit', [SubjectController::class, 'edit'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('subjects.manage')]);
$router->post('/subjects/{id}', [SubjectController::class, 'update'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('subjects.manage')]);
$router->post('/subjects/{id}/archive', [SubjectController::class, 'archive'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('subjects.manage')]);
$router->post('/subjects/{id}/restore', [SubjectController::class, 'restore'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('subjects.manage')]);

// Curriculum -- plans, units, lessons and dated coverage records.
// The literal /curriculum/create is registered before /curriculum/{id} so a
// plan id route can never swallow it.
$router->get('/curriculum', [CurriculumController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('curriculum.view')]);
$router->get('/curriculum/create', [CurriculumController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('curriculum.manage')]);
$router->post('/curriculum', [CurriculumController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('curriculum.manage')]);
$router->get('/curriculum/{id}', [CurriculumController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('curriculum.view')]);
$router->post('/curriculum/{id}', [CurriculumController::class, 'rename'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('curriculum.manage')]);
$router->post('/curriculum/{id}/units', [CurriculumController::class, 'storeUnit'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('curriculum.manage')]);
$router->post('/curriculum/{id}/lessons', [CurriculumController::class, 'storeLesson'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('curriculum.manage')]);
$router->post('/curriculum/{id}/records', [CurriculumController::class, 'recordTeaching'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('curriculum.manage')]);
$router->post('/curriculum/{id}/reviews', [CurriculumController::class, 'addReview'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('curriculum.manage')]);
$router->post('/curriculum/{id}/reviews/{reviewId}/complete', [CurriculumController::class, 'completeReview'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('curriculum.approve')]);
$router->post('/curriculum/{id}/approve', [CurriculumController::class, 'approve'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('curriculum.approve')]);
$router->post('/curriculum/{id}/archive', [CurriculumController::class, 'archive'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('curriculum.approve')]);

// Front office -- intake with an SLA clock, and the visitor log.
// /front-office/requests/create and /front-office/visitors are registered
// before the {id} routes so a literal segment can never be read as an id.
$router->get('/front-office', [FrontOfficeController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.view')]);
$router->get('/front-office/requests/create', [FrontOfficeController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.manage')]);
$router->post('/front-office/requests', [FrontOfficeController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.manage')]);
$router->get('/front-office/requests/{id}', [FrontOfficeController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.view')]);
$router->post('/front-office/requests/{id}/assign', [FrontOfficeController::class, 'assign'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.manage')]);
$router->post('/front-office/requests/{id}/start', [FrontOfficeController::class, 'start'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.manage')]);
$router->post('/front-office/requests/{id}/resolve', [FrontOfficeController::class, 'resolve'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.manage')]);
$router->post('/front-office/requests/{id}/close', [FrontOfficeController::class, 'close'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.manage')]);
$router->post('/front-office/requests/{id}/escalate', [FrontOfficeController::class, 'escalate'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.manage')]);
$router->get('/requests', [FrontOfficeController::class, 'desk'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.view')]);

// REQ-15.5: one approval inbox over every domain's decision queue. The route is
// open to any authenticated user; each source inside is filtered by the
// permission that actually decides it.
$router->get('/approvals', [ApprovalController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->post('/approvals/decide', [ApprovalController::class, 'decide'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->get('/front-office/visitors', [FrontOfficeController::class, 'visitors'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.view')]);
$router->post('/front-office/visitors', [FrontOfficeController::class, 'storeVisitor'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.manage')]);
$router->post('/front-office/visitors/{id}/checkout', [FrontOfficeController::class, 'checkoutVisitor'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('front_office.manage')]);

// Assets and maintenance -- what the school owns, and the repair lifecycle.
// /assets/create and /maintenance/create are registered before the {id}
// routes so a literal segment can never be read as an id.
$router->get('/assets', [AssetController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assets.view')]);
$router->get('/assets/create', [AssetController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assets.manage')]);
$router->post('/assets', [AssetController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assets.manage')]);
$router->get('/assets/{id}', [AssetController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assets.view')]);
$router->post('/assets/{id}', [AssetController::class, 'update'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assets.manage')]);
$router->post('/assets/{id}/retire', [AssetController::class, 'retire'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assets.manage')]);

$router->get('/maintenance', [MaintenanceController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('maintenance.view')]);
$router->get('/maintenance/create', [MaintenanceController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('maintenance.manage')]);
$router->post('/maintenance', [MaintenanceController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('maintenance.manage')]);
$router->get('/maintenance/{id}', [MaintenanceController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('maintenance.view')]);
$router->post('/maintenance/{id}/assign', [MaintenanceController::class, 'assign'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('maintenance.manage')]);
$router->post('/maintenance/{id}/start', [MaintenanceController::class, 'start'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('maintenance.manage')]);
$router->post('/maintenance/{id}/resolve', [MaintenanceController::class, 'resolve'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('maintenance.manage')]);
$router->post('/maintenance/{id}/verify', [MaintenanceController::class, 'verify'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('maintenance.manage')]);
$router->post('/maintenance/{id}/cancel', [MaintenanceController::class, 'cancel'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('maintenance.manage')]);

// Announcements -- controlled publication, bilingual templates and a stored
// acknowledgement per reader. Literal segments are registered before {id}.
$router->get('/announcements', [AnnouncementController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.view')]);
$router->get('/announcements/create', [AnnouncementController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.manage')]);
$router->post('/announcements', [AnnouncementController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.manage')]);
$router->get('/announcements/templates', [AnnouncementTemplateController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.templates')]);
$router->get('/announcements/templates/create', [AnnouncementTemplateController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.templates')]);
$router->post('/announcements/templates', [AnnouncementTemplateController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.templates')]);
$router->post('/announcements/templates/{id}/toggle', [AnnouncementTemplateController::class, 'toggle'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.templates')]);
$router->get('/announcements/{id}', [AnnouncementController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.view')]);
$router->get('/announcements/{id}/edit', [AnnouncementController::class, 'edit'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.manage')]);
$router->post('/announcements/{id}', [AnnouncementController::class, 'update'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.manage')]);
$router->post('/announcements/{id}/publish', [AnnouncementController::class, 'publish'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.manage')]);
$router->post('/announcements/{id}/withdraw', [AnnouncementController::class, 'withdraw'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.manage')]);
$router->post('/announcements/{id}/acknowledge', [AnnouncementController::class, 'acknowledge'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('announcements.view')]);

// Access reviews and offboarding -- the account lifecycle, with a decision
// trail and a revocation that actually happens.
$router->get('/access-reviews', [AccessReviewController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('access.review')]);
$router->get('/access-reviews/create', [AccessReviewController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('access.review')]);
$router->post('/access-reviews', [AccessReviewController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('access.review')]);
$router->get('/access-reviews/{id}', [AccessReviewController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('access.review')]);
$router->post('/access-reviews/{id}/decisions/{userId}', [AccessReviewController::class, 'decide'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('access.review')]);
$router->post('/access-reviews/{id}/complete', [AccessReviewController::class, 'complete'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('access.review')]);

$router->get('/offboarding', [OffboardingController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('offboarding.manage')]);
$router->get('/offboarding/create', [OffboardingController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('offboarding.manage')]);
$router->post('/offboarding', [OffboardingController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('offboarding.manage')]);
$router->get('/offboarding/{id}', [OffboardingController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('offboarding.manage')]);
$router->post('/offboarding/{id}/tasks', [OffboardingController::class, 'tick'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('offboarding.manage')]);
$router->post('/offboarding/{id}/complete', [OffboardingController::class, 'complete'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('offboarding.manage')]);
$router->post('/offboarding/{id}/cancel', [OffboardingController::class, 'cancel'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('offboarding.manage')]);

// School improvement: the institution-level PDCA loop (goal -> action ->
// evidence -> review). Literal paths before {id}.
$router->get('/improvement', [ImprovementController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.view')]);
$router->get('/improvement/create', [ImprovementController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.manage')]);
$router->post('/improvement', [ImprovementController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.manage')]);
$router->get('/improvement/{id}', [ImprovementController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.view')]);
$router->post('/improvement/{id}/goals', [ImprovementController::class, 'addGoal'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.manage')]);
$router->post('/improvement/{id}/goals/{goalId}/actions', [ImprovementController::class, 'addAction'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.manage')]);
$router->post('/improvement/{id}/goals/{goalId}/review', [ImprovementController::class, 'reviewGoal'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.review')]);
$router->post('/improvement/{id}/actions/{actionId}/start', [ImprovementController::class, 'startAction'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.manage')]);
$router->post('/improvement/{id}/actions/{actionId}/done', [ImprovementController::class, 'completeAction'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.manage')]);
$router->post('/improvement/{id}/actions/{actionId}/cancel', [ImprovementController::class, 'cancelAction'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.manage')]);
$router->post('/improvement/{id}/actions/{actionId}/evidence', [ImprovementController::class, 'addEvidence'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.manage')]);
$router->post('/improvement/{id}/activate', [ImprovementController::class, 'activate'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.manage')]);
$router->post('/improvement/{id}/complete', [ImprovementController::class, 'complete'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.review')]);
$router->post('/improvement/{id}/cancel', [ImprovementController::class, 'cancel'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('improvement.manage')]);

// Teacher collaboration: shared department planning. Literal paths first.
$router->get('/collaboration', [CollaborationController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('collaboration.view')]);
$router->get('/collaboration/create', [CollaborationController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('collaboration.manage')]);
$router->post('/collaboration', [CollaborationController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('collaboration.manage')]);
$router->get('/collaboration/{id}', [CollaborationController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('collaboration.view')]);
$router->post('/collaboration/{id}/notes', [CollaborationController::class, 'addNote'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('collaboration.post')]);
$router->post('/collaboration/{id}/notes/{noteId}/replies', [CollaborationController::class, 'addReply'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('collaboration.post')]);
$router->post('/collaboration/{id}/notes/{noteId}/pin', [CollaborationController::class, 'pin'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('collaboration.manage')]);
$router->post('/collaboration/{id}/notes/{noteId}/unpin', [CollaborationController::class, 'unpin'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('collaboration.manage')]);
$router->post('/collaboration/{id}/activate', [CollaborationController::class, 'activate'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('collaboration.manage')]);
$router->post('/collaboration/{id}/deactivate', [CollaborationController::class, 'deactivate'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('collaboration.manage')]);

// Emergency plans and drills. Literal paths before {id}.
$router->get('/emergency', [EmergencyController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('emergency.view')]);
$router->get('/emergency/create', [EmergencyController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('emergency.manage')]);
$router->post('/emergency', [EmergencyController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('emergency.manage')]);
$router->get('/emergency/{id}', [EmergencyController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('emergency.view')]);
$router->post('/emergency/{id}/approve', [EmergencyController::class, 'approve'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('emergency.approve')]);
$router->post('/emergency/{id}/retire', [EmergencyController::class, 'retire'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('emergency.approve')]);
$router->post('/emergency/{id}/drills', [EmergencyController::class, 'addDrill'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('emergency.manage')]);

// Safety inspections: checklist -> finding -> correction -> verification. Literal paths first.
$router->get('/safety', [SafetyController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('safety.view')]);
$router->get('/safety/create', [SafetyController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('safety.manage')]);
$router->post('/safety', [SafetyController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('safety.manage')]);
$router->get('/safety/{id}', [SafetyController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('safety.view')]);
$router->post('/safety/{id}/checks', [SafetyController::class, 'addCheck'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('safety.manage')]);
$router->post('/safety/{id}/findings', [SafetyController::class, 'addFinding'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('safety.manage')]);
$router->post('/safety/{id}/findings/{findingId}/correct', [SafetyController::class, 'correctFinding'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('safety.manage')]);
$router->post('/safety/{id}/findings/{findingId}/verify', [SafetyController::class, 'verifyFinding'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('safety.verify')]);
$router->post('/safety/{id}/close', [SafetyController::class, 'close'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('safety.verify')]);
$router->get('/trips', [TripController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('trips.view')]);
$router->get('/trips/create', [TripController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('trips.manage')]);
$router->post('/trips', [TripController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('trips.manage')]);
$router->get('/trips/{id}', [TripController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('trips.view')]);
$router->post('/trips/{id}/participants', [TripController::class, 'addParticipant'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('trips.manage')]);
$router->post('/trips/{id}/participants/{participantId}/decide', [TripController::class, 'decide'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('trips.manage')]);
$router->post('/trips/{id}/participants/{participantId}/withdraw', [TripController::class, 'withdraw'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('trips.manage')]);
$router->post('/trips/{id}/approve', [TripController::class, 'approve'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('trips.approve')]);
$router->post('/trips/{id}/complete', [TripController::class, 'complete'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('trips.approve')]);
$router->post('/trips/{id}/cancel', [TripController::class, 'cancel'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('trips.approve')]);

// Student reflections: the learner writes in their own voice; staff see only what is shared.
$router->get('/reflections', [ReflectionController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('reflections.write')]);
$router->post('/reflections', [ReflectionController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('reflections.write')]);
$router->get('/reflections/shared', [ReflectionController::class, 'shared'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('reflections.view')]);

// Gate -- who may collect a learner, confidential restrictions, departures.
$router->get('/gate', [GateController::class, 'board'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('gate.view')]);
$router->get('/gate/students/{id}', [GateController::class, 'student'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('gate.view')]);
$router->post('/gate/students/{id}/authorizations', [GateController::class, 'storeAuthorization'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('pickup.manage')]);
$router->post('/gate/students/{id}/authorizations/{authorizationId}/revoke', [GateController::class, 'revokeAuthorization'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('pickup.manage')]);
$router->post('/gate/students/{id}/restriction', [GateController::class, 'setRestriction'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('pickup.manage')]);
$router->post('/gate/students/{id}/release', [GateController::class, 'release'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('gate.manage')]);

// Classes -- classes.view / .manage
$router->get('/classes', [ClassController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('classes.view')]);
// Assessment distribution (read-only official source) and recorded weekly assessments.
$router->get('/assessments', [AssessmentController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('exams.view')]);
// Literal segments are registered before /assessments/weekly/{id}, which would
// otherwise treat "create" as an assessment id.
$router->get('/assessments/weekly', [AssessmentController::class, 'weekly'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('exams.view')]);
$router->get('/assessments/weekly/create', [AssessmentController::class, 'createWeekly'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/assessments/weekly', [AssessmentController::class, 'storeWeekly'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->get('/assessments/weekly/{id}', [AssessmentController::class, 'sheet'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('exams.view')]);
$router->get('/assessments/weekly/{id}/edit', [AssessmentController::class, 'editWeekly'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/assessments/weekly/{id}', [AssessmentController::class, 'updateWeekly'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/assessments/weekly/{id}/scores', [AssessmentController::class, 'saveWeeklyScores'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/assessments/weekly/{id}/cancel', [AssessmentController::class, 'cancelWeekly'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('exams.manage')]);

// Baccalaureate readiness: read-only evidence view over the same assessment,
// homework and project records the rest of the module writes. It never invents
// a score and never certifies eligibility without recorded evidence.
$router->get('/baccalaureate', [BaccalaureateController::class, 'index'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.view')]);
$router->get('/baccalaureate/{id}', [BaccalaureateController::class, 'show'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.view')]);

// Homework: draft -> published -> closed, then class review. Literal segments
// are registered before /homework/{id}.
$router->get('/homework', [HomeworkController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('homework.view')]);
$router->get('/homework/create', [HomeworkController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('homework.manage')]);
$router->post('/homework', [HomeworkController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('homework.manage')]);
$router->get('/homework/{id}', [HomeworkController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('homework.view')]);
$router->post('/homework/{id}/publish', [HomeworkController::class, 'publish'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('homework.manage')]);
$router->post('/homework/{id}/close', [HomeworkController::class, 'close'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('homework.manage')]);
$router->post('/homework/{id}/review', [HomeworkController::class, 'review'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('homework.manage')]);
// Evidence files: uploaded through UploadService, streamed back by id only.
$router->post('/homework/{id}/attachments', [HomeworkController::class, 'upload'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('homework.manage')]);
$router->get('/homework/{id}/attachments/{attachmentId}', [HomeworkController::class, 'download'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('homework.view')]);
$router->post('/homework/{id}/attachments/{attachmentId}/delete', [HomeworkController::class, 'removeAttachment'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('homework.manage')]);
$router->get('/classes/{id}', [ClassController::class, 'overview'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('classes.view')]);
$router->post('/classes', [ClassController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('classes.manage')]);
$router->post('/classes/{id}', [ClassController::class, 'update'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('classes.manage')]);
$router->post('/classes/{id}/archive', [ClassController::class, 'archive'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('classes.manage')]);
$router->post('/classes/{id}/restore', [ClassController::class, 'restore'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('classes.manage')]);

// Teachers -- teachers.view / .create / .edit / .archive (no separate .restore code -- archive covers both directions)
$router->get('/teachers', [TeacherController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teachers.view')]);
$router->get('/teachers/archived', [TeacherController::class, 'archived'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teachers.view')]);
$router->get('/teachers/create', [TeacherController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teachers.create')]);
$router->post('/teachers', [TeacherController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teachers.create')]);
$router->get('/teachers/{id}', [TeacherController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teachers.view')]);
$router->get('/teachers/{id}/edit', [TeacherController::class, 'edit'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teachers.edit')]);
$router->post('/teachers/{id}', [TeacherController::class, 'update'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teachers.edit')]);
$router->post('/teachers/{id}/archive', [TeacherController::class, 'archive'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teachers.archive')]);
$router->post('/teachers/{id}/restore', [TeacherController::class, 'restore'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teachers.archive')]);
$router->get('/teachers/{id}/photo', [TeacherController::class, 'photo'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teachers.view')]);

// Students -- students.view / .create / .edit / .archive / .restore / .promote
$router->get('/students', [StudentController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.view')]);
$router->get('/students/archived', [StudentController::class, 'archived'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.view')]);
// REQ-6.2: the exit register and the alumni list close the learner lifecycle.
$router->get('/students/exits', [StudentExitController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.view')]);
$router->get('/students/alumni', [StudentExitController::class, 'alumni'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.view')]);
$router->post('/students/exit/reverse', [StudentExitController::class, 'reverse'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.archive')]);
$router->get('/students/create', [StudentController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.create')]);
$router->post('/students', [StudentController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.create')]);
$router->get('/students/export/enrichment', [StudentController::class, 'exportEnrichment'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
// /students/promotion must be registered before /students/{id} -- both are
// literal-vs-\d+ so they can't actually collide, but this keeps the two
// "families" of student routes visually grouped in registration order.
$router->get('/students/promotion', [PromotionController::class, 'preview'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.promote')]);
$router->post('/students/promotion', [PromotionController::class, 'confirm'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.promote')]);
// Roster CSV import -- must be registered before /students/{id}, which would
// otherwise treat "import" as a student id.
$router->get('/students/import/roster', [RosterImportController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.create')]);
$router->get('/students/import/roster/template', [RosterImportController::class, 'template'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.view')]);
$router->post('/students/import/roster/preview', [RosterImportController::class, 'preview'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.create')]);
$router->post('/students/import/roster/commit', [RosterImportController::class, 'commit'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.create')]);
// Roster verification -- class-by-class check against the printed page. Must
// be registered before /students/{id} for the same reason as the import
// routes above. Reading the page is students.view; correcting and signing off
// change student records, so they require students.edit.
$router->get('/students/verification', [RosterVerificationController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.view')]);
$router->get('/students/verification/{id}', [RosterVerificationController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.view')]);
$router->get('/students/verification/{id}/page', [RosterVerificationController::class, 'page'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.view')]);
$router->post('/students/verification/{id}', [RosterVerificationController::class, 'save'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
$router->post('/students/verification/{id}/confirm', [RosterVerificationController::class, 'confirm'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
$router->post('/students/verification/{id}/reopen', [RosterVerificationController::class, 'reopen'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
// Baccalaureate track change (Decision 150/2026, Articles 6 and 9). Literal
// segment before /students/{id} so it is unambiguous.
$router->get('/students/{id}/track-change', [TrackChangeController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.view')]);
$router->post('/students/{id}/track-change', [TrackChangeController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
$router->post('/students/{id}/inclusion', [TrackChangeController::class, 'setInclusion'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
// Article 10 exception cases: reading is students.view, recording and
// deciding are students.edit, and every decision is audited.
$router->get('/students/{id}/exceptions', [BaccalaureateExceptionController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.view')]);
$router->post('/students/{id}/exceptions', [BaccalaureateExceptionController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
$router->post('/students/{id}/exceptions/{caseId}/approve', [BaccalaureateExceptionController::class, 'approve'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
$router->post('/students/{id}/exceptions/{caseId}/reject', [BaccalaureateExceptionController::class, 'reject'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
$router->post('/students/{id}/exceptions/{caseId}/second-opportunity', [BaccalaureateExceptionController::class, 'useSecondOpportunity'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
$router->get('/students/{id}', [StudentController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.view')]);
$router->get('/students/{id}/edit', [StudentController::class, 'edit'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
$router->post('/students/{id}', [StudentController::class, 'update'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
$router->post('/students/{id}/archive', [StudentController::class, 'archive'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.archive')]);
$router->post('/students/{id}/exit', [StudentExitController::class, 'record'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.archive')]);
$router->post('/students/{id}/restore', [StudentController::class, 'restore'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.restore')]);
$router->post('/students/{id}/reassign-class', [StudentController::class, 'reassignClass'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.edit')]);
$router->post('/students/{id}/undo-promotion', [PromotionController::class, 'undo'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.promote')]);
$router->get('/students/{id}/photo', [StudentController::class, 'photo'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('students.view')]);

// Assignments -- assignments.view / .manage
$router->get('/assignments', [AssignmentController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assignments.view')]);
$router->get('/assignments/workload', [AssignmentController::class, 'workloadSummary'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assignments.view')]);
$router->get('/assignments/create', [AssignmentController::class, 'create'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assignments.manage')]);
$router->get('/assignments/archived', [AssignmentController::class, 'archived'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assignments.view')]);
$router->post('/assignments', [AssignmentController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assignments.manage')]);
$router->post('/assignments/{id}', [AssignmentController::class, 'update'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assignments.manage')]);
$router->post('/assignments/{id}/archive', [AssignmentController::class, 'archive'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assignments.manage')]);
$router->post('/assignments/{id}/restore', [AssignmentController::class, 'restore'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('assignments.manage')]);

// Backups -- backups.run / .restore
$router->get('/backups', [BackupController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('backups.run')]);
$router->post('/backups', [BackupController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('backups.run')]);
$router->get('/backups/{id}/download', [BackupController::class, 'download'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('backups.run')]);
$router->post('/backups/restore', [BackupController::class, 'restore'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('backups.restore')]);
$router->post('/backups/validate', [BackupController::class, 'validateUpload'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('backups.restore')]);
// No session/CSRF/RoleGuard: a machine caller (external scheduler), not a
// browser -- BackupController::scheduled() does its own bearer-token check.
$router->post('/backups/scheduled', [BackupController::class, 'scheduled']);

// Scheduled automation endpoints (bearer token protected)
$router->post('/scheduled/birthdays', [ScheduledController::class, 'checkBirthdays']);
$router->post('/scheduled/executive-reminders', [ScheduledController::class, 'executiveReminders']);
$router->post('/scheduled/year-rollover', [ScheduledController::class, 'checkYearRollover']);
$router->post('/scheduled/cleanup', [ScheduledController::class, 'runCleanup']);
$router->post('/scheduled/test-notification', [ScheduledController::class, 'testNotification']);

// Reports (§K) -- reports.view / .export, granted to BOTH admin and staff
// per §J (unlike almost every other module's "manage" split). Read-only:
// no POST route exists here at all, so CSRF validation never actually
// triggers for these -- $csrf stays in the pipeline only so the shared
// layout's own logout form still has a fresh token to render.
$router->get('/reports', [ReportController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('reports.view')]);
$router->get('/data-quality', [DataQualityController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('reports.view')]);
$router->get('/metrics', [MetricController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('reports.view')]);
$router->get('/reports/{key}', [ReportController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('reports.view')]);
$router->get('/reports/{key}/export/{format}', [ReportController::class, 'export'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('reports.export')]);

// Documents -- the unified NIZAM Document Engine. Every document re-checks
// the permission its on-screen equivalent already requires (the controller
// resolves it per document type), so a generated file can never expose data
// the user could not already read on screen. Bulk routes are declared before
// the {key} route for clarity; their extra path segments make them
// distinct anyway.
$router->get('/documents/bulk/start', [DocumentController::class, 'bulkStart'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->get('/documents/bulk/{token}/step', [DocumentController::class, 'bulkStep'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->get('/documents/bulk/{token}/download', [DocumentController::class, 'bulkDownload'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->get('/documents/bulk/{token}/cancel', [DocumentController::class, 'bulkCancel'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->get('/documents/{key}/capabilities', [DocumentController::class, 'capabilities'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->get('/documents/{key}', [DocumentController::class, 'show'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->get('/documents/{key}/export/{format}', [DocumentController::class, 'export'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);

// Users -- users.manage (Administrator only, §J: no separate view code)
$router->get('/users', [UserController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/users', [UserController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
// Batch onboarding from the roster the school already holds. The codes it
// returns are printed and handed over in person; no password is ever set here.
$router->get('/users/onboarding', [BulkOnboardingController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/users/onboarding', [BulkOnboardingController::class, 'run'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/users/{id}', [UserController::class, 'update'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/users/{id}/archive', [UserController::class, 'archive'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/users/{id}/restore', [UserController::class, 'restore'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/users/{id}/reset-password', [UserController::class, 'resetPassword'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/users/{id}/recovery-card', [UserController::class, 'issueRecoveryCard'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/users/{id}/recovery-card/revoke', [UserController::class, 'revokeRecoveryCard'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);

// Recovery officer queue -- the same restricted account-management authority
// as /users. Verification and approval are deliberately two different people.
$router->get('/recovery-queue', [RecoveryRequestController::class, 'queue'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/recovery-queue/{id}/verify', [RecoveryRequestController::class, 'verify'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/recovery-queue/{id}/approve', [RecoveryRequestController::class, 'approve'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/recovery-queue/{id}/reject', [RecoveryRequestController::class, 'reject'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);

// Settings -- settings.manage, grouped screens per §O-21
$router->get('/settings/profile', [SettingsController::class, 'profile'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/profile', [SettingsController::class, 'saveProfile'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/settings/modules', [ModuleController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/modules/{key}/toggle', [ModuleController::class, 'toggle'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/settings/roles', [RoleController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/roles', [RoleController::class, 'store'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);

// REQ-3.2: explicit, auditable identity links between an account and a person.
$router->get('/settings/identity', [IdentityController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/settings/identity/link', [IdentityController::class, 'link'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/settings/identity/unlink', [IdentityController::class, 'unlink'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('users.manage')]);
$router->post('/settings/roles/{id}', [RoleController::class, 'update'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/settings/localization', [SettingsController::class, 'localization'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/localization', [SettingsController::class, 'saveLocalization'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/settings/academic', [SettingsController::class, 'academic'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/academic', [SettingsController::class, 'saveAcademic'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/settings/signatures', [SettingsController::class, 'signatures'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/signatures/{id}', [SettingsController::class, 'saveSignature'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/settings/privacy', [SettingsController::class, 'privacy'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/settings/security', [SettingsController::class, 'security'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/security', [SettingsController::class, 'saveSecurity'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
// Upgrade safety: preview every pending migration, then apply only after a
// stored backup (REQ-24.3 / REQ-R.4).
$router->get('/settings/upgrade', [UpgradeController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/upgrade/apply', [UpgradeController::class, 'apply'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
// Account-recovery controls that must not share the main form: issuing a
// console code is a write with its own audit entry, and the kit is a download.
$router->post('/settings/security/console-token', [SettingsController::class, 'issueConsoleToken'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/security/console-token/revoke', [SettingsController::class, 'revokeConsoleToken'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/settings/security/console-kit', [SettingsController::class, 'downloadConsoleKit'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/settings/offline', [SettingsController::class, 'offlineQueue'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/settings/backup', [SettingsController::class, 'backup'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/backup', [SettingsController::class, 'saveBackup'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);

// Academic configuration -- stages, terms and grading scales. These three
// screens are what make the academic model configurable per school rather
// than fixed to the original institution's structure.
$router->get('/settings/structure', [AcademicConfigController::class, 'stages'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/structure/stages', [AcademicConfigController::class, 'saveStage'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/structure/grade-stages', [AcademicConfigController::class, 'assignGradeStages'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/structure/stages/{id}', [AcademicConfigController::class, 'updateStage'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/structure/stages/{id}/delete', [AcademicConfigController::class, 'deleteStage'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/settings/terms', [AcademicConfigController::class, 'terms'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/terms', [AcademicConfigController::class, 'saveTerm'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/terms/{id}', [AcademicConfigController::class, 'updateTerm'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/terms/{id}/delete', [AcademicConfigController::class, 'deleteTerm'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/terms/{id}/activate', [AcademicConfigController::class, 'activateTerm'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->get('/settings/grading', [AcademicConfigController::class, 'grading'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/grading', [AcademicConfigController::class, 'saveScale'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/grading/{id}', [AcademicConfigController::class, 'updateScale'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/grading/{id}/default', [AcademicConfigController::class, 'makeDefault'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
$router->post('/settings/grading/{id}/delete', [AcademicConfigController::class, 'deleteScale'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('settings.manage')]);
// Current CSRF token for the offline replay queue. Authenticated: the token
// belongs to the session, and a queued write always belongs to a signed-in
// user. Never cached.
$router->get('/csrf-token', [CsrfController::class, 'token'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);

// Shown in the app shell for every authenticated role regardless of settings.manage, AND on the pre-login screen itself (a school crest isn't confidential) -- no RoleGuardMiddleware, matching decision #6/§J "shown on the dashboard."
$router->get('/logo', [SettingsController::class, 'logo'], [$session, $csrf, $yearContext]);

// Activity Log -- activity_log.view, held by both roles (§J), scope enforced in the controller
$router->get('/activity-log', [ActivityLogController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('activity_log.view')]);

// ---------------------------------------------------------------- Guardians & Family Directory
$router->get('/guardians',                          [GuardianController::class, 'index'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('people'), RoleGuardMiddleware::requiresPermission('guardians.view')]);
$router->get('/guardians/create',                   [GuardianController::class, 'create'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('people'), RoleGuardMiddleware::requiresPermission('guardians.manage')]);
$router->post('/guardians',                         [GuardianController::class, 'store'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('people'), RoleGuardMiddleware::requiresPermission('guardians.manage')]);
$router->get('/guardians/{id}',                     [GuardianController::class, 'show'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('people'), RoleGuardMiddleware::requiresPermission('guardians.view')]);
$router->get('/guardians/{id}/edit',                [GuardianController::class, 'edit'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('people'), RoleGuardMiddleware::requiresPermission('guardians.manage')]);
$router->post('/guardians/{id}',                    [GuardianController::class, 'update'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('people'), RoleGuardMiddleware::requiresPermission('guardians.manage')]);
$router->post('/students/{id}/guardians/link',       [GuardianController::class, 'linkStudent'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('people'), RoleGuardMiddleware::requiresPermission('guardians.manage')]);
$router->post('/students/{id}/guardians/{gid}/unlink', [GuardianController::class, 'unlinkStudent'],[$session, $csrf, $yearContext, ModuleGateMiddleware::for('people'), RoleGuardMiddleware::requiresPermission('guardians.manage')]);
$router->post('/students/{id}/guardians/{gid}/verify', [GuardianController::class, 'verifyRelationship'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('people'), RoleGuardMiddleware::requiresPermission('guardians.verify')]);
$router->post('/students/{id}/guardians/{gid}/revoke', [GuardianController::class, 'revokeRelationship'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('people'), RoleGuardMiddleware::requiresPermission('guardians.verify')]);

// ---------------------------------------------------------------- Admissions & Enrollment
$router->get('/admissions',                 [AdmissionsController::class, 'index'],            [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.view')]);
$router->get('/admissions/create',          [AdmissionsController::class, 'create'],           [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.manage')]);
$router->post('/admissions',                [AdmissionsController::class, 'store'],            [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.manage')]);
$router->get('/admissions/{id}',            [AdmissionsController::class, 'show'],             [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.view')]);
$router->post('/admissions/{id}/status',    [AdmissionsController::class, 'updateStatus'],     [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.manage')]);
$router->post('/admissions/{id}/assessment',[AdmissionsController::class, 'recordAssessment'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.manage')]);
$router->post('/admissions/{id}/decision',  [AdmissionsController::class, 'recordDecision'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.manage')]);
$router->post('/admissions/{id}/convert',   [AdmissionsController::class, 'convert'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.manage')]);

// Depth: the checklist, the stage trail and the decision that follows it.
// /admissions/waiting is registered before /admissions/{id} would ever match
// it -- the router tries routes in order, and "waiting" is not an id.
$router->get('/admissions/waiting',         [AdmissionDocumentController::class, 'waiting'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.view')]);
$router->post('/admissions/{id}/documents', [AdmissionDocumentController::class, 'receive'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.manage')]);
$router->post('/admissions/{id}/documents/clear', [AdmissionDocumentController::class, 'clear'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.manage')]);
$router->get('/admissions/{id}/documents/{documentId}', [AdmissionDocumentController::class, 'download'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.view')]);
$router->post('/admissions/{id}/stage',     [AdmissionDocumentController::class, 'stage'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.manage')]);
$router->post('/admissions/{id}/decide',    [AdmissionDocumentController::class, 'decide'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('admissions'), RoleGuardMiddleware::requiresPermission('admissions.manage')]);

// ---------------------------------------------------------------- Finance & Billing
$router->get('/finance',                        [FinanceController::class, 'index'],          [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.view')]);
$router->get('/finance/invoices',               [FinanceController::class, 'invoices'],       [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.view')]);
$router->get('/finance/invoices/create',        [FinanceController::class, 'createInvoice'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.manage')]);
$router->post('/finance/invoices',              [FinanceController::class, 'storeInvoice'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.manage')]);
$router->get('/finance/invoices/{id}',          [FinanceController::class, 'showInvoice'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.view')]);
$router->post('/finance/invoices/{id}/payments',[FinanceController::class, 'recordPayment'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.manage')]);
$router->get('/finance/structures',             [FinanceController::class, 'structures'],     [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.manage')]);
$router->post('/finance/structures',            [FinanceController::class, 'storeStructure'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.manage')]);
// Billing: a preview (GET) and the run itself (POST). Both read the same
// resolver, so what the screen promised is exactly what the run creates.
$router->get('/finance/billing',                [FinanceController::class, 'billing'],      [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.manage')]);
$router->post('/finance/billing',               [FinanceController::class, 'runBilling'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.manage')]);
$router->get('/finance/governance',             [FinanceController::class, 'governance'],     [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.manage')]);
$router->post('/finance/periods',               [FinanceController::class, 'storePeriod'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.manage')]);
$router->post('/finance/periods/{id}/close',    [FinanceController::class, 'closePeriod'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.approve')]);
$router->post('/finance/limits',                [FinanceController::class, 'storeLimit'],     [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.approve')]);
$router->post('/finance/invoices/{id}/waivers', [FinanceController::class, 'requestWaiver'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.manage')]);
$router->post('/finance/waivers/{id}/approve',  [FinanceController::class, 'approveWaiver'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.approve')]);
$router->post('/finance/waivers/{id}/reject',   [FinanceController::class, 'rejectWaiver'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('finance'), RoleGuardMiddleware::requiresPermission('finance.approve')]);

// ---------------------------------------------------------------- Records governance
$router->get('/records/retention',                   [RetentionController::class, 'index'],              [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('records.manage')]);
$router->post('/records/retention/policies',         [RetentionController::class, 'storePolicy'],        [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('records.manage')]);
$router->post('/records/retention/policies/{id}/retire', [RetentionController::class, 'retirePolicy'],   [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('records.manage')]);
$router->post('/records/retention/holds',            [RetentionController::class, 'storeHold'],          [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('records.manage')]);
$router->post('/records/retention/holds/{id}/release', [RetentionController::class, 'releaseHold'],      [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('records.manage')]);
$router->post('/records/retention/policies/{id}/dispositions', [RetentionController::class, 'prepareDisposition'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('records.manage')]);
$router->post('/records/dispositions/{id}/approve',  [RetentionController::class, 'approveDisposition'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('records.approve')]);
$router->post('/records/dispositions/{id}/reject',   [RetentionController::class, 'rejectDisposition'],  [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('records.approve')]);

// ---------------------------------------------------------------- Data governance
$router->get('/data-governance',                     [DataGovernanceController::class, 'index'],         [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('data.manage')]);
$router->post('/data-governance/domains',            [DataGovernanceController::class, 'storeDomain'],   [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('data.manage')]);
$router->post('/data-governance/domains/{id}/retire', [DataGovernanceController::class, 'retireDomain'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('data.manage')]);
$router->post('/data-governance/fields',             [DataGovernanceController::class, 'storeField'],    [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('data.manage')]);
$router->post('/data-governance/fields/{id}',        [DataGovernanceController::class, 'updateField'],   [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('data.manage')]);

// ---------------------------------------------------------------- Privacy register
$router->get('/privacy',                                [PrivacyController::class, 'index'],           [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('privacy.view')]);
$router->get('/privacy/consents/new',                   [PrivacyController::class, 'consentForm'],     [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('privacy.manage')]);
$router->post('/privacy/consents',                      [PrivacyController::class, 'storeConsent'],    [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('privacy.manage')]);
$router->post('/privacy/consents/{id}/withdraw',        [PrivacyController::class, 'withdrawConsent'],[$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('privacy.manage')]);
$router->get('/privacy/requests/new',                   [PrivacyController::class, 'requestForm'],     [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('privacy.manage')]);
$router->post('/privacy/requests',                      [PrivacyController::class, 'storeRequest'],    [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('privacy.manage')]);
$router->post('/privacy/requests/{id}/verify',          [PrivacyController::class, 'verifyRequest'],   [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('privacy.manage')]);
$router->post('/privacy/requests/{id}/decide',          [PrivacyController::class, 'decideRequest'],   [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('privacy.manage')]);
$router->post('/privacy/incidents',                     [PrivacyController::class, 'storeIncident'],   [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('privacy.manage')]);
$router->post('/privacy/incidents/{id}/contain',        [PrivacyController::class, 'containIncident'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('privacy.manage')]);
$router->post('/privacy/incidents/{id}/close',          [PrivacyController::class, 'closeIncident'],   [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('privacy.manage')]);
$router->post('/privacy/incidents/{id}/notify',         [PrivacyController::class, 'notifyIncident'],  [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('privacy.manage')]);

// ---------------------------------------------------------------- Institutional sources
$router->get('/sources',                                [SourceRegistryController::class, 'index'],  [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('sources.view')]);
$router->post('/sources',                               [SourceRegistryController::class, 'store'],  [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('sources.manage')]);
$router->post('/sources/{id}/review',                   [SourceRegistryController::class, 'review'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('sources.manage')]);
$router->post('/sources/{id}/retire',                   [SourceRegistryController::class, 'retire'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('sources.manage')]);

// ---------------------------------------------------------------- Help and feedback
$router->get('/help',                         [HelpController::class, 'index'],           [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->post('/help/feedback',               [HelpController::class, 'submit'],          [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->get('/help/feedback',                [HelpController::class, 'queue'],           [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('help.manage')]);
$router->post('/help/feedback/{id}/review',   [HelpController::class, 'review'],          [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('help.manage')]);
$router->post('/help/feedback/{id}/close',    [HelpController::class, 'close'],           [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('help.manage')]);

// ---------------------------------------------------------------- Facilities (buildings, floors, rooms)
$router->get('/facilities',                          [FacilityController::class, 'index'],          [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('facilities.view')]);
$router->post('/facilities/buildings',               [FacilityController::class, 'storeBuilding'],  [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('facilities.manage')]);
$router->post('/facilities/buildings/{id}',          [FacilityController::class, 'updateBuilding'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('facilities.manage')]);
$router->post('/facilities/buildings/{id}/toggle',   [FacilityController::class, 'toggleBuilding'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('facilities.manage')]);
$router->post('/facilities/floors',                  [FacilityController::class, 'storeFloor'],     [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('facilities.manage')]);
$router->post('/facilities/floors/{id}',             [FacilityController::class, 'updateFloor'],    [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('facilities.manage')]);
$router->post('/facilities/floors/{id}/toggle',      [FacilityController::class, 'toggleFloor'],    [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('facilities.manage')]);
$router->post('/facilities/rooms/{id}/location',     [FacilityController::class, 'assignRoom'],     [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('facilities.manage')]);

// ---------------------------------------------------------------- Human Resources
$router->get('/hr',                     [HrController::class, 'index'],           [$session, $csrf, $yearContext, ModuleGateMiddleware::for('hr'), RoleGuardMiddleware::requiresPermission('hr.view')]);
$router->get('/hr/leaves',              [HrController::class, 'leaves'],          [$session, $csrf, $yearContext, ModuleGateMiddleware::for('hr'), RoleGuardMiddleware::requiresPermission('hr.view')]);
$router->post('/hr/leaves',             [HrController::class, 'storeLeave'],      [$session, $csrf, $yearContext, ModuleGateMiddleware::for('hr'), RoleGuardMiddleware::requiresPermission('hr.manage')]);
$router->post('/hr/leaves/{id}/action', [HrController::class, 'actionLeave'],      [$session, $csrf, $yearContext, ModuleGateMiddleware::for('hr'), RoleGuardMiddleware::requiresPermission('hr.manage')]);
$router->post('/hr/entitlements',       [HrController::class, 'storeEntitlement'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('hr'), RoleGuardMiddleware::requiresPermission('hr.manage')]);
$router->post('/hr/departments',        [HrController::class, 'storeDepartment'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('hr'), RoleGuardMiddleware::requiresPermission('hr.manage')]);
// REQ-9.4 / REQ-K.1: employment contracts, never deleted.
$router->get('/hr/contracts',                   [HrController::class, 'contracts'],        [$session, $csrf, $yearContext, ModuleGateMiddleware::for('hr'), RoleGuardMiddleware::requiresPermission('hr.view')]);
$router->post('/hr/contracts',                  [HrController::class, 'storeContract'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('hr'), RoleGuardMiddleware::requiresPermission('hr.manage')]);
$router->post('/hr/contracts/{id}/activate',    [HrController::class, 'activateContract'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('hr'), RoleGuardMiddleware::requiresPermission('hr.manage')]);
$router->post('/hr/contracts/{id}/close',       [HrController::class, 'closeContract'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('hr'), RoleGuardMiddleware::requiresPermission('hr.manage')]);

// ---------------------------------------------------------------- Transport
$router->get('/transport',              [TransportController::class, 'index'],        [$session, $csrf, $yearContext, ModuleGateMiddleware::for('transport'), RoleGuardMiddleware::requiresPermission('transport.view')]);
$router->get('/transport/create',       [TransportController::class, 'create'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('transport'), RoleGuardMiddleware::requiresPermission('transport.manage')]);
$router->post('/transport',             [TransportController::class, 'store'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('transport'), RoleGuardMiddleware::requiresPermission('transport.manage')]);
$router->get('/transport/{id}',         [TransportController::class, 'show'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('transport'), RoleGuardMiddleware::requiresPermission('transport.view')]);
$router->post('/transport/{id}/assign',  [TransportController::class, 'assign'],[$session, $csrf, $yearContext, ModuleGateMiddleware::for('transport'), RoleGuardMiddleware::requiresPermission('transport.manage')]);
$router->post('/transport/{id}/stops',   [TransportController::class, 'storeStop'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('transport'), RoleGuardMiddleware::requiresPermission('transport.manage')]);
$router->post('/transport/{id}/stops/reorder', [TransportController::class, 'reorderStops'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('transport'), RoleGuardMiddleware::requiresPermission('transport.manage')]);
$router->post('/transport/stops/{stopId}/deactivate', [TransportController::class, 'deactivateStop'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('transport'), RoleGuardMiddleware::requiresPermission('transport.manage')]);
$router->post('/transport/stops/{stopId}/reactivate', [TransportController::class, 'reactivateStop'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('transport'), RoleGuardMiddleware::requiresPermission('transport.manage')]);

// ---------------------------------------------------------------- Committees
$router->get('/committees',                            [CommitteeController::class, 'index'],           [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.view')]);
$router->post('/committees',                           [CommitteeController::class, 'store'],           [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.manage')]);
$router->get('/committees/{id}',                       [CommitteeController::class, 'show'],            [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.view')]);
$router->post('/committees/{id}',                      [CommitteeController::class, 'update'],          [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.manage')]);
$router->post('/committees/{id}/toggle',               [CommitteeController::class, 'toggle'],          [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.manage')]);
$router->post('/committees/{id}/members',              [CommitteeController::class, 'addMember'],       [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.manage')]);
$router->post('/committees/{id}/members/{memberId}/end',[CommitteeController::class, 'endMember'],     [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.manage')]);
$router->post('/committees/{id}/chair',                [CommitteeController::class, 'setChair'],        [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.manage')]);
$router->post('/committees/{id}/meetings',             [CommitteeController::class, 'storeMeeting'],    [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.manage')]);
$router->post('/committees/{id}/meetings/{meetingId}/hold', [CommitteeController::class, 'holdMeeting'],  [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.manage')]);
$router->post('/committees/{id}/meetings/{meetingId}/cancel', [CommitteeController::class, 'cancelMeeting'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.manage')]);
$router->post('/committees/{id}/actions',              [CommitteeController::class, 'storeAction'],     [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.manage')]);
$router->post('/committees/{id}/actions/{actionId}/complete', [CommitteeController::class, 'completeAction'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.manage')]);
$router->post('/committees/{id}/actions/{actionId}/cancel', [CommitteeController::class, 'cancelAction'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('committees.manage')]);

// ---------------------------------------------------------------- Library
$router->get('/library',                    [LibraryController::class, 'index'],       [$session, $csrf, $yearContext, ModuleGateMiddleware::for('library'), RoleGuardMiddleware::requiresPermission('library.view')]);
$router->get('/library/create',             [LibraryController::class, 'create'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('library'), RoleGuardMiddleware::requiresPermission('library.manage')]);
$router->post('/library',                   [LibraryController::class, 'store'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('library'), RoleGuardMiddleware::requiresPermission('library.manage')]);
$router->get('/library/borrows',            [LibraryController::class, 'borrows'],     [$session, $csrf, $yearContext, ModuleGateMiddleware::for('library'), RoleGuardMiddleware::requiresPermission('library.view')]);
$router->post('/library/borrow',            [LibraryController::class, 'borrow'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('library'), RoleGuardMiddleware::requiresPermission('library.manage')]);
$router->post('/library/borrows/{id}/return',[LibraryController::class, 'returnBook'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('library'), RoleGuardMiddleware::requiresPermission('library.manage')]);
$router->get('/library/reservations',       [LibraryController::class, 'reservations'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('library'), RoleGuardMiddleware::requiresPermission('library.view')]);
$router->post('/library/reservations',      [LibraryController::class, 'reserve'],      [$session, $csrf, $yearContext, ModuleGateMiddleware::for('library'), RoleGuardMiddleware::requiresPermission('library.manage')]);
$router->post('/library/reservations/{id}/cancel', [LibraryController::class, 'cancelReservation'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('library'), RoleGuardMiddleware::requiresPermission('library.manage')]);
$router->post('/library/reservations/{id}/fulfil', [LibraryController::class, 'fulfilReservation'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('library'), RoleGuardMiddleware::requiresPermission('library.manage')]);

// ---------------------------------------------------------------- Portals & Role Workspaces
// One door to every workspace the account can open. Each card is filtered by
// the same permission its route enforces, so the hub cannot advertise a door
// the account would then be refused.
// The mission center: one authenticated destination that projects the open
// work each role already owns. Every mission links to the module's own action
// and disappears when that record is completed; the service gates each
// generator by the same permission its destination route enforces.
$router->get('/missions', [MissionController::class, 'index'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);

$router->get('/portal', [PortalController::class, 'hub'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->get('/portal/teacher', [PortalController::class, 'teacher'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('portal.teacher')]);
$router->get('/portal/teacher/student/{id}', [PortalController::class, 'teacherStudent'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teacher.insights.view')]);
$router->post('/portal/teacher/student/{id}/observations', [PortalController::class, 'storeObservation'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teacher.observations.manage')]);
$router->post('/portal/teacher/observations/{id}/follow-up', [PortalController::class, 'followUpObservation'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('teacher.observations.manage')]);
$router->get('/portal/family',  [PortalController::class, 'family'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('guardian_portal'), RoleGuardMiddleware::requiresPermission('portal.family')]);
$router->get('/portal/student', [PortalController::class, 'student'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('portal.student')]);
// A learner hands in their own homework. Ownership (class roster) and the
// no-overwrite-a-teacher's-decision rule are enforced in HomeworkService.
$router->post('/portal/homework/{id}/submit', [PortalController::class, 'submitHomework'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresPermission('portal.student')]);

// Student Affairs workspace: the office's school-wide view over attendance,
// discipline, support plans and homework completion. Same welfare gate as the
// records it summarises -- the workspace adds no new access of its own.
$router->get('/student-affairs', [StudentAffairsController::class, 'index'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('affairs.view')]);

// ---------------------------------------------------------------- Attendance
$router->get('/attendance',        [AttendanceController::class, 'index'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('attendance'), RoleGuardMiddleware::requiresPermission('attendance.view')]);
$router->post('/attendance',       [AttendanceController::class, 'store'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('attendance'), RoleGuardMiddleware::requiresPermission('attendance.manage')]);
$router->get('/attendance/report', [AttendanceController::class, 'report'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('attendance'), RoleGuardMiddleware::requiresPermission('attendance.view')]);

// Attendance requirement policy (REQ-5.4 / 28.C): configurable, effective-dated, separate from the 60% assessment condition.
$router->get('/attendance/policy',                              [AttendancePolicyController::class, 'index'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('attendance'), RoleGuardMiddleware::requiresPermission('attendance.view')]);
$router->post('/attendance/policy/rules',                       [AttendancePolicyController::class, 'storeRule'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('attendance'), RoleGuardMiddleware::requiresPermission('attendance.manage')]);
$router->post('/attendance/policy/rules/{id}/approve',          [AttendancePolicyController::class, 'approveRule'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('attendance'), RoleGuardMiddleware::requiresPermission('attendance.manage')]);
$router->post('/attendance/policy/rules/{id}/advisory',         [AttendancePolicyController::class, 'revertRule'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('attendance'), RoleGuardMiddleware::requiresPermission('attendance.manage')]);
$router->post('/attendance/policy/rules/{id}/toggle',           [AttendancePolicyController::class, 'toggleRule'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('attendance'), RoleGuardMiddleware::requiresPermission('attendance.manage')]);
$router->post('/attendance/policy/overrides',                   [AttendancePolicyController::class, 'storeOverride'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('attendance'), RoleGuardMiddleware::requiresPermission('attendance.manage')]);
$router->post('/attendance/policy/overrides/{id}/revoke',       [AttendancePolicyController::class, 'revokeOverride'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('attendance'), RoleGuardMiddleware::requiresPermission('attendance.manage')]);

// ---------------------------------------------------------------- Exams & Grading
$router->get('/exams',                              [ExamController::class, 'index'],      [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.view')]);
$router->post('/exams',                             [ExamController::class, 'store'],      [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/exams/{id}/update',                 [ExamController::class, 'update'],     [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/exams/{id}/delete',                 [ExamController::class, 'delete'],     [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->get('/exams/ranking',                      [ExamController::class, 'ranking'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.view')]);
$router->get('/exams/administration',                [ExamController::class, 'administration'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.view')]);
$router->post('/exams/{id}/publish',                 [ExamController::class, 'publish'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.publish')]);
$router->get('/exams/{id}/scores',                  [ExamController::class, 'scores'],     [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.view')]);
$router->post('/exams/{id}/scores',                 [ExamController::class, 'saveScores'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->get('/exams/{id}/attempts',                [ExamController::class, 'attempts'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.view')]);
$router->post('/exams/{id}/attempts',               [ExamController::class, 'recordAttempt'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/exams/retake-rule',                 [ExamController::class, 'setRetakeRule'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->get('/exams/{id}/scores/import',           [ExamController::class, 'importForm'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.view')]);
$router->get('/exams/{id}/scores/import/template',  [ExamController::class, 'importTemplate'],[$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.view')]);
$router->post('/exams/{id}/scores/import/preview',  [ExamController::class, 'importPreview'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/exams/{id}/scores/import/commit',   [ExamController::class, 'importCommit'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->get('/exams/report-card/{id}',             [ExamController::class, 'reportCard'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.view')]);

// Examination sittings (REQ-5.11): dated sittings, candidates, invigilators.
$router->get('/exams/{id}/sittings',                              [ExamSittingController::class, 'index'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.view')]);
$router->post('/exams/{id}/sittings',                             [ExamSittingController::class, 'store'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->get('/exam-sittings/{id}',                               [ExamSittingController::class, 'show'],    [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.view')]);
$router->post('/exam-sittings/{id}/publish',                      [ExamSittingController::class, 'publish'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/exam-sittings/{id}/complete',                     [ExamSittingController::class, 'complete'],[$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/exam-sittings/{id}/cancel',                       [ExamSittingController::class, 'cancel'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/exam-sittings/{id}/candidates',                   [ExamSittingController::class, 'addCandidate'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/exam-sittings/{id}/candidates/{candidateId}/mark',[ExamSittingController::class, 'markCandidate'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/exam-sittings/{id}/invigilators',                 [ExamSittingController::class, 'addInvigilator'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);
$router->post('/exam-sittings/{id}/invigilators/{invigilatorId}/remove', [ExamSittingController::class, 'removeInvigilator'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('exams'), RoleGuardMiddleware::requiresPermission('exams.manage')]);

// ---------------------------------------------------------------- Student Welfare (Discipline + Health)
$router->get('/welfare/discipline',              [WelfareController::class, 'discipline'],      [$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('welfare.view')]);
$router->get('/welfare/discipline/{id}',         [WelfareController::class, 'showDiscipline'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('welfare.view')]);

// Support / intervention plans: evidence stays in attendance, assessments and
// behaviour; this is the responsibility and follow-up layer. Literal segments
// are registered before /interventions/{id}.
$router->get('/interventions', [InterventionController::class, 'index'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('welfare.view')]);
$router->get('/interventions/create', [InterventionController::class, 'create'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('welfare.manage')]);
$router->post('/interventions', [InterventionController::class, 'store'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('welfare.manage')]);
$router->get('/interventions/{id}', [InterventionController::class, 'show'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('welfare.view')]);
$router->get('/interventions/{id}/edit', [InterventionController::class, 'edit'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('welfare.manage')]);
$router->post('/interventions/{id}', [InterventionController::class, 'update'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('welfare.manage')]);
$router->post('/interventions/{id}/updates', [InterventionController::class, 'addUpdate'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('welfare.manage')]);
$router->post('/interventions/{id}/close', [InterventionController::class, 'close'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('welfare.manage')]);
$router->post('/welfare/discipline',             [WelfareController::class, 'storeDiscipline'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('welfare.manage')]);
$router->post('/welfare/discipline/{id}/transition', [WelfareController::class, 'transitionDiscipline'],[$session, $csrf, $yearContext, ModuleGateMiddleware::for('welfare'), RoleGuardMiddleware::requiresPermission('welfare.manage')]);
$router->get('/welfare/health',                  [WelfareController::class, 'health'],          [$session, $csrf, $yearContext, ModuleGateMiddleware::for('health_records'), RoleGuardMiddleware::requiresPermission('health.view')]);
$router->post('/welfare/health',                 [WelfareController::class, 'storeHealth'],     [$session, $csrf, $yearContext, ModuleGateMiddleware::for('health_records'), RoleGuardMiddleware::requiresPermission('health.manage')]);
$router->post('/welfare/health/{id}/void',      [WelfareController::class, 'voidHealth'],      [$session, $csrf, $yearContext, ModuleGateMiddleware::for('health_records'), RoleGuardMiddleware::requiresPermission('health.manage')]);

// ---------------------------------------------------------------- Timetable
// Gaps and printed-name mapping are part of the timetable module: a cell the
// source printed without a teacher (or with a first name two teachers share)
// stays visible here until the school fills it in.
$router->get('/timetable/covers',             [LessonCoverController::class, 'index'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.view')]);
$router->post('/timetable/covers/assign',     [LessonCoverController::class, 'assign'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->post('/timetable/covers/remove',     [LessonCoverController::class, 'remove'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->get('/timetable/gaps',               [TimetableGapController::class, 'index'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.view')]);
$router->get('/timetable/clashes',            [TimetableController::class, 'clashes'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.view')]);
$router->post('/timetable/clashes/{id}/resolve', [TimetableController::class, 'resolveClash'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->post('/timetable/gaps/{id}/resolve', [TimetableGapController::class, 'resolve'],[$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->post('/timetable/gaps/{id}/ignore',  [TimetableGapController::class, 'ignore'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->post('/timetable/gaps/{id}/reopen',  [TimetableGapController::class, 'reopen'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->get('/timetable/staff',               [TimetableGapController::class, 'staff'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.view')]);
$router->get('/timetable/coverage',            [TimetableRoomController::class, 'coverage'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.view')]);
$router->get('/timetable/rooms',               [TimetableRoomController::class, 'index'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.view')]);
$router->get('/timetable/rooms/create',        [TimetableRoomController::class, 'create'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.rooms')]);
$router->post('/timetable/rooms',              [TimetableRoomController::class, 'store'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.rooms')]);
$router->get('/timetable/rooms/{id}/edit',     [TimetableRoomController::class, 'edit'],   [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.rooms')]);
$router->post('/timetable/rooms/{id}',         [TimetableRoomController::class, 'update'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.rooms')]);
$router->post('/timetable/rooms/{id}/deactivate', [TimetableRoomController::class, 'deactivate'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.rooms')]);
$router->post('/timetable/{id}/room',          [TimetableRoomController::class, 'assignRoom'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->get('/timetable/staff/check',         [TimetableGapController::class, 'checkMapping'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.view')]);
$router->post('/timetable/staff/rename',       [TimetableGapController::class, 'rename'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->post('/timetable/staff/attach',       [TimetableGapController::class, 'attach'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->post('/timetable/staff/create',       [TimetableGapController::class, 'createTeacher'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->get('/timetable',            [TimetableController::class, 'index'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.view')]);
$router->post('/timetable',           [TimetableController::class, 'store'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->post('/timetable/publish',   [TimetableController::class, 'publish'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->post('/timetable/withdraw',  [TimetableController::class, 'withdraw'],[$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->post('/timetable/{id}/delete',[TimetableController::class, 'delete'],[$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);
$router->post('/timetable/clear',     [TimetableController::class, 'clear'],  [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('timetable.manage')]);

// ---------------------------------------------------------------- Notifications
// Classroom-performance rubrics: named criteria and levels, observations of a
// class on a date. Observations are draft -> final; a final sheet is history.
$router->get('/rubrics', [RubricController::class, 'index'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('rubrics.view')]);
$router->get('/rubrics/create', [RubricController::class, 'create'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('rubrics.manage')]);
$router->post('/rubrics', [RubricController::class, 'store'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('rubrics.manage')]);
$router->get('/rubrics/observe', [RubricController::class, 'observe'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('rubrics.manage')]);
$router->post('/rubrics/observe', [RubricController::class, 'storeObservation'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('rubrics.manage')]);
$router->get('/rubrics/observations/{id}', [RubricController::class, 'show'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('rubrics.view')]);
$router->post('/rubrics/observations/{id}/scores', [RubricController::class, 'saveScores'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('rubrics.manage')]);
$router->post('/rubrics/observations/{id}/finalise', [RubricController::class, 'finalise'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('rubrics.manage')]);
$router->post('/rubrics/{id}/archive', [RubricController::class, 'archive'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('rubrics.manage')]);

// Projects and project-based learning: objectives -> members/teams ->
// milestones -> progress -> evidence -> evaluation -> completion. Not homework,
// not an exam, and never a subject mark.
$router->get('/projects', [ProjectController::class, 'index'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.view')]);
$router->get('/projects/create', [ProjectController::class, 'create'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects', [ProjectController::class, 'store'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->get('/projects/{id}', [ProjectController::class, 'show'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.view')]);
$router->get('/projects/{id}/edit', [ProjectController::class, 'edit'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}', [ProjectController::class, 'update'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}/activate', [ProjectController::class, 'activate'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}/submit', [ProjectController::class, 'submit'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}/complete', [ProjectController::class, 'complete'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}/archive', [ProjectController::class, 'archive'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}/members', [ProjectController::class, 'addMember'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}/members/update', [ProjectController::class, 'updateMember'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}/members/remove', [ProjectController::class, 'removeMember'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}/teams', [ProjectController::class, 'addTeam'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}/milestones', [ProjectController::class, 'addMilestone'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}/milestones/status', [ProjectController::class, 'milestone'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}/progress', [ProjectController::class, 'addProgress'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->post('/projects/{id}/evidence', [ProjectController::class, 'upload'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.manage')]);
$router->get('/projects/{id}/evidence/{attachmentId}', [ProjectController::class, 'download'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.view')]);
$router->post('/projects/{id}/evaluate', [ProjectController::class, 'evaluate'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.evaluate')]);
$router->post('/projects/{id}/evaluations/{evaluationId}/finalise', [ProjectController::class, 'finaliseEvaluation'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('projects.evaluate')]);

// The unified school calendar. It reads dates the other modules own (terms,
// assessments, homework deadlines, project milestones, Executive Office tasks
// and meetings, support-plan reviews) and writes only the dates nobody owns:
// holidays, closures, events and notes.
$router->get('/calendar', [CalendarController::class, 'index'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('calendar.view')]);
// REQ-A.3: operating weekdays and recurring weekly processes.
$router->get('/calendar/operating', [CalendarController::class, 'operating'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('calendar.view')]);
$router->post('/calendar/operating/weekdays', [CalendarController::class, 'saveOperatingWeekdays'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('calendar.manage')]);
$router->post('/calendar/routines', [CalendarController::class, 'storeRoutine'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('calendar.manage')]);
$router->post('/calendar/routines/{id}/toggle', [CalendarController::class, 'toggleRoutine'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('calendar.manage')]);
$router->get('/calendar/create', [CalendarController::class, 'create'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('calendar.manage')]);
$router->post('/calendar', [CalendarController::class, 'store'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('calendar.manage')]);
$router->get('/calendar/{id}/edit', [CalendarController::class, 'edit'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('calendar.manage')]);
$router->post('/calendar/{id}', [CalendarController::class, 'update'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('calendar.manage')]);
$router->post('/calendar/{id}/delete', [CalendarController::class, 'delete'], [$session, $csrf, $yearContext, ModuleGateMiddleware::for('academics'), RoleGuardMiddleware::requiresPermission('calendar.manage')]);

$router->get('/notifications',             [NotificationController::class, 'index'],      [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->post('/notifications/{id}/read',  [NotificationController::class, 'markRead'],   [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->get('/notifications/preferences', [NotificationController::class, 'preferences'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);
$router->post('/notifications/preferences', [NotificationController::class, 'savePreferences'], [$session, $csrf, RoleGuardMiddleware::requiresAuth()]);
$router->post('/notifications/read-all',   [NotificationController::class, 'markAllRead'],[$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->get('/notifications/api',         [NotificationController::class, 'api'],        [$session, $yearContext, RoleGuardMiddleware::requiresAuth()]);

$router->get('/import/{entity}/template', [ImportController::class, 'template'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
// REQ-26.2: every import is reviewed before it is stored.
$router->post('/import/{entity}/preview', [ImportController::class, 'preview'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->post('/import/{entity}/commit', [ImportController::class, 'commit'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);
$router->post('/import/{entity}', [ImportController::class, 'import'], [$session, $csrf, $yearContext, RoleGuardMiddleware::requiresAuth()]);

// Offline replay protection. A queued submission carries a client-generated
// idempotency key; the first arrival claims it, a repeat gets 204 without
// touching the handler again. Runs before dispatch and without a session so
// it also covers routes that deliberately start no session. Any storage
// problem is swallowed: data entry must never be blocked by idempotency.
if ($request->method() === 'POST' && ($replayKey = $request->header('X-Nizam-Queue-Id')) !== null) {
    try {
        if (!\App\Services\ReplayGuard::claim(\App\Database::connection(), $replayKey)) {
            http_response_code(204);
            header('X-Nizam-Replay: duplicate');
            exit;
        }
    } catch (\Throwable) {
        // Fail open -- see above.
    }
}

$router->dispatch($request);
