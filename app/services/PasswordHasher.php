<?php

declare(strict_types=1);

namespace App\Services;

/**
 * One place that hashes every password and every password-like secret.
 *
 * Nizam targets Argon2id wherever the PHP build supports it (PHP 7.2+ with
 * libargon2, which every supported runtime has) and falls back to bcrypt on a
 * build that does not. Both are accepted on verification, so an installation
 * upgraded from an older release keeps working: a successful sign-in rehashes
 * the stored value to the current algorithm, which is the standard way to
 * migrate a password store without asking anyone to change their password.
 *
 * The dummy hash lets authentication spend the same work when no account row
 * exists, so an unknown username is not distinguishable from a wrong password
 * by response time.
 */
final class PasswordHasher
{
    private const DUMMY_ARGON2ID =
        '$argon2id$v=19$m=65536,t=4,p=1$eG04aElRUDM1UURNUGdtSA$74BJQ4v80jkiViJqHnlPDofPlAEqKAH8rtWe7QfBsL8';

    private const DUMMY_BCRYPT =
        '$2y$10$B.SHslrJtargRrLPpLjStOMLxoCa7Dc26ccDsiamW14pCj4L2pBZ.';

    /** The algorithm this build should write new hashes with. */
    public static function algorithm(): string
    {
        if (defined('PASSWORD_ARGON2ID') && in_array(PASSWORD_ARGON2ID, password_algos(), true)) {
            return PASSWORD_ARGON2ID;
        }

        return PASSWORD_BCRYPT;
    }

    public static function algorithmName(): string
    {
        return self::algorithm() === PASSWORD_ARGON2ID ? 'argon2id' : 'bcrypt';
    }

    public static function hash(string $password): string
    {
        return password_hash($password, self::algorithm());
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, self::algorithm());
    }

    /**
     * Burn the same work a real verification would take when there is no
     * account row to check. Call this instead of returning early on an
     * unknown username.
     */
    public static function burnDummyVerification(string $password): void
    {
        $dummy = self::algorithm() === PASSWORD_ARGON2ID ? self::DUMMY_ARGON2ID : self::DUMMY_BCRYPT;
        password_verify($password, $dummy);
    }

    /** True when a stored value is one of the supported one-way formats. */
    public static function looksHashed(string $hash): bool
    {
        return password_get_info($hash)['algo'] !== null
            && password_get_info($hash)['algo'] !== 0;
    }
}
