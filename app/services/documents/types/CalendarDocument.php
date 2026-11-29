<?php

declare(strict_types=1);

namespace App\Services\Documents\Types;

use App\Services\CalendarService;
use App\Services\Documents\Document;
use App\Services\Documents\DocumentIdentity;

/**
 * The school calendar as a printable/exportable document (REQ-11.4).
 *
 * It does not copy events: it asks CalendarService for the same authoritative
 * rows the screen shows, inside the same window and with the same source
 * filter. One row in any module therefore appears exactly once here, and the
 * "source" column names the module that owns it.
 */
final class CalendarDocument extends DocumentType
{
    public function key(): string
    {
        return 'calendar';
    }

    public function permission(): string
    {
        return 'calendar.view';
    }

    public function signatures(): array
    {
        return ['deputy', 'principal'];
    }

    public function build(array $params, DocumentIdentity $identity): Document
    {
        $yearId = $this->activeYearId();
        $locale = $identity->locale;
        $service = new CalendarService();

        [$from, $to] = $this->window($params);
        $sources = $this->sources($params['sources'] ?? '');
        $items = $service->between($yearId, $from, $to, $sources);

        // The same event must never be listed twice in one day, whatever a
        // future source query returns.
        $seen = [];
        $unique = [];
        foreach ($items as $item) {
            $fingerprint = $item['date'] . '|' . $item['source'] . '|' . $item['id'];
            if (isset($seen[$fingerprint])) {
                continue;
            }
            $seen[$fingerprint] = true;
            $unique[] = $item;
        }

        $document = new Document(
            key: $this->key(),
            title: $this->title(),
            subtitle: __('calendar.document_subtitle'),
            orientation: 'portrait',
            scope: array_filter([
                __('calendar.document_from') => $from,
                __('calendar.document_to') => $to,
                __('calendar.sources') => implode('، ', array_map(
                    static fn (string $source): string => __('calendar.source_' . $source),
                    $sources
                )),
            ], static fn (string $value): bool => trim($value) !== ''),
            filename: 'calendar-' . $from . '_' . $to,
            meta: ['sheet_name' => __('document.title.calendar'), 'repeat_title' => true],
        );

        $counts = $service->countBySource($unique);
        $cards = [];
        foreach (CalendarService::SOURCES as $source) {
            if (!in_array($source, $sources, true)) {
                continue;
            }
            $cards[] = [
                'label' => __('calendar.source_' . $source),
                'value' => (string) ($counts[$source] ?? 0),
                'numeric' => true,
            ];
        }
        $document->addBlock([
            'type' => 'summary',
            'per_row' => 4,
            'cards' => $cards,
        ]);

        $rows = [];
        foreach ($unique as $item) {
            $source = (string) $item['source'];
            $bucket = match ($source) {
                'term_start', 'term_end' => 'term',
                'milestone', 'deadline' => 'project',
                default => $source,
            };
            $meta = (array) ($item['meta'] ?? []);
            $rows[] = [
                ['value' => (string) $item['date'], 'class' => 'cell-strong'],
                ['value' => __('calendar.source_' . $bucket), 'class' => ''],
                ['value' => self::localized($item['title_ar'] ?? null, $item['title_en'] ?? null, $locale), 'class' => ''],
                ['value' => $this->detail($source, $meta), 'class' => ''],
            ];
        }

        $document->addBlock([
            'type' => 'table',
            'title' => '',
            'columns' => self::fitWidths([
                ['label' => __('calendar.document_date'), 'width' => 26],
                ['label' => __('calendar.document_source'), 'width' => 30],
                ['label' => __('calendar.document_entry'), 'width' => 70],
                ['label' => __('calendar.document_detail'), 'width' => 60],
            ]),
            'rows' => $rows,
            'totals' => [
                ['value' => __('document.total') . ': ' . count($unique), 'class' => 'cell-total', 'colspan' => 2],
                ['value' => '', 'class' => ''],
                ['value' => '', 'class' => ''],
            ],
        ]);

        if ($unique === []) {
            $document->addBlock(['type' => 'notes', 'text' => __('calendar.document_empty')]);
        }

        $document->signatures = $this->signatures();

        return $document;
    }

    /** @return array{0:string,1:string} */
    private function window(array $params): array
    {
        $isDate = static fn (string $value): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
        $from = (string) ($params['from'] ?? '');
        $to = (string) ($params['to'] ?? '');
        if (!$isDate($from) || !$isDate($to) || $to < $from) {
            $from = date('Y-m-01');
            $to = date('Y-m-t');
        }

        return [$from, $to];
    }

    /** @return list<string> */
    private function sources(string $raw): array
    {
        $requested = array_values(array_filter(array_map('trim', explode(',', $raw))));
        $valid = array_values(array_intersect($requested, CalendarService::SOURCES));

        return $valid === [] ? CalendarService::SOURCES : $valid;
    }

    /** @param array<string,mixed> $meta */
    private function detail(string $source, array $meta): string
    {
        return match ($source) {
            'term_start', 'term_end' => trim(__('calendar.term_number') . ' ' . (string) ($meta['term'] ?? '')),
            'assessment' => trim(implode(' · ', array_filter([
                (string) ($meta['class'] ?? ''),
                (string) ($meta['type'] ?? ''),
            ]))),
            'homework' => trim(implode(' · ', array_filter([
                (string) ($meta['class'] ?? ''),
                (string) ($meta['subject'] ?? ''),
            ]))),
            'task' => trim(implode(' · ', array_filter([
                (string) ($meta['reference'] ?? ''),
                (string) ($meta['priority'] ?? ''),
            ]))),
            'meeting' => trim(implode(' · ', array_filter([
                (string) ($meta['time'] ?? ''),
                (string) ($meta['location'] ?? ''),
            ]))),
            'review' => (string) ($meta['reason'] ?? ''),
            'event' => trim(implode(' · ', array_filter([
                (string) ($meta['event_type'] ?? ''),
                ($meta['span_days'] ?? null) !== null ? __('calendar.document_span', ['days' => (string) $meta['span_days']]) : '',
            ]))),
            default => '',
        };
    }
}
