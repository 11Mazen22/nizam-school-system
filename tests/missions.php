<?php

declare(strict_types=1);

/**
 * Unified mission center (mandate §10).
 *
 *   php tests/missions.php
 *
 * Proves the projection contract against the real application:
 *  - every active account resolves without an exception;
 *  - each mission carries the full contract (identity, type, status, entity);
 *  - ids are unique, stable across loads, and the summary agrees with the list;
 *  - status and priority follow one central rule, independent of the wall clock;
 *  - a permission-less account produces nothing, and each permission only
 *    unlocks the sources its destination route serves;
 *  - a learner's and a guardian's missions are scoped to their own linked
 *    records, never to another person's;
 *  - completing the underlying record removes its mission (rolled back).
 *
 * Exit codes: 0 passed, 1 failed, 2 blocked (no database).
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\GuardianRepository;
use App\Repositories\HomeworkRepository;
use App\Repositories\StudentRepository;
use App\Services\MissionService;

$passed = 0;
$failed = 0;
$skipped = 0;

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

function skip(string $label): void
{
    global $skipped;
    $skipped++;
    fwrite(STDOUT, "  SKIP  {$label}\n");
}

try {
    $pdo = Database::connection();
    $pdo->query('SELECT 1')->fetchColumn();
} catch (Throwable $error) {
    fwrite(STDERR, 'BLOCKED: no database -- ' . $error->getMessage() . "\n");
    exit(2);
}

$yearId = (int) ($pdo->query(
    "SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id DESC LIMIT 1"
)->fetchColumn() ?: 0);

$allPermissions = $pdo->query('SELECT code FROM permissions')->fetchAll(PDO::FETCH_COLUMN) ?: [];
$users = $pdo->query(
    'SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY id ASC'
)->fetchAll() ?: [];

// A fixed reference date keeps the assertions independent of the clock and of
// where the suite runs relative to midnight.
$asOf = '2026-12-05';
$asOfTs = strtotime($asOf);

fwrite(STDOUT, "Mission center -- year {$yearId}, " . count($users) . " active accounts, reference {$asOf}\n");

check($yearId > 0, 'an active academic year exists');
check($allPermissions !== [], 'the permission catalogue is populated');
check($users !== [], 'at least one active account exists');

$service = new MissionService();
$students = new StudentRepository();
$guardians = new GuardianRepository();
$required = ['id', 'role', 'source', 'type', 'status', 'title', 'description', 'url', 'action', 'icon', 'priority', 'due', 'overdue', 'entity'];
$priorities = ['critical', 'high', 'normal', 'low'];
$statuses = ['overdue', 'due_soon', 'upcoming', 'action_required'];
$knownSources = ['homework', 'attendance', 'recovery', 'admissions', 'hr', 'finance'];
$knownRoles = ['student', 'teacher', 'guardian', 'administrator', 'finance'];

// ---- Priority model: one centralized rule, no database required ----------
fwrite(STDOUT, "\nPriority rules\n");
check(MissionService::priorityFor('recovery', false) === 'critical', 'A recovery request is always critical');
check(MissionService::priorityFor('homework', true) === 'high', 'Overdue work is high priority');
check(MissionService::priorityFor('homework', false, 1) === 'high', 'Work due today or tomorrow is high priority');
check(MissionService::priorityFor('homework', false, 6) === 'normal', 'Future work is normal priority');
check(MissionService::priorityFor('attendance', false, null) === 'normal', 'Work without a deadline is normal priority');

// ---- Contract, isolation and summary per account ------------------------
foreach ($users as $user) {
    $userId = (int) $user['id'];

    $_SESSION['user_id'] = $userId;
    $_SESSION['permissions'] = $allPermissions;
    $result = $service->forUser($userId, $yearId, $asOf);

    $ids = [];
    $shapeOk = true;
    $urlOk = true;
    $statusOk = true;
    $entityOk = true;
    $dueOk = true;

    $student = $students->findForUser($userId);
    $studentId = $student === null ? null : (int) $student['id'];

    $verifiedChildren = [];
    foreach ($guardians->forUser($userId) as $guardian) {
        foreach ($guardians->getStudentsForGuardian((int) $guardian['id'], true) as $child) {
            $verifiedChildren[(int) $child['id']] = true;
        }
    }

    foreach ($result['missions'] as $mission) {
        foreach ($required as $key) {
            if (!array_key_exists($key, $mission)) {
                $shapeOk = false;
            }
        }
        $ids[] = (string) ($mission['id'] ?? '');
        if (!in_array($mission['priority'] ?? '', $priorities, true)) {
            $shapeOk = false;
        }
        if (!in_array($mission['status'] ?? '', $statuses, true)) {
            $statusOk = false;
        }
        if (!in_array($mission['source'] ?? '', $knownSources, true)) {
            $shapeOk = false;
        }
        if (!in_array($mission['role'] ?? '', $knownRoles, true)) {
            $shapeOk = false;
        }
        if (($mission['title'] ?? '') === '' || ($mission['description'] ?? '') === '' || ($mission['action'] ?? '') === '') {
            $shapeOk = false;
        }
        if (!str_starts_with((string) ($mission['url'] ?? ''), '/')) {
            $urlOk = false;
        }
        if (!is_array($mission['entity'] ?? null) || (string) ($mission['entity']['kind'] ?? '') === '') {
            $entityOk = false;
        }
        if (!is_bool($mission['overdue'] ?? null)) {
            $shapeOk = false;
        }

        $due = $mission['due'] ?? null;
        if ($due !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $due) !== 1) {
            $dueOk = false;
        }
        // The contract must be internally consistent against the fixed date.
        $expectedOverdue = $due !== null && strtotime((string) $due) < $asOfTs;
        if (($mission['overdue'] ?? null) !== $expectedOverdue) {
            $dueOk = false;
        }
        if ($mission['overdue'] === true && $mission['status'] !== 'overdue') {
            $statusOk = false;
        }
        if ($mission['overdue'] !== true && $due === null && $mission['status'] !== 'action_required') {
            $statusOk = false;
        }

        // Learner missions must belong to this account's own linked learner.
        if (($mission['role'] ?? '') === 'student' && ($mission['entity']['kind'] ?? '') === 'homework') {
            if ($studentId === null || (int) ($mission['entity']['student'] ?? 0) !== $studentId) {
                $entityOk = false;
            }
        }
        // Guardian missions must belong to a verified child of this account.
        if (($mission['role'] ?? '') === 'guardian') {
            $childId = (int) ($mission['entity']['student'] ?? 0);
            if ($childId <= 0 || !isset($verifiedChildren[$childId])) {
                $entityOk = false;
            }
        }
    }

    check($shapeOk, "user {$userId}: every mission is well formed");
    check($urlOk, "user {$userId}: every mission links to a local destination");
    check($statusOk, "user {$userId}: every status agrees with the deadline");
    check($dueOk, "user {$userId}: overdue agrees with the reference date");
    check($entityOk, "user {$userId}: every mission is scoped to this account's own records");
    check(count($ids) === count(array_unique($ids)), "user {$userId}: mission ids are unique");
    check(
        (int) $result['summary']['open'] === count($result['missions']),
        "user {$userId}: summary agrees with the list"
    );
    check(
        (int) $result['summary']['overdue'] === count(array_filter($result['missions'], static fn (array $m): bool => $m['overdue'])),
        "user {$userId}: overdue count agrees with the list"
    );
    check(
        (int) $result['summary']['high'] === count(array_filter(
            $result['missions'],
            static fn (array $m): bool => in_array($m['priority'], ['critical', 'high'], true)
        )),
        "user {$userId}: high-priority count agrees with the list"
    );
    check(
        (int) $result['summary']['upcoming'] === count(array_filter(
            $result['missions'],
            static fn (array $m): bool => in_array($m['status'], ['due_soon', 'upcoming'], true)
        )),
        "user {$userId}: due-soon count agrees with the list"
    );
    check(
        array_sum($result['byRole']) === count($result['missions']),
        "user {$userId}: role totals agree with the list"
    );

    // Stable identity: the same records must not receive new ids on reload.
    $again = $service->forUser($userId, $yearId, $asOf);
    $againIds = array_map(static fn (array $m): string => (string) $m['id'], $again['missions']);
    check($ids === $againIds, "user {$userId}: mission ids are stable across loads");

    // A permission-less run must produce nothing: every generator is gated by
    // the permission its destination route enforces.
    $_SESSION['permissions'] = [];
    $denied = $service->forUser($userId, $yearId, $asOf);
    check($denied['missions'] === [], "user {$userId}: no mission leaks without permissions");
}

unset($_SESSION['permissions']);

// ---- Permission isolation: one permission cannot unlock another module ----
fwrite(STDOUT, "\nPermission isolation\n");
$matrix = [
    'portal.student' => ['homework', 'attendance'],
    'portal.teacher' => ['homework', 'attendance'],
    'portal.family' => ['homework'],
    'users.manage' => ['recovery'],
    'admissions.view' => ['admissions'],
    'hr.manage' => ['hr'],
    'finance.view' => ['finance'],
    'attendance.manage' => ['attendance'],
];
foreach ($matrix as $permission => $allowedSources) {
    $leak = [];
    foreach ($users as $user) {
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['permissions'] = [$permission];
        foreach ($service->forUser((int) $user['id'], $yearId, $asOf)['missions'] as $mission) {
            if (!in_array($mission['source'], $allowedSources, true)) {
                $leak[] = $mission['source'] . ':' . $mission['id'];
            }
        }
    }
    check($leak === [], "permission {$permission} only unlocks " . implode('/', $allowedSources));
}
unset($_SESSION['permissions']);

// ---- Completion semantics: the source record wins ------------------------
fwrite(STDOUT, "\nCompletion semantics\n");
$target = null;
foreach ($users as $user) {
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['permissions'] = $allPermissions;
    foreach ($service->forUser((int) $user['id'], $yearId, $asOf)['missions'] as $mission) {
        if ($mission['role'] === 'student' && ($mission['entity']['kind'] ?? '') === 'homework') {
            $target = ['user' => (int) $user['id'], 'mission' => $mission];
            break 2;
        }
    }
}

if ($target === null) {
    // No linked learner in this dataset: build the smallest honest fixture --
    // a student link, a published assignment and a future assignment -- inside
    // one transaction, assert the projection, then roll everything back.
    $pdo->beginTransaction();
    try {
        $studentId = (int) ($pdo->query(
            "SELECT e.student_id FROM student_enrollments e
               JOIN students s ON s.id = e.student_id
              WHERE e.academic_year_id = " . $yearId . " AND e.status = 'active' AND s.status = 'active'
              ORDER BY e.student_id LIMIT 1"
        )->fetchColumn() ?: 0);
        $classId = (int) ($pdo->query(
            "SELECT class_id FROM student_enrollments
              WHERE student_id = " . $studentId . " AND academic_year_id = " . $yearId . " LIMIT 1"
        )->fetchColumn() ?: 0);
        $subjectId = (int) ($pdo->query('SELECT id FROM subjects ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
        $fixtureUser = (int) ($pdo->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);

        if ($studentId === 0 || $classId === 0 || $subjectId === 0 || $fixtureUser === 0) {
            skip('no learner/class/subject exists to build a completion fixture');
        } else {
            $pdo->prepare(
                "INSERT INTO person_account_links (user_id, person_type, person_id, linked_at)
                 VALUES (:user, 'student', :student, :at)"
            )->execute(['user' => $fixtureUser, 'student' => $studentId, 'at' => $asOf . ' 08:00:00']);

            $insert = $pdo->prepare(
                "INSERT INTO homework_assignments
                    (academic_year_id, class_id, subject_id, title, assigned_on, due_on, status)
                 VALUES (:year, :class, :subject, :title, :assigned, :due, 'published')"
            );
            $insert->execute([
                'year' => $yearId,
                'class' => $classId,
                'subject' => $subjectId,
                'title' => 'Mission fixture ' . bin2hex(random_bytes(4)),
                'assigned' => date('Y-m-d', $asOfTs - 2 * 86400),
                'due' => date('Y-m-d', $asOfTs - 86400),
            ]);
            $assignmentId = (int) $pdo->lastInsertId();

            $insert->execute([
                'year' => $yearId,
                'class' => $classId,
                'subject' => $subjectId,
                'title' => 'Future fixture ' . bin2hex(random_bytes(4)),
                'assigned' => date('Y-m-d', $asOfTs + 86400),
                'due' => date('Y-m-d', $asOfTs + 5 * 86400),
            ]);
            $futureId = (int) $pdo->lastInsertId();

            $_SESSION['user_id'] = $fixtureUser;
            $_SESSION['permissions'] = $allPermissions;
            $fixture = $service->forUser($fixtureUser, $yearId, $asOf);
            $fixtureIds = array_map(static fn (array $m): string => (string) $m['id'], $fixture['missions']);
            $missionId = 'homework:student:' . $studentId . ':' . $assignmentId;

            check(in_array($missionId, $fixtureIds, true), 'a published, past-due assignment projects a learner mission');
            check(
                !in_array('homework:student:' . $studentId . ':' . $futureId, $fixtureIds, true),
                'an assignment set for a later day is not yet a mission'
            );

            (new HomeworkRepository())->markSubmitted($assignmentId, $studentId, 'submitted', $asOf);
            $afterFixture = $service->forUser($fixtureUser, $yearId, $asOf);
            $afterFixtureIds = array_map(static fn (array $m): string => (string) $m['id'], $afterFixture['missions']);
            check(!in_array($missionId, $afterFixtureIds, true), 'submitting the work removes its mission');
        }
    } finally {
        $pdo->rollBack();
        unset($_SESSION['permissions']);
    }
} else {
    $pdo->beginTransaction();
    try {
        $assignmentId = (int) $target['mission']['entity']['id'];
        $studentId = (int) $target['mission']['entity']['student'];
        (new HomeworkRepository())->markSubmitted($assignmentId, $studentId, 'submitted', $asOf);

        $after = $service->forUser($target['user'], $yearId, $asOf);
        $afterIds = array_map(static fn (array $m): string => (string) $m['id'], $after['missions']);
        check(
            !in_array((string) $target['mission']['id'], $afterIds, true),
            'submitting the work removes its mission'
        );
    } finally {
        $pdo->rollBack();
    }

    $restored = $service->forUser($target['user'], $yearId, $asOf);
    $restoredIds = array_map(static fn (array $m): string => (string) $m['id'], $restored['missions']);
    check(
        in_array((string) $target['mission']['id'], $restoredIds, true),
        'the mission returns when the submission is rolled back'
    );
}
unset($_SESSION['permissions']);

// ---- Registration: route, navigation, bilingual namespace ---------------
fwrite(STDOUT, "\nRegistration\n");
$index = (string) file_get_contents($root . '/public/index.php');
check(
    str_contains($index, "\$router->get('/missions'") && str_contains($index, 'MissionController'),
    'GET /missions is registered to MissionController'
);
check(
    str_contains($index, "\$router->get('/missions'") && preg_match(
        "/\\\$router->get\\('\\/missions'[^\\n]*requiresAuth\\(\\)/",
        $index
    ) === 1,
    'GET /missions requires authentication'
);
$nav = (string) file_get_contents($root . '/app/helpers/functions.php');
check(str_contains($nav, "'href' => '/missions'"), 'the sidebar advertises the mission center');

$en = require $root . '/lang/en.php';
$ar = require $root . '/lang/ar.php';
$enKeys = array_values(array_filter(array_keys($en), static fn (string $k): bool => str_starts_with($k, 'missions.')));
$arKeys = array_values(array_filter(array_keys($ar), static fn (string $k): bool => str_starts_with($k, 'missions.')));
sort($enKeys);
sort($arKeys);
check($enKeys !== [], 'the mission namespace exists in English');
check($enKeys === $arKeys, 'mission keys are identical in Arabic and English');

$sources = ['homework', 'attendance', 'recovery', 'admissions', 'hr', 'finance'];
$sourcesComplete = true;
foreach ($sources as $source) {
    if (!isset($en['missions.source.' . $source]) || !isset($ar['missions.source.' . $source])) {
        $sourcesComplete = false;
    }
}
check($sourcesComplete, 'every mission source has a bilingual label');

$roles = ['student', 'teacher', 'guardian', 'administrator', 'finance'];
$rolesComplete = true;
foreach ($roles as $role) {
    if (!isset($en['missions.role.' . $role]) || !isset($ar['missions.role.' . $role])) {
        $rolesComplete = false;
    }
}
check($rolesComplete, 'every mission role has a bilingual label');

$statusLabels = true;
foreach ($statuses as $status) {
    if (!isset($en['missions.status.' . $status]) || !isset($ar['missions.status.' . $status])) {
        $statusLabels = false;
    }
}
check($statusLabels, 'every mission status has a bilingual label');

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed, {$skipped} skipped\n");
exit($failed === 0 ? 0 : 1);
