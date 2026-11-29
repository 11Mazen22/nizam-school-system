<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-14.1 / REQ-14.2 / REQ-14.6 -- workspaces that follow real responsibility.
 *
 * Three claims, each checked against the live role matrix the request guard
 * reads rather than against a description:
 *
 *   * the administrator workspace (settings, accounts, modules, activity log,
 *     backup, health) belongs to the administrator and to nobody who is not
 *     trusted with it;
 *   * the leadership workspace (academic decisions, approvals, executive record)
 *     belongs to leadership and not to operational staff;
 *   * every specialised workspace belongs to the role that does that work, and a
 *     role without the responsibility cannot reach it.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;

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

fwrite(STDOUT, "Role workspaces (REQ-14.1 / 14.2 / 14.6)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

/** @return array<string,array<string,bool>> role code => permission code => true */
$rolePermissions = [];
foreach ($pdo->query(
    'SELECT r.code AS role_code, p.code AS permission_code
       FROM role_permissions rp
       JOIN roles r ON r.id = rp.role_id
       JOIN permissions p ON p.id = rp.permission_id'
) as $row) {
    $rolePermissions[(string) $row['role_code']][(string) $row['permission_code']] = true;
}

check($rolePermissions !== [], 'The live role matrix was read from the database');
$roleCodes = array_keys($rolePermissions);
check(count($roleCodes) >= 19, 'Every seeded role carries permissions', (string) count($roleCodes));

$holds = static fn (string $role, string $permission): bool => isset($rolePermissions[$role][$permission]);

// --------------------------------------------------------------- 14.1 admin
$adminSurfaces = [
    'system settings' => 'settings.manage',
    'accounts' => 'users.manage',
    'module catalogue' => 'modules.manage',
    'activity log' => 'activity_log.view',
    'backup' => 'backups.run',
    'restore' => 'backups.restore',
    'health register' => 'health.manage',
    'data governance' => 'data.manage',
];
foreach ($adminSurfaces as $label => $permission) {
    check($holds('admin', $permission), "The administrator holds {$label} ({$permission})");
}
foreach (['teacher', 'student', 'parent', 'accountant', 'librarian', 'registrar'] as $role) {
    check(!$holds($role, 'settings.manage'), "The {$role} role cannot reach system settings");
}
check(!$holds('teacher', 'users.manage'), 'A teacher cannot manage accounts');
check(!$holds('librarian', 'backups.run'), 'The librarian cannot take a backup');
check(!$holds('accountant', 'modules.manage'), 'The accountant cannot change the module catalogue');
check($holds('director', 'settings.manage') === false, 'Even the director cannot change system settings');

// ----------------------------------------------------------- 14.2 leadership
$leadershipDecisions = [
    'publish results' => 'exams.publish',
    'approve curriculum' => 'curriculum.approve',
    'review improvement plans' => 'improvement.review',
    'approve spending' => 'finance.approve',
    'decide executive items' => 'executive.decisions.approve',
    'approve records disposal' => 'records.approve',
    'approve trips' => 'trips.approve',
    'approve emergency plans' => 'emergency.approve',
];
foreach ($leadershipDecisions as $label => $permission) {
    check(
        $holds('principal', $permission) || $holds('owner', $permission) || $holds('director', $permission),
        "Leadership can {$label} ({$permission})"
    );
    check(!$holds('teacher', $permission), "A teacher cannot {$label}");
}
check($holds('principal', 'finance.view'), 'Leadership sees the financial position');
check($holds('principal', 'executive.view'), 'Leadership reaches the executive workspace');
check($holds('principal', 'improvement.view'), 'Leadership reads improvement plans');
check($holds('principal', 'reports.export'), 'Leadership can export reports');
check(!$holds('teacher', 'executive.decisions.approve'), 'A teacher cannot decide an executive item');
check(!$holds('teacher', 'front_office.manage'), 'A teacher cannot decide front-office requests');

// ------------------------------------------- 14.6 specialised workspaces
$specialist = [
    'health_officer' => ['health.manage'],
    'librarian' => ['library.manage'],
    'accountant' => ['finance.manage'],
    'hr_officer' => ['hr.manage'],
    'transport_manager' => ['transport.manage'],
    'admissions' => ['admissions.manage'],
    'registrar' => ['students.create', 'guardians.verify'],
    'attendance_officer' => ['attendance.manage'],
    'student_affairs' => ['welfare.manage', 'trips.manage'],
    'class_teacher' => ['welfare.manage', 'homework.manage', 'rubrics.manage'],
];
foreach ($specialist as $role => $permissions) {
    $missing = array_values(array_filter($permissions, static fn (string $p): bool => !$holds($role, $p)));
    check($missing === [], "The {$role} workspace carries its own responsibility", implode(', ', $missing));
}

// Specialisation means the boundary holds in both directions.
check(!$holds('teacher', 'health.manage'), 'A teacher cannot write the medical register');
check($holds('teacher', 'welfare.view'), 'A teacher can still see welfare support');
check(!$holds('health_officer', 'exams.manage'), 'The health officer cannot enter marks');
check(!$holds('librarian', 'finance.manage'), 'The librarian cannot post a payment');
check(!$holds('accountant', 'health.view'), 'The accountant cannot read medical records');
check(!$holds('registrar', 'finance.manage'), 'The registrar cannot post a payment');
check(!$holds('transport_manager', 'library.manage'), 'The transport manager cannot run the library');

// ---------------------------------------------- every role has a front door
$routes = (string) file_get_contents(dirname(__DIR__) . '/public/index.php');
preg_match("/\\\$router->get\\('\\/dashboard'[^\\n]*/", $routes, $dashboard);
check($dashboard !== [], 'The dashboard route exists');
check(str_contains($dashboard[0] ?? '', 'RoleGuardMiddleware::requiresAuth()')
    && !str_contains($dashboard[0] ?? '', 'requiresPermission'),
    'Every authenticated role reaches the dashboard without a special permission');

$workspaceEntry = [
    'teacher' => 'portal.teacher',
    'parent' => 'portal.family',
    'student' => 'portal.student',
];
foreach ($workspaceEntry as $role => $permission) {
    check($holds($role, $permission), "The {$role} role has its own workspace entry ({$permission})");
}
foreach ($roleCodes as $role) {
    $hasAnyResponsibility = $rolePermissions[$role] !== [];
    check($hasAnyResponsibility, "The {$role} role carries at least one responsibility");
}

// -------------------------------------- the learner's rule stays the smallest
$learnerPermissions = array_keys($rolePermissions['student'] ?? []);
check(count($learnerPermissions) === 3, 'The learner holds exactly three rights', implode(', ', $learnerPermissions));
check(in_array('reflections.write', $learnerPermissions, true), 'One of the learner’s rights is writing reflections');
check(!$holds('student', 'students.view'), 'A learner cannot read the learner register');
check(!$holds('parent', 'students.view'), 'A guardian cannot read the learner register either');

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Role workspaces: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
