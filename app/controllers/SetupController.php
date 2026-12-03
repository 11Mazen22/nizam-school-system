<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Database;
use App\Flash;
use App\Repositories\AcademicYearRepository;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\SchoolRepository;
use App\Request;
use App\Response;
use App\Services\AuthService;
use App\Services\EnvironmentCheckService;
use App\Services\MigrationService;
use App\Services\PasswordHasher;
use App\Services\SeedService;
use App\Services\SettingsService;
use App\Services\SetupStatusService;
use App\Services\ActivityLogger;
use App\Services\RecoveryTokenService;
use DateTime;
use PDO;
use PDOException;

/**
 * Nizam -- first-run Setup Wizard (§N, hardened by §O-6). One GET entry
 * point that always shows whatever SetupStatusService says the current step
 * is; step-specific POST actions that each re-check they're still the
 * current step before doing anything, so replaying an old form (browser
 * back button, a stale tab) can't create a duplicate school/year/admin or
 * skip ahead. Every POST goes through the existing CsrfMiddleware -- wired
 * in public/index.php, not re-implemented here.
 */
final class SetupController extends Controller
{
    public function show(Request $request): void
    {
        $status = new SetupStatusService();
        $step = $status->currentStep();

        $data = ['error' => null];

        switch ($step) {
            case SetupStatusService::STEP_DATABASE:
                $data += [
                    'host' => '127.0.0.1', 'port' => '3306', 'database' => 'nizam', 'username' => 'root',
                    'environment' => (new EnvironmentCheckService())->check(),
                ];
                $this->view('setup/database', $data);
                return;
            case SetupStatusService::STEP_SCHEMA:
                $pending = (new MigrationService())->pendingCount(Database::connection(), dirname(__DIR__, 2) . '/database/migrations');
                $this->view('setup/schema', $data + ['pending' => $pending]);
                return;
            case SetupStatusService::STEP_SCHOOL:
                $this->view('setup/school', $data);
                return;
            case SetupStatusService::STEP_YEAR:
                $this->view('setup/year', $data);
                return;
            case SetupStatusService::STEP_ADMIN:
                $this->view('setup/admin', $data);
                return;
            default:
                $this->view('setup/done', []);
        }
    }

    public function saveDatabase(Request $request): void
    {
        if ((new SetupStatusService())->currentStep() !== SetupStatusService::STEP_DATABASE) {
            $this->redirect('/setup');
            return;
        }

        $environment = (new EnvironmentCheckService())->check();
        if (!$environment['ok']) {
            // Same rule as the view's disabled form, enforced again here --
            // a client could POST directly, bypassing the disabled button.
            $this->view('setup/database', [
                'error' => __('setup.environment.required_missing', ['list' => implode(', ', $environment['missingRequired'])]),
                'host' => $request->post('host', '') ?: '', 'port' => $request->post('port', '3306') ?: '3306',
                'database' => $request->post('database', '') ?: '', 'username' => $request->post('username', '') ?: '',
                'environment' => $environment,
            ]);
            return;
        }

        $host = $request->post('host', '') ?: '';
        $port = (int) ($request->post('port', '3306') ?: 3306);
        $name = $request->post('database', '') ?: '';
        $username = $request->post('username', '') ?: '';
        $password = $request->post('password', '') ?: '';

        if ($host === '' || $name === '' || $username === '') {
            $this->view('setup/database', [
                'error' => __('validation.required'),
                'host' => $host, 'port' => (string) $port, 'database' => $name, 'username' => $username,
                'environment' => $environment,
            ]);
            return;
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name);
        try {
            new PDO($dsn, $username, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException $e) {
            $this->view('setup/database', [
                'error' => __('setup.database.connect_failed', ['detail' => $e->getMessage()]),
                'host' => $host, 'port' => (string) $port, 'database' => $name, 'username' => $username,
                'environment' => $environment,
            ]);
            return;
        }

        $this->writeConfigFile($host, $port, $name, $username, $password);
        Flash::set('success', __('setup.database.already_connected'));
        $this->redirect('/setup');
    }

    public function runSchema(Request $request): void
    {
        if ((new SetupStatusService())->currentStep() !== SetupStatusService::STEP_SCHEMA) {
            $this->redirect('/setup');
            return;
        }

        $pdo = Database::connection();
        $base = dirname(__DIR__, 2) . '/database';

        $migrationResult = (new MigrationService())->run($pdo, $base . '/migrations');
        if ($migrationResult['failure'] !== null) {
            $this->view('setup/schema', [
                'error' => __('setup.schema.failed', ['detail' => $migrationResult['failure']['error']]),
                'pending' => 1,
            ]);
            return;
        }

        $seedResult = (new SeedService())->run($pdo, $base . '/seeds');
        if ($seedResult['failure'] !== null) {
            $this->view('setup/schema', [
                'error' => __('setup.schema.failed', ['detail' => $seedResult['failure']['error']]),
                'pending' => 0,
            ]);
            return;
        }

        Flash::set('success', __('setup.schema.done', ['count' => count($migrationResult['applied'])]));
        $this->redirect('/setup');
    }

    public function saveSchool(Request $request): void
    {
        if ((new SetupStatusService())->currentStep() !== SetupStatusService::STEP_SCHOOL) {
            $this->redirect('/setup');
            return;
        }

        $name = $request->post('name', '') ?: '';
        $nameAr = $request->post('name_ar', '') ?: '';
        $address = $request->post('address', '') ?: null;
        $phone = $request->post('phone', '') ?: null;
        $schoolType = $request->post('school_type', 'language_school') ?: 'language_school';
        $schoolStructure = $request->post('school_structure', 'k12_combined') ?: 'k12_combined';
        $currency = $request->post('currency', 'EGP') ?: 'EGP';

        if ($name === '' || $nameAr === '') {
            $this->view('setup/school', ['error' => __('validation.required')]);
            return;
        }

        (new SchoolRepository())->create(
            name: $name,
            nameAr: $nameAr,
            address: $address,
            phone: $phone,
            currency: $currency,
            schoolType: $schoolType,
            schoolStructure: $schoolStructure
        );
        $this->redirect('/setup');
    }

    public function saveYear(Request $request): void
    {
        if ((new SetupStatusService())->currentStep() !== SetupStatusService::STEP_YEAR) {
            $this->redirect('/setup');
            return;
        }

        $label = $request->post('label', '') ?: '';
        $start = $request->post('start_date', '') ?: '';
        $end = $request->post('end_date', '') ?: '';

        if ($label === '' || $start === '' || $end === '') {
            $this->view('setup/year', ['error' => __('validation.required')]);
            return;
        }
        if (!preg_match('/^\d{4}\/\d{4}$/', $label)) {
            $this->view('setup/year', ['error' => __('validation.year_label_format')]);
            return;
        }
        $startTs = DateTime::createFromFormat('Y-m-d', $start);
        $endTs = DateTime::createFromFormat('Y-m-d', $end);
        if ($startTs === false || $endTs === false) {
            $this->view('setup/year', ['error' => __('validation.required')]);
            return;
        }
        if ($endTs <= $startTs) {
            $this->view('setup/year', ['error' => __('validation.date_order')]);
            return;
        }

        (new AcademicYearRepository())->createFirst($label, $start, $end);
        $this->redirect('/setup');
    }

    public function saveAdmin(Request $request): void
    {
        if ((new SetupStatusService())->currentStep() !== SetupStatusService::STEP_ADMIN) {
            $this->redirect('/setup');
            return;
        }

        $fullName = $request->post('full_name', '') ?: '';
        $username = $request->post('username', '') ?: '';
        $password = $request->post('password', '') ?: '';
        $confirm = $request->post('password_confirm', '') ?: '';

        if ($fullName === '' || $username === '' || $password === '') {
            $this->view('setup/admin', ['error' => __('validation.required')]);
            return;
        }
        if (strlen($password) < 8) {
            $this->view('setup/admin', ['error' => __('validation.password_length')]);
            return;
        }
        if ($password !== $confirm) {
            $this->view('setup/admin', ['error' => __('validation.password_mismatch')]);
            return;
        }

        $pdo = Database::connection();
        $exists = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = :u');
        $exists->execute(['u' => $username]);
        if ((int) $exists->fetchColumn() > 0) {
            $this->view('setup/admin', ['error' => __('validation.username_taken')]);
            return;
        }

        $roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'admin'")->fetchColumn();
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, password_hash, full_name, role_id, is_active, activated_at)
             VALUES (:u, :h, :f, :r, 1, :a)'
        );
        $stmt->execute([
            'u' => $username,
            'h' => PasswordHasher::hash($password),
            'f' => $fullName,
            'r' => $roleId,
            'a' => date('Y-m-d H:i:s'),
        ]);
        $newUserId = (int) $pdo->lastInsertId();

        // Reuse the existing auth infrastructure to log the new admin in
        // immediately, rather than making them re-type credentials they
        // just entered -- per this phase's own "use existing authentication
        // infrastructure, do not duplicate" rule. The setup.completed flag
        // is deliberately NOT set yet: currentStep() now sees every piece of
        // data it checks for (school, year, admin) and reports STEP_DONE,
        // which is what lets a genuine confirmation screen render before the
        // wizard locks itself -- see complete() below.
        (new AuthService())->attempt($username, $password, $request->ip());

        // The installation is a consequential institutional action: record
        // who was created and by which flow. Logging is secondary, so a
        // failure here must not strand the operator mid-installation.
        try {
            ActivityLogger::log(
                'setup.admin_created',
                'users',
                $newUserId,
                "First administrator '{$username}' created by the setup wizard"
            );
        } catch (\Throwable) {
            // The account exists and is signed in; continue.
        }

        $this->redirect('/setup');
    }

    /**
     * The wizard's actual lock point (§O-6): flips settings.system.setup_completed,
     * after which SetupGateMiddleware refuses /setup/* to everyone, forever,
     * with no in-app way back in. Separated from saveAdmin() so "Setup
     * Complete" is a real confirmation screen the admin sees and
     * acknowledges, not a silent side effect of the previous step.
     */
    public function complete(Request $request): void
    {
        if ((new SetupStatusService())->currentStep() !== SetupStatusService::STEP_DONE) {
            $this->redirect('/setup');
            return;
        }

        SettingsService::set('system.setup_completed', true, 'bool');

        try {
            ActivityLogger::log(
                'setup.completed',
                'settings',
                null,
                'First-run installation completed; the setup wizard is locked'
            );
        } catch (\Throwable) {
            // The lock is written; an audit-write failure must not reopen it.
        }

        $this->redirect('/dashboard');
    }

    /**
     * Emergency admin recovery route — ONLY accessible when users table is
     * literally empty (zero rows). Gates on live ground truth (no accounts
     * exist), NOT on setup_completed flag (which can drift from reality).
     * 
     * Reuses exact validation/creation logic from saveAdmin() above, but
     * does NOT touch setup_completed or re-run schema migrations. This is
     * NOT part of the setup wizard — it's a narrow escape hatch for
     * production deployments where setup_completed was force-set via
     * direct database UPDATE but no admin was actually created.
     * 
     * Once ANY user exists, this route behaves as if it doesn't exist
     * (404 or redirect to login) — mirrors §O-6's "no exceptions" spirit.
     */
    public function showRecoverAdmin(Request $request): void
    {
        Response::noStore();

        // Check ground truth: do ANY users exist?
        $pdo = Database::connection();
        $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

        // A code pasted on /recover is carried here in the session (never in
        // the URL) so the person does not have to type it twice.
        $prefill = strtoupper((string) preg_replace(
            '/[^A-Za-z0-9]/',
            '',
            (string) ($_SESSION['recovery_operator_prefill'] ?? '')
        ));
        unset($_SESSION['recovery_operator_prefill']);

        if ($userCount > 0) {
            $recoveryStatus = RecoveryTokenService::pendingStatus();
            $this->view('setup/recover-admin-token', [
                'error' => null,
                'recoveryStatus' => $recoveryStatus['status'],
                'tokenExpiresAt' => $recoveryStatus['expires_at'] ?? null,
                'oldToken' => $prefill,
                'operatorPrefilled' => $prefill !== '',
            ]);
            return;
        }

        // Zero users — show the create-first-admin form
        $this->view('setup/recover-admin', ['error' => null]);
    }

    /**
     * Complete a password reset for an existing admin using a one-time token.
     * The trusted CLI can discover/select an administrator without requiring
     * a remembered username. Password update, account unlock and one-time-code
     * consumption are committed atomically by RecoveryTokenService.
     */
    public function resetAdmin(Request $request): void
    {
        Response::noStore();

        $pdo = Database::connection();
        if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
            $this->redirect('/setup');
            return;
        }

        $token = (string) ($request->post('token', '') ?: '');
        $password = (string) ($request->post('password', '') ?: '');
        $confirm = (string) ($request->post('password_confirm', '') ?: '');

        if ($token === '' || $password === '' || $confirm === '') {
            $this->recoverTokenError(__('validation.required'), $token);
            return;
        }
        $policyError = \App\Services\PasswordPolicyService::validate($password, $confirm);
        if ($policyError !== null) {
            $this->recoverTokenError(\App\Services\PasswordPolicyService::message($policyError), $token);
            return;
        }

        $result = RecoveryTokenService::resetWithToken($token, $password);
        if ($result['status'] !== 'ok') {
            $message = match ($result['status']) {
                'expired' => __('setup.recover_token_expired'),
                'none' => __('setup.recover_token_none_error'),
                'account_unavailable' => __('setup.recover_token_account_unavailable'),
                'storage_error' => __('setup.recover_token_storage_error'),
                default => __('setup.recover_token_invalid'),
            };
            $this->recoverTokenError($message);
            return;
        }

        // A server-authorized recovery is stronger evidence than the failed
        // login guesses that may have preceded it. Reset the browser IP's
        // temporary throttle so the new credentials work immediately; the
        // account-level lock was cleared in the same transaction as the reset.
        try {
            (new LoginAttemptRepository())->clearFailuresForIp($request->ip());
        } catch (\Throwable) {
            // The password reset itself is already committed. A housekeeping
            // failure must never turn a successful recovery into a 500 page.
        }

        try {
            ActivityLogger::log(
                'admin.password_reset',
                'users',
                $result['user_id'],
                "Password reset with a recovery token for '{$result['username']}'"
            );
        } catch (\Throwable) {
            // Logging is important but secondary: never strand the operator
            // after the atomic reset has already succeeded.
        }

        // Session-only handoff: the username never enters a URL, access log,
        // or Referer. The login form consumes it once and pre-fills the exact
        // recovered identity, solving the forgotten-username dead end.
        $_SESSION['_recovered_username'] = $result['username'];
        Flash::set('success', __('setup.recover_token_success', ['username' => $result['username']]));
        $this->redirect('/login');
    }

    private function recoverTokenError(string $message, string $oldToken = ''): void
    {
        $recoveryStatus = RecoveryTokenService::pendingStatus();
        $this->view('setup/recover-admin-token', [
            'error' => $message,
            'recoveryStatus' => $recoveryStatus['status'],
            'tokenExpiresAt' => $recoveryStatus['expires_at'] ?? null,
            'oldToken' => $oldToken,
        ]);
    }

    public function recoverAdmin(Request $request): void
    {
        // Re-check ground truth on POST (prevent race condition)
        $pdo = Database::connection();
        $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        
        if ($userCount > 0) {
            // Users exist now — someone else created one, abort
            $this->redirect('/login');
            return;
        }

        // Exact same validation as saveAdmin()
        $fullName = $request->post('full_name', '') ?: '';
        $username = $request->post('username', '') ?: '';
        $password = $request->post('password', '') ?: '';
        $confirm = $request->post('password_confirm', '') ?: '';

        if ($fullName === '' || $username === '' || $password === '') {
            $this->view('setup/recover-admin', ['error' => __('validation.required')]);
            return;
        }
        if (strlen($password) < 8) {
            $this->view('setup/recover-admin', ['error' => __('validation.password_length')]);
            return;
        }
        if ($password !== $confirm) {
            $this->view('setup/recover-admin', ['error' => __('validation.password_mismatch')]);
            return;
        }

        // Username check is technically redundant (users table is empty) but
        // kept for consistency with saveAdmin() logic
        $exists = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = :u');
        $exists->execute(['u' => $username]);
        if ((int) $exists->fetchColumn() > 0) {
            $this->view('setup/recover-admin', ['error' => __('validation.username_taken')]);
            return;
        }

        $roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'admin'")->fetchColumn();
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, password_hash, full_name, role_id, is_active, activated_at)
             VALUES (:u, :h, :f, :r, 1, :a)'
        );
        $stmt->execute([
            'u' => $username,
            'h' => PasswordHasher::hash($password),
            'f' => $fullName,
            'r' => $roleId,
            'a' => date('Y-m-d H:i:s'),
        ]);

        $newUserId = (int) $pdo->lastInsertId();

        // Auto-login the new admin first, so the activity log entry below
        // is correctly attributed to them (ActivityLogger reads $_SESSION['user_id']).
        (new AuthService())->attempt($username, $password, $request->ip());

        ActivityLogger::log('admin.recover', 'users', $newUserId, "Emergency admin account '{$username}' created via /setup/recover-admin");

        Flash::set('success', __('setup.admin_recovered'));
        $this->redirect('/dashboard');
    }

    private function writeConfigFile(string $host, int $port, string $database, string $username, string $password): void
    {
        $export = var_export([
            'host' => $host,
            'port' => $port,
            'database' => $database,
            'username' => $username,
            'password' => $password,
            'charset' => 'utf8mb4',
        ], true);

        $contents = "<?php\n/**\n * Nizam -- generated by the Setup Wizard. Holds real local credentials --\n"
            . " * never committed with the rest of the source tree.\n */\nreturn {$export};\n";

        $configDir = dataPath() . '/config';
        if (!is_dir($configDir)) {
            mkdir($configDir, 0755, true);
        }
        file_put_contents($configDir . '/config.php', $contents);
    }
}
