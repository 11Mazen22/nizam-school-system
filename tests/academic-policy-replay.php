<?php

declare(strict_types=1);

/**
 * Historical-policy reproducibility (REQ-5.6).
 *
 * A grade is configuration-dependent: the same raw marks produce a different
 * band after an administrator edits the scale. This suite proves that an
 * issued calculation is reproducible against the policy that produced it, not
 * against whatever scale is active today.
 *
 * Everything runs inside a transaction that is always rolled back:
 *
 *  - a report with no resolved scale records nothing;
 *  - the policy version is stable for the same policy and changes when a band
 *    changes;
 *  - recording is idempotent per student/year/document/policy;
 *  - a replay recomputes the percentage from the stored raw inputs and the
 *    band from the stored policy, and matches the issued answer;
 *  - after a second policy is recorded, the first snapshot still replays to
 *    the first answer;
 *  - a tampered stored answer is reported as a difference, not hidden.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\AcademicPolicySnapshotService;
use App\Services\AcademicRulesService;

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
$service = new AcademicPolicySnapshotService();
$suffix = strtolower(bin2hex(random_bytes(3)));

fwrite(STDOUT, "Schema\n");
try {
    $db->query('SELECT policy_version, rules_version, policy_json, inputs_json, subjects_json, overall_percentage, overall_band, overall_gpa, overall_passing FROM academic_calculation_snapshots LIMIT 1');
    check(true, 'The calculation snapshot table exists with its evidence columns');
} catch (Throwable) {
    check(false, 'The calculation snapshot table exists with its evidence columns');
}

$db->beginTransaction();

try {
    $studentId = (int) ($db->query('SELECT id FROM students ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    $yearId = (int) ($db->query('SELECT id FROM academic_years ORDER BY is_active DESC, id DESC LIMIT 1')->fetchColumn() ?: 0);
    check($studentId > 0 && $yearId > 0, 'A student and an academic year exist for the fixture');

    $insertScale = $db->prepare(
        "INSERT INTO grading_scales (name_en, name_ar, scale_type, is_default, description, created_at)
         VALUES (:en, :ar, 'percentage', FALSE, :description, NOW())"
    );
    $insertScale->execute([
        'en' => 'Replay Probe ' . $suffix,
        'ar' => 'مقياس إعادة ' . $suffix,
        'description' => 'Fixture scale for the replay test.',
    ]);
    $scaleId = (int) $db->lastInsertId();
    check($scaleId > 0, 'A fixture grading scale exists');

    $insertBand = $db->prepare(
        'INSERT INTO grading_scale_bands
            (grading_scale_id, band_label, min_score, max_score, gpa_point, is_passing, description_en, description_ar)
         VALUES (:scale, :label, :min, :max, :gpa, ' . 'TRUE' . ', NULL, NULL)'
    );
    $bandsV1 = [
        ['A', 90, 100, 4.0, true],
        ['B', 80, 89.99, 3.0, true],
        ['C', 70, 79.99, 2.0, true],
        ['F', 0, 69.99, 0.0, false],
    ];
    foreach ($bandsV1 as [$label, $min, $max, $gpa]) {
        $insertBand->execute(['scale' => $scaleId, 'label' => $label, 'min' => $min, 'max' => $max, 'gpa' => $gpa]);
    }
    check((int) $db->query('SELECT COUNT(*) FROM grading_scale_bands WHERE grading_scale_id = ' . $scaleId)->fetchColumn() === 4, 'The fixture scale has four bands');

    $scaleV1 = [
        'id' => $scaleId,
        'name_en' => 'Replay Probe ' . $suffix,
        'name_ar' => 'مقياس إعادة ' . $suffix,
        'scale_type' => 'percentage',
        'bands' => [
            ['band_label' => 'F', 'min_score' => '0.00', 'max_score' => '69.99', 'gpa_point' => '0.00', 'is_passing' => 0],
            ['band_label' => 'C', 'min_score' => '70.00', 'max_score' => '79.99', 'gpa_point' => '2.00', 'is_passing' => 1],
            ['band_label' => 'B', 'min_score' => '80.00', 'max_score' => '89.99', 'gpa_point' => '3.00', 'is_passing' => 1],
            ['band_label' => 'A', 'min_score' => '90.00', 'max_score' => '100.00', 'gpa_point' => '4.00', 'is_passing' => 1],
        ],
    ];

    $report = [
        'grid' => [
            10 => [100 => ['score' => 80, 'max_score' => 100, 'weight' => 1]],
            20 => [101 => ['score' => 80, 'max_score' => 100, 'weight' => 3]],
        ],
        'subjects' => [
            ['subject_id' => 10, 'subject_en' => 'Mathematics', 'subject_ar' => 'الرياضيات', 'exam_count' => 1, 'percentage' => 80.0, 'band_label' => 'B', 'gpa_point' => 3.0, 'is_passing' => true],
            ['subject_id' => 20, 'subject_en' => 'Science', 'subject_ar' => 'العلوم', 'exam_count' => 1, 'percentage' => 80.0, 'band_label' => 'B', 'gpa_point' => 3.0, 'is_passing' => true],
        ],
        'overall' => ['percentage' => 80.0, 'band_label' => 'B', 'gpa_point' => 3.0, 'is_passing' => true],
        'scale' => $scaleV1,
    ];

    // --- Policy identity --------------------------------------------------
    fwrite(STDOUT, "\nPolicy identity\n");
    check($service->policyFromScale(null) === null, 'A report without a scale has no policy');
    $policyV1 = $service->policyFromScale($scaleV1);
    check($policyV1 !== null, 'A resolved scale becomes a canonical policy');
    check($policyV1['rules_version'] === (int) (AcademicRulesService::config()['version'] ?? 0), 'The policy carries the committed rules-package version');
    check(count($policyV1['bands']) === 4, 'The policy carries every band');

    $versionV1 = $service->version($policyV1);
    check(strlen($versionV1) === 64 && ctype_xdigit($versionV1), 'The policy version is a SHA-256 hex digest');
    check($service->version($service->policyFromScale($scaleV1)) === $versionV1, 'The same policy always has the same version');

    $scaleV2 = $scaleV1;
    $scaleV2['bands'] = [
        ['band_label' => 'F', 'min_score' => '0.00', 'max_score' => '74.99', 'gpa_point' => '0.00', 'is_passing' => 0],
        ['band_label' => 'C', 'min_score' => '75.00', 'max_score' => '84.99', 'gpa_point' => '2.00', 'is_passing' => 1],
        ['band_label' => 'B', 'min_score' => '85.00', 'max_score' => '94.99', 'gpa_point' => '3.00', 'is_passing' => 1],
        ['band_label' => 'A', 'min_score' => '95.00', 'max_score' => '100.00', 'gpa_point' => '4.00', 'is_passing' => 1],
    ];
    $versionV2 = $service->version($service->policyFromScale($scaleV2));
    check($versionV2 !== $versionV1, 'Changing a band changes the policy version');

    // --- Recording --------------------------------------------------------
    fwrite(STDOUT, "\nRecording\n");
    check($service->recordReportCard(['grid' => [], 'subjects' => [], 'overall' => [], 'scale' => null], $studentId, $yearId) === null, 'A report without a scale records nothing');

    $snapshotV1 = $service->recordReportCard($report, $studentId, $yearId);
    check($snapshotV1 !== null && $snapshotV1 > 0, 'A report with a scale records a snapshot');
    $again = $service->recordReportCard($report, $studentId, $yearId);
    check($again === $snapshotV1, 'Recording the same report under the same policy is idempotent');
    check((int) $db->query('SELECT COUNT(*) FROM academic_calculation_snapshots WHERE student_id = ' . $studentId . ' AND policy_version = ' . $db->quote($versionV1))->fetchColumn() === 1, 'Only one row exists for that policy version');

    $row = $db->query('SELECT * FROM academic_calculation_snapshots WHERE id = ' . (int) $snapshotV1)->fetch();
    check($row !== false, 'The snapshot can be read back');
    check((string) $row['policy_version'] === $versionV1, 'The stored policy version is the one computed');
    check((int) $row['rules_version'] === (int) $policyV1['rules_version'], 'The stored rules version is the policy one');
    check((int) $row['scale_id'] === $scaleId, 'The snapshot points at the scale');
    check((float) $row['overall_percentage'] === 80.0, 'The issued overall percentage is stored');
    check((string) $row['overall_band'] === 'B', 'The issued overall band is stored');
    check((float) $row['overall_gpa'] === 3.0, 'The issued GPA point is stored');
    check(dbBool($row['overall_passing']) === true, 'The issued pass flag is stored');

    // --- Replay under the same policy -------------------------------------
    fwrite(STDOUT, "\nReplay under the issued policy\n");
    $replay = $service->replay((int) $snapshotV1);
    check($replay['supported'] === true, 'The snapshot names a supported algorithm');
    check($replay['matches'] === true, 'The issued result replays exactly');
    check($replay['differences'] === [], 'No difference is reported');
    check($replay['recomputed']['overall']['percentage'] === 80.0, 'The percentage is recomputed from the raw inputs');
    check($replay['recomputed']['overall']['band_label'] === 'B', 'The band is recomputed from the stored policy');
    check(count($replay['recomputed']['subjects']) === 2, 'Every subject entry is replayed');

    // --- A later, different policy ---------------------------------------
    fwrite(STDOUT, "\nReplay after the policy changed\n");
    $reportV2 = $report;
    $reportV2['scale'] = $scaleV2;
    foreach ($reportV2['subjects'] as $index => $subject) {
        $reportV2['subjects'][$index]['band_label'] = 'C';
        $reportV2['subjects'][$index]['gpa_point'] = 2.0;
    }
    $reportV2['overall'] = ['percentage' => 80.0, 'band_label' => 'C', 'gpa_point' => 2.0, 'is_passing' => true];

    $snapshotV2 = $service->recordReportCard($reportV2, $studentId, $yearId);
    check($snapshotV2 !== null && $snapshotV2 !== $snapshotV1, 'A changed policy records a second snapshot');

    $replayV2 = $service->replay((int) $snapshotV2);
    check($replayV2['matches'] === true, 'The new result also replays exactly');
    check($replayV2['recomputed']['overall']['band_label'] === 'C', 'The new policy answers C for the same 80%');

    $oldReplay = $service->replay((int) $snapshotV1);
    check($oldReplay['matches'] === true, 'The old result still replays exactly');
    check($oldReplay['recomputed']['overall']['band_label'] === 'B', 'The old result still answers B, not today\'s C');
    check($oldReplay['recomputed']['subjects'][0]['band_label'] === 'B', 'The old subject answer is unchanged');
    check($oldReplay['policy_version'] === $versionV1, 'The old replay uses the old policy version');

    // --- Visible history --------------------------------------------------
    fwrite(STDOUT, "\nSettings history\n");
    $history = $service->recentWithReplay(10);
    $ids = array_map(static fn (array $entry): int => (int) $entry['id'], $history);
    check(in_array((int) $snapshotV1, $ids, true) && in_array((int) $snapshotV2, $ids, true), 'Both snapshots appear in the grading history');
    $historyById = [];
    foreach ($history as $entry) {
        $historyById[(int) $entry['id']] = $entry;
    }
    check($historyById[(int) $snapshotV1]['replay']['matches'] === true, 'The history marks the old snapshot as reproducing');

    $forStudent = $service->forStudent($studentId);
    check(count($forStudent) >= 2, 'The student history lists both snapshots');
    check($service->countForStudent($studentId) >= 2, 'The student snapshot count is measured');

    // --- The report-card hook --------------------------------------------
    fwrite(STDOUT, "\nReport-card integration\n");
    $yearRow = $db->query('SELECT * FROM academic_years WHERE id = ' . $yearId)->fetch();
    \App\Middleware\AcademicYearContext::set(is_array($yearRow) ? $yearRow : null);
    $identity = \App\Services\Documents\DocumentIdentity::resolve('en');
    (new \App\Services\Documents\Types\ReportCardDocument())->build(['student_id' => $studentId], $identity);

    $defaultScale = (new \App\Repositories\AcademicConfigRepository())->defaultScale();
    $defaultBands = $defaultScale !== null
        ? (new \App\Repositories\AcademicConfigRepository())->bands((int) $defaultScale['id']) : [];
    $expectedPolicy = $defaultScale !== null
        ? $service->policyFromScale($defaultScale + ['bands' => $defaultBands]) : null;
    check($expectedPolicy !== null, 'The school has a default grading policy');
    $expectedVersion = $expectedPolicy !== null ? $service->version($expectedPolicy) : '';
    $hooked = (int) $db->query(
        'SELECT COUNT(*) FROM academic_calculation_snapshots
          WHERE student_id = ' . $studentId . '
            AND academic_year_id = ' . $yearId . '
            AND document_key = ' . $db->quote('report-card') . '
            AND policy_version = ' . $db->quote($expectedVersion)
    )->fetchColumn();
    check($hooked === 1, 'Building a report card records its calculation policy automatically');

    // --- Tamper detection -------------------------------------------------
    fwrite(STDOUT, "\nTamper detection\n");
    $subjects = json_decode((string) $row['subjects_json'], true, 512, JSON_THROW_ON_ERROR);
    $subjects[0]['band_label'] = 'A';
    $update = $db->prepare('UPDATE academic_calculation_snapshots SET subjects_json = :json WHERE id = :id');
    $update->execute([
        'json' => json_encode($subjects, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        'id' => (int) $snapshotV1,
    ]);

    $tampered = $service->replay((int) $snapshotV1);
    check($tampered['matches'] === false, 'A tampered issued answer no longer matches');
    check(in_array('subject 10.band_label', $tampered['differences'], true), 'The difference names the changed field');
} catch (Throwable $e) {
    check(false, 'The policy replay suite ran to completion (' . $e->getMessage() . ')');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
