<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AssessmentRepository;
use App\Repositories\CurriculumRepository;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

/**
 * Nizam -- weekly assessment service.
 *
 * One place that decides what a valid assessment is and what a valid result
 * is, so the screens cannot drift from the rules and no calculation is
 * duplicated in a view. Every method throws RuntimeException carrying one of
 * the ERR_* codes below; the controller turns a code into a translated
 * message, so the service never depends on the active locale.
 */
final class WeeklyAssessmentService
{
    public const TYPES = ['weekly', 'monthly', 'classroom', 'project'];
    public const STATUSES = ['scored', 'absent', 'excused', 'missing', 'exempt'];

    public const ERR_CLASS = 'class';
    public const ERR_SUBJECT = 'subject';
    public const ERR_TYPE = 'type';
    public const ERR_DATE = 'date';
    public const ERR_MAX_SCORE = 'max_score';
    public const ERR_DUPLICATE = 'duplicate';
    public const ERR_STUDENT = 'student';
    public const ERR_STATUS = 'status';
    public const ERR_SCORE_RANGE = 'score_range';
    public const ERR_MAX_BELOW_SCORE = 'max_below_score';
    public const ERR_NOT_FOUND = 'not_found';
    public const ERR_LESSON = 'lesson';
    public const ERR_ALREADY_CANCELLED = 'already_cancelled';
    public const ERR_CANCEL_REASON = 'cancel_reason';
    public const ERR_CANCELLED_SHEET = 'cancelled_sheet';

    private const MAX_MAX_SCORE = 1000.0;

    private AssessmentRepository $repository;
    private CurriculumRepository $curriculum;

    public function __construct(?AssessmentRepository $repository = null, ?CurriculumRepository $curriculum = null)
    {
        $this->repository = $repository ?? new AssessmentRepository();
        $this->curriculum = $curriculum ?? new CurriculumRepository();
    }

    /**
     * Resolve the optional curriculum lesson this assessment covers.
     *
     * A lesson may only be attached when it belongs to the same academic year,
     * the same subject and the class's own grade, and its plan is approved. A
     * mismatch is refused rather than silently dropped: it means the teacher
     * picked a lesson the assessment cannot be measuring.
     */
    private function lessonId(mixed $value, int $yearId, int $classId, int $subjectId): ?int
    {
        $lessonId = (int) ($value ?? 0);
        if ($lessonId <= 0) {
            return null;
        }

        $lesson = $this->curriculum->lessonContext($lessonId);
        $class = $this->repository->classInYear($classId, $yearId);
        $gradeId = $class === null ? 0 : (int) ($class['grade_id'] ?? 0);

        if ($lesson === null
            || (int) $lesson['academic_year_id'] !== $yearId
            || (int) $lesson['subject_id'] !== $subjectId
            || (int) $lesson['grade_id'] !== $gradeId
            || $lesson['status'] !== 'approved') {
            throw new RuntimeException(self::ERR_LESSON);
        }

        return $lessonId;
    }

    /** @return list<array<string,mixed>> */
    public function listForYear(int $yearId, ?int $classId = null, ?int $subjectId = null): array
    {
        return $this->repository->allForYear($yearId, $classId, $subjectId);
    }

    public function classesForYear(int $yearId): array
    {
        return $this->repository->classesForYear($yearId);
    }

    public function subjects(): array
    {
        return $this->repository->subjects();
    }

    /**
     * Record one assessment.
     *
     * @param array<string,mixed> $input
     * @throws RuntimeException one of the ERR_* codes
     */
    public function create(int $yearId, array $input, ?int $userId): int
    {
        $classId = (int) ($input['class_id'] ?? 0);
        if ($classId <= 0 || $this->repository->classInYear($classId, $yearId) === null) {
            throw new RuntimeException(self::ERR_CLASS);
        }

        $subjectId = (int) ($input['subject_id'] ?? 0);
        if ($subjectId <= 0 || !$this->repository->subjectExists($subjectId)) {
            throw new RuntimeException(self::ERR_SUBJECT);
        }

        $lessonId = $this->lessonId($input['curriculum_lesson_id'] ?? null, $yearId, $classId, $subjectId);

        $type = (string) ($input['assessment_type'] ?? 'weekly');
        if (!in_array($type, self::TYPES, true)) {
            throw new RuntimeException(self::ERR_TYPE);
        }

        $date = $this->validDate((string) ($input['assessment_date'] ?? ''));
        if ($date === null) {
            throw new RuntimeException(self::ERR_DATE);
        }

        $maxScore = $this->maxScore($input['max_score'] ?? '');

        // The unique key is the final guard, but checking first lets the
        // screen say "this assessment already exists" instead of surfacing a
        // database error as a generic failure.
        if ($this->repository->slotExists($yearId, $classId, $subjectId, $type, $date)) {
            throw new RuntimeException(self::ERR_DUPLICATE);
        }

        $term = $this->repository->termForDate($yearId, $date);
        $weekNumber = $term === null ? null : $this->weekOfTerm($term['start_date'], $date);

        $teacherId = $this->repository->teacherFor($classId, $subjectId, $yearId);

        try {
            $id = $this->repository->create([
                'academic_year_id'  => $yearId,
                'term_id'           => $term === null ? null : (int) $term['id'],
                'class_id'          => $classId,
                'subject_id'        => $subjectId,
                'curriculum_lesson_id' => $lessonId,
                'teacher_id'        => $teacherId,
                'assessment_type'   => $type,
                'title'             => $this->titleText($input['title'] ?? ''),
                'assessment_date'   => $date,
                'week_number'       => $weekNumber,
                'max_score'         => $maxScore,
                'learning_outcomes' => $this->optionalText($input['learning_outcomes'] ?? ''),
                'notes'             => $this->optionalText($input['notes'] ?? ''),
                'created_by'        => $userId !== null && $userId > 0 ? $userId : null,
            ]);
        } catch (PDOException $e) {
            // 23000 = integrity constraint (the unique slot key). Two
            // simultaneous submissions still end in the same honest message.
            if ($e->getCode() === '23000') {
                throw new RuntimeException(self::ERR_DUPLICATE);
            }
            throw $e;
        }

        $created = $this->repository->find($id);
        ActivityLogger::log('assessment.create', 'assessments', $id, sprintf(
            'Weekly assessment created for %s / %s on %s',
            (string) ($created['class_name'] ?? ''),
            (string) ($created['subject_en'] ?? ''),
            $date
        ), [
            'class' => $classId,
            'subject' => $subjectId,
            'type' => $type,
            'date' => $date,
            'max_score' => $maxScore,
        ]);

        return $id;
    }

    /**
     * Correct an assessment's editable metadata.
     *
     * The slot identity (class, subject, type, date) is deliberately not
     * editable: changing any of them would move results to a different
     * roster or collide with another assessment. A mistaken slot is deleted
     * and recorded again, which the audit trail captures explicitly.
     *
     * @param array<string,mixed> $input
     * @throws RuntimeException one of the ERR_* codes
     */
    public function update(int $id, array $input): array
    {
        $before = $this->repository->find($id);
        if ($before === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }

        $maxScore = $this->maxScore($input['max_score'] ?? '');

        $lessonId = array_key_exists('curriculum_lesson_id', $input)
            ? $this->lessonId(
                $input['curriculum_lesson_id'],
                (int) $before['academic_year_id'],
                (int) $before['class_id'],
                (int) $before['subject_id']
            )
            : ($before['curriculum_lesson_id'] === null ? null : (int) $before['curriculum_lesson_id']);

        $highest = $this->repository->highestScore($id);
        if ($highest !== null && $maxScore < $highest) {
            throw new RuntimeException(self::ERR_MAX_BELOW_SCORE);
        }

        $title = $this->titleText($input['title'] ?? '');
        $outcomes = $this->optionalText($input['learning_outcomes'] ?? '');
        $notes = $this->optionalText($input['notes'] ?? '');

        $changes = [];
        foreach ([
            'max_score' => [(float) $before['max_score'], $maxScore],
            'title' => [$before['title'], $title],
            'learning_outcomes' => [$before['learning_outcomes'], $outcomes],
            'notes' => [$before['notes'], $notes],
            'curriculum_lesson_id' => [$before['curriculum_lesson_id'], $lessonId],
        ] as $field => [$old, $new]) {
            if ($old !== $new) {
                $changes[$field] = ['from' => $old, 'to' => $new];
            }
        }

        if ($changes !== []) {
            $this->repository->updateMeta($id, $title, $maxScore, $outcomes, $notes, $lessonId);
            ActivityLogger::log('assessment.update', 'assessments', $id, sprintf(
                'Assessment corrected for %s / %s on %s',
                (string) $before['class_name'],
                (string) $before['subject_en'],
                (string) $before['assessment_date']
            ), ['changes' => $changes]);
        }

        return $this->sheet($id);
    }

    /**
     * Cancel a scheduled assessment without deleting its record.
     *
     * Decision 150/2026 makes completion the gate for the first sitting, so a
     * cancelled assessment must leave the denominator while the fact that it
     * was scheduled and cancelled stays auditable. Recorded outcomes are kept
     * (they are evidence) and are excluded from completion by the same status
     * filter. The reason is mandatory, like every other destructive change.
     *
     * @throws RuntimeException one of the ERR_* codes
     */
    public function cancel(int $id, string $reason, ?int $actorId): void
    {
        $before = $this->repository->find($id);
        if ($before === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if ((string) ($before['status'] ?? 'scheduled') === 'cancelled') {
            throw new RuntimeException(self::ERR_ALREADY_CANCELLED);
        }
        $reason = trim($reason);
        if (mb_strlen($reason, 'UTF-8') < 5) {
            throw new RuntimeException(self::ERR_CANCEL_REASON);
        }

        DbTransaction::run(fn () => $this->repository->cancel($id, $reason, $actorId));

        ActivityLogger::log('assessment.cancel', 'assessments', $id, sprintf(
            'Assessment cancelled for %s / %s on %s: %s',
            (string) $before['class_name'],
            (string) $before['subject_en'],
            (string) $before['assessment_date'],
            $reason
        ), [
            'assessment_type' => (string) $before['assessment_type'],
            'assessment_date' => (string) $before['assessment_date'],
            'reason' => $reason,
        ]);
    }

    /**
     * Save the whole score sheet atomically. Rows are keyed by student id.
     *
     * An empty status means "clear this row": the student returns to not
     * entered. Only students enrolled in the assessment's class and year may
     * be written, so a forged student id cannot attach a result to someone
     * outside the class.
     *
     * @param array<string,string> $statuses
     * @param array<string,string> $scores
     * @param array<string,string> $feedback
     */
    public function saveScores(int $assessmentId, array $statuses, array $scores, array $feedback): array
    {
        $assessment = $this->repository->find($assessmentId);
        if ($assessment === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if ((string) ($assessment['status'] ?? 'scheduled') === 'cancelled') {
            throw new RuntimeException(self::ERR_CANCELLED_SHEET);
        }

        $yearId = (int) $assessment['academic_year_id'];
        $classId = (int) $assessment['class_id'];
        $maxScore = (float) $assessment['max_score'];

        $allowed = [];
        foreach ($this->repository->studentsForClass($classId, $yearId) as $student) {
            $allowed[(int) $student['id']] = (string) $student['full_name'];
        }
        $existing = $this->repository->scoresFor($assessmentId);

        $writes = [];
        $changes = [];
        foreach ($statuses as $studentKey => $rawStatus) {
            $studentId = (int) $studentKey;
            if ($studentId <= 0 || !isset($allowed[$studentId])) {
                throw new RuntimeException(self::ERR_STUDENT);
            }

            $status = trim((string) $rawStatus);
            $score = null;
            $note = null;

            if ($status === '') {
                // An empty status clears the row: back to "not entered".
            } elseif (!in_array($status, self::STATUSES, true)) {
                throw new RuntimeException(self::ERR_STATUS);
            } elseif ($status === 'scored') {
                $rawScore = trim((string) ($scores[$studentKey] ?? ''));
                if ($rawScore === '' || !is_numeric($rawScore)) {
                    throw new RuntimeException(self::ERR_SCORE_RANGE);
                }
                $value = round((float) $rawScore, 2);
                if ($value < 0 || $value > $maxScore) {
                    throw new RuntimeException(self::ERR_SCORE_RANGE);
                }
                $score = $value;
                $note = $this->feedbackText($feedback[$studentKey] ?? '');
            } else {
                $note = $this->feedbackText($feedback[$studentKey] ?? '');
            }

            $writes[] = ['student' => $studentId, 'status' => $status, 'score' => $score, 'feedback' => $note];

            // Only real transitions reach the audit trail: resubmitting an
            // unchanged 40-row sheet must not manufacture 40 log entries.
            $before = $existing[$studentId] ?? null;
            $from = $before === null ? ['status' => '', 'score' => null, 'feedback' => null] : [
                'status'   => (string) $before['status'],
                'score'    => $before['score'] === null ? null : (float) $before['score'],
                'feedback' => $before['feedback'] === null ? null : (string) $before['feedback'],
            ];
            $to = ['status' => $status, 'score' => $score, 'feedback' => $note];
            if ($from !== $to) {
                $changes[] = [
                    'student_id' => $studentId,
                    'student'    => $allowed[$studentId],
                    'from'       => $from,
                    'to'         => $to,
                ];
            }
        }

        DbTransaction::run(function () use ($assessmentId, $writes): void {
            foreach ($writes as $write) {
                if ($write['status'] === '') {
                    $this->repository->deleteScore($assessmentId, $write['student']);
                    continue;
                }
                $this->repository->upsertScore(
                    $assessmentId,
                    $write['student'],
                    (string) $write['status'],
                    $write['score'],
                    $write['feedback']
                );
            }
        });

        if ($changes !== []) {
            ActivityLogger::log('assessment.scores', 'assessments', $assessmentId, sprintf(
                'Assessment results changed for %s / %s on %s (%d students)',
                (string) $assessment['class_name'],
                (string) $assessment['subject_en'],
                (string) $assessment['assessment_date'],
                count($changes)
            ), ['changes' => $changes]);
        }

        return $this->sheet($assessmentId);
    }

    /**
     * The score sheet: every enrolled student with their recorded outcome and
     * the class statistics for this assessment.
     *
     * @return array{assessment: array<string,mixed>, rows: list<array<string,mixed>>, stats: array<string,mixed>}
     */
    public function sheet(int $assessmentId): array
    {
        $assessment = $this->repository->find($assessmentId);
        if ($assessment === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }

        $maxScore = (float) $assessment['max_score'];
        $scores = $this->repository->scoresFor($assessmentId);

        $rows = [];
        foreach ($this->repository->studentsForClass((int) $assessment['class_id'], (int) $assessment['academic_year_id']) as $student) {
            $id = (int) $student['id'];
            $row = $scores[$id] ?? null;
            $rows[] = [
                'student_id'   => $id,
                'student_code' => (string) $student['student_code'],
                'full_name'    => (string) $student['full_name'],
                'status'       => $row === null ? '' : (string) $row['status'],
                'score'        => $row === null || $row['score'] === null ? null : (float) $row['score'],
                'feedback'     => $row === null ? '' : (string) ($row['feedback'] ?? ''),
            ];
        }

        return [
            'assessment' => $assessment,
            'rows'       => $rows,
            'stats'      => $this->stats($rows, $maxScore),
        ];
    }

    /**
     * One student's recorded results with a summary of them.
     *
     * The summary is aggregated here, once, so the profile view only formats
     * numbers. It deliberately contains no grade, average subject mark or
     * eligibility verdict: those belong to the academic rules engine, and a
     * recorded score must never silently become a final result.
     *
     * @return array{rows: list<array<string,mixed>>, summary: array<string,mixed>}
     */
    public function forStudent(int $studentId, int $yearId, int $limit = 10): array
    {
        $rows = $this->repository->forStudent($studentId, $yearId, $limit);

        $counts = ['scored' => 0, 'absent' => 0, 'excused' => 0, 'missing' => 0, 'exempt' => 0];
        $percents = [];
        foreach ($rows as $row) {
            $status = (string) $row['status'];
            if (isset($counts[$status])) {
                $counts[$status]++;
            }
            $max = (float) $row['max_score'];
            if ($status === 'scored' && $row['score'] !== null && $max > 0) {
                $percents[] = ((float) $row['score'] / $max) * 100;
            }
        }

        return [
            'rows' => $rows,
            'year_label' => $this->repository->yearLabel($yearId),
            'summary' => $counts + [
                'recorded'      => count($rows),
                'average_percent' => $percents === [] ? null : round(array_sum($percents) / count($percents), 1),
                'below_half'    => count(array_filter($percents, static fn (float $p): bool => $p < 50)),
            ],
        ];
    }

    /**
     * One class's academic picture: subject coverage, recent assessments and
     * two completion figures, all computed here rather than in the view.
     *
     * @return array{coverage: list<array<string,mixed>>, recent: list<array<string,mixed>>, summary: array<string,mixed>}
     */
    public function forClass(int $classId, int $yearId, int $recentLimit = 8): array
    {
        $enrolled = count($this->repository->studentsForClass($classId, $yearId));

        $coverage = [];
        foreach ($this->repository->coverageForClass($classId, $yearId) as $row) {
            $assessments = (int) $row['assessment_count'];
            $entered = (int) $row['entered_count'];
            $expected = $assessments * $enrolled;
            // array_merge, not +: the row already carries a raw average_percent
            // string from SQL and the computed figure must replace it.
            $coverage[] = array_merge($row, [
                'expected' => $expected,
                'completion' => $expected === 0 ? null : (int) round(($entered / $expected) * 100),
                'average_percent' => $row['average_percent'] === null ? null : round((float) $row['average_percent'], 1),
            ]);
        }

        $recent = array_slice($this->repository->allForYear($yearId, $classId), 0, max(1, $recentLimit));
        $assessments = 0;
        $expected = 0;
        $entered = 0;
        foreach ($coverage as $row) {
            $assessments += (int) $row['assessment_count'];
            $expected += (int) $row['expected'];
            $entered += (int) $row['entered_count'];
        }

        return [
            'coverage' => $coverage,
            'recent'   => $recent,
            'summary'  => [
                'enrolled'     => $enrolled,
                'assessments'  => $assessments,
                'expected'     => $expected,
                'entered'      => $entered,
                'completion'   => $expected === 0 ? null : (int) round(($entered / $expected) * 100),
                'subjects'     => count($coverage),
            ],
        ];
    }

    /**
     * Statistics are computed only from what was actually recorded. A student
     * with no row, an absence and a zero are three different facts and are
     * reported as such -- never folded into an average.
     *
     * @param list<array<string,mixed>> $rows
     * @return array<string,mixed>
     */
    public function stats(array $rows, float $maxScore): array
    {
        $scored = [];
        $counts = ['scored' => 0, 'absent' => 0, 'excused' => 0, 'missing' => 0, 'exempt' => 0];
        foreach ($rows as $row) {
            $status = (string) $row['status'];
            if ($status === '') {
                continue;
            }
            if (isset($counts[$status])) {
                $counts[$status]++;
            }
            if ($status === 'scored' && $row['score'] !== null) {
                $scored[] = (float) $row['score'];
            }
        }

        $entered = array_sum($counts);
        $average = $scored === [] ? null : round(array_sum($scored) / count($scored), 2);
        $belowHalf = 0;
        foreach ($scored as $value) {
            if ($value < $maxScore / 2) {
                $belowHalf++;
            }
        }

        return [
            'total'      => count($rows),
            'entered'    => $entered,
            'pending'    => max(0, count($rows) - $entered),
            'complete'   => count($rows) > 0 && $entered === count($rows),
            'scored'     => $counts['scored'],
            'absent'     => $counts['absent'],
            'excused'    => $counts['excused'],
            'missing'    => $counts['missing'],
            'exempt'     => $counts['exempt'],
            'average'    => $average,
            'highest'    => $scored === [] ? null : max($scored),
            'lowest'     => $scored === [] ? null : min($scored),
            'below_half' => $belowHalf,
            'max_score'  => $maxScore,
        ];
    }

    /** A score scale must be positive and sane; the same rule for create and correction. */
    private function maxScore(mixed $raw): float
    {
        $raw = trim((string) $raw);
        if ($raw === '' || !is_numeric($raw)) {
            throw new RuntimeException(self::ERR_MAX_SCORE);
        }
        $value = round((float) $raw, 2);
        if ($value <= 0 || $value > self::MAX_MAX_SCORE) {
            throw new RuntimeException(self::ERR_MAX_SCORE);
        }
        return $value;
    }

    private function titleText(mixed $raw): ?string
    {
        $raw = trim((string) $raw);
        return $raw === '' ? null : mb_substr($raw, 0, 160);
    }

    private function optionalText(mixed $raw): ?string
    {
        $raw = trim((string) $raw);
        return $raw === '' ? null : $raw;
    }

    private function feedbackText(string $raw): ?string
    {
        $raw = trim($raw);
        return $raw === '' ? null : mb_substr($raw, 0, 255);
    }

    private function validDate(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        if (!$date instanceof DateTimeImmutable || $date->format('Y-m-d') !== $raw) {
            return null;
        }
        return $raw;
    }

    private function weekOfTerm(string $termStart, string $date): int
    {
        $start = new DateTimeImmutable($termStart);
        $target = new DateTimeImmutable($date);
        $days = (int) $start->diff($target)->days;
        return max(1, min(99, intdiv($days, 7) + 1));
    }
}
