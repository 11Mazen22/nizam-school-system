<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\ActivityLogRepository;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Access code for the portable Recovery Console's optional API mode.
 *
 * The console normally talks to the database directly, which is the point:
 * it must work when the web application itself is broken. API mode exists
 * for the case where the database is not reachable from the console's
 * machine but the site is, so the console asks the site to perform the reset.
 *
 * The code is a bearer credential: only a digest and a bcrypt hash are
 * stored, it expires, it can be revoked, and it is shown once when issued.
 */
final class RecoveryConsoleTokenService
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    private const PAYLOAD_LENGTH = 32;

    public const PREFIX = 'NZC';
    public const DEFAULT_TTL_MINUTES = 120;
    public const MAX_TTL_MINUTES = 1440;

    private static ?bool $available = null;

    public static function available(): bool
    {
        if (self::$available !== null) {
            return self::$available;
        }
        try {
            Database::connection()->query('SELECT 1 FROM recovery_console_tokens LIMIT 1');
            return self::$available = true;
        } catch (Throwable) {
            return self::$available = false;
        }
    }

    /** @return array{status:'ok', token:string, expires_at:string}|array{status:'unavailable'} */
    public static function issue(?int $actorId = null, int $ttlMinutes = self::DEFAULT_TTL_MINUTES): array
    {
        if (!self::available()) {
            return ['status' => 'unavailable'];
        }

        $ttlMinutes = max(5, min(self::MAX_TTL_MINUTES, $ttlMinutes));
        $token = self::generate();
        $normalized = self::normalize($token);
        $pdo = Database::connection();
        $expiresAt = time() + $ttlMinutes * 60;

        $pdo->beginTransaction();
        try {
            $pdo->exec('DELETE FROM recovery_console_tokens');
            $stmt = $pdo->prepare(
                'INSERT INTO recovery_console_tokens
                    (slot_id, token_digest, token_hash, issued_at, expires_at)
                 VALUES (1, :digest, :hash, :issued, :expires)'
            );
            $stmt->execute([
                'digest' => hash('sha256', $normalized),
                'hash' => password_hash($normalized, PASSWORD_DEFAULT),
                'issued' => self::timestamp(time()),
                'expires' => self::timestamp($expiresAt),
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        self::audit($actorId);

        return [
            'status' => 'ok',
            'token' => $token,
            'expires_at' => date('Y-m-d H:i:s', $expiresAt),
        ];
    }

    /**
     * True when the code is current. Used on every console API call, so it is
     * deliberately read-only: the code stays valid until it expires or is
     * revoked, and the console performs several steps in one session.
     */
    public static function verify(string $token): bool
    {
        if (!self::available()) {
            return false;
        }
        $normalized = self::normalize($token);
        if (strlen($normalized) !== strlen(self::PREFIX) + self::PAYLOAD_LENGTH
            || !str_starts_with($normalized, self::PREFIX)) {
            return false;
        }

        try {
            $stmt = Database::connection()->prepare(
                'SELECT token_hash, expires_at FROM recovery_console_tokens WHERE slot_id = 1'
            );
            $stmt->execute();
            $row = $stmt->fetch();
        } catch (Throwable) {
            return false;
        }

        return $row !== false
            && strtotime((string) $row['expires_at']) > time()
            && password_verify($normalized, (string) $row['token_hash']);
    }

    public static function revoke(): void
    {
        if (!self::available()) {
            return;
        }
        try {
            Database::connection()->exec('DELETE FROM recovery_console_tokens');
        } catch (Throwable) {
            // Nothing to revoke, or storage is unavailable; either way the
            // code cannot be verified while the table is unreachable.
        }
    }

    /** @return array{status:string, expires_at:?string}|null */
    public static function status(): ?array
    {
        if (!self::available()) {
            return null;
        }
        try {
            $stmt = Database::connection()->query(
                'SELECT expires_at, used_at FROM recovery_console_tokens WHERE slot_id = 1'
            );
            $row = $stmt->fetch();
        } catch (Throwable) {
            return null;
        }
        if ($row === false) {
            return ['status' => 'none', 'expires_at' => null];
        }

        $expired = strtotime((string) $row['expires_at']) <= time();
        return [
            'status' => $expired ? 'expired' : 'active',
            'expires_at' => (string) $row['expires_at'],
        ];
    }

    public static function normalize(string $token): string
    {
        $token = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $token));
        return strtr($token, ['O' => '0', 'I' => '1', 'L' => '1', 'U' => 'V']);
    }

    /** Shape only: NZC followed by the 32-character payload. */
    public static function looksLikeCode(string $value): bool
    {
        $normalized = self::normalize($value);

        return strlen($normalized) === strlen(self::PREFIX) + self::PAYLOAD_LENGTH
            && str_starts_with($normalized, self::PREFIX);
    }

    private static function generate(): string
    {
        $payload = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < self::PAYLOAD_LENGTH; $i++) {
            $payload .= self::ALPHABET[random_int(0, $max)];
        }

        return self::PREFIX . '-' . implode('-', str_split($payload, 4));
    }

    private static function timestamp(int $timestamp): string
    {
        $driver = Database::connection()->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if ($driver === 'pgsql') {
            return (new DateTimeImmutable('@' . $timestamp))
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:sP');
        }

        return date('Y-m-d H:i:s', $timestamp);
    }

    private static function audit(?int $actorId): void
    {
        try {
            (new ActivityLogRepository())->insert(
                $actorId,
                'recovery.console_token_issued',
                'users',
                $actorId,
                null,
                [],
                (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')
            );
        } catch (Throwable) {
            // Non-fatal.
        }
    }
}
