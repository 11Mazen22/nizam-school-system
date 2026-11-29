<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-3.4 -- lifecycle rules per entity.
 *
 * "Explicit state machines, append-only history where required" is a claim about
 * the shape of the school's records, so this contract reads the live schema and
 * the application source rather than any document:
 *
 *   1. every lifecycle column is a closed set of named states in the database
 *      (an enum/CHECK), never free text;
 *   2. every state in that set is named in the service or repository that owns
 *      the entity -- no state exists that the code has never heard of;
 *   3. every lifecycle keeps a trail: either a dedicated append-only event table
 *      or the decision columns that record who decided, when, and why;
 *   4. lifecycle rows are not deleted from application code;
 *   5. every event/history table is append-only -- nothing in `app/` updates or
 *      deletes one;
 *   6. the database itself refuses an unknown state (proved by trying).
 *
 * The transition refusals themselves are proved per entity by the lifecycle
 * suites named in `docs/requirements-register.md` (incidents, contracts, leave,
 * timetable publication, reservations, retention ...); this contract proves the
 * structure those suites rely on.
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
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . ")\n");
}

/** @return list<string> every .php file under app/ */
function appFiles(string $root): array
{
    $files = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root . '/app', FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }

    return $files;
}

fwrite(STDOUT, "Lifecycle contract (REQ-3.4)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

/**
 * entity table => [
 *   'states'  => the closed set, exactly as declared in the schema,
 *   'owners'  => the service/repository files that own its transitions,
 *   'events'  => the append-only event table, when there is one,
 *   'trail'   => the decision columns that date and sign the moves, otherwise,
 * ]
 */
$lifecycles = [
    'disciplinary_records' => [
        'states' => ['reported', 'assessed', 'responded', 'resolved', 'reviewed', 'voided'],
        'owners' => ['WelfareService', 'WelfareRepository'],
        'events' => 'disciplinary_incident_events',
    ],
    'employment_contracts' => [
        'states' => ['draft', 'active', 'ended', 'terminated'],
        'owners' => ['EmploymentContractService', 'EmploymentContractRepository'],
        'events' => 'employment_contract_events',
    ],
    'executive_decisions' => [
        'states' => ['draft', 'review', 'approved', 'issued', 'in_progress', 'implemented', 'verified', 'closed', 'rejected', 'cancelled'],
        'owners' => ['ExecutiveDecisionService', 'ExecutiveDecisionRepository'],
        'events' => 'executive_decision_actions',
    ],
    'front_office_requests' => [
        'states' => ['new', 'assigned', 'in_progress', 'resolved', 'closed'],
        'owners' => ['FrontOfficeService', 'FrontOfficeRepository'],
        'events' => 'front_office_request_events',
    ],
    'asset_maintenance_requests' => [
        'states' => ['reported', 'assigned', 'in_progress', 'resolved', 'verified', 'cancelled'],
        'owners' => ['AssetService', 'AssetRepository'],
        'events' => 'asset_maintenance_events',
    ],
    'admissions_applications' => [
        'states' => ['inquiry', 'application', 'review', 'assessment', 'decision', 'offer', 'enrolled', 'rejected', 'waitlisted'],
        'owners' => ['AdmissionsService', 'AdmissionsRepository'],
        'events' => 'admissions_history',
    ],
    'staff_leaves' => [
        'states' => ['pending', 'approved', 'rejected'],
        'owners' => ['LeaveService', 'HrRepository'],
        'trail' => ['decided_at', 'approved_by', 'action_notes'],
    ],
    'finance_waivers' => [
        'states' => ['pending', 'approved', 'rejected'],
        'owners' => ['FinanceGovernanceService', 'FinanceGovernanceRepository'],
        'trail' => ['decided_at', 'decided_by', 'decision_note'],
    ],
    'privacy_requests' => [
        'states' => ['received', 'verified', 'fulfilled', 'refused'],
        'owners' => ['PrivacyService', 'PrivacyRepository'],
        'trail' => ['received_on', 'verified_on', 'decided_on', 'decided_by', 'decision_note'],
    ],
    'privacy_incidents' => [
        'states' => ['open', 'contained', 'closed'],
        'owners' => ['PrivacyService', 'PrivacyRepository'],
        'trail' => ['discovered_at', 'contained_at', 'notified_center_at', 'notified_subjects_at', 'closed_at'],
    ],
    'institutional_sources' => [
        'states' => ['active', 'retired'],
        'owners' => ['SourceRegistryService', 'SourceRegistryRepository'],
        'trail' => ['last_reviewed_on', 'next_review_on', 'retired_on', 'retired_reason', 'created_by'],
    ],
    'improvement_plans' => [
        'states' => ['draft', 'active', 'completed', 'cancelled'],
        'owners' => ['ImprovementService', 'ImprovementRepository'],
        'trail' => ['completed_at', 'cancelled_at', 'cancel_reason'],
    ],
    'improvement_goals' => [
        'states' => ['open', 'achieved', 'not_achieved'],
        'owners' => ['ImprovementService', 'ImprovementRepository'],
        'trail' => ['reviewed_at', 'reviewed_by', 'verdict_note'],
    ],
    'improvement_actions' => [
        'states' => ['planned', 'in_progress', 'done', 'cancelled'],
        'owners' => ['ImprovementService', 'ImprovementRepository'],
        'trail' => ['started_at', 'completed_at', 'cancelled_at', 'cancel_reason'],
    ],
    'library_reservations' => [
        'states' => ['waiting', 'ready', 'fulfilled', 'cancelled'],
        'owners' => ['LibraryService', 'LibraryRepository'],
        'trail' => ['ready_at', 'fulfilled_at', 'cancelled_at'],
    ],
    'retention_dispositions' => [
        'states' => ['pending', 'completed', 'rejected'],
        'owners' => ['RetentionService', 'RetentionRepository'],
        'trail' => ['decided_at', 'decided_by', 'decision_note', 'executed_at'],
    ],
    'safety_findings' => [
        'states' => ['open', 'corrected', 'verified'],
        'owners' => ['SafetyService', 'SafetyRepository'],
        'trail' => ['corrected_at', 'verified_at', 'verification_note'],
    ],
    'emergency_plans' => [
        'states' => ['draft', 'approved', 'retired'],
        'owners' => ['EmergencyService', 'EmergencyRepository'],
        'trail' => ['approved_at', 'retired_at', 'retire_reason'],
    ],
    'trips' => [
        'states' => ['planned', 'approved', 'completed', 'cancelled'],
        'owners' => ['TripService', 'TripRepository'],
        'trail' => ['approved_at', 'cancelled_at', 'cancellation_reason'],
    ],
    'curriculum_plans' => [
        'states' => ['draft', 'approved', 'archived'],
        'owners' => ['CurriculumService', 'CurriculumRepository'],
        'trail' => ['approved_at', 'approved_by'],
    ],
    'access_reviews' => [
        'states' => ['draft', 'completed'],
        'owners' => ['AccessReviewService', 'AccessReviewRepository'],
        'trail' => ['completed_at', 'completed_by', 'notes'],
    ],
    'data_domains' => [
        'states' => ['active', 'retired'],
        'owners' => ['DataGovernanceService', 'DataGovernanceRepository'],
        'trail' => ['retired_at', 'retired_by', 'retire_reason'],
    ],
    'legal_holds' => [
        'states' => ['active', 'released'],
        'owners' => ['RetentionService', 'RetentionRepository'],
        'trail' => ['placed_at', 'placed_by', 'released_at', 'release_reason'],
    ],
    'executive_requests' => [
        'states' => ['submitted', 'review', 'approved', 'rejected', 'in_progress', 'completed', 'closed', 'cancelled'],
        'owners' => ['ExecutiveRequestService', 'ExecutiveRequestRepository'],
        'trail' => ['decided_at', 'decided_by', 'decision_note'],
    ],
    'feedback_entries' => [
        'states' => ['new', 'reviewed', 'closed'],
        'owners' => ['HelpService', 'HelpRepository'],
        'trail' => ['handled_at', 'handled_by', 'response_note'],
    ],
    'assets' => [
        'states' => ['in_service', 'in_repair', 'retired', 'disposed'],
        'owners' => ['AssetService', 'AssetRepository'],
        'trail' => ['retired_at', 'retired_by', 'retire_reason'],
    ],
    'safety_inspections' => [
        'states' => ['open', 'closed'],
        'owners' => ['SafetyService', 'SafetyRepository'],
        'trail' => ['closed_at', 'closed_by'],
    ],
    'executive_tasks' => [
        'states' => ['new', 'assigned', 'acknowledged', 'in_progress', 'awaiting_review', 'returned', 'completed', 'cancelled', 'on_hold'],
        'owners' => ['ExecutiveTaskService', 'ExecutiveTaskRepository'],
        'trail' => ['completed_at', 'completion_note', 'cancel_reason'],
    ],
    'committee_meetings' => [
        'states' => ['planned', 'held', 'cancelled'],
        'owners' => ['CommitteeService', 'CommitteeRepository'],
        'trail' => ['held_at'],
    ],
    'committee_actions' => [
        'states' => ['open', 'done', 'cancelled'],
        'owners' => ['CommitteeService', 'CommitteeRepository'],
        'trail' => ['completed_at', 'outcome'],
    ],
];

$files = appFiles($root);
check($files !== [], 'The application source was scanned, not summarised');

$sources = [];
foreach ($files as $path) {
    // Keys are normalised so the declared file names match on every platform.
    $sources[str_replace('\\', '/', $path)] = (string) file_get_contents($path);
}

/** @return array<string,string> column type, keyed by "table.column" */
$lifecycleColumns = [];
foreach ($pdo->query(
    "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, DATA_TYPE AS d, COLUMN_TYPE AS ct
       FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE()
        AND COLUMN_NAME IN ('status', 'state', 'stage')
      ORDER BY TABLE_NAME, COLUMN_NAME"
) as $row) {
    $lifecycleColumns[$row['t'] . '.' . $row['c']] = (string) $row['d'];
}

check(count($lifecycleColumns) >= 50,
    'The live schema declares a lifecycle vocabulary', (string) count($lifecycleColumns));
$freeText = array_keys(array_filter($lifecycleColumns, static fn (string $type): bool => $type !== 'enum'));
check($freeText === [], 'No lifecycle state is free text: every one is a closed enum set',
    implode(', ', $freeText));

$tableStatuses = [];
foreach ($pdo->query(
    "SELECT TABLE_NAME AS t, COLUMN_TYPE AS ct
       FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'status' AND DATA_TYPE = 'enum'"
) as $row) {
    preg_match_all("/'([^']+)'/", (string) $row['ct'], $matches);
    $tableStatuses[(string) $row['t']] = $matches[1];
}

$examples = 0;
foreach ($lifecycles as $table => $spec) {
    $live = $tableStatuses[$table] ?? null;
    check($live !== null, "{$table} exists and declares its states as an enum");
    if ($live === null) {
        continue;
    }

    $declared = $spec['states'];
    $liveSorted = $live;
    sort($liveSorted);
    $declaredSorted = $declared;
    sort($declaredSorted);
    check($liveSorted === $declaredSorted,
        "{$table} is exactly the declared closed set of " . count($declared) . ' states',
        implode(',', $live));
    check(count($live) >= 2, "{$table} is a real lifecycle, not a single flag");

    // Every state is known to the code that owns the entity.
    $owner = '';
    foreach ($spec['owners'] as $class) {
        foreach (['services', 'repositories'] as $dir) {
            $path = str_replace('\\', '/', $root . '/app/' . $dir . '/' . $class . '.php');
            if (isset($sources[$path])) {
                $owner .= $sources[$path];
            }
        }
    }
    check($owner !== '', "{$table} has an owning service and repository");
    $unknown = [];
    foreach ($live as $state) {
        if (!str_contains($owner, $state)) {
            $unknown[] = $state;
        }
    }
    check($unknown === [], "Every {$table} state is named by the code that owns it", implode(',', $unknown));

    // Every lifecycle keeps a trail.
    if (isset($spec['events'])) {
        $eventTable = $spec['events'];
        $exists = (int) $pdo->query(
            "SELECT COUNT(*) FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($eventTable)
        )->fetchColumn();
        check($exists === 1, "{$table} appends to its own history table ({$eventTable})");
        $tampered = [];
        foreach ($sources as $path => $source) {
            if (preg_match('/(UPDATE|DELETE FROM)\s+' . preg_quote($eventTable, '/') . '\b/i', $source)) {
                $tampered[] = str_replace('\\', '/', substr($path, strlen($root) + 1));
            }
        }
        check($tampered === [], "{$eventTable} is append-only in application code", implode(', ', $tampered));
    } else {
        $columns = $spec['trail'];
        $present = [];
        foreach ($pdo->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($table)
        ) as $row) {
            $present[(string) $row['COLUMN_NAME']] = true;
        }
        $missing = array_values(array_filter($columns, static fn (string $c): bool => !isset($present[$c])));
        check($missing === [], "{$table} dates and signs its moves", implode(', ', $missing));
        $examples++;
    }

    // A lifecycle row is closed, not erased from a screen.
    $deletedIn = [];
    foreach ($sources as $path => $source) {
        if (preg_match('/DELETE FROM\s+' . preg_quote($table, '/') . '\b/i', $source)) {
            $deletedIn[] = str_replace('\\', '/', substr($path, strlen($root) + 1));
        }
    }
    check($deletedIn === [], "No application code deletes a {$table} row", implode(', ', $deletedIn));
}

check($examples >= 15, 'Most lifecycles record the officer, the moment and the reason on the row itself',
    (string) $examples);

// One dynamic proof that the closed set is enforced by the database, not by
// convention: an unknown state cannot be stored.
$teacherId = (int) $pdo->query('SELECT id FROM teachers ORDER BY id ASC LIMIT 1')->fetchColumn();
$yearId = (int) $pdo->query('SELECT id FROM academic_years ORDER BY id ASC LIMIT 1')->fetchColumn();
if ($teacherId > 0 && $yearId > 0) {
    $pdo->beginTransaction();
    try {
        $refused = false;
        try {
            $pdo->prepare(
                "INSERT INTO staff_leaves (teacher_id, academic_year_id, leave_type, start_date, end_date, reason, status, created_at)
                 VALUES (:teacher, :year, 'unpaid', CURRENT_DATE, CURRENT_DATE, 'QA invalid state', 'nonsense', NOW())"
            )->execute(['teacher' => $teacherId, 'year' => $yearId]);
            $stored = (string) $pdo->query(
                'SELECT status FROM staff_leaves ORDER BY id DESC LIMIT 1'
            )->fetchColumn();
            $refused = $stored !== 'nonsense';
        } catch (PDOException $e) {
            $refused = true;
        }
        check($refused, 'The database refuses a lifecycle state that is not in the closed set');
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
} else {
    check(false, 'A teacher and a year exist for the closed-set proof');
}

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Lifecycle contract: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
