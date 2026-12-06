<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Request;
use App\Services\Mail\ResendWebhookService;

/**
 * Resend delivery events. Unauthenticated route by design, but every request
 * is authenticated by the Svix signature over the raw body before it can
 * touch the outbox.
 */
final class ResendWebhookController extends Controller
{
    public function handle(Request $request): void
    {
        $payload = (string) file_get_contents('php://input');
        $result = (new ResendWebhookService())->handle($payload, [
            'svix-id' => (string) ($request->header('svix-id') ?? ''),
            'svix-timestamp' => (string) ($request->header('svix-timestamp') ?? ''),
            'svix-signature' => (string) ($request->header('svix-signature') ?? ''),
        ]);

        http_response_code($result['status']);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo $result['body'];
    }
}
