<?php

declare(strict_types=1);

namespace App;

/**
 * Nizam -- minimal file logger (§C: "storage/logs", §Q: application errors
 * are logged, never shown raw to the user). One file per day, plain text,
 * newest line last -- deliberately not a logging library: a single
 * offline-only install has no need for log rotation policies, multiple
 * handlers, or PSR-3 abstraction it will never swap out.
 */
final class Logger
{
    private static function path(): string
    {
        $dir = dataPath() . '/storage/logs';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir . '/' . date('Y-m-d') . '.log';
    }

    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    private static function write(string $level, string $message, array $context): void
    {
        $line = sprintf(
            '[%s] %s: %s %s%s',
            date('Y-m-d H:i:s'),
            $level,
            self::redactMessage($message),
            empty($context) ? '' : json_encode(self::redactContext($context), JSON_UNESCAPED_UNICODE),
            PHP_EOL
        );
        // Never let a logging failure itself become a fatal error.
        @file_put_contents(self::path(), $line, FILE_APPEND | LOCK_EX);

        // Found live: storage/logs/*.log sits on the online deployment's
        // ephemeral container disk -- invisible to the platform's own log
        // capture (which only sees stdout/stderr) and gone on the next
        // restart or redeploy, so a real production error left literally no
        // trace anywhere reachable. error_log() reaches Apache's own error
        // stream, which the platform DOES capture -- harmless extra output
        // on the offline/Windows target, where the file already suffices.
        error_log(trim($line));
    }

    /** Keys whose value must never reach a log file. */
    private const SECRET_KEY = '/(pass(?:word|wd)?|pwd|secret|token|api[_-]?key|authorization|cookie|csrf|session[_-]?id)/i';

    /**
     * Recursively replace secret values with a marker. A structure can be
     * nested (a service may log a request snapshot), so the walk is deep.
     *
     * @param array<mixed> $context
     * @return array<mixed>
     */
    public static function redactContext(array $context): array
    {
        $clean = [];
        foreach ($context as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY, $key) === 1) {
                $clean[$key] = '[redacted]';
                continue;
            }
            if (is_array($value)) {
                $clean[$key] = self::redactContext($value);
                continue;
            }
            if (is_object($value)) {
                $clean[$key] = '[object ' . $value::class . ']';
                continue;
            }
            $clean[$key] = is_string($value) ? self::redactMessage($value) : $value;
        }

        return $clean;
    }

    /** Remove inline `password=...`, `token: ...` and `Bearer ...` fragments. */
    public static function redactMessage(string $message): string
    {
        $message = preg_replace('/(Bearer)\s+[A-Za-z0-9._~+\/=-]+/i', '$1 [redacted]', $message) ?? $message;

        return preg_replace(
            '/(pass(?:word|wd)?|pwd|secret|token|api[_-]?key|authorization|csrf)\s*[=:]\s*([^\s,;&"\']+)/i',
            '$1=[redacted]',
            $message
        ) ?? $message;
    }
}
