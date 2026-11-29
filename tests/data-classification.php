<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-18.4 / REQ-O.1 -- the classification matrix and its enforcement.
 *
 * Proves that every level has a complete bilingual handling rule, that every
 * printable document declares the level of the data it carries, that the
 * field counts are measured from the live dictionary, and that `restricted`
 * really does require `data.manage` while lower levels do not.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\DataClassificationService;
use App\Services\DataGovernanceService;
use App\Services\Documents\DocumentRegistry;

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

$service = new DataClassificationService();
$matrix = $service->matrix();
$en = require dirname(__DIR__) . '/lang/en.php';
$ar = require dirname(__DIR__) . '/lang/ar.php';

fwrite(STDOUT, "Data classification matrix (REQ-18.4 / REQ-O.1)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

check(array_column($matrix, 'level') === DataClassificationService::LEVELS,
    'The matrix is the four ordered levels', implode(',', array_column($matrix, 'level')));
check(array_column($matrix, 'level') === DataGovernanceService::SENSITIVITIES,
    'The matrix and the data dictionary accept exactly the same levels');

$missing = [];
foreach ($matrix as $row) {
    foreach (['label_key', 'definition_key', 'who_key', 'export_key', 'retention_key', 'examples_key'] as $field) {
        if (!isset($en[$row[$field]]) || !isset($ar[$row[$field]])) {
            $missing[] = $row['level'] . '.' . $field;
        }
    }
}
check($missing === [], 'Every level declares a bilingual definition, reader, export, retention and example', implode(', ', $missing));

check($service->requiredPermission('public') === null, 'A public item needs no extra permission');
check($service->requiredPermission('internal') === null, 'An internal item needs no extra permission');
check($service->requiredPermission('confidential') === null, 'A confidential item relies on its module permission');
check($service->requiredPermission('restricted') === 'data.manage', 'A restricted item requires data.manage');

check($service->atLeast('restricted', 'confidential'), 'Restricted is above confidential');
check(!$service->atLeast('internal', 'confidential'), 'Internal is not above confidential');

$_SESSION['permissions'] = ['students.view'];
check($service->allows('confidential'), 'A module permission is enough for confidential data');
check(!$service->allows('restricted'), 'A module permission alone is not enough for restricted data');
$_SESSION['permissions'][] = 'data.manage';
check($service->allows('restricted'), 'data.manage opens restricted data');
$_SESSION['permissions'] = [];
check(!$service->allows('nonsense'), 'An unknown level is never allowed');
unset($_SESSION['permissions']);

$registry = new DocumentRegistry();
$levels = $service->documentLevels($registry);
$invalid = [];
foreach ($levels as $key => $level) {
    if (!$service->isValid($level)) {
        $invalid[] = $key . '=' . $level;
    }
}
check($invalid === [], 'Every printable document declares a valid level', implode(', ', $invalid));
check($levels['finance'] === 'confidential', 'The finance document carries confidential data');
check($levels['report-card'] === 'confidential', 'A report card carries confidential data');
check($levels['timetable-class'] === 'internal', 'A class timetable is internal working information');

// The counts on the matrix must be the live dictionary's own numbers.
$pdo = Database::connection();
$sqlCounts = [];
foreach ($pdo->query('SELECT sensitivity, COUNT(*) AS n FROM data_dictionary_fields GROUP BY sensitivity')->fetchAll() as $row) {
    $sqlCounts[(string) $row['sensitivity']] = (int) $row['n'];
}
$withCounts = $service->matrixWithCounts();
$countMismatch = null;
foreach ($withCounts as $row) {
    $expected = (int) ($sqlCounts[$row['level']] ?? 0);
    if ((int) $row['fields'] !== $expected) {
        $countMismatch = $row['level'] . ': ' . $row['fields'] . ' vs ' . $expected;
        break;
    }
}
check($countMismatch === null, 'Every level\'s documented-field count reproduces from the dictionary', (string) $countMismatch);

// The document gate must be wired, not merely declared: the controller reads
// the type's classification and asks this service.
$controller = (string) file_get_contents(dirname(__DIR__) . '/app/controllers/DocumentController.php');
check(str_contains($controller, 'classification()') && str_contains($controller, '->allows($level)'),
    'The document controller enforces the classification level');

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Data classification: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
