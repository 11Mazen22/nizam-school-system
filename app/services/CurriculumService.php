<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CurriculumRepository;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

/**
 * Nizam -- curriculum planning, coverage and delay.
 *
 * This is the one place that decides what "planned", "taught", "behind" and
 * "approved" mean for a curriculum plan. Screens and portals read these
 * numbers; none of them recompute coverage themselves.
 *
 * The chain is deliberately explicit:
 *   plan (year + grade + subject + term)
 *     -> units (ordered, with a week window)
 *       -> lessons (ordered, with planned periods)
 *         -> records (a lesson, a class, a date, periods taught)
 *
 * Coverage = recorded periods / planned periods, capped at 100 so a lesson
 * taught for extra periods cannot inflate a unit past "complete". A unit is
 * delayed when its week window has closed and its coverage is under 100 --
 * that is a statement about the calendar, not a judgement about a teacher.
 */
final class CurriculumService
{
    public const STATUSES = ['draft', 'approved', 'archived'];
    public const TEACHING_STATUSES = ['approved'];
    public const COVERAGE_TYPES = ['full', 'partial'];
    public const TERMS = [0, 1, 2, 3];
    public const APPROVAL_QUEUE = 'draft';

    public function __construct(
        private readonly CurriculumRepository $repo = new CurriculumRepository(),
    ) {
    }

    /**
     * School-wide picture for the active year.
     *
     * @param array{grade_id?:int|null,subject_id?:int|null,status?:string|null} $filters
     * @return array{rows:list<array<string,mixed>>,summary:array<string,int>,week:int,hasActiveYear:bool}
     */
    public function overview(int $yearId, array $filters = []): array
    {
        $status = $filters['status'] ?? null;
        if ($status !== null && !in_array($status, self::STATUSES, true)) {
            $status = null;
        }

        $rows = $this->repo->allForYear(
            $yearId,
            isset($filters['grade_id']) ? (int) $filters['grade_id'] : null,
            isset($filters['subject_id']) ? (int) $filters['subject_id'] : null,
            $status,
        );

        $week = $this->currentWeek($yearId);
        $coverageSum = 0;
        $coverageCount = 0;
        $approved = 0;
        $delayed = 0;
        $lessons = 0;

        foreach ($rows as $i => $row) {
            $planned = (int) $row['planned_periods'];
            $taught = (int) $row['taught_periods'];
            $percent = $this->percent($taught, $planned);
            $late = $this->isDelayed($row, $week, $percent);

            $rows[$i]['coverage'] = $percent;
            $rows[$i]['taught_periods'] = $taught;
            $rows[$i]['planned_periods'] = $planned;
            $rows[$i]['delayed'] = $late;

            $lessons += (int) $row['lesson_count'];
            if ($row['status'] === 'approved') {
                $approved++;
            }
            if ($late) {
                $delayed++;
            }
            if ($percent !== null) {
                $coverageSum += $percent;
                $coverageCount++;
            }
        }

        return [
            'rows' => $rows,
            'summary' => [
                'plans' => count($rows),
                'approved' => $approved,
                'delayed' => $delayed,
                'lessons' => $lessons,
                'average_coverage' => $coverageCount === 0 ? 0 : (int) round($coverageSum / $coverageCount),
            ],
            'week' => $week,
            'hasActiveYear' => true,
        ];
    }

    /**
     * One plan with its units, lessons, classes and coverage.
     *
     * @return array<string,mixed>
     */
    public function detail(int $planId, int $yearId): array
    {
        $plan = $this->assertPlan($planId, $yearId);
        $week = $this->currentWeek($yearId);

        $units = $this->repo->units($planId);
        $lessons = $this->repo->lessons($planId);
        $assessmentCounts = $this->repo->assessmentCounts($planId);
        $observationCounts = $this->repo->observationCounts($planId);

        $byUnit = [];
        $assessedLessons = 0;
        foreach ($lessons as $lesson) {
            $lesson['assessment_count'] = $assessmentCounts[(int) $lesson['id']] ?? 0;
            $lesson['observation_count'] = $observationCounts[(int) $lesson['id']] ?? 0;
            if ($lesson['assessment_count'] > 0 || $lesson['observation_count'] > 0) {
                $assessedLessons++;
            }
            $byUnit[(int) $lesson['unit_id']][] = $this->decorateLesson($lesson);
        }

        foreach ($units as $i => $unit) {
            $unitLessons = $byUnit[(int) $unit['id']] ?? [];
            $planned = (int) $unit['planned_periods'];
            $taught = (int) $unit['taught_periods'];
            $percent = $this->percent($taught, $planned);

            $units[$i]['lessons'] = $unitLessons;
            $units[$i]['coverage'] = $percent;
            $units[$i]['delayed'] = $this->isDelayed($unit, $week, $percent);
        }

        $plan['coverage'] = $this->percent((int) $plan['taught_periods'], (int) $plan['planned_periods']);
        $plan['delayed'] = $this->isDelayed($plan, $week, $plan['coverage']);

        $lessonCount = count($lessons);
        $plan['assessed_lessons'] = $assessedLessons;
        $plan['lesson_count'] = $lessonCount;
        $plan['alignment'] = $lessonCount === 0
            ? null
            : (int) round(($assessedLessons / $lessonCount) * 100);

        return [
            'plan' => $plan,
            'reviews' => $this->repo->reviewsFor($planId),
            'units' => $units,
            'classes' => $this->repo->classesFor($yearId, (int) $plan['grade_id']),
            'week' => $week,
            'canRecord' => in_array($plan['status'], self::TEACHING_STATUSES, true),
        ];
    }

    /**
     * Add a review to an approved plan: what worked, what will change.
     */
    public function addReview(int $planId, int $yearId, array $input, ?int $actorId): int
    {
        $plan = $this->assertPlan($planId, $yearId);
        if ($plan['status'] !== 'approved') {
            throw new RuntimeException('plan_not_approved');
        }

        $date = trim((string) ($input['review_date'] ?? ''));
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new RuntimeException('invalid_date');
        }
        if ($date > date('Y-m-d')) {
            throw new RuntimeException('future_date');
        }

        $findingsEn = $this->optionalText($input['findings_en'] ?? '', 4000);
        $findingsAr = $this->optionalText($input['findings_ar'] ?? '', 4000);
        if ($findingsEn === null && $findingsAr === null) {
            throw new RuntimeException('review_findings');
        }

        return $this->repo->createReview([
            'plan' => $planId,
            'year' => $yearId,
            'review_date' => $date,
            'findings_en' => $findingsEn,
            'findings_ar' => $findingsAr,
            'actions_en' => $this->optionalText($input['actions_en'] ?? '', 4000),
            'actions_ar' => $this->optionalText($input['actions_ar'] ?? '', 4000),
            'created_by' => $actorId,
        ]);
    }

    /**
     * Complete a review once: the coverage at that moment is frozen with it.
     */
    public function completeReview(int $planId, int $reviewId, int $yearId, ?int $actorId): void
    {
        $this->assertPlan($planId, $yearId);
        $review = $this->repo->findReview($reviewId);
        if ($review === null || (int) $review['plan_id'] !== $planId) {
            throw new RuntimeException('review_not_found');
        }
        if ($review['status'] === 'completed') {
            throw new RuntimeException('review_completed');
        }

        $coverage = (int) $this->detail($planId, $yearId)['plan']['coverage'];
        $this->repo->completeReview($reviewId, $coverage, $actorId);
    }

    private function optionalText(mixed $value, int $limit): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, $limit);
    }

    /**
     * @return array<string,mixed>
     */
    public function assertPlan(int $planId, int $yearId): array
    {
        $plan = $this->repo->find($planId);
        if ($plan === null || (int) $plan['academic_year_id'] !== $yearId) {
            throw new RuntimeException('plan_not_found');
        }

        return $plan;
    }

    public function createPlan(int $yearId, int $gradeId, int $subjectId, int $termNo, ?string $title, ?int $userId): int
    {
        if (!in_array($termNo, self::TERMS, true)) {
            throw new RuntimeException('invalid_term');
        }

        $title = $title === null ? null : trim($title);
        if ($title === '') {
            $title = null;
        }
        if ($title !== null && mb_strlen($title) > 190) {
            throw new RuntimeException('invalid_title');
        }

        try {
            return $this->repo->createPlan($yearId, $gradeId, $subjectId, $termNo, $title, $userId);
        } catch (PDOException $e) {
            if ($this->isDuplicate($e)) {
                throw new RuntimeException('duplicate_plan');
            }
            throw $e;
        }
    }

    public function renamePlan(int $planId, int $yearId, ?string $title): void
    {
        $this->assertPlan($planId, $yearId);
        $title = $title === null ? null : trim($title);
        if ($title === '') {
            $title = null;
        }
        if ($title !== null && mb_strlen($title) > 190) {
            throw new RuntimeException('invalid_title');
        }

        $this->repo->updateTitle($planId, $title);
    }

    /**
     * Approving is what makes a plan teachable. An empty plan cannot be
     * approved: "approved" means the school committed to a real sequence.
     */
    public function approve(int $planId, int $yearId, ?int $userId): void
    {
        $plan = $this->assertPlan($planId, $yearId);
        if ($plan['status'] === 'approved') {
            throw new RuntimeException('already_approved');
        }
        if ($plan['status'] === 'archived') {
            throw new RuntimeException('archived_plan');
        }
        if ((int) $plan['unit_count'] === 0 || (int) $plan['lesson_count'] === 0) {
            throw new RuntimeException('empty_plan');
        }

        $this->repo->setStatus($planId, 'approved', $userId);
    }

    public function archive(int $planId, int $yearId): void
    {
        $plan = $this->assertPlan($planId, $yearId);
        if ($plan['status'] !== 'approved') {
            throw new RuntimeException('not_approved');
        }

        $this->repo->setStatus($planId, 'archived', null);
    }

    public function addUnit(int $planId, int $yearId, string $titleEn, ?string $titleAr, ?string $objectives, ?string $competencies, int $plannedPeriods, ?int $startWeek, ?int $endWeek): int
    {
        $plan = $this->assertPlan($planId, $yearId);
        if ($plan['status'] === 'archived') {
            throw new RuntimeException('archived_plan');
        }

        $titleEn = trim($titleEn);
        if ($titleEn === '' || mb_strlen($titleEn) > 190) {
            throw new RuntimeException('invalid_unit_title');
        }
        $titleAr = $titleAr === null ? null : trim($titleAr);
        if ($titleAr === '') {
            $titleAr = null;
        }
        if ($titleAr !== null && mb_strlen($titleAr) > 190) {
            throw new RuntimeException('invalid_unit_title');
        }
        if ($plannedPeriods < 0 || $plannedPeriods > 60) {
            throw new RuntimeException('invalid_periods');
        }
        if ($startWeek !== null && ($startWeek < 1 || $startWeek > 40)) {
            throw new RuntimeException('invalid_week');
        }
        if ($endWeek !== null && ($endWeek < 1 || $endWeek > 40)) {
            throw new RuntimeException('invalid_week');
        }
        if ($startWeek !== null && $endWeek !== null && $endWeek < $startWeek) {
            throw new RuntimeException('invalid_week_range');
        }

        $sequence = $this->repo->nextUnitSequence($planId);

        return $this->repo->addUnit(
            $planId,
            $sequence,
            $titleEn,
            $titleAr,
            $this->cleanText($objectives, 2000),
            $this->cleanText($competencies, 500),
            $plannedPeriods,
            $startWeek,
            $endWeek,
        );
    }

    public function addLesson(int $planId, int $yearId, int $unitId, string $title, ?string $objectives, ?string $resources, int $plannedPeriods): int
    {
        $plan = $this->assertPlan($planId, $yearId);
        if ($plan['status'] === 'archived') {
            throw new RuntimeException('archived_plan');
        }

        $unit = $this->repo->unit($unitId);
        if ($unit === null || (int) $unit['plan_id'] !== $planId) {
            throw new RuntimeException('unit_not_found');
        }

        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 190) {
            throw new RuntimeException('invalid_lesson_title');
        }
        if ($plannedPeriods < 1 || $plannedPeriods > 20) {
            throw new RuntimeException('invalid_periods');
        }

        return $this->repo->addLesson(
            $unitId,
            $this->repo->nextLessonSequence($unitId),
            $title,
            $this->cleanText($objectives, 2000),
            $this->cleanText($resources, 500),
            $plannedPeriods,
        );
    }

    /**
     * Record that a lesson happened, for one class, on one date.
     *
     * Rules: the plan must be approved; the class must belong to this year and
     * this plan's grade; the date cannot be in the future; and the same
     * lesson/class/date cannot be recorded twice.
     */
    public function recordTeaching(int $planId, int $yearId, int $lessonId, int $classId, string $taughtOn, int $periods, string $coverage, ?string $notes, ?int $userId): int
    {
        $plan = $this->assertPlan($planId, $yearId);
        if (!in_array($plan['status'], self::TEACHING_STATUSES, true)) {
            throw new RuntimeException('plan_not_approved');
        }

        $lesson = $this->repo->lessonWithPlan($lessonId);
        if ($lesson === null || (int) $lesson['plan_id'] !== $planId) {
            throw new RuntimeException('lesson_not_found');
        }

        $class = $this->repo->classRow($classId);
        if ($class === null
            || (int) $class['academic_year_id'] !== $yearId
            || (int) $class['grade_id'] !== (int) $plan['grade_id']) {
            throw new RuntimeException('class_not_in_grade');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $taughtOn);
        if ($date === false || $date->format('Y-m-d') !== $taughtOn) {
            throw new RuntimeException('invalid_date');
        }
        if ($date > new DateTimeImmutable('today')) {
            throw new RuntimeException('future_date');
        }

        if ($periods < 1 || $periods > 8) {
            throw new RuntimeException('invalid_periods');
        }
        if (!in_array($coverage, self::COVERAGE_TYPES, true)) {
            throw new RuntimeException('invalid_coverage');
        }

        try {
            return $this->repo->recordTeaching(
                $lessonId,
                $classId,
                $taughtOn,
                $periods,
                $coverage,
                $this->cleanText($notes, 500),
                $userId,
            );
        } catch (PDOException $e) {
            if ($this->isDuplicate($e)) {
                throw new RuntimeException('duplicate_record');
            }
            throw $e;
        }
    }

    /** @return list<array<string,mixed>> */
    public function recordsForLesson(int $lessonId): array
    {
        return $this->repo->recordsForLesson($lessonId);
    }

    public function percent(int $taught, int $planned): ?int
    {
        if ($planned <= 0) {
            return null;
        }

        return (int) min(100, round(($taught / $planned) * 100));
    }

    /** The school week number, or 0 before the year starts. */
    public function currentWeek(int $yearId): int
    {
        $year = $this->repo->yearWindow($yearId);
        $start = $year['start_date'] ?? null;
        if ($start === null || $start === '') {
            return 0;
        }

        try {
            $startDate = new DateTimeImmutable(substr((string) $start, 0, 10));
        } catch (\Exception) {
            return 0;
        }

        $today = new DateTimeImmutable('today');
        if ($today < $startDate) {
            return 0;
        }

        $days = (int) $startDate->diff($today)->days;

        return max(1, intdiv($days, 7) + 1);
    }

    /** @param array<string,mixed> $row */
    private function isDelayed(array $row, int $week, ?int $percent): bool
    {
        $end = $row['last_end_week'] ?? $row['end_week'] ?? null;
        if ($end === null || $week === 0) {
            return false;
        }
        if ($percent === null) {
            return false;
        }

        return (int) $end < $week && $percent < 100;
    }

    /** @param array<string,mixed> $lesson */
    private function decorateLesson(array $lesson): array
    {
        $lesson['coverage'] = $this->percent((int) $lesson['taught_periods'], (int) $lesson['planned_periods']);

        return $lesson;
    }

    private function cleanText(?string $value, int $max): ?string
    {
        $value = $value === null ? null : trim($value);
        if ($value === null || $value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }

    private function isDuplicate(PDOException $e): bool
    {
        return in_array((string) $e->getCode(), ['23000', '23505'], true);
    }
}
