<?php

declare(strict_types=1);

/**
 * REQ-2.2 / REQ-30.1 / REQ-30.2 -- documentation that matches the code.
 *
 * Counts in prose go stale silently. This suite measures the real tree and
 * database and compares the result with the generated inventory block in
 * docs/developer_guide.md and docs/system-audit.md. Refresh with:
 *
 *     php tests/docs-consistency.php --write
 *
 * It also proves the canonical guide actually describes the layers the
 * architecture test enforces, and that README/HANDOFF point at that guide
 * instead of carrying a second, drifting set of numbers.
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

function countPhp(string $dir): int
{
    $count = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $count++;
        }
    }

    return $count;
}

/** @return array<string,string> label => value */
function measuredInventory(string $root, PDO $db): array
{
    $index = (string) file_get_contents($root . '/public/index.php');
    preg_match_all('/\$router->(get|post)\(/', $index, $matches);
    $gets = count(array_filter($matches[1], static fn (string $verb): bool => $verb === 'get'));
    $posts = count(array_filter($matches[1], static fn (string $verb): bool => $verb === 'post'));

    $_SESSION['permissions'] = [];
    $nav = navItems();

    $mysql = glob($root . '/database/migrations/*.sql') ?: [];
    $pg = glob($root . '/database/migrations-pg/*.sql') ?: [];
    $mysqlNumbers = array_map(static fn (string $p): int => (int) substr(basename($p), 0, 3), $mysql);
    $pgNumbers = array_map(static fn (string $p): int => (int) substr(basename($p), 0, 3), $pg);
    sort($mysqlNumbers);
    sort($pgNumbers);
    $gaps = array_values(array_diff(range(1, max($mysqlNumbers)), $mysqlNumbers));

    $tables = (int) $db->query(
        "SELECT COUNT(*) FROM information_schema.tables
          WHERE table_schema = " . ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'current_schema()' : 'DATABASE()') . "
            AND table_type = 'BASE TABLE'"
    )->fetchColumn();
    $permissions = (int) $db->query('SELECT COUNT(*) FROM permissions')->fetchColumn();
    $modules = (int) $db->query('SELECT COUNT(DISTINCT module) FROM permissions')->fetchColumn();
    $roles = (int) $db->query('SELECT COUNT(*) FROM roles')->fetchColumn();

    $en = count(require $root . '/lang/en.php');
    $ar = count(require $root . '/lang/ar.php');

    return [
        'Controllers' => (string) count(glob($root . '/app/controllers/*.php') ?: []),
        'Repositories' => (string) count(glob($root . '/app/repositories/*.php') ?: []),
        'Services' => (string) count(glob($root . '/app/services/*.php') ?: []),
        'View templates' => (string) countPhp($root . '/views'),
        'Test suites' => (string) count(glob($root . '/tests/*.php') ?: []),
        'GET routes' => (string) $gets,
        'POST routes' => (string) $posts,
        'Registered routes' => (string) ($gets + $posts),
        'Sidebar destinations' => (string) count($nav),
        'Roles' => (string) $roles,
        'Permissions' => (string) $permissions,
        'Permission modules' => (string) $modules,
        'MySQL migration files' => count($mysql) . ' (highest ' . max($mysqlNumbers)
            . '; intentional gaps ' . implode(', ', array_map(static fn (int $n): string => str_pad((string) $n, 3, '0', STR_PAD_LEFT), $gaps)) . ')',
        'PostgreSQL migration files' => count($pg) . ' (001-' . str_pad((string) max($pgNumbers), 3, '0', STR_PAD_LEFT) . ')',
        'Base tables' => (string) $tables,
        'Language keys (per locale)' => $en === $ar ? (string) $en : $en . ' / ' . $ar . ' (MISMATCH)',
    ];
}

/** @param array<string,string> $inventory */
function renderInventory(array $inventory): string
{
    $out = ['| Measure | Value |', '| --- | --- |'];
    foreach ($inventory as $label => $value) {
        $out[] = '| ' . $label . ' | ' . $value . ' |';
    }

    return implode("\n", $out);
}

$db = Database::connection();
$inventory = measuredInventory($root, $db);
$expected = renderInventory($inventory);
$write = in_array('--write', $argv, true);
$start = '<!-- inventory:start -->';
$end = '<!-- inventory:end -->';

$docs = [
    $root . '/docs/developer_guide.md',
    $root . '/docs/system-audit.md',
];

fwrite(STDOUT, "Measured inventory\n");
check(count($inventory) === 16, 'Sixteen measures are collected');
check(str_contains($inventory['Language keys (per locale)'], 'MISMATCH') === false,
    'Arabic and English define the same number of keys');

foreach ($docs as $path) {
    $name = 'docs/' . basename($path);
    if (!is_file($path)) {
        check(false, $name . ' exists');
        continue;
    }
    $doc = (string) file_get_contents($path);
    $startAt = strpos($doc, $start);
    $endAt = strpos($doc, $end);
    check($startAt !== false && $endAt !== false && $endAt > $startAt, $name . ' has inventory markers');

    if ($startAt !== false && $endAt !== false && $endAt > $startAt) {
        if ($write) {
            $replacement = "\n" . $expected . "\n";
            $doc = substr($doc, 0, $startAt + strlen($start)) . $replacement . substr($doc, $endAt);
            file_put_contents($path, $doc);
            fwrite(STDOUT, "  wrot  {$name} inventory regenerated\n");
        } else {
            $existing = substr($doc, $startAt + strlen($start), $endAt - $startAt - strlen($start));
            check(trim($existing) === $expected, $name . ' inventory matches the live tree and database');
        }
    }
}

// The canonical guide must describe the layers the architecture test enforces.
$guide = (string) file_get_contents($root . '/docs/developer_guide.md');
foreach (['app/Controllers/' => 'controllers', 'app/Services/' => 'services', 'app/Repositories/' => 'repositories'] as $path => $word) {
    check(str_contains($guide, $path), 'The guide names the ' . $word . ' layer at ' . $path);
}
check(str_contains($guide, 'tests/architecture-contract.php'), 'The guide points at the executable architecture contract');
check(str_contains($guide, 'tests/access-matrix.php'), 'The guide points at the executable access matrix');

// README and HANDOFF must point at the one canonical inventory, not copy it.
foreach (['README.md', 'HANDOFF.md'] as $name) {
    $text = (string) file_get_contents($root . '/' . $name);
    check(str_contains($text, 'docs/developer_guide.md'), $name . ' points at docs/developer_guide.md');
}

// The register roll-up quoted in HANDOFF must equal the register itself.
function registerCounts(string $path): array
{
    $counts = [];
    foreach (file($path) ?: [] as $line) {
        if (preg_match('/^\| (REQ-[A-Z0-9.]+) \|/', $line) !== 1) {
            continue;
        }
        $cells = array_map('trim', explode('|', trim(trim($line), '|')));
        foreach ($cells as $cell) {
            if (in_array($cell, ['VC', 'IU', 'BL', 'NS', 'NA'], true)) {
                $counts[$cell] = ($counts[$cell] ?? 0) + 1;
                $counts['total'] = ($counts['total'] ?? 0) + 1;
                break;
            }
        }
    }

    return $counts;
}

/**
 * The register is a table, so its shape is checked as one: every row must carry
 * the same six cells (including an applicability value, REQ-0.4), a status from
 * the declared vocabulary, a unique id, and evidence for every claim (REQ-0.3).
 *
 * @return array{rows:int,malformed:list<string>,badApp:list<string>,badStatus:list<string>,dupes:list<string>,noEvidence:list<string>}
 */
function registerShape(string $path): array
{
    $report = ['rows' => 0, 'malformed' => [], 'badApp' => [], 'badStatus' => [], 'dupes' => [], 'noEvidence' => []];
    $seen = [];
    foreach (file($path) ?: [] as $line) {
        if (preg_match('/^\| (REQ-[A-Z0-9.]+) \|/', $line, $m) !== 1) {
            continue;
        }
        $report['rows']++;
        $id = $m[1];
        $seen[$id] = ($seen[$id] ?? 0) + 1;
        $cells = array_map('trim', explode('|', trim($line, "| \t\n\r")));
        if (count($cells) !== 6) {
            $report['malformed'][] = $id . ' has ' . count($cells) . ' cells';
            continue;
        }
        if (!in_array($cells[3], ['REQUIRED', 'APPLICABLE', 'OPTIONAL', 'NA'], true)) {
            $report['badApp'][] = $id . ' => ' . $cells[3];
        }
        if (!in_array($cells[4], ['VC', 'IU', 'BL', 'NS', 'NA'], true)) {
            $report['badStatus'][] = $id . ' => ' . $cells[4];
        }
        if ($cells[4] === 'VC' && $cells[5] === '') {
            $report['noEvidence'][] = $id;
        }
    }
    $report['dupes'] = array_keys(array_filter($seen, static fn (int $n): bool => $n > 1));

    return $report;
}

$shape = registerShape($root . '/docs/requirements-register.md');
check($shape['rows'] > 200, 'The register was read as a table', (string) $shape['rows']);
check($shape['malformed'] === [], 'Every register row carries the same six cells', implode('; ', $shape['malformed']));
check($shape['badApp'] === [], 'Every row classifies its applicability (REQ-0.4)', implode('; ', $shape['badApp']));
check($shape['badStatus'] === [], 'Every row uses a declared status code', implode('; ', $shape['badStatus']));
check($shape['dupes'] === [], 'No requirement id appears twice', implode(', ', $shape['dupes']));
check($shape['noEvidence'] === [], 'Every verified row names its evidence (REQ-0.3)', implode(', ', $shape['noEvidence']));

$register = registerCounts($root . '/docs/requirements-register.md');
$handoff = (string) file_get_contents($root . '/HANDOFF.md');
$pattern = '/register \*\*(\d+) VC \/ (\d+) IU \/ (\d+) BL \/ (\d+) NS over (\d+) rows\*\*/';
$matched = preg_match($pattern, $handoff, $quoted);
check($matched === 1, 'HANDOFF quotes a register roll-up');
if ($matched === 1) {
    $actual = [
        (int) $quoted[1], (int) $quoted[2], (int) $quoted[3], (int) $quoted[4], (int) $quoted[5],
    ];
    $expectedCounts = [
        $register['VC'] ?? 0, $register['IU'] ?? 0, $register['BL'] ?? 0, $register['NS'] ?? 0, $register['total'] ?? 0,
    ];
    check($actual === $expectedCounts, 'HANDOFF register roll-up matches docs/requirements-register.md',
        'HANDOFF ' . implode('/', $actual) . ' vs register ' . implode('/', $expectedCounts));
}

// HANDOFF's environment figures must match the measured inventory.
$envMatched = preg_match('/canonical, measured\s*\n?\s*inventory \((\d+) permissions, (\d+) base tables/', $handoff, $env);
$envMatched = $envMatched ?: preg_match('/(\d+) permissions, (\d+) base tables/', $handoff, $env);
check($envMatched === 1, 'HANDOFF quotes the measured permission and table counts');
if ($envMatched === 1) {
    check((int) $env[1] === (int) $inventory['Permissions'], 'HANDOFF permission count matches the database');
    check((int) $env[2] === (int) $inventory['Base tables'], 'HANDOFF base-table count matches the database');
}

// Known-stale figures must not reappear after the docs were reconciled.
foreach (['README.md', 'HANDOFF.md'] as $name) {
    $text = (string) file_get_contents($root . '/' . $name);
    check(
        !preg_match('/\b391 handlers|1 524 (?:HTTP|passed)/', $text),
        $name . ' carries no obsolete route/HTTP figures'
    );
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
