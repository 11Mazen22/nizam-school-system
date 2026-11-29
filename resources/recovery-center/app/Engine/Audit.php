<?php

declare(strict_types=1);

namespace NizamRecovery\Engine;

use NizamRecovery\Support\Db;
use PDO;

/**
 * Append-only security trail.
 *
 * No card value, password, username or raw address is ever written here. A
 * row says that an operation happened, against which account id, and whether
 * it succeeded. The request reference joins a manager's phone call to the
 * exact row a technician is looking at.
 */
final class Audit
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $toolVersion,
        private readonly string $pepper = '',
    ) {
    }

    public function reference(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function hashIp(string $ip): string
    {
        $pepper = $this->pepper !== '' ? $this->pepper : 'nizam-recovery-center';

        return hash_hmac('sha256', $ip, $pepper);
    }

    /**
     * @param array<string,mixed> $context extra non-sensitive columns; the
     *        schema is fixed, so unknown keys are ignored deliberately.
     */
    public function record(
        string $eventType,
        bool $success,
        ?int $userId = null,
        ?string $keyPrefix = null,
        string $ip = '127.0.0.1',
        ?string $reference = null,
    ): void {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO recovery_events
                    (event_type, user_id, key_prefix, success, ip_hash, reference, tool_version, created_at)
                 VALUES (:type, :user, :prefix, :ok, :ip, :ref, :version, :at)'
            );
            $stmt->execute([
                'type' => $eventType,
                'user' => $userId,
                'prefix' => $keyPrefix,
                'ok' => $success ? 1 : 0,
                'ip' => $this->hashIp($ip),
                'ref' => $reference ?? $this->reference(),
                'version' => $this->toolVersion,
                'at' => Db::timestamp($this->pdo, time()),
            ]);
        } catch (\Throwable) {
            // Same rule as the throttle: audit failure must not break the
            // operation the manager is waiting on.
        }
    }
}
