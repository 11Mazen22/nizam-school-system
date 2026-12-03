<?php

declare(strict_types=1);

namespace App\Services;

/**
 * One password policy for every path that sets a password: self-service
 * change, recovery card, assisted reset and the portable console.
 *
 * Deliberately modern and low-friction: length is the control that matters,
 * so there are no forced character classes. A long, ordinary phrase is safe
 * and easy for a school manager to remember. The block list and identity
 * checks stop the handful of passwords staff actually choose.
 */
final class PasswordPolicyService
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

    /**
     * Returns an error code, or null when the password is acceptable.
     *
     * $currentHash is optional. When supplied, reusing the current password
     * is refused; recovery uses it to stop a "new" password that is simply
     * the old one.
     */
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
        if ($currentHash !== null && $currentHash !== '' && PasswordHasher::verify($password, $currentHash)) {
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

    /** Message key for the current locale. */
    public static function message(string $code): string
    {
        return match ($code) {
            self::ERR_TOO_SHORT => __('password.error.too_short', ['min' => self::MIN_LENGTH]),
            self::ERR_TOO_LONG => __('password.error.too_long', ['max' => self::MAX_LENGTH]),
            self::ERR_MISMATCH => __('password.error.mismatch'),
            self::ERR_COMMON => __('password.error.common'),
            self::ERR_IDENTITY => __('password.error.identity'),
            self::ERR_REUSED => __('password.error.reused'),
            self::ERR_WEAK => __('password.error.weak'),
            default => __('password.error.required'),
        };
    }

    /**
     * Case/space/punctuation-insensitive lookup keeps obvious variants such
     * as "Password-123!" from slipping past the list.
     */
    private static function isCommon(string $password): bool
    {
        if (self::$common === null) {
            self::$common = [];
            $path = dirname(__DIR__, 2) . '/resources/security/common-passwords.txt';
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

    /** All one character, or a single ascending/descending run. */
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
        $haystack = searchText($password);
        if ($haystack === '') {
            return false;
        }

        foreach ([$username, $fullName] as $value) {
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            $needle = searchText($value);
            if (mb_strlen($needle, 'UTF-8') >= 3 && str_contains($haystack, $needle)) {
                return true;
            }
            // A full name is stored whole; its parts are what a person is
            // most likely to type ("Ahmed", "Hassan").
            foreach (preg_split('/\s+/u', $needle, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                if (mb_strlen($part, 'UTF-8') >= 3 && str_contains($haystack, $part)) {
                    return true;
                }
            }
        }

        return false;
    }
}
