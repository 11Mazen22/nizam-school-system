<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-5.2 -- effective-dated, versioned academic policy.
 *
 * No database is needed: the policy package, its effective window and the
 * snapshot arithmetic are pure. The test proves the version identifies the
 * package, the window decides whether it governs a date, the snapshot carries
 * the window it was issued under, and an old snapshot replays against its own
 * stored policy rather than the live package.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Services\AcademicPolicySnapshotService;
use App\Services\AcademicRulesService;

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

fwrite(STDOUT, "Effective-dated academic policy (REQ-5.2)\n");
fwrite(STDOUT, str_repeat('=', 60) . "\n");

$version = AcademicRulesService::policyVersion();
check($version['version'] === 2, 'The committed policy identifies itself as version 2');
check($version['effective_from'] === '2026-08-01', 'The committed policy declares its start date');
check($version['effective_to'] === null, 'The committed policy is open-ended, not silently expired');
check(strlen($version['checksum']) === 64 && ctype_xdigit($version['checksum']), 'The policy carries a SHA-256 package checksum');

check(AcademicRulesService::isEffectiveOn('2026-11-28') === true, 'The policy governs a date inside its window');
check(AcademicRulesService::isEffectiveOn('2026-08-01') === true, 'The start date itself is governed');
check(AcademicRulesService::isEffectiveOn('2026-07-31') === false, 'A date before the window is not governed');
check(AcademicRulesService::isEffectiveOn('2099-01-01') === true, 'An open-ended policy still governs later dates');
check(AcademicRulesService::isEffectiveOn('not-a-date') === false, 'An invalid date is never governed');

$snapshots = new AcademicPolicySnapshotService();
$scale = [
    'id' => 7,
    'name_en' => 'Test Scale',
    'name_ar' => 'مقياس اختبار',
    'scale_type' => 'percentage',
    'bands' => [
        ['band_label' => 'A', 'min_score' => 80, 'max_score' => 100, 'gpa_point' => 4.0, 'is_passing' => 1],
        ['band_label' => 'B', 'min_score' => 0, 'max_score' => 79.99, 'gpa_point' => 3.0, 'is_passing' => 1],
    ],
];
$policy = $snapshots->policyFromScale($scale);
check($policy !== null, 'A resolved scale produces a policy');
check(($policy['rules_version'] ?? null) === 2, 'The policy records the rules version that produced it');
check(($policy['rules_effective_from'] ?? null) === '2026-08-01', 'The policy records the effective start');
check(($policy['rules_effective_to'] ?? null) === '', 'The policy records the open end');
check(($policy['algorithm'] ?? null) === AcademicPolicySnapshotService::ALGORITHM, 'The policy records the calculation algorithm');

$hash = $snapshots->version($policy);
check($hash === $snapshots->version($policy), 'The same policy always hashes to the same version');
$older = $policy;
$older['rules_effective_from'] = '2025-08-01';
$older['rules_effective_to'] = '2026-07-31';
check($snapshots->version($older) !== $hash, 'A different effective window is a different policy version');

// A snapshot issued under the previous window must replay from its own stored
// policy, even though the live package now starts later.
$inputs = [
    'overall' => [['score' => 80, 'max_score' => 100, 'weight' => 100]],
    'subjects' => [['subject_id' => 3, 'entries' => [['score' => 80, 'max_score' => 100, 'weight' => 100]]]],
];
$storedSubjects = [[
    'subject_id' => 3,
    'subject_en' => 'Test Subject',
    'subject_ar' => 'مادة اختبار',
    'exam_count' => 1,
    'percentage' => 80.0,
    'band_label' => 'A',
    'gpa_point' => 4.0,
    'is_passing' => true,
]];
$row = [
    'id' => 999,
    'policy_version' => $snapshots->version($older),
    'rules_version' => 2,
    'policy_json' => json_encode($older, JSON_UNESCAPED_UNICODE),
    'inputs_json' => json_encode($inputs, JSON_UNESCAPED_UNICODE),
    'subjects_json' => json_encode($storedSubjects, JSON_UNESCAPED_UNICODE),
    'overall_percentage' => 80.0,
    'overall_band' => 'A',
    'overall_gpa' => 4.0,
    'overall_passing' => 1,
];
$replay = $snapshots->replay($row);
check($replay['supported'] === true, 'The stored policy is a supported algorithm');
check($replay['matches'] === true, 'The old window replays exactly from its stored policy and marks');
check($replay['policy_version'] === $snapshots->version($older), 'The replay reports the stored policy version');
check($replay['recomputed']['overall']['percentage'] === 80.0, 'The replay recomputes the old overall percentage');
check(abs($replay['recomputed']['overall']['gpa_point'] - 4.0) < 0.0001, 'The replay recomputes the old GPA point');

// The stored policy is independent of a later edit to the same scale id.
$edited = $older;
foreach ($edited['bands'] as $index => $band) {
    if ($band['label'] === 'A') {
        $edited['bands'][$index]['min'] = 85.0;
    }
}
$editedRow = $row;
$editedRow['policy_json'] = json_encode($edited, JSON_UNESCAPED_UNICODE);
$editedReplay = $snapshots->replay($editedRow);
check($editedReplay['matches'] === false, 'A changed stored band would change the replayed answer, so replay never fakes agreement');
check($snapshots->version($edited) !== $snapshots->version($older), 'An edited band is a different policy version');

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "Policy versioning: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
