<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CollaborationRepository;
use RuntimeException;

/**
 * Teacher collaboration: shared department planning.
 *
 * A space is the shared shelf; a note is a contribution; a reply is a
 * conversation. The rules keep the shelf trustworthy:
 *
 *  - a space needs a stable upper-case code, and both names, because the
 *    interface is bilingual;
 *  - a code cannot be reused (a second "MATH" would split the department);
 *  - an inactive space stays readable for the record but accepts nothing new;
 *  - a note needs a real title and a real body, not a one-word placeholder;
 *  - a reply must belong to a note in the same space;
 *  - only a manager pins, so the pin means "the department decided".
 *
 * Notes and replies are never deleted: the history is the value.
 */
final class CollaborationService
{
    public const MAX_NOTE = 20000;
    public const MAX_REPLY = 2000;

    public function __construct(
        private readonly CollaborationRepository $repo = new CollaborationRepository(),
    ) {
    }

    /** @return array{id:int,code:string} */
    public function createSpace(
        string $code,
        string $nameEn,
        string $nameAr,
        ?int $subjectId,
        ?string $description,
        ?int $actorId
    ): array {
        $code = strtoupper(trim($code));
        if (!preg_match('/^[A-Z0-9][A-Z0-9-]{1,39}$/', $code)) {
            throw new RuntimeException('invalid_code');
        }
        $nameEn = trim($nameEn);
        $nameAr = trim($nameAr);
        if (mb_strlen($nameEn) < 3 || mb_strlen($nameAr) < 3) {
            throw new RuntimeException('name_required');
        }
        if (mb_strlen($nameEn) > 150 || mb_strlen($nameAr) > 150) {
            throw new RuntimeException('field_too_long');
        }
        $description = $description === null ? null : trim($description);
        if ($description !== null && mb_strlen($description) > 500) {
            throw new RuntimeException('field_too_long');
        }
        if ($this->repo->findSpaceByCode($code) !== null) {
            throw new RuntimeException('duplicate_code');
        }
        if ($subjectId !== null && $subjectId > 0) {
            $known = false;
            foreach ($this->repo->subjects() as $subject) {
                if ((int) $subject['id'] === $subjectId) {
                    $known = true;
                    break;
                }
            }
            if (!$known) {
                throw new RuntimeException('unknown_subject');
            }
        } else {
            $subjectId = null;
        }

        $id = $this->repo->createSpace([
            'code' => $code,
            'name_en' => $nameEn,
            'name_ar' => $nameAr,
            'subject_id' => $subjectId,
            'description' => $description === '' ? null : $description,
            'created_by' => $actorId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log('collaboration.space_created', 'planning_space', $id, 'Planning space created', [
            'code' => $code,
        ]);

        return ['id' => $id, 'code' => $code];
    }

    /** @param array<string,mixed> $space */
    public function setActive(array $space, bool $active, ?int $actorId): void
    {
        $this->repo->setActive((int) $space['id'], $active);
        ActivityLogger::log(
            $active ? 'collaboration.space_activated' : 'collaboration.space_deactivated',
            'planning_space',
            (int) $space['id'],
            $active ? 'Planning space activated' : 'Planning space deactivated'
        );
    }

    /** @param array<string,mixed> $space */
    public function addNote(array $space, string $title, string $body, ?int $actorId): int
    {
        if ((int) $space['is_active'] !== 1) {
            throw new RuntimeException('space_inactive');
        }
        $title = trim($title);
        $body = trim($body);
        if (mb_strlen($title) < 3) {
            throw new RuntimeException('title_required');
        }
        if (mb_strlen($title) > 190) {
            throw new RuntimeException('field_too_long');
        }
        if (mb_strlen($body) < 5) {
            throw new RuntimeException('body_required');
        }
        if (mb_strlen($body) > self::MAX_NOTE) {
            throw new RuntimeException('field_too_long');
        }

        $id = $this->repo->addNote((int) $space['id'], [
            'author_id' => $actorId,
            'title' => $title,
            'body' => $body,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log('collaboration.note_posted', 'planning_note', $id, 'Planning note posted', [
            'space_id' => (int) $space['id'],
        ]);

        return $id;
    }

    /** @param array<string,mixed> $space @param array<string,mixed> $note */
    public function addReply(array $space, array $note, string $body, ?int $actorId): void
    {
        if ((int) $space['is_active'] !== 1) {
            throw new RuntimeException('space_inactive');
        }
        if ((int) $note['space_id'] !== (int) $space['id']) {
            throw new RuntimeException('unknown_note');
        }
        $body = trim($body);
        if (mb_strlen($body) < 2) {
            throw new RuntimeException('reply_required');
        }
        if (mb_strlen($body) > self::MAX_REPLY) {
            throw new RuntimeException('field_too_long');
        }
        $this->repo->addReply((int) $note['id'], $body, $actorId, date('Y-m-d H:i:s'));

        ActivityLogger::log('collaboration.reply_posted', 'planning_note', (int) $note['id'], 'Planning reply posted');
    }

    /** @param array<string,mixed> $space @param array<string,mixed> $note */
    public function pin(array $space, array $note, bool $pinned, ?int $actorId): void
    {
        if ((int) $note['space_id'] !== (int) $space['id']) {
            throw new RuntimeException('unknown_note');
        }
        $this->repo->setPinned((int) $note['id'], $pinned);
        ActivityLogger::log(
            $pinned ? 'collaboration.note_pinned' : 'collaboration.note_unpinned',
            'planning_note',
            (int) $note['id'],
            $pinned ? 'Planning note pinned' : 'Planning note unpinned'
        );
    }
}
