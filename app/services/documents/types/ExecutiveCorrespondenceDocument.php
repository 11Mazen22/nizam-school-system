<?php

declare(strict_types=1);

namespace App\Services\Documents\Types;

use App\Repositories\ExecutiveCorrespondenceRepository;
use App\Services\Documents\Document;
use App\Services\Documents\DocumentIdentity;
use RuntimeException;

/**
 * A registered letter or memo as an official document.
 *
 * Incoming correspondence is reproduced as received (sender, recipient, date,
 * confidentiality); outgoing and internal correspondence is a signed memo on
 * the school letterhead. Both come from the same register row, so the printed
 * paper can never disagree with the record.
 */
final class ExecutiveCorrespondenceDocument extends DocumentType
{
    public function key(): string
    {
        return 'executive-correspondence';
    }

    public function permission(): string
    {
        return 'executive.correspondence.view';
    }

    public function classification(): string
    {
        return 'confidential';
    }

    public function signatures(): array
    {
        return [];
    }

    public function build(array $params, DocumentIdentity $identity): Document
    {
        $locale = $identity->locale;
        $id = (int) ($params['id'] ?? 0);
        $repo = new ExecutiveCorrespondenceRepository();
        $record = $id > 0 ? $repo->find($id) : null;
        if ($record === null) {
            throw new RuntimeException('document_not_found');
        }

        $department = self::localized(
            $record['department_name_ar'] ?? null,
            $record['department_name_en'] ?? null,
            $locale
        );
        $direction = (string) $record['direction'];

        $document = new Document(
            key: $this->key(),
            title: $this->title(),
            subtitle: (string) $record['reference'],
            orientation: 'portrait',
            scope: array_filter([
                __('document.academic_year') => $identity->yearLabel,
                __('executive.department') => $department,
                __('executive.correspondence.direction') => __('executive.direction.' . $direction),
                __('executive.correspondence.confidentiality') => __('executive.confidentiality.' . (string) $record['confidentiality']),
                __('executive.status') => __('executive.correspondence_status.' . (string) $record['status']),
            ], static fn (string $value): bool => trim($value) !== '' && $value !== '—'),
            filename: 'memo-' . preg_replace('/[^0-9A-Za-z-]+/', '-', (string) $record['reference']),
            meta: ['sheet_name' => __('document.title.executive-correspondence'), 'repeat_title' => true],
        );

        $document->addBlock([
            'type' => 'summary',
            'per_row' => 3,
            'cards' => [
                ['label' => __('executive.correspondence.date'), 'value' => self::present($record['doc_date'] ?? null), 'numeric' => false],
                ['label' => __('executive.correspondence.sender'), 'value' => self::present($record['sender'] ?? null), 'numeric' => false],
                ['label' => __('executive.correspondence.recipient'), 'value' => self::present($record['recipient'] ?? null), 'numeric' => false],
            ],
        ]);

        $document->addBlock([
            'type' => 'notes',
            'title' => (string) $record['subject'],
            'text' => trim((string) ($record['body'] ?? '')) !== ''
                ? (string) $record['body']
                : __('document.no_data'),
        ]);

        if (trim((string) ($record['sender'] ?? '')) !== '' || trim((string) ($record['recipient'] ?? '')) !== '') {
            $document->addBlock([
                'type' => 'table',
                'title' => __('executive.correspondence.memo_details'),
                'columns' => self::fitWidths([
                    ['label' => __('executive.correspondence.correspondent'), 'width' => 60],
                    ['label' => __('executive.correspondence.direction'), 'width' => 60],
                ]),
                'rows' => [[
                    ['value' => self::present($record['sender'] ?? null) . ' → ' . self::present($record['recipient'] ?? null), 'class' => ''],
                    ['value' => __('executive.direction.' . $direction), 'class' => ''],
                ]],
            ]);
        }

        // Incoming mail is evidence, not a memo: only correspondence the office
        // itself issues carries the signature block.
        $document->signatures = $direction === 'incoming' ? [] : ['principal'];

        return $document;
    }
}
