<?php

declare(strict_types=1);

namespace App\Services\Documents\Types;

use App\Repositories\ExecutiveDecisionRepository;
use App\Services\Documents\Document;
use App\Services\Documents\DocumentIdentity;
use RuntimeException;

/**
 * An executive decision as an official, printable document.
 *
 * The page is the record: reference, subject, decision text, owner, dates and
 * the full action trail. It reads exactly what the decision screen reads, so
 * the signed paper cannot disagree with the register, and it renders through
 * the Document Engine rather than printing the application page.
 */
final class ExecutiveDecisionDocument extends DocumentType
{
    public function key(): string
    {
        return 'executive-decision';
    }

    public function permission(): string
    {
        return 'executive.decisions.view';
    }

    public function classification(): string
    {
        return 'confidential';
    }

    public function signatures(): array
    {
        return ['principal'];
    }

    public function build(array $params, DocumentIdentity $identity): Document
    {
        $locale = $identity->locale;
        $id = (int) ($params['id'] ?? 0);
        $repo = new ExecutiveDecisionRepository();
        $decision = $id > 0 ? $repo->find($id) : null;
        if ($decision === null) {
            throw new RuntimeException('document_not_found');
        }

        $department = self::localized(
            $decision['department_name_ar'] ?? null,
            $decision['department_name_en'] ?? null,
            $locale
        );

        $document = new Document(
            key: $this->key(),
            title: $this->title(),
            subtitle: (string) $decision['reference'],
            orientation: 'portrait',
            scope: array_filter([
                __('document.academic_year') => $identity->yearLabel,
                __('executive.department') => $department,
                __('executive.owner') => self::present($decision['owner_name'] ?? null),
                __('executive.status') => __('executive.decision_status.' . (string) $decision['status']),
            ], static fn (string $value): bool => trim($value) !== '' && $value !== '—'),
            filename: 'decision-' . preg_replace('/[^0-9A-Za-z-]+/', '-', (string) $decision['reference']),
            meta: ['sheet_name' => __('document.title.executive-decision'), 'repeat_title' => true],
        );

        $document->addBlock([
            'type' => 'summary',
            'per_row' => 3,
            'cards' => [
                ['label' => __('executive.decisions.issued_on'), 'value' => self::present($decision['issued_on'] ?? null), 'numeric' => false],
                ['label' => __('executive.due'), 'value' => self::present($decision['due_on'] ?? null), 'numeric' => false],
                ['label' => __('executive.decisions.approved_by'), 'value' => self::present($decision['approver_name'] ?? null), 'numeric' => false],
            ],
        ]);

        $document->addBlock([
            'type' => 'notes',
            'title' => (string) $decision['subject'],
            'text' => trim((string) ($decision['body'] ?? '')) !== ''
                ? (string) $decision['body']
                : __('document.no_data'),
        ]);

        $actionLabels = [];
        foreach (['created', 'submit', 'approve', 'reject', 'issue', 'start', 'implement', 'verify', 'close', 'cancel', 'task_created'] as $code) {
            $actionLabels[$code] = __('executive.decision_action.' . $code);
        }

        $rows = [];
        foreach ($repo->actions($id) as $action) {
            $actor = (string) ($action['actor'] ?? '—');
            if (trim((string) ($action['acting_for'] ?? '')) !== '') {
                $actor .= ' / ' . (string) $action['acting_for'];
            }
            $rows[] = [
                ['value' => self::present($action['created_at'] ?? null), 'class' => 'cell-num'],
                ['value' => $actionLabels[(string) ($action['action'] ?? '')] ?? self::present($action['action'] ?? null), 'class' => ''],
                ['value' => $actor, 'class' => ''],
                ['value' => self::present($action['comment'] ?? null), 'class' => ''],
            ];
        }

        $document->addBlock([
            'type' => 'table',
            'title' => __('executive.history'),
            'columns' => self::fitWidths([
                ['label' => __('executive.date'), 'width' => 30],
                ['label' => __('executive.decisions.action'), 'width' => 30],
                ['label' => __('executive.decisions.actor'), 'width' => 50],
                ['label' => __('executive.comment'), 'width' => 75],
            ]),
            'rows' => $rows,
        ]);

        if (trim((string) ($decision['rejection_reason'] ?? '')) !== '') {
            $document->addBlock([
                'type' => 'notes',
                'title' => __('executive.decisions.rejection_reason'),
                'text' => (string) $decision['rejection_reason'],
            ]);
        }

        $document->signatures = $this->signatures();

        return $document;
    }
}
