<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Database;
use PDO;

/**
 * Resend delivery webhook (Svix-signed).
 *
 * Resend reports what happened after the API accepted a message: delivered,
 * bounced, complained or failed. Those events are matched to the outbox row
 * by provider message id, so a bounced reset link becomes visible in the
 * audit trail instead of silently looking "sent".
 *
 * Verification follows Svix's scheme: base64(HMAC-SHA256(secret, id.timestamp.body))
 * compared against any "v1,<signature>" entry, with a five-minute timestamp
 * window to stop replays. An unset secret answers 503, never 200 -- an
 * unauthenticated caller must not be able to change delivery state.
 */
final class ResendWebhookService
{
    private const TOLERANCE_SECONDS = 300;

    public function __construct(
        private readonly ?PDO $db = null,
        private readonly ?MailConfiguration $config = null,
    ) {
    }

    /**
     * @param array<string,string> $headers lowercase svix-id / svix-timestamp / svix-signature
     * @return array{status:int, body:string}
     */
    public function handle(string $payload, array $headers): array
    {
        $configuration = $this->config ?? MailConfiguration::fromEnvironment();
        $secret = $configuration->webhookSecret();
        if ($secret === null) {
            return ['status' => 503, 'body' => '{"error":"webhook not configured"}'];
        }

        if (!$this->verify($secret, $payload, $headers)) {
            return ['status' => 401, 'body' => '{"error":"invalid signature"}'];
        }

        $event = json_decode($payload, true);
        if (!is_array($event)) {
            return ['status' => 400, 'body' => '{"error":"invalid payload"}'];
        }

        $type = is_string($event['type'] ?? null) ? $event['type'] : '';
        $data = is_array($event['data'] ?? null) ? $event['data'] : [];
        $messageId = is_string($data['email_id'] ?? null) ? $data['email_id'] : '';
        if ($messageId === '') {
            return ['status' => 200, 'body' => '{"status":"ignored"}'];
        }

        $pdo = $this->db ?? Database::connection();
        $now = date('Y-m-d H:i:s');

        if ($type === 'email.delivered') {
            $stmt = $pdo->prepare(
                "UPDATE email_outbox SET status = 'sent', failure_category = NULL, last_error = NULL,
                        sent_at = COALESCE(sent_at, :now)
                  WHERE provider_message_id = :message"
            );
            $stmt->execute(['now' => $now, 'message' => $messageId]);

            return ['status' => 200, 'body' => '{"status":"recorded"}'];
        }

        $category = match ($type) {
            'email.bounced' => 'bounced',
            'email.complained' => 'complained',
            'email.failed' => 'provider_failed',
            'email.delivery_delayed' => 'delayed',
            default => null,
        };
        if ($category === null) {
            return ['status' => 200, 'body' => '{"status":"ignored"}'];
        }

        // A bounce/complaint can arrive after the API accepted the message, so a
        // terminal event is allowed to move "sent" to "failed". A delay report
        // only concerns messages still waiting to be retried.
        $terminal = $category !== 'delayed';
        $sql = 'UPDATE email_outbox
                    SET status = :status, failure_category = :category, last_error = :error,
                        last_attempt_at = :now
                  WHERE provider_message_id = :message';
        $params = [
            'status' => $terminal ? 'failed' : 'queued',
            'category' => $category,
            'error' => mb_substr($category, 0, 255),
            'now' => $now,
            'message' => $messageId,
        ];
        if (!$terminal) {
            $sql .= " AND status = 'queued'";
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return ['status' => 200, 'body' => '{"status":"recorded"}'];
    }

    /** @param array<string,string> $headers */
    private function verify(string $secret, string $payload, array $headers): bool
    {
        $id = $headers['svix-id'] ?? '';
        $timestamp = $headers['svix-timestamp'] ?? '';
        $signatures = $headers['svix-signature'] ?? '';
        if ($id === '' || $timestamp === '' || $signatures === '' || !ctype_digit($timestamp)) {
            return false;
        }
        if (abs(time() - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $key = $secret;
        if (str_starts_with($key, 'whsec_')) {
            $decoded = base64_decode(substr($key, 6), true);
            if ($decoded === false) {
                return false;
            }
            $key = $decoded;
        }

        $expected = base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $payload, $key, true));
        foreach (explode(' ', $signatures) as $entry) {
            $parts = explode(',', $entry, 2);
            if (count($parts) === 2 && $parts[0] === 'v1' && hash_equals($expected, $parts[1])) {
                return true;
            }
        }

        return false;
    }
}
