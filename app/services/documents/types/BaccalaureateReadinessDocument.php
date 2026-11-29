<?php

declare(strict_types=1);

namespace App\Services\Documents\Types;

use App\Middleware\AcademicYearContext;
use App\Repositories\StudentRepository;
use App\Services\BaccalaureateReadinessService;
use App\Services\Documents\Document;
use App\Services\Documents\DocumentIdentity;
use RuntimeException;

/**
 * Baccalaureate readiness as a document.
 *
 * Two honest shapes from the same engine:
 *  - a class roster when `class_id` is given (bulk scope);
 *  - one student's explained requirements when `student_id` is given.
 *
 * The printed figures are read from BaccalaureateReadinessService, the same
 * service the screen uses, so paper and screen can never disagree.
 */
final class BaccalaureateReadinessDocument extends DocumentType
{
    public function key(): string
    {
        return 'baccalaureate-readiness';
    }

    public function permission(): string
    {
        return 'exams.view';
    }

    public function classification(): string
    {
        return 'confidential';
    }

    public function signatures(): array
    {
        return ['student_affairs', 'principal'];
    }

    public function bulkScopes(array $params): array
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            return [];
        }

        $classes = (new BaccalaureateReadinessService())->classes($yearId);

        return self::scopes([
            'classes' => [
                'label' => __('document.bulk_by_class'),
                'items' => array_map(static fn (array $row): array => [
                    'label' => trim($row['name'] . ' — ' . $row['pathway_label_ar']),
                    'params' => ['class_id' => (string) $row['id']],
                ], $classes),
            ],
        ]);
    }

    public function build(array $params, DocumentIdentity $identity): Document
    {
        $yearId = $this->activeYearId();
        $locale = $identity->locale;
        $studentId = (int) ($params['student_id'] ?? 0);

        $service = new BaccalaureateReadinessService();

        if ($studentId > 0) {
            return $this->studentDocument($service, $studentId, $yearId, $identity, $locale);
        }

        return $this->classDocument($service, (int) ($params['class_id'] ?? 0), $yearId, $identity, $locale);
    }

    private function classDocument(
        BaccalaureateReadinessService $service,
        int $classId,
        int $yearId,
        DocumentIdentity $identity,
        string $locale
    ): Document {
        if ($classId <= 0) {
            throw new RuntimeException('document_not_found');
        }
        $classes = array_values(array_filter(
            $service->classes($yearId),
            static fn (array $row): bool => $row['id'] === $classId
        ));
        if ($classes === []) {
            throw new RuntimeException('document_not_found');
        }
        $class = $classes[0];
        $readiness = $service->readiness($yearId, $classId);
        $rows = $readiness['rows'];
        $summary = $readiness['summary'];

        $document = new Document(
            key: $this->key(),
            title: $this->title(),
            subtitle: trim(($locale === 'ar' ? $class['grade_ar'] : $class['grade_en']) . ' — ' . $class['name'], ' —'),
            orientation: 'landscape',
            scope: array_filter([
                __('document.academic_year') => $identity->yearLabel,
                __('baccalaureate.class') => (string) $class['name'],
                __('baccalaureate.pathway') => $locale === 'ar' ? $class['pathway_label_ar'] : $class['pathway_en'],
                __('baccalaureate.required_threshold') => $class['completion_percent'] . '%',
            ], static fn (string $value): bool => trim($value) !== ''),
            filename: 'baccalaureate-readiness-' . $classId,
            meta: ['sheet_name' => __('document.title.baccalaureate-readiness'), 'repeat_title' => true],
        );

        $document->addBlock([
            'type' => 'summary',
            'per_row' => 4,
            'cards' => [
                ['label' => __('baccalaureate.total'), 'value' => (string) $summary['total'], 'numeric' => true],
                ['label' => __('baccalaureate.eligible'), 'value' => (string) $summary['eligible'], 'numeric' => true],
                ['label' => __('baccalaureate.not_eligible'), 'value' => (string) $summary['not_eligible'], 'numeric' => true],
                ['label' => __('baccalaureate.pending'), 'value' => (string) $summary['pending'], 'numeric' => true],
            ],
        ]);

        $componentKeys = (array) $class['component_keys'];
        $columns = self::fitWidths([
            ['label' => __('students.code'), 'width' => 22],
            ['label' => __('students.full_name'), 'width' => 52],
            ...array_map(
                static fn (string $key): array => [
                    'label' => __('baccalaureate.component_' . $key),
                    'width' => 24,
                    'align' => 'center',
                ],
                $componentKeys
            ),
            ['label' => __('baccalaureate.eligibility'), 'width' => 34],
        ], true);

        $tableRows = [];
        foreach ($rows as $row) {
            $cells = [
                ['value' => self::present($row['student_code'] ?? null), 'class' => 'cell-num'],
                ['value' => self::present($row['full_name'] ?? null), 'class' => 'cell-strong'],
            ];
            foreach ($componentKeys as $componentKey) {
                $component = $row['components'][$componentKey] ?? null;
                $cells[] = [
                    'value' => $component === null || (int) $component['expected'] === 0
                        ? '—'
                        : $component['recorded'] . '/' . $component['expected'] . ' · ' . $component['percent'] . '%',
                    'class' => 'cell-num',
                ];
            }
            $cells[] = [
                'value' => __(match ($row['eligibility']) {
                    'eligible' => 'baccalaureate.status_eligible',
                    'not_eligible' => 'baccalaureate.status_not_eligible',
                    'pending' => 'baccalaureate.status_pending',
                    default => 'baccalaureate.status_not_applicable',
                }),
                'class' => '',
            ];
            $tableRows[] = $cells;
        }

        if ($tableRows !== []) {
            $document->addBlock([
                'type' => 'table',
                'columns' => $columns,
                'rows' => $tableRows,
            ]);
        } else {
            $document->addBlock(['type' => 'notes', 'text' => __('document.no_data')]);
        }

        $document->signatures = $this->signatures();

        return $document;
    }

    private function studentDocument(
        BaccalaureateReadinessService $service,
        int $studentId,
        int $yearId,
        DocumentIdentity $identity,
        string $locale
    ): Document {
        $student = (new StudentRepository())->find($studentId);
        if ($student === null) {
            throw new RuntimeException('document_not_found');
        }

        try {
            $detail = $service->student($studentId, $yearId);
        } catch (RuntimeException) {
            throw new RuntimeException('document_not_found');
        }

        $document = new Document(
            key: $this->key(),
            title: $this->title(),
            subtitle: (string) $student['full_name'] . ' — ' . (string) $detail['class_name'],
            orientation: 'portrait',
            scope: array_filter([
                __('document.academic_year') => $identity->yearLabel,
                __('students.code') => (string) $student['student_code'],
                __('baccalaureate.pathway') => $locale === 'ar' ? (string) $detail['pathway_ar'] : (string) $detail['pathway_en'],
                __('baccalaureate.required_threshold') => (string) $detail['rules']['completion_percent'] . '%',
            ], static fn (string $value): bool => trim($value) !== ''),
            filename: 'baccalaureate-readiness-' . $studentId,
        );

        $document->addBlock([
            'type' => 'summary',
            'per_row' => 3,
            'cards' => [
                [
                    'label' => __('baccalaureate.eligibility'),
                    'value' => __(match ($detail['eligibility']) {
                        'eligible' => 'baccalaureate.status_eligible',
                        'not_eligible' => 'baccalaureate.status_not_eligible',
                        'pending' => 'baccalaureate.status_pending',
                        default => 'baccalaureate.status_not_applicable',
                    }),
                    'numeric' => false,
                ],
                [
                    'label' => __('baccalaureate.subjects_met'),
                    'value' => ($detail['subject_met_count'] ?? 0) . '/' . ($detail['subject_scheduled_count'] ?? 0),
                    'numeric' => true,
                ],
                [
                    'label' => __('baccalaureate.rule_lowest'),
                    'value' => $detail['subject_lowest_percent'] === null ? '—' : $detail['subject_lowest_percent'] . '%',
                    'numeric' => true,
                ],
            ],
        ]);

        // The statutory per-subject condition prints before the mark
        // components: it is the condition that decides the sitting.
        if ((array) ($detail['subject_eligibility'] ?? []) !== []) {
            $ruleRows = [];
            foreach ((array) $detail['subject_eligibility'] as $subjectRule) {
                $ruleRows[] = [
                    ['value' => $locale === 'ar' ? (string) $subjectRule['name_ar'] : (string) $subjectRule['name_en'], 'class' => 'cell-strong'],
                    ['value' => (string) $subjectRule['expected'], 'class' => 'cell-num'],
                    ['value' => (string) $subjectRule['recorded'], 'class' => 'cell-num'],
                    ['value' => (string) $subjectRule['required'], 'class' => 'cell-num'],
                    ['value' => $subjectRule['percent'] . '% · ' . __($subjectRule['met'] ? 'baccalaureate.rule_met' : 'baccalaureate.rule_short'), 'class' => 'cell-num'],
                ];
            }
            $document->addBlock([
                'type' => 'table',
                'title' => __('baccalaureate.rule_title'),
                'columns' => self::fitWidths([
                    ['label' => __('assessments.subject'), 'width' => 60],
                    ['label' => __('baccalaureate.subject_expected'), 'width' => 22, 'align' => 'center'],
                    ['label' => __('baccalaureate.subject_recorded'), 'width' => 22, 'align' => 'center'],
                    ['label' => __('baccalaureate.rule_required_short'), 'width' => 20, 'align' => 'center'],
                    ['label' => __('baccalaureate.eligibility'), 'width' => 36],
                ]),
                'rows' => $ruleRows,
            ]);
            $document->addBlock([
                'type' => 'notes',
                'text' => __('baccalaureate.rule_counted_note', [
                    'statuses' => implode(' / ', array_map(static fn ($s): string => __('assessments.status_' . $s), ['scored'])),
                ]),
            ]);
        }

        $componentRows = [];
        foreach ((array) $detail['component_keys'] as $componentKey) {
            $component = $detail['components'][$componentKey] ?? null;
            if ($component === null) {
                continue;
            }
            $componentRows[] = [
                ['value' => __('baccalaureate.component_' . $componentKey), 'class' => 'cell-strong'],
                ['value' => (string) $component['expected'], 'class' => 'cell-num'],
                ['value' => (string) $component['recorded'], 'class' => 'cell-num'],
                ['value' => $component['percent'] === null ? '—' : $component['percent'] . '%', 'class' => 'cell-num'],
                [
                    'value' => __(match ($component['status']) {
                        'met' => 'baccalaureate.component_met',
                        'short' => 'baccalaureate.component_short',
                        default => 'baccalaureate.not_scheduled_short',
                    }),
                    'class' => '',
                ],
            ];
        }

        if ($componentRows !== []) {
            $document->addBlock([
                'type' => 'table',
                'title' => __('baccalaureate.year_work_title'),
                'columns' => self::fitWidths([
                    ['label' => __('baccalaureate.requirements'), 'width' => 60],
                    ['label' => __('baccalaureate.subject_expected'), 'width' => 24, 'align' => 'center'],
                    ['label' => __('baccalaureate.subject_recorded'), 'width' => 24, 'align' => 'center'],
                    ['label' => __('baccalaureate.subject_completion'), 'width' => 30, 'align' => 'center'],
                    ['label' => __('baccalaureate.component_status'), 'width' => 40],
                ]),
                'rows' => $componentRows,
            ]);
        } else {
            $document->addBlock(['type' => 'notes', 'text' => __('baccalaureate.explain_not_applicable')]);
        }

        if ((array) $detail['subjects'] !== []) {
            $subjectRows = [];
            foreach ($detail['subjects'] as $subject) {
                $subjectRows[] = [
                    ['value' => $locale === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en'], 'class' => 'cell-strong'],
                    ['value' => (string) $subject['expected'], 'class' => 'cell-num'],
                    ['value' => (string) $subject['recorded'], 'class' => 'cell-num'],
                    ['value' => $subject['percent'] === null ? '—' : $subject['percent'] . '%', 'class' => 'cell-num'],
                    ['value' => $subject['average_percent'] === null ? '—' : number_format((float) $subject['average_percent'], 1) . '%', 'class' => 'cell-num'],
                ];
            }
            $document->addBlock([
                'type' => 'table',
                'title' => __('baccalaureate.subjects_title'),
                'columns' => self::fitWidths([
                    ['label' => __('assessments.subject'), 'width' => 70],
                    ['label' => __('baccalaureate.subject_expected'), 'width' => 22, 'align' => 'center'],
                    ['label' => __('baccalaureate.subject_recorded'), 'width' => 22, 'align' => 'center'],
                    ['label' => __('baccalaureate.subject_completion'), 'width' => 30, 'align' => 'center'],
                    ['label' => __('baccalaureate.subject_average'), 'width' => 38, 'align' => 'center'],
                ]),
                'rows' => $subjectRows,
            ]);
        }

        // Article 7: the recorded certificate total, with the year each best
        // mark came from and how many attempts produced it. Printed so a
        // guardian can check the number against the sittings, not just trust
        // a percentage.
        $final = (array) ($detail['final_result'] ?? []);
        if ((array) ($final['subjects'] ?? []) !== []) {
            $finalRows = [];
            foreach ((array) $final['subjects'] as $mark) {
                $finalRows[] = [
                    ['value' => $locale === 'ar' ? (string) $mark['name_ar'] : (string) $mark['name_en'], 'class' => 'cell-strong'],
                    ['value' => number_format((float) $mark['score'], 2), 'class' => 'cell-num'],
                    ['value' => number_format((float) $mark['max_score'], 2), 'class' => 'cell-num'],
                    ['value' => (string) ($mark['exam_year'] ?? '—'), 'class' => 'cell-num'],
                    ['value' => (string) ($mark['attempts'] ?? 1), 'class' => 'cell-num'],
                ];
            }
            $document->addBlock([
                'type' => 'table',
                'title' => __('baccalaureate.final_title'),
                'columns' => self::fitWidths([
                    ['label' => __('assessments.subject'), 'width' => 62],
                    ['label' => __('baccalaureate.final_mark'), 'width' => 22, 'align' => 'center'],
                    ['label' => __('baccalaureate.final_max'), 'width' => 22, 'align' => 'center'],
                    ['label' => __('baccalaureate.final_year'), 'width' => 26, 'align' => 'center'],
                    ['label' => __('baccalaureate.final_attempts'), 'width' => 20, 'align' => 'center'],
                ]),
                'rows' => $finalRows,
            ]);
            $document->addBlock([
                'type' => 'notes',
                'text' => __('baccalaureate.final_doc_note', [
                    'total' => number_format((float) $final['total'], 2),
                    'max' => number_format((float) $final['max_total'], 2),
                    'scope' => __($final['attempt_scope'] === 'all_years'
                        ? 'baccalaureate.final_scope_all_years'
                        : 'baccalaureate.final_scope_same_year'),
                ]),
            ]);
        }

        // Article 10 facts print with the record they affect: a year that is
        // not counted, a second opportunity still available, and excused
        // absences that have no approved case behind them.
        $article10 = (array) ($detail['article10'] ?? []);
        if ($article10 !== []) {
            $article10Note = __('article10.readiness_note', [
                'approved' => (string) ($article10['approved'] ?? 0),
                'pending' => (string) ($article10['pending'] ?? 0),
                'excused' => (string) ($article10['excused_absences'] ?? 0),
            ]);
            if (!empty($article10['year_not_counted'])) {
                $article10Note .= ' ' . __('article10.year_not_counted');
            }
            if (!empty($article10['second_opportunity_available'])) {
                $article10Note .= ' ' . __('article10.second_available');
            }
            if (!empty($article10['unsupported_excused'])) {
                $article10Note .= ' ' . __('article10.unsupported_excused');
            }
            $document->addBlock([
                'type' => 'notes',
                'title' => __('article10.readiness_title'),
                'text' => $article10Note,
            ]);
        }

        $document->addBlock(['type' => 'notes', 'text' => __('baccalaureate.weights_note')]);
        $document->signatures = $this->signatures();

        return $document;
    }
}

