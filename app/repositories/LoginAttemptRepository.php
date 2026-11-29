<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Nizam -- backs Â§O-16's dual login throttle: per-(username,IP) AND a
 * secondary IP-wide threshold across different usernames, closing the
 * account-enumeration gap a per-username lock alone leaves open.
 */
final class LoginAttemptRepository
{
    public function record(string $username, string $ip, bool $success): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO login_attempts (username, ip_address, success) VALUES (:u, :ip, :s)'
        );
        $stmt->execute(['u' => $username, 'ip' => $ip, 's' => $success ? 1 : 0]);
    }

    public function recentFailedCountForUsernameAndIp(string $username, string $ip, int $minutes): int
    {
        // MySQL INTERVAL syntax has no PostgreSQL equivalent; branch on the
        // driver rather than rewriting working MySQL SQL.
        $window = $this->pgsql()
            ? "attempted_at > NOW() - (:m * INTERVAL '1 minute')"
            : 'attempted_at > (NOW() - INTERVAL :m MINUTE)';
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE username = :u AND ip_address = :ip AND success = 0
               AND ' . $window
        );
        $stmt->execute(['u' => $username, 'ip' => $ip, 'm' => $minutes]);
        return (int) $stmt->fetchColumn();
    }

    public function recentFailedCountForIp(string $ip, int $minutes): int
    {
        $window = $this->pgsql()
            ? "attempted_at > NOW() - (:m * INTERVAL '1 minute')"
            : 'attempted_at > (NOW() - INTERVAL :m MINUTE)';
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE ip_address = :ip AND success = 0
               AND ' . $window
        );
        $stmt->execute(['ip' => $ip, 'm' => $minutes]);
        return (int) $stmt->fetchColumn();
    }

    private function pgsql(): bool
    {
        return Database::connection()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
    }

    /**
     * Clear the short-lived IP throttle after a server-authorized recovery.
     * The permanent audit event remains in activity_logs; these rows are only
     * the rolling anti-brute-force counter used by LoginThrottleService.
     */
    public function clearFailuresForIp(string $ip): void
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM login_attempts WHERE ip_address = :ip AND success = 0'
        );
        $stmt->execute(['ip' => $ip]);
    }
}
