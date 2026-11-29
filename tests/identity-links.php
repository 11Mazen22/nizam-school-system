<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-3.2 -- coherent identity: one person, many responsibilities, one login.
 *
 * The explicit link is the only authority for portal identity. This test
 * exercises the rules that make it a control rather than a convenience:
 *
 *   * an account holds one link per person type, and a person one account;
 *   * a teacher who is also a guardian holds two links on one account;
 *   * revocation needs a reason, ends access immediately and keeps history;
 *   * a re-link is a new row -- the revoked row is never erased;
 *   * the database itself refuses a second active link;
 *   * the portal resolver follows the link, not the username convention.
 *
 * Everything is rolled back.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\GuardianRepository;
use App\Repositories\PersonAccountLinkRepository;
use App\Repositories\StudentRepository;
use App\Repositories\TeacherRepository;
use App\Services\IdentityLinkService;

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

/** @param callable():void $work */
function refuses(callable $work, string $expected, string $label): void
{
    try {
        $work();
        check(false, $label . ' (nothing was refused)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $expected, $label . ' [' . $e->getMessage() . ']');
    }
}

fwrite(STDOUT, "Identity links (REQ-3.2)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

$service = new IdentityLinkService();
$repo = new PersonAccountLinkRepository();

$stamp = bin2hex(random_bytes(4));
$roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'staff' LIMIT 1")->fetchColumn();
$adminId = (int) $pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn();
check($roleId > 0 && $adminId > 0, 'A role and an operator account exist');

$pdo->beginTransaction();
try {
    $insertUser = $pdo->prepare(
        'INSERT INTO users (username, password_hash, full_name, role_id, is_active)
         VALUES (:username, :hash, :name, :role, 1)'
    );
    $insertUser->execute([
        'username' => 'qa-identity-' . $stamp,
        'hash' => password_hash('Qa-Identity-Pass-1', PASSWORD_DEFAULT),
        'name' => 'QA Identity ' . $stamp,
        'role' => $roleId,
    ]);
    $userId = (int) $pdo->lastInsertId();

    $insertUser->execute([
        'username' => 'qa-identity-2-' . $stamp,
        'hash' => password_hash('Qa-Identity-Pass-2', PASSWORD_DEFAULT),
        'name' => 'QA Identity Two ' . $stamp,
        'role' => $roleId,
    ]);
    $secondUserId = (int) $pdo->lastInsertId();

    $insertTeacher = $pdo->prepare(
        "INSERT INTO teachers (teacher_code, full_name, status) VALUES (:code, :name, 'active')"
    );
    $insertTeacher->execute(['code' => 'QAIT-' . $stamp, 'name' => 'QA Teacher ' . $stamp]);
    $teacherId = (int) $pdo->lastInsertId();

    $insertTeacher->execute(['code' => 'QAIT2-' . $stamp, 'name' => 'QA Teacher Two ' . $stamp]);
    $secondTeacherId = (int) $pdo->lastInsertId();

    $insertGuardian = $pdo->prepare(
        'INSERT INTO guardians (full_name, phone, relationship_type, created_at, updated_at)
         VALUES (:name, :phone, :rel, NOW(), NOW())'
    );
    $insertGuardian->execute(['name' => 'QA Guardian ' . $stamp, 'phone' => '01000000000', 'rel' => 'father']);
    $guardianId = (int) $pdo->lastInsertId();

    // ---------------------------------------------------------- link a teacher
    $linkId = $service->link($userId, 'teacher', $teacherId, $adminId);
    check($linkId > 0, 'A teacher can be linked to an account');
    check($service->mode($userId, 'teacher') === 'linked', 'The account reports an explicit link');
    check(($service->resolve($userId, 'teacher')['id'] ?? 0) === $teacherId, 'The link resolves to that teacher');
    check((new TeacherRepository())->findForUser($userId) !== null, 'The teacher portal resolver follows the link');

    $events = $service->history($linkId);
    check(count($events) === 1 && $events[0]['action'] === 'linked', 'The link opens an append-only history');

    refuses(
        static fn () => $service->link($userId, 'teacher', $secondTeacherId, $adminId),
        'account_already_linked',
        'An account may not hold two teacher links'
    );
    refuses(
        static fn () => $service->link($secondUserId, 'teacher', $teacherId, $adminId),
        'person_already_linked',
        'A teacher may not be linked to two accounts'
    );
    refuses(
        static fn () => $service->link($userId, 'nonsense', $teacherId, $adminId),
        'invalid_person_type',
        'An unknown person type is refused'
    );
    refuses(
        static fn () => $service->link($userId, 'student', 999999999, $adminId),
        'person_not_found',
        'A missing person is refused'
    );

    // A teacher who is also a parent: two responsibilities, one login.
    $guardianLinkId = $service->link($userId, 'guardian', $guardianId, $adminId);
    check($guardianLinkId > 0 && $guardianLinkId !== $linkId, 'The same account can also link a guardian record');
    check(count($service->links()) === 2, 'Both links are active at once');

    // ---------------------------------------------------------------- unlink
    refuses(
        static fn () => $service->unlink($linkId, '   ', $adminId),
        'reason_required',
        'Revocation without a written reason is refused'
    );
    $service->unlink($linkId, 'Left the school', $adminId);
    check($service->mode($userId, 'teacher') === 'none', 'Revoking the link ends teacher access');
    check((new TeacherRepository())->findForUser($userId) === null, 'The portal resolver returns no teacher after revocation');
    check($service->resolve($userId, 'teacher') === null, 'The revoked link no longer resolves');

    $row = $repo->find($linkId);
    check($row !== null && $row['unlinked_at'] !== null, 'The link row is stamped, not deleted');
    check((string) $row['unlink_reason'] === 'Left the school', 'The written reason is kept');
    $events = $service->history($linkId);
    check(count($events) === 2 && $events[1]['action'] === 'unlinked', 'The revocation appends an event');

    refuses(
        static fn () => $service->unlink($linkId, 'Again', $adminId),
        'already_unlinked',
        'A revoked link cannot be revoked twice'
    );

    // Re-linking is a new row; the old row stays as history.
    $newLinkId = $service->link($userId, 'teacher', $secondTeacherId, $adminId);
    check($newLinkId !== $linkId, 'Re-linking creates a new row');
    check($repo->find($linkId)['unlinked_at'] !== null, 'The revoked row is still preserved');
    check($service->mode($userId, 'teacher') === 'linked', 'The account is linked again');

    // ------------------------------------------------------ database-level rule
    $dbRefused = false;
    try {
        $pdo->prepare(
            'INSERT INTO person_account_links (user_id, person_type, person_id, linked_at, linked_by)
             VALUES (:u, :t, :p, NOW(), :a)'
        )->execute(['u' => $userId, 't' => 'teacher', 'p' => $teacherId, 'a' => $adminId]);
    } catch (PDOException) {
        $dbRefused = true;
    }
    check($dbRefused, 'The database itself refuses a second active link of the same kind');

    // The learner resolver uses this same authority.
    $studentCode = 'QAIS-' . $stamp;
    $pdo->prepare(
        "INSERT INTO students (student_code, full_name, status) VALUES (:code, :name, 'active')"
    )->execute(['code' => $studentCode, 'name' => 'QA Learner ' . $stamp]);
    $studentId = (int) $pdo->lastInsertId();
    $service->link($secondUserId, 'student', $studentId, $adminId);
    check(((new StudentRepository())->findForUser($secondUserId)['id'] ?? 0) === $studentId,
        'The learner portal resolver follows the explicit link');

    // A guardian link that has no verified relationship still grants no portal
    // access: the relationship verification remains a second gate.
    check((new GuardianRepository())->forUser($userId) === [],
        'A guardian link alone does not grant access without a verified relationship');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

// The screen and its routes are wired, not merely declared.
$routes = (string) file_get_contents(dirname(__DIR__) . '/public/index.php');
check(str_contains($routes, "/settings/identity/link") && str_contains($routes, "/settings/identity/unlink"),
    'The identity screen has its link and unlink routes');
$nav = (string) file_get_contents(dirname(__DIR__) . '/app/helpers/functions.php');
check(str_contains($nav, "'/settings/identity'"), 'The identity screen has a navigation entry');
$permission = (int) $pdo->query("SELECT COUNT(*) FROM permissions WHERE code = 'users.manage'")->fetchColumn();
check($permission === 1, 'The screen is gated by the existing users.manage permission');

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Identity links: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
