<?php

declare(strict_types=1);

namespace App\Services\Mail;

/**
 * Resend transactional-mail configuration, read from the environment only.
 *
 * The online deployment is configured from Railway's variable panel; an
 * offline installation simply leaves the variables unset and the dispatcher
 * records messages in the outbox without attempting delivery. No key is ever
 * read from a committed file.
 *
 *   RESEND_API_KEY         re_...            (required to deliver)
 *   RESEND_FROM_EMAIL      NIZAM <no-reply@notify.hadaba.online>
 *   RESEND_REPLY_TO        optional reply address
 *   RESEND_WEBHOOK_SECRET  whsec_...         (delivery events)
 *   APP_PUBLIC_URL         https://hadaba.online (links in e-mails)
 */
final class MailConfiguration
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $fromEmail,
        private readonly string $fromName,
        private readonly ?string $replyTo,
        private readonly string $publicUrl,
        private readonly ?string $webhookSecret,
    ) {
    }

    public static function fromEnvironment(): self
    {
        $env = static function (string $name): ?string {
            $value = getenv($name);
            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        };

        [$name, $address] = self::parseFrom(
            $env('RESEND_FROM_EMAIL') ?? 'NIZAM <no-reply@notify.hadaba.online>'
        );

        $publicUrl = rtrim($env('APP_PUBLIC_URL') ?? 'https://hadaba.online', '/');
        if (preg_match('#^https?://[A-Za-z0-9.\-]+(:\d+)?$#', $publicUrl) !== 1) {
            $publicUrl = 'https://hadaba.online';
        }

        $replyTo = $env('RESEND_REPLY_TO');
        if ($replyTo !== null && filter_var($replyTo, FILTER_VALIDATE_EMAIL) === false) {
            $replyTo = null;
        }

        return new self(
            $env('RESEND_API_KEY') ?? '',
            $address,
            $name,
            $replyTo,
            $publicUrl,
            $env('RESEND_WEBHOOK_SECRET'),
        );
    }

    /**
     * @return array{0:string,1:string} name and address from "Name <addr>" or a bare address
     */
    private static function parseFrom(string $value): array
    {
        if (preg_match('/^\s*(.*?)\s*<\s*([^>]+)\s*>\s*$/', $value, $matches) === 1) {
            return [$matches[1] !== '' ? $matches[1] : 'NIZAM', trim($matches[2])];
        }

        return ['NIZAM', trim($value)];
    }

    public function isEnabled(): bool
    {
        return $this->apiKey !== '' && filter_var($this->fromEmail, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function apiKey(): string
    {
        return $this->apiKey;
    }

    public function fromEmail(): string
    {
        return $this->fromEmail;
    }

    public function fromName(): string
    {
        return $this->fromName;
    }

    public function fromHeader(): string
    {
        return $this->fromName . ' <' . $this->fromEmail . '>';
    }

    public function replyTo(): ?string
    {
        return $this->replyTo;
    }

    public function publicUrl(string $path = ''): string
    {
        return $this->publicUrl . ($path !== '' ? '/' . ltrim($path, '/') : '');
    }

    public function webhookSecret(): ?string
    {
        return $this->webhookSecret;
    }
}
