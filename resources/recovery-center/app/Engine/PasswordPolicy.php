<?php

declare(strict_types=1);

namespace NizamRecovery\Engine;

/**
 * The same password rules the application uses, implemented locally so the
 * standalone tool does not need the project's source tree.
 *
 * Length is the control that matters; there are no forced character classes.
 * The block list and identity checks stop the handful of passwords staff
 * actually choose.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 12;
    public const MAX_LENGTH = 200;

    public const ERR_REQUIRED = 'password_required';
    public const ERR_TOO_SHORT = 'password_too_short';
    public const ERR_TOO_LONG = 'password_too_long';
    public const ERR_MISMATCH = 'password_mismatch';
    public const ERR_COMMON = 'password_common';
    public const ERR_IDENTITY = 'password_identity';
    public const ERR_REUSED = 'password_reused';
    public const ERR_WEAK = 'password_weak';

    /** @var array<string,true>|null */
    private static ?array $common = null;

    public static function validate(
        string $password,
        string $confirm = '',
        ?string $username = null,
        ?string $fullName = null,
        ?string $currentHash = null
    ): ?string {
        if ($password === '') {
            return self::ERR_REQUIRED;
        }
        if (mb_strlen($password, 'UTF-8') < self::MIN_LENGTH) {
            return self::ERR_TOO_SHORT;
        }
        if (mb_strlen($password, 'UTF-8') > self::MAX_LENGTH) {
            return self::ERR_TOO_LONG;
        }
        if ($confirm !== '' && !hash_equals($password, $confirm)) {
            return self::ERR_MISMATCH;
        }
        if ($currentHash !== null && $currentHash !== '' && password_verify($password, $currentHash)) {
            return self::ERR_REUSED;
        }
        if (self::isCommon($password)) {
            return self::ERR_COMMON;
        }
        if (self::isWeakShape($password)) {
            return self::ERR_WEAK;
        }
        if (self::containsIdentity($password, $username, $fullName)) {
            return self::ERR_IDENTITY;
        }

        return null;
    }

    private static function isCommon(string $password): bool
    {
        if (self::$common === null) {
            self::$common = [];
            $path = RC_APP . '/data/common-passwords.txt';
            if (is_file($path)) {
                foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                    $line = trim($line);
                    if ($line !== '') {
                        self::$common[self::fold($line)] = true;
                    }
                }
            }
        }

        return isset(self::$common[self::fold($password)]);
    }

    private static function fold(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');

        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $value);
    }

    private static function isWeakShape(string $password): bool
    {
        $characters = preg_split('//u', $password, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($characters === []) {
            return true;
        }
        if (count(array_unique($characters)) === 1) {
            return true;
        }

        $ascending = true;
        $descending = true;
        for ($i = 1, $count = count($characters); $i < $count; $i++) {
            $delta = mb_ord($characters[$i], 'UTF-8') - mb_ord($characters[$i - 1], 'UTF-8');
            $ascending = $ascending && $delta === 1;
            $descending = $descending && $delta === -1;
        }

        return $ascending || $descending;
    }

    private static function containsIdentity(string $password, ?string $username, ?string $fullName): bool
    {
        $haystack = self::searchText($password);
        if ($haystack === '') {
            return false;
        }

        foreach ([$username, $fullName] as $value) {
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            $needle = self::searchText($value);
            if (mb_strlen($needle, 'UTF-8') >= 3 && str_contains($haystack, $needle)) {
                return true;
            }
            foreach (preg_split('/\s+/u', $needle, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                if (mb_strlen($part, 'UTF-8') >= 3 && str_contains($haystack, $part)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Case-, diacritic- and Arabic-digit-insensitive. A password is not
     * rejected because it contains a name with a different hamza form.
     */
    public static function searchText(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value), 'UTF-8');
        $value = (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $value);

        $map = [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
            'ى' => 'ي', 'ئ' => 'ي', 'ؤ' => 'و', 'ة' => 'ه',
            'گ' => 'ك', 'پ' => 'ب', 'چ' => 'ج', 'ڤ' => 'ف',
        ];
        for ($i = 0; $i <= 9; $i++) {
            $map[mb_chr(0x0660 + $i, 'UTF-8')] = (string) $i;
            $map[mb_chr(0x06F0 + $i, 'UTF-8')] = (string) $i;
        }
        $value = strtr($value, $map);

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
