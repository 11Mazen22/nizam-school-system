<?php

declare(strict_types=1);

namespace NizamRecovery\UI;

use NizamRecovery\Support\Config;
use NizamRecovery\Support\Lang;

/**
 * Server-rendered pages. No framework and no inline script, so the CSP can
 * stay at script-src 'self' and the whole tool remains a folder of PHP files.
 */
final class View
{
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function asset(string $path): string
    {
        return '/assets/' . ltrim($path, '/') . '?v=' . rawurlencode(RC_VERSION);
    }

    /** @param array<string,string> $params */
    public static function url(string $path, array $params = []): string
    {
        if ($params === []) {
            return $path;
        }

        return $path . (str_contains($path, '?') ? '&' : '?') . http_build_query($params);
    }

    /** @param array<string,mixed> $data */
    public static function page(string $template, array $data = [], int $status = 200, string $bodyClass = ''): void
    {
        http_response_code($status);
        $config = $data['config'] ?? null;
        $data['content'] = (static function () use ($template, $data): string {
            ob_start();
            extract($data, EXTR_SKIP);
            require RC_APP . '/UI/pages/' . $template . '.php';
            return (string) ob_get_clean();
        })();
        $data['bodyClass'] = $bodyClass;
        $data['config'] = $config;
        extract($data, EXTR_SKIP);
        require RC_APP . '/UI/layout.php';
    }

    public static function icon(string $name, string $class = ''): string
    {
        $paths = [
            'shield' => '<path d="M12 3 4.5 6v5.4c0 4.4 3.1 8.2 7.5 9.6 4.4-1.4 7.5-5.2 7.5-9.6V6L12 3Z"/><path d="m8.7 12 2.2 2.2 4.4-4.5"/>',
            'user' => '<circle cx="12" cy="8" r="3.6"/><path d="M4.8 20a7.2 7.2 0 0 1 14.4 0"/>',
            'lock' => '<rect x="4.5" y="10" width="15" height="10.5" rx="2.2"/><path d="M8 10V7.4a4 4 0 0 1 8 0V10"/><path d="M12 14.2v2.6"/>',
            'key' => '<circle cx="8" cy="12" r="3.4"/><path d="M11.4 12H21M17.5 12v3M20 12v2.4"/>',
            'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.6 9.3a2.5 2.5 0 1 1 3.9 2.1c-.9.6-1.5 1.2-1.5 2.3"/><path d="M12 17.2h.01"/>',
            'printer' => '<path d="M7 9V3.8h10V9"/><rect x="4" y="9" width="16" height="7.2" rx="1.8"/><path d="M7 14h10v6.2H7z"/>',
            'copy' => '<rect x="8.5" y="8.5" width="11" height="12" rx="2"/><path d="M15.5 8.5V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h2.5"/>',
            'check' => '<path d="m4.8 12.6 4.4 4.4L19.2 7"/>',
            'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="m8 12.3 2.7 2.7 5.3-5.5"/>',
            'alert' => '<path d="M12 3.6 2.8 20h18.4L12 3.6Z"/><path d="M12 9.4v4.4"/><path d="M12 17.1h.01"/>',
            'x-circle' => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
            'server-off' => '<rect x="3.5" y="4" width="17" height="6.4" rx="1.6"/><rect x="3.5" y="13.6" width="17" height="6.4" rx="1.6"/><path d="M7 7.2h.01M7 16.8h.01"/><path d="m3 3 18 18"/>',
            'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3.6 9.6h16.8M3.6 14.4h16.8"/><path d="M12 3c2.4 2.5 3.6 5.5 3.6 9s-1.2 6.5-3.6 9c-2.4-2.5-3.6-5.5-3.6-9S9.6 5.5 12 3Z"/>',
            'phone' => '<path d="M6.2 3.8h3l1.4 4-2 1.4a12 12 0 0 0 6.2 6.2l1.4-2 4 1.4v3a2 2 0 0 1-2.2 2A17.4 17.4 0 0 1 4.2 6a2 2 0 0 1 2-2.2Z"/>',
            'mail' => '<rect x="3" y="5" width="18" height="14" rx="2.2"/><path d="m4 6.5 8 6 8-6"/>',
            'arrow' => Lang::isRtl()
                ? '<path d="M19 12H5M11 6l-6 6 6 6"/>'
                : '<path d="M5 12h14M13 6l6 6-6 6"/>',
            'chevron' => Lang::isRtl()
                ? '<path d="m14 6-6 6 6 6"/>'
                : '<path d="m10 6 6 6-6 6"/>',
            'home' => '<path d="m3.5 10.5 8.5-7 8.5 7"/><path d="M5.5 9.5v10h13v-10"/><path d="M10 19.5v-5h4v5"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.4l3.4 2"/>',
        ];
        $path = $paths[$name] ?? $paths['help'];
        $classAttr = $class !== '' ? ' ' . self::e($class) : '';

        return '<svg class="icon' . $classAttr . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
            . 'stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" '
            . 'focusable="false">' . $path . '</svg>';
    }

    /** @param array{title:string,lead:string} $error */
    public static function error(string $title, string $lead, Config $config, array $actions = [], string $icon = 'alert'): void
    {
        self::page('error', [
            'config' => $config,
            'title' => $title,
            'lead' => $lead,
            'actions' => $actions,
            'icon' => $icon,
        ], 200, 'is-centered');
    }
}
