<?php

declare(strict_types=1);

/**
 * Per-user notification preferences.
 *
 * Proves four things that are easy to fake: a missing preference means enabled,
 * muting stops rows being written rather than hiding them, `system` cannot be
 * muted by a crafted form, and one user's choice never affects another's.
 *
 * Runs inside one transaction that is always rolled back.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\NotificationRepository;
use App\Services\InAppNotificationService;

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

$db = Database::connection();
$db->beginTransaction();

try {
    fwrite(STDOUT, "Notification preference tests\n" . str_repeat('=', 60) . "\n");

    $userIds = $db->query('SELECT id FROM users ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
    if (count($userIds) < 2) {
        throw new RuntimeException('Two users are needed for the isolation assertions.');
    }
    $userA = (int) $userIds[0];
    $userB = (int) $userIds[1];

    $db->exec('DELETE FROM notification_preferences');
    $db->exec("DELETE FROM notifications WHERE user_id IN ({$userA}, {$userB})");

    $service = new InAppNotificationService();
    $repo = new NotificationRepository();

    $countFor = static fn (int $userId): int => (int) $db->query(
        "SELECT COUNT(*) FROM notifications WHERE user_id = {$userId}"
    )->fetchColumn();

    // --- defaults ---------------------------------------------------------
    check($service->allows($userA, 'academic') === true, 'A user with no preference rows still receives academic notifications');
    check($service->allows($userA, 'welfare') === true, 'A user with no preference rows still receives welfare notifications');
    check($service->allows($userA, 'system') === true, 'System notifications are allowed by default');

    $map = $service->preferenceMap($userA);
    check($map === ['system' => true, 'academic' => true, 'welfare' => true], 'The preference map lists every category, all enabled');

    check((int) $db->query('SELECT COUNT(*) FROM notification_preferences')->fetchColumn() === 0, 'Reading preferences writes no rows');

    // --- muting academic --------------------------------------------------
    $service->updatePreferences($userA, ['academic' => '0', 'welfare' => '1']);
    check($service->allows($userA, 'academic') === false, 'Muting academic takes effect immediately');
    check($service->allows($userA, 'welfare') === true, 'Muting one category leaves the other enabled');
    check((int) $db->query("SELECT COUNT(*) FROM notification_preferences WHERE user_id = {$userA}")->fetchColumn() === 2, 'One row per chosen category is stored');

    $before = $countFor($userA);
    $service->notify($userA, 'Academic', 'أكاديمي', 'Body', 'نص', '/assessments', 'academic');
    check($countFor($userA) === $before, 'A muted academic notification is not written at all');

    $service->notify($userA, 'Welfare', 'رعاية', 'Body', 'نص', '/interventions', 'welfare');
    check($countFor($userA) === $before + 1, 'An enabled category still writes its notification');

    // --- system is not silenceable --------------------------------------
    $service->updatePreferences($userA, ['system' => '0', 'academic' => '0']);
    check($service->allows($userA, 'system') === true, 'A crafted system=0 is ignored: system stays on');
    check((int) $db->query("SELECT COUNT(*) FROM notification_preferences WHERE user_id = {$userA} AND category = 'system'")->fetchColumn() === 0, 'No system preference row is stored');
    $service->notify($userA, 'Security', 'أمان', 'Body', 'نص', null, 'system');
    check($countFor($userA) === $before + 2, 'A system notice is delivered even while academic is muted');

    // --- dedupe respects the preference ---------------------------------
    $service->updatePreferences($userA, ['academic' => '0']);
    $before = $countFor($userA);
    $created = $service->notifyOnce($userA, 'pref-test-key', 'T', 'ت', 'B', 'ن', '/assessments', 'academic');
    check($created === false, 'notifyOnce reports false when the category is muted');
    check($countFor($userA) === $before, 'notifyOnce writes no row when the category is muted');
    check($service->openKeys($userA, 'pref-test') === [], 'No open key is left behind for a suppressed notification');

    $service->updatePreferences($userA, ['academic' => '1']);
    $created = $service->notifyOnce($userA, 'pref-test-key', 'T', 'ت', 'B', 'ن', '/assessments', 'academic');
    check($created === true, 'Re-enabling lets the deduped notification through');
    check($countFor($userA) === $before + 1, 'Exactly one row is written after re-enabling');

    // --- isolation -------------------------------------------------------
    check($service->allows($userB, 'academic') === true, 'Another user is unaffected by the first user\'s choices');
    check((int) $db->query("SELECT COUNT(*) FROM notification_preferences WHERE user_id = {$userB}")->fetchColumn() === 0, 'No preference rows were written for the other user');

    // --- replace, not accumulate ----------------------------------------
    $service->updatePreferences($userA, ['academic' => '1']);
    check((int) $db->query("SELECT COUNT(*) FROM notification_preferences WHERE user_id = {$userA} AND category = 'academic'")->fetchColumn() === 1, 'Saving the same category twice keeps one row');
    check((int) $db->query("SELECT is_enabled FROM notification_preferences WHERE user_id = {$userA} AND category = 'academic'")->fetchColumn() === 1, 'The stored value is the latest choice');

    // --- unknown categories are dropped ---------------------------------
    $service->updatePreferences($userA, ['finance' => '0', 'academic' => '1']);
    check((int) $db->query("SELECT COUNT(*) FROM notification_preferences WHERE user_id = {$userA} AND category = 'finance'")->fetchColumn() === 0, 'An unknown category is never stored');

    // --- the inbox still shows what already exists ----------------------
    $service->updatePreferences($userA, ['welfare' => '0']);
    $service->notify($userA, 'Old welfare', 'قديم', 'Body', 'نص', '/interventions', 'welfare');
    $visible = $service->recent($userA, 50);
    check(count($visible) > 0, 'Muting does not hide notifications that already exist');
    $welfareVisible = array_filter($visible, static fn (array $n): bool => ($n['category'] ?? '') === 'welfare');
    check($welfareVisible !== [], 'Previously delivered welfare notifications remain readable');
} catch (Throwable $e) {
    $failed++;
    $failures[] = 'Unexpected: ' . $e->getMessage();
    fwrite(STDOUT, '  FAIL  Unexpected: ' . $e->getMessage() . "\n");
} finally {
    $db->rollBack();
}

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed.\n");
if ($failed > 0) {
    fwrite(STDOUT, "\nFailed assertions:\n");
    foreach ($failures as $failure) {
        fwrite(STDOUT, "  - {$failure}\n");
    }
    exit(1);
}
fwrite(STDOUT, "PASS: defaults, muting, immutable system notices, dedupe and per-user isolation\n");
