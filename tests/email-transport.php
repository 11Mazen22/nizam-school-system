<?php

declare(strict_types=1);

/**
 * REQ-31 -- the notification transport really speaks SMTP.
 *
 * The online deployment has no MTA, so EmailService carries its own minimal
 * SMTP client. Nothing exercised it before: the application tests only ever
 * looked at how a notification is *composed*. This suite starts a local SMTP
 * sink (tests/support/smtp-sink.php), points the service at it through the
 * same environment variables Railway sets, and checks the bytes that arrive:
 * envelope, encoded subject, HTML/plain parts, UTF-8 Arabic and RFC 5321
 * dot-stuffing. It also proves an unreachable server returns false instead of
 * throwing into the request that triggered the notification.
 *
 * A green run proves the transport. It does not prove delivery to a real
 * mailbox: that needs SMTP credentials, which are supplied per installation.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Services\EmailService;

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
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail !== '' ? " -- {$detail}" : '') . "\n");
}

/** Pick a port nothing is listening on right now. */
function freePort(): int
{
    for ($attempt = 0; $attempt < 20; $attempt++) {
        $port = random_int(25260, 25360);
        $probe = @stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $errstr);
        if ($probe !== false) {
            fclose($probe);

            return $port;
        }
    }
    throw new RuntimeException('no free port');
}

$capture = sys_get_temp_dir() . '/nizam-smtp-' . bin2hex(random_bytes(4)) . '.txt';
$port = freePort();
$command = [PHP_BINARY, $root . '/tests/support/smtp-sink.php', (string) $port, $capture, '3'];
$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
if (!is_resource($process)) {
    fwrite(STDERR, "cannot start the SMTP sink\n");
    exit(2);
}

$ready = false;
$deadline = microtime(true) + 5.0;
stream_set_blocking($pipes[1], false);
$banner = '';
while (microtime(true) < $deadline) {
    $chunk = (string) fread($pipes[1], 1024);
    if ($chunk !== '') {
        $banner .= $chunk;
        if (str_contains($banner, 'listening')) {
            $ready = true;
            break;
        }
    }
    usleep(50_000);
}
check($ready, 'The SMTP sink is listening');

$sink = static function () use ($pipes, $process, $capture): string {
    proc_terminate($process);
    foreach ($pipes as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    proc_close($process);

    return (string) @file_get_contents($capture);
};

putenv('SMTP_HOST=127.0.0.1');
putenv('SMTP_PORT=' . $port);
putenv('SMTP_ENCRYPTION=none');
putenv('SMTP_USER');
putenv('SMTP_PASSWORD');
putenv('MAIL_FROM_ADDRESS=notifications@nizam.test');

$service = new EmailService();

$htmlBody = '<p>السلام عليكم</p>' . "\n" . '.hidden-leading-dot' . "\n" . '<p>Report ready.</p>';
$sent = $service->send('guardian@example.test', 'تقرير الطالب جاهز', $htmlBody, true);
check($sent, 'A configured transport reports success');

$plain = $service->send('staff@example.test', 'Plain notice', "Line one\n.leading dot", false);
check($plain, 'A second message on a plain-text part is delivered');

usleep(300_000);
$captured = $sink();

check(str_contains($captured, '=== message 1 ==='), 'The sink accepted the first message');
check(str_contains(strtoupper($captured), 'MAIL FROM:<NOTIFICATIONS@NIZAM.TEST>'), 'The envelope sender is the configured from-address');
check(str_contains($captured, 'RCPT TO:<guardian@example.test>'), 'The envelope recipient is the requested address');
check(str_contains($captured, 'Content-Type: text/html; charset=UTF-8'), 'The HTML message is typed as UTF-8 HTML');

$subjectEncoded = static function (string $capture, int $message): ?string {
    preg_match_all('/^Subject: (.+)$/m', $capture, $matches);
    $line = trim((string) ($matches[1][$message - 1] ?? ''));
    if (preg_match('/^=\?UTF-8\?B\?(.+)\?=$/i', $line, $encoded) === 1) {
        return (string) base64_decode($encoded[1], true);
    }

    return $line;
};
check($subjectEncoded($captured, 1) === 'تقرير الطالب جاهز', 'The Arabic subject survives MIME encoding');

check(str_contains($captured, 'السلام عليكم'), 'Arabic body text arrives intact');
check(preg_match('/^\.\.hidden-leading-dot$/m', $captured) === 1, 'A body line starting with a dot is dot-stuffed');
check(str_contains($captured, 'Content-Type: text/plain; charset=UTF-8'), 'The plain-text message is typed as text/plain');
check(preg_match('/^\.\.leading dot\r?$/m', $captured) === 1, 'The plain-text dot line is dot-stuffed too');

// An unreachable server must not throw: the notification is best-effort.
putenv('SMTP_PORT=1');
$broken = new EmailService();
$result = $broken->send('nobody@example.test', 'should fail', 'body', false);
check($result === false, 'An unreachable SMTP server returns false instead of throwing');

// With no transport configured at all, the delivery test must be honest: the
// best-effort send() treats "disabled" as a no-op success, but the scheduler's
// test endpoint reports what a person would be told.
putenv('SMTP_HOST');
putenv('SMTP_PORT');
putenv('SMTP_ENCRYPTION');
putenv('SMTP_USER');
putenv('SMTP_PASSWORD');
putenv('MAIL_FROM_ADDRESS=noreply@school.local');
$disabled = new EmailService();
check($disabled->isEnabled() === false, 'No configured transport reports email disabled');
check(
    (new App\Services\NotificationService())->sendTestNotification('probe@example.test') === false,
    'The delivery test reports failure when email is disabled'
);

@unlink($capture);

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
