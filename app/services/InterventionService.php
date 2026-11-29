<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\InterventionRepository;
use App\Repositories\SubjectRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Nizam -- academic support / intervention plans.
 *
 * The intelligence layer already says which students look at risk. This service
 * is what turns that observation into somebody's responsibility: a written
 * concern, a target, an owner, dated follow-ups and a recorded outcome. It
 * deliberately does not recompute the evidence -- the plan points at the
 * attendance, assessment and behaviour records that produced it.
 *
 * The same ERR_* pattern as the rest of the platform: the service owns the
 * rules, the controller translates the codes.
 */
final class InterventionService
{
    public const REASONS = ['attendance', 'performance', 'homework', 'behaviour', 'curriculum', 'other'];
    public const STATUSES = ['open', 'monitoring', 'achieved', 'closed'];
    public const PROGRESS = ['on_track', 'improved', 'concern', 'no_change'];
    public const FILTER_STATUSES = ['open', 'monitoring', 'achieved', 'closed'];

    public const ERR_STUDENT = 'student';
    public const ERR_REASON = 'reason';
    public const ERR_SUBJECT = 'subject';
    public const ERR_CONCERN = 'concern';
    public const ERR_TARGET = 'target';
    public const ERR_DATE = 'date';
    public const ERR_ORDER = 'order';
    public const ERR_OWNER = 'owner';
    public const ERR_DUPLICATE = 'duplicate';
    public const ERR_NOT_FOUND = 'not_found';
    public const ERR_STATE = 'state';
    public const ERR_PROGRESS = 'progress';
    public const ERR_NOTE = 'note';
    public const ERR_OUTCOME = 'outcome';

    /** Dedupe prefix for the standing "review is overdue" condition. */
    public const NOTIFICATION_PREFIX = 'intervention-overdue-';

    private InterventionRepository $repository;
    private SubjectRepository $subjects;
    private InAppNotificationService $notifications;

    public function __construct(
        ?InterventionRepository $repository = null,
        ?SubjectRepository $subjects = null,
        ?InAppNotificationService $notifications = null
    ) {
        $this->repository = $repository ?? new InterventionRepository();
        $this->subjects = $subjects ?? new SubjectRepository();
        $this->notifications = $notifications ?? new InAppNotificationService();
    }

    /** @return list<array<string,mixed>> */
    public function index(int $yearId, ?string $status = null, ?string $reason = null, ?int $classId = null): array
    {
        $rows = $this->repository->allForYear($yearId, $status, $reason, $classId);

        return array_map(fn (array $row): array => $this->decorate($row), $rows);
    }

    /** @return array{rows:list<array<string,mixed>>,open:int,overdue:int,total:int} */
    public function forStudent(int $studentId, int $yearId): array
    {
        $rows = array_map(fn (array $row): array => $this->decorate($row), $this->repository->forStudent($studentId, $yearId));
        $open = 0;
        $overdue = 0;
        foreach ($rows as $row) {
            if ($row['is_open']) {
                $open++;
            }
            if ($row['review_overdue']) {
                $overdue++;
            }
        }

        return ['rows' => $rows, 'open' => $open, 'overdue' => $overdue, 'total' => count($rows)];
    }

    /** @return array{counts:array<string,int>,overdue:int,active:int} */
    public function summary(int $yearId): array
    {
        $counts = $this->repository->countsForYear($yearId);
        $overdue = 0;
        foreach ($this->repository->allForYear($yearId) as $row) {
            if ($this->isOverdue($row)) {
                $overdue++;
            }
        }

        return [
            'counts' => $counts,
            'overdue' => $overdue,
            'active' => $counts['open'] + $counts['monitoring'],
        ];
    }

    public function create(int $yearId, array $input, ?int $actorId): int
    {
        $studentId = (int) ($input['student_id'] ?? 0);
        $classId = $studentId > 0 ? $this->repository->classForStudent($studentId, $yearId) : null;
        if ($classId === null) {
            throw new RuntimeException(self::ERR_STUDENT);
        }

        $reason = (string) ($input['reason'] ?? 'performance');
        if (!in_array($reason, self::REASONS, true)) {
            throw new RuntimeException(self::ERR_REASON);
        }

        $subjectId = (int) ($input['subject_id'] ?? 0) ?: null;
        if ($subjectId !== null && $this->subjects->find($subjectId) === null) {
            throw new RuntimeException(self::ERR_SUBJECT);
        }

        $concern = $this->text($input['concern'] ?? '', 4000);
        if ($concern === null || mb_strlen($concern) < 5) {
            throw new RuntimeException(self::ERR_CONCERN);
        }

        $target = $this->text($input['target'] ?? '', 255);
        if ($target === null || mb_strlen($target) < 3) {
            throw new RuntimeException(self::ERR_TARGET);
        }

        $startedOn = $this->date($input['started_on'] ?? '') ?? date('Y-m-d');
        $reviewOn = $this->date($input['review_on'] ?? '');
        if ($reviewOn !== null && $reviewOn < $startedOn) {
            throw new RuntimeException(self::ERR_ORDER);
        }

        $ownerId = (int) ($input['owner_user_id'] ?? 0) ?: null;
        if ($ownerId !== null && !$this->repository->userExists($ownerId)) {
            throw new RuntimeException(self::ERR_OWNER);
        }

        if ($this->repository->hasOpenPlan($studentId, $yearId, $subjectId, $reason)) {
            throw new RuntimeException(self::ERR_DUPLICATE);
        }

        $id = $this->repository->create([
            'year' => $yearId,
            'student' => $studentId,
            'class' => $classId,
            'subject' => $subjectId,
            'reason' => $reason,
            'concern' => $concern,
            'baseline' => $this->text($input['baseline'] ?? '', 255),
            'target' => $target,
            'owner' => $ownerId,
            'started' => $startedOn,
            'review' => $reviewOn,
            'created_by' => $actorId,
        ]);

        ActivityLogger::log('intervention.create', 'intervention_plans', $id, sprintf(
            'Support plan opened (%s) for student %d',
            $reason,
            $studentId
        ), [
            'student' => $studentId,
            'class' => $classId,
            'subject' => $subjectId,
            'reason' => $reason,
            'started_on' => $startedOn,
            'review_on' => $reviewOn,
        ]);

        return $id;
    }

    public function addUpdate(int $id, array $input, ?int $actorId): void
    {
        $plan = $this->require($id);
        if (!$this->isOpen($plan)) {
            throw new RuntimeException(self::ERR_STATE);
        }

        $note = $this->text($input['note'] ?? '', 2000);
        if ($note === null || mb_strlen($note) < 3) {
            throw new RuntimeException(self::ERR_NOTE);
        }

        $progress = (string) ($input['progress'] ?? 'on_track');
        if (!in_array($progress, self::PROGRESS, true)) {
            throw new RuntimeException(self::ERR_PROGRESS);
        }

        $recordedOn = $this->date($input['recorded_on'] ?? '') ?? date('Y-m-d');
        if ($recordedOn < (string) $plan['started_on']) {
            throw new RuntimeException(self::ERR_DATE);
        }

        $this->repository->addUpdate($id, $note, $progress, $recordedOn, $actorId);
        if ((string) $plan['status'] === 'open') {
            $this->repository->setStatus($id, 'monitoring');
        }

        ActivityLogger::log('intervention.update', 'intervention_plans', $id, sprintf(
            'Support plan follow-up recorded (%s)',
            $progress
        ), ['progress' => $progress, 'recorded_on' => $recordedOn]);
    }

    /**
     * Correct the plan's own metadata: what was observed, the target, and when
     * it will be reviewed.
     *
     * Only the three correctable fields are writable. The follow-up log stays
     * append-only -- observations that were recorded stay recorded, exactly as
     * they were written, and the plan keeps its identity.
     *
     * @return array<string,mixed> the changed fields (empty when nothing changed)
     */
    public function update(int $id, array $input, ?int $actorId): array
    {
        $plan = $this->require($id);
        if (!$this->isOpen($plan)) {
            throw new RuntimeException(self::ERR_STATE);
        }

        $concern = $this->text($input['concern'] ?? '', 4000);
        if ($concern === null || mb_strlen($concern) < 5) {
            throw new RuntimeException(self::ERR_CONCERN);
        }

        $target = $this->text($input['target'] ?? '', 255);
        if ($target === null || mb_strlen($target) < 3) {
            throw new RuntimeException(self::ERR_TARGET);
        }

        $rawReview = trim((string) ($input['review_on'] ?? ''));
        $reviewOn = $rawReview === '' ? null : $this->date($rawReview);
        if ($rawReview !== '' && $reviewOn === null) {
            throw new RuntimeException(self::ERR_DATE);
        }
        if ($reviewOn !== null && $reviewOn < (string) $plan['started_on']) {
            throw new RuntimeException(self::ERR_ORDER);
        }

        $previous = [
            'concern' => (string) $plan['concern'],
            'target' => (string) $plan['target'],
            'review_on' => $plan['review_on'] === null ? null : (string) $plan['review_on'],
        ];
        $current = ['concern' => $concern, 'target' => $target, 'review_on' => $reviewOn];

        $changes = [];
        foreach ($current as $field => $value) {
            if ($previous[$field] !== $value) {
                $changes[$field] = $value;
            }
        }
        if ($changes === []) {
            return [];
        }

        DbTransaction::run(function () use ($id, $concern, $target, $reviewOn): void {
            $this->repository->updateFields($id, $concern, $target, $reviewOn);
        });

        ActivityLogger::log('intervention.edit', 'intervention_plans', $id, sprintf(
            'Support plan corrected (%s)',
            implode(', ', array_keys($changes))
        ), [
            'actor' => $actorId,
            'changed' => array_keys($changes),
            'previous' => $previous,
            'current' => $current,
            'previous_values' => $previous,
            'new_values' => $current,
        ]);

        return $changes;
    }

    /**
     * Bring the notification centre in line with reality.
     *
     * One notification per overdue plan, for the plan's owner, keyed on the plan
     * and its review date so repeat visits change nothing. A closed plan, a plan
     * moved to a future review date, or a plan whose ownership changed resolves
     * the old notification instead of leaving a stale alarm behind.
     *
     * Deliberately says nothing about the student or the concern: a notification
     * preview must not leak support details.
     *
     * @return array{created:int,resolved:int,overdue:int}
     */
    public function syncOverdueNotifications(): array
    {
        $today = date('Y-m-d');
        $desired = [];
        $created = 0;

        foreach ($this->repository->openOverdue($today) as $plan) {
            $owner = (int) ($plan['owner_user_id'] ?? 0);
            if ($owner <= 0) {
                continue;
            }
            $key = self::NOTIFICATION_PREFIX . (int) $plan['id'] . '-' . (string) $plan['review_on'];
            $desired[$owner][] = $key;

            if ($this->notifications->notifyOnce(
                $owner,
                $key,
                'Support plan review is overdue',
                'مراجعة خطة دعم متأخرة',
                'A support plan you are responsible for has passed its review date. Open the plan to record a follow-up or close it.',
                'خطة دعم أنت مسؤول عنها تجاوزت تاريخ المراجعة. افتح الخطة لتسجيل متابعة أو إغلاقها.',
                '/interventions/' . (int) $plan['id'],
                'welfare',
                'high'
            )) {
                $created++;
            }
        }

        $resolved = 0;
        foreach ($this->notifications->ownersWithOpen(self::NOTIFICATION_PREFIX . '%') as $owner) {
            $keep = $desired[$owner] ?? [];
            $stale = array_values(array_diff(
                $this->notifications->openKeys($owner, self::NOTIFICATION_PREFIX . '%'),
                $keep
            ));
            $resolved += $this->notifications->resolve($owner, $stale);
        }

        return ['created' => $created, 'resolved' => $resolved, 'overdue' => array_sum(array_map('count', $desired))];
    }

    public function close(int $id, array $input, ?int $actorId): void
    {
        $plan = $this->require($id);
        if (!$this->isOpen($plan)) {
            throw new RuntimeException(self::ERR_STATE);
        }

        $outcome = $this->text($input['outcome'] ?? '', 4000);
        if ($outcome === null || mb_strlen($outcome) < 5) {
            throw new RuntimeException(self::ERR_OUTCOME);
        }

        $result = (string) ($input['result'] ?? 'closed');
        if (!in_array($result, ['achieved', 'closed'], true)) {
            throw new RuntimeException(self::ERR_STATE);
        }

        $closedOn = $this->date($input['closed_on'] ?? '') ?? date('Y-m-d');
        if ($closedOn < (string) $plan['started_on']) {
            throw new RuntimeException(self::ERR_DATE);
        }

        $this->repository->close($id, $result, $outcome, $closedOn);

        ActivityLogger::log('intervention.close', 'intervention_plans', $id, sprintf(
            'Support plan closed as %s',
            $result
        ), ['result' => $result, 'closed_on' => $closedOn]);
    }

    /**
     * Screen data for one plan.
     *
     * Authorization is an input, never something this layer looks up: the
     * controller decides what the current user may do and passes it in. The
     * service must not read session or HTTP state.
     *
     * @return array<string,mixed>
     */
    public function sheet(int $id, bool $canManage): array
    {
        $plan = $this->decorate($this->require($id));

        return [
            'plan' => $plan,
            'updates' => $this->repository->updatesFor($id),
            'canManage' => $canManage,
        ];
    }

    public function find(int $id): ?array
    {
        $plan = $this->repository->find($id);

        return $plan === null ? null : $this->decorate($plan);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function decorate(array $row): array
    {
        $today = new DateTimeImmutable('today');
        $started = new DateTimeImmutable((string) $row['started_on']);
        $row['is_open'] = $this->isOpen($row);
        $row['days_open'] = max(0, $started->diff($today)->days);
        $row['review_overdue'] = $this->isOverdue($row);

        return $row;
    }

    private function isOpen(array $plan): bool
    {
        return in_array((string) $plan['status'], ['open', 'monitoring'], true);
    }

    private function isOverdue(array $plan): bool
    {
        if (!$this->isOpen($plan) || $plan['review_on'] === null || $plan['review_on'] === '') {
            return false;
        }

        return (string) $plan['review_on'] < date('Y-m-d');
    }

    /** @return array<string,mixed> */
    private function require(int $id): array
    {
        $plan = $this->repository->find($id);
        if ($plan === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }

        return $plan;
    }

    private function date(mixed $raw): ?string
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return ($date !== false && $date->format('Y-m-d') === $value) ? $value : null;
    }

    private function text(mixed $raw, int $limit): ?string
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $limit);
    }
}
