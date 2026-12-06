<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Database;
use PDO;
use PDOException;
use Throwable;

/**
 * The single door every transactional e-mail leaves through.
 *
 * One row per intended message is written first (email_outbox), then the
 * provider is called. A provider failure keeps the row queued with a
 * backoff, so a Resend outage never loses a reset link; bin/email-outbox.php
 * drains the queue on a schedule. An idempotency key makes a retried request
 * reuse its row instead of sending a duplicate.
 *
 * Bodies are rendered before storage, and the dispatcher never logs them.
 */
final class EmailDispatcher
{
    public const MAX_ATTEMPTS = 5;

    /** Minutes to wait before retry 1..4 (attempt 5 is terminal). */
    private const BACKOFF_MINUTES = [2, 10, 30, 120];

    public function __construct(
        private readonly ?PDO $db = null,
        private readonly ?MailTransport $transport = null,
        private readonly ?MailConfiguration $config = null,
    ) {
    }

    /**
     * Render, record and attempt one message. Returns true only when the
     * provider accepted it; a queued (offline/unconfigured) message returns
     * false but is not lost.
     *
     * @param array<string,mixed> $vars
     */
    public function sendTransactional(
        ?int $schoolId,
        string $recipient,
        string $type,
        string $locale,
        array $vars,
        ?string $idempotencyKey = null,
    ): bool {
        try {
            $rendered = EmailTemplates::render($type, $locale, $vars);
            $id = $this->enqueue(
                $schoolId,
                $recipient,
                $type,
                $locale,
                $rendered['subject'],
                $rendered['html'],
                $rendered['text'],
                $idempotencyKey
            );

            return $this->sendNow($id);
        } catch (Throwable $e) {
            // Category only: a stack trace or message can carry recipient data.
            error_log('[Nizam mail] ' . $type . ' could not be prepared: ' . $e::class . ' (' . $e->getCode() . ')');
            return false;
        }
    }

    /**
     * @return int outbox row id (existing row when the key was already used)
     */
    public function enqueue(
        ?int $schoolId,
        string $recipient,
        string $type,
        string $locale,
        string $subject,
        string $html,
        string $text,
        ?string $idempotencyKey = null,
    ): int {
        $pdo = $this->pdo();
        try {
            return Database::insert(
                $pdo,
                'INSERT INTO email_outbox
                    (school_id, recipient, message_type, locale, subject, html_body, text_body, idempotency_key, status, created_at)
                 VALUES
                    (:school, :recipient, :type, :locale, :subject, :html, :text, :key, :status, :now)',
                [
                    'school' => $schoolId !== null && $schoolId > 0 ? $schoolId : null,
                    'recipient' => $recipient,
                    'type' => mb_substr($type, 0, 60),
                    'locale' => mb_substr($locale, 0, 5),
                    'subject' => mb_substr($subject, 0, 255),
                    'html' => $html,
                    'text' => $text,
                    'key' => $idempotencyKey !== null ? mb_substr($idempotencyKey, 0, 120) : null,
                    'status' => 'queued',
                    'now' => date('Y-m-d H:i:s'),
                ]
            );
        } catch (PDOException $e) {
            if ($idempotencyKey !== null && self::isUniqueViolation($e)) {
                $find = $pdo->prepare('SELECT id FROM email_outbox WHERE idempotency_key = :key');
                $find->execute(['key' => mb_substr($idempotencyKey, 0, 120)]);
                $existing = $find->fetchColumn();
                if ($existing !== false) {
                    return (int) $existing;
                }
            }
            throw $e;
        }
    }

    /** Attempt one open row now. */
    public function sendNow(int $id): bool
    {
        $pdo = $this->pdo();
        $find = $pdo->prepare('SELECT * FROM email_outbox WHERE id = :id');
        $find->execute(['id' => $id]);
        $row = $find->fetch();
        if ($row === false) {
            return false;
        }
        if ((string) $row['status'] === 'sent') {
            return true;
        }

        $attempt = (int) $row['attempts'] + 1;
        $result = $this->transport()->send(
            (string) $row['recipient'],
            (string) $row['subject'],
            (string) $row['html_body'],
            (string) $row['text_body'],
            ['Idempotency-Key' => $this->idempotencyKey((int) $row['id'])]
        );
        $now = date('Y-m-d H:i:s');

        if (!empty($result['ok'])) {
            $update = $pdo->prepare(
                "UPDATE email_outbox
                    SET status = 'sent', attempts = :attempts, provider_message_id = :provider,
                        failure_category = NULL, last_error = NULL, last_attempt_at = :attempted,
                        sent_at = :sent, next_attempt_at = NULL
                  WHERE id = :id"
            );
            $update->execute([
                'attempts' => $attempt,
                'provider' => mb_substr((string) ($result['id'] ?? ''), 0, 120),
                'attempted' => $now,
                'sent' => $now,
                'id' => $id,
            ]);

            return true;
        }

        $terminal = $attempt >= self::MAX_ATTEMPTS;
        $delay = self::BACKOFF_MINUTES[$attempt - 1] ?? end(self::BACKOFF_MINUTES);
        $next = $terminal ? null : date('Y-m-d H:i:s', time() + $delay * 60);
        $category = mb_substr((string) ($result['category'] ?? 'provider_error'), 0, 60);
        $error = mb_substr((string) ($result['error'] ?? ''), 0, 255);

        $update = $pdo->prepare(
            'UPDATE email_outbox
                SET status = :status, attempts = :attempts, failure_category = :category,
                    last_error = :error, last_attempt_at = :now, next_attempt_at = :next
              WHERE id = :id'
        );
        $update->execute([
            'status' => $terminal ? 'failed' : 'queued',
            'attempts' => $attempt,
            'category' => $category,
            'error' => $error !== '' ? $error : null,
            'now' => $now,
            'next' => $next,
            'id' => $id,
        ]);

        error_log('[Nizam mail] outbox #' . $id . ' attempt ' . $attempt . ' failed: ' . $category);

        return false;
    }

    /**
     * Send every due queued message.
     *
     * @return array{sent:int, failed:int, remaining:int}
     */
    public function drain(int $limit = 25): array
    {
        $limit = max(1, min(200, $limit));
        $pdo = $this->pdo();
        $stmt = $pdo->prepare(
            "SELECT id FROM email_outbox
              WHERE status = 'queued' AND attempts < :max
                AND (next_attempt_at IS NULL OR next_attempt_at <= :now)
              ORDER BY id
              LIMIT " . $limit
        );
        $stmt->execute(['max' => self::MAX_ATTEMPTS, 'now' => date('Y-m-d H:i:s')]);

        $sent = 0;
        $failed = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            if ($this->sendNow((int) $id)) {
                $sent++;
            } else {
                $failed++;
            }
        }

        $remaining = $pdo->prepare(
            "SELECT COUNT(*) FROM email_outbox WHERE status = 'queued' AND attempts < :max"
        );
        $remaining->execute(['max' => self::MAX_ATTEMPTS]);

        return ['sent' => $sent, 'failed' => $failed, 'remaining' => (int) $remaining->fetchColumn()];
    }

    /** Delivery state for one message, for the security centre's audit view. */
    public function statusOf(int $id): ?array
    {
        $stmt = $this->pdo()->prepare(
            'SELECT id, recipient, message_type, status, attempts, failure_category, created_at, sent_at
               FROM email_outbox WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    private static function isUniqueViolation(PDOException $e): bool
    {
        return in_array((string) $e->getCode(), ['23505', '23000'], true);
    }

    /**
     * Resend deduplicates on the key alone, and staging shares one account
     * with production; scope the key by installation so outbox #1 can exist
     * on both without the second send being suppressed as a duplicate.
     */
    private function idempotencyKey(int $id): string
    {
        $scope = ($this->config ?? MailConfiguration::fromEnvironment())->publicUrl();

        return 'nizam-' . substr(hash('sha256', $scope . '|' . $id), 0, 32);
    }

    private function pdo(): PDO
    {
        return $this->db ?? Database::connection();
    }

    private function transport(): MailTransport
    {
        if ($this->transport !== null) {
            return $this->transport;
        }

        return new ResendMailer($this->config ?? MailConfiguration::fromEnvironment());
    }
}
