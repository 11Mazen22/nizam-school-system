<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ImprovementRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * School improvement: the institution-level PDCA loop.
 *
 * Plan -> do -> check -> act is enforced as state, not prose:
 *
 *   plan     draft -> active (needs at least one goal) -> completed
 *   goal     open  -> achieved / not_achieved (only after its actions finish)
 *   action   planned -> in_progress -> done (needs evidence) | cancelled
 *   evidence the proof that makes "done" mean something
 *
 * A goal cannot be reviewed while an action is still planned or running, and
 * an action cannot be called done with no evidence. The plan cannot complete
 * while any goal is unreviewed. Completion never deletes the record, and
 * cancellation is reasoned and keeps everything written so far.
 */
final class ImprovementService
{
    public const PLAN_STATUSES = ['draft', 'active', 'completed', 'cancelled'];
    public const GOAL_STATUSES = ['open', 'achieved', 'not_achieved'];
    public const ACTION_STATUSES = ['planned', 'in_progress', 'done', 'cancelled'];

    public function __construct(
        private readonly ImprovementRepository $repo = new ImprovementRepository(),
    ) {
    }

    /**
     * @return array{id:int,reference:string}
     */
    public function createPlan(
        string $title,
        ?string $summary,
        ?int $academicYearId,
        ?int $ownerId,
        ?int $actorId
    ): array {
        $title = trim($title);
        if (mb_strlen($title) < 5) {
            throw new RuntimeException('title_required');
        }
        if (mb_strlen($title) > 190) {
            throw new RuntimeException('title_too_long');
        }
        $summary = $summary === null ? null : trim($summary);
        if ($summary !== null && $summary !== '' && mb_strlen($summary) > 2000) {
            throw new RuntimeException('field_too_long');
        }
        $this->assertOwner($ownerId);
        if ($academicYearId !== null && $academicYearId > 0) {
            $known = false;
            foreach ($this->repo->academicYears() as $year) {
                if ((int) $year['id'] === $academicYearId) {
                    $known = true;
                    break;
                }
            }
            if (!$known) {
                throw new RuntimeException('unknown_year');
            }
        } else {
            $academicYearId = null;
        }

        $reference = '';
        $id = DbTransaction::run(function () use ($title, $summary, $academicYearId, $ownerId, $actorId, &$reference): int {
            $id = $this->repo->createPlan([
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'title' => $title,
                'summary' => $summary === '' ? null : $summary,
                'academic_year_id' => $academicYearId,
                'owner_id' => $ownerId,
                'status' => 'draft',
                'started_on' => null,
                'created_by' => $actorId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $reference = sprintf('IP-%s-%05d', date('Y'), $id);
            $this->repo->setPlanReference($id, $reference);

            return $id;
        });

        ActivityLogger::log('improvement.plan_created', 'improvement_plan', $id, 'Improvement plan created', [
            'reference' => $reference,
        ]);

        return ['id' => $id, 'reference' => $reference];
    }

    /** @param array<string,mixed> $plan */
    public function addGoal(
        array $plan,
        string $title,
        ?string $baseline,
        string $target,
        ?string $measure,
        ?string $dueOn,
        ?int $actorId
    ): int {
        $status = (string) $plan['status'];
        if (!in_array($status, ['draft', 'active'], true)) {
            throw new RuntimeException('invalid_transition');
        }
        $title = trim($title);
        $target = trim($target);
        if (mb_strlen($title) < 5) {
            throw new RuntimeException('goal_title_required');
        }
        if (mb_strlen($title) > 190) {
            throw new RuntimeException('title_too_long');
        }
        if (mb_strlen($target) < 3) {
            throw new RuntimeException('target_required');
        }
        foreach (['baseline' => $baseline, 'target' => $target, 'measure' => $measure] as $field => $value) {
            if ($value !== null && mb_strlen(trim($value)) > 500) {
                throw new RuntimeException('field_too_long');
            }
        }

        $id = DbTransaction::run(fn (): int => $this->repo->addGoal((int) $plan['id'], [
            'plan_id' => (int) $plan['id'],
            'title' => $title,
            'baseline' => $this->blankToNull($baseline),
            'target' => $target,
            'measure' => $this->blankToNull($measure),
            'due_on' => $this->date($dueOn),
        ]));

        ActivityLogger::log('improvement.goal_added', 'improvement_goal', $id, 'Improvement goal added', [
            'plan_id' => (int) $plan['id'],
        ]);

        return $id;
    }

    /** @param array<string,mixed> $goal */
    public function addAction(
        array $goal,
        string $description,
        ?int $ownerId,
        ?string $dueOn,
        ?int $actorId
    ): int {
        $goal = $this->repo->findGoal((int) ($goal['id'] ?? 0)) ?? throw new RuntimeException('goal_not_found');
        if ((string) $goal['plan_status'] !== 'active') {
            throw new RuntimeException('plan_not_active');
        }
        if ((string) $goal['status'] !== 'open') {
            throw new RuntimeException('goal_reviewed');
        }
        $description = trim($description);
        if (mb_strlen($description) < 5) {
            throw new RuntimeException('action_required');
        }
        if (mb_strlen($description) > 500) {
            throw new RuntimeException('field_too_long');
        }
        $this->assertOwner($ownerId);

        $id = $this->repo->addAction((int) $goal['id'], [
            'description' => $description,
            'owner_id' => $ownerId,
            'due_on' => $this->date($dueOn),
            'created_by' => $actorId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log('improvement.action_added', 'improvement_action', $id, 'Improvement action added', [
            'goal_id' => (int) $goal['id'],
        ]);

        return $id;
    }

    /** @param array<string,mixed> $action */
    public function startAction(array $action, ?int $actorId): void
    {
        $this->assertActionLive($action, 'planned');
        $id = (int) $action['id'];
        DbTransaction::run(function () use ($id): void {
            $fresh = $this->repo->findAction($id);
            if ($fresh === null || (string) $fresh['status'] !== 'planned') {
                throw new RuntimeException('invalid_transition');
            }
            $this->repo->setActionStatus($id, 'in_progress', null, date('Y-m-d H:i:s'));
        });

        ActivityLogger::log('improvement.action_started', 'improvement_action', $id, 'Improvement action started');
    }

    /** @param array<string,mixed> $action */
    public function completeAction(array $action, ?int $actorId): void
    {
        $this->assertActionLive($action, 'in_progress');
        $id = (int) $action['id'];
        DbTransaction::run(function () use ($id): void {
            $fresh = $this->repo->findAction($id);
            if ($fresh === null || (string) $fresh['status'] !== 'in_progress') {
                throw new RuntimeException('invalid_transition');
            }
            if ($this->repo->evidenceCount($id) < 1) {
                throw new RuntimeException('evidence_required');
            }
            $this->repo->setActionStatus($id, 'done', null, date('Y-m-d H:i:s'));
        });

        ActivityLogger::log('improvement.action_completed', 'improvement_action', $id, 'Improvement action completed');
    }

    /** @param array<string,mixed> $action */
    public function cancelAction(array $action, string $reason, ?int $actorId): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new RuntimeException('cancel_reason_required');
        }
        if (mb_strlen($reason) > 500) {
            throw new RuntimeException('field_too_long');
        }
        $status = (string) $action['status'];
        if (!in_array($status, ['planned', 'in_progress'], true)) {
            throw new RuntimeException('invalid_transition');
        }
        if ((string) $action['plan_status'] !== 'active') {
            throw new RuntimeException('plan_not_active');
        }
        $id = (int) $action['id'];
        DbTransaction::run(function () use ($id, $reason): void {
            $fresh = $this->repo->findAction($id);
            if ($fresh === null || !in_array((string) $fresh['status'], ['planned', 'in_progress'], true)) {
                throw new RuntimeException('invalid_transition');
            }
            $this->repo->setActionStatus($id, 'cancelled', $reason, date('Y-m-d H:i:s'));
        });

        ActivityLogger::log('improvement.action_cancelled', 'improvement_action', $id, 'Improvement action cancelled', [
            'reason' => $reason,
        ]);
    }

    /** @param array<string,mixed> $action */
    public function addEvidence(array $action, string $note, ?int $actorId): void
    {
        $action = $this->repo->findAction((int) ($action['id'] ?? 0)) ?? throw new RuntimeException('action_not_found');
        if ((string) $action['plan_status'] !== 'active') {
            throw new RuntimeException('plan_not_active');
        }
        $status = (string) $action['status'];
        if (!in_array($status, ['in_progress', 'done'], true)) {
            throw new RuntimeException('evidence_needs_work');
        }
        $note = trim($note);
        if (mb_strlen($note) < 5) {
            throw new RuntimeException('evidence_required');
        }
        if (mb_strlen($note) > 1000) {
            throw new RuntimeException('field_too_long');
        }
        $this->repo->addEvidence((int) $action['id'], $note, $actorId, date('Y-m-d H:i:s'));

        ActivityLogger::log('improvement.evidence_added', 'improvement_action', (int) $action['id'], 'Improvement evidence added');
    }

    /** @param array<string,mixed> $goal */
    public function reviewGoal(array $goal, string $verdict, string $note, ?int $actorId): void
    {
        $goal = $this->repo->findGoal((int) ($goal['id'] ?? 0)) ?? throw new RuntimeException('goal_not_found');
        if ((string) $goal['plan_status'] !== 'active') {
            throw new RuntimeException('plan_not_active');
        }
        if ((string) $goal['status'] !== 'open') {
            throw new RuntimeException('invalid_transition');
        }
        if (!in_array($verdict, ['achieved', 'not_achieved'], true)) {
            throw new RuntimeException('invalid_verdict');
        }
        $note = trim($note);
        if (mb_strlen($note) < 5) {
            throw new RuntimeException('review_note_required');
        }
        if (mb_strlen($note) > 1000) {
            throw new RuntimeException('field_too_long');
        }

        $planId = (int) $goal['plan_id'];
        $goalId = (int) $goal['id'];
        DbTransaction::run(function () use ($planId, $goalId, $verdict, $note, $actorId): void {
            $this->repo->lockPlan($planId);
            $fresh = $this->repo->findGoal($goalId);
            if ($fresh === null || (string) $fresh['status'] !== 'open') {
                throw new RuntimeException('invalid_transition');
            }
            $actions = array_filter(
                $this->repo->actionsForPlan($planId),
                static fn (array $a): bool => (int) $a['goal_id'] === $goalId
            );
            if ($actions === []) {
                throw new RuntimeException('no_actions');
            }
            $done = 0;
            foreach ($actions as $action) {
                $status = (string) $action['status'];
                if (!in_array($status, ['done', 'cancelled'], true)) {
                    throw new RuntimeException('actions_open');
                }
                if ($status === 'done') {
                    $done++;
                }
            }
            if ($done === 0) {
                throw new RuntimeException('no_delivered_action');
            }
            $this->repo->reviewGoal($goalId, $verdict, $note, $actorId, date('Y-m-d H:i:s'));
        });

        ActivityLogger::log('improvement.goal_reviewed', 'improvement_goal', $goalId, 'Improvement goal reviewed', [
            'verdict' => $verdict,
        ]);
    }

    /** @param array<string,mixed> $plan */
    public function activate(array $plan, ?int $actorId): void
    {
        if ((string) $plan['status'] !== 'draft') {
            throw new RuntimeException('invalid_transition');
        }
        DbTransaction::run(function () use ($plan): void {
            $fresh = $this->repo->lockPlan((int) $plan['id']);
            if ($fresh === null || (string) $fresh['status'] !== 'draft') {
                throw new RuntimeException('invalid_transition');
            }
            if ($this->repo->goalCount((int) $fresh['id']) < 1) {
                throw new RuntimeException('no_goals');
            }
            $this->repo->activatePlan((int) $fresh['id'], date('Y-m-d'));
        });

        ActivityLogger::log('improvement.plan_activated', 'improvement_plan', (int) $plan['id'], 'Improvement plan activated');
    }

    /** @param array<string,mixed> $plan */
    public function complete(array $plan, ?int $actorId): void
    {
        if ((string) $plan['status'] !== 'active') {
            throw new RuntimeException('invalid_transition');
        }
        DbTransaction::run(function () use ($plan, $actorId): void {
            $fresh = $this->repo->lockPlan((int) $plan['id']);
            if ($fresh === null || (string) $fresh['status'] !== 'active') {
                throw new RuntimeException('invalid_transition');
            }
            if ($this->repo->goalCount((int) $fresh['id']) < 1) {
                throw new RuntimeException('no_goals');
            }
            if ($this->repo->openGoalCount((int) $fresh['id']) > 0) {
                throw new RuntimeException('goals_unreviewed');
            }
            $this->repo->completePlan((int) $fresh['id'], $actorId, date('Y-m-d H:i:s'));
        });

        ActivityLogger::log('improvement.plan_completed', 'improvement_plan', (int) $plan['id'], 'Improvement plan completed');
    }

    /** @param array<string,mixed> $plan */
    public function cancel(array $plan, string $reason, ?int $actorId): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new RuntimeException('cancel_reason_required');
        }
        if (mb_strlen($reason) > 500) {
            throw new RuntimeException('field_too_long');
        }
        $status = (string) $plan['status'];
        if (!in_array($status, ['draft', 'active'], true)) {
            throw new RuntimeException('invalid_transition');
        }
        DbTransaction::run(function () use ($plan, $reason, $actorId): void {
            $fresh = $this->repo->lockPlan((int) $plan['id']);
            if ($fresh === null || !in_array((string) $fresh['status'], ['draft', 'active'], true)) {
                throw new RuntimeException('invalid_transition');
            }
            $this->repo->cancelPlan((int) $fresh['id'], $actorId, $reason, date('Y-m-d H:i:s'));
        });

        ActivityLogger::log('improvement.plan_cancelled', 'improvement_plan', (int) $plan['id'], 'Improvement plan cancelled', [
            'reason' => $reason,
        ]);
    }

    /** @param array<string,mixed> $action */
    private function assertActionLive(array $action, string $expected): void
    {
        if ((string) $action['plan_status'] !== 'active') {
            throw new RuntimeException('plan_not_active');
        }
        if ((string) $action['goal_status'] !== 'open') {
            throw new RuntimeException('goal_reviewed');
        }
        if ((string) $action['status'] !== $expected) {
            throw new RuntimeException('invalid_transition');
        }
    }

    private function assertOwner(?int $ownerId): void
    {
        if ($ownerId === null || $ownerId <= 0) {
            return;
        }
        foreach ($this->repo->activeUsers() as $user) {
            if ((int) $user['id'] === $ownerId) {
                return;
            }
        }
        throw new RuntimeException('unknown_owner');
    }

    private function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }

    private function date(?string $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $raw);
        if ($parsed === false || $parsed->format('Y-m-d') !== $raw) {
            throw new RuntimeException('invalid_date');
        }

        return $raw;
    }
}
