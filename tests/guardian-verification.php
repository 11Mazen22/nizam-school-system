<?php

declare(strict_types=1);

/**
 * Guardian relationship verification and revocation (REQ-P.11 / REQ-C.2).
 *
 * The rule under test is blunt: a `student_guardians` row is a claim, not
 * access. The family portal may only see children whose link has been
 * verified by an officer and not revoked since. This drives the real
 * repository and service inside a transaction that is always rolled back:
 *
 *  - an unverified link grants nothing, although office screens still see it;
 *  - verification needs a written reference and a signed-in actor;
 *  - an already-verified link cannot be verified twice;
 *  - revocation needs a reason and removes portal access immediately;
 *  - a revoked link can be verified again, and both steps stay in history;
 *  - a verified link is revoked, never deleted.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\GuardianRepository;
use App\Services\GuardianService;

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
$repo = new GuardianRepository();
$service = new GuardianService($repo);
$suffix = strtolower(bin2hex(random_bytes(3)));

fwrite(STDOUT, "Schema\n");
$hasTable = false;
try {
    $db->query('SELECT 1 FROM guardian_link_events LIMIT 1');
    $db->query('SELECT verified_at, verified_by, verification_reference, revoked_at, revoked_by, revocation_reason FROM student_guardians LIMIT 1');
    $hasTable = true;
} catch (Throwable) {
    $hasTable = false;
}
check($hasTable, 'The verification columns and event table exist');

$db->beginTransaction();

try {
    $roleId = (int) ($db->query('SELECT id FROM roles ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    check($roleId > 0, 'A role exists for the fixture actor');

    $studentId = (int) ($db->query('SELECT id FROM students ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    if ($studentId === 0) {
        $db->prepare('INSERT INTO students (student_code, full_name, status, created_at, updated_at) VALUES (:c, :n, \'active\', NOW(), NOW())')
            ->execute(['c' => 'PROBE-' . $suffix, 'n' => 'Probe Verification Learner']);
        $studentId = (int) $db->lastInsertId();
    }
    check($studentId > 0, 'A learner exists to link');

    $username = 'probe_guardian_' . $suffix;
    $db->prepare(
        'INSERT INTO users (username, password_hash, full_name, role_id, is_active, failed_attempts, session_epoch, must_change_password, created_at, updated_at)
         VALUES (:u, :p, :n, :r, 1, 0, 1, 0, NOW(), NOW())'
    )->execute([
        'u' => $username,
        'p' => password_hash('QaPass!2026', PASSWORD_DEFAULT),
        'n' => 'Probe Guardian Login',
        'r' => $roleId,
    ]);
    $userId = (int) $db->lastInsertId();
    check($userId > 0, 'A guardian login exists for the fixture');

    $db->prepare(
        "INSERT INTO guardians (full_name, phone, relationship_type, user_id, created_at, updated_at)
         VALUES (:n, :p, 'father', :u, NOW(), NOW())"
    )->execute(['n' => 'Probe Guardian', 'p' => '0111111111', 'u' => $userId]);
    $guardianId = (int) $db->lastInsertId();
    check($guardianId > 0, 'A guardian exists for the fixture');

    $db->prepare(
        'INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, is_emergency, can_pickup, receives_reports, created_at)
         VALUES (:s, :g, :r, 1, 1, 1, 1, NOW())'
    )->execute(['s' => $studentId, 'g' => $guardianId, 'r' => 'father']);

    // The audit logger reads the session actor, so make the fixture realistic.
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['user_id'] = $userId;
    } else {
        $_SESSION = ['user_id' => $userId];
    }

    $link = $repo->findLink($studentId, $guardianId);
    check($link !== null, 'The unverified link is created');
    check($link['verified_at'] === null && $link['revoked_at'] === null, 'A new link starts unverified');

    // --- Unverified means no access --------------------------------------
    fwrite(STDOUT, "\nUnverified link\n");
    check($repo->forUser($userId) === [], 'A login with only an unverified link is not a guardian identity');
    check($repo->getStudentsForGuardian($guardianId, true) === [], 'The portal child list excludes an unverified link');
    check(count($repo->getStudentsForGuardian($guardianId)) === 1, 'The office list still shows the unverified link');

    // --- Verification -----------------------------------------------------
    fwrite(STDOUT, "\nVerification\n");
    refuses(fn () => $service->verify($link, $userId, ''), 'reference_invalid', 'An empty reference is refused');
    refuses(fn () => $service->verify($link, $userId, 'x'), 'reference_invalid', 'A one-character reference is refused');
    refuses(fn () => $service->verify($link, $userId, str_repeat('a', 151)), 'reference_invalid', 'A 151-character reference is refused');
    refuses(fn () => $service->verify($link, null, 'Birth certificate'), 'actor_required', 'Verification without a signed-in actor is refused');
    refuses(fn () => $service->verify($link, 0, 'Birth certificate'), 'actor_required', 'Verification with actor 0 is refused');

    $service->verify($link, $userId, 'Birth certificate 1234 (original seen)');
    $link = $repo->findLink($studentId, $guardianId);
    check($link['verified_at'] !== null, 'Verification stamps the time');
    check((int) $link['verified_by'] === $userId, 'Verification records the officer');
    check((string) $link['verification_reference'] === 'Birth certificate 1234 (original seen)', 'Verification stores what was checked');
    check($link['revoked_at'] === null, 'A verified link is not revoked');

    check(count($repo->forUser($userId)) === 1, 'A verified link makes the login a guardian identity');
    $visible = $repo->getStudentsForGuardian($guardianId, true);
    check(count($visible) === 1 && (int) $visible[0]['id'] === $studentId, 'The portal child list now contains the learner');

    refuses(fn () => $service->verify($repo->findLink($studentId, $guardianId), $userId, 'A second check'), 'already_verified', 'An already-verified link cannot be verified again');

    $events = $repo->events($studentId, $guardianId);
    check(count($events) === 1 && (string) $events[0]['action'] === 'verified', 'The verification event is recorded');
    check((string) $events[0]['note'] === 'Birth certificate 1234 (original seen)', 'The event keeps the reference');

    // --- Revocation -------------------------------------------------------
    fwrite(STDOUT, "\nRevocation\n");
    refuses(fn () => $service->revoke($repo->findLink($studentId, $guardianId), $userId, ''), 'reason_invalid', 'An empty revocation reason is refused');
    refuses(fn () => $service->revoke($repo->findLink($studentId, $guardianId), $userId, 'x'), 'reason_invalid', 'A one-character revocation reason is refused');
    refuses(fn () => $service->revoke($repo->findLink($studentId, $guardianId), null, 'Custody order'), 'actor_required', 'Revocation without a signed-in actor is refused');
    refuses(fn () => $service->assertRemovable($repo->findLink($studentId, $guardianId)), 'revoke_before_removal', 'A verified link cannot be deleted without revoking it first');

    $service->revoke($repo->findLink($studentId, $guardianId), $userId, 'Custody order of 2026-11-01');
    $link = $repo->findLink($studentId, $guardianId);
    check($link['revoked_at'] !== null, 'Revocation stamps the time');
    check((int) $link['revoked_by'] === $userId, 'Revocation records the officer');
    check((string) $link['revocation_reason'] === 'Custody order of 2026-11-01', 'Revocation stores the reason');

    check($repo->forUser($userId) === [], 'Revocation removes the guardian identity immediately');
    check($repo->getStudentsForGuardian($guardianId, true) === [], 'Revocation removes the learner from the portal list immediately');
    check(count($repo->getStudentsForGuardian($guardianId)) === 1, 'The office keeps the revoked link for the record');

    refuses(fn () => $service->revoke($link, $userId, 'Again'), 'already_revoked', 'An already-revoked link cannot be revoked again');
    $service->assertRemovable($link);
    check(true, 'A revoked link may be removed');

    $events = $repo->events($studentId, $guardianId);
    check(count($events) === 2, 'Both lifecycle steps stay in history');
    check(in_array('revoked', array_column($events, 'action'), true), 'The revocation event is recorded');

    // --- Re-verification after revocation --------------------------------
    fwrite(STDOUT, "\nRe-verification\n");
    $service->verify($repo->findLink($studentId, $guardianId), $userId, 'Court order restored custody');
    $link = $repo->findLink($studentId, $guardianId);
    check($link['verified_at'] !== null && $link['revoked_at'] === null, 'Re-verification clears the revocation');
    check(count($repo->forUser($userId)) === 1, 'Portal access returns only after re-verification');
    $events = $repo->events($studentId, $guardianId);
    check(count($events) === 3, 'Re-verification adds a third event without erasing earlier ones');

    // --- An unverified link may be removed -------------------------------
    fwrite(STDOUT, "\nDraft removal\n");
    $db->prepare(
        "INSERT INTO guardians (full_name, phone, relationship_type, created_at, updated_at)
         VALUES ('Probe Draft Guardian', '0111111112', 'other', NOW(), NOW())"
    )->execute();
    $draftGuardianId = (int) $db->lastInsertId();
    $db->prepare(
        'INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, created_at)
         VALUES (:s, :g, \'other\', 0, NOW())'
    )->execute(['s' => $studentId, 'g' => $draftGuardianId]);
    $draft = $repo->findLink($studentId, $draftGuardianId);
    $service->assertRemovable($draft);
    check(true, 'An unverified draft link may be removed');
    refuses(fn () => $service->revoke($draft, $userId, 'No verification exists'), 'link_not_verified', 'An unverified link cannot be revoked');

    // --- Audit trail ------------------------------------------------------
    fwrite(STDOUT, "\nAudit trail\n");
    $stmt = $db->prepare("SELECT action FROM activity_logs WHERE action LIKE 'guardian_link.%' ORDER BY id DESC LIMIT 20");
    $stmt->execute();
    $logged = array_column($stmt->fetchAll(), 'action');
    check(in_array('guardian_link.verified', $logged, true), 'The audit trail records guardian_link.verified');
    check(in_array('guardian_link.revoked', $logged, true), 'The audit trail records guardian_link.revoked');
} catch (Throwable $e) {
    check(false, 'The guardian verification suite ran to completion (' . $e->getMessage() . ')');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
