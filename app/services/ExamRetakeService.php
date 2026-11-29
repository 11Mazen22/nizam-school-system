<?php

declare(strict_types=1);

namespace App\Services;

use App\Middleware\AcademicYearContext;
use App\Repositories\ExamRepository;
use RuntimeException;

/**
 * REQ-5.5 -- examination attempts, retakes and the highest applicable score.
 *
 * A retake never overwrites a sitting: it appends a numbered attempt and the
 * original mark stays in `exam_scores.base_score`. The result the rest of the
 * system reads (`exam_scores.score`) is selected from the first sitting and
 * every retake by one configurable rule:
 *
 *   highest -- the best result (engineering default)
 *   latest  -- the most recent sitting
 *   first   -- the first sitting, whatever happened later
 *
 * The rule is a school setting, not a legal assumption, and no attempt limit
 * is imposed here: the school's own regulations decide how many retakes it
 * allows, and this service never invents one.
 */
final class ExamRetakeService
{
    public const RULES = ['highest', 'latest', 'first'];
    public const DEFAULT_RULE = 'highest';
    public const SETTING_KEY = 'exam.retake_rule';

    public function __construct(private readonly ExamRepository $repo = new ExamRepository())
    {
    }

    public function rule(): string
    {
        $value = SettingsService::get(self::SETTING_KEY, self::DEFAULT_RULE);
        $value = is_scalar($value) ? (string) $value : self::DEFAULT_RULE;

        return in_array($value, self::RULES, true) ? $value : self::DEFAULT_RULE;
    }

    /** @throws RuntimeException 'invalid_rule' */
    public function setRule(string $rule, ?int $actorId): void
    {
        if (!in_array($rule, self::RULES, true)) {
            throw new RuntimeException('invalid_rule');
        }
        SettingsService::set(self::SETTING_KEY, $rule, 'string');
        ActivityLogger::log('exam.retake_rule', 'settings', null, "Retake rule set to {$rule}");
    }

    /**
     * Change the rule and recompute the year as one unit of work.
     *
     * A rule that is stored while only half the year has been recomputed is
     * worse than an old rule: two learners in the same class would be reported
     * under different policies. The setting, every rewritten effective score
     * and one correction row per changed mark therefore commit together.
     *
     * @throws RuntimeException 'invalid_rule'
     */
    public function changeRule(string $rule, ?int $yearId, ?int $actorId): int
    {
        if (!in_array($rule, self::RULES, true)) {
            throw new RuntimeException('invalid_rule');
        }

        return DbTransaction::run(function () use ($rule, $yearId, $actorId): int {
            $this->setRule($rule, $actorId);

            return $yearId === null ? 0 : $this->recomputeYear($yearId, $actorId, $rule);
        });
    }

    /**
     * Select the effective result from the first sitting and the retakes.
     *
     * @param list<float|null> $attemptScores ascending by attempt number
     */
    public static function select(?float $base, array $attemptScores, string $rule): ?float
    {
        $all = [];
        if ($base !== null) {
            $all[] = $base;
        }
        foreach ($attemptScores as $score) {
            if ($score !== null) {
                $all[] = (float) $score;
            }
        }
        if ($all === []) {
            return null;
        }

        return match ($rule) {
            'first' => $all[0],
            'latest' => $all[count($all) - 1],
            default => max($all),
        };
    }

    /**
     * Record a new sitting. The original result is frozen first if this is the
     * first retake; the attempt row is append-only.
     *
     * @throws RuntimeException 'exam_not_found'|'year_closed'|'invalid_score'|'student_not_enrolled'|'invalid_subject'
     */
    public function record(
        int $examId,
        int $studentId,
        int $subjectId,
        float $score,
        ?string $notes,
        ?int $actorId,
    ): int {
        $exam = $this->repo->find($examId);
        if ($exam === null) {
            throw new RuntimeException('exam_not_found');
        }
        $yearId = (int) $exam['academic_year_id'];
        if ($yearId !== AcademicYearContext::activeYearId() || AcademicYearContext::isClosed()) {
            throw new RuntimeException('year_closed');
        }
        $max = (float) $exam['max_score'];
        if (!is_finite($score) || $score < 0 || $score > $max) {
            throw new RuntimeException('invalid_score');
        }

        $classId = $this->repo->studentClassInYear($studentId, $yearId);
        if ($classId === null) {
            throw new RuntimeException('student_not_enrolled');
        }
        $subjectIds = array_map('intval', array_column($this->repo->subjectsForClass($classId, $yearId), 'id'));
        if (!in_array($subjectId, $subjectIds, true)) {
            throw new RuntimeException('invalid_subject');
        }

        $notes = $notes === null ? null : trim($notes);
        $notes = ($notes === null || $notes === '') ? null : mb_substr($notes, 0, 255);

        // A retake is the second sitting of a result. Accepting one before the
        // first sitting is recorded would make the ledger start at #2, and the
        // `first` rule would then report the retake as the first result.
        if ($this->repo->baseScoreFor($examId, $studentId, $subjectId) === null) {
            throw new RuntimeException('first_sitting_required');
        }

        return DbTransaction::run(function () use ($examId, $studentId, $subjectId, $score, $notes, $actorId): int {
            $this->repo->freezeBase($examId, $studentId, $subjectId);
            $number = $this->repo->maxAttemptNumber($examId, $studentId, $subjectId) + 1;
            $number = max(2, $number);
            $attemptId = $this->repo->appendAttempt($examId, $studentId, $subjectId, $number, $score, $notes, $actorId);

            $old = $this->effective($examId, $studentId, $subjectId);
            $this->recompute($examId, $studentId, $subjectId, $actorId);
            $new = $this->effective($examId, $studentId, $subjectId);
            if ($old !== $new) {
                $this->repo->logCorrection(
                    $examId,
                    $studentId,
                    $subjectId,
                    $old,
                    $new,
                    'Retake attempt ' . $number,
                    $actorId
                );
            }
            ActivityLogger::log('exam.retake', 'exam_attempts', $attemptId,
                sprintf('Retake #%d recorded for exam #%d, student #%d, subject #%d', $number, $examId, $studentId, $subjectId));

            return $number;
        });
    }

    /** @return list<array<string,mixed>> */
    public function attempts(int $examId, int $studentId, int $subjectId): array
    {
        return $this->repo->attemptsForPair($examId, $studentId, $subjectId);
    }

    public function effective(int $examId, int $studentId, int $subjectId): ?float
    {
        $base = $this->repo->baseScoreFor($examId, $studentId, $subjectId);
        $scores = array_map(
            static fn (array $attempt): ?float => $attempt['score'] === null ? null : (float) $attempt['score'],
            $this->repo->attemptsForPair($examId, $studentId, $subjectId)
        );

        return self::select($base, $scores, $this->rule());
    }

    /**
     * Recompute one effective result from the stored evidence.
     *
     * @return array{old:?float,new:?float}
     */
    public function recompute(int $examId, int $studentId, int $subjectId, ?int $actorId): array
    {
        $old = $this->effective($examId, $studentId, $subjectId);
        $base = $this->repo->baseScoreFor($examId, $studentId, $subjectId);
        $scores = array_map(
            static fn (array $attempt): ?float => $attempt['score'] === null ? null : (float) $attempt['score'],
            $this->repo->attemptsForPair($examId, $studentId, $subjectId)
        );
        $new = self::select($base, $scores, $this->rule());
        $this->repo->setEffectiveScore($examId, $studentId, $subjectId, $new, $actorId);

        return ['old' => $old, 'new' => $new];
    }

    /**
     * Recompute every result of a year after the school changes its rule.
     *
     * @return int number of results recomputed
     */
    public function recomputeYear(int $yearId, ?int $actorId, ?string $rule = null): int
    {
        $count = 0;
        foreach ($this->repo->scoreRowsForYear($yearId) as $row) {
            $examId = (int) $row['exam_id'];
            $studentId = (int) $row['student_id'];
            $subjectId = (int) $row['subject_id'];
            $old = $row['score'] === null ? null : (float) $row['score'];
            $result = $this->recompute($examId, $studentId, $subjectId, $actorId);
            if ($old !== $result['new']) {
                $this->repo->logCorrection(
                    $examId,
                    $studentId,
                    $subjectId,
                    $old,
                    $result['new'],
                    'Retake rule changed' . ($rule === null ? '' : " to {$rule}"),
                    $actorId
                );
            }
            $count++;
        }
        ActivityLogger::log('exam.retake_rule_recomputed', 'exam_scores', null,
            "Recomputed {$count} result(s) for academic year {$yearId}");

        return $count;
    }
}
