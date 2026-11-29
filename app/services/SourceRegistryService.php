<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SourceRegistryRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Institutional source registry (REQ-26.1).
 *
 * The school answers "which sources can be reached, who owns each, and when
 * was it last looked at?". The service validates the answer and keeps the
 * history of reviews and retirement. It does not invent a review cycle: the
 * next review date is whatever the school wrote down, and may be empty.
 */
final class SourceRegistryService
{
    public const KINDS = ['sis', 'spreadsheet', 'paper_register', 'external_system', 'email_archive', 'shared_drive', 'other'];

    public function __construct(
        private readonly SourceRegistryRepository $repo = new SourceRegistryRepository(),
    ) {
    }

    public function register(
        string $name,
        string $kind,
        string $ownerName,
        string $location,
        bool $containsPersonalData,
        ?string $dataCategories,
        ?string $accessMethod,
        string $reviewedOn,
        ?string $nextReviewOn,
        ?string $notes,
        ?int $actorId
    ): int {
        $this->requireManage();
        $name = $this->text($name, 3, 150, 'name_required');
        if ($this->repo->findByName($name) !== null) {
            throw new RuntimeException('source_exists');
        }
        if (!in_array($kind, self::KINDS, true)) {
            throw new RuntimeException('invalid_kind');
        }
        $ownerName = $this->text($ownerName, 3, 150, 'owner_required');
        $location = $this->text($location, 3, 255, 'location_required');
        $dataCategories = $this->optionalText($dataCategories, 3, 300, 'invalid_categories');
        if ($containsPersonalData && $dataCategories === null) {
            throw new RuntimeException('categories_required');
        }
        if (!$containsPersonalData && $dataCategories !== null) {
            throw new RuntimeException('unexpected_categories');
        }
        $accessMethod = $this->optionalText($accessMethod, 3, 200, 'invalid_access_method');
        $reviewedOn = $this->date($reviewedOn, 'invalid_reviewed_on');
        if ($reviewedOn > date('Y-m-d')) {
            throw new RuntimeException('future_date');
        }
        $nextReviewOn = $this->optionalDate($nextReviewOn, 'invalid_next_review_on');
        if ($nextReviewOn !== null && $nextReviewOn <= $reviewedOn) {
            throw new RuntimeException('next_review_before_review');
        }
        $notes = $this->optionalText($notes, 3, 1000, 'invalid_notes');
        $this->requireActor($actorId);

        $id = $this->repo->create([
            'name' => $name,
            'kind' => $kind,
            'owner_name' => $ownerName,
            'location' => $location,
            'contains_personal_data' => $containsPersonalData ? 1 : 0,
            'data_categories' => $dataCategories,
            'access_method' => $accessMethod,
            'last_reviewed_on' => $reviewedOn,
            'next_review_on' => $nextReviewOn,
            'notes' => $notes,
            'created_by' => $actorId,
            'created_at' => $this->now(),
        ]);
        ActivityLogger::log('sources.registered', 'institutional_source', $id, 'Institutional source registered', [
            'kind' => $kind,
            'owner' => $ownerName,
            'contains_personal_data' => $containsPersonalData,
            'last_reviewed_on' => $reviewedOn,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $source */
    public function review(array $source, string $reviewedOn, ?string $nextReviewOn, ?string $notes, ?int $actorId): void
    {
        $this->requireManage();
        $source = $this->repo->find((int) ($source['id'] ?? 0))
            ?? throw new RuntimeException('source_not_found');
        if ((string) $source['status'] !== 'active') {
            throw new RuntimeException('source_retired');
        }
        $reviewedOn = $this->date($reviewedOn, 'invalid_reviewed_on');
        if ($reviewedOn > date('Y-m-d')) {
            throw new RuntimeException('future_date');
        }
        if ($reviewedOn < (string) $source['last_reviewed_on']) {
            throw new RuntimeException('review_before_last');
        }
        $nextReviewOn = $this->optionalDate($nextReviewOn, 'invalid_next_review_on');
        if ($nextReviewOn !== null && $nextReviewOn <= $reviewedOn) {
            throw new RuntimeException('next_review_before_review');
        }
        $notes = $this->optionalText($notes, 3, 1000, 'invalid_notes');
        $this->requireActor($actorId);

        if ($this->repo->markReviewed((int) $source['id'], $reviewedOn, $nextReviewOn, $notes, $this->now()) !== 1) {
            throw new RuntimeException('source_retired');
        }
        ActivityLogger::log('sources.reviewed', 'institutional_source', (int) $source['id'], 'Institutional source reviewed', [
            'previous_reviewed_on' => (string) $source['last_reviewed_on'],
            'reviewed_on' => $reviewedOn,
            'next_review_on' => $nextReviewOn,
        ]);
    }

    /** @param array<string,mixed> $source */
    public function retire(array $source, string $on, string $reason, ?int $actorId): void
    {
        $this->requireManage();
        $source = $this->repo->find((int) ($source['id'] ?? 0))
            ?? throw new RuntimeException('source_not_found');
        if ((string) $source['status'] !== 'active') {
            throw new RuntimeException('already_retired');
        }
        $on = $this->date($on, 'invalid_retired_on');
        if ($on > date('Y-m-d')) {
            throw new RuntimeException('future_date');
        }
        if ($on < (string) $source['last_reviewed_on']) {
            throw new RuntimeException('retired_before_review');
        }
        $reason = $this->text($reason, 5, 500, 'reason_required');
        $this->requireActor($actorId);

        if ($this->repo->retire((int) $source['id'], $on, $reason, $this->now()) !== 1) {
            throw new RuntimeException('already_retired');
        }
        ActivityLogger::log('sources.retired', 'institutional_source', (int) $source['id'], 'Institutional source retired', [
            'retired_on' => $on,
            'reason' => $reason,
        ]);
    }

    private function requireManage(): void
    {
        if (!hasPermission('sources.manage')) {
            throw new RuntimeException('forbidden');
        }
    }

    private function requireActor(?int $actorId): void
    {
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
    }

    private function text(string $value, int $min, int $max, string $error): string
    {
        $value = trim($value);
        $length = mb_strlen($value);
        if ($length < $min || $length > $max) {
            throw new RuntimeException($error);
        }

        return $value;
    }

    private function optionalText(?string $value, int $min, int $max, string $error): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $this->text($value, $min, $max, $error);
    }

    private function date(string $value, string $error): string
    {
        $value = trim($value);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            throw new RuntimeException($error);
        }

        return $value;
    }

    private function optionalDate(?string $value, string $error): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return $this->date($value, $error);
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
