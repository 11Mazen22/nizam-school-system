<?php

declare(strict_types=1);

/**
 * REQ-A.2 -- stakeholder roles and the access matrix.
 *
 * The matrix is not prose written once and forgotten: this suite regenerates
 * every row from the live `roles`, `permissions` and `role_permissions`
 * tables and compares it with docs/access-matrix.md byte for byte. Run
 *
 *     php tests/access-matrix.php --write
 *
 * after a role or permission change to refresh the document, then run it
 * without the flag in CI.
 *
 * The same suite also states the governance rules the raw tables cannot:
 *  - the learner role is the only holder of reflections.write;
 *  - an administrator holds every permission except that learner-only write;
 *  - the guardian portal role keeps only the four reading rights it needs;
 *  - every role code resolves to a bilingual name.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;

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

$db = Database::connection();

/**
 * The generated body: a catalogue of every permission, then one section per
 * role listing its permissions grouped by module.
 *
 * @return array{markdown:string,roles:array<string,list<string>>,catalogue:array<string,string>}
 */
function renderMatrix(PDO $db): array
{
    $catalogue = $db->query(
        'SELECT code, name_en, name_ar, module FROM permissions ORDER BY module ASC, code ASC'
    )->fetchAll();
    $roles = $db->query('SELECT id, code, name_en, name_ar FROM roles ORDER BY code ASC')->fetchAll();
    $grants = $db->query(
        'SELECT r.code AS role_code, p.module, p.code
           FROM role_permissions rp
           JOIN roles r ON r.id = rp.role_id
           JOIN permissions p ON p.id = rp.permission_id
          ORDER BY r.code ASC, p.module ASC, p.code ASC'
    )->fetchAll();

    $byRole = [];
    foreach ($grants as $grant) {
        $byRole[(string) $grant['role_code']][] = (string) $grant['code'];
    }

    $escape = static fn (string $value): string => str_replace('|', '\\|', $value);

    $out = [];
    $out[] = '## Permission catalogue';
    $out[] = '';
    $out[] = 'Every permission the application knows, with its bilingual label and module. '
        . 'A permission that appears here but on no role is a permission no account can exercise.';
    $out[] = '';
    $out[] = '| Code | English | Arabic | Module |';
    $out[] = '| --- | --- | --- | --- |';
    foreach ($catalogue as $permission) {
        $out[] = '| `' . $escape((string) $permission['code']) . '` | '
            . $escape((string) $permission['name_en']) . ' | '
            . $escape((string) $permission['name_ar']) . ' | '
            . '`' . $escape((string) $permission['module']) . '` |';
    }

    $out[] = '';
    $out[] = '## Roles';
    $out[] = '';
    $out[] = 'Each role lists the permission codes it actually holds, grouped by module. '
        . 'The count is the number of grants, not the number of modules.';
    foreach ($roles as $role) {
        $code = (string) $role['code'];
        $held = $byRole[$code] ?? [];
        $modules = [];
        foreach ($grants as $grant) {
            if ((string) $grant['role_code'] !== $code) {
                continue;
            }
            $modules[(string) $grant['module']][] = (string) $grant['code'];
        }
        $out[] = '';
        $out[] = '### ' . $code . ' -- ' . $escape((string) $role['name_en']) . ' / ' . $escape((string) $role['name_ar']);
        $out[] = '';
        $out[] = '**' . count($held) . ' of ' . count($catalogue) . ' permissions.**';
        if ($modules === []) {
            $out[] = '';
            $out[] = '_No permission granted._';
            continue;
        }
        foreach ($modules as $module => $codes) {
            $out[] = '';
            $out[] = '- **' . $module . '** (' . count($codes) . '): '
                . implode(', ', array_map(static fn (string $c): string => '`' . $c . '`', $codes));
        }
    }
    $out[] = '';

    return [
        'markdown' => implode("\n", $out),
        'roles' => $byRole,
        'catalogue' => array_combine(
            array_map(static fn (array $row): string => (string) $row['code'], $catalogue),
            array_map(static fn (array $row): string => (string) $row['module'], $catalogue)
        ),
    ];
}

$rendered = renderMatrix($db);
$roles = $db->query('SELECT code, name_en, name_ar FROM roles ORDER BY code ASC')->fetchAll();
$roleCodes = array_map(static fn (array $row): string => (string) $row['code'], $roles);
$permissionCount = count($rendered['catalogue']);

fwrite(STDOUT, "Access matrix\n");
check(count($roles) === 20, 'The database defines 20 roles');
check($permissionCount === 137, 'The database defines 137 permissions');
check(count(array_unique(array_values($rendered['catalogue']))) === 41, 'Those permissions span 41 modules');
$unnamed = array_filter($roles, static fn (array $row): bool =>
    trim((string) $row['name_en']) === '' || trim((string) $row['name_ar']) === '');
check($unnamed === [], 'Every role has an English and an Arabic name');

$adminGrants = $rendered['roles']['admin'] ?? [];
check(count($adminGrants) === 134, 'The administrator holds 134 school permissions');
$missing = array_values(array_diff(array_keys($rendered['catalogue']), $adminGrants));
sort($missing);
check($missing === ['platform.manage', 'platform.schools.view', 'reflections.write'],
    'An administrator holds every school permission, never platform or learner-only writes');

$platformLeaks = [];
foreach ($rendered['roles'] as $code => $grants) {
    if ($code !== 'platform_admin' && array_filter($grants, static fn (string $p): bool => str_starts_with($p, 'platform.')) !== []) {
        $platformLeaks[] = $code;
    }
}
check($platformLeaks === [], 'No school role inherits a platform permission');

$reflectionHolders = [];
foreach ($rendered['roles'] as $code => $grants) {
    if (in_array('reflections.write', $grants, true)) {
        $reflectionHolders[] = $code;
    }
}
check($reflectionHolders === ['student'], 'Only the learner role can write a reflection');

$studentGrants = $rendered['roles']['student'] ?? [];
sort($studentGrants);
check($studentGrants === ['announcements.view', 'portal.student', 'reflections.write'],
    'The learner role holds exactly its three rights');
$parentGrants = $rendered['roles']['parent'] ?? [];
sort($parentGrants);
check($parentGrants === ['announcements.view', 'portal.family'], 'The guardian role holds exactly its two rights');

// A role that cannot read the student body cannot reach a portal identity:
// the family and student routes are gated by their own portal permission.
check(in_array('portal.family', $parentGrants, true) && !in_array('portal.student', $parentGrants, true),
    'The guardian role cannot open a learner workspace');
check(!in_array('portal.family', $studentGrants, true) && !in_array('users.manage', $studentGrants, true),
    'The learner role cannot open the family workspace or switch identity');

$docPath = $root . '/docs/access-matrix.md';
$start = '<!-- access-matrix:start -->';
$end = '<!-- access-matrix:end -->';
$write = in_array('--write', $argv, true);

if (!is_file($docPath)) {
    $intro = "# Access matrix\n\n"
        . "Generated from the live `roles`, `permissions` and `role_permissions` tables by\n"
        . "`tests/access-matrix.php`. Do not edit the generated block by hand: run\n"
        . "`php tests/access-matrix.php --write`.\n\n"
        . "**Restrictions that are not visible in a permission list**\n\n"
        . "- A guardian portal identity additionally requires a *verified, non-revoked* relationship link\n"
        . "  (migration 090). A data-entry draft link grants nothing, and revocation takes access away\n"
        . "  the moment it is recorded.\n"
        . "- A learner sees only their own record, and a guardian only the children returned for that\n"
        . "  guardian; no portal route accepts an identity from the query string.\n"
        . "- `reflections.write` is the learner's own voice and is deliberately not held by any staff\n"
        . "  role, including the administrator.\n\n"
        . $start . "\n" . $end . "\n";
    file_put_contents($docPath, $intro);
}

$doc = (string) file_get_contents($docPath);
$startAt = strpos($doc, $start);
$endAt = strpos($doc, $end);
check($startAt !== false && $endAt !== false && $endAt > $startAt, 'The matrix document has its generated-block markers');

if ($startAt !== false && $endAt !== false && $endAt > $startAt) {
    $existing = substr($doc, $startAt + strlen($start), $endAt - $startAt - strlen($start));
    $expected = "\n" . $rendered['markdown'] . "\n";
    $matches = $existing === $expected;

    if ($write) {
        $doc = substr($doc, 0, $startAt + strlen($start)) . $expected . substr($doc, $endAt);
        file_put_contents($docPath, $doc);
        fwrite(STDOUT, "  wrot  docs/access-matrix.md regenerated from the live database\n");
        $matches = true;
    }

    check($matches, 'docs/access-matrix.md matches the live roles and permissions exactly');
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
