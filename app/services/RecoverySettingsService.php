<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SettingsRepository;
use Throwable;

/**
 * School-facing recovery identity: the site code printed on a Recovery Card
 * and the support contact shown when self-service is impossible.
 *
 * The site code is not a secret. It is a stable, installation-specific
 * string a manager can compare between the printed card and the live page;
 * if a look-alike page shows a different code, they stop. It is generated
 * once, then never silently rotated, because rotating it would invalidate
 * every card already in a drawer.
 */
final class RecoverySettingsService
{
    public const SITE_CODE_KEY = 'security.recovery_site_code';
    public const SUPPORT_PHONE_KEY = 'security.recovery_support_phone';
    public const SUPPORT_EMAIL_KEY = 'security.recovery_support_email';

    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** Never empty, even before the settings table exists. */
    public static function siteCode(): string
    {
        try {
            $value = (string) (SettingsService::get(self::SITE_CODE_KEY, '') ?? '');
            if ($value !== '') {
                return $value;
            }

            $generated = self::generateSiteCode();
            (new SettingsRepository())->setIfAbsent(self::SITE_CODE_KEY, $generated, 'string');

            $stored = (string) (SettingsService::get(self::SITE_CODE_KEY, '') ?? '');
            return $stored !== '' ? $stored : $generated;
        } catch (Throwable) {
            // Setup has not written settings yet (or the database is down).
            // A recovery page still has to render something stable enough to
            // compare; the caller also shows a support contact.
            return 'NIZAM';
        }
    }

    public static function supportPhone(): string
    {
        try {
            return trim((string) (SettingsService::get(self::SUPPORT_PHONE_KEY, '') ?? ''));
        } catch (Throwable) {
            return '';
        }
    }

    public static function supportEmail(): string
    {
        try {
            return trim((string) (SettingsService::get(self::SUPPORT_EMAIL_KEY, '') ?? ''));
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Absolute /recover URL for a printed card. Falls back to the relative
     * path in a CLI context (the console kit generator supplies its own).
     */
    public static function recoverUrl(): string
    {
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return '/recover';
        }
        $isHttps = (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off')
            || ($_SERVER['SERVER_PORT'] ?? '') === '443'
            || strcasecmp((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''), 'https') === 0;

        return ($isHttps ? 'https://' : 'http://') . $host . '/recover';
    }

    private static function generateSiteCode(): string
    {
        $raw = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < 6; $i++) {
            $raw .= self::ALPHABET[random_int(0, $max)];
        }

        return 'NZM-' . substr($raw, 0, 3) . '-' . substr($raw, 3, 3);
    }
}
