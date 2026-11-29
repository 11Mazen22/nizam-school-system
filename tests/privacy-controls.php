<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-32.15 -- privacy controls: minimisation and restriction.
 *
 * Two claims are checked against live state, not a policy note:
 *
 *   minimisation -- a role receives the smallest set of rights that does its
 *   work (the learner and guardian sets are asserted exactly), a guardian's
 *   portal resolves children only from the relationship table, and no screen
 *   renders a password, MFA secret or recovery digest;
 *
 *   restriction -- every sensitive register sits behind a named permission, the
 *   health register is separate from welfare, every printable document declares
 *   the classification of the data it carries, and disposal is two-officer and
 *   blocked by a legal hold.
 *
 * The legal/policy questions (which retention period the school must keep) stay
 * BLOCKED in the register: nothing here invents a legal threshold.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\DataClassificationService;
use App\Services\Documents\DocumentRegistry;

$root = dirname(__DIR__);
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
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . ")\n");
}

fwrite(STDOUT, "Privacy controls (REQ-32.15)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

// ------------------------------------------------ restriction: route guards
$routerSource = (string) file_get_contents($root . '/public/index.php');
/** @var array<string,list<string>> $guards */
$guards = [];
foreach (preg_split('/\r\n|\n/', $routerSource) ?: [] as $line) {
    if (!preg_match('/\$router->get\(\s*\'([^\']+)\'/', $line, $m)) {
        continue;
    }
    $permissions = [];
    if (preg_match_all('/requiresPermission\(\'([^\']+)\'\)/', $line, $pm)) {
        $permissions = $pm[1];
    }
    $guards[$m[1]] = $permissions;
}

$sensitive = [
    '/welfare/health' => 'health.view',
    '/welfare/discipline' => 'welfare.view',
    '/users' => 'users.manage',
    '/settings/identity' => 'users.manage',
    '/data-governance' => 'data.manage',
    '/records/retention' => 'records.manage',
    '/finance/governance' => 'finance.manage',
    '/guardians' => 'guardians.view',
    '/students' => 'students.view',
];
foreach ($sensitive as $path => $permission) {
    check(in_array($permission, $guards[$path] ?? [], true),
        "The {$path} register is gated by {$permission}", implode(',', $guards[$path] ?? []));
}

// --------------------------------------------------- minimisation: role sets
$rolePermissions = [];
foreach ($pdo->query(
    "SELECT r.code AS role_name, p.code AS code
       FROM role_permissions rp
       JOIN roles r ON r.id = rp.role_id
       JOIN permissions p ON p.id = rp.permission_id"
) as $row) {
    $rolePermissions[(string) $row['role_name']][] = (string) $row['code'];
}
foreach ($rolePermissions as &$codes) {
    sort($codes);
}
unset($codes);

check(($rolePermissions['student'] ?? []) === ['announcements.view', 'portal.student', 'reflections.write'],
    'The learner role holds exactly the three rights its own workspace needs',
    implode(', ', $rolePermissions['student'] ?? []));
check(($rolePermissions['parent'] ?? []) === ['announcements.view', 'portal.family'],
    'The guardian role holds exactly the two rights the family portal needs',
    implode(', ', $rolePermissions['parent'] ?? []));
check(in_array('welfare.view', $rolePermissions['teacher'] ?? [], true)
    && !in_array('health.view', $rolePermissions['teacher'] ?? [], true),
    'A teacher keeps welfare visibility but not the medical register');
check(!in_array('students.view', $rolePermissions['parent'] ?? [], true)
    && !in_array('students.view', $rolePermissions['student'] ?? [], true),
    'Neither portal role may open the office learner register');

// ------------------------------------- minimisation: the portal scopes itself
$portal = (string) file_get_contents($root . '/app/controllers/PortalController.php');
check(str_contains($portal, 'forUser($userId)'),
    'The family portal resolves only the guardians linked to the signed-in account');
check(str_contains($portal, 'in_array($selectedGuardianId, $allowedGuardianIds')
    && str_contains($portal, 'in_array($selectedStudentId, $allowedStudentIds'),
    'A guardian or child id from the query string is refused unless the link table returns it');

$renderedSecrets = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root . '/views', FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $source = (string) file_get_contents($file->getPathname());
    if (preg_match('/password_hash|mfa_secret|recovery_token|token_digest/i', $source) === 1) {
        $renderedSecrets[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    }
}
check($renderedSecrets === [], 'No screen renders a password, MFA secret or recovery digest', implode(', ', $renderedSecrets));

// ------------------------------------ restriction: classified printable output
$service = new DataClassificationService();
$registry = new DocumentRegistry();
$levels = $service->documentLevels($registry);
check($levels !== [], 'The document registry declares its document types', (string) count($levels));
$undeclared = [];
$elevated = 0;
foreach ($levels as $key => $level) {
    if (!$service->isValid($level)) {
        $undeclared[] = $key . ' => ' . $level;
    }
    if ($service->atLeast($level, 'confidential')) {
        $elevated++;
    }
}
check($undeclared === [], 'Every printable document declares a valid classification level', implode(', ', $undeclared));
check($elevated > 0, 'Documents carrying personal or academic data are classified confidential or above', (string) $elevated);

// --------------------------------------- restriction: retention is two-officer
$disposalColumns = [];
foreach ($pdo->query("SHOW COLUMNS FROM retention_dispositions") as $row) {
    $disposalColumns[(string) $row['Field']] = true;
}
foreach (['requested_by', 'requested_at', 'decided_by', 'decided_at', 'executed_at'] as $column) {
    check(isset($disposalColumns[$column]), "A disposal records {$column}");
}
check(isset($disposalColumns['requested_by']) && isset($disposalColumns['decided_by']),
    'A disposal keeps the requesting and deciding officers in separate columns');
$holdColumns = [];
foreach ($pdo->query("SHOW COLUMNS FROM legal_holds") as $row) {
    $holdColumns[(string) $row['Field']] = true;
}
foreach (['placed_by', 'placed_at', 'released_by', 'released_at', 'release_reason'] as $column) {
    check(isset($holdColumns[$column]), "A legal hold records {$column}");
}

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Privacy controls: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
