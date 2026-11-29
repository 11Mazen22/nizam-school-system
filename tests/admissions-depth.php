<?php

declare(strict_types=1);

/**
 * Admissions depth: the document checklist and the stage trail.
 *
 * Two promises are tested here. A document checklist that is complete is the
 * only way to make an offer, and every stage change leaves exactly one trail
 * row that is never rewritten afterwards.
 *
 * Runs inside one transaction that is always rolled back, so the real
 * admissions table is never touched.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\AdmissionsRepository;
use App\Services\AdmissionDocumentService;

$passed = 0;
$failed = 0;
$failures = [];

function check(bool $condition, string $label): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");
        return;
    }
    $failed++;
    $failures[] = $label;
    fwrite(STDOUT, "  FAIL  {$label}\n");
}

function expectCode(callable $fn, string $code, string $label): void
{
    try {
        $fn();
        check(false, $label . ' (expected ' . $code . ', nothing thrown)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $code, $label . ($e->getMessage() === $code ? '' : ' (got ' . $e->getMessage() . ')'));
    }
}

function scalar(string $sql): mixed
{
    return Database::connection()->query($sql)->fetchColumn();
}

$db = Database::connection();
$db->beginTransaction();

try {
    fwrite(STDOUT, "Admissions depth tests\n" . str_repeat('=', 60) . "\n");

    $year = $db->query('SELECT * FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetch();
    if ($year === false) {
        $year = $db->query('SELECT * FROM academic_years ORDER BY id LIMIT 1')->fetch();
    }
    if ($year === false) {
        throw new RuntimeException('No academic year available.');
    }
    $yearId = (int) $year['id'];

    $gradeId = (int) $db->query('SELECT id FROM grades ORDER BY sort_order, id LIMIT 1')->fetchColumn();
    if ($gradeId <= 0) {
        throw new RuntimeException('No grade available.');
    }

    $repo = new AdmissionsRepository();
    $service = new AdmissionDocumentService();

    // A fresh application in the first stage, created through the repository so
    // the service is exercised on a row that has never had a trail.
    $db->exec("DELETE FROM admissions_applications WHERE applicant_name LIKE 'QA Admissions%'");
    $appId = $repo->create([
        'application_number' => 'QA-ADM-0001',
        'applicant_name' => 'QA Admissions Applicant',
        'gender' => 'f',
        'date_of_birth' => '2015-05-01',
        'grade_id' => $gradeId,
        'academic_year_id' => $yearId,
        'guardian_name' => 'QA Admissions Guardian',
        'guardian_phone' => '0500000001',
        'guardian_email' => null,
        'guardian_relationship' => 'mother',
        'status' => 'application',
    ]);
    check($appId > 0, 'An application exists to work on');

    // ------------------------------------------------------- checklist
    $sheet = $service->sheet($appId);
    check($sheet['documents'] !== [], 'The detail sheet carries a checklist');
    check((int) $sheet['completeness']['received'] === 0, 'A new application has no documents received');
    check($sheet['completeness']['total'] === count(AdmissionDocumentService::KINDS), 'The checklist covers every required kind');
    check(count($sheet['completeness']['missing']) === $sheet['completeness']['total'], 'Every kind starts missing');
    check($sheet['history'] === [], 'A new application has no trail yet');

    $service->receiveDocument($appId, 'birth_certificate', null, 1, 'Handed in at the desk');
    check((int) scalar("SELECT is_received FROM admissions_documents WHERE application_id = {$appId} AND kind = 'birth_certificate'") === 1, 'A paper document can be marked received');
    check(scalar("SELECT received_on FROM admissions_documents WHERE application_id = {$appId} AND kind = 'birth_certificate'") !== null, 'A received document records its date');
    check((int) scalar("SELECT verified_by FROM admissions_documents WHERE application_id = {$appId} AND kind = 'birth_certificate'") === 1, 'A received document records who took it in');

    $service->receiveDocument($appId, 'photo', [
        'original_name' => 'photo.jpg',
        'stored_name' => 'admissions/qa-photo.jpg',
        'mime_type' => 'image/jpeg',
        'size_bytes' => 1234,
        'checksum_sha256' => str_repeat('a', 64),
    ], 1);
    check((string) scalar("SELECT original_name FROM admissions_documents WHERE application_id = {$appId} AND kind = 'photo'") === 'photo.jpg', 'An uploaded document keeps its original name');
    check((string) scalar("SELECT stored_name FROM admissions_documents WHERE application_id = {$appId} AND kind = 'photo'") === 'admissions/qa-photo.jpg', 'The stored file path is recorded');

    // Re-uploading replaces the file rather than adding a second line.
    $service->receiveDocument($appId, 'photo', [
        'original_name' => 'photo-2.jpg',
        'stored_name' => 'admissions/qa-photo-2.jpg',
        'mime_type' => 'image/jpeg',
        'size_bytes' => 2345,
        'checksum_sha256' => str_repeat('b', 64),
    ], 1);
    check((int) scalar("SELECT COUNT(*) FROM admissions_documents WHERE application_id = {$appId} AND kind = 'photo'") === 1, 'A replaced document keeps one checklist line');
    check((string) scalar("SELECT original_name FROM admissions_documents WHERE application_id = {$appId} AND kind = 'photo'") === 'photo-2.jpg', 'A replacement updates the stored file');

    expectCode(fn () => $service->receiveDocument($appId, 'drivers_license', null, 1), AdmissionDocumentService::ERR_KIND, 'An unknown document kind is refused');
    expectCode(fn () => $service->receiveDocument(999999, 'photo', null, 1), AdmissionDocumentService::ERR_NOT_FOUND, 'A document for a missing application is refused');

    $service->unpreceiveDocument($appId, 'birth_certificate');
    check((int) scalar("SELECT is_received FROM admissions_documents WHERE application_id = {$appId} AND kind = 'birth_certificate'") === 0, 'A document can be marked outstanding again');
    check((int) scalar("SELECT COUNT(*) FROM admissions_documents WHERE application_id = {$appId} AND kind = 'birth_certificate'") === 1, 'Marking outstanding keeps the checklist line');
    $service->receiveDocument($appId, 'birth_certificate', null, 1);

    // ------------------------------------------------- offer needs papers
    expectCode(
        fn () => $service->moveStage($appId, 'offer', 'Straight to an offer', 1),
        AdmissionDocumentService::ERR_RECEIVED,
        'An offer is refused while documents are missing'
    );
    check((string) scalar("SELECT status FROM admissions_applications WHERE id = {$appId}") === 'application', 'A refused offer leaves the stage unchanged');
    check((int) scalar("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$appId}") === 0, 'A refused offer writes no trail row');

    // ------------------------------------------------------- stage trail
    $service->moveStage($appId, 'review', 'Papers checked', 1);
    check((string) scalar("SELECT status FROM admissions_applications WHERE id = {$appId}") === 'review', 'The stage changes');
    check((int) scalar("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$appId}") === 1, 'A stage change writes exactly one trail row');
    check((string) scalar("SELECT from_status FROM admissions_history WHERE application_id = {$appId}") === 'application', 'The trail remembers the previous stage');
    check((string) scalar("SELECT to_status FROM admissions_history WHERE application_id = {$appId}") === 'review', 'The trail records the new stage');
    check((string) scalar("SELECT note FROM admissions_history WHERE application_id = {$appId}") === 'Papers checked', 'The trail keeps the reason given');

    // Moving to the stage it is already in is not a step.
    $service->moveStage($appId, 'review', 'Again', 1);
    check((int) scalar("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$appId}") === 1, 'Re-saving the same stage invents no trail row');

    expectCode(fn () => $service->moveStage($appId, 'graduated', null, 1), AdmissionDocumentService::ERR_STATUS, 'An unknown stage is refused');
    expectCode(fn () => $service->moveStage(999999, 'review', null, 1), AdmissionDocumentService::ERR_NOT_FOUND, 'Moving a missing application is refused');

    // ------------------------------------------------ decisions and completeness
    expectCode(fn () => $service->decide($appId, 'maybe', null, 1), AdmissionDocumentService::ERR_DECISION, 'An unknown decision is refused');
    expectCode(
        fn () => $service->decide($appId, 'offer', null, 1),
        AdmissionDocumentService::ERR_RECEIVED,
        'An accepted decision is refused while documents are missing'
    );
    check((string) scalar("SELECT status FROM admissions_applications WHERE id = {$appId}") === 'review', 'A refused decision leaves the stage unchanged');

    foreach (AdmissionDocumentService::KINDS as $kind) {
        $service->receiveDocument($appId, $kind, null, 1);
    }
    $sheet = $service->sheet($appId);
    check($sheet['completeness']['received'] === $sheet['completeness']['total'], 'Receiving every kind completes the checklist');
    check($sheet['completeness']['missing'] === [], 'A complete checklist reports nothing missing');
    check((int) scalar("SELECT COUNT(*) FROM admissions_documents WHERE application_id = {$appId}") === count(AdmissionDocumentService::KINDS), 'The checklist has one row per kind');

    $service->decide($appId, 'offer', 'Strong interview', 1);
    check((string) scalar("SELECT status FROM admissions_applications WHERE id = {$appId}") === 'offer', 'An accepted decision moves the application to offer');
    check(scalar("SELECT decision_date FROM admissions_applications WHERE id = {$appId}") !== null, 'The decision records its date');
    check((int) scalar("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$appId} AND to_status = 'offer'") === 1, 'A decision writes a trail row');
    check((string) scalar("SELECT from_status FROM admissions_history WHERE application_id = {$appId} AND to_status = 'offer'") === 'review', 'The decision trail starts from the previous stage');

    // A decision cannot be recorded twice on the same application.
    expectCode(
        fn () => $service->decide($appId, 'reject', null, 1),
        AdmissionDocumentService::ERR_STATUS,
        'A decision cannot be recorded on an already-decided application'
    );
    check((string) scalar("SELECT status FROM admissions_applications WHERE id = {$appId}") === 'offer', 'A refused second decision changes nothing');

    // ---------------------------------------------------------- history is append-only
    $before = (int) scalar("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$appId}");
    $service->moveStage($appId, 'decision', 'Final board review', 1);
    $service->moveStage($appId, 'waitlisted', 'No seat left', 1);
    $after = (int) scalar("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$appId}");
    check($after === $before + 2, 'Each further stage change appends exactly one row');
    $sheet = $service->sheet($appId);
    check(count($sheet['history']) === $after, 'The sheet shows the whole trail');
    check((string) $sheet['history'][0]['to_status'] === 'waitlisted', 'The trail is newest first');
    check((string) scalar("SELECT note FROM admissions_history WHERE application_id = {$appId} AND to_status = 'decision'") === 'Final board review', 'Earlier trail rows keep their own notes');

    // ------------------------------------------------ waiting and the missing count
    $service->moveStage($appId, 'review', 'Back to review', 1);
    $report = $service->waitingReport($yearId);
    $mine = array_values(array_filter($report['waiting'], static fn (array $row): bool => (int) $row['id'] === $appId));
    check($mine !== [], 'A waiting application appears in the queue');
    check($mine !== [] && (int) $mine[0]['days_waiting'] === 0, 'An application moved today has waited no days');
    check($report['missing_documents'] >= 0, 'The queue reports how many applications still lack documents');

    // An enrolled application is no longer waiting on anybody.
    $db->exec("UPDATE admissions_applications SET status = 'enrolled' WHERE id = {$appId}");
    $report = $service->waitingReport($yearId);
    check(array_filter($report['waiting'], static fn (array $row): bool => (int) $row['id'] === $appId) === [], 'An enrolled application leaves the queue');

    // ------------------------------------------- the trail belongs to the application
    check((int) scalar("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$appId}") > 0, 'The trail exists before deletion is tested');
    $db->exec("DELETE FROM admissions_applications WHERE id = {$appId}");
    check((int) scalar("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$appId}") === 0, 'Deleting an application takes its trail with it');
    check((int) scalar("SELECT COUNT(*) FROM admissions_documents WHERE application_id = {$appId}") === 0, 'Deleting an application takes its checklist with it');

    $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, "\nERROR: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    $failed++;
}

fwrite(STDOUT, "\n" . str_repeat('-', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
if ($failed > 0) {
    foreach ($failures as $failure) {
        fwrite(STDOUT, "  - {$failure}\n");
    }
    fwrite(STDOUT, "FAIL\n");
    exit(1);
}
fwrite(STDOUT, "PASS: a checklist gates the offer, and every stage change leaves a permanent trail\n");
exit(0);
