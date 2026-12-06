<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\UserRepository;
use App\Repositories\SchoolRepository;
use App\Services\Mail\EmailDispatcher;
use PDO;
use Throwable;

/**
 * E-mail password reset.
 *
 * A member who forgot the password asks for a link; the answer on screen is
 * always the same generic message, so the page cannot be used to discover
 * whether an address belongs to an account. Only a 256-bit random token's
 * SHA-256 digest is stored; the link is valid for 30 minutes, works once, and
 * every older unused link dies when a new one is requested.
 *
 * The reset itself bumps users.session_epoch through UserRepository::
 * replacePassword(), so every other signed-in device is refused at its next
 * request, and it revokes the account's activation codes.
 */
final class PasswordResetService
{
    public const TTL_MINUTES = 30;
    public const MAX_FAILURES = 5;
    public const FAILURE_WINDOW_MINUTES = 15;
    public const PER_USER_WINDOW_MINUTES = 30;
    public const PER_USER_MAX = 3;

    /** Sentinel login_attempts username; ':' cannot appear in a real username. */
    public const THROTTLE_SENTINEL = 'password-reset:*';

    private static ?bool $available = null;

    public function __construct(
        private readonly ?PDO $db = null,
        private readonly LoginAttemptRepository $attempts = new LoginAttemptRepository(),
        private readonly ?EmailDispatcher $mail = null,
    ) {
    }

    public static function available(): bool
    {
        if (self::$available !== null) {
            return self::$available;
        }
        try {
            Database::connection()->query('SELECT 1 FROM password_reset_tokens LIMIT 1');

            return self::$available = true;
        } catch (Throwable) {
            return self::$available = false;
        }
    }

    /**
     * Issue and e-mail a reset link. The caller shows the same notice whether
     * or not an account matched.
     *
     * @return array{status:'ok'|'throttled'|'unavailable'}
     */
    public function request(string $email, string $ip, string $baseUrl, string $locale): array
    {
        if (!self::available()) {
            return ['status' => 'unavailable'];
        }

        $email = mb_strtolower(trim($email));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->recordFailure($ip);

            return ['status' => 'ok'];
        }

        if ($this->isThrottled($ip)) {
            return ['status' => 'throttled'];
        }

        $pdo = $this->pdo();
        $find = $pdo->prepare(
            'SELECT id, school_id, username, full_name, email
               FROM users
              WHERE LOWER(email) = :email AND is_active = 1
              LIMIT 1'
        );
        $find->execute(['email' => $email]);
        $user = $find->fetch();

        if ($user === false) {
            // No account: still burn the budget and answer the same way.
            $this->recordFailure($ip);

            return ['status' => 'ok'];
        }

        if ($this->recentRequestsForUser((int) $user['id']) >= self::PER_USER_MAX) {
            return ['status' => 'throttled'];
        }

        $token = bin2hex(random_bytes(32));
        $digest = hash('sha256', $token);
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', time() + self::TTL_MINUTES * 60);

        DbTransaction::run(function () use ($pdo, $user, $digest, $ip, $now, $expiresAt): void {
            $revoke = $pdo->prepare(
                'UPDATE password_reset_tokens SET revoked_at = :now
                  WHERE user_id = :user AND used_at IS NULL AND revoked_at IS NULL'
            );
            $revoke->execute(['now' => $now, 'user' => (int) $user['id']]);

            Database::insert(
                $pdo,
                'INSERT INTO password_reset_tokens (user_id, token_digest, requested_ip, created_at, expires_at)
                 VALUES (:user, :digest, :ip, :now, :expires)',
                [
                    'user' => (int) $user['id'],
                    'digest' => $digest,
                    'ip' => mb_substr($ip, 0, 45),
                    'now' => $now,
                    'expires' => $expiresAt,
                ]
            );
        });

        $baseUrl = self::safeBaseUrl($baseUrl);
        $resetUrl = $baseUrl . '/reset-password?token=' . $token;

        $this->mail()->sendTransactional(
            $user['school_id'] !== null ? (int) $user['school_id'] : null,
            (string) $user['email'],
            'password_reset',
            $locale,
            [
                'school_name' => $this->schoolName($locale),
                'name' => (string) $user['full_name'],
                'username' => (string) $user['username'],
                'reset_url' => $resetUrl,
                'expires_minutes' => self::TTL_MINUTES,
            ],
            'password-reset:' . $digest
        );

        ActivityLogger::log(
            'account.password_reset_requested',
            'users',
            (int) $user['id'],
            'A password reset link was requested by e-mail'
        );

        return ['status' => 'ok'];
    }

    /**
     * The account behind a usable token, or null when the link is unknown,
     * spent, revoked or expired.
     *
     * @return array{token_id:int, user_id:int, username:string, full_name:string, email:string, password_hash:string}|null
     */
    public function inspect(string $token): ?array
    {
        if (!self::available()) {
            return null;
        }
        $token = self::normalizeToken($token);
        if ($token === '') {
            return null;
        }

        $stmt = $this->pdo()->prepare(
            'SELECT t.id AS token_id, u.id AS user_id, u.username, u.full_name, u.email, u.password_hash
               FROM password_reset_tokens t
               JOIN users u ON u.id = t.user_id
              WHERE t.token_digest = :digest
                AND t.used_at IS NULL AND t.revoked_at IS NULL
                AND t.expires_at > :now
                AND u.is_active = 1
              LIMIT 1'
        );
        $stmt->execute(['digest' => hash('sha256', $token), 'now' => date('Y-m-d H:i:s')]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        return [
            'token_id' => (int) $row['token_id'],
            'user_id' => (int) $row['user_id'],
            'username' => (string) $row['username'],
            'full_name' => (string) $row['full_name'],
            'email' => (string) $row['email'],
            'password_hash' => (string) $row['password_hash'],
        ];
    }

    /**
     * Spend the link and replace the password.
     *
     * @return array{status:'ok', user_id:int, username:string, school_id:?int, email:string}
     *     |array{status:'invalid'}
     *     |array{status:'password_rejected', error:string}
     */
    public function reset(string $token, string $password, string $confirm, string $locale): array
    {
        $account = $this->inspect($token);
        if ($account === null) {
            return ['status' => 'invalid'];
        }

        $error = PasswordPolicyService::validate(
            $password,
            $confirm,
            $account['username'],
            $account['full_name'],
            $account['password_hash']
        );
        if ($error !== null) {
            return ['status' => 'password_rejected', 'error' => $error];
        }

        $pdo = $this->pdo();
        $normalized = self::normalizeToken($token);
        $digest = hash('sha256', $normalized);
        $now = date('Y-m-d H:i:s');

        // Spending the link and changing the password must stand or fall
        // together: a consumed link with an unchanged password locks the
        // member out of the only recovery path they were given.
        $outcome = DbTransaction::run(function () use ($pdo, $digest, $now, $account, $password): array {
            // The UPDATE is the lock: exactly one concurrent redemption can win.
            $consume = $pdo->prepare(
                'UPDATE password_reset_tokens
                    SET used_at = :now
                  WHERE token_digest = :digest
                    AND used_at IS NULL AND revoked_at IS NULL
                    AND expires_at > :current'
            );
            $consume->execute(['now' => $now, 'current' => $now, 'digest' => $digest]);
            if ($consume->rowCount() !== 1) {
                return ['status' => 'invalid'];
            }

            $users = new UserRepository();
            $users->replacePassword($account['user_id'], PasswordHasher::hash($password), false);

            $revokeRest = $pdo->prepare(
                'UPDATE password_reset_tokens SET revoked_at = :now
                  WHERE user_id = :user AND used_at IS NULL AND revoked_at IS NULL'
            );
            $revokeRest->execute(['now' => $now, 'user' => $account['user_id']]);

            (new AccountActivationService())->revokeAll($account['user_id']);

            return ['status' => 'ok'];
        });
        if ($outcome['status'] !== 'ok') {
            return $outcome;
        }

        ActivityLogger::log(
            'account.password_reset_completed',
            'users',
            $account['user_id'],
            'Password reset with an e-mailed link'
        );

        $schoolId = $pdo->prepare('SELECT school_id FROM users WHERE id = :id');
        $schoolId->execute(['id' => $account['user_id']]);
        $school = $schoolId->fetchColumn();

        $this->mail()->sendTransactional(
            is_numeric($school) ? (int) $school : null,
            $account['email'],
            'password_changed',
            $locale,
            [
                'school_name' => $this->schoolName($locale),
                'name' => $account['full_name'],
                'username' => $account['username'],
                'changed_at' => $now,
            ],
            'password-changed:' . $account['token_id']
        );

        return [
            'status' => 'ok',
            'user_id' => $account['user_id'],
            'username' => $account['username'],
            'school_id' => is_numeric($school) ? (int) $school : null,
            'email' => $account['email'],
        ];
    }

    /** Count guesses from one IP, independently of ordinary login failures. */
    private function isThrottled(string $ip): bool
    {
        $max = (int) SettingsService::get('security.login_max_attempts', self::MAX_FAILURES);
        $minutes = max(1, (int) SettingsService::get('security.lockout_minutes', self::FAILURE_WINDOW_MINUTES));

        return $this->attempts->recentFailedCountForUsernameAndIp(
            self::THROTTLE_SENTINEL,
            $ip,
            $minutes
        ) >= max(1, $max);
    }

    private function recordFailure(string $ip): void
    {
        try {
            $this->attempts->record(self::THROTTLE_SENTINEL, $ip, false);
        } catch (Throwable) {
            // Losing the counter only weakens rate limiting; it never grants access.
        }
    }

    private function recentRequestsForUser(int $userId): int
    {
        $stmt = $this->pdo()->prepare(
            'SELECT COUNT(*) FROM password_reset_tokens
              WHERE user_id = :user AND created_at > :since'
        );
        $stmt->execute([
            'user' => $userId,
            'since' => date('Y-m-d H:i:s', time() - self::PER_USER_WINDOW_MINUTES * 60),
        ]);

        return (int) $stmt->fetchColumn();
    }

    private function mail(): EmailDispatcher
    {
        return $this->mail ?? new EmailDispatcher($this->db);
    }

    private function schoolName(string $locale): string
    {
        try {
            $school = (new SchoolRepository())->full();
            if ($school !== null) {
                $name = $locale === 'ar' ? ($school['name_ar'] ?? '') : ($school['name'] ?? '');
                if (is_string($name) && trim($name) !== '') {
                    return trim($name);
                }
            }
        } catch (Throwable) {
            // Branding is cosmetic; the message still goes out as NIZAM.
        }

        return 'NIZAM';
    }

    public static function normalizeToken(string $token): string
    {
        $token = strtolower(trim($token));

        return preg_match('/^[0-9a-f]{64}$/', $token) === 1 ? $token : '';
    }

    private static function safeBaseUrl(string $baseUrl): string
    {
        $baseUrl = rtrim(trim($baseUrl), '/');

        return preg_match('#^https?://[A-Za-z0-9.\-]+(:\d+)?$#', $baseUrl) === 1
            ? $baseUrl
            : 'https://hadaba.online';
    }

    private function pdo(): PDO
    {
        return $this->db ?? Database::connection();
    }
}
