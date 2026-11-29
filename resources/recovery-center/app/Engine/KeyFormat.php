<?php

declare(strict_types=1);

namespace NizamRecovery\Engine;

/**
 * The printed Recovery Card format.
 *
 * This class is intentionally duplicated from the application's
 * App\Services\RecoveryKeyService so the standalone tool can run with no
 * project files at all. tests/run.php and tests/recovery-center.php assert
 * that both implementations accept and reject exactly the same strings, so a
 * card printed by the site works in this tool and vice versa.
 *
 * Format: NZM-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-C
 *   NZM    fixed product tag
 *   XXXX   28 Crockford-base32 payload characters (140 random bits)
 *   C      one checksum character
 */
final class KeyFormat
{
    /** Crockford-style base32: no I, L, O or U. */
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    public const PREFIX = 'NZM';
    public const PAYLOAD_LENGTH = 28;

    public static function normalize(string $key): string
    {
        $key = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $key));

        return strtr($key, ['O' => '0', 'I' => '1', 'L' => '1', 'U' => 'V']);
    }

    public static function isWellFormed(string $normalized): bool
    {
        $length = strlen(self::PREFIX) + self::PAYLOAD_LENGTH + 1;
        if (strlen($normalized) !== $length || !str_starts_with($normalized, self::PREFIX)) {
            return false;
        }
        $payload = substr($normalized, strlen(self::PREFIX), self::PAYLOAD_LENGTH);
        if (strspn($payload, self::ALPHABET) !== self::PAYLOAD_LENGTH) {
            return false;
        }

        return self::checksum($payload) === substr($normalized, -1);
    }

    public static function format(string $normalized): string
    {
        $payload = substr($normalized, strlen(self::PREFIX), self::PAYLOAD_LENGTH);
        $groups = str_split($payload, 4);

        return self::PREFIX . '-' . implode('-', $groups) . '-' . substr($normalized, -1);
    }

    public static function generate(): string
    {
        $payload = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < self::PAYLOAD_LENGTH; $i++) {
            $payload .= self::ALPHABET[random_int(0, $max)];
        }

        return self::format(self::PREFIX . $payload . self::checksum($payload));
    }

    public static function prefix(string $normalized): string
    {
        return 'NZM-' . substr($normalized, strlen(self::PREFIX), 4);
    }

    private static function checksum(string $payload): string
    {
        $sum = 0;
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0, $length = strlen($payload); $i < $length; $i++) {
            $sum += (int) strpos(self::ALPHABET, $payload[$i]);
        }

        return self::ALPHABET[$sum % ($max + 1)];
    }
}
