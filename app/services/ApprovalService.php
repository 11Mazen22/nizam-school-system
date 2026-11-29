<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ApprovalRepository;
use App\Repositories\ExecutiveDecisionRepository;
use App\Repositories\FinanceGovernanceRepository;
use App\Repositories\HrRepository;
use App\Repositories\ImprovementRepository;
use App\Repositories\PersonAccountLinkRepository;
use RuntimeException;

/**
 * REQ-15.5 -- one approval workflow, not three.
 *
 * Four domains already ask somebody to decide something: an executive decision
 * waiting for approval, an invoice waiver, an improvement-plan goal ready for a
 * verdict, and a staff leave request. Each had its own queue and screen, so the
 * person who holds the decisions had no single answer to "what is waiting for
 * me?".
 *
 * This service is the one engine:
 *
 *   * it knows every registered source, the permission required to decide it,
 *     and the actions that source accepts;
 *   * it presents the pending items in one shape for one screen;
 *   * it decides through one method, which validates the permission, requires a
 *     written reason for a negative decision, refuses self-decision, and then
 *     hands the actual transition to the domain service that owns it;
 *   * it appends one immutable `approval_decisions` row for every decision, so
 *     the school has a single readable history.
 *
 * What it deliberately does NOT do is re-implement the state machines. The
 * domain services remain authoritative for their own rules (waiver limits,
 * closed finance periods, delivered actions, leave balances). One engine means
 * one queue, one decision API and one audit trail -- not one copy of every rule.
 */
final class ApprovalService
{
    /** Registered sources, in the order the inbox renders them. */
    public const SOURCES = [
        'executive.decision',
        'finance.waiver',
        'improvement.goal',
        'hr.leave',
    ];

    /**
     * @var array<string,array{permission:string,actions:list<string>,label:string}>
     */
    private const DEFINITIONS = [
        'executive.decision' => [
            'permission' => 'executive.decisions.approve',
            'actions' => ['approve', 'reject'],
            'label' => 'approvals.source_executive',
        ],
        'finance.waiver' => [
            'permission' => 'finance.approve',
            'actions' => ['approve', 'reject'],
            'label' => 'approvals.source_finance',
        ],
        'improvement.goal' => [
            'permission' => 'improvement.review',
            'actions' => ['achieved', 'not_achieved'],
            'label' => 'approvals.source_improvement',
        ],
        'hr.leave' => [
            'permission' => 'hr.manage',
            'actions' => ['approve', 'reject'],
            'label' => 'approvals.source_leave',
        ],
    ];

    private const NEGATIVE = ['reject', 'not_achieved'];

    public function __construct(
        private readonly ApprovalRepository $log = new ApprovalRepository(),
        private readonly ExecutiveDecisionRepository $decisions = new ExecutiveDecisionRepository(),
        private readonly FinanceGovernanceRepository $finance = new FinanceGovernanceRepository(),
        private readonly ImprovementRepository $improvement = new ImprovementRepository(),
        private readonly HrRepository $hr = new HrRepository(),
        private readonly PersonAccountLinkRepository $links = new PersonAccountLinkRepository(),
    ) {
    }

    /** @return array<string,array{permission:string,actions:list<string>,label:string}> */
    public function definitions(): array
    {
        return self::DEFINITIONS;
    }

    /** @throws RuntimeException unknown_source */
    public function permissionFor(string $source): string
    {
        return $this->definition($source)['permission'];
    }

    /** @throws RuntimeException unknown_source */
    public function definition(string $source): array
    {
        if (!isset(self::DEFINITIONS[$source])) {
            throw new RuntimeException('unknown_source');
        }

        return self::DEFINITIONS[$source];
    }

    public function canDecide(string $source): bool
    {
        if (!isset(self::DEFINITIONS[$source])) {
            return false;
        }

        return hasPermission(self::DEFINITIONS[$source]['permission']);
    }

    /**
     * The pending queue, grouped by source in the registered order. Sources the
     * viewer may not decide are omitted when $onlyPermitted is true -- an inbox
     * that showed work you cannot act on would be a list, not a queue.
     *
     * @return list<array{source:string,label:string,permission:string,actions:list<string>,items:list<array<string,mixed>>}>
     */
    public function pending(bool $onlyPermitted = true): array
    {
        $groups = [];
        foreach (self::SOURCES as $source) {
            if ($onlyPermitted && !$this->canDecide($source)) {
                continue;
            }
            $definition = self::DEFINITIONS[$source];
            $groups[] = [
                'source' => $source,
                'label' => $definition['label'],
                'permission' => $definition['permission'],
                'actions' => $definition['actions'],
                'items' => $this->pendingFor($source),
            ];
        }

        return $groups;
    }

    /** @return list<array<string,mixed>> */
    public function pendingFor(string $source): array
    {
        return match ($source) {
            'executive.decision' => array_map([$this, 'decisionItem'], $this->decisions->awaitingApproval()),
            'finance.waiver' => array_map([$this, 'waiverItem'], $this->finance->pendingWaivers()),
            'improvement.goal' => array_map([$this, 'goalItem'], $this->improvement->goalsAwaitingReview()),
            'hr.leave' => array_map([$this, 'leaveItem'], $this->hr->allLeaves('pending')),
            default => throw new RuntimeException('unknown_source'),
        };
    }

    /** @return array<string,int> */
    public function pendingCounts(): array
    {
        $counts = [];
        foreach ($this->pending() as $group) {
            $counts[$group['source']] = count($group['items']);
        }

        return $counts;
    }

    public function pendingTotal(): int
    {
        $total = 0;
        foreach ($this->pending() as $group) {
            $total += count($group['items']);
        }

        return $total;
    }

    /**
     * Take one decision.
     *
     * @throws RuntimeException unknown_source|invalid_action|forbidden|note_required|self_decision|already_decided|note_too_long
     */
    public function decide(string $source, int $subjectId, string $action, ?string $note, ?int $actorId): void
    {
        $definition = $this->definition($source);
        if (!in_array($action, $definition['actions'], true)) {
            throw new RuntimeException('invalid_action');
        }
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
        if (!hasPermission($definition['permission'])) {
            throw new RuntimeException('forbidden');
        }

        $note = $note === null ? '' : trim($note);
        if (mb_strlen($note) > 1000) {
            throw new RuntimeException('note_too_long');
        }
        if (in_array($action, self::NEGATIVE, true) && mb_strlen($note) < 5) {
            throw new RuntimeException('note_required');
        }
        $note = $note === '' ? null : $note;

        $subject = $this->findSubject($source, $subjectId);
        if ($subject === null) {
            throw new RuntimeException('subject_not_found');
        }
        if ($this->isRequester($source, $subject, $actorId)) {
            throw new RuntimeException('self_decision');
        }
        if (!$this->isPending($source, $subject)) {
            throw new RuntimeException('already_decided');
        }

        $label = $this->subjectLabel($source, $subject);

        DbTransaction::run(function () use ($source, $subject, $subjectId, $action, $note, $actorId, $label): void {
            $this->dispatch($source, $subject, $action, $note, $actorId);
            $this->log->record($source, $subjectId, $label, $action, $note, $actorId, date('Y-m-d H:i:s'));
        });

        ActivityLogger::log('approval.decided', 'approval', $subjectId, 'Approval decision recorded', [
            'source' => $source,
            'action' => $action,
            'note' => $note,
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function history(int $limit = 100): array
    {
        return $this->log->history($limit, $this->permittedSources());
    }

    /**
     * The sources whose decision history this viewer is allowed to read. It is
     * the same map the pending queue uses, so the inbox cannot become a side
     * channel around a permission.
     *
     * @return list<string>
     */
    public function permittedSources(): array
    {
        return array_values(array_filter(
            self::SOURCES,
            fn (string $source): bool => $this->canDecide($source)
        ));
    }

    /** @return list<array<string,mixed>> */
    public function historyFor(string $source, int $subjectId): array
    {
        return $this->log->historyFor($source, $subjectId);
    }

    /** @return array<string,int> */
    public function decidedCounts(): array
    {
        return $this->log->counts($this->permittedSources());
    }

    // ------------------------------------------------------------- internals

    /** @return array<string,mixed>|null */
    private function findSubject(string $source, int $id): ?array
    {
        return match ($source) {
            'executive.decision' => $this->decisions->find($id),
            'finance.waiver' => $this->finance->findWaiver($id),
            'improvement.goal' => $this->improvement->findGoal($id),
            'hr.leave' => $this->hr->findLeave($id),
            default => throw new RuntimeException('unknown_source'),
        };
    }

    /** @param array<string,mixed> $subject */
    private function isPending(string $source, array $subject): bool
    {
        return match ($source) {
            'executive.decision' => (string) ($subject['status'] ?? '') === 'review',
            // A waiver, a goal and a leave are all pending on one word.
            default => (string) ($subject['status'] ?? '') === 'pending'
                || (string) ($subject['status'] ?? '') === 'open',
        };
    }

    /**
     * The requester is resolved where the record names one. For a leave the
     * requester is a teacher, so the teacher->account link (REQ-3.2) is what
     * makes "did I request this myself?" answerable without guessing from names.
     *
     * @param array<string,mixed> $subject
     */
    private function isRequester(string $source, array $subject, int $actorId): bool
    {
        if ($source === 'hr.leave') {
            $link = $this->links->activeForPerson('teacher', (int) ($subject['teacher_id'] ?? 0));

            return $link !== null && (int) $link['user_id'] === $actorId;
        }

        foreach (['requested_by', 'created_by'] as $column) {
            if (isset($subject[$column]) && (int) $subject[$column] > 0) {
                return (int) $subject[$column] === $actorId;
            }
        }

        return false;
    }

    /** @param array<string,mixed> $subject */
    private function dispatch(string $source, array $subject, string $action, ?string $note, int $actorId): void
    {
        try {
            match ($source) {
                'executive.decision' => (new ExecutiveDecisionService())->act($subject, $action, (string) $note),
                'finance.waiver' => $action === 'approve'
                    ? (new FinanceGovernanceService())->approveWaiver($subject, $note, $actorId)
                    : (new FinanceGovernanceService())->rejectWaiver($subject, (string) $note, $actorId),
                'improvement.goal' => (new ImprovementService())->reviewGoal($subject, $action, (string) $note, $actorId),
                'hr.leave' => (new LeaveService())->decide(
                    (int) $subject['id'],
                    $action === 'approve' ? 'approved' : 'rejected',
                    $actorId,
                    $note
                ),
                default => throw new RuntimeException('unknown_source'),
            };
        } catch (RuntimeException $e) {
            // The domain stays authoritative; its refusal is translated into the
            // one vocabulary the inbox speaks.
            throw new RuntimeException(match ($e->getMessage()) {
                'invalid_transition', 'not_pending' => 'already_decided',
                'self_approval' => 'self_decision',
                default => $e->getMessage(),
            });
        }
    }

    /** @param array<string,mixed> $subject */
    private function subjectLabel(string $source, array $subject): string
    {
        $label = match ($source) {
            'executive.decision' => trim((string) ($subject['reference'] ?? '') . ' — ' . (string) ($subject['subject'] ?? '')),
            'finance.waiver' => trim('#' . (string) ($subject['invoice_number'] ?? '') . ' — ' . (string) ($subject['student_name'] ?? '')),
            'improvement.goal' => (string) ($subject['title'] ?? ''),
            'hr.leave' => trim((string) ($subject['teacher_name'] ?? '') . ' — ' . (string) ($subject['leave_type'] ?? '')),
            default => '',
        };

        return mb_substr($label === '' ? '#' . (string) ($subject['id'] ?? '') : $label, 0, 200);
    }

    /** @param array<string,mixed> $row */
    private function decisionItem(array $row): array
    {
        $arabic = LocaleService::current() === 'ar';
        $department = $arabic
            ? (string) ($row['department_name_ar'] ?? '')
            : (string) ($row['department_name_en'] ?? '');

        return [
            'source' => 'executive.decision',
            'id' => (int) $row['id'],
            'title' => (string) $row['subject'],
            'subtitle' => (string) ($row['reference'] ?? ''),
            'meta' => array_values(array_filter([
                $department,
                (string) ($row['creator_name'] ?? ''),
                (string) ($row['created_at'] ?? ''),
            ])),
            'href' => '/executive/decisions/' . (int) $row['id'],
        ];
    }

    /** @param array<string,mixed> $row */
    private function waiverItem(array $row): array
    {
        return [
            'source' => 'finance.waiver',
            'id' => (int) $row['id'],
            'title' => '#' . (string) ($row['invoice_number'] ?? '') . ' — ' . (string) ($row['student_name'] ?? ''),
            'subtitle' => (string) ($row['reason'] ?? ''),
            'meta' => array_values(array_filter([
                number_format((float) ($row['amount'] ?? 0), 2),
                (string) ($row['requester_name'] ?? ''),
                (string) ($row['requested_at'] ?? ''),
            ])),
            'href' => '/finance/invoices/' . (int) ($row['invoice_id'] ?? 0),
        ];
    }

    /** @param array<string,mixed> $row */
    private function goalItem(array $row): array
    {
        return [
            'source' => 'improvement.goal',
            'id' => (int) $row['id'],
            'title' => (string) ($row['title'] ?? ''),
            'subtitle' => (string) ($row['plan_title'] ?? ''),
            'meta' => array_values(array_filter([
                (string) ($row['plan_reference'] ?? ''),
                (string) ($row['due_on'] ?? ''),
                __('approvals.delivered_count', ['count' => (int) ($row['done_count'] ?? 0)]),
            ])),
            'href' => '/improvement/' . (int) ($row['plan_id'] ?? 0),
        ];
    }

    /** @param array<string,mixed> $row */
    private function leaveItem(array $row): array
    {
        return [
            'source' => 'hr.leave',
            'id' => (int) $row['id'],
            'title' => (string) ($row['teacher_name'] ?? '') . ' — ' . __('hr.type_' . (string) ($row['leave_type'] ?? 'annual')),
            'subtitle' => trim((string) ($row['start_date'] ?? '') . ' → ' . (string) ($row['end_date'] ?? '')),
            'meta' => array_values(array_filter([
                (string) ($row['days_count'] ?? ''),
                (string) ($row['reason'] ?? ''),
                (string) ($row['created_at'] ?? ''),
            ])),
            'href' => '/hr/leaves',
        ];
    }
}
