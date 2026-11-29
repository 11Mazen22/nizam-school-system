<?php

declare(strict_types=1);

/**
 * Retention policy, legal hold and disposal.
 *
 * Runs against the real schema in a transaction that is always rolled back.
 * It creates its own policies, officers and synthetic transient records.
 *
 * What it deliberately tries to break:
 *  - a policy with no school-stated period, unit or written basis;
 *  - a policy for a record class that must never be disposed of (students);
 *  - disposal of a class covered by a legal hold, including a hold on all
 *    classes;
 *  - a disposal approved by the officer who prepared it, or approved twice;
 *  - a rejection without a reason, or execution with nothing eligible;
 *  - retiring a policy while a disposal is pending;
 *  - deleting rows newer than the school's own cutoff.
 */

use App\Database;
use App\Repositories\RetentionRepository;
use App\Services\RetentionService;

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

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
$repo = new RetentionRepository();
$service = new RetentionService();

$db->beginTransaction();
try {
    $_SESSION['permissions'] = ['records.manage', 'records.approve'];

    $permissions = $db->query("SELECT code FROM permissions WHERE module = 'records' ORDER BY code")->fetchAll();
    $codes = array_map(static fn (array $row): string => (string) $row['code'], $permissions);
    check($codes === ['records.approve', 'records.manage'], 'Both records permissions are registered');
    $adminGrants = (int) $db->query(
        "SELECT COUNT(*) FROM role_permissions rp
         JOIN roles r ON r.id = rp.role_id
         JOIN permissions p ON p.id = rp.permission_id
         WHERE r.code = 'admin' AND p.code IN ('records.manage', 'records.approve')"
    )->fetchColumn();
    check($adminGrants === 2, 'The school leader role receives both records permissions');

    $roleId = (int) $db->query("SELECT id FROM roles WHERE code = 'admin'")->fetchColumn();
    $hash = password_hash('Qa-Retention-Pass-1!', PASSWORD_DEFAULT);
    $insertUser = $db->prepare(
        'INSERT INTO users (username, password_hash, full_name, role_id, is_active, created_at, updated_at)
         VALUES (:u, :h, :n, :r, 1, NOW(), NOW())'
    );
    $insertUser->execute(['u' => 'qa-ret-prep-' . bin2hex(random_bytes(3)), 'h' => $hash, 'n' => 'QA Retention Preparer', 'r' => $roleId]);
    $preparerId = (int) $db->lastInsertId();
    $insertUser->execute(['u' => 'qa-ret-appr-' . bin2hex(random_bytes(3)), 'h' => $hash, 'n' => 'QA Retention Approver', 'r' => $roleId]);
    $approverId = (int) $db->lastInsertId();
    check($preparerId !== $approverId, 'Two separate officers exist for preparation and approval');

    fwrite(STDOUT, "\nPolicy rules\n");
    refuses(fn () => $service->createPolicy('students', 'Student records', '10', 'years', 'Ministerial guidance X', $preparerId), 'invalid_domain', 'A protected record class cannot be given a disposal policy');
    refuses(fn () => $service->createPolicy('notifications', 'No', '12', 'months', 'Ministerial guidance X', $preparerId), 'label_required', 'A too-short policy name is refused');
    refuses(fn () => $service->createPolicy('notifications', 'Notification log', '0', 'months', 'Ministerial guidance X', $preparerId), 'invalid_retention', 'A zero retention period is refused');
    refuses(fn () => $service->createPolicy('notifications', 'Notification log', '12', 'fortnights', 'Ministerial guidance X', $preparerId), 'invalid_unit', 'An unknown unit is refused');
    refuses(fn () => $service->createPolicy('notifications', 'Notification log', '12', 'months', 'No', $preparerId), 'basis_required', 'A period with no written basis is refused');
    refuses(fn () => $service->createPolicy('notifications', 'Notification log', '12', 'months', 'Ministerial guidance X', null), 'actor_required', 'A policy needs a signed-in officer');

    $notifyPolicyId = $service->createPolicy('notifications', 'Notification log', '12', 'months', 'School decision SD-2026-014, approved by the board.', $preparerId);
    $notifyPolicy = $repo->findPolicy($notifyPolicyId);
    check($notifyPolicy !== null && (string) $notifyPolicy['status'] === 'active', 'The policy is recorded as active');
    check((int) $notifyPolicy['retention_value'] === 12 && (string) $notifyPolicy['retention_unit'] === 'months', 'The school-stated period is kept exactly');
    check((int) $notifyPolicy['created_by'] === $preparerId, 'The officer who recorded the policy is kept');
    refuses(fn () => $service->createPolicy('notifications', 'Second notification log', '6', 'months', 'Another written basis here.', $preparerId), 'domain_exists', 'A second policy for the same class is refused');

    $expectedCutoff = date('Y-m-d', strtotime('-12 months'));
    check($service->cutoffFor($notifyPolicy) === $expectedCutoff, 'The cutoff is computed from the school period, not a built-in one');

    fwrite(STDOUT, "\nLegal holds\n");
    refuses(fn () => $service->placeHold('notifications', 'No', '', $preparerId), 'reason_required', 'A hold without a real reason is refused');
    $holdId = $service->placeHold('notifications', 'Litigation concerning a 2024 incident.', 'Court letter 44/2026', $preparerId);
    $hold = $repo->findHold($holdId);
    check($hold !== null && (string) $hold['status'] === 'active', 'The hold is active');
    check((string) $hold['authority_reference'] === 'Court letter 44/2026', 'The authority reference is kept');
    refuses(fn () => $service->placeHold('notifications', 'A second overlapping hold.', '', $approverId), 'hold_exists', 'A duplicate hold on the same class is refused');
    check($repo->activeHoldCovering('notifications') !== null, 'The hold covers its own class');
    check($repo->activeHoldCovering('login_attempts') === null, 'A class-specific hold does not cover another class');
    refuses(fn () => $service->prepareDisposition($notifyPolicy, $preparerId), 'legal_hold', 'No disposal can be prepared under an active hold');

    refuses(fn () => $service->releaseHold($hold, 'No', $preparerId), 'reason_required', 'Releasing a hold without a reason is refused');
    $service->releaseHold($hold, 'The court released the material on 2026-10-02.', $approverId);
    check((string) $repo->findHold($holdId)['status'] === 'released', 'The hold is released');
    check($repo->activeHoldCovering('notifications') === null, 'The released hold no longer covers the class');

    fwrite(STDOUT, "\nEligibility and preparation\n");
    $userId = (int) ($db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    check($userId > 0, 'A user exists for the synthetic notifications');
    $oldAt = date('Y-m-d H:i:s', strtotime('-400 days'));
    $recentAt = date('Y-m-d H:i:s', strtotime('-10 days'));
    $insertNotification = $db->prepare(
        'INSERT INTO notifications (user_id, title_en, title_ar, body_en, body_ar, created_at)
         VALUES (:u, :en, :ar, :ben, :bar, :at)'
    );
    foreach ([$oldAt, $oldAt, $oldAt, $recentAt] as $k => $at) {
        $insertNotification->execute([
            'u' => $userId,
            'en' => 'QA retention row ' . $k,
            'ar' => 'سجل احتفاظ ' . $k,
            'ben' => 'Synthetic row for retention test',
            'bar' => 'سجل تجريبي لاختبار الاحتفاظ',
            'at' => $at,
        ]);
    }
    $oldBefore = $repo->countOlderThan('notifications', $expectedCutoff);
    check($oldBefore >= 3, 'The synthetic expired rows are visible to the eligibility count');
    $recentBefore = (int) $db->query('SELECT COUNT(*) FROM notifications WHERE created_at >= ' . $db->quote($expectedCutoff))->fetchColumn();

    $dispositionId = $service->prepareDisposition($notifyPolicy, $preparerId);
    $disposition = $repo->findDisposition($dispositionId);
    check($disposition !== null && (string) $disposition['status'] === 'pending', 'The disposal is pending, not executed');
    check((string) $disposition['cutoff_date'] === $expectedCutoff, 'The prepared cutoff matches the policy');
    check((int) $disposition['eligible_count'] === $oldBefore, 'The eligible count is measured, not entered');
    check((int) $disposition['requested_by'] === $preparerId, 'The preparing officer is recorded');
    check($repo->countOlderThan('notifications', $expectedCutoff) === $oldBefore, 'Preparing a disposal deletes nothing');
    refuses(fn () => $service->prepareDisposition($notifyPolicy, $preparerId), 'pending_exists', 'A second disposal for the same policy is refused while one is pending');
    refuses(fn () => $service->retirePolicy($notifyPolicy, 'Retire while a disposal is pending.', $preparerId), 'pending_disposition', 'A policy with a pending disposal cannot be retired');

    fwrite(STDOUT, "\nSeparation of duties and execution\n");
    refuses(fn () => $service->approveDisposition($disposition, null, $preparerId), 'self_approval', 'The preparing officer cannot approve their own disposal');

    $lateHold = $service->placeHold('notifications', 'A hold placed after preparation must still stop execution.', 'Regulator notice R-9', $approverId);
    refuses(fn () => $service->approveDisposition($disposition, null, $approverId), 'legal_hold', 'Execution is refused while a hold is active');
    check((string) $repo->findDisposition($dispositionId)['status'] === 'pending', 'The refused execution left the disposal pending');
    $service->releaseHold($repo->findHold($lateHold), 'The regulator confirmed release on 2026-11-01.', $approverId);

    $service->approveDisposition($disposition, 'Cutoff and count checked against the policy.', $approverId);
    $completed = $repo->findDisposition($dispositionId);
    check((string) $completed['status'] === 'completed', 'The disposal is completed');
    check((int) $completed['decided_by'] === $approverId, 'The deciding officer is recorded');
    check((int) $completed['disposed_count'] === $oldBefore, 'The number actually removed is recorded');
    check($repo->countOlderThan('notifications', $expectedCutoff) === 0, 'Every eligible expired row was removed');
    $recentAfter = (int) $db->query('SELECT COUNT(*) FROM notifications WHERE created_at >= ' . $db->quote($expectedCutoff))->fetchColumn();
    check($recentAfter === $recentBefore, 'Rows newer than the school cutoff were not touched');
    refuses(fn () => $service->approveDisposition($completed, null, $approverId), 'invalid_transition', 'A completed disposal cannot be approved twice');

    fwrite(STDOUT, "\nRejection\n");
    $insertNotification->execute([
        'u' => $userId,
        'en' => 'QA retention rejected row',
        'ar' => 'سجل مرفوض',
        'ben' => 'Synthetic row for rejection test',
        'bar' => 'سجل تجريبي للرفض',
        'at' => $oldAt,
    ]);
    $rejectId = $service->prepareDisposition($notifyPolicy, $preparerId);
    $rejectDisposition = $repo->findDisposition($rejectId);
    refuses(fn () => $service->rejectDisposition($rejectDisposition, '', $approverId), 'rejection_reason_required', 'A rejection without a reason is refused');
    $beforeReject = $repo->countOlderThan('notifications', $expectedCutoff);
    $service->rejectDisposition($rejectDisposition, 'The period is under review; wait for the new policy.', $approverId);
    check((string) $repo->findDisposition($rejectId)['status'] === 'rejected', 'The disposal is rejected');
    check($repo->countOlderThan('notifications', $expectedCutoff) === $beforeReject, 'A rejected disposal deletes nothing');

    fwrite(STDOUT, "\nRetirement and scope\n");
    $service->retirePolicy($notifyPolicy, 'The board replaced this period with a new decision.', $preparerId);
    $retired = $repo->findPolicy($notifyPolicyId);
    check((string) $retired['status'] === 'retired', 'The policy is retired');
    check((int) $retired['retired_by'] === $preparerId, 'The retiring officer is kept');
    refuses(fn () => $service->prepareDisposition($retired, $preparerId), 'invalid_transition', 'A retired policy cannot prepare a disposal');

    $loginPolicyId = $service->createPolicy('login_attempts', 'Login attempt log', '90', 'days', 'Security decision SEC-2026-03.', $preparerId);
    $loginPolicy = $repo->findPolicy($loginPolicyId);
    $allHold = $service->placeHold(null, 'A regulator requires every temporary class to be frozen.', 'Regulator notice R-10', $approverId);
    check($repo->activeHoldCovering('login_attempts') !== null, 'A hold on all classes covers login attempts');
    refuses(fn () => $service->prepareDisposition($loginPolicy, $preparerId), 'legal_hold', 'A hold on all classes blocks another class too');
    $service->releaseHold($repo->findHold($allHold), 'The regulator lifted the notice on 2026-11-20.', $approverId);

    $db->prepare("INSERT INTO login_attempts (username, ip_address, attempted_at, success) VALUES (:u, '127.0.0.1', :at, 0)")
        ->execute(['u' => 'qa-retention', 'at' => date('Y-m-d H:i:s', strtotime('-200 days'))]);
    $loginCutoff = $service->cutoffFor($loginPolicy);
    $loginOld = $repo->countOlderThan('login_attempts', $loginCutoff);
    check($loginOld >= 1, 'The login-attempt class is measured on its own date column');

    $studentsBefore = (int) $db->query('SELECT COUNT(*) FROM students')->fetchColumn();
    check($studentsBefore > 0, 'The protected student table exists and has rows');
    refuses(fn () => $repo->deleteOlderThan('students', $expectedCutoff), 'unknown_domain', 'The repository itself refuses to delete a protected class');
    check((int) $db->query('SELECT COUNT(*) FROM students')->fetchColumn() === $studentsBefore, 'Student records are untouched');

    fwrite(STDOUT, "\nPermissions\n");
    $_SESSION['permissions'] = ['records.approve'];
    refuses(fn () => $service->createPolicy('request_replays', 'Replay keys', '30', 'days', 'Security decision SEC-2026-04.', $preparerId), 'forbidden', 'Policy work needs records.manage');
    $_SESSION['permissions'] = ['records.manage'];
    refuses(fn () => $service->approveDisposition($repo->findDisposition($rejectId), null, $approverId), 'forbidden', 'Deciding a disposal needs records.approve');
    $_SESSION['permissions'] = ['records.manage', 'records.approve'];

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
