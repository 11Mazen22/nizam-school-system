<?php

declare(strict_types=1);

/**
 * The legacy `staff` template must hold exactly the rights the module
 * migrations intended, and migration 114 must converge a historical
 * installation without widening anything else.
 *
 * Why this exists: migrations 047-089 grant staff rights by role code. An
 * installation whose `staff` row was created by the seed *after* those
 * migrations had run silently kept only the seed's seventeen grants, so an
 * ordinary staff member lost the committees, front-office, homework and
 * projects screens while the access matrix said they had them. Migration 114
 * re-applies the documented set. This suite states the contract and proves the
 * convergence migration is idempotent on a live installation.
 *
 * It runs against the configured database (CI installs a fresh schema; see
 * .github/workflows/ci.yml), so it covers both a fresh install and -- on a
 * developer machine or a converged server -- the upgrade path.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;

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
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail !== '' ? " -- {$detail}" : '') . "\n");
}

/** @return list<string> */
function staffCodes(PDO $db): array
{
    $codes = $db->query(
        "SELECT p.code FROM role_permissions rp
           JOIN roles r ON r.id = rp.role_id
           JOIN permissions p ON p.id = rp.permission_id
          WHERE r.code = 'staff'
          ORDER BY p.code"
    )->fetchAll(PDO::FETCH_COLUMN);

    return array_map(static fn ($code): string => (string) $code, $codes);
}

function duplicateStaffGrants(PDO $db): int
{
    return (int) $db->query(
        "SELECT COUNT(*) FROM (
            SELECT rp.role_id, rp.permission_id
              FROM role_permissions rp
              JOIN roles r ON r.id = rp.role_id
             WHERE r.code = 'staff'
             GROUP BY rp.role_id, rp.permission_id
            HAVING COUNT(*) > 1
         ) duplicated"
    )->fetchColumn();
}

function roleGrantCount(PDO $db, string $role): int
{
    return (int) $db->query(
        "SELECT COUNT(*) FROM role_permissions rp
           JOIN roles r ON r.id = rp.role_id
          WHERE r.code = " . $db->quote($role)
    )->fetchColumn();
}

$db = Database::connection();
$driver = (string) $db->getAttribute(PDO::ATTR_DRIVER_NAME);
$migration = $root . '/database/migrations'
    . ($driver === 'pgsql' ? '-pg' : '')
    . '/114_staff_role_grants.sql';

$documented = [
    'academic_years.view', 'activity_log.view', 'announcements.view',
    'assets.view', 'assignments.view', 'attendance.manage', 'attendance.view',
    'calendar.view', 'classes.view', 'collaboration.post', 'collaboration.view',
    'committees.view', 'emergency.view', 'exams.view',
    'executive.delegations.view', 'executive.view', 'facilities.view',
    'front_office.view', 'gate.manage', 'gate.view', 'grades.view',
    'homework.view', 'improvement.view', 'maintenance.view', 'projects.view',
    'reports.export', 'reports.view', 'rubrics.view', 'safety.view',
    'students.create', 'students.edit', 'students.view', 'subjects.view',
    'teachers.view', 'timetable.view', 'trips.view', 'welfare.view',
];
sort($documented);

fwrite(STDOUT, "Staff role grants ({$driver})\n");
check(is_file($migration), 'Migration 114 is present in this engine\'s tree');

$before = staffCodes($db);
check(count($before) === 37, 'The staff template holds 37 rights', 'got ' . count($before));
$missing = array_values(array_diff($documented, $before));
$extra = array_values(array_diff($before, $documented));
check($missing === [], 'No documented staff right is missing', implode(', ', $missing));
check($extra === [], 'No undocumented right is held', implode(', ', $extra));
check(duplicateStaffGrants($db) === 0, 'No staff grant is duplicated');

// The convergence migration must never hand an ordinary staff member account
// administration, settings, the privacy register, finance, HR, payroll or a
// role editor: those screens belong to named responsibilities.
foreach ([
    'users.manage' => 'account administration',
    'roles.manage' => 'role editing',
    'settings.manage' => 'school settings',
    'privacy.view' => 'the privacy register',
    'finance.view' => 'school finance',
    'hr.view' => 'personnel records',
    'payroll.view' => 'payroll',
] as $code => $label) {
    check(!in_array($code, $before, true), "The staff template cannot reach {$label}");
}

$adminBefore = roleGrantCount($db, 'admin');
$ownerBefore = roleGrantCount($db, 'owner');
check($adminBefore === 134, 'The administrator holds 134 school rights', 'got ' . $adminBefore);
check($ownerBefore === 113, 'The board owner holds 113 school rights', 'got ' . $ownerBefore);

// Re-execution: the migration is written to be safe on every installation,
// including one where a later deploy runs it again by hand. Nothing may
// change, and no second row may appear.
$sql = (string) file_get_contents($migration);
$db->exec($sql);
$db->exec($sql);

$after = staffCodes($db);
check($after === $before, 'Running migration 114 twice changes no grant');
check(duplicateStaffGrants($db) === 0, 'Running migration 114 twice creates no duplicate');
check(roleGrantCount($db, 'admin') === $adminBefore, 'The administrator is untouched by the re-run');
check(roleGrantCount($db, 'owner') === $ownerBefore, 'The board owner is untouched by the re-run');

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
