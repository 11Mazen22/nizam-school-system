<?php

declare(strict_types=1);

namespace App\Services\Documents\Types;

use App\Repositories\ExecutiveRepository;
use App\Services\Documents\Document;
use App\Services\Documents\DocumentIdentity;

/**
 * The Executive Office performance report for a date window.
 *
 * Every number is the same number the reports screen shows — it is read from
 * the same repository method, so the signed report and the dashboard cannot
 * drift apart.
 */
final class ExecutiveReportDocument extends DocumentType
{
    private const METRICS = [
        'tasks_created',
        'tasks_completed',
        'tasks_overdue',
        'completion_rate',
        'avg_completion_hours',
        'decisions_issued',
        'decisions_implemented',
        'requests_received',
        'requests_closed',
        'meetings_held',
    ];

    public function key(): string
    {
        return 'executive-report';
    }

    public function permission(): string
    {
        return 'executive.reports.view';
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
        $from = self::date($params['from'] ?? null) ?? date('Y-m-01');
        $to = self::date($params['to'] ?? null) ?? date('Y-m-t');
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        $departmentId = (int) ($params['department'] ?? 0) ?: null;

        $repo = new ExecutiveRepository();
        $metrics = $repo->report($from, $to, $departmentId);
        $workload = $repo->departmentWorkload($from, $to);

        $department = __('executive.all');
        if ($departmentId !== null) {
            $row = $repo->department($departmentId);
            $department = $row === null ? (string) $departmentId : (string) self::localized(
                $row['name_ar'] ?? null,
                $row['name_en'] ?? null,
                $locale
            );
        }

        $document = new Document(
            key: $this->key(),
            title: $this->title(),
            subtitle: $from . ' → ' . $to,
            orientation: 'portrait',
            scope: array_filter([
                __('document.academic_year') => $identity->yearLabel,
                __('executive.department') => $department,
                __('executive.reports.from') => $from,
                __('executive.reports.to') => $to,
            ], static fn (string $value): bool => trim($value) !== ''),
            filename: 'executive-report-' . $from . '-to-' . $to,
            meta: ['sheet_name' => __('document.title.executive-report'), 'repeat_title' => true],
        );

        $document->addBlock([
            'type' => 'summary',
            'per_row' => 4,
            'cards' => [
                ['label' => __('executive.reports.metric.completion_rate'), 'value' => self::metric($metrics['completion_rate'] ?? null) . ($metrics['completion_rate'] === null ? '' : '%'), 'numeric' => true],
                ['label' => __('executive.reports.metric.tasks_completed'), 'value' => self::metric($metrics['tasks_completed'] ?? null), 'numeric' => true],
                ['label' => __('executive.reports.metric.decisions_issued'), 'value' => self::metric($metrics['decisions_issued'] ?? null), 'numeric' => true],
                ['label' => __('executive.reports.metric.requests_closed'), 'value' => self::metric($metrics['requests_closed'] ?? null), 'numeric' => true],
            ],
        ]);

        $rows = [];
        foreach (self::METRICS as $key) {
            $value = $metrics[$key] ?? null;
            $suffix = match ($key) {
                'completion_rate' => '%',
                'avg_completion_hours' => ' ' . __('executive.reports.hours'),
                default => '',
            };
            $rows[] = [
                ['value' => __('executive.reports.metric.' . $key), 'class' => ''],
                ['value' => self::metric($value) . $suffix, 'class' => 'cell-num'],
            ];
        }
        $document->addBlock([
            'type' => 'table',
            'title' => __('executive.reports.metrics'),
            'columns' => self::fitWidths([
                ['label' => __('executive.reports.metric_label'), 'width' => 120],
                ['label' => __('executive.reports.metric_value'), 'width' => 60],
            ]),
            'rows' => $rows,
        ]);

        $workloadRows = [];
        foreach ($workload as $row) {
            $workloadRows[] = [
                ['value' => (string) self::localized($row['department_ar'] ?? null, $row['department_en'] ?? null, $locale), 'class' => ''],
                ['value' => (string) (int) ($row['total'] ?? 0), 'class' => 'cell-num'],
                ['value' => (string) (int) ($row['completed'] ?? 0), 'class' => 'cell-num'],
                ['value' => (string) (int) ($row['overdue'] ?? 0), 'class' => 'cell-num'],
            ];
        }
        if ($workloadRows === []) {
            $document->addBlock([
                'type' => 'notes',
                'title' => __('executive.reports.workload'),
                'text' => __('executive.reports.no_workload'),
            ]);
        } else {
            $document->addBlock([
                'type' => 'table',
                'title' => __('executive.reports.workload'),
                'columns' => self::fitWidths([
                    ['label' => __('executive.department'), 'width' => 90],
                    ['label' => __('executive.reports.tasks'), 'width' => 30],
                    ['label' => __('executive.reports.completed'), 'width' => 30],
                    ['label' => __('executive.reports.overdue'), 'width' => 30],
                ]),
                'rows' => $workloadRows,
            ]);
        }

        $document->signatures = $this->signatures();

        return $document;
    }

    private static function metric(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        return is_float($value) ? rtrim(rtrim(number_format((float) $value, 1, '.', ''), '0'), '.') : (string) $value;
    }

    private static function date(mixed $value): ?string
    {
        $value = trim((string) $value);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }
}
