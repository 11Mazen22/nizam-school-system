<?php

declare(strict_types=1);

/**
 * Minimal SMTP sink used only by tests/email-transport.php.
 *
 * Speaks just enough of RFC 5321 for EmailService's one-message client and
 * writes every accepted message verbatim to the capture file. Never used by
 * the application; it exists so the mail transport can be proven end to end
 * on a machine with no real mail server.
 *
 *   php tests/support/smtp-sink.php <port> <capture-file> [max-messages]
 */

$port = (int) ($argv[1] ?? 0);
$capture = (string) ($argv[2] ?? '');
$max = (int) ($argv[3] ?? 3);
if ($port < 1 || $capture === '') {
    fwrite(STDERR, "usage: smtp-sink.php <port> <capture-file> [max-messages]\n");
    exit(2);
}

$server = @stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $errstr);
if ($server === false) {
    fwrite(STDERR, "smtp-sink: cannot listen: {$errstr} ({$errno})\n");
    exit(3);
}
file_put_contents($capture, '');
fwrite(STDOUT, "listening\n");
fflush(STDOUT);

$accepted = 0;
while ($accepted < $max) {
    $client = @stream_socket_accept($server, 30);
    if ($client === false) {
        break;
    }
    stream_set_timeout($client, 10);
    fwrite($client, "220 sink.example.test ESMTP\r\n");

    $inData = false;
    $message = '';
    $envelope = '';
    while (($line = fgets($client)) !== false) {
        $trimmed = rtrim($line, "\r\n");
        if ($inData) {
            if ($trimmed === '.') {
                $inData = false;
                $accepted++;
                file_put_contents(
                    $capture,
                    "=== message {$accepted} ===\r\n" . $envelope . $message . "\r\n=== end ===\r\n",
                    FILE_APPEND
                );
                $message = '';
                $envelope = '';
                fwrite($client, "250 2.0.0 queued\r\n");
                continue;
            }
            $message .= $line;
            continue;
        }
        $upper = strtoupper($trimmed);
        if (str_starts_with($upper, 'EHLO')) {
            fwrite($client, "250-sink.example.test\r\n250 AUTH LOGIN\r\n");
        } elseif (str_starts_with($upper, 'HELO')) {
            fwrite($client, "250 sink.example.test\r\n");
        } elseif (str_starts_with($upper, 'MAIL FROM') || str_starts_with($upper, 'RCPT TO')) {
            $envelope .= $trimmed . "\r\n";
            fwrite($client, "250 2.1.0 ok\r\n");
        } elseif (str_starts_with($upper, 'RSET')) {
            fwrite($client, "250 2.1.0 ok\r\n");
        } elseif ($upper === 'DATA') {
            $inData = true;
            $message = '';
            fwrite($client, "354 end with <CRLF>.<CRLF>\r\n");
        } elseif ($upper === 'QUIT') {
            fwrite($client, "221 2.0.0 bye\r\n");
            break;
        } elseif ($upper === 'NOOP') {
            fwrite($client, "250 2.0.0 ok\r\n");
        } else {
            fwrite($client, "250 2.0.0 ok\r\n");
        }
    }
    fclose($client);
}
fclose($server);
