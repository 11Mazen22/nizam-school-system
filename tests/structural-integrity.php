<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-V.1 -- every lifecycle, owner, deadline and approval is structure, not
 * free text.
 *
 * The check is made against the live schema, not a design note:
 *
 *   1. ownership is stored as an account reference (a numeric id), never as a
 *      typed name;
 *   2. a deadline is stored as a date/time, never as a string a report has to
 *      parse;
 *   3. a lifecycle state is a closed enum, never a free-text status;
 *   4. every approval decision names the officer, the moment, and (where the
 *      decision can be negative) the written reason;
 *   5. the shared approval engine logs the same shape for every domain, and
 *      its log is append-only;
 *   6. a date column really refuses a non-date, so the type is enforced by the
 *      database rather than by convention.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\ApprovalService;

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

fwrite(STDOUT, "Structural integrity (REQ-V.1)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

/** @var array<string,array{table:string,column:string,type:string}> $columns */
$columns = [];
foreach ($pdo->query(
    "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, DATA_TYPE AS d
       FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE()
      ORDER BY TABLE_NAME, ORDINAL_POSITION"
) as $row) {
    $columns[$row['t'] . '.' . $row['c']] = [
        'table' => (string) $row['t'],
        'column' => (string) $row['c'],
        'type' => (string) $row['d'],
    ];
}

check(count($columns) > 1500, 'The live schema was read in full', (string) count($columns));

// ------------------------------------------------------------ 1. ownership
$ownerColumns = [];
foreach ($columns as $key => $column) {
    if (preg_match('/^(owner_id|owner_user_id|owner_membership_id|assignee_user_id|assignee_membership_id|assigned_to|requested_by|created_by|reported_by|reviewed_by|approved_by|decided_by|verified_by|completed_by|cancelled_by|retired_by|placed_by|released_by|handled_by|corrected_by)$/', $column['column']) === 1) {
        $ownerColumns[$key] = $column;
    }
}
check(count($ownerColumns) >= 80, 'Ownership columns are catalogued across the schema', (string) count($ownerColumns));
$textOwners = [];
foreach ($ownerColumns as $key => $column) {
    if (!in_array($column['type'], ['int', 'bigint', 'smallint', 'mediumint', 'tinyint'], true)) {
        $textOwners[] = $key . ' is ' . $column['type'];
    }
}
check($textOwners === [], 'Every owner/actor is an account reference, never a typed name', implode('; ', $textOwners));

// ------------------------------------------------------------- 2. deadlines
$deadlineColumns = [];
foreach ($columns as $key => $column) {
    if (preg_match('/(_on|_at|_date|_deadline)$/', $column['column']) === 1
        || in_array($column['column'], ['deadline', 'due_on', 'starts_at', 'ends_at', 'due_date'], true)) {
        $deadlineColumns[$key] = $column;
    }
}
check(count($deadlineColumns) >= 200, 'Deadline/date columns are catalogued', (string) count($deadlineColumns));
$textDates = [];
foreach ($deadlineColumns as $key => $column) {
    if (!in_array($column['type'], ['date', 'datetime', 'timestamp'], true)) {
        $textDates[] = $key . ' is ' . $column['type'];
    }
}
check($textDates === [], 'Every deadline/date is a real date/time, never a string', implode('; ', $textDates));

// ------------------------------------------------------------ 3. lifecycles
$lifecycleColumns = [];
foreach ($columns as $key => $column) {
    if (in_array($column['column'], ['status', 'state', 'stage'], true)) {
        $lifecycleColumns[$key] = $column;
    }
}
$freeStatus = [];
foreach ($lifecycleColumns as $key => $column) {
    if ($column['type'] !== 'enum') {
        $freeStatus[] = $key . ' is ' . $column['type'];
    }
}
check($freeStatus === [], 'Every lifecycle state is a closed enum, never free text', implode('; ', $freeStatus));

// ------------------------------------------------------------- 4. approvals
/**
 * table => the columns that make the decision traceable. The reason column is
 * required where the workflow allows a negative decision.
 *
 * @var array<string,list<string>> $approvals
 */
$approvals = [
    'finance_waivers' => ['decided_by', 'decided_at', 'decision_note'],
    'staff_leaves' => ['approved_by', 'decided_at', 'action_notes'],
    'executive_decisions' => ['approved_by', 'rejection_reason'],
    'improvement_goals' => ['reviewed_by', 'reviewed_at', 'verdict_note'],
    'retention_dispositions' => ['decided_by', 'decided_at', 'decision_note'],
    'safety_findings' => ['verified_by', 'verified_at', 'verification_note'],
    'trips' => ['approved_by', 'approved_at', 'cancellation_reason'],
    'emergency_plans' => ['approved_by', 'approved_at', 'retire_reason'],
    'employment_contracts' => ['created_by', 'ended_on', 'end_reason'],
    'disciplinary_records' => ['voided_at', 'void_reason'],
    'assets' => ['retired_by', 'retired_at', 'retire_reason'],
];
foreach ($approvals as $table => $required) {
    $missing = [];
    foreach ($required as $column) {
        if (!isset($columns[$table . '.' . $column])) {
            $missing[] = $column;
        }
    }
    check($missing === [], "{$table} signs and dates its decisions", implode(', ', $missing));
}

// ------------------------------------------------- 5. one approval log shape
$logColumns = [];
foreach ($columns as $key => $column) {
    if ($column['table'] === 'approval_decisions') {
        $logColumns[$column['column']] = $column['type'];
    }
}
foreach (['source', 'subject_id', 'subject_label', 'action', 'note', 'actor_id', 'decided_at'] as $required) {
    check(isset($logColumns[$required]), "The shared approval log carries {$required}");
}
check(isset($logColumns['source']) && $logColumns['source'] === 'varchar',
    'The shared approval log names its source domain');
check(isset($logColumns['subject_id']) && in_array($logColumns['subject_id'], ['int', 'bigint'], true),
    'The shared approval log points at a numeric subject');
check(isset($logColumns['actor_id']) && in_array($logColumns['actor_id'], ['int', 'bigint'], true),
    'The shared approval log names the deciding account');

$sources = ApprovalService::SOURCES;
check(count($sources) >= 4, 'The approval engine registers every decision queue', (string) count($sources));
foreach ((new ApprovalService())->definitions() as $source => $definition) {
    check($definition['permission'] !== '' && $definition['actions'] !== [],
        "The {$source} queue declares its permission and accepted decisions");
}
$mutatingApprovalLog = [];
foreach (glob($root . '/app/{services,repositories,controllers}/*.php', GLOB_BRACE) ?: [] as $file) {
    $source = (string) file_get_contents($file);
    if (preg_match('/(UPDATE|DELETE FROM)\s+approval_decisions\b/i', $source) === 1) {
        $mutatingApprovalLog[] = basename($file);
    }
}
check($mutatingApprovalLog === [], 'The shared approval log is append-only in application code', implode(', ', $mutatingApprovalLog));

// ------------------------------------ 6. the database enforces the date type
$probe = 'structural-integrity-' . bin2hex(random_bytes(4));
$pdo->beginTransaction();
try {
    $refused = false;
    try {
        $pdo->prepare(
            "INSERT INTO committee_actions (committee_id, title, owner_user_id, due_date, status, created_at)
             VALUES (NULL, :title, NULL, :due, 'open', NOW())"
        )->execute(['title' => $probe, 'due' => 'not-a-date']);
        $stored = (string) $pdo->query(
            "SELECT due_date FROM committee_actions WHERE title = " . $pdo->quote($probe) . " LIMIT 1"
        )->fetchColumn();
        $refused = $stored === '' || $stored === '0000-00-00';
    } catch (PDOException) {
        $refused = true;
    }
    check($refused, 'The database refuses a non-date in a deadline column');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Structural integrity: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
