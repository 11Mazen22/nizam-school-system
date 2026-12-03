<?php

declare(strict_types=1);

/**
 * Roles governance: creating stable role identities, syncing an explicit
 * permission profile, and the Administrator recovery invariant.
 *
 * The promise is not "checkboxes save". It is that a role code is a stable
 * identifier other modules and route guards can rely on, that a role never
 * receives permission IDs that do not exist, that duplicate codes are refused,
 * and that the administrator can never be locked out of the installation.
 *
 * Runs inside one transaction that is always rolled back.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\RoleRepository;
use App\Services\RoleService;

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

$db = Database::connection();
$roles = new RoleRepository();
$service = new RoleService($roles);

$db->beginTransaction();

try {
    fwrite(STDOUT, "Role governance tests\n" . str_repeat('=', 60) . "\n");

    $allPermissionIds = $roles->allPermissionIds();
    check($allPermissionIds !== [], 'Permission catalogue is non-empty (' . count($allPermissionIds) . ' permissions)');
    // 137 through applications 104/105 (privacy and sources) and 116 (the
    // platform operator and multi-school console). The catalogue grows with
    // each module that ships its own permissions; the exact number is the
    // regression guard against a migration silently deleting or duplicating a
    // code.
    check(count($allPermissionIds) === 137, 'Permission catalogue has the expected 137 codes');

    // --- Invalid input is refused before anything is written -----------------
    expectCode(fn () => $service->create('Bad Code', 'Bad', 'سيئ'), RoleService::ERR_CODE, 'Uppercase/spaced code is refused');
    expectCode(fn () => $service->create('ab', 'Short', 'قصير'), RoleService::ERR_CODE, 'Two-letter code is refused');
    expectCode(fn () => $service->create('9starts_with_digit', 'Digit', 'رقم'), RoleService::ERR_CODE, 'Code starting with a digit is refused');
    expectCode(fn () => $service->create('qa_role', ' ', 'اسم'), RoleService::ERR_NAME, 'Blank English name is refused');
    expectCode(fn () => $service->create('qa_role', 'Name', ''), RoleService::ERR_NAME, 'Blank Arabic name is refused');
    expectCode(fn () => $service->create('admin', 'Admin again', 'مسؤول'), RoleService::ERR_DUPLICATE, 'Duplicate role code is refused');
    check($roles->codeExists('qa_role') === false, 'Refused creations wrote nothing');

    // --- Create with an explicit profile -------------------------------------
    $firstThree = array_slice($allPermissionIds, 0, 3);
    $roleId = $service->create('qa_role', '  QA Role  ', '  دور اختبار  ', array_map('strval', $firstThree));
    $created = $roles->find($roleId);
    check($created !== null, 'Created role is readable');
    check((string) $created['code'] === 'qa_role', 'Created role keeps its stable code');
    check((string) $created['name_en'] === 'QA Role', 'English name is trimmed');
    check((string) $created['name_ar'] === 'دور اختبار', 'Arabic name is trimmed');
    check($roles->permissionIds($roleId) === $firstThree, 'Created role received exactly its chosen permissions');

    // --- Nonexistent permission IDs are dropped, not inserted ----------------
    $secondRole = $service->create('qa_role_two', 'QA Role Two', 'دور اختبار ثانٍ', [999999, $firstThree[0]]);
    check($roles->permissionIds($secondRole) === [$firstThree[0]], 'Nonexistent permission IDs are ignored');

    // --- Update renames and resyncs -----------------------------------------
    $service->update($roleId, 'QA Role Renamed', 'دور اختبار معدّل', array_slice($allPermissionIds, 3, 2));
    $updated = $roles->find($roleId);
    check((string) $updated['name_en'] === 'QA Role Renamed', 'Update renames the role');
    check($roles->permissionIds($roleId) === array_slice($allPermissionIds, 3, 2), 'Update replaces the permission profile exactly');
    check((string) $updated['code'] === 'qa_role', 'Update never rewrites the stable code');

    // --- A permission change is audited with its exact delta ----------------
    // REQ-19.3: an auditor must be able to read which codes moved, not only
    // that a count changed. Two profiles can hold the same number of codes
    // while granting completely different authority.
    $codeOf = [];
    foreach ($roles->permissions() as $permission) {
        $codeOf[(int) $permission['id']] = (string) $permission['code'];
    }
    $auditMeta = static function (int $role) use ($db): array {
        $stmt = $db->prepare(
            "SELECT metadata FROM activity_logs WHERE action = 'role.updated' AND entity_id = :id ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute(['id' => $role]);
        $row = $stmt->fetch();

        return json_decode((string) ($row['metadata'] ?? '{}'), true) ?: [];
    };
    $codesOf = static fn (array $ids): array => array_map(static fn (int $id): string => $codeOf[$id] ?? '?', $ids);

    $meta = $auditMeta($roleId);
    $expectedAdded = $codesOf(array_slice($allPermissionIds, 3, 2));
    $expectedRemoved = $codesOf($firstThree);
    check(($meta['added'] ?? null) === $expectedAdded, 'The audit records exactly the permission codes granted');
    check(($meta['removed'] ?? null) === $expectedRemoved, 'The audit records exactly the permission codes withdrawn');
    check((int) ($meta['before_count'] ?? -1) === 3 && (int) ($meta['permission_count'] ?? -1) === 2, 'The audit records the before and after counts');
    check(($meta['name_changed'] ?? null) === true, 'The audit says whether the role identity also changed');

    // Swap two codes for two different codes: the count is unchanged, so a
    // "count only" audit would hide the real transfer of authority.
    $swapFrom = array_slice($allPermissionIds, 3, 2);
    $swapTo = [$allPermissionIds[30], $allPermissionIds[31]];
    sort($swapFrom);
    sort($swapTo);
    $service->update($roleId, 'QA Role Renamed', 'O_U^O� OOrO�O"OO� U.O1O_U`U,', $swapTo);
    $meta = $auditMeta($roleId);
    $beforeAudit = $db->prepare(
        "SELECT metadata FROM activity_logs WHERE action = 'role.updated' AND entity_id = :id ORDER BY id DESC LIMIT 1 OFFSET 1"
    );
    $beforeAudit->execute(['id' => $roleId]);
    $previous = json_decode((string) ($beforeAudit->fetch()['metadata'] ?? '{}'), true) ?: [];
    check(($previous['permission_count'] ?? null) === count($swapTo), 'The swap keeps the same permission count');
    check(($meta['added'] ?? null) === $codesOf($swapTo), 'An equal-size swap still records what was granted');
    check(($meta['removed'] ?? null) === $codesOf($swapFrom), 'An equal-size swap still records what was withdrawn');

    $refusedAudit = (int) $db->query("SELECT COUNT(*) FROM activity_logs WHERE action = 'role.updated' AND entity_id = 999999")->fetchColumn();
    check($refusedAudit === 0, 'A refused permission change writes no audit entry');

    $service->update($roleId, 'QA Role Renamed', 'دور اختبار معدّل', []);
    check($roles->permissionIds($roleId) === [], 'A role can be reduced to no permissions');

    expectCode(fn () => $service->update(999999, 'Ghost', 'شبح', []), RoleService::ERR_NOT_FOUND, 'Updating a missing role is refused');

    // --- Administrator recovery invariant -----------------------------------
    $admin = null;
    foreach ($roles->all() as $candidate) {
        if ((string) $candidate['code'] === 'admin') {
            $admin = $candidate;
            break;
        }
    }
    check($admin !== null, 'Administrator role exists');
    $adminId = (int) $admin['id'];
    $adminBefore = $roles->permissionIds($adminId);
    // Two kinds of code are deliberately outside the school administrator:
    // reflections.write is meaningful only to the signed-in learner, and the
    // platform.* codes belong to the platform operator who registers schools.
    // Every other code -- including reflections.view and the portals -- belongs
    // to the administrator.
    $operatorOnly = ['reflections.write'];
    $administrableCodes = array_values(array_filter(
        $roles->permissions(),
        static fn (array $permission): bool => !in_array((string) $permission['code'], $operatorOnly, true)
            && !str_starts_with((string) $permission['code'], 'platform.')
    ));
    $administrableIds = array_map(static fn (array $permission): int => (int) $permission['id'], $administrableCodes);
    sort($administrableIds);
    check(
        count($adminBefore) === count($administrableCodes),
        'Administrator starts with every non-learner permission'
    );

    $service->update($adminId, (string) $admin['name_en'], (string) $admin['name_ar'], [$firstThree[0]]);
    $adminAfter = $roles->permissionIds($adminId);
    check(count($adminAfter) === count($administrableIds), 'Administrator keeps every non-learner permission after a narrowed submission');
    check($adminAfter === $administrableIds, 'Administrator permission set is byte-for-byte the non-learner catalogue');
    check(!in_array($operatorOnly[0], $codesOf($adminAfter), true), 'A role edit never hands reflections.write back to the administrator');

    // An admin rename is still allowed; only its authority is locked.
    $service->update($adminId, 'System Administrator', 'مسؤول النظام', []);
    check((string) $roles->find($adminId)['name_en'] === 'System Administrator', 'Administrator identity can still be renamed');
    check(count($roles->permissionIds($adminId)) === count($administrableIds), 'Renaming does not disturb the administrator catalogue');

    // --- Permission module grouping is fully translated ---------------------
    $modules = [];
    foreach ($roles->permissions() as $permission) {
        $modules[(string) $permission['module']] = true;
    }
    // 30 through migration 071; 074-116 added communication, safety,
    // academics, trips, records, data, help, facilities, committees, privacy,
    // sources and platform groups.
    check(count($modules) === 41, 'Permission catalogue spans 41 module groups (' . count($modules) . ')');
    $untranslated = [];
    foreach (array_keys($modules) as $module) {
        $label = permissionGroupLabel($module);
        if ($label === $module || preg_match('/^[a-z_]+$/', $label) === 1) {
            $untranslated[] = $module;
        }
    }
    check($untranslated === [], 'Every permission module has a human label' . ($untranslated === [] ? '' : ' (raw: ' . implode(', ', $untranslated) . ')'));

    // --- Audit trail records the change -------------------------------------
    $audit = $db->prepare(
        "SELECT COUNT(*) FROM activity_logs WHERE entity_type = 'roles' AND entity_id = :id AND action IN ('role.created', 'role.updated')"
    );
    $audit->execute(['id' => $roleId]);
    check((int) $audit->fetchColumn() >= 3, 'Role creation and updates are written to the activity log');
} catch (Throwable $e) {
    check(false, 'Unhandled exception: ' . $e->getMessage());
} finally {
    $db->rollBack();
}

fwrite(STDOUT, str_repeat('-', 60) . "\n");
fwrite(STDOUT, sprintf("%d passed, %d failed\n", $passed, $failed));
if ($failed > 0) {
    fwrite(STDOUT, "Failures:\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
exit(0);
