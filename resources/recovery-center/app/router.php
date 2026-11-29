<?php

declare(strict_types=1);

/**
 * Router for PHP's built-in server.
 *
 * Everything under /assets is a real file and is served as-is; every other
 * request goes to index.php. Keeping the assets check here means the tool
 * never needs mod_rewrite or Apache.
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($path) ? $path : '/';
$file = __DIR__ . $path;

if ($path !== '/' && is_file($file)) {
    return false;
}

require __DIR__ . '/index.php';
