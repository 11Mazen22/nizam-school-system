<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\DataGovernanceRepository;
use RuntimeException;

/**
 * Data ownership and the data dictionary.
 *
 * The school names the owner of each data domain; ownership is never inferred
 * and no person is seeded. A documented field must be a physical column that
 * really exists, carries a bilingual meaning and a sensitivity class, and can
 * be documented only once. A field without its own owner is owned by the
 * domain owner, which keeps every documented field accountable.
 */
final class DataGovernanceService
{
    public const SENSITIVITIES = ['public', 'internal', 'confidential', 'restricted'];

    public function __construct(
        private readonly DataGovernanceRepository $repo = new DataGovernanceRepository(),
    ) {
    }

    public function createDomain(
        string $code,
        string $nameEn,
        string $nameAr,
        string $purpose,
        int $ownerId,
        ?int $custodianId,
        string $sensitivity,
        ?string $lastReviewed,
        ?string $nextReview,
        ?int $actorId
    ): int {
        $this->requireManage();
        $code = strtolower(trim($code));
        if (preg_match('/^[a-z][a-z0-9_]{1,59}$/', $code) !== 1) {
            throw new RuntimeException('invalid_code');
        }
        $nameEn = trim($nameEn);
        $nameAr = trim($nameAr);
        if (mb_strlen($nameEn) < 2 || mb_strlen($nameEn) > 120) {
            throw new RuntimeException('name_required');
        }
        if (mb_strlen($nameAr) < 2 || mb_strlen($nameAr) > 120) {
            throw new RuntimeException('name_required');
        }
        $purpose = trim($purpose);
        if (mb_strlen($purpose) < 10 || mb_strlen($purpose) > 500) {
            throw new RuntimeException('purpose_required');
        }
        if (!in_array($sensitivity, self::SENSITIVITIES, true)) {
            throw new RuntimeException('invalid_sensitivity');
        }
        $this->requireOwner($ownerId);
        if ($custodianId !== null && $custodianId > 0) {
            $this->requireOwner($custodianId);
        } else {
            $custodianId = null;
        }
        $reviewed = $lastReviewed === null || trim($lastReviewed) === '' ? null : $this->date($lastReviewed);
        $next = $nextReview === null || trim($nextReview) === '' ? null : $this->date($nextReview);
        if ($reviewed !== null && $next !== null && $next < $reviewed) {
            throw new RuntimeException('review_before_last');
        }
        $this->requireActor($actorId);
        if ($this->repo->findDomainByCode($code) !== null) {
            throw new RuntimeException('code_exists');
        }

        $id = $this->repo->createDomain([
            'code' => $code,
            'name_en' => $nameEn,
            'name_ar' => $nameAr,
            'purpose' => $purpose,
            'owner' => $ownerId,
            'custodian' => $custodianId,
            'sensitivity' => $sensitivity,
            'status' => 'active',
            'reviewed' => $reviewed,
            'next_review' => $next,
            'created_by' => $actorId,
            'created_at' => $this->now(),
            'updated_at' => $this->now(),
        ]);
        ActivityLogger::log('data.domain_created', 'data_domain', $id, 'Data domain recorded with a named owner', [
            'code' => $code,
            'owner_user_id' => $ownerId,
            'sensitivity' => $sensitivity,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $domain */
    public function retireDomain(array $domain, string $reason, ?int $actorId): void
    {
        $this->requireManage();
        $domain = $this->repo->findDomain((int) ($domain['id'] ?? 0)) ?? throw new RuntimeException('domain_not_found');
        if ((string) $domain['status'] !== 'active') {
            throw new RuntimeException('invalid_transition');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw new RuntimeException('reason_required');
        }
        $this->requireActor($actorId);

        $this->repo->retireDomain((int) $domain['id'], $actorId, $reason, $this->now());
        ActivityLogger::log('data.domain_retired', 'data_domain', (int) $domain['id'], 'Data domain retired', [
            'reason' => $reason,
        ]);
    }

    /** @param array<string,mixed> $domain */
    public function createField(
        array $domain,
        string $table,
        string $column,
        string $meaningEn,
        string $meaningAr,
        string $sensitivity,
        ?int $ownerId,
        ?string $notes,
        ?int $actorId
    ): int {
        $this->requireManage();
        $domain = $this->repo->findDomain((int) ($domain['id'] ?? 0)) ?? throw new RuntimeException('domain_not_found');
        if ((string) $domain['status'] !== 'active') {
            throw new RuntimeException('domain_retired');
        }
        $table = trim($table);
        $column = trim($column);
        if (!$this->validIdentifier($table) || !$this->validIdentifier($column)) {
            throw new RuntimeException('invalid_column');
        }
        if (!$this->repo->columnExists($table, $column)) {
            throw new RuntimeException('unknown_column');
        }
        [$meaningEn, $meaningAr, $ownerId, $notes] = $this->fieldValues($meaningEn, $meaningAr, $sensitivity, $ownerId, $notes);
        $this->requireActor($actorId);
        if ($this->repo->findFieldByColumn($table, $column) !== null) {
            throw new RuntimeException('column_documented');
        }

        $id = $this->repo->createField([
            'domain' => (int) $domain['id'],
            'tbl' => $table,
            'col' => $column,
            'meaning_en' => $meaningEn,
            'meaning_ar' => $meaningAr,
            'sensitivity' => $sensitivity,
            'owner' => $ownerId,
            'notes' => $notes,
            'created_by' => $actorId,
            'updated_by' => $actorId,
            'created_at' => $this->now(),
            'updated_at' => $this->now(),
        ]);
        ActivityLogger::log('data.field_documented', 'data_dictionary_field', $id, 'Data dictionary field documented', [
            'table' => $table,
            'column' => $column,
            'sensitivity' => $sensitivity,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $field */
    public function updateField(
        array $field,
        string $meaningEn,
        string $meaningAr,
        string $sensitivity,
        ?int $ownerId,
        ?string $notes,
        ?int $actorId
    ): void {
        $this->requireManage();
        $field = $this->repo->findField((int) ($field['id'] ?? 0)) ?? throw new RuntimeException('field_not_found');
        [$meaningEn, $meaningAr, $ownerId, $notes] = $this->fieldValues($meaningEn, $meaningAr, $sensitivity, $ownerId, $notes);
        $this->requireActor($actorId);

        $this->repo->updateField((int) $field['id'], $meaningEn, $meaningAr, $sensitivity, $ownerId, $notes, $actorId, $this->now());
        ActivityLogger::log('data.field_updated', 'data_dictionary_field', (int) $field['id'], 'Data dictionary field updated', [
            'sensitivity' => $sensitivity,
        ]);
    }

    /**
     * @return array{0:string,1:string,2:?int,3:?string}
     */
    private function fieldValues(
        string $meaningEn,
        string $meaningAr,
        string $sensitivity,
        ?int $ownerId,
        ?string $notes
    ): array {
        $meaningEn = trim($meaningEn);
        $meaningAr = trim($meaningAr);
        if (mb_strlen($meaningEn) < 5 || mb_strlen($meaningEn) > 500) {
            throw new RuntimeException('meaning_required');
        }
        if (mb_strlen($meaningAr) < 5 || mb_strlen($meaningAr) > 500) {
            throw new RuntimeException('meaning_required');
        }
        if (!in_array($sensitivity, self::SENSITIVITIES, true)) {
            throw new RuntimeException('invalid_sensitivity');
        }
        if ($ownerId !== null && $ownerId > 0) {
            $this->requireOwner($ownerId);
        } else {
            $ownerId = null;
        }
        $notes = $notes === null ? null : trim($notes);
        if ($notes === '') {
            $notes = null;
        }
        if ($notes !== null && mb_strlen($notes) > 500) {
            throw new RuntimeException('notes_too_long');
        }

        return [$meaningEn, $meaningAr, $ownerId, $notes];
    }

    private function validIdentifier(string $value): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $value) === 1;
    }

    private function requireOwner(int $userId): void
    {
        if ($userId <= 0 || !$this->repo->isActiveUser($userId)) {
            throw new RuntimeException('owner_required');
        }
    }

    private function requireManage(): void
    {
        if (!hasPermission('data.manage')) {
            throw new RuntimeException('forbidden');
        }
    }

    private function requireActor(?int $actorId): void
    {
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
    }

    private function date(string $value): string
    {
        $value = trim($value);
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new RuntimeException('invalid_date');
        }

        return $value;
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
