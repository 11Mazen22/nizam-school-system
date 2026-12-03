<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-Q.1 -- role-specific user guidance.
 *
 * A guide that lists every permission is a matrix, not a guide. What a person
 * needs on their first day is: this is your workspace, these are the tasks you
 * do, and here is the screen that does each one.
 *
 * This generates `docs/role-guides.md` from the live role matrix and the live
 * sidebar destinations, then verifies that:
 *
 *   * every role in the database has a guide;
 *   * every task listed points at a real GET route;
 *   * a role never gets a task it does not hold the permission for;
 *   * the learner and guardian guides describe exactly their three and two
 *     rights, not a trimmed administrator's.
 *
 * Run with `--write` to regenerate the document.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;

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
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . "\n");
}

/** @return array<string,list<string>> */
function navDestinations(): array
{
    // The sidebar is the one place that already maps a permission to a screen.
    $source = (string) file_get_contents(dirname(__DIR__) . '/app/helpers/functions.php');
    preg_match_all(
        "/\\['key' => '([^']+)', 'href' => '([^']+)', 'label' => '([^']+)', 'permission' => (.+?), 'icon'/s",
        $source,
        $matches,
        PREG_SET_ORDER
    );

    $out = [];
    foreach ($matches as $match) {
        preg_match_all("/'([a-z_]+(?:\\.[a-z_]+)+)'/", (string) $match[4], $permissions);
        $out[(string) $match[2]] = [
            'key' => (string) $match[1],
            'label' => (string) $match[3],
            'permissions' => $permissions[1] ?: [],
        ];
    }

    return $out;
}

fwrite(STDOUT, "Role guidance (REQ-Q.1)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

$roleRows = $pdo->query('SELECT id, code, name_en, name_ar FROM roles ORDER BY code')->fetchAll() ?: [];
check($roleRows !== [], 'The roles were read from the database');

$grid = [];
foreach ($pdo->query(
    'SELECT r.code AS role_code, p.code AS permission_code
       FROM role_permissions rp
       JOIN roles r ON r.id = rp.role_id
       JOIN permissions p ON p.id = rp.permission_id
      ORDER BY r.code, p.code'
) as $row) {
    $grid[(string) $row['role_code']][(string) $row['permission_code']] = true;
}

$nav = navDestinations();
check($nav !== [], 'The sidebar destinations were read from the navigation definition');

// A destination belongs to a role when the role holds any of its permissions.
foreach ($nav as $href => $entry) {
    foreach ($entry['permissions'] as $permission) {
        $known = (bool) $pdo->query(
            "SELECT COUNT(*) FROM permissions WHERE code = " . $pdo->quote($permission)
        )->fetchColumn();
        check($known, "The sidebar permission {$permission} exists in the catalogue");
    }
}

/** @return list<array{href:string,label:string}> */
$tasksFor = static function (string $role) use ($nav, $grid): array {
    $tasks = [];
    foreach ($nav as $href => $entry) {
        foreach ($entry['permissions'] as $permission) {
            if (isset($grid[$role][$permission])) {
                $tasks[] = ['href' => $href, 'label' => $entry['label'], 'key' => $entry['key']];
                break;
            }
        }
    }

    return $tasks;
};

$routes = (string) file_get_contents($root . '/public/index.php');
$routesResolve = static function (string $href) use ($routes): bool {
    $path = strtok($href, '?');
    $pattern = preg_quote((string) $path, '/');
    $pattern = str_replace(['\\{id\\}', '\\{slug\\}'], ['(?P<id>\\d+)', '[^\\/]+'], $pattern);

    return (bool) preg_match("/'" . preg_quote((string) $path, '/') . "'/", $routes)
        || (bool) preg_match("/\\\$router->get\\('" . $pattern . "'/", $routes);
};

// Every role has a guide, and every task in it is a real screen it may open.
$guides = [];
foreach ($roleRows as $role) {
    $code = (string) $role['code'];
    $tasks = $tasksFor($code);
    $guides[$code] = [
        'name_en' => (string) $role['name_en'],
        'name_ar' => (string) $role['name_ar'],
        'permissions' => array_keys($grid[$code] ?? []),
        'tasks' => $tasks,
    ];

    check($guides[$code]['permissions'] !== [], "The {$code} guide would list no rights at all is false");
    $broken = [];
    foreach ($tasks as $task) {
        if (!$routesResolve($task['href'])) {
            $broken[] = $task['href'];
        }
    }
    check($broken === [], "Every {$code} task points at a real route", implode(', ', $broken));
    check(count($tasks) >= 1, "{$code} has at least one documented task");

    // A role never sees a task it lacks the permission for.
    $leaked = [];
    foreach ($tasks as $task) {
        $entry = $nav[$task['href']] ?? null;
        if ($entry === null) {
            continue;
        }
        $any = false;
        foreach ($entry['permissions'] as $permission) {
            if (isset($grid[$code][$permission])) {
                $any = true;
                break;
            }
        }
        if (!$any) {
            $leaked[] = $task['href'];
        }
    }
    check($leaked === [], "The {$code} guide lists no screen the role cannot open", implode(', ', $leaked));
}

// The two smallest roles are described honestly, not as cut-down staff.
check(count($guides['student']['permissions']) === 3, 'The learner guide lists exactly three rights');
check($guides['student']['tasks'] !== [], 'The learner has one documented screen of their own');
check(count($guides['parent']['permissions']) === 2, 'The guardian guide lists exactly two rights');
check(!in_array('users.manage', $guides['parent']['permissions'], true), 'The guardian guide never mentions account administration');

// The administrator's guide is the widest, and that is the point.
check(count($guides['admin']['permissions']) > count($guides['teacher']['permissions']),
    'The administrator guide is wider than the teacher guide');
check(count($guides['teacher']['tasks']) >= 5, 'A teacher has a practical task list, not a single link');

// ------------------------------------------------------------------- document
$start = '<!-- role-guides:start -->';
$end = '<!-- role-guides:end -->';

$lines = [];
foreach ($guides as $code => $guide) {
    $lines[] = '### ' . $guide['name_en'] . ' / ' . $guide['name_ar'] . ' (`' . $code . '`)';
    $lines[] = '';
    $lines[] = '**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.';
    $lines[] = '';
    if ($guide['tasks'] === []) {
        $lines[] = '_No module screen is assigned to this role; it works through the dashboard and its own portal._';
        $lines[] = '';
    } else {
        $lines[] = '**What you do here.**';
        $lines[] = '';
        foreach ($guide['tasks'] as $task) {
            $lines[] = '- [' . $task['label'] . '](' . $task['href'] . ') — `' . $task['href'] . '`';
        }
        $lines[] = '';
    }
    $lines[] = '**Rights your role holds (' . count($guide['permissions']) . ').**';
    $lines[] = '';
    $lines[] = '`' . implode('`, `', $guide['permissions']) . '`';
    $lines[] = '';
}
$markdown = implode("\n", $lines);

$docPath = $root . '/docs/role-guides.md';
if (!is_file($docPath)) {
    $intro = "# Role guides\n\n"
        . "Generated from the live `roles`, `permissions` and `role_permissions` tables and the\n"
        . "sidebar definition in `app/helpers/functions.php` by `tests/role-guides.php`.\n"
        . "Do not edit the generated block by hand: run `php tests/role-guides.php --write`.\n\n"
        . "Each guide names the screens the role may actually open. Nothing is promised here that the\n"
        . "request guard would refuse.\n\n"
        . $start . "\n" . $end . "\n";
    file_put_contents($docPath, $intro);
}

$doc = (string) file_get_contents($docPath);
$startAt = strpos($doc, $start);
$endAt = strpos($doc, $end);
check($startAt !== false && $endAt !== false && $endAt > $startAt, 'The guide document has its generated-block markers');

if ($startAt !== false && $endAt !== false && $endAt > $startAt) {
    $existing = substr($doc, $startAt + strlen($start), $endAt - $startAt - strlen($start));
    $expected = "\n" . $markdown . "\n";
    $matches = $existing === $expected;

    if (in_array('--write', $argv, true)) {
        $doc = substr($doc, 0, $startAt + strlen($start)) . $expected . substr($doc, $endAt);
        file_put_contents($docPath, $doc);
        fwrite(STDOUT, "  wrot  docs/role-guides.md regenerated from the live database\n");
        $matches = true;
    }

    check($matches, 'docs/role-guides.md matches the live roles exactly');
}

check(str_contains((string) @file_get_contents($root . '/docs/admin_guide.md'), 'Administrator Guide'),
    'The long-form administrator guide is still present beside the generated role guides');

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Role guidance: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
