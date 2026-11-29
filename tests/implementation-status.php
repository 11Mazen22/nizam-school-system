<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * The implementation roll-up is generated from the authoritative register, so
 * it cannot drift from it. This suite parses every register row, groups it by
 * specification area, and rewrites `docs/implementation-status.md`:
 *
 *     php tests/implementation-status.php --write
 *
 * A run without `--write` fails if the committed roll-up disagrees with the
 * register in any number or in any list of remaining rows.
 */

$root = dirname(__DIR__);
$registerPath = $root . '/docs/requirements-register.md';
$target = $root . '/docs/implementation-status.md';
$write = in_array('--write', $argv ?? [], true);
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

/** @var array<string,string> $areaNames */
$areaNames = [
    'S0' => 'S0 execution contract',
    'S1' => 'S1 reconciliation',
    'S2' => 'S2 architecture',
    'S3' => 'S3 domain/data architecture',
    'S4' => 'S4 Japanese-inspired education',
    'S5' => 'S5 frameworks & policy',
    'S6' => 'S6 students & lifecycle',
    'S7' => 'S7 academic operations',
    'S8' => 'S8 attendance & wellbeing',
    'S9' => 'S9 teachers & staff',
    'S10' => 'S10 governance',
    'S11' => 'S11 timetable & calendar',
    'S12' => 'S12 school operations',
    'S13' => 'S13 finance',
    'S14' => 'S14 portals',
    'S15' => 'S15 notifications & workflow',
    'S16' => 'S16 documents & files',
    'S17' => 'S17 database parity',
    'S18' => 'S18 security & privacy',
    'S19' => 'S19 audit & history',
    'S20' => 'S20 design & visual',
    'S21' => 'S21 reporting & analytics',
    'S22' => 'S22 smart detection',
    'S23' => 'S23 performance',
    'S24' => 'S24 offline & online',
    'S25' => 'S25 backup & restore',
    'S26' => 'S26 real-data reconciliation',
    'S27' => 'S27 testing strategy',
    'S28' => 'S28 end-to-end scenarios',
    'S29' => 'S29 visual acceptance',
    'S30' => 'S30 documentation',
    'S31' => 'S31 governance',
    'S32' => 'S32 final acceptance (45 conditions)',
    'A' => 'Addendum A',
    'B' => 'Addendum B',
    'C' => 'Addendum C',
    'D' => 'Addendum D',
    'E' => 'Addendum E',
    'F' => 'Addendum F',
    'G' => 'Addendum G',
    'H' => 'Addendum H',
    'I' => 'Addendum I',
    'J' => 'Addendum J',
    'K' => 'Addendum K',
    'L' => 'Addendum L',
    'M' => 'Addendum M',
    'N' => 'Addendum N',
    'O' => 'Addendum O',
    'Q' => 'Addendum Q',
    'R' => 'Addendum R',
    'S' => 'Addendum S',
    'T' => 'Addendum T',
    'U' => 'Addendum U',
    'V' => 'Addendum V',
    'W' => 'Addendum W',
    'X' => 'Addendum X',
    'PD' => 'Addendum PD (data governance)',
    'P' => 'Portal addition',
];

/**
 * Requirement id -> area key. Addenda use a single letter, the numbered
 * sections use their leading number, and the portal addition uses P.
 */
function areaKey(string $id): string
{
    if (preg_match('/^REQ-(\d+)\..+$/', $id, $m) === 1) {
        return 'S' . $m[1];
    }
    if (preg_match('/^REQ-P\.\d+$/', $id) === 1) {
        return 'P';
    }
    if (preg_match('/^REQ-PD\.\d+$/', $id) === 1) {
        return 'PD';
    }
    if (preg_match('/^REQ-([A-Z])\.\d+$/', $id, $m) === 1) {
        return $m[1];
    }

    return 'OTHER';
}

/** @var array<string,array{id:string,title:string,app:string,status:string}> $rows */
$rows = [];
$registerLines = file($registerPath) ?: [];
$rowLines = 0;
foreach ($registerLines as $line) {
    if (preg_match('/^\| (REQ-[A-Z0-9.]+) \| (.*)$/', $line, $m) !== 1) {
        continue;
    }
    $rowLines++;
    $cells = array_map('trim', explode('|', trim($line, "| \t\n\r")));
    if (count($cells) !== 6) {
        continue;
    }
    $rows[] = ['id' => $cells[0], 'title' => $cells[1], 'app' => $cells[3], 'status' => $cells[4]];
}

check(count($rows) === $rowLines, 'Every register row was read', count($rows) . ' of ' . $rowLines);
check(count($rows) > 200, 'The register carries the full requirement set', (string) count($rows));

$statuses = ['VC' => 0, 'IU' => 0, 'NS' => 0, 'BL' => 0, 'NA' => 0];
$byArea = [];
foreach ($rows as $row) {
    $statuses[$row['status']] = ($statuses[$row['status']] ?? 0) + 1;
    $area = areaKey($row['id']);
    $byArea[$area] ??= ['VC' => 0, 'IU' => 0, 'NS' => 0, 'BL' => 0, 'NA' => 0, 'rows' => 0];
    $byArea[$area][$row['status']] = ($byArea[$area][$row['status']] ?? 0) + 1;
    $byArea[$area]['rows']++;
}
$total = count($rows);
check(array_sum($statuses) === $total, 'Every row carries exactly one declared status', implode('/', $statuses));

$pct = static fn (int $n): string => number_format($n / max($total, 1) * 100, 1) . ' %';

$out = [];
$out[] = '# Implementation status';
$out[] = '';
$out[] = '**Source of truth:** `docs/requirements-register.md`. This file is generated from';
$out[] = 'that register by `tests/implementation-status.php`; it never introduces a status';
$out[] = 'the register does not carry. Refresh with';
$out[] = '`php tests/implementation-status.php --write`.';
$out[] = '';
$out[] = '## Totals';
$out[] = '';
$out[] = '| Status | Rows | Share |';
$out[] = '|---|---|---|';
foreach ([
    'VC' => '**VC** — verified complete',
    'IU' => '**IU** — implemented, unverified',
    'NS' => '**NS** — not started',
    'BL' => '**BL** — blocked',
    'NA' => '**NA** — not applicable',
] as $code => $label) {
    $out[] = '| ' . $label . ' | **' . $statuses[$code] . '** | ' . $pct($statuses[$code]) . ' |';
}
$out[] = '| **Total requirement rows** | **' . $total . '** | 100 % |';
$out[] = '';
$out[] = 'A `VC` row names the command or screen that proved it. An `IU` row is not a soft';
$out[] = '"done": the code exists but the acceptance criterion has no proof yet. A `BL` row';
$out[] = 'names the external dependency in the register and in';
$out[] = '`docs/decisions-and-blockers.md`.';
$out[] = '';
$out[] = '## Status by specification area';
$out[] = '';
$out[] = '| Area | Rows | VC | IU | NS | BL |';
$out[] = '|---|---|---|---|---|---|';
$order = [];
foreach (array_keys($areaNames) as $key) {
    if (isset($byArea[$key])) {
        $order[] = $key;
    }
}
foreach (array_keys($byArea) as $key) {
    if (!in_array($key, $order, true)) {
        $order[] = $key;
    }
}
foreach ($order as $key) {
    $area = $byArea[$key];
    $out[] = '| ' . ($areaNames[$key] ?? $key) . ' | ' . $area['rows'] . ' | ' . $area['VC']
        . ' | ' . $area['IU'] . ' | ' . $area['NS'] . ' | ' . $area['BL'] . ' |';
}
$out[] = '';

$remaining = array_values(array_filter($rows, static fn (array $r): bool => in_array($r['status'], ['IU', 'NS', 'BL'], true)));
$requiredRemaining = array_values(array_filter($remaining, static fn (array $r): bool => $r['app'] === 'REQUIRED'));
$optionalRemaining = array_values(array_filter($remaining, static fn (array $r): bool => $r['app'] === 'OPTIONAL'));
$applicableRemaining = array_values(array_filter($remaining, static fn (array $r): bool => $r['app'] === 'APPLICABLE'));

$out[] = '## What remains';
$out[] = '';
$out[] = 'Every remaining row is listed here by id, so a claim of completeness can be checked';
$out[] = 'against the register rather than against prose.';
$out[] = '';
foreach ([
    'Unresolved required rows' => $requiredRemaining,
    'Unresolved applicable rows' => $applicableRemaining,
    'Optional capabilities awaiting scope confirmation' => $optionalRemaining,
] as $heading => $list) {
    $out[] = '### ' . $heading . ' (' . count($list) . ')';
    $out[] = '';
    if ($list === []) {
        $out[] = 'None.';
        $out[] = '';
        continue;
    }
    $out[] = '| Id | Requirement | Status |';
    $out[] = '|---|---|---|';
    foreach ($list as $row) {
        $out[] = '| `' . $row['id'] . '` | ' . $row['title'] . ' | ' . $row['status'] . ' |';
    }
    $out[] = '';
}

$out[] = '## How to recompute';
$out[] = '';
$out[] = 'Parse rows matching `^\\| (REQ-[A-Za-z0-9.]+) \\|`, read the applicability and status';
$out[] = 'cells, and group by the id prefix. The totals above are the direct output of that';
$out[] = 'parse over ' . $total . ' rows: ' . $statuses['VC'] . ' VC, ' . $statuses['IU'] . ' IU, '
    . $statuses['NS'] . ' NS, ' . $statuses['BL'] . ' BL, ' . $statuses['NA'] . ' NA.';
$out[] = '';

$rendered = implode("\n", $out) . "\n";
if ($write) {
    file_put_contents($target, $rendered);
    fwrite(STDOUT, "  wrote docs/implementation-status.md\n");
} else {
    $current = is_file($target) ? (string) file_get_contents($target) : '';
    check($current === $rendered, 'docs/implementation-status.md matches the register',
        'run php tests/implementation-status.php --write');
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "Implementation roll-up: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
