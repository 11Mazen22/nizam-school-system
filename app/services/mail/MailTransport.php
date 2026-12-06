<?php

declare(strict_types=1);

namespace App\Services\Mail;

/**
 * One message in, one classified result out. Implementations must never
 * throw for a provider-side failure: the dispatcher stores the result and
 * decides whether to retry.
 */
interface MailTransport
{
    /**
     * @param array<string,string> $headers extra request headers (e.g. Idempotency-Key)
     * @return array{ok:bool, id?:string, category?:string, error?:string}
     */
    public function send(string $to, string $subject, string $html, string $text, array $headers = []): array;
}
