<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-11.4 -- the calendar is an aggregation of authoritative records and can
 * be printed/exported without becoming a second copy of them.
 *
 * Real database, rolled-back transaction:
 *  - the calendar document is registered with the permission of the screen;
 *  - every entry is counted exactly once (no duplicated event);
 *  - the export window is the requested window, and an invalid one falls back
 *    to the current month instead of printing a lie;
 *  - a source filter is honoured in both the summary and the rows;
 *  - the printed row uses the document language (Arabic or English).
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Middleware\AcademicYearContext;
use App\Services\CalendarService;
use App\Services\Documents\DocumentIdentity;
use App\Services\Documents\DocumentRegistry;
use App\Services\Documents\Types\CalendarDocument;

$pdo = Database::connection();
$passed = 0;
$failed = 0;

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");

        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . "\n");
}

/** @return array<string,mixed>|null */
function blockOf(\App\Services\Documents\Document $document, string $type): ?array
{
    foreach ($document->blocks as $block) {
        if (($block['type'] ?? '') === $type) {
            return $block;
        }
    }

    return null;
}

fwrite(STDOUT, "Calendar export (REQ-11.4)\n");
fwrite(STDOUT, str_repeat('=', 60) . "\n");

$pdo->beginTransaction();
try {
    $year = $pdo->query('SELECT * FROM academic_years WHERE is_active = 1 LIMIT 1')->fetch();
    check($year !== false, 'An active academic year exists');
    AcademicYearContext::set($year);
    $yearId = (int) $year['id'];

    $identityAr = new DocumentIdentity(
        nameAr: 'مدرسة اختبار', nameEn: 'Test School', logoDataUri: null,
        ministry: '', directorate: '', administration: '', address: '', phone: '', email: '',
        yearLabel: (string) $year['label'], issueDate: date('d/m/Y'),
        locale: 'ar', showSignatures: false, showWatermark: false,
    );
    $identityEn = new DocumentIdentity(
        nameAr: 'مدرسة اختبار', nameEn: 'Test School', logoDataUri: null,
        ministry: '', directorate: '', administration: '', address: '', phone: '', email: '',
        yearLabel: (string) $year['label'], issueDate: date('d/m/Y'),
        locale: 'en', showSignatures: false, showWatermark: false,
    );

    $registry = new DocumentRegistry();
    check($registry->has('calendar'), 'The calendar document is registered');
    check($registry->make('calendar')->permission() === 'calendar.view',
        'The document requires the same permission as the screen');

    // Two school-owned entries in a window unlikely to hold other data.
    $token = 'CALDOC' . random_int(1000, 9999);
    $insert = $pdo->prepare(
        'INSERT INTO calendar_events
            (academic_year_id, title_en, title_ar, description_en, description_ar,
             event_type, starts_on, ends_on, all_day, audience, class_id, grade_id, created_by)
         VALUES (:year, :en, :ar, NULL, NULL, :type, :starts, :ends, 1, :audience, NULL, NULL, NULL)'
    );
    $insert->execute([
        'year' => $yearId, 'en' => $token . ' English', 'ar' => $token . ' عربي',
        'type' => 'event', 'starts' => '2031-03-05', 'ends' => '2031-03-05', 'audience' => 'all',
    ]);
    $insert->execute([
        'year' => $yearId, 'en' => $token . ' Second', 'ar' => $token . ' ثانٍ',
        'type' => 'holiday', 'starts' => '2031-03-07', 'ends' => '2031-03-08', 'audience' => 'all',
    ]);

    $service = new CalendarService();
    $from = '2031-03-01';
    $to = '2031-03-31';
    $expected = $service->between($yearId, $from, $to, ['event']);
    $expectedTokenRows = array_values(array_filter(
        $expected,
        static fn (array $item): bool => str_contains((string) $item['title_en'], $token)
    ));
    check(count($expectedTokenRows) === 2, 'The two inserted entries are authoritative calendar rows');

    // No authoritative row may be listed twice in the document.
    $fingerprints = array_map(
        static fn (array $item): string => $item['date'] . '|' . $item['source'] . '|' . $item['id'],
        $expectedTokenRows
    );
    check(count($fingerprints) === count(array_unique($fingerprints)),
        'The same record is not duplicated in the source aggregation');

    $type = new CalendarDocument();
    $document = $type->build(['from' => $from, 'to' => $to, 'sources' => 'event'], $identityAr);

    $table = blockOf($document, 'table');
    check($table !== null, 'The calendar document carries a table');
    check(count($table['rows'] ?? []) === count($expected),
        'Every authoritative entry appears exactly once', (string) count($table['rows'] ?? []) . ' vs ' . count($expected));
    check(count($table['rows'] ?? []) === count(array_unique(array_map(
        static fn (array $row): string => (string) $row[0]['value'] . '|' . (string) $row[1]['value'] . '|' . (string) $row[2]['value'],
        $table['rows'] ?? []
    ))), 'No printed line repeats another line');

    $summary = blockOf($document, 'summary');
    check($summary !== null, 'The calendar document carries a per-source summary');
    $sourceLabels = array_map(static fn (array $card): string => (string) $card['label'], $summary['cards'] ?? []);
    check($sourceLabels === [__('calendar.source_event')], 'The summary only lists the selected source');
    check((int) ($summary['cards'][0]['value'] ?? -1) === count($expected), 'The summary count equals the printed rows');

    $dates = array_map(static fn (array $row): string => (string) $row[0]['value'], $table['rows'] ?? []);
    check(count(array_filter($dates, static fn (string $date): bool => $date < $from || $date > $to)) === 0,
        'No printed entry falls outside the requested window');

    $titlesAr = implode("\n", array_map(static fn (array $row): string => (string) $row[2]['value'], $table['rows'] ?? []));
    check(str_contains($titlesAr, $token . ' عربي'), 'The Arabic document prints the Arabic title');

    $documentEn = $type->build(['from' => $from, 'to' => $to, 'sources' => 'event'], $identityEn);
    $tableEn = blockOf($documentEn, 'table');
    $titlesEn = implode("\n", array_map(static fn (array $row): string => (string) $row[2]['value'], $tableEn['rows'] ?? []));
    check(str_contains($titlesEn, $token . ' English'), 'The English document prints the English title');

    // A different source filter must exclude the school entries.
    $homeworkOnly = $type->build(['from' => $from, 'to' => $to, 'sources' => 'homework'], $identityEn);
    $homeworkTable = blockOf($homeworkOnly, 'table');
    $homeworkTitles = implode("\n", array_map(static fn (array $row): string => (string) $row[2]['value'], $homeworkTable['rows'] ?? []));
    check(!str_contains($homeworkTitles, $token), 'A source filter excludes the other sources');
    $homeworkSummary = blockOf($homeworkOnly, 'summary');
    check(array_map(static fn (array $card): string => (string) $card['label'], $homeworkSummary['cards'] ?? []) === [__('calendar.source_homework')],
        'The filtered summary names only the homework source');

    // An invalid window falls back to the current month, not to a fabricated one.
    $fallback = $type->build(['from' => 'not-a-date', 'to' => '2031-01-01'], $identityEn);
    check(($fallback->scope[__('calendar.document_from')] ?? '') === date('Y-m-01'), 'An invalid start falls back to the current month');
    check(($fallback->scope[__('calendar.document_to')] ?? '') === date('Y-m-t'), 'An invalid end falls back to the current month end');

    // A range that contains nothing prints an honest empty note.
    $empty = $type->build(['from' => '2032-01-01', 'to' => '2032-01-02', 'sources' => 'event'], $identityEn);
    check($empty->isEmpty(), 'An empty period produces no table rows');
    $note = blockOf($empty, 'notes');
    check($note !== null && (string) ($note['text'] ?? '') === __('calendar.document_empty'),
        'An empty period says so instead of printing a blank table');
} catch (Throwable $e) {
    check(false, 'Calendar export ran to completion', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "Calendar export: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
