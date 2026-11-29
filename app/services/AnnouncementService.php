<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AnnouncementRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Announcements: draft -> published (or scheduled) -> withdrawn, plus the
 * bilingual template library and the acknowledgement ledger.
 *
 * Publication is a deliberate act with an author and a time. A draft can be
 * changed; once published it can only be withdrawn with a written reason, so
 * the record of what the school said is never quietly rewritten. Both
 * languages are mandatory because the school communicates in both.
 */
final class AnnouncementService
{
    public const AUDIENCES = ['all', 'staff', 'students', 'guardians', 'classes'];
    public const PRIORITIES = ['normal', 'important', 'urgent'];
    public const STATUSES = ['draft', 'scheduled', 'published', 'withdrawn'];

    public function __construct(
        private readonly AnnouncementRepository $repo = new AnnouncementRepository(),
    ) {
    }

    /**
     * @param array<string,mixed> $input
     * @return array{id:int,reference:string}
     */
    public function saveDraft(array $input, ?int $actorId = null): array
    {
        $fields = $this->fields($input);
        if (($fields['template_id'] ?? null) !== null && $this->repo->findTemplate((int) $fields['template_id']) === null) {
            throw new RuntimeException('unknown_template');
        }
        $reference = '';
        $id = DbTransaction::run(function () use ($fields, $actorId, &$reference): int {
            $id = $this->repo->create($fields + [
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'status' => 'draft',
                'created_by' => $actorId,
            ]);
            $reference = sprintf('AN-%s-%05d', date('Y'), $id);
            $this->repo->setReference($id, $reference);

            return $id;
        });

        ActivityLogger::log('announcements.draft.created', 'announcement', $id, 'Announcement drafted', [
            'reference' => $reference,
            'audience' => $fields['audience'],
        ]);

        return ['id' => $id, 'reference' => $reference];
    }

    /** @param array<string,mixed> $record @param array<string,mixed> $input */
    public function updateDraft(array $record, array $input, ?int $actorId = null): void
    {
        if ((string) $record['status'] !== 'draft') {
            throw new RuntimeException('not_editable');
        }
        $fields = $this->fields($input);
        if (($fields['template_id'] ?? null) !== null && $this->repo->findTemplate((int) $fields['template_id']) === null) {
            throw new RuntimeException('unknown_template');
        }
        $this->repo->update((int) $record['id'], $fields);

        ActivityLogger::log('announcements.draft.updated', 'announcement', (int) $record['id'], 'Announcement draft updated');
    }

    /** @param array<string,mixed> $record */
    public function publish(array $record, ?string $publishAt = null, ?int $actorId = null): string
    {
        if ((string) $record['status'] !== 'draft') {
            throw new RuntimeException('invalid_transition');
        }
        $this->assertComplete($record);

        $now = new DateTimeImmutable('now');
        $scheduledFor = null;
        if ($publishAt !== null && trim($publishAt) !== '') {
            $scheduledFor = $this->moment($publishAt);
            if ($scheduledFor !== null && new DateTimeImmutable($scheduledFor) > $now) {
                // future: keep it scheduled, do not pretend it was published
            } else {
                $scheduledFor = null;
            }
        }
        if (!empty($record['expires_at'])) {
            $expires = new DateTimeImmutable((string) $record['expires_at']);
            $effective = new DateTimeImmutable($scheduledFor ?? $now->format('Y-m-d H:i:s'));
            if ($expires <= $effective) {
                throw new RuntimeException('expiry_before_publish');
            }
        }

        $this->repo->markPublished((int) $record['id'], $actorId, $now->format('Y-m-d H:i:s'), $scheduledFor);

        ActivityLogger::log(
            $scheduledFor === null ? 'announcements.published' : 'announcements.scheduled',
            'announcement',
            (int) $record['id'],
            $scheduledFor === null ? 'Announcement published' : 'Announcement scheduled',
            ['reference' => (string) $record['reference'], 'at' => $scheduledFor ?? $now->format('Y-m-d H:i:s')]
        );

        return $scheduledFor === null ? 'published' : 'scheduled';
    }

    /** @param array<string,mixed> $record */
    public function withdraw(array $record, string $reason, ?int $actorId = null): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new RuntimeException('withdraw_reason_required');
        }
        if (mb_strlen($reason) > 500) {
            throw new RuntimeException('field_too_long');
        }

        DbTransaction::run(function () use ($record, $reason, $actorId): void {
            $fresh = $this->repo->lock((int) $record['id']);
            if ($fresh === null) {
                throw new RuntimeException('announcement_not_found');
            }
            if (!in_array((string) $fresh['status'], ['published', 'scheduled'], true)) {
                throw new RuntimeException('invalid_transition');
            }
            $this->repo->withdraw((int) $fresh['id'], $actorId, $reason, date('Y-m-d H:i:s'));
        });

        ActivityLogger::log('announcements.withdrawn', 'announcement', (int) $record['id'], 'Announcement withdrawn', [
            'reason' => $reason,
        ]);
    }

    /**
     * Record one reader's acknowledgement. A repeated click is a no-op
     * (`false`), never a duplicate row and never an error.
     *
     * @param array<string,mixed> $record
     */
    public function acknowledge(array $record, int $userId): bool
    {
        if ($userId <= 0 || !$this->repo->activeUserExists($userId)) {
            throw new RuntimeException('unknown_reader');
        }
        if ((string) $record['status'] !== 'published') {
            throw new RuntimeException('not_published');
        }

        return DbTransaction::run(function () use ($record, $userId): bool {
            $fresh = $this->repo->lock((int) $record['id']);
            if ($fresh === null) {
                throw new RuntimeException('announcement_not_found');
            }
            if ((string) $fresh['status'] !== 'published') {
                throw new RuntimeException('not_published');
            }
            if ($this->repo->hasAcknowledged((int) $fresh['id'], $userId)) {
                return false;
            }
            $this->repo->acknowledge((int) $fresh['id'], $userId);

            return true;
        });
    }

    /** Move scheduled announcements whose time has come into published. */
    public function releaseDue(): int
    {
        return $this->repo->releaseDue(date('Y-m-d H:i:s'));
    }

    /**
     * @param array<string,mixed> $input
     * @return array{id:int,code:string}
     */
    public function createTemplate(array $input, ?int $actorId = null): array
    {
        $fields = $this->templateFields($input);
        $code = '';
        $id = DbTransaction::run(function () use ($fields, $actorId, &$code): int {
            $id = $this->repo->createTemplate($fields + [
                'code' => 'TMP-' . bin2hex(random_bytes(8)),
                'is_active' => 1,
                'created_by' => $actorId,
            ]);
            $code = sprintf('TPL-%s-%05d', date('Y'), $id);
            $this->repo->setTemplateCode($id, $code);

            return $id;
        });

        ActivityLogger::log('announcements.template.created', 'announcement_template', $id, 'Announcement template created', [
            'code' => $code,
        ]);

        return ['id' => $id, 'code' => $code];
    }

    /** @param array<string,mixed> $template @param array<string,mixed> $input */
    public function updateTemplate(array $template, array $input, ?int $actorId = null): void
    {
        $fields = $this->templateFields($input);
        $this->repo->updateTemplate((int) $template['id'], $fields);

        ActivityLogger::log('announcements.template.updated', 'announcement_template', (int) $template['id'], 'Announcement template updated');
    }

    /** @param array<string,mixed> $template */
    public function setTemplateActive(array $template, bool $active, ?int $actorId = null): void
    {
        $this->repo->setTemplateActive((int) $template['id'], $active);

        ActivityLogger::log('announcements.template.state', 'announcement_template', (int) $template['id'], 'Announcement template state changed', [
            'active' => $active,
        ]);
    }

    /**
     * @param array<string,mixed> $input
     * @return array{template_id:?int,title_en:string,title_ar:string,body_en:string,body_ar:string,
     *     audience:string,audience_class_id:?int,priority:string,publish_at:?string,expires_at:?string}
     */
    private function fields(array $input): array
    {
        $titleEn = $this->text($input['title_en'] ?? '', 3, 200, 'title_en_required');
        $titleAr = $this->text($input['title_ar'] ?? '', 3, 200, 'title_ar_required');
        $bodyEn = $this->text($input['body_en'] ?? '', 5, null, 'body_en_required');
        $bodyAr = $this->text($input['body_ar'] ?? '', 5, null, 'body_ar_required');

        $audience = (string) ($input['audience'] ?? 'all');
        if (!in_array($audience, self::AUDIENCES, true)) {
            throw new RuntimeException('invalid_audience');
        }
        $priority = (string) ($input['priority'] ?? 'normal');
        if (!in_array($priority, self::PRIORITIES, true)) {
            throw new RuntimeException('invalid_priority');
        }

        $classId = (int) ($input['audience_class_id'] ?? 0);
        if ($audience === 'classes') {
            if ($classId <= 0) {
                throw new RuntimeException('class_required');
            }
            if (!$this->repo->classExists($classId)) {
                throw new RuntimeException('unknown_class');
            }
        } else {
            $classId = 0;
        }

        $templateId = (int) ($input['template_id'] ?? 0);

        return [
            'template_id' => $templateId > 0 ? $templateId : null,
            'title_en' => $titleEn,
            'title_ar' => $titleAr,
            'body_en' => $bodyEn,
            'body_ar' => $bodyAr,
            'audience' => $audience,
            'audience_class_id' => $classId > 0 ? $classId : null,
            'priority' => $priority,
            'publish_at' => $this->moment($input['publish_at'] ?? null),
            'expires_at' => $this->moment($input['expires_at'] ?? null),
        ];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function templateFields(array $input): array
    {
        $audience = (string) ($input['audience'] ?? 'all');
        if (!in_array($audience, self::AUDIENCES, true)) {
            throw new RuntimeException('invalid_audience');
        }

        return [
            'name_en' => $this->text($input['name_en'] ?? '', 2, 150, 'name_en_required'),
            'name_ar' => $this->text($input['name_ar'] ?? '', 2, 150, 'name_ar_required'),
            'audience' => $audience,
            'title_en' => $this->text($input['title_en'] ?? '', 3, 200, 'title_en_required'),
            'title_ar' => $this->text($input['title_ar'] ?? '', 3, 200, 'title_ar_required'),
            'body_en' => $this->text($input['body_en'] ?? '', 5, null, 'body_en_required'),
            'body_ar' => $this->text($input['body_ar'] ?? '', 5, null, 'body_ar_required'),
        ];
    }

    /** @param array<string,mixed> $record */
    private function assertComplete(array $record): void
    {
        foreach (['title_en', 'title_ar', 'body_en', 'body_ar'] as $field) {
            if (trim((string) ($record[$field] ?? '')) === '') {
                throw new RuntimeException('incomplete_announcement');
            }
        }
    }

    private function text(mixed $value, int $min, ?int $max, string $error): string
    {
        $value = trim((string) $value);
        if (mb_strlen($value) < $min) {
            throw new RuntimeException($error);
        }
        if ($max !== null && mb_strlen($value) > $max) {
            throw new RuntimeException($max === 200 ? 'title_too_long' : 'field_too_long');
        }

        return $value;
    }

    private function moment(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        foreach (['Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $raw);
            if ($parsed !== false) {
                return $parsed->format('Y-m-d H:i:s');
            }
        }

        throw new RuntimeException('invalid_datetime');
    }
}
