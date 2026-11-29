<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BaccalaureateReadinessRepository;
use RuntimeException;

/**
 * Nizam -- Baccalaureate readiness engine.
 *
 * Answers one question the school must be able to defend: "is this student
 * actually completing the year work the Baccalaureate requires, and if not,
 * exactly which requirement is short?"
 *
 * Two rules shape the whole engine:
 *
 *  1. The requirements are the six components the versioned policy package
 *     weights. Nothing here invents a requirement and nothing here duplicates
 *     a weight. Adding or reweighting a component in `academic-rules.json` is
 *     enough for the screen, the roster and the printed report to follow.
 *  2. Completion is completion, not a mark. A student with no record for four
 *     weekly assessments has *missing work*, not four zeroes, and a recorded
 *     outcome (scored, absent, excused, missing, exempt) is still evidence
 *     that the assessment happened. The behaviour-and-attendance component is
 *     the one place where a recorded absence lowers the share, because
 *     attendance is exactly what that component measures. An unscheduled
 *     requirement is reported as pending instead of 0%.
 */
final class BaccalaureateReadinessService
{
    /**
     * Component key => where the evidence lives.
     *
     * These are the components this platform can measure from records the
     * school already writes. A weighted component with no source here is
     * surfaced as a policy gap (never silently ignored, never guessed).
     */
    private const COMPONENT_SOURCES = [
        'project' => ['kind' => 'project'],
        'weekly_assessment' => ['kind' => 'assessment', 'type' => 'weekly'],
        'homework_classwork' => ['kind' => 'homework_classwork'],
        'behavior_attendance' => ['kind' => 'attendance'],
        'first_monthly_assessment' => ['kind' => 'monthly', 'wave' => 0],
        'second_monthly_assessment' => ['kind' => 'monthly', 'wave' => 1],
    ];

    /** Reading order on screen; matches Article 8 order, not JSON key order. */
    private const COMPONENT_ORDER = [
        'project',
        'weekly_assessment',
        'homework_classwork',
        'behavior_attendance',
        'first_monthly_assessment',
        'second_monthly_assessment',
    ];

    public const STATUS_MET = 'met';
    public const STATUS_SHORT = 'short';
    public const STATUS_NOT_SCHEDULED = 'not_scheduled';

    public const ELIGIBLE = 'eligible';
    public const NOT_ELIGIBLE = 'not_eligible';
    public const PENDING = 'pending';
    public const NOT_APPLICABLE = 'not_applicable';

    public function __construct(
        private readonly BaccalaureateReadinessRepository $repo = new BaccalaureateReadinessRepository(),
    ) {
    }

    /**
     * Baccalaureate classes for the year, resolved from the class pathway label.
     *
     * @return list<array<string,mixed>>
     */
    public function classes(int $yearId): array
    {
        $out = [];
        foreach ($this->repo->classesForYear($yearId) as $row) {
            $level = (int) $row['sort_order'];
            // A class in a non-secondary stage is never a Baccalaureate class,
            // even if its label happens to match a pathway. Framework separation
            // is by stage first, label second.
            $stage = strtolower(trim((string) ($row['stage_code'] ?? '')));
            if ($stage !== '' && $stage !== 'secondary') {
                continue;
            }
            $track = AcademicRulesService::trackForPathwayLabel((string) $row['pathway_ar'], $level);
            if ($track !== 'BACCALAUREATE') {
                continue;
            }
            $pathway = AcademicRulesService::pathwayForLabel((string) $row['pathway_ar'], $level);
            $rules = AcademicRulesService::yearWorkRules('BACCALAUREATE', $level);
            $out[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'pathway_ar' => (string) $row['pathway_ar'],
                'pathway_code' => (string) ($pathway['code'] ?? ''),
                'pathway_en' => $pathway === null ? '' : AcademicRulesService::pathwayName($pathway, 'en'),
                'pathway_label_ar' => $pathway === null ? '' : AcademicRulesService::pathwayName($pathway, 'ar'),
                'grade_level' => $level,
                'grade_ar' => (string) $row['grade_ar'],
                'grade_en' => (string) $row['grade_en'],
                'year_work_enabled' => (bool) $rules['enabled'],
                'completion_percent' => (int) $rules['completion_percent'],
                'weights' => $rules['weights'],
                'component_keys' => $this->componentKeys($rules['weights']),
                'unmeasured' => $this->unmeasuredKeys($rules['weights']),
                'policy_source' => (string) ($rules['policy_source'] ?? ''),
                'monthly_grouping' => (string) ($rules['monthly_grouping'] ?? 'calendar_month'),
            ];
        }
        return $out;
    }

    /**
     * Readiness for every actively enrolled student in the selected scope.
     *
     * @return array{
     *   classes:list<array<string,mixed>>,
     *   rows:list<array<string,mixed>>,
     *   summary:array<string,int|float|null>,
     *   policies:list<array<string,mixed>>,
     *   required_percent:int|null
     * }
     */
    public function readiness(int $yearId, ?int $classId = null, string $search = ''): array
    {
        $classes = $this->classes($yearId);
        if ($classId !== null && $classId > 0) {
            $classes = array_values(array_filter($classes, static fn (array $c): bool => $c['id'] === $classId));
        }
        if ($classes === []) {
            return [
                'classes' => [],
                'rows' => [],
                'summary' => $this->emptySummary(),
                'policies' => [],
                'required_percent' => null,
            ];
        }

        $classIds = array_map(static fn (array $c): int => $c['id'], $classes);
        $classById = [];
        foreach ($classes as $class) {
            $classById[$class['id']] = $class;
        }

        $students = $this->repo->enrolledStudents($yearId, $classIds);
        $studentIds = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['student_id'],
            $students
        )));

        $assessmentExpected = $this->repo->assessmentExpectations($yearId, $classIds);
        $homeworkExpected = $this->repo->homeworkExpectations($yearId, $classIds);
        $projectExpected = $this->repo->projectExpectations($yearId, $classIds);
        $monthlyExpected = $this->repo->monthlyWaves($yearId, $classIds);
        $attendanceExpected = $this->repo->attendanceExpectations($yearId, $classIds);

        $assessmentRecorded = $this->repo->assessmentRecords($yearId, $studentIds);
        $homeworkRecorded = $this->repo->homeworkRecords($yearId, $studentIds);
        $projectRecorded = $this->repo->projectRecords($yearId, $studentIds);
        $monthlyRecorded = $this->repo->monthlyRecords($yearId, $studentIds);
        $attendanceRecorded = $this->repo->attendanceRecords(
            $yearId,
            $studentIds,
            AcademicRulesService::attendanceRules()['attended_statuses']
        );
        $subjectExpected = $this->repo->weeklyMonthlyExpectations($yearId, $classIds);
        $subjectRecorded = $this->repo->weeklyMonthlyRecords($yearId, $studentIds);
        $policy = AcademicRulesService::eligibilityPolicy();

        $needle = $search === '' ? '' : searchText($search);

        $rows = [];
        foreach ($students as $student) {
            if ($needle !== ''
                && !str_contains(searchText((string) $student['full_name']), $needle)
                && !str_contains(searchText((string) $student['student_code']), $needle)) {
                continue;
            }
            $studentId = (int) $student['student_id'];
            $class = $classById[(int) $student['class_id']] ?? null;
            if ($class === null) {
                continue;
            }

            $components = $this->buildComponents(
                (int) $student['class_id'],
                $studentId,
                $assessmentExpected,
                $homeworkExpected,
                $projectExpected,
                $monthlyExpected,
                $attendanceExpected,
                $assessmentRecorded,
                $homeworkRecorded,
                $projectRecorded,
                $monthlyRecorded,
                $attendanceRecorded,
                $class['component_keys'],
                (int) $class['completion_percent'],
                (bool) $class['year_work_enabled'],
                $class['unmeasured'] !== [],
                $policy['counted_statuses']
            );

            // The examination-eligibility condition is statutory and separate
            // from the year-work mark: Decision 150/2026 requires 60% of the
            // weekly and monthly assessments of *each* subject, not 60% of
            // every weighted mark component. `gate_scope` keeps the second
            // reading of the article available without pretending it is the
            // only one.
            $statutory = $this->subjectEligibility(
                (int) $student['class_id'],
                $studentId,
                $subjectExpected,
                $subjectRecorded,
                (int) $class['completion_percent'],
                (bool) $class['year_work_enabled'],
                $policy['counted_statuses']
            );
            $yearWorkPercent = $this->weightedCompletion($components['components'], $class['weights']);
            $gate = $this->gateStatus(
                (string) $policy['gate_scope'],
                $statutory['status'],
                $yearWorkPercent,
                (int) $class['completion_percent'],
                (bool) $class['year_work_enabled']
            );

            $rows[] = [
                'student_id' => $studentId,
                'full_name' => (string) $student['full_name'],
                'student_code' => (string) $student['student_code'],
                'class_id' => (int) $student['class_id'],
                'class_name' => (string) $class['name'],
                'grade_level' => (int) $class['grade_level'],
                'grade_ar' => (string) $class['grade_ar'],
                'grade_en' => (string) $class['grade_en'],
                'pathway_code' => (string) $class['pathway_code'],
                'pathway_ar' => (string) $class['pathway_label_ar'],
                'pathway_en' => (string) $class['pathway_en'],
                'class_pathway' => (string) $class['pathway_ar'],
                'component_keys' => $class['component_keys'],
                'completion_percent' => (int) $class['completion_percent'],
                'year_work_enabled' => (bool) $class['year_work_enabled'],
                'components' => $components['components'],
                'eligibility' => $gate,
                'statutory_eligibility' => $statutory['status'],
                'gate_scope' => $policy['gate_scope'],
                'year_work_percent' => $yearWorkPercent,
                'year_work_eligibility' => $components['eligibility'],
                'missing' => $components['missing'],
                'met_count' => $components['met_count'],
                'scheduled_count' => $components['scheduled_count'],
                'lowest_percent' => $components['lowest_percent'],
                'subject_eligibility' => $statutory['subjects'],
                'subject_met_count' => $statutory['met'],
                'subject_scheduled_count' => $statutory['scheduled'],
                'subject_lowest_percent' => $statutory['lowest_percent'],
                'subject_short' => $statutory['short'],
                'subject_required_percent' => $statutory['rule_percent'],
            ];
        }

        return [
            'classes' => $classes,
            'rows' => $rows,
            'summary' => $this->summarise($rows),
            'policies' => $this->policies($classes),
            'required_percent' => $this->sharedRequiredPercent($classes),
        ];
    }

    /**
     * One student, fully explained.
     *
     * @return array<string,mixed>
     */
    public function student(int $studentId, int $yearId): array
    {
        $context = $this->repo->enrollmentContext($studentId, $yearId);
        if ($context === null) {
            throw new RuntimeException('enrollment_not_found');
        }
        $level = (int) $context['sort_order'];
        $track = AcademicRulesService::trackForEnrollment($studentId, $yearId, $level);
        $pathway = AcademicRulesService::pathwayForLabel((string) $context['pathway_ar'], $level);
        $classId = (int) $context['class_id'];
        $rules = AcademicRulesService::yearWorkRules($track, $level);

        $assessmentExpected = $this->repo->assessmentExpectations($yearId, [$classId]);
        $homeworkExpected = $this->repo->homeworkExpectations($yearId, [$classId]);
        $projectExpected = $this->repo->projectExpectations($yearId, [$classId]);
        $monthlyExpected = $this->repo->monthlyWaves($yearId, [$classId]);
        $attendanceExpected = $this->repo->attendanceExpectations($yearId, [$classId]);
        $assessmentRecorded = $this->repo->assessmentRecords($yearId, [$studentId]);
        $homeworkRecorded = $this->repo->homeworkRecords($yearId, [$studentId]);
        $projectRecorded = $this->repo->projectRecords($yearId, [$studentId]);
        $monthlyRecorded = $this->repo->monthlyRecords($yearId, [$studentId]);
        $attendanceRecorded = $this->repo->attendanceRecords(
            $yearId,
            [$studentId],
            AcademicRulesService::attendanceRules()['attended_statuses']
        );
        $policy = AcademicRulesService::eligibilityPolicy();
        $statutory = $this->subjectEligibility(
            $classId,
            $studentId,
            $this->repo->weeklyMonthlyExpectations($yearId, [$classId]),
            $this->repo->weeklyMonthlyRecords($yearId, [$studentId]),
            (int) $rules['completion_percent'],
            (bool) $rules['enabled'],
            $policy['counted_statuses']
        );

        $componentKeys = $this->componentKeys($rules['weights']);
        $unmeasured = $this->unmeasuredKeys($rules['weights']);

        $built = $this->buildComponents(
            $classId,
            $studentId,
            $assessmentExpected,
            $homeworkExpected,
            $projectExpected,
            $monthlyExpected,
            $attendanceExpected,
            $assessmentRecorded,
            $homeworkRecorded,
            $projectRecorded,
            $monthlyRecorded,
            $attendanceRecorded,
            $componentKeys,
            (int) $rules['completion_percent'],
            (bool) $rules['enabled'],
            $unmeasured !== [],
            $policy['counted_statuses']
        );

        $yearWorkPercent = $this->weightedCompletion($built['components'], $rules['weights']);
        $gate = $this->gateStatus(
            (string) $policy['gate_scope'],
            $statutory['status'],
            $yearWorkPercent,
            (int) $rules['completion_percent'],
            (bool) $rules['enabled']
        );

        $assessments = $this->repo->studentAssessments($studentId, $yearId);

        return [
            'student_id' => $studentId,
            'class_id' => $classId,
            'class_name' => (string) $context['class_name'],
            'class_pathway' => (string) $context['pathway_ar'],
            'grade_level' => $level,
            'grade_ar' => (string) $context['grade_ar'],
            'grade_en' => (string) $context['grade_en'],
            'track' => $track,
            'track_name_ar' => AcademicRulesService::trackName($track, 'ar'),
            'track_name_en' => AcademicRulesService::trackName($track, 'en'),
            'framework' => AcademicRulesService::frameworkForTrack($track),
            'framework_name_ar' => AcademicRulesService::frameworkName(AcademicRulesService::frameworkForTrack($track), 'ar'),
            'framework_name_en' => AcademicRulesService::frameworkName(AcademicRulesService::frameworkForTrack($track), 'en'),
            'is_baccalaureate' => AcademicRulesService::isBaccalaureateFramework(AcademicRulesService::frameworkForTrack($track)),
            'pathway_code' => (string) ($pathway['code'] ?? ''),
            'pathway_ar' => $pathway === null ? '' : AcademicRulesService::pathwayName($pathway, 'ar'),
            'pathway_en' => $pathway === null ? '' : AcademicRulesService::pathwayName($pathway, 'en'),
            'pathway_options_ar' => $pathway === null ? [] : array_values((array) ($pathway['options_ar'] ?? [])),
            'pathway_options_en' => $pathway === null ? [] : array_values((array) ($pathway['options_en'] ?? [])),
            'rules' => $rules,
            'year_work_enabled' => (bool) $rules['enabled'],
            'component_keys' => $componentKeys,
            'unmeasured' => $unmeasured,
            'components' => $built['components'],
            'eligibility' => $gate,
            'statutory_eligibility' => $statutory['status'],
            'gate_scope' => $policy['gate_scope'],
            'year_work_percent' => $yearWorkPercent,
            'year_work_eligibility' => $built['eligibility'],
            'missing' => $built['missing'],
            'met_count' => $built['met_count'],
            'scheduled_count' => $built['scheduled_count'],
            'lowest_percent' => $built['lowest_percent'],
            'subject_eligibility' => $statutory['subjects'],
            'subject_met_count' => $statutory['met'],
            'subject_scheduled_count' => $statutory['scheduled'],
            'subject_lowest_percent' => $statutory['lowest_percent'],
            'subject_short' => $statutory['short'],
            'subject_required_percent' => $statutory['rule_percent'],
            'subjects' => $this->subjectBreakdown($classId, $yearId, $assessments),
            'assessments' => $assessments,
            'final_result' => $this->finalResult($studentId, $yearId),
            // Article 10 facts, derived only from approved cases. The readiness
            // explanation states them; it never turns an excused row into a
            // completed requirement on its own.
            'article10' => (new BaccalaureateExceptionService())->summary($studentId, $yearId),
        ];
    }

    /**
     * The recorded certificate total: one mark per subject, summed.
     *
     * Decision 150/2026 sets each Baccalaureate subject at 100 marks and the
     * final total at 600, and requires the selected attempt per subject. This
     * summary does not fabricate the parts it has no sitting for: it sums the
     * subjects that actually carry a recorded mark and reports the maximum
     * those sittings can produce, so a partial year reads as partial rather
     * than as a zero. It is a recorded total, never a pass/fail decision.
     *
     * @return array{subjects:list<array<string,mixed>>,subject_count:int,total:float,max_total:float,percent:?float,complete:bool,policy_source:string}
     */
    private function finalResult(int $studentId, int $yearId): array
    {
        $policy = (array) (AcademicRulesService::config()['final_result'] ?? []);
        $scope = (string) ($policy['attempt_scope'] ?? 'same_year');
        $rule = (new ExamRetakeService())->rule();
        $marks = $this->repo->highestSubjectMarks($studentId, $yearId, $scope, $rule);
        $required = (int) ($policy['subject_count'] ?? 6);

        $total = 0.0;
        $max = 0.0;
        foreach ($marks as $mark) {
            $total += (float) $mark['score'];
            $max += (float) $mark['max_score'];
        }

        return [
            'subjects' => $marks,
            'subject_count' => count($marks),
            'total' => round($total, 2),
            'max_total' => round($max, 2),
            'percent' => $max > 0 ? round($total / $max * 100, 1) : null,
            'required' => $required,
            'complete' => count($marks) >= $required,
            'attempt_scope' => $scope,
            'policy_source' => (string) ($policy['policy_source'] ?? ''),
        ];
    }

    /**
     * The statutory first-examination condition, evaluated per subject.
     *
     * Decision 150/2026 (published in Al-Waqa'i' al-Misriyya issue 228 on
     * 15 October 2026) makes the first sitting conditional, from 2026/2027, on
     * completing 60% of the weekly and monthly assessments *of each subject*.
     * That is a completion condition, not a mark. What counts as completed is
     * the policy's `counted_statuses` (scored work by default): an absence, an
     * excuse, a missing paper or an exemption is evidence, but it is not
     * performance, so it is displayed and not counted. A zero mark is a scored
     * paper and therefore does count. Cancelled assessments are excluded from
     * the denominator entirely and never scheduled as zero.
     *
     * @param array<int,array<int,array<string,mixed>>> $expected class => subject => row
     * @param array<int,array<int,array<string,int>>>    $recorded student => subject => status => count
     * @param list<string>                               $countedStatuses
     * @return array{status:string,subjects:list<array<string,mixed>>,met:int,scheduled:int,lowest_percent:?int,short:list<string>,rule_percent:int}
     */
    private function subjectEligibility(
        int $classId,
        int $studentId,
        array $expected,
        array $recorded,
        int $requiredPercent,
        bool $enabled,
        array $countedStatuses
    ): array {
        $empty = [
            'status' => self::NOT_APPLICABLE,
            'subjects' => [],
            'met' => 0,
            'scheduled' => 0,
            'lowest_percent' => null,
            'short' => [],
            'rule_percent' => $requiredPercent,
        ];
        if (!$enabled) {
            return $empty;
        }

        $subjects = [];
        $met = 0;
        $scheduled = 0;
        $lowest = null;
        $short = [];

        foreach ((array) ($expected[$classId] ?? []) as $subjectId => $row) {
            $total = (int) ($row['total'] ?? 0);
            if ($total <= 0) {
                continue;
            }
            $got = min($this->countStatuses((array) ($recorded[$studentId][$subjectId] ?? []), $countedStatuses), $total);
            // 60% of 3 assessments is 1.8, and a learner cannot sit two thirds
            // of a paper: the requirement rounds up to whole assessments.
            $required = (int) ceil($total * $requiredPercent / 100);
            $percent = (int) round($got / $total * 100);
            $ok = $got >= $required;

            $scheduled++;
            if ($ok) {
                $met++;
            } else {
                $short[] = (string) ($row['name_ar'] ?? '');
            }
            $lowest = $lowest === null ? $percent : min($lowest, $percent);
            $subjects[] = [
                'subject_id' => (int) $subjectId,
                'name_ar' => (string) ($row['name_ar'] ?? ''),
                'name_en' => (string) ($row['name_en'] ?? ''),
                'weekly' => (int) ($row['weekly'] ?? 0),
                'monthly' => (int) ($row['monthly'] ?? 0),
                'expected' => $total,
                'recorded' => $got,
                'required' => $required,
                'percent' => $percent,
                'met' => $ok,
            ];
        }

        // Short subjects first: the screen exists to show what to fix.
        usort($subjects, static fn (array $a, array $b): int => [$a['met'], $a['percent']] <=> [$b['met'], $b['percent']]);

        return [
            'status' => $scheduled === 0
                ? self::PENDING
                : ($met < $scheduled ? self::NOT_ELIGIBLE : self::ELIGIBLE),
            'subjects' => $subjects,
            'met' => $met,
            'scheduled' => $scheduled,
            'lowest_percent' => $lowest,
            'short' => $short,
            'rule_percent' => $requiredPercent,
        ];
    }

    /**
     * Weighted component keys this platform measures, in reading order.
     *
     * A component the package does not weight is not a requirement: the
     * school has not asked for it, so requiring it would be inventing policy.
     *
     * @param array<string,int> $weights
     * @return list<string>
     */
    private function componentKeys(array $weights): array
    {
        $keys = [];
        foreach (self::COMPONENT_ORDER as $key) {
            if ((int) ($weights[$key] ?? 0) > 0) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    /**
     * Weighted components the policy asks for but this platform cannot measure.
     *
     * @param array<string,int> $weights
     * @return list<string>
     */
    private function unmeasuredKeys(array $weights): array
    {
        $out = [];
        foreach ($weights as $key => $weight) {
            if ((int) $weight > 0 && !isset(self::COMPONENT_SOURCES[$key])) {
                $out[] = (string) $key;
            }
        }
        return $out;
    }

    /**
     * @param array<int,array<string,int>> $assessmentExpected
     * @param array<int,int>               $homeworkExpected
     * @param array<int,int>               $projectExpected
     * @param array<int,array<string,int>> $monthlyExpected
     * @param array<int,int>               $attendanceExpected
     * @param array<int,array<string,array<string,int>>> $assessmentRecorded
     * @param array<int,int>               $homeworkRecorded
     * @param array<int,int>               $projectRecorded
     * @param array<int,array<string,array<string,int>>> $monthlyRecorded
     * @param array<int,int>               $attendanceRecorded
     * @param list<string>                 $componentKeys
     * @param list<string>                 $countedStatuses
     * @return array{components:array<string,array<string,mixed>>,eligibility:string,missing:list<string>,met_count:int,scheduled_count:int,lowest_percent:?int}
     */
    private function buildComponents(
        int $classId,
        int $studentId,
        array $assessmentExpected,
        array $homeworkExpected,
        array $projectExpected,
        array $monthlyExpected,
        array $attendanceExpected,
        array $assessmentRecorded,
        array $homeworkRecorded,
        array $projectRecorded,
        array $monthlyRecorded,
        array $attendanceRecorded,
        array $componentKeys,
        int $requiredPercent,
        bool $enabled,
        bool $hasUnmeasured,
        array $countedStatuses
    ): array {
        if (!$enabled) {
            return [
                'components' => [],
                'eligibility' => self::NOT_APPLICABLE,
                'missing' => [],
                'met_count' => 0,
                'scheduled_count' => 0,
                'lowest_percent' => null,
            ];
        }

        $components = [];
        $missing = [];
        $met = 0;
        $scheduled = 0;
        $lowest = null;
        $unscheduled = false;

        foreach ($componentKeys as $key) {
            $source = self::COMPONENT_SOURCES[$key];
            [$expected, $recorded] = match ($source['kind']) {
                'assessment' => [
                    (int) ($assessmentExpected[$classId][$source['type']] ?? 0),
                    $this->countStatuses((array) ($assessmentRecorded[$studentId][$source['type']] ?? []), $countedStatuses),
                ],
                'homework_classwork' => [
                    (int) ($homeworkExpected[$classId] ?? 0)
                        + (int) ($assessmentExpected[$classId]['classroom'] ?? 0),
                    (int) ($homeworkRecorded[$studentId] ?? 0)
                        + $this->countStatuses((array) ($assessmentRecorded[$studentId]['classroom'] ?? []), $countedStatuses),
                ],
                'attendance' => [
                    (int) ($attendanceExpected[$classId] ?? 0),
                    (int) ($attendanceRecorded[$studentId] ?? 0),
                ],
                'monthly' => $this->monthlyComponent(
                    (int) $source['wave'],
                    $classId,
                    $studentId,
                    $monthlyExpected,
                    $monthlyRecorded,
                    $countedStatuses
                ),
                default => [
                    (int) ($projectExpected[$classId] ?? 0),
                    (int) ($projectRecorded[$studentId] ?? 0),
                ],
            };

            // A student can never be recorded for more than the class was set,
            // so clamp instead of showing a 120% completion figure.
            $recorded = min($recorded, $expected);

            if ($expected === 0) {
                $components[$key] = [
                    'expected' => 0,
                    'recorded' => 0,
                    'percent' => null,
                    'status' => self::STATUS_NOT_SCHEDULED,
                ];
                $unscheduled = true;
                continue;
            }

            $scheduled++;
            $percent = (int) round($recorded / $expected * 100);
            $status = $percent >= $requiredPercent ? self::STATUS_MET : self::STATUS_SHORT;
            if ($status === self::STATUS_MET) {
                $met++;
            } else {
                $missing[] = $key;
            }
            $lowest = $lowest === null ? $percent : min($lowest, $percent);

            $components[$key] = [
                'expected' => $expected,
                'recorded' => $recorded,
                'percent' => $percent,
                'status' => $status,
            ];
        }

        // A known shortfall always wins over an unknown one: "not eligible" is
        // more useful than "pending" when a scheduled requirement is already
        // below the threshold. Pending is reserved for "the evidence does not
        // exist yet", which is not a failure.
        $eligibility = match (true) {
            $hasUnmeasured => self::PENDING,
            $scheduled === 0 => self::PENDING,
            $met < $scheduled => self::NOT_ELIGIBLE,
            $unscheduled => self::PENDING,
            default => self::ELIGIBLE,
        };

        return [
            'components' => $components,
            'eligibility' => $eligibility,
            'missing' => $missing,
            'met_count' => $met,
            'scheduled_count' => $scheduled,
            'lowest_percent' => $lowest,
        ];
    }

    /**
     * Resolve one of the two monthly waves for a class and student.
     *
     * @param array<int,array<string,int>> $monthlyExpected
     * @param array<int,array<string,array<string,int>>> $monthlyRecorded
     * @param list<string> $countedStatuses
     * @return array{0:int,1:int}
     */
    private function monthlyComponent(
        int $wave,
        int $classId,
        int $studentId,
        array $monthlyExpected,
        array $monthlyRecorded,
        array $countedStatuses
    ): array {
        $months = array_keys($monthlyExpected[$classId] ?? []);
        $month = $months[$wave] ?? null;
        if ($month === null) {
            return [0, 0];
        }
        return [
            (int) $monthlyExpected[$classId][$month],
            $this->countStatuses((array) ($monthlyRecorded[$studentId][$month] ?? []), $countedStatuses),
        ];
    }

    /**
     * Sum the outcomes the policy counts as performance.
     *
     * @param array<string,int> $countsByStatus
     * @param list<string>      $countedStatuses
     */
    private function countStatuses(array $countsByStatus, array $countedStatuses): int
    {
        $total = 0;
        foreach ($countedStatuses as $status) {
            $total += (int) ($countsByStatus[$status] ?? 0);
        }
        return $total;
    }

    /**
     * Completion of the six weighted components, normalised over the weights
     * that are actually scheduled. Used only when the school chooses the
     * all-year-work reading of Article 8.
     *
     * @param array<string,array<string,mixed>> $components
     * @param array<string,int>                 $weights
     */
    private function weightedCompletion(array $components, array $weights): ?int
    {
        $weightSum = 0;
        $acc = 0;
        foreach ($weights as $key => $weight) {
            $component = $components[$key] ?? null;
            if ($component === null || (int) ($component['expected'] ?? 0) === 0) {
                continue;
            }
            $weightSum += (int) $weight;
            $acc += (int) $weight * (int) ($component['percent'] ?? 0);
        }
        return $weightSum === 0 ? null : (int) round($acc / $weightSum);
    }

    /**
     * Apply the school's chosen reading of Article 8.
     *
     * weekly_monthly_per_subject (default): the literal sentence — 60% of each
     * subject's weekly and monthly assessments. all_year_work: the same 60%
     * measured on the weighted six components, for a school that reads
     * "موزعة كالتالي" as defining the condition's scope. Both are visible on
     * screen either way.
     */
    private function gateStatus(
        string $scope,
        string $statutoryStatus,
        ?int $yearWorkPercent,
        int $requiredPercent,
        bool $enabled
    ): string {
        if (!$enabled) {
            return self::NOT_APPLICABLE;
        }
        if ($scope !== 'all_year_work') {
            return $statutoryStatus;
        }
        if ($yearWorkPercent === null) {
            return self::PENDING;
        }
        return $yearWorkPercent >= $requiredPercent ? self::ELIGIBLE : self::NOT_ELIGIBLE;
    }

    /**
     * One entry per distinct grade-level policy in scope.
     *
     * @param list<array<string,mixed>> $classes
     * @return list<array<string,mixed>>
     */
    private function policies(array $classes): array
    {
        $out = [];
        foreach ($classes as $class) {
            $level = (int) $class['grade_level'];
            $out[$level] ??= [
                'grade_level' => $level,
                'grade_ar' => (string) $class['grade_ar'],
                'grade_en' => (string) $class['grade_en'],
                'year_work_enabled' => (bool) $class['year_work_enabled'],
                'completion_percent' => (int) $class['completion_percent'],
                'weights' => $class['weights'],
                'component_keys' => $class['component_keys'],
                'unmeasured' => $class['unmeasured'],
                'policy_source' => $class['policy_source'],
                'monthly_grouping' => $class['monthly_grouping'],
            ];
        }
        ksort($out);
        return array_values($out);
    }

    /**
     * The threshold is shown as a single figure only when every class in the
     * scope uses the same policy. Differing policies are shown per grade.
     *
     * @param list<array<string,mixed>> $classes
     */
    private function sharedRequiredPercent(array $classes): ?int
    {
        $values = [];
        foreach ($classes as $class) {
            if ((bool) $class['year_work_enabled'] === false) {
                continue;
            }
            $values[(int) $class['completion_percent']] = true;
        }
        return count($values) === 1 ? (int) array_key_first($values) : null;
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return array<string,int|float|null>
     */
    private function summarise(array $rows): array
    {
        $counts = [
            self::ELIGIBLE => 0,
            self::NOT_ELIGIBLE => 0,
            self::PENDING => 0,
            self::NOT_APPLICABLE => 0,
        ];
        $total = 0;
        foreach ($rows as $row) {
            $counts[(string) $row['eligibility']]++;
            $total++;
        }
        $certified = $counts[self::ELIGIBLE] + $counts[self::NOT_ELIGIBLE];

        return [
            'total' => $total,
            'eligible' => $counts[self::ELIGIBLE],
            'not_eligible' => $counts[self::NOT_ELIGIBLE],
            'pending' => $counts[self::PENDING],
            'not_applicable' => $counts[self::NOT_APPLICABLE],
            'eligible_percent' => $certified === 0
                ? null
                : round($counts[self::ELIGIBLE] / $certified * 100, 1),
        ];
    }

    /** @return array<string,int|float|null> */
    private function emptySummary(): array
    {
        return [
            'total' => 0,
            'eligible' => 0,
            'not_eligible' => 0,
            'pending' => 0,
            'not_applicable' => 0,
            'eligible_percent' => null,
        ];
    }

    /**
     * Per-subject recorded/expected counts so a class gap points at a subject.
     *
     * @param list<array<string,mixed>> $assessments the student's recorded rows
     * @return list<array<string,mixed>>
     */
    private function subjectBreakdown(int $classId, int $yearId, array $assessments): array
    {
        $subjects = $this->repo->subjectExpectations($classId, $yearId);
        if ($subjects === []) {
            return [];
        }

        $recorded = [];
        $scores = [];
        foreach ($assessments as $row) {
            $subjectId = (int) $row['subject_id'];
            $recorded[$subjectId] = ($recorded[$subjectId] ?? 0) + 1;
            if ($row['status'] === 'scored' && $row['score'] !== null && (float) $row['max_score'] > 0) {
                $scores[$subjectId][] = (float) $row['score'] / (float) $row['max_score'] * 100;
            }
        }

        $out = [];
        foreach ($subjects as $subjectId => $subject) {
            $expected = array_sum($subject['counts']);
            $got = min((int) ($recorded[$subjectId] ?? 0), $expected);
            $out[] = [
                'subject_id' => $subjectId,
                'name_ar' => $subject['name_ar'],
                'name_en' => $subject['name_en'],
                'expected' => $expected,
                'recorded' => $got,
                'percent' => $expected === 0 ? null : (int) round($got / $expected * 100),
                'average_percent' => isset($scores[$subjectId]) && $scores[$subjectId] !== []
                    ? round(array_sum($scores[$subjectId]) / count($scores[$subjectId]), 1)
                    : null,
            ];
        }

        usort($out, static fn (array $a, array $b): int => ($a['percent'] ?? 101) <=> ($b['percent'] ?? 101));
        return $out;
    }
}
