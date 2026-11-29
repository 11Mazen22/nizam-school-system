<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\HelpRepository;
use RuntimeException;

/**
 * In-app help and feedback.
 *
 * Any signed-in person may submit. An officer with help.manage reviews it and
 * closes it with a written response. The states move forward only: new →
 * reviewed → closed. No external address or response time is invented; the
 * queue is the documented channel.
 */
final class HelpService
{
    public const CATEGORIES = ['bug', 'suggestion', 'question', 'access'];

    public function __construct(
        private readonly HelpRepository $repo = new HelpRepository(),
    ) {
    }

    public function submit(
        string $category,
        string $subject,
        string $message,
        ?string $pagePath,
        ?int $actorId
    ): int {
        if (!in_array($category, self::CATEGORIES, true)) {
            throw new RuntimeException('invalid_category');
        }
        $subject = trim($subject);
        if (mb_strlen($subject) < 5 || mb_strlen($subject) > 150) {
            throw new RuntimeException('subject_required');
        }
        $message = trim($message);
        if (mb_strlen($message) < 20 || mb_strlen($message) > 2000) {
            throw new RuntimeException('message_required');
        }
        $pagePath = $pagePath === null ? '' : trim($pagePath);
        if ($pagePath !== '') {
            if (mb_strlen($pagePath) > 255 || !str_starts_with($pagePath, '/') || str_contains($pagePath, '://')) {
                throw new RuntimeException('invalid_page');
            }
        }
        $this->requireActor($actorId);

        $id = $this->repo->create([
            'category' => $category,
            'subject' => $subject,
            'message' => $message,
            'page' => $pagePath === '' ? null : $pagePath,
            'actor' => $actorId,
            'at' => $this->now(),
        ]);
        ActivityLogger::log('help.feedback_submitted', 'feedback_entry', $id, 'Help feedback submitted', [
            'category' => $category,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $entry */
    public function review(array $entry, ?string $note, ?int $actorId): void
    {
        $this->decide($entry, 'new', 'reviewed', $note, false, $actorId);
    }

    /** @param array<string,mixed> $entry */
    public function close(array $entry, string $note, ?int $actorId): void
    {
        $this->decide($entry, 'reviewed', 'closed', $note, true, $actorId);
    }

    private function decide(
        array $entry,
        string $from,
        string $to,
        ?string $note,
        bool $noteRequired,
        ?int $actorId
    ): void {
        if (!hasPermission('help.manage')) {
            throw new RuntimeException('forbidden');
        }
        $entry = $this->repo->find((int) ($entry['id'] ?? 0)) ?? throw new RuntimeException('entry_not_found');
        if ((string) $entry['status'] !== $from) {
            throw new RuntimeException('invalid_transition');
        }
        $this->requireActor($actorId);
        $note = $note === null ? null : trim($note);
        if ($note === '') {
            $note = null;
        }
        if ($noteRequired && $note === null) {
            throw new RuntimeException('response_required');
        }
        if ($note !== null && (mb_strlen($note) < 5 || mb_strlen($note) > 1000)) {
            throw new RuntimeException('note_required');
        }

        $changed = $this->repo->updateStatus((int) $entry['id'], $from, $to, $actorId, $note, $this->now());
        if ($changed !== 1) {
            throw new RuntimeException('invalid_transition');
        }
        ActivityLogger::log(
            $to === 'closed' ? 'help.feedback_closed' : 'help.feedback_reviewed',
            'feedback_entry',
            (int) $entry['id'],
            $to === 'closed' ? 'Help feedback closed' : 'Help feedback reviewed',
            []
        );
    }

    private function requireActor(?int $actorId): void
    {
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
