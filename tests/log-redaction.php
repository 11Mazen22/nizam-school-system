<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-R.2 -- structured logging without secrets.
 *
 * The logger writes the context it is given, so it must scrub credentials
 * before they reach disk. This provokes a real write and then reads the file
 * back: the secret never appears, the marker does, and ordinary context
 * survives.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Logger;

$passed = 0;
$failed = 0;

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");

        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . ")\n");
}

fwrite(STDOUT, "Log redaction (REQ-R.2)\n");
fwrite(STDOUT, str_repeat('=', 60) . "\n");

$secret = 'S3cr3t-' . bin2hex(random_bytes(6));
$token = 'tok_' . bin2hex(random_bytes(10));
$cookie = 'sid_' . bin2hex(random_bytes(10));

Logger::error('Login failed password=' . $secret . ' for user', [
    'password' => $secret,
    'token' => $token,
    'authorization' => 'Bearer ' . $token,
    'nested' => [
        'api_key' => $secret,
        'cookie' => $cookie,
        'safe' => 'keep me',
    ],
    'username' => 'visible-user',
    'attempts' => 3,
]);

$path = dataPath() . '/storage/logs/' . date('Y-m-d') . '.log';
check(is_file($path), 'The daily log file was written');
$contents = is_file($path) ? (string) file_get_contents($path) : '';

check(!str_contains($contents, $secret), 'The password value never reaches the log file');
check(!str_contains($contents, $token), 'The bearer token never reaches the log file');
check(!str_contains($contents, $cookie), 'The session cookie value never reaches the log file');
check(substr_count($contents, '[redacted]') >= 5, 'Each secret slot carries the redaction marker');
check(str_contains($contents, 'visible-user'), 'Non-secret context is preserved');
check(str_contains($contents, 'keep me'), 'Nested non-secret context is preserved');

// The helpers are also usable without writing a line.
$clean = Logger::redactContext([
    'Password' => 'x',
    'db_password' => 'y',
    'X-Api-Key' => 'z',
    'user' => ['name' => 'n', 'secret_key' => 'q'],
]);
check($clean['Password'] === '[redacted]' && $clean['db_password'] === '[redacted]'
    && $clean['X-Api-Key'] === '[redacted]' && $clean['user']['secret_key'] === '[redacted]',
    'Sensitive keys are matched case-insensitively and nested');
check($clean['user']['name'] === 'n', 'Ordinary nested values survive redaction');

check(Logger::redactMessage('password=abc token: def') === 'password=[redacted] token=[redacted]',
    'Inline credential assignments are removed from messages');
$bearer = Logger::redactMessage('Authorization: Bearer abc.def.ghi');
check(!str_contains($bearer, 'abc.def.ghi') && str_contains($bearer, '[redacted]'),
    'Bearer tokens are removed from messages');
check(Logger::redactMessage('A normal sentence') === 'A normal sentence',
    'A message with no secret is untouched');

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "Log redaction: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
