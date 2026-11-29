<?php

declare(strict_types=1);

namespace NizamRecovery\Support;

/**
 * Session, CSRF and response helpers.
 *
 * Everything is scoped to one loopback browser session. There is no remember
 * cookie, no token in a URL and no state that survives closing the window.
 */
final class Http
{
    public static function path(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $path = is_string($path) ? $path : '/';

        return $path === '' ? '/' : $path;
    }

    public static function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public static function isPost(): bool
    {
        return self::method() === 'POST';
    }

    public static function clientIp(): string
    {
        // Never trust X-Forwarded-For here: this service is loopback-only and
        // has no proxy, so the socket peer is the truth. A forged header
        // would otherwise hand an attacker a fresh throttle bucket.
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $dir = RC_ROOT . '/storage/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
        }

        session_name('nizam_recovery_center');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => false, // loopback HTTP, never exposed beyond 127.0.0.1
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();
    }

    public static function csrf(): string
    {
        self::startSession();
        if (!isset($_SESSION['rc_csrf']) || !is_string($_SESSION['rc_csrf'])) {
            $_SESSION['rc_csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['rc_csrf'];
    }

    public static function checkCsrf(): bool
    {
        self::startSession();
        $sent = $_POST['_token'] ?? '';
        $known = $_SESSION['rc_csrf'] ?? '';

        return is_string($sent) && is_string($known) && $known !== '' && hash_equals($known, $sent);
    }

    public static function post(string $key, string $default = ''): string
    {
        $value = $_POST[$key] ?? $default;
        return is_string($value) ? $value : $default;
    }

    public static function query(string $key, string $default = ''): string
    {
        $value = $_GET[$key] ?? $default;
        return is_string($value) ? $value : $default;
    }

    /** @param array<string,string> $params */
    public static function redirect(string $path, array $params = []): never
    {
        $url = $path;
        if ($params !== []) {
            $url .= (str_contains($path, '?') ? '&' : '?') . http_build_query($params);
        }
        header('Location: ' . $url, true, 303);
        exit;
    }

    public static function securityHeaders(): void
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Cross-Origin-Opener-Policy: same-origin');
        header(
            "Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self' data:; "
            . "script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'"
        );
    }

    public static function json(int $status, array $data): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
