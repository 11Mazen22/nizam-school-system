<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TeacherIntelligenceRepository;
use App\Repositories\TeacherObservationRepository;
use InvalidArgumentException;
use RuntimeException;

/**
 * Educational attention, explained.
 *
 * This service answers the teacher's real question -- *who needs help, what
 * happened, and what could I do?* -- using only records the school already
 * holds. Three rules keep it honest:
 *
 *  1. No verdict from one mark. An academic signal needs at least two scored
 *     assessments; a decline needs at least four.
 *  2. Every signal carries its own numbers and the subject it came from. The
 *     screen shows the evidence, not just a red badge.
 *  3. It never diagnoses. "Recent average is 38% across three assessments" is
 *     a fact; "has a learning disability" would be an invention. The suggested
 *     action is a teaching step, not a medical or family conclusion.
 *
 * Thresholds are configurable per school through Settings. The status is
 * recomputed on every read, so a learner who improves stops being flagged and
 * no category becomes a permanent label.
 */
final class TeacherInsightService
{
    public const STATUS_NEEDS_ATTENTION = 'needs_attention';
    public const STATUS_MONITOR = 'monitor';
    public const STATUS_IMPROVING = 'improving';
    public const STATUS_EXCELLENT = 'excellent';
    public const STATUS_ON_TRACK = 'on_track';

    public const CATEGORIES = ['academic', 'attendance', 'engagement', 'wellbeing', 'positive'];
    public const OBSERVATION_STATUSES = ['open', 'monitoring', 'closed'];

    public function __construct(
        private readonly TeacherIntelligenceRepository $repository = new TeacherIntelligenceRepository(),
        private readonly TeacherObservationRepository $observations = new TeacherObservationRepository(),
    ) {
    }

    /** @return array<string,int|float> */
    public function thresholds(): array
    {
        return [
            'attention_average' => (float) SettingsService::get('analytics.attention_average', 50),
            'monitor_average' => (float) SettingsService::get('analytics.monitor_average', 60),
            'decline_points' => (float) SettingsService::get('analytics.decline_points', 15),
            'monitor_decline_points' => (float) SettingsService::get('analytics.monitor_decline_points', 8),
            'attendance_floor' => (float) SettingsService::get('analytics.attendance_floor', 80),
            'monitor_attendance' => (float) SettingsService::get('analytics.monitor_attendance', 88),
            'missing_homework' => (int) SettingsService::get('analytics.missing_homework', 3),
            'recent_window' => 3,
            'minimum_scored' => 2,
        ];
    }

    /**
     * Every learner in this teacher's classes, with a status and its reasons.
     *
     * @return array{students:list<array<string,mixed>>,summary:array<string,int>,thresholds:array<string,int|float>}
     */
    public function forTeacher(int $teacherId, int $yearId): array
    {
        $thresholds = $this->thresholds();
        $assignments = $this->repository->assignments($teacherId, $yearId);
        $roster = $this->repository->roster($teacherId, $yearId);

        $classIds = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['class_id'],
            $assignments
        )));
        $subjectIds = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['subject_id'],
            $assignments
        )));

        $scored = $this->repository->scoredAssessments($yearId, $classIds, $subjectIds);
        $scoresByStudent = [];
        foreach ($scored as $row) {
            $max = (float) $row['max_score'];
            if ($max <= 0) {
                continue;
            }
            $scoresByStudent[(int) $row['student_id']][] = [
                'subject_id' => (int) $row['subject_id'],
                'subject_en' => (string) $row['subject_en'],
                'subject_ar' => (string) $row['subject_ar'],
                'percent' => round(((float) $row['score'] / $max) * 100, 1),
                'date' => (string) $row['assessment_date'],
            ];
        }

        $studentIds = array_map(static fn (array $row): int => (int) $row['student_id'], $roster);
        $attendance = $this->repository->attendance($studentIds, $yearId);
        $missing = $this->repository->missingHomework($teacherId, $yearId);

        $students = [];
        foreach ($roster as $learner) {
            $id = (int) $learner['student_id'];
            $students[] = $this->evaluate(
                $learner,
                $scoresByStudent[$id] ?? [],
                $attendance[$id] ?? null,
                (int) ($missing[$id] ?? 0),
                $thresholds
            );
        }

        usort($students, static function (array $a, array $b): int {
            $rank = [
                self::STATUS_NEEDS_ATTENTION => 0,
                self::STATUS_MONITOR => 1,
                self::STATUS_IMPROVING => 2,
                self::STATUS_EXCELLENT => 3,
                self::STATUS_ON_TRACK => 4,
            ];

            return [$rank[$a['status']] ?? 5, -$a['priority']] <=> [$rank[$b['status']] ?? 5, -$b['priority']];
        });

        $summary = [
            'learners' => count($students),
            self::STATUS_NEEDS_ATTENTION => 0,
            self::STATUS_MONITOR => 0,
            self::STATUS_IMPROVING => 0,
            self::STATUS_EXCELLENT => 0,
            self::STATUS_ON_TRACK => 0,
            'with_observations' => 0,
        ];
        foreach ($students as $student) {
            $summary[$student['status']]++;
        }

        return ['students' => $students, 'summary' => $summary, 'thresholds' => $thresholds];
    }

    /**
     * One learner, but only if this teacher actually teaches them.
     *
     * @return array<string,mixed>|null
     */
    public function studentInsight(int $teacherId, int $studentId, int $yearId): ?array
    {
        $all = $this->forTeacher($teacherId, $yearId);
        foreach ($all['students'] as $student) {
            if ((int) $student['student_id'] === $studentId) {
                return $student;
            }
        }

        return null;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function observationsFor(int $studentId, int $yearId): array
    {
        return $this->observations->forStudent($studentId, $yearId);
    }

    /**
     * @param array<string,mixed> $input
     * @throws InvalidArgumentException validation code
     * @throws RuntimeException not_authorised
     */
    public function recordObservation(
        int $teacherId,
        int $studentId,
        int $yearId,
        array $input,
        ?int $actorId
    ): int {
        if ($this->studentInsight($teacherId, $studentId, $yearId) === null) {
            throw new RuntimeException('not_authorised');
        }

        $category = (string) ($input['category'] ?? 'academic');
        if (!in_array($category, self::CATEGORIES, true)) {
            throw new InvalidArgumentException('category');
        }

        $observation = trim((string) ($input['observation'] ?? ''));
        if (mb_strlen($observation, 'UTF-8') < 10) {
            throw new InvalidArgumentException('observation');
        }
        if (mb_strlen($observation, 'UTF-8') > 4000) {
            throw new InvalidArgumentException('observation');
        }

        $action = trim((string) ($input['action_taken'] ?? ''));
        $followUp = trim((string) ($input['follow_up_on'] ?? ''));
        if ($followUp !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $followUp);
            if (!$date instanceof \DateTimeImmutable || $date->format('Y-m-d') !== $followUp) {
                throw new InvalidArgumentException('follow_up_on');
            }
        }

        $id = $this->observations->create([
            'academic_year_id' => $yearId,
            'teacher_id' => $teacherId,
            'student_id' => $studentId,
            'category' => $category,
            'observation' => $observation,
            'action_taken' => $action === '' ? null : $action,
            'follow_up_on' => $followUp === '' ? null : $followUp,
            'status' => 'open',
            'created_by' => $actorId,
        ]);

        ActivityLogger::log(
            'teacher.observation',
            'teacher_observations',
            $id,
            'A teacher recorded a private follow-up observation',
            ['teacher_id' => $teacherId, 'student_id' => $studentId, 'category' => $category]
        );

        return $id;
    }

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException not_authorised|not_found
     */
    public function updateFollowUp(
        int $observationId,
        int $teacherId,
        ?string $outcome,
        string $status,
        ?string $followUpOn
    ): void {
        if (!in_array($status, self::OBSERVATION_STATUSES, true)) {
            throw new InvalidArgumentException('status');
        }
        $note = $outcome === null ? null : trim($outcome);
        if ($note !== null && mb_strlen($note, 'UTF-8') > 2000) {
            throw new InvalidArgumentException('outcome');
        }
        if ($followUpOn !== null && $followUpOn !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $followUpOn);
            if (!$date instanceof \DateTimeImmutable || $date->format('Y-m-d') !== $followUpOn) {
                throw new InvalidArgumentException('follow_up_on');
            }
        }

        $existing = $this->observations->find($observationId);
        if ($existing === null) {
            throw new RuntimeException('not_found');
        }
        if ((int) $existing['teacher_id'] !== $teacherId) {
            throw new RuntimeException('not_authorised');
        }

        $this->observations->updateFollowUp(
            $observationId,
            $teacherId,
            $note === '' ? null : $note,
            $status,
            $followUpOn === '' ? null : $followUpOn
        );

        ActivityLogger::log(
            'teacher.observation.follow_up',
            'teacher_observations',
            $observationId,
            'A teacher recorded the outcome of a follow-up',
            ['status' => $status]
        );
    }

    /**
     * @param array<string,mixed> $learner
     * @param list<array<string,mixed>> $scores
     * @param array<string,int|float|null>|null $attendance
     * @param array<string,int|float> $thresholds
     * @return array<string,mixed>
     */
    private function evaluate(array $learner, array $scores, ?array $attendance, int $missingHomework, array $thresholds): array
    {
        $recentWindow = (int) $thresholds['recent_window'];
        $values = array_map(static fn (array $row): float => (float) $row['percent'], $scores);
        $count = count($values);

        $recent = $count === 0 ? [] : array_slice($values, -$recentWindow);
        $previous = $count > $recentWindow ? array_slice($values, 0, $count - $recentWindow) : [];

        $recentAverage = $recent === [] ? null : round(array_sum($recent) / count($recent), 1);
        $previousAverage = $previous === [] ? null : round(array_sum($previous) / count($previous), 1);
        $change = $recentAverage !== null && $previousAverage !== null
            ? round($recentAverage - $previousAverage, 1)
            : null;

        $rate = $attendance === null || $attendance['rate'] === null ? null : (float) $attendance['rate'];
        $absences = $attendance === null ? 0 : (int) $attendance['absent'];
        $totalAttendance = $attendance === null ? 0 : (int) $attendance['total'];

        $reasons = [];
        $actions = [];
        $priority = 0;

        $canJudgeAcademics = $count >= (int) $thresholds['minimum_scored'];

        if ($canJudgeAcademics && $recentAverage !== null && $recentAverage < (float) $thresholds['attention_average']) {
            $reasons[] = $this->reason('reason_low_recent', [
                'avg' => $recentAverage,
                'count' => count($recent),
                'floor' => (float) $thresholds['attention_average'],
            ]);
            $actions[] = 'action_reteach';
            $priority += 12;
        } elseif ($canJudgeAcademics && $recentAverage !== null && $recentAverage < (float) $thresholds['monitor_average']) {
            $reasons[] = $this->reason('reason_below_target', [
                'avg' => $recentAverage,
                'target' => (float) $thresholds['monitor_average'],
            ]);
            $actions[] = 'action_practice';
            $priority += 5;
        }

        if ($count >= 4 && $change !== null) {
            if ($change <= -(float) $thresholds['decline_points']) {
                $reasons[] = $this->reason('reason_declining', [
                    'change' => $change,
                    'recent' => $recentAverage,
                    'previous' => $previousAverage,
                ]);
                $actions[] = 'action_review_recent';
                $priority += 12;
            } elseif ($change <= -(float) $thresholds['monitor_decline_points']) {
                $reasons[] = $this->reason('reason_soft_decline', ['change' => $change]);
                $actions[] = 'action_monitor_next';
                $priority += 4;
            }
        }

        // Subject-specific difficulty: the same class can be fine in one
        // subject and struggling in another, and the teacher needs to know
        // which. Only a subject with at least two scored assessments counts.
        $bySubject = [];
        foreach ($scores as $score) {
            $bySubject[(int) $score['subject_id']][] = (float) $score['percent'];
        }
        foreach ($bySubject as $subjectId => $subjectScores) {
            if (count($subjectScores) < 2) {
                continue;
            }
            $subjectRecent = array_slice($subjectScores, -$recentWindow);
            $subjectAverage = round(array_sum($subjectRecent) / count($subjectRecent), 1);
            if ($subjectAverage < (float) $thresholds['attention_average']) {
                $subjectName = '';
                foreach ($scores as $score) {
                    if ((int) $score['subject_id'] === $subjectId) {
                        $subjectName = currentLocale() === 'ar' ? (string) $score['subject_ar'] : (string) $score['subject_en'];
                        break;
                    }
                }
                $reasons[] = $this->reason('reason_subject_low', [
                    'subject' => $subjectName,
                    'avg' => $subjectAverage,
                ]);
                $actions[] = 'action_subject_practice';
                $priority += 6;
            }
        }

        if ($totalAttendance >= 5 && $rate !== null && $rate < (float) $thresholds['attendance_floor'] && $absences >= 3) {
            $reasons[] = $this->reason('reason_attendance', [
                'rate' => $rate,
                'absent' => $absences,
                'floor' => (float) $thresholds['attendance_floor'],
            ]);
            $actions[] = 'action_attendance_follow_up';
            $priority += 10;
        } elseif ($totalAttendance >= 5 && $rate !== null && $rate < (float) $thresholds['monitor_attendance']) {
            $reasons[] = $this->reason('reason_attendance_soft', ['rate' => $rate]);
            $actions[] = 'action_monitor_attendance';
            $priority += 3;
        }

        if ($missingHomework >= (int) $thresholds['missing_homework']) {
            $reasons[] = $this->reason('reason_missing_work', ['count' => $missingHomework]);
            $actions[] = 'action_catch_up';
            $priority += 8;
        } elseif ($missingHomework > 0) {
            $reasons[] = $this->reason('reason_missing_work_soft', ['count' => $missingHomework]);
            $priority += 2;
        }

        $improving = $change !== null && $change >= 10 && $recentAverage !== null && $recentAverage >= 60;
        $excellent = $recentAverage !== null
            && $recentAverage >= 85
            && ($change === null || $change >= 0)
            && $missingHomework === 0
            && ($rate === null || $rate >= 95);

        if ($excellent && !$this->hasHighSignal($reasons)) {
            $status = self::STATUS_EXCELLENT;
            $reasons[] = $this->reason('reason_excellent', ['avg' => $recentAverage]);
            $actions[] = 'action_reinforce';
        } elseif ($improving && !$this->hasHighSignal($reasons)) {
            $status = self::STATUS_IMPROVING;
            $reasons[] = $this->reason('reason_improving', ['change' => $change, 'avg' => $recentAverage]);
            $actions[] = 'action_recognise';
        } elseif ($this->hasHighSignal($reasons) || count($reasons) >= 2) {
            $status = self::STATUS_NEEDS_ATTENTION;
        } elseif ($reasons !== []) {
            $status = self::STATUS_MONITOR;
        } else {
            $status = self::STATUS_ON_TRACK;
            $actions[] = 'action_continue';
        }

        return [
            'student_id' => (int) $learner['student_id'],
            'student_code' => (string) $learner['student_code'],
            'full_name' => (string) $learner['full_name'],
            'class_id' => (int) $learner['class_id'],
            'class_name' => (string) $learner['class_name'],
            'grade_name_en' => (string) ($learner['grade_name_en'] ?? ''),
            'grade_name_ar' => (string) ($learner['grade_name_ar'] ?? ''),
            'status' => $status,
            'priority' => $priority,
            'scored_count' => $count,
            'recent_average' => $recentAverage,
            'previous_average' => $previousAverage,
            'change' => $change,
            'attendance_rate' => $rate,
            'absences' => $absences,
            'missing_homework' => $missingHomework,
            'reasons' => $reasons,
            'actions' => array_values(array_unique($actions)),
            'data_sufficient' => [
                'academic' => $canJudgeAcademics,
                'attendance' => $totalAttendance >= 5,
            ],
        ];
    }

    /** @param list<array<string,mixed>> $reasons */
    private function hasHighSignal(array $reasons): bool
    {
        foreach ($reasons as $reason) {
            if (!empty($reason['high'])) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string,mixed> $params @return array<string,mixed> */
    private function reason(string $code, array $params): array
    {
        $high = in_array($code, [
            'reason_low_recent', 'reason_declining', 'reason_attendance', 'reason_missing_work',
        ], true);

        return ['code' => $code, 'params' => $params, 'high' => $high];
    }
}
