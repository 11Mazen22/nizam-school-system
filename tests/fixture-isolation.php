<?php

declare(strict_types=1);

/**
 * REQ-32.28 -- synthetic fixtures must never enter the real school database.
 *
 * The suites create learners, invoices, roles and plans to exercise real
 * behaviour. That is safe only if each one either rolls back, uses temporary
 * tables, or builds a throwaway database. This suite proves the guarantee in
 * three layers:
 *
 *   1. a static audit: every suite that writes must declare one of those
 *      isolation mechanisms;
 *   2. a live-data scan: the configured school database contains no fixture
 *      signature (QA- codes, "Forbidden ..." rows, probe roles);
 *   3. a behavioural check: two representative writing suites are executed and
 *      every core table count must be byte-for-byte unchanged afterwards.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

$passed = 0;
$failed = 0;
$failures = [];

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");
        return;
    }
    $failed++;
    $failures[] = $label . ($detail === '' ? '' : " [{$detail}]");
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " [{$detail}]") . "\n");
}

$db = App\Database::connection();

fwrite(STDOUT, "Fixture isolation\n" . str_repeat('=', 60) . "\n");

// ------------------------------------------------------- 1. static audit
$writePattern = '/\b(INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE\s+[a-z_]+\s+SET|DELETE\s+FROM)\b/i';
$audited = 0;
$unisolated = [];
foreach (glob($root . '/tests/*.php') ?: [] as $file) {
    $name = basename($file);
    if ($name === basename(__FILE__)) {
        continue;
    }
    $source = (string) file_get_contents($file);
    if (preg_match($writePattern, $source) !== 1) {
        continue;
    }
    $audited++;
    $isolated = str_contains($source, 'beginTransaction')
        || preg_match('/CREATE\s+TEMPORARY\s+TABLE/i', $source) === 1
        || preg_match('/CREATE\s+DATABASE/i', $source) === 1
        || (str_contains($source, 'finally') && preg_match('/DELETE\s+FROM/i', $source) === 1);
    if (!$isolated) {
        $unisolated[] = $name;
    }
}
check($audited > 50, 'The audit covers every writing suite (' . $audited . ')');
check($unisolated === [], 'Every writing suite declares an isolation mechanism', implode(', ', $unisolated));

// ------------------------------------------------------ 2. live-data scan
$signatures = [
    ['students', "student_code LIKE 'QA%' OR student_code LIKE 'TST%' OR full_name LIKE 'QA %' OR full_name LIKE '%Forbidden%' OR full_name LIKE 'Test Student%'"],
    ['teachers', "teacher_code LIKE 'QA%' OR full_name LIKE 'QA %' OR full_name LIKE '%Forbidden%'"],
    ['classes', "name LIKE 'QA %' OR name LIKE '%Forbidden%'"],
    ['student_invoices', "invoice_number LIKE 'QA%'"],
    ['invoice_payments', "receipt_number LIKE 'QA%'"],
    ['roles', "code LIKE 'qa\\_%'"],
    ['users', "username LIKE 'qa-%' OR username LIKE 'qa\\_%'"],
    // Newer writing suites: the fixtures they use are named, not anonymous, so
    // a leaked row is visible here instead of being discovered later.
    ['assessments', "title LIKE 'QA %' OR title LIKE '%Forbidden%' OR notes LIKE 'QA %'"],
    ['health_records', "title LIKE 'QA %' OR title LIKE '%Forbidden%' OR details LIKE 'QA %'"],
    ['attendance_policy_rules', "code LIKE 'QA\\_%' OR name_en LIKE 'QA %'"],
    ['baccalaureate_exception_cases', "report_reference LIKE 'QA%' OR notes LIKE 'QA %'"],
];
$dirty = [];
foreach ($signatures as [$table, $where]) {
    try {
        $count = (int) $db->query("SELECT COUNT(*) FROM {$table} WHERE {$where}")->fetchColumn();
    } catch (Throwable $e) {
        $dirty[] = "{$table}: " . $e->getMessage();
        continue;
    }
    if ($count !== 0) {
        $dirty[] = "{$table}={$count}";
    }
}
check($dirty === [], 'The live school database carries no fixture rows', implode('; ', $dirty));

// ------------------------------------------- 3. behavioural isolation proof
$coreTables = [
    'students', 'teachers', 'classes', 'student_enrollments',
    'student_invoices', 'invoice_payments', 'intervention_plans',
    'notifications', 'roles', 'users',
];
$snapshot = static function (PDO $db, array $tables): array {
    $counts = [];
    foreach ($tables as $table) {
        $counts[$table] = (int) $db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    }

    return $counts;
};
$run = static function (string $suite) use ($root): array {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tests/' . $suite);
    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($command, $descriptors, $pipes, $root);
    if (!is_resource($process)) {
        return [255, 'could not start php'];
    }
    $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $output];
};

$before = $snapshot($db, $coreTables);
foreach (['interventions.php', 'notification-contract.php'] as $suite) {
    [$code, $output] = $run($suite);
    check($code === 0, "The representative fixture suite passes: {$suite}", substr(trim($output), -160));
}
$db = App\Database::connection();
$after = $snapshot($db, $coreTables);
$drifted = [];
foreach ($before as $table => $count) {
    if (($after[$table] ?? -1) !== $count) {
        $drifted[] = "{$table}: {$count} -> " . ($after[$table] ?? '?');
    }
}
check($drifted === [], 'Running the suites leaves every core table count unchanged', implode('; ', $drifted));

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
if ($failed > 0) {
    fwrite(STDOUT, "Failures:\n");
    foreach ($failures as $failure) {
        fwrite(STDOUT, "  - {$failure}\n");
    }
}
exit($failed === 0 ? 0 : 1);
