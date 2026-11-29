<?php

declare(strict_types=1);

namespace NizamRecovery\Engine;

use NizamRecovery\Support\Config;
use NizamRecovery\Support\Db;
use NizamRecovery\Support\Http;
use PDO;

/**
 * Database-backed attempt counter.
 *
 * A file counter would be reset by closing the browser profile; this table is
 * the same database the reset happens in, so the budget survives a restart of
 * the tool. The IP is stored only as a keyed hash.
 */
final class Throttle
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly int $maxAttempts = 5,
        private readonly int $windowMinutes = 15,
        private readonly string $pepper = '',
    ) {
    }

    public static function fromConfig(PDO $pdo, Config $config): self
    {
        return new self(
            $pdo,
            max(1, $config->int('security.max_attempts', 5)),
            max(1, $config->int('security.window_minutes', 15)),
            $config->string('security.pepper', ''),
        );
    }

    public function hashIp(string $ip): string
    {
        $pepper = $this->pepper !== '' ? $this->pepper : 'nizam-recovery-center';

        return hash_hmac('sha256', $ip, $pepper);
    }

    /** Seconds until the oldest failure leaves the window, or 0 if not blocked. */
    public function retryAfter(string $ip): int
    {
        $hash = $this->hashIp($ip);
        $since = Db::timestamp($this->pdo, time() - $this->windowMinutes * 60);

        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS failures, MIN(attempted_at) AS first_failure
             FROM recovery_attempts
             WHERE ip_hash = :hash AND succeeded = 0 AND attempted_at >= :since'
        );
        $stmt->execute(['hash' => $hash, 'since' => $since]);
        $row = $stmt->fetch();
        $failures = (int) ($row['failures'] ?? 0);
        if ($failures < $this->maxAttempts) {
            return 0;
        }

        $first = strtotime((string) ($row['first_failure'] ?? 'now'));
        $unlock = $first + $this->windowMinutes * 60;

        return max(1, $unlock - time());
    }

    public function record(string $ip, bool $succeeded): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO recovery_attempts (ip_hash, succeeded, attempted_at)
                 VALUES (:hash, :ok, :at)'
            );
            $stmt->execute([
                'hash' => $this->hashIp($ip),
                'ok' => $succeeded ? 1 : 0,
                'at' => Db::timestamp($this->pdo, time()),
            ]);
        } catch (\Throwable) {
            // A bookkeeping failure must never turn a valid reset into an
            // error page; the audit trail still records the operation.
        }
    }

    public function prune(int $days = 7): void
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM recovery_attempts WHERE attempted_at < :before');
            $stmt->execute(['before' => Db::timestamp($this->pdo, time() - $days * 86400)]);
        } catch (\Throwable) {
            // DELETE is optional; a least-privilege account may omit it.
        }
    }
}
