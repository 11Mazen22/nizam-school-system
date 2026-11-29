<?php

declare(strict_types=1);

namespace NizamRecovery\Support;

use RuntimeException;

/**
 * Reads config/config.php.
 *
 * The file is deliberately a plain PHP array, not JSON: the owner can protect
 * it with NTFS permissions and a PHP array cannot be fetched over the local
 * web server because it lives outside the document root (app/).
 */
final class Config
{
    /** @param array<string,mixed> $data */
    private function __construct(private readonly array $data, private readonly bool $loaded)
    {
    }

    public static function load(): self
    {
        $path = RC_ROOT . '/config/config.php';
        if (!is_file($path)) {
            return new self([], false);
        }

        $data = require $path;
        if (!is_array($data)) {
            throw new RuntimeException('config/config.php must return an array');
        }

        return new self($data, true);
    }

    /** Build a config from an array without writing a file (setup/test). */
    public static function fromArray(array $data): self
    {
        return new self($data, true);
    }

    public function isConfigured(): bool
    {
        return $this->loaded
            && (string) $this->get('db.database', '') !== ''
            && (string) $this->get('db.username', '') !== '';
    }

    /** @return array<string,mixed> */
    public function all(): array
    {
        return $this->data;
    }

    public function get(string $path, mixed $default = null): mixed
    {
        $value = $this->data;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public function string(string $path, string $default = ''): string
    {
        $value = $this->get($path, $default);
        return is_scalar($value) ? (string) $value : $default;
    }

    public function int(string $path, int $default): int
    {
        $value = $this->get($path, $default);
        return is_numeric($value) ? (int) $value : $default;
    }

    /** @return list<string> */
    public function list(string $path): array
    {
        $value = $this->get($path, []);
        if (!is_array($value)) {
            return [];
        }
        return array_values(array_filter(array_map(
            static fn (mixed $item): string => is_scalar($item) ? trim((string) $item) : '',
            $value
        ), static fn (string $item): bool => $item !== ''));
    }

    public static function hostIsLoopback(string $host): bool
    {
        if ($host === '') {
            // PHP's built-in server always sets Host; an empty header is a
            // hand-written HTTP/1.0 request and is not the manager's browser.
            return false;
        }
        $name = strtolower(trim(explode(':', $host)[0], '[]'));

        return in_array($name, ['127.0.0.1', 'localhost', '::1'], true);
    }
}
