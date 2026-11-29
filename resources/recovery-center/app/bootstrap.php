<?php

declare(strict_types=1);

/**
 * Nizam Admin Recovery Center -- bootstrap.
 *
 * This file is the whole runtime contract of the standalone tool: a PHP 8.1+
 * binary, this folder, and a config/config.php that points at the school
 * database. It never reads the main application's source tree, autoloader or
 * vendor directory.
 */

use NizamRecovery\Support\Config;

define('RC_ROOT', dirname(__DIR__));
define('RC_APP', __DIR__);
define('RC_VERSION', trim((string) @file_get_contents(RC_ROOT . '/VERSION')) ?: '1.0.0');

/**
 * Translation helper. Kept as a free function because half the UI is plain
 * PHP templates and `__rc('...')` reads better there than a static call.
 *
 * @param array<string,string|int> $vars
 */
function __rc(string $key, array $vars = []): string
{
    return \NizamRecovery\Support\Lang::t($key, $vars);
}

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'NizamRecovery\\')) {
        return;
    }
    $relative = substr($class, strlen('NizamRecovery\\'));
    $path = RC_APP . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

// The tool must always answer with a readable page. A stack trace or a SQL
// fragment on screen would leak schema details to whoever is at the keyboard.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
$logDir = RC_ROOT . '/storage';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0775, true);
}
ini_set('error_log', $logDir . '/recovery-center.log');

date_default_timezone_set('Africa/Cairo');

$GLOBALS['rc_config'] = Config::load();

/** @return Config */
function rc_config(): Config
{
    return $GLOBALS['rc_config'];
}

// A local-only service: refuse a request whose Host header is not a loopback
// name, which closes the DNS-rebinding hole that would otherwise let a remote
// page talk to this server through the manager's browser. CLI tools have no
// Host header and are already running as the signed-in Windows user.
if (PHP_SAPI !== 'cli' && !Config::hostIsLoopback($_SERVER['HTTP_HOST'] ?? '')) {
    http_response_code(421);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Misdirected request\n";
    exit;
}
