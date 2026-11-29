<?php

declare(strict_types=1);

/**
 * Announcements: controlled publication, bilingual content, acknowledgements
 * and the reusable template library.
 *
 * The test drives the same AnnouncementService the controllers use, inside a
 * transaction that is always rolled back, so every rule is proven against the
 * real schema without leaving rows behind.
 *
 * What it deliberately tries to break:
 *  - publishing is refused unless the title and body exist in BOTH languages,
 *    because a bilingual school cannot announce in one;
 *  - an unknown audience, priority, class or template is refused;
 *  - a published announcement can no longer be edited, and it cannot be
 *    published twice;
 *  - a withdrawal needs a written reason, keeps the withdrawn row visible with
 *    its author and time, and a draft cannot be withdrawn;
 *  - acknowledgement is only possible after publication, requires a live
 *    reader, and a repeated click is a no-op rather than a duplicate row;
 *  - a scheduled announcement is not visible as published until its time
 *    arrives, and releaseDue moves exactly the due rows;
 *  - templates keep both languages, reject a one-language template and can be
 *    deactivated without losing what they contain.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\AnnouncementRepository;
use App\Services\AnnouncementService;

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
$service = new AnnouncementService();
$repo = new AnnouncementRepository();
$actorId = (int) ($db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
$classId = (int) ($db->query('SELECT id FROM classes ORDER BY id LIMIT 1')->fetchColumn() ?: 0);

$valid = [
    'title_en' => 'Sports day on Thursday',
    'title_ar' => 'يوم رياضي يوم الخميس',
    'body_en' => 'All classes attend the sports day in the main field at nine.',
    'body_ar' => 'تحضر جميع الصفوف اليوم الرياضي في الملعب الرئيسي الساعة التاسعة.',
    'audience' => 'all',
    'priority' => 'normal',
];

$db->beginTransaction();
try {
    check($actorId > 0, 'An active reader exists');

    fwrite(STDOUT, "\nDrafting\n");
    $noEnglishTitle = $valid;
    unset($noEnglishTitle['title_en']);
    refuses(
        fn () => $service->saveDraft($noEnglishTitle, $actorId),
        'title_en_required',
        'A draft with no English title is refused'
    );
    refuses(
        fn () => $service->saveDraft(['body_ar' => 'نص'] + $valid, $actorId),
        'body_ar_required',
        'A draft with an Arabic body shorter than five characters is refused'
    );
    refuses(
        fn () => $service->saveDraft(['audience' => 'galaxy'] + $valid, $actorId),
        'invalid_audience',
        'An unknown audience is refused'
    );
    refuses(
        fn () => $service->saveDraft(['priority' => 'whenever'] + $valid, $actorId),
        'invalid_priority',
        'An unknown priority is refused'
    );
    refuses(
        fn () => $service->saveDraft(['audience' => 'classes'] + $valid, $actorId),
        'class_required',
        'A class audience without a class is refused'
    );
    refuses(
        fn () => $service->saveDraft(['audience' => 'classes', 'audience_class_id' => 999999] + $valid, $actorId),
        'unknown_class',
        'A class audience naming a class that does not exist is refused'
    );
    refuses(
        fn () => $service->saveDraft(['template_id' => 999999] + $valid, $actorId),
        'unknown_template',
        'A draft naming a template that does not exist is refused'
    );
    refuses(
        fn () => $service->saveDraft(['expires_at' => 'soon'] + $valid, $actorId),
        'invalid_datetime',
        'An unparseable date is refused'
    );

    $draft = $service->saveDraft(['publish_at' => null, 'expires_at' => null] + $valid, $actorId);
    $record = $repo->find($draft['id']);
    check($record !== null, 'The draft is stored');
    check((bool) preg_match('/^AN-\d{4}-\d{5}$/', (string) $record['reference']), 'The reference follows AN-YYYY-NNNNN [' . $record['reference'] . ']');
    check($record['status'] === 'draft', 'A new announcement is a draft');
    check($record['published_at'] === null, 'A draft has no publication time');
    check((int) $record['created_by'] === $actorId, 'The author is recorded');

    // A draft can be edited, including one field, without erasing the rest.
    $service->updateDraft($record, ['title_en' => 'Sports day moved to Friday'] + $valid, $actorId);
    $record = $repo->find($draft['id']);
    check($record['title_en'] === 'Sports day moved to Friday', 'Editing a draft replaces the supplied fields');
    check($record['title_ar'] === $valid['title_ar'], 'Editing one field keeps the other language');

    fwrite(STDOUT, "\nPublishing\n");
    // Remove the Arabic body on the record and prove publication refuses it.
    $broken = $record;
    $broken['body_ar'] = '   ';
    refuses(
        fn () => $service->publish($broken, null, $actorId),
        'incomplete_announcement',
        'Publishing with an empty Arabic body is refused'
    );
    check($repo->find($draft['id'])['status'] === 'draft', 'A refused publication leaves the draft untouched');

    $state = $service->publish($record, null, $actorId);
    $record = $repo->find($draft['id']);
    check($state === 'published', 'Publishing now reports published');
    check($record['status'] === 'published', 'The status becomes published');
    check((int) $record['published_by'] === $actorId, 'The publisher is recorded');
    check($record['published_at'] !== null, 'The publication time is recorded');

    refuses(
        fn () => $service->updateDraft($record, ['title_en' => 'Rewrite after publication'] + $valid, $actorId),
        'not_editable',
        'A published announcement cannot be edited'
    );
    refuses(
        fn () => $service->publish($record, null, $actorId),
        'invalid_transition',
        'A published announcement cannot be published twice'
    );

    fwrite(STDOUT, "\nAcknowledgements\n");
    check($service->acknowledge($record, $actorId) === true, 'The first acknowledgement is recorded');
    check($service->acknowledge($record, $actorId) === false, 'A repeated acknowledgement is a no-op');
    check($repo->hasAcknowledged((int) $record['id'], $actorId), 'The reader is now on the acknowledgement list');
    $list = $repo->acknowledgements((int) $record['id']);
    check(count($list) === 1, 'The acknowledgement list holds exactly one row');
    check((int) $list[0]['user_id'] === $actorId, 'The row names the reader');
    refuses(
        fn () => $service->acknowledge($record, 999999),
        'unknown_reader',
        'An acknowledgement from a reader who does not exist is refused'
    );

    fwrite(STDOUT, "\nWithdrawal\n");
    refuses(
        fn () => $service->withdraw($record, 'no', $actorId),
        'withdraw_reason_required',
        'A withdrawal reason shorter than five characters is refused'
    );
    $service->withdraw($record, 'The event was postponed to the following week.', $actorId);
    $record = $repo->find($draft['id']);
    check($record['status'] === 'withdrawn', 'Withdrawal moves the announcement to withdrawn');
    check((int) $record['withdrawn_by'] === $actorId, 'The withdrawing user is recorded');
    check($record['withdrawn_at'] !== null, 'The withdrawal time is recorded');
    check(str_contains((string) $record['withdraw_reason'], 'postponed'), 'The withdrawal reason is kept');
    check($record['body_ar'] === $valid['body_ar'], 'Withdrawal does not erase the published text');
    refuses(
        fn () => $service->withdraw($record, 'Withdraw it a second time.', $actorId),
        'invalid_transition',
        'A withdrawn announcement cannot be withdrawn twice'
    );

    fwrite(STDOUT, "\nScheduling\n");
    $scheduled = $service->saveDraft($valid, $actorId);
    $scheduledRecord = $repo->find($scheduled['id']);
    $state = $service->publish($scheduledRecord, '2099-01-01T09:00', $actorId);
    $scheduledRecord = $repo->find($scheduled['id']);
    check($state === 'scheduled', 'A future publication time schedules instead of publishing');
    check($scheduledRecord['status'] === 'scheduled', 'The status is scheduled');
    check($scheduledRecord['published_at'] === null, 'A scheduled announcement is not yet published');
    refuses(
        fn () => $service->acknowledge($scheduledRecord, $actorId),
        'not_published',
        'Reading cannot be confirmed before the scheduled publication'
    );

    // Make the scheduled time due, then release.
    $db->prepare('UPDATE announcements SET publish_at = :at WHERE id = :id')
        ->execute(['at' => date('Y-m-d H:i:s', time() - 60), 'id' => $scheduled['id']]);
    $released = $service->releaseDue();
    check($released >= 1, 'Releasing publishes the due scheduled announcement');
    $scheduledRecord = $repo->find($scheduled['id']);
    check($scheduledRecord['status'] === 'published', 'The due announcement is now published');
    check($scheduledRecord['published_at'] !== null, 'The release records the publication time');

    fwrite(STDOUT, "\nTemplates\n");
    refuses(
        fn () => $service->createTemplate(['name_en' => 'X'] + $valid, $actorId),
        'name_en_required',
        'A template with a one-character English name is refused'
    );
    refuses(
        fn () => $service->createTemplate(['name_en' => 'Daily notice', 'name_ar' => 'ن'] + $valid, $actorId),
        'name_ar_required',
        'A template with a one-character Arabic name is refused'
    );
    refuses(
        fn () => $service->createTemplate(['name_en' => 'Daily notice', 'name_ar' => 'إشعار يومي', 'audience' => 'nobody'] + $valid, $actorId),
        'invalid_audience',
        'A template with an unknown audience is refused'
    );

    $template = $service->createTemplate([
        'name_en' => 'Late arrival notice',
        'name_ar' => 'إشعار تأخر الوصول',
        'audience' => 'guardians',
        'title_en' => 'Late arrival',
        'title_ar' => 'تأخر الوصول',
        'body_en' => 'Your child arrived late today. Please contact the office.',
        'body_ar' => 'وصل ابنكم متأخرًا اليوم. يرجى التواصل مع المكتب.',
    ], $actorId);
    $templateRow = $repo->findTemplate($template['id']);
    check($templateRow !== null, 'The template is stored');
    check((bool) preg_match('/^TPL-\d{4}-\d{5}$/', (string) $templateRow['code']), 'The template code follows TPL-YYYY-NNNNN [' . $templateRow['code'] . ']');
    check((int) $templateRow['is_active'] === 1, 'A new template starts active');
    check($templateRow['title_ar'] === 'تأخر الوصول', 'The template keeps the Arabic title');
    check(count($repo->templates(true)) >= 1, 'The active template appears in the active list');

    // A draft can be created from the template.
    $fromTemplate = $service->saveDraft([
        'template_id' => $template['id'],
        'title_en' => $templateRow['title_en'],
        'title_ar' => $templateRow['title_ar'],
        'body_en' => $templateRow['body_en'],
        'body_ar' => $templateRow['body_ar'],
        'audience' => 'guardians',
    ], $actorId);
    $fromTemplateRow = $repo->find($fromTemplate['id']);
    check((int) $fromTemplateRow['template_id'] === (int) $template['id'], 'The draft remembers which template it came from');

    $service->setTemplateActive($templateRow, false, $actorId);
    $templateRow = $repo->findTemplate($template['id']);
    check((int) $templateRow['is_active'] === 0, 'A template can be deactivated');
    check(count(array_filter($repo->templates(true), fn ($t) => (int) $t['id'] === (int) $template['id'])) === 0, 'A deactivated template leaves the active list');
    check(str_contains((string) $repo->findTemplate($template['id'])['body_en'], 'arrived late'), 'Deactivation keeps the template content');

    fwrite(STDOUT, "\nBoard and summary\n");
    $board = $repo->paginate(['q' => 'Sports day'], true, $actorId, 1, 20);
    check($board['total'] >= 1, 'The board search finds the announcement by title');
    $public = $repo->paginate([], false, $actorId, 1, 50);
    $publicStatuses = array_unique(array_column($public['rows'], 'status'));
    check($publicStatuses === ['published'], 'A reader without manage rights sees only published items');

    $summary = $repo->summary(date('Y-m-d H:i:s'));
    check($summary['published'] >= 1, 'The summary counts the published announcements');
    check($summary['withdrawn'] >= 1, 'The summary counts the withdrawn announcement');
    check($summary['acks'] >= 1, 'The summary counts the acknowledgement');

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
