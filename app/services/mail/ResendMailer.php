<?php

declare(strict_types=1);

namespace App\Services\Mail;

/**
 * Resend REST client (POST https://api.resend.com/emails).
 *
 * Kept dependency-free like the rest of the application: cURL is part of
 * every PHP build the project deploys on, and vendor/ stays untouched. The
 * API key travels only in the Authorization header and is never logged; a
 * failure stores a short classified reason, never the provider's full body
 * (which can echo the message content).
 */
final class ResendMailer implements MailTransport
{
    private const ENDPOINT = 'https://api.resend.com/emails';

    public function __construct(private readonly MailConfiguration $config)
    {
    }

    public function send(string $to, string $subject, string $html, string $text, array $headers = []): array
    {
        if (!$this->config->isEnabled()) {
            return ['ok' => false, 'category' => 'not_configured', 'error' => 'Resend is not configured'];
        }
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'category' => 'invalid_recipient', 'error' => 'Recipient address is not valid'];
        }
        if (str_contains($subject, "\r") || str_contains($subject, "\n")) {
            return ['ok' => false, 'category' => 'invalid_subject', 'error' => 'Subject contains a line break'];
        }

        $payload = [
            'from' => $this->config->fromHeader(),
            'to' => [$to],
            'subject' => $subject,
            'html' => $html,
            'text' => $text,
        ];
        $replyTo = $this->config->replyTo();
        if ($replyTo !== null) {
            $payload['reply_to'] = $replyTo;
        }

        $requestHeaders = [
            'Authorization: Bearer ' . $this->config->apiKey(),
            'Content-Type: application/json',
            'Accept: application/json',
        ];
        foreach ($headers as $name => $value) {
            if (preg_match('/^[A-Za-z0-9\-]+$/', $name) === 1 && !str_contains($value, "\r") && !str_contains($value, "\n")) {
                $requestHeaders[] = $name . ': ' . $value;
            }
        }

        $curl = curl_init(self::ENDPOINT);
        if ($curl === false) {
            return ['ok' => false, 'category' => 'client_error', 'error' => 'cURL is unavailable'];
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $requestHeaders,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        if ($response === false) {
            return ['ok' => false, 'category' => 'network_error', 'error' => self::sanitize($curlError)];
        }

        $decoded = json_decode((string) $response, true);
        $messageId = is_array($decoded) && isset($decoded['id']) && is_string($decoded['id']) ? $decoded['id'] : null;
        $message = is_array($decoded) && isset($decoded['message']) && is_string($decoded['message'])
            ? self::sanitize($decoded['message'])
            : '';

        if ($status >= 200 && $status < 300 && $messageId !== null) {
            return ['ok' => true, 'id' => $messageId];
        }

        $category = match (true) {
            $status === 401, $status === 403 => 'unauthorized',
            $status === 422 => 'invalid_request',
            $status === 429 => 'rate_limited',
            $status >= 500 => 'provider_error',
            default => 'provider_error',
        };

        return [
            'ok' => false,
            'category' => $category,
            'error' => $message !== '' ? $message : ('HTTP ' . $status),
        ];
    }

    /** Keeps a provider message within the column length and free of line breaks. */
    private static function sanitize(string $value): string
    {
        $value = str_replace(["\r", "\n"], ' ', $value);
        return mb_substr($value, 0, 240);
    }
}
