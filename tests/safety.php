<?php

declare(strict_types=1);

/**
 * Safety inspections: checklist, findings, correction, verification, closure.
 *
 * The test drives the real services inside a transaction that is always
 * rolled back.
 *
 * What it deliberately tries to break:
 *  - an inspection needs a valid area and a date that is not in the future;
 *  - a checklist line needs a label and an explicit result;
 *  - a finding needs a severity and a real description; its checklist line
 *    cannot come from another inspection;
 *  - correction needs a note, and verification needs a different person;
 *  - closure needs a checklist, no open finding and no merely corrected one;
 *  - a closed inspection accepts nothing new.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\SafetyRepository;
use App\Services\SafetyService;

$passed = 0;
$failed = 0;

function check(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");

        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}\n");
}

function refuses(callable $action, string $expected, string $label): void
{
    try {
        $action();
        check(false, $label . ' (nothing was refused)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $expected, $label . ' [' . $e->getMessage() . ']');
    }
}

$db = Database::connection();
$service = new SafetyService();
$repo = new SafetyRepository();
$actorId = (int) ($db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
$verifierId = (int) ($db->query("SELECT id FROM users WHERE is_active = 1 AND id <> {$actorId} ORDER BY id LIMIT 1")->fetchColumn() ?: 0);

$db->beginTransaction();
try {
    check($actorId > 0 && $verifierId > 0, 'Two active users exist (inspector and independent verifier)');
    $unresolvedBefore = $repo->summary()['unresolved'];

    fwrite(STDOUT, "\nInspections\n");
    refuses(fn () => $service->createInspection('roof', date('Y-m-d'), null, $actorId), 'invalid_area', 'An unknown area is refused');
    refuses(fn () => $service->createInspection('buildings', '2026-02-30', null, $actorId), 'invalid_date', 'An impossible date is refused');
    refuses(fn () => $service->createInspection('buildings', date('Y-m-d', strtotime('+1 day')), null, $actorId), 'future_inspection', 'A future inspection is refused');
    refuses(fn () => $service->createInspection('buildings', date('Y-m-d'), str_repeat('x', 2001), $actorId), 'field_too_long', 'An over-long summary is refused');

    $created = $service->createInspection('laboratories', date('Y-m-d'), 'Term one laboratory safety check.', $actorId);
    $inspection = $repo->findInspection($created['id']);
    check($inspection !== null, 'The inspection is stored');
    check((bool) preg_match('/^SI-\d{4}-\d{5}$/', (string) $inspection['reference']), 'The reference follows SI-YYYY-NNNNN [' . $inspection['reference'] . ']');
    check((string) $inspection['status'] === 'open', 'A new inspection is open');
    check((int) $inspection['inspector_id'] === $actorId, 'The inspector is recorded');
    check((int) $inspection['check_count'] === 0, 'A new inspection has no checklist yet');

    fwrite(STDOUT, "\nChecklist\n");
    refuses(fn () => $service->addCheckItem($inspection, 'ok', 'pass', null, $actorId), 'label_required', 'A check label shorter than three characters is refused');
    refuses(fn () => $service->addCheckItem($inspection, 'Gas shut-off valve', 'maybe', null, $actorId), 'invalid_result', 'An unknown result is refused');
    refuses(fn () => $service->addCheckItem($inspection, 'Gas shut-off valve', 'pass', str_repeat('x', 501), $actorId), 'field_too_long', 'An over-long check note is refused');

    $passItem = $service->addCheckItem($inspection, 'Emergency exits unobstructed', 'pass', null, $actorId);
    $failItem = $service->addCheckItem($inspection, 'Gas shut-off valve accessible', 'fail', 'Valve blocked by a cabinet.', $actorId);
    $checks = $repo->checkItems((int) $inspection['id']);
    check(count($checks) === 2, 'Both checklist lines are stored');
    check((int) $checks[0]['sort_order'] === 1 && (int) $checks[1]['sort_order'] === 2, 'Checklist lines keep their order');
    check((string) $checks[1]['result'] === 'fail', 'The failed line keeps its result');
    check(str_contains((string) $checks[1]['note'], 'cabinet'), 'The check note is kept');

    fwrite(STDOUT, "\nFindings\n");
    refuses(fn () => $service->addFinding($inspection, 'severe', 'Valve blocked.', null, null, null, $actorId), 'invalid_severity', 'An unknown severity is refused');
    refuses(fn () => $service->addFinding($inspection, 'high', 'bad', null, null, null, $actorId), 'description_required', 'A description shorter than five characters is refused');
    refuses(fn () => $service->addFinding($inspection, 'high', 'Valve blocked by a cabinet.', null, '2026-02-30', null, $actorId), 'invalid_date', 'An impossible due date is refused');

    $otherInspection = $service->createInspection('classrooms', date('Y-m-d'), null, $actorId);
    $otherChecks = $repo->checkItems((int) $otherInspection['id']);
    $otherItem = $service->addCheckItem($repo->findInspection((int) $otherInspection['id']), 'Windows close', 'pass', null, $actorId);
    refuses(
        fn () => $service->addFinding($inspection, 'high', 'Valve blocked by a cabinet.', null, null, $otherItem, $actorId),
        'unknown_check_item',
        'A finding cannot point at another inspection\'s checklist line'
    );

    $findingId = $service->addFinding(
        $inspection,
        'high',
        'Gas shut-off valve is blocked by a cabinet.',
        'Move the cabinet and mark the valve zone.',
        date('Y-m-d', strtotime('+7 days')),
        $failItem,
        $actorId
    );
    $finding = $repo->findFinding($findingId);
    check($finding !== null, 'The finding is stored');
    check((string) $finding['status'] === 'open', 'A new finding is open');
    check((int) $finding['check_item_id'] === $failItem, 'The finding keeps its checklist line');
    check((int) $finding['created_by'] === $actorId, 'The raiser is recorded');

    fwrite(STDOUT, "\nCorrection and verification\n");
    refuses(fn () => $service->correct($finding, 'ok', $actorId), 'correction_note_required', 'A correction note shorter than five characters is refused');
    $service->correct($finding, 'Cabinet moved two metres away; floor marked.', $actorId);
    $finding = $repo->findFinding($findingId);
    check((string) $finding['status'] === 'corrected', 'The finding is corrected');
    check((int) $finding['corrected_by'] === $actorId, 'The corrector is recorded');
    check(str_contains((string) $finding['correction_note'], 'Cabinet moved'), 'The correction note is kept');
    refuses(fn () => $service->correct($finding, 'Corrected twice.', $actorId), 'invalid_transition', 'A corrected finding cannot be corrected twice');

    refuses(fn () => $service->verify($finding, 'Seen and accepted.', $actorId), 'verifier_must_differ', 'The corrector cannot verify their own work');
    refuses(fn () => $service->verify($finding, 'ok', $verifierId), 'verification_note_required', 'A verification note shorter than five characters is refused');
    $service->verify($finding, 'Valve zone seen clear on a second visit.', $verifierId);
    $finding = $repo->findFinding($findingId);
    check((string) $finding['status'] === 'verified', 'The finding is verified');
    check((int) $finding['verified_by'] === $verifierId, 'The independent verifier is recorded');
    refuses(fn () => $service->verify($finding, 'Verified twice.', $verifierId), 'invalid_transition', 'A verified finding cannot be verified twice');

    fwrite(STDOUT, "\nClosure\n");
    $secondFinding = $service->addFinding($inspection, 'medium', 'Spill kit is past its refill date.', null, null, null, $actorId);
    $inspection = $repo->findInspection($created['id']);
    refuses(fn () => $service->close($inspection, $verifierId), 'findings_open', 'An inspection with an open finding cannot close');
    $second = $repo->findFinding($secondFinding);
    $service->correct($second, 'Spill kit replaced and refill date logged.', $actorId);
    $inspection = $repo->findInspection($created['id']);
    refuses(fn () => $service->close($inspection, $verifierId), 'findings_unverified', 'A merely corrected finding blocks closure');
    $second = $repo->findFinding($secondFinding);
    $service->verify($second, 'New kit seen in place.', $verifierId);

    $empty = $service->createInspection('playground', date('Y-m-d'), null, $actorId);
    refuses(
        fn () => $service->close($repo->findInspection((int) $empty['id']), $verifierId),
        'checklist_required',
        'An inspection with no checklist cannot close'
    );

    $inspection = $repo->findInspection($created['id']);
    $service->close($inspection, $verifierId);
    $inspection = $repo->findInspection($created['id']);
    check((string) $inspection['status'] === 'closed', 'The inspection is closed');
    check((int) $inspection['closed_by'] === $verifierId, 'The closer is recorded');
    check($inspection['closed_at'] !== null, 'The closure time is recorded');
    refuses(fn () => $service->close($inspection, $verifierId), 'invalid_transition', 'A closed inspection cannot close twice');
    refuses(fn () => $service->addCheckItem($inspection, 'A late check', 'pass', null, $actorId), 'inspection_closed', 'A closed inspection accepts no checklist line');
    refuses(
        fn () => $service->addFinding($inspection, 'low', 'A late finding.', null, null, null, $actorId),
        'inspection_closed',
        'A closed inspection accepts no finding'
    );
    refuses(fn () => $service->correct($repo->findFinding($secondFinding), 'A late correction.', $actorId), 'inspection_closed', 'A closed inspection accepts no correction');

    fwrite(STDOUT, "\nSummary\n");
    $summary = $repo->summary();
    check($summary['open'] >= 1 && $summary['closed'] >= 1, 'The summary counts open and closed inspections');
    check($summary['unresolved'] === $unresolvedBefore, 'The test leaves no unresolved finding behind');

    check($db->inTransaction(), 'The test still owns its transaction at the end');
} catch (Throwable $e) {
    fwrite(STDERR, "\nFATAL: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    $failed++;
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
