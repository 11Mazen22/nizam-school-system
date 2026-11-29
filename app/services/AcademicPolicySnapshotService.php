<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AcademicSnapshotRepository;
use RuntimeException;

/**
 * Historical-policy reproducibility (REQ-5.6).
 *
 * A printed percentage is only trustworthy if the grade band printed next to
 * it can be produced again years later. The current grading scale is editable
 * configuration, so recalculating an old result against today's bands would be
 * a different answer, not a replay. This service therefore stores, at the
 * moment a calculation is issued:
 *
 *   - the policy: the exact scale, its bands, the rules-package version and
 *     the algorithm name;
 *   - the inputs: every score / maximum / weight that produced the result;
 *   - the answer: percentage, band, GPA point and pass/fail per subject and
 *     overall.
 *
 * `replay()` recomputes from the stored inputs against the stored policy --
 * never against live configuration -- and reports whether the recomputed
 * answer equals the answer that was issued. If an administrator edits a band,
 * old snapshots keep replaying to their old answer, which is the whole point.
 */
final class AcademicPolicySnapshotService
{
    public const ALGORITHM = 'weighted_percentage_v1';
    public const DOCUMENT_REPORT_CARD = 'report-card';

    public function __construct(
        private readonly AcademicSnapshotRepository $repo = new AcademicSnapshotRepository(),
        private readonly AcademicCalculationService $calculator = new AcademicCalculationService(),
    ) {
    }

    /**
     * Canonical policy array for the scale a calculation used. Bands are sorted
     * by their lower bound so the same scale always hashes to the same version,
     * regardless of the order the rows were read in.
     *
     * @param array<string,mixed>|null $scale
     * @return array<string,mixed>|null
     */
    public function policyFromScale(?array $scale): ?array
    {
        if ($scale === null || empty($scale['bands']) || empty($scale['id'])) {
            return null;
        }

        $bands = [];
        foreach ((array) $scale['bands'] as $band) {
            $bands[] = [
                'label' => (string) ($band['band_label'] ?? ''),
                'min' => round((float) ($band['min_score'] ?? 0), 2),
                'max' => round((float) ($band['max_score'] ?? 0), 2),
                'gpa' => isset($band['gpa_point']) && $band['gpa_point'] !== null
                    ? round((float) $band['gpa_point'], 2) : null,
                'passing' => dbBool($band['is_passing'] ?? 0),
            ];
        }
        usort($bands, static function (array $a, array $b): int {
            return [$a['min'], $a['label']] <=> [$b['min'], $b['label']];
        });

        return [
            'rules_version' => (int) (AcademicRulesService::config()['version'] ?? 0),
            'rules_effective_from' => (string) (AcademicRulesService::config()['effective_from'] ?? ''),
            'rules_effective_to' => (string) (AcademicRulesService::config()['effective_to'] ?? ''),
            'algorithm' => self::ALGORITHM,
            'scale' => [
                'id' => (int) $scale['id'],
                'name_en' => (string) ($scale['name_en'] ?? ''),
                'name_ar' => (string) ($scale['name_ar'] ?? ''),
                'scale_type' => (string) ($scale['scale_type'] ?? ''),
            ],
            'bands' => $bands,
        ];
    }

    /** @param array<string,mixed> $policy */
    public function version(array $policy): string
    {
        return hash('sha256', (string) json_encode(
            $policy,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Record the calculation behind a student report card. Returns null when
     * the report has no resolved scale: without a policy there is nothing to
     * reproduce, and inventing one would be worse than storing nothing.
     *
     * Recording is idempotent per (student, year, document, policy version):
     * printing the same report twice under the same policy adds no second row.
     *
     * @param array<string,mixed> $report the shape returned by ExamService::getStudentReport()
     */
    public function recordReportCard(
        array $report,
        int $studentId,
        int $yearId,
        string $documentKey = self::DOCUMENT_REPORT_CARD,
        ?int $actorId = null
    ): ?int {
        if ($studentId <= 0 || $yearId <= 0) {
            throw new RuntimeException('invalid_calculation_scope');
        }

        $policy = $this->policyFromScale($report['scale'] ?? null);
        if ($policy === null) {
            return null;
        }

        $version = $this->version($policy);
        $existing = $this->repo->findByPolicy($studentId, $yearId, $documentKey, $version);
        if ($existing !== null) {
            return (int) $existing['id'];
        }

        [$subjectInputs, $overallInputs] = $this->inputsFromReport($report);

        $subjects = [];
        foreach ((array) ($report['subjects'] ?? []) as $subject) {
            $subjects[] = [
                'subject_id' => (int) ($subject['subject_id'] ?? 0),
                'subject_en' => (string) ($subject['subject_en'] ?? ''),
                'subject_ar' => (string) ($subject['subject_ar'] ?? ''),
                'exam_count' => (int) ($subject['exam_count'] ?? 0),
                'percentage' => $this->nullableFloat($subject['percentage'] ?? null),
                'band_label' => $subject['band_label'] ?? null,
                'gpa_point' => $this->nullableFloat($subject['gpa_point'] ?? null),
                'is_passing' => $subject['is_passing'] ?? null,
            ];
        }

        $overall = (array) ($report['overall'] ?? []);

        return $this->repo->insert([
            'student_id' => $studentId,
            'academic_year_id' => $yearId,
            'document_key' => $documentKey,
            'policy_version' => $version,
            'rules_version' => (int) $policy['rules_version'],
            'scale_id' => (int) $policy['scale']['id'],
            'policy_json' => json_encode($policy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'inputs_json' => json_encode(
                ['overall' => $overallInputs, 'subjects' => $subjectInputs],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ),
            'subjects_json' => json_encode($subjects, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'overall_percentage' => $this->nullableFloat($overall['percentage'] ?? null),
            'overall_band' => $overall['band_label'] ?? null,
            'overall_gpa' => $this->nullableFloat($overall['gpa_point'] ?? null),
            'overall_passing' => $overall['is_passing'] ?? null,
        ]);
    }

    /**
     * Recalculate an issued result from its own stored evidence.
     *
     * @param int|array<string,mixed> $snapshot
     * @return array<string,mixed>
     */
    public function replay(int|array $snapshot): array
    {
        $row = is_int($snapshot) ? $this->repo->find($snapshot) : $snapshot;
        if ($row === null) {
            throw new RuntimeException('snapshot_not_found');
        }

        $policy = $this->decode((string) $row['policy_json']);
        $inputs = $this->decode((string) $row['inputs_json']);
        $storedSubjects = $this->decode((string) $row['subjects_json']);

        $result = [
            'snapshot_id' => (int) $row['id'],
            'policy_version' => (string) $row['policy_version'],
            'rules_version' => (int) $row['rules_version'],
            'supported' => ($policy['algorithm'] ?? '') === self::ALGORITHM,
            'matches' => false,
            'differences' => [],
            'recomputed' => ['overall' => null, 'subjects' => []],
            'stored' => [
                'overall' => [
                    'percentage' => $this->nullableFloat($row['overall_percentage'] ?? null),
                    'band_label' => $row['overall_band'] ?? null,
                    'gpa_point' => $this->nullableFloat($row['overall_gpa'] ?? null),
                    'is_passing' => $row['overall_passing'] === null ? null : dbBool($row['overall_passing']),
                ],
                'subjects' => $storedSubjects,
            ],
        ];

        if (!$result['supported']) {
            $result['differences'][] = 'unsupported_algorithm';

            return $result;
        }

        $bands = (array) ($policy['bands'] ?? []);
        $overallPercentage = $this->calculator->weightedPercentage((array) ($inputs['overall'] ?? []));
        $overall = $this->describe($overallPercentage, $bands);
        $result['recomputed']['overall'] = $overall;

        $storedOverall = $result['stored']['overall'];
        $this->compare('overall.percentage', $storedOverall['percentage'], $overall['percentage'], $result['differences']);
        $this->compare('overall.band_label', $storedOverall['band_label'], $overall['band_label'], $result['differences']);
        $this->compare('overall.gpa_point', $storedOverall['gpa_point'], $overall['gpa_point'], $result['differences']);
        $this->compare('overall.is_passing', $storedOverall['is_passing'], $overall['is_passing'], $result['differences']);

        $storedBySubject = [];
        foreach ($storedSubjects as $subject) {
            $storedBySubject[(int) ($subject['subject_id'] ?? 0)] = $subject;
        }

        foreach ((array) ($inputs['subjects'] ?? []) as $subjectInput) {
            $subjectId = (int) ($subjectInput['subject_id'] ?? 0);
            $percentage = $this->calculator->weightedPercentage((array) ($subjectInput['entries'] ?? []));
            $recomputed = $this->describe($percentage, $bands);
            $recomputed['subject_id'] = $subjectId;
            $result['recomputed']['subjects'][] = $recomputed;

            $stored = $storedBySubject[$subjectId] ?? [];
            $this->compare("subject {$subjectId}.percentage", $this->nullableFloat($stored['percentage'] ?? null), $recomputed['percentage'], $result['differences']);
            $this->compare("subject {$subjectId}.band_label", $stored['band_label'] ?? null, $recomputed['band_label'], $result['differences']);
            $this->compare("subject {$subjectId}.gpa_point", $this->nullableFloat($stored['gpa_point'] ?? null), $recomputed['gpa_point'], $result['differences']);
            $this->compare("subject {$subjectId}.is_passing", $stored['is_passing'] ?? null, $recomputed['is_passing'], $result['differences']);
        }

        $result['matches'] = $result['differences'] === [];

        return $result;
    }

    /**
     * Recent snapshots, each replayed. Used by Settings -> Grading so the
     * administrator can see that issued results still reproduce.
     *
     * @return list<array<string,mixed>>
     */
    public function recentWithReplay(int $limit = 10): array
    {
        $rows = [];
        foreach ($this->repo->recent($limit) as $row) {
            $row['replay'] = $this->replay($row);
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Every issued calculation for one student, each replayed.
     *
     * @return list<array<string,mixed>>
     */
    public function forStudent(int $studentId): array
    {
        $rows = [];
        foreach ($this->repo->forStudent($studentId) as $row) {
            $row['replay'] = $this->replay($row);
            $rows[] = $row;
        }

        return $rows;
    }

    public function countForStudent(int $studentId): int
    {
        return $this->repo->countForStudent($studentId);
    }

    /**
     * @param array<string,mixed> $report
     * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
     */
    private function inputsFromReport(array $report): array
    {
        $subjects = [];
        $overall = [];

        foreach ((array) ($report['grid'] ?? []) as $subjectId => $examRows) {
            $entries = [];
            foreach ((array) $examRows as $row) {
                $entry = [
                    'score' => $this->nullableFloat($row['score'] ?? null),
                    'max_score' => $this->nullableFloat($row['max_score'] ?? null),
                    'weight' => $this->nullableFloat($row['weight'] ?? null),
                ];
                $entries[] = $entry;
                $overall[] = $entry;
            }
            $subjects[] = ['subject_id' => (int) $subjectId, 'entries' => $entries];
        }

        return [$subjects, $overall];
    }

    /**
     * The same band lookup as AcademicCalculationService::bandFor(), but against
     * the bands stored in the snapshot rather than today's configuration.
     *
     * @param list<array<string,mixed>> $bands
     * @return array{percentage:?float,band_label:?string,gpa_point:?float,is_passing:?bool}
     */
    private function describe(?float $percentage, array $bands): array
    {
        if ($percentage === null) {
            return ['percentage' => null, 'band_label' => null, 'gpa_point' => null, 'is_passing' => null];
        }

        $value = round($percentage, 2);
        foreach ($bands as $band) {
            if ($value >= (float) $band['min'] && $value <= (float) $band['max']) {
                return [
                    'percentage' => $value,
                    'band_label' => (string) $band['label'],
                    'gpa_point' => $band['gpa'] === null ? null : (float) $band['gpa'],
                    'is_passing' => (bool) $band['passing'],
                ];
            }
        }

        return ['percentage' => $value, 'band_label' => null, 'gpa_point' => null, 'is_passing' => null];
    }

    /** @param list<string> $differences */
    private function compare(string $field, mixed $stored, mixed $recomputed, array &$differences): void
    {
        if (is_float($stored) || is_float($recomputed) || (is_numeric($stored) && is_numeric($recomputed))) {
            $a = $stored === null ? null : round((float) $stored, 2);
            $b = $recomputed === null ? null : round((float) $recomputed, 2);
            if ($a !== $b) {
                $differences[] = $field;
            }

            return;
        }

        if ($stored !== $recomputed) {
            $differences[] = $field;
        }
    }

    private function nullableFloat(mixed $value): ?float
    {
        return $value === null || $value === '' || !is_numeric($value) ? null : (float) $value;
    }

    /** @return array<string,mixed> */
    private function decode(string $json): array
    {
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new RuntimeException('snapshot_corrupt');
        }

        return is_array($decoded) ? $decoded : [];
    }
}
