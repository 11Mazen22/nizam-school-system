<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\EmergencyRepository;
use RuntimeException;

/**
 * Emergency planning: approved plans and the drills that prove them.
 *
 * The school's real plans are controlled documents. The system records them;
 * it never invents a plan, a procedure or a drill schedule. The rules are:
 *
 *  - a plan needs a title, a known type and a positive version;
 *  - a draft can be changed; an approved plan is frozen as the approved text;
 *  - only an approved plan can be drilled, and a drill cannot be dated in the
 *    future;
 *  - a partial or aborted drill must say what went wrong;
 *  - retirement is a separate, reasoned, one-way act;
 *  - a review date in the past is a fact, not an error: the list flags it.
 */
final class EmergencyService
{
    /** @var list<string> */
    public const PLAN_TYPES = ['fire', 'earthquake', 'evacuation', 'lockdown', 'medical', 'flood', 'other'];

    /** @var list<string> */
    public const OUTCOMES = ['completed', 'partial', 'aborted'];

    /** @var list<string> */
    public const PLAN_STATUSES = ['draft', 'approved', 'retired'];

    public function __construct(
        private readonly EmergencyRepository $repo = new EmergencyRepository(),
    ) {
    }

    /** @return array{id:int,reference:string} */
    public function createPlan(
        string $title,
        string $planType,
        ?string $scope,
        ?string $summary,
        int $version,
        ?string $nextReviewOn,
        ?int $actorId
    ): array {
        $title = trim($title);
        if (mb_strlen($title) < 5) {
            throw new RuntimeException('title_required');
        }
        if (mb_strlen($title) > 190) {
            throw new RuntimeException('field_too_long');
        }
        if (!in_array($planType, self::PLAN_TYPES, true)) {
            throw new RuntimeException('invalid_type');
        }
        $scope = $scope === null ? null : trim($scope);
        if ($scope !== null && mb_strlen($scope) > 500) {
            throw new RuntimeException('field_too_long');
        }
        $summary = $summary === null ? null : trim($summary);
        if ($summary !== null && mb_strlen($summary) > 2000) {
            throw new RuntimeException('field_too_long');
        }
        if ($version < 1 || $version > 99) {
            throw new RuntimeException('invalid_version');
        }
        $nextReviewOn = $this->dateOrNull($nextReviewOn);

        $reference = '';
        $id = DbTransaction::run(function () use ($title, $planType, $scope, $summary, $version, $nextReviewOn, $actorId, &$reference): int {
            $id = $this->repo->createPlan([
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'plan_type' => $planType,
                'title' => $title,
                'scope' => $scope === '' ? null : $scope,
                'version' => $version,
                'summary' => $summary === '' ? null : $summary,
                'status' => 'draft',
                'next_review_on' => $nextReviewOn,
                'created_by' => $actorId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $reference = sprintf('EP-%s-%05d', date('Y'), $id);
            $this->repo->setReference($id, $reference);

            return $id;
        });

        ActivityLogger::log('emergency.plan_created', 'emergency_plan', $id, 'Emergency plan drafted', [
            'reference' => $reference,
            'type' => $planType,
        ]);

        return ['id' => $id, 'reference' => $reference];
    }

    /** @param array<string,mixed> $plan */
    public function approve(array $plan, ?int $actorId): void
    {
        if ($actorId === null) {
            throw new RuntimeException('approver_required');
        }
        $plan = $this->repo->findPlan((int) ($plan['id'] ?? 0)) ?? throw new RuntimeException('plan_not_found');
        if ((string) $plan['status'] !== 'draft') {
            throw new RuntimeException('invalid_transition');
        }

        $this->repo->approvePlan((int) $plan['id'], $actorId, date('Y-m-d H:i:s'));
        ActivityLogger::log('emergency.plan_approved', 'emergency_plan', (int) $plan['id'], 'Emergency plan approved', [
            'reference' => (string) $plan['reference'],
            'version' => (int) $plan['version'],
        ]);
    }

    /** @param array<string,mixed> $plan */
    public function retire(array $plan, string $reason, ?int $actorId): void
    {
        $plan = $this->repo->findPlan((int) ($plan['id'] ?? 0)) ?? throw new RuntimeException('plan_not_found');
        if ((string) $plan['status'] !== 'approved') {
            throw new RuntimeException('invalid_transition');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new RuntimeException('retire_reason_required');
        }
        if (mb_strlen($reason) > 500) {
            throw new RuntimeException('field_too_long');
        }

        $this->repo->retirePlan((int) $plan['id'], (int) $actorId, $reason, date('Y-m-d H:i:s'));
        ActivityLogger::log('emergency.plan_retired', 'emergency_plan', (int) $plan['id'], 'Emergency plan retired', [
            'reason' => $reason,
        ]);
    }

    /** @param array<string,mixed> $plan */
    public function addDrill(
        array $plan,
        string $drilledOn,
        string $outcome,
        ?int $durationMinutes,
        ?int $participants,
        ?string $zones,
        ?string $findings,
        ?string $followUp,
        ?int $actorId
    ): int {
        $plan = $this->repo->findPlan((int) ($plan['id'] ?? 0)) ?? throw new RuntimeException('plan_not_found');
        if ((string) $plan['status'] !== 'approved') {
            throw new RuntimeException('plan_not_approved');
        }
        $date = $this->dateOrNull($drilledOn);
        if ($date === null) {
            throw new RuntimeException('invalid_date');
        }
        if ($date > date('Y-m-d')) {
            throw new RuntimeException('future_drill');
        }
        if (!in_array($outcome, self::OUTCOMES, true)) {
            throw new RuntimeException('invalid_outcome');
        }
        if ($durationMinutes !== null && ($durationMinutes < 1 || $durationMinutes > 1440)) {
            throw new RuntimeException('invalid_duration');
        }
        if ($participants !== null && ($participants < 0 || $participants > 100000)) {
            throw new RuntimeException('invalid_participants');
        }
        $zones = $zones === null ? null : trim($zones);
        if ($zones !== null && mb_strlen($zones) > 500) {
            throw new RuntimeException('field_too_long');
        }
        $findings = $findings === null ? null : trim($findings);
        if ($findings !== null && mb_strlen($findings) > 4000) {
            throw new RuntimeException('field_too_long');
        }
        if ($outcome !== 'completed' && ($findings === null || mb_strlen($findings) < 5)) {
            throw new RuntimeException('findings_required');
        }
        $followUp = $followUp === null ? null : trim($followUp);
        if ($followUp !== null && mb_strlen($followUp) > 2000) {
            throw new RuntimeException('field_too_long');
        }

        $id = $this->repo->addDrill([
            'plan_id' => (int) $plan['id'],
            'drilled_on' => $date,
            'outcome' => $outcome,
            'duration_minutes' => $durationMinutes,
            'participants' => $participants,
            'zones' => $zones === '' ? null : $zones,
            'findings' => $findings === '' ? null : $findings,
            'follow_up' => $followUp === '' ? null : $followUp,
            'conducted_by' => $actorId,
            'recorded_by' => $actorId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log('emergency.drill_recorded', 'emergency_drill', $id, 'Emergency drill recorded', [
            'plan_id' => (int) $plan['id'],
            'outcome' => $outcome,
            'drilled_on' => $date,
        ]);

        return $id;
    }

    private function dateOrNull(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new RuntimeException('invalid_date');
        }

        return $value;
    }
}
