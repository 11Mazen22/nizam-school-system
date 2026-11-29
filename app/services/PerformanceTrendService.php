<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PerformanceTrendRepository;

/**
 * Declining-performance and learning-gap detection (REQ-22.2).
 *
 * The detector never assigns a label to a learner. It reports evidence:
 * "Mathematics fell 24.0 points between 12 Sep and 3 Oct across four scored
 * assessments" and "Science scored below 50% in three of its last four
 * assessments". A teacher reads the actual marks and decides what to do; the
 * intervention module, not this service, records the response.
 *
 * Rules are computed from the school's own recorded assessment results and the
 * thresholds are configuration, not law:
 *
 *   analysis.performance_window          how many recent results to compare (4)
 *   analysis.performance_decline_points  points of drop that count as decline (10)
 *   analysis.performance_gap_percent     a result below this is a gap signal (50)
 *   analysis.performance_min_points      results needed before saying anything (3)
 *
 * The defaults are engineering defaults so a fresh install can detect
 * something; they are not a ministerial threshold, and an administrator can
 * change them through Settings.
 */
final class PerformanceTrendService
{
    public const DEFAULT_WINDOW = 4;
    public const DEFAULT_DECLINE_POINTS = 10;
    public const DEFAULT_GAP_PERCENT = 50;
    public const DEFAULT_MIN_POINTS = 3;

    public function __construct(
        private readonly PerformanceTrendRepository $repo = new PerformanceTrendRepository(),
    ) {
    }

    /** @return array{window:int,decline_points:int,gap_percent:int,min_points:int} */
    public function thresholds(): array
    {
        $window = (int) SettingsService::get('analysis.performance_window', self::DEFAULT_WINDOW);
        $window = max(2, min(12, $window));
        $min = (int) SettingsService::get('analysis.performance_min_points', self::DEFAULT_MIN_POINTS);
        $min = max(2, min($window, $min));

        return [
            'window' => $window,
            'decline_points' => max(1, min(100, (int) SettingsService::get('analysis.performance_decline_points', self::DEFAULT_DECLINE_POINTS))),
            'gap_percent' => max(1, min(100, (int) SettingsService::get('analysis.performance_gap_percent', self::DEFAULT_GAP_PERCENT))),
            'min_points' => $min,
        ];
    }

    /**
     * Measure every subject the student has scored work in. Subjects with too
     * little history are reported as `insufficient` rather than silently
     * treated as stable -- "no evidence" and "no problem" are different facts.
     *
     * @return array{
     *   student_id:int,
     *   year_id:int,
     *   thresholds:array<string,int>,
     *   subjects:list<array<string,mixed>>,
     *   flags:list<array<string,mixed>>,
     *   declining_count:int,
     *   gap_count:int,
     *   evidence_points:int
     * }
     */
    public function detect(int $studentId, int $yearId): array
    {
        $thresholds = $this->thresholds();
        $rows = $this->repo->scoredAssessments($studentId, $yearId);

        $bySubject = [];
        foreach ($rows as $row) {
            $subjectId = (int) $row['subject_id'];
            $max = (float) $row['max_score'];
            if ($max <= 0.0) {
                continue;
            }
            $bySubject[$subjectId]['meta'] = [
                'subject_id' => $subjectId,
                'subject_code' => (string) ($row['subject_code'] ?? ''),
                'subject_en' => (string) ($row['subject_en'] ?? ''),
                'subject_ar' => (string) ($row['subject_ar'] ?? ''),
            ];
            $bySubject[$subjectId]['points'][] = [
                'assessment_id' => (int) $row['assessment_id'],
                'date' => (string) $row['assessment_date'],
                'type' => (string) $row['assessment_type'],
                'title' => (string) ($row['title'] ?? ''),
                'percentage' => round(((float) $row['score']) / $max * 100, 1),
            ];
        }

        $subjects = [];
        $flags = [];
        $declining = 0;
        $gaps = 0;
        $evidencePoints = 0;

        foreach ($bySubject as $subjectId => $bucket) {
            $points = array_slice($bucket['points'], -$thresholds['window']);
            $evidencePoints += count($points);
            $analysis = $this->analyse($points, $thresholds);

            $subject = $bucket['meta'] + [
                'points' => $points,
                'point_count' => count($points),
                'first' => $points[0] ?? null,
                'latest' => $points === [] ? null : $points[count($points) - 1],
                'delta' => $analysis['delta'],
                'trend' => $analysis['trend'],
                'flags' => $analysis['flags'],
            ];

            foreach ($analysis['flags'] as $flag) {
                if ($flag['type'] === 'declining') {
                    $declining++;
                } elseif ($flag['type'] === 'learning_gap') {
                    $gaps++;
                }
                $flags[] = $flag + $bucket['meta'];
            }

            $subjects[] = $subject;
        }

        usort($subjects, static fn (array $a, array $b): int => ($a['delta'] ?? 0) <=> ($b['delta'] ?? 0));

        return [
            'student_id' => $studentId,
            'year_id' => $yearId,
            'thresholds' => $thresholds,
            'subjects' => $subjects,
            'flags' => $flags,
            'declining_count' => $declining,
            'gap_count' => $gaps,
            'evidence_points' => $evidencePoints,
        ];
    }

    /**
     * @param list<array<string,mixed>> $points most recent window, oldest first
     * @param array<string,int> $thresholds
     * @return array{delta:?float,trend:string,flags:list<array<string,mixed>>}
     */
    private function analyse(array $points, array $thresholds): array
    {
        $count = count($points);
        $flags = [];

        if ($count < $thresholds['min_points']) {
            return ['delta' => null, 'trend' => 'insufficient', 'flags' => []];
        }

        $split = max(1, intdiv($count, 2));
        $earlier = array_slice($points, 0, $split);
        $later = array_slice($points, $split);
        if ($later === []) {
            $later = [$points[$count - 1]];
        }

        $earlierAverage = array_sum(array_column($earlier, 'percentage')) / count($earlier);
        $laterAverage = array_sum(array_column($later, 'percentage')) / count($later);
        $delta = round($laterAverage - $earlierAverage, 1);

        $trend = 'stable';
        if ($delta <= -$thresholds['decline_points']) {
            $trend = 'declining';
            $flags[] = [
                'type' => 'declining',
                'delta' => $delta,
                'earlier_average' => round($earlierAverage, 1),
                'later_average' => round($laterAverage, 1),
                'from' => (string) $earlier[0]['date'],
                'to' => (string) $later[count($later) - 1]['date'],
                'point_count' => $count,
            ];
        } elseif ($delta >= $thresholds['decline_points']) {
            $trend = 'improving';
        }

        $below = array_values(array_filter(
            $points,
            static fn (array $point): bool => $point['percentage'] < $thresholds['gap_percent']
        ));
        if (count($below) >= 2) {
            $flags[] = [
                'type' => 'learning_gap',
                'below_count' => count($below),
                'point_count' => $count,
                'below_percent' => $thresholds['gap_percent'],
                'lowest' => min(array_column($below, 'percentage')),
                'from' => (string) $below[0]['date'],
                'to' => (string) $below[count($below) - 1]['date'],
            ];
        }

        return ['delta' => $delta, 'trend' => $trend, 'flags' => $flags];
    }
}
