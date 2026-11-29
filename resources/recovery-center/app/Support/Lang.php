<?php

declare(strict_types=1);

namespace NizamRecovery\Support;

/**
 * Arabic is the default; English is available for a technician who is helping
 * over the phone. The choice lives in the session only, so the next person to
 * open the tool gets Arabic again.
 */
final class Lang
{
    /** @var array<string,string>|null */
    private static ?array $strings = null;
    private static string $locale = 'ar';

    public static function boot(): void
    {
        Http::startSession();
        $requested = Http::query('lang');
        if ($requested === 'ar' || $requested === 'en') {
            $_SESSION['rc_lang'] = $requested;
        }
        $stored = $_SESSION['rc_lang'] ?? null;
        self::$locale = in_array($stored, ['ar', 'en'], true) ? $stored : 'ar';
        self::load();
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    public static function dir(): string
    {
        return self::$locale === 'ar' ? 'rtl' : 'ltr';
    }

    public static function isRtl(): bool
    {
        return self::$locale === 'ar';
    }

    /** @param array<string,string|int> $vars */
    public static function t(string $key, array $vars = []): string
    {
        if (self::$strings === null) {
            self::load();
        }
        $text = self::$strings[$key] ?? $key;
        foreach ($vars as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }

        return $text;
    }

    private static function load(): void
    {
        $file = RC_APP . '/lang/' . self::$locale . '.php';
        $strings = is_file($file) ? require $file : [];
        self::$strings = is_array($strings) ? $strings : [];
    }
}
