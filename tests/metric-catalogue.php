<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-21.1 / REQ-21.2 / REQ-21.3 / REQ-32.11 / REQ-32.12 -- figure consistency.
 *
 * The test measures every declared metric twice: once through the catalogue
 * and once through a direct SQL/authoritative-service check, then compares the
 * catalogue with the numbers the dashboard and the religion report actually
 * build. A figure that cannot be reproduced from its declared source fails.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Middleware\AcademicYearContext;
use App\Services\DashboardStatsService;
use App\Services\DuplicatePersonService;
use App\Services\MetricCatalogueService;
use App\Services\ReportService;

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

fwrite(STDOUT, "Metric catalogue and figure consistency (REQ-21.1/21.2/21.3/32.11/32.12)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

$year = $pdo->query('SELECT * FROM academic_years WHERE is_active = 1 LIMIT 1')->fetch();
check($year !== false, 'An active academic year exists');
AcademicYearContext::set($year);
$yearId = (int) $year['id'];

// Signed-in administrator: every permission.
$_SESSION['role_code'] = 'admin';
$_SESSION['user_id'] = (int) ($pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn() ?: 1);
$_SESSION['permissions'] = $pdo->query('SELECT code FROM permissions')->fetchAll(PDO::FETCH_COLUMN);

$service = new MetricCatalogueService();
$definitions = $service->definitions();
$keys = array_map(static fn (array $d): string => $d['key'], $definitions);
check(count($keys) === count(array_unique($keys)), 'Every metric key is unique');
check(count($definitions) >= 8, 'The catalogue declares the school\'s headline metrics (' . count($definitions) . ')');

$en = require dirname(__DIR__) . '/lang/en.php';
$ar = require dirname(__DIR__) . '/lang/ar.php';
$missing = [];
foreach ($definitions as $definition) {
    foreach (['label_key', 'definition_key', 'formula_key', 'owner_key', 'action_key'] as $field) {
        if (!isset($en[$definition[$field]]) || !isset($ar[$definition[$field]])) {
            $missing[] = $definition['key'] . '.' . $field;
        }
    }
    if (trim((string) $definition['source']) === '') {
        $missing[] = $definition['key'] . '.source';
    }
    if (!str_starts_with((string) $definition['action_url'], '/')) {
        $missing[] = $definition['key'] . '.action_url';
    }
}
check($missing === [], 'Every metric declares a bilingual label, definition, formula, owner and action', implode(', ', $missing));

$values = $service->snapshot();
check(array_keys($values) === $keys, 'An administrator sees every declared metric');

$expect = [
    'active_learners' => (int) $pdo->query("SELECT COUNT(*) FROM student_enrollments WHERE academic_year_id = {$yearId} AND status = 'active'")->fetchColumn(),
    'active_teachers' => (int) $pdo->query("SELECT COUNT(*) FROM teachers WHERE status = 'active'")->fetchColumn(),
    'active_classes' => (int) $pdo->query("SELECT COUNT(*) FROM classes WHERE academic_year_id = {$yearId} AND is_active = 1")->fetchColumn(),
    'attendance_today' => (int) $pdo->query("SELECT COUNT(*) FROM attendance_records WHERE academic_year_id = {$yearId} AND record_date = CURDATE()")->fetchColumn(),
    'fees_collected' => round((float) $pdo->query("SELECT COALESCE(SUM(paid_amount),0) FROM student_invoices WHERE academic_year_id = {$yearId} AND status != 'cancelled'")->fetchColumn(), 2),
    'fees_outstanding' => round((float) $pdo->query("SELECT COALESCE(SUM(CASE WHEN status NOT IN ('paid','cancelled') THEN total_amount - discount_amount - paid_amount ELSE 0 END),0) FROM student_invoices WHERE academic_year_id = {$yearId} AND status != 'cancelled'")->fetchColumn(), 2),
    'admissions_pending' => (int) $pdo->query("SELECT COUNT(*) FROM admissions_applications WHERE status IN ('application','review')")->fetchColumn(),
    'duplicate_people' => (int) (new DuplicatePersonService())->report()['total'],
];
foreach ($expect as $key => $expected) {
    check($values[$key] === $expected, 'The ' . $key . ' figure reproduces from its declared source', $values[$key] . ' vs ' . $expected);
}
check($values['assessment_gaps'] === count((new \App\Services\AssessmentGapService())->gaps($yearId)),
    'The assessment-gap figure is the service\'s own list');
check($values['quality_issues'] === count((new \App\Services\DataQualityService())->audit()),
    'The quality-issue figure is the audit\'s own list');

// The dashboard must show the same numbers the catalogue measured.
$dashboard = (new DashboardStatsService())->build();
check((int) $dashboard['students'] === $values['active_learners'], 'The dashboard learner count equals the catalogue');
check((int) $dashboard['teachers'] === $values['active_teachers'], 'The dashboard teacher count equals the catalogue');
check((int) $dashboard['classes'] === $values['active_classes'], 'The dashboard class count equals the catalogue');
check(round((float) $dashboard['financeSummary']['total_collected'], 2) === (float) $values['fees_collected'],
    'The dashboard collected figure equals the catalogue');
check(round((float) $dashboard['financeSummary']['total_outstanding'], 2) === (float) $values['fees_outstanding'],
    'The dashboard outstanding figure equals the catalogue');
check((int) ($dashboard['admissionsCounts']['application'] ?? 0) + (int) ($dashboard['admissionsCounts']['review'] ?? 0) === (int) $values['admissions_pending'],
    'The dashboard admissions count equals the catalogue');
check(array_sum($dashboard['religion']) === (int) $values['active_learners'],
    'The dashboard religion breakdown sums to the active learner count');

// The religion report must total to the same learners.
$report = (new ReportService())->build('religion', ['year' => (string) $yearId], 'en');
$reportTotal = 0;
foreach ((array) $report['rows'] as $row) {
    $reportTotal += (int) $row[5];
}
check($reportTotal === (int) $values['active_learners'], 'The religion report totals the same learners', $reportTotal . ' vs ' . $values['active_learners']);

// Workload: every row's weekly periods reproduce from the assignments table,
// and the report as a whole accounts for every active period in the year.
$workload = (new ReportService())->build('workload', ['year' => (string) $yearId], 'en');
$workloadTotal = 0;
$workloadMismatch = null;
foreach ((array) $workload['rows'] as $row) {
    $teacherName = (string) $row[0];
    $periods = (int) $row[2];
    $workloadTotal += $periods;
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(weekly_periods),0) FROM teacher_assignments
          WHERE academic_year_id = :y AND status = 'active' AND teacher_id = (SELECT id FROM teachers WHERE full_name = :n LIMIT 1)"
    );
    $stmt->execute(['y' => $yearId, 'n' => $teacherName]);
    if ((int) $stmt->fetchColumn() !== $periods) {
        $workloadMismatch = $teacherName;
        break;
    }
}
check($workloadMismatch === null, 'Every workload row reproduces from its teacher\'s active assignments', (string) $workloadMismatch);
$sqlPeriods = (int) $pdo->query("SELECT COALESCE(SUM(weekly_periods),0) FROM teacher_assignments WHERE academic_year_id = {$yearId} AND status = 'active'")->fetchColumn();
check($workloadTotal === $sqlPeriods, 'The workload report accounts for every active weekly period', $workloadTotal . ' vs ' . $sqlPeriods);

// Class list: one row per learner, exactly the class roster.
$classRow = $pdo->query(
    "SELECT c.id, c.grade_id, COUNT(e.id) AS n
       FROM classes c
       JOIN student_enrollments e ON e.class_id = c.id AND e.status = 'active'
      WHERE c.academic_year_id = {$yearId}
      GROUP BY c.id, c.grade_id
      ORDER BY n DESC LIMIT 1"
)->fetch();
if ($classRow !== false) {
    $classList = (new ReportService())->build('class-list', [
        'year' => (string) $yearId, 'grade' => (string) $classRow['grade_id'], 'class' => (string) $classRow['id'],
    ], 'en');
    check(count((array) $classList['rows']) === (int) $classRow['n'], 'The class list holds exactly the active class roster');
} else {
    check(true, 'No populated class exists to compare a roster against');
}

// A viewer without finance rights never sees a fee figure -- and never a zero
// claiming the school collected nothing.
$all = $_SESSION['permissions'];
$_SESSION['permissions'] = array_values(array_filter($all, static fn (string $code): bool => !str_starts_with($code, 'finance.')));
$limited = $service->snapshot();
check(!array_key_exists('fees_collected', $limited) && !array_key_exists('fees_outstanding', $limited),
    'A viewer without finance rights is shown no fee metric at all');
check(array_key_exists('active_learners', $limited), 'The same viewer still sees the metrics their role owns');
$_SESSION['permissions'] = $all;

$rows = $service->rows();
check(count($rows) === count($definitions), 'The metrics page rows carry every definition plus its measured value');
foreach ($rows as $row) {
    if (!array_key_exists('value', $row)) {
        check(false, 'A metrics row is missing its value');
        break;
    }
}
check(true, 'Every metrics row carries a measured value');

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Metric catalogue: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
