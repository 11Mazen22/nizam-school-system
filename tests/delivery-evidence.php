<?php

declare(strict_types=1);

/**
 * REQ-M.3 -- delivery evidence must be truthful.
 *
 * Nizam stores in-app notices. It has no SMS gateway and no guaranteed mail
 * delivery, so no screen may say a notice was "sent" or "delivered" when all
 * the system did was write a row. This suite proves that boundary from three
 * directions:
 *
 *   1. the notification store has no delivery-status column to lie with;
 *   2. every publication/preference string speaks of saving, not sending;
 *   3. the announcement service performs no transport call at all, so a
 *      scheduled announcement cannot have been transmitted.
 *
 * The scheduled-versus-published behaviour itself is proved by
 * tests/announcements.php; this suite proves the claim boundary around it.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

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

$db = App\Database::connection();

fwrite(STDOUT, "Delivery evidence\n" . str_repeat('=', 60) . "\n");

// ---------------------------------------------------------------- schema
$columns = array_map(
    static fn (array $row): string => strtolower((string) $row['Field']),
    $db->query('SHOW COLUMNS FROM notifications')->fetchAll()
);
foreach (['sent_at', 'delivered_at', 'delivery_status', 'channel_status'] as $forbidden) {
    check(!in_array($forbidden, $columns, true), "The notification store has no '{$forbidden}' column");
}
check(in_array('created_at', $columns, true), 'The notification store records when the row was saved');
check(in_array('is_read', $columns, true), 'The notification store records whether the person read it');

// ------------------------------------------------------------ user wording
$en = require $root . '/lang/en.php';
$ar = require $root . '/lang/ar.php';
$claimKeys = [
    'exams.sittings.published',
    'notifications.preferences_hint',
    'notifications.pref_fixed_hint',
];
$englishClaims = '/\b(sent|delivered|emailed|texted|dispatched)\b/i';
$arabicClaims = '/(أُرسل|ارسل|إرسال|تم الإرسال|وصلت|تم التسليم)/u';
foreach ($claimKeys as $key) {
    check(isset($en[$key], $ar[$key]), "The claim-sensitive string exists in both locales: {$key}");
    if (isset($en[$key])) {
        check(preg_match($englishClaims, (string) $en[$key]) !== 1, "English does not claim transmission for {$key}");
    }
    if (isset($ar[$key])) {
        check(preg_match($arabicClaims, (string) $ar[$key]) !== 1, "Arabic does not claim transmission for {$key}");
    }
}
check(
    isset($en['exams.sittings.published']) && str_contains(strtolower((string) $en['exams.sittings.published']), 'in-app'),
    'The sitting notice names the channel it actually uses (in-app)'
);

// ------------------------------------------------------------- no transport
$announcementSource = (string) file_get_contents($root . '/app/services/AnnouncementService.php');
foreach (['EmailService', 'mail(', 'fsockopen', 'curl_', 'stream_socket_client'] as $transport) {
    check(!str_contains($announcementSource, $transport), "Publishing an announcement performs no transport call ({$transport})");
}
$notifySource = (string) file_get_contents($root . '/app/services/InAppNotificationService.php');
check(!str_contains($notifySource, 'notifications_delivery'), 'In-app notices are stored in one table, not a delivery ledger');

// The mailer itself refuses to pretend: it returns a boolean and logs the
// failure path, and it never writes a "delivered" fact it cannot know.
$emailSource = (string) file_get_contents($root . '/app/services/EmailService.php');
check(
    !preg_match('/[\'"]delivered[\'"]/i', $emailSource),
    'The mailer never records a delivery claim it cannot verify'
);

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
if ($failed > 0) {
    fwrite(STDOUT, "Failures:\n");
    foreach ($failures as $failure) {
        fwrite(STDOUT, "  - {$failure}\n");
    }
}
exit($failed === 0 ? 0 : 1);
