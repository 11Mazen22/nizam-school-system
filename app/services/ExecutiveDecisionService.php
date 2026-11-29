<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ExecutiveDecisionRepository;
use RuntimeException;

/**
 * Formal decision register. Approval, issue and verification are separate
 * authorised acts, each preserved in the decision action history.
 */
final class ExecutiveDecisionService
{
    private const ACTIONS = [
        'draft' => ['submit' => 'review'],
        'review' => ['approve' => 'approved', 'reject' => 'rejected'],
        'approved' => ['issue' => 'issued', 'cancel' => 'cancelled'],
        'issued' => ['start' => 'in_progress', 'implement' => 'implemented', 'cancel' => 'cancelled'],
        'in_progress' => ['implement' => 'implemented', 'cancel' => 'cancelled'],
        'implemented' => ['verify' => 'verified'],
        'verified' => ['close' => 'closed'],
        'closed' => [],
        'rejected' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly ExecutiveDecisionRepository $repo = new ExecutiveDecisionRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
        private readonly ExecutiveTaskService $tasks = new ExecutiveTaskService(),
    ) {
    }

    public function create(array $input): int
    {
        if (!$this->executive->isManager()) {
            throw new RuntimeException('forbidden');
        }
        $subject = trim((string) ($input['subject'] ?? ''));
        $body = trim((string) ($input['body'] ?? ''));
        if ($subject === '' || $body === '' || mb_strlen($subject) > 200) {
            throw new RuntimeException('validation');
        }
        $meeting = !empty($input['source_meeting_id']) ? (int) $input['source_meeting_id'] : null;
        [$id, $reference] = ExecutiveTransaction::run(function () use ($subject, $body, $input, $meeting): array {
            $id = $this->repo->create([
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'subject' => $subject,
                'body' => $body,
                'status' => 'draft',
                'department_id' => !empty($input['department_id']) ? (int) $input['department_id'] : null,
                'owner' => !empty($input['owner_membership_id']) ? (int) $input['owner_membership_id'] : null,
                'created_by' => $this->executive->userId(),
                'issued_on' => null,
                'effective_on' => $this->dateOrNull($input['effective_on'] ?? null),
                'due_on' => $this->dateOrNull($input['due_on'] ?? null),
                'meeting' => $meeting,
            ]);
            $reference = $this->executive->recordReference('D', $id);
            $this->repo->setReference($id, $reference);
            $this->repo->addAction($id, $this->executive->userId(), 'created', null);
            return [$id, $reference];
        });
        ActivityLogger::log('executive.decision.created', 'executive_decision', $id, 'Decision drafted', ['reference' => $reference]);
        return $id;
    }

    public function act(array $decision, string $action, string $comment = ''): void
    {
        $target = self::ACTIONS[$decision['status']][$action] ?? null;
        if ($target === null) {
            throw new RuntimeException('invalid_transition');
        }
        $manager = $this->executive->isManager();
        $canApprove = $this->executive->can('executive.decisions.approve');
        $restricted = ['approve', 'reject', 'issue', 'verify', 'close', 'cancel'];
        if (in_array($action, $restricted, true) && !$canApprove) {
            throw new RuntimeException('forbidden');
        }
        if (!$manager && !$canApprove) {
            throw new RuntimeException('forbidden');
        }
        $context = $this->executive->authorityContext('executive.decisions.approve');
        // A delegated approval authority covers the approval decision itself.
        // Later lifecycle acts (issue, verify, close, cancel) stay with the
        // office holder even when the approval step was delegated.
        if ($context !== null && !in_array($action, ['approve', 'reject'], true)) {
            throw new RuntimeException('forbidden');
        }
        if (in_array($action, ['reject', 'cancel'], true) && trim($comment) === '') {
            throw new RuntimeException('reason_required');
        }

        $fields = ['status' => $target];
        if ($action === 'approve') {
            $fields['approved_by'] = $this->executive->userId();
            $fields['approved_at'] = date('Y-m-d H:i:s');
            if ($context !== null) {
                $fields['acting_delegation_id'] = (int) $context['id'];
                $fields['approved_for_user_id'] = (int) $context['delegator_user_id'];
            }
        }
        if ($action === 'reject') {
            $fields['rejection_reason'] = trim($comment);
        }
        if ($action === 'issue') {
            $fields['issued_on'] = date('Y-m-d');
            if (empty($decision['due_on']) && !empty($decision['effective_on'])) {
                $fields['due_on'] = $decision['effective_on'];
            }
        }
        $this->repo->updateFields((int) $decision['id'], $fields);
        $this->repo->addAction(
            (int) $decision['id'],
            $this->executive->userId(),
            $action,
            trim($comment) ?: null,
            $context !== null ? (int) $context['id'] : null,
            $context !== null ? (int) $context['delegator_user_id'] : null
        );
        ActivityLogger::log('executive.decision.' . $action, 'executive_decision', (int) $decision['id'], 'Decision ' . $action, [
            'from' => $decision['status'], 'to' => $target, 'comment' => $comment,
        ]);

        if (in_array($action, ['approve', 'reject'], true)) {
            $this->executive->notifyUser(
                (int) ($decision['created_by'] ?? 0) ?: null,
                $action === 'approve' ? 'Decision approved' : 'Decision rejected',
                $action === 'approve' ? 'تم اعتماد القرار' : 'تم رفض القرار',
                'Decision ' . $decision['reference'] . ' was ' . $action . 'd.',
                'تم تحديث حالة القرار ' . $decision['reference'] . '.',
                '/executive/decisions/' . (int) $decision['id'],
                $action === 'reject' ? 'high' : 'normal'
            );
        }
        if ($action === 'issue') {
            $this->executive->notifyMembership(
                !empty($decision['owner_membership_id']) ? (int) $decision['owner_membership_id'] : null,
                'Decision issued for implementation',
                'صدر قرار للتنفيذ',
                'Decision ' . $decision['reference'] . ' has been issued and assigned for implementation.',
                'صدر القرار ' . $decision['reference'] . ' وأسند تنفيذه.',
                '/executive/decisions/' . (int) $decision['id'],
                'high'
            );
        }
    }

    /** Explicit manager action: turn an issued decision into a linked task. */
    public function createImplementationTask(array $decision, array $input): int
    {
        if (!$this->executive->isManager() || !hasPermission('executive.tasks.manage')) {
            throw new RuntimeException('forbidden');
        }
        if (!in_array($decision['status'], ['issued', 'in_progress'], true)) {
            throw new RuntimeException('invalid_transition');
        }
        $assignee = !empty($input['assignee_membership_id']) ? (int) $input['assignee_membership_id'] : null;
        if ($assignee === null) {
            throw new RuntimeException('validation');
        }
        $id = $this->tasks->create([
            'title' => mb_substr('تنفيذ قرار: ' . $decision['subject'], 0, 200),
            'description' => (string) ($input['description'] ?? ('Implementation of decision ' . $decision['reference'])),
            'source' => 'decision',
            'source_id' => (int) $decision['id'],
            'priority' => (string) ($input['priority'] ?? 'high'),
            'department_id' => $decision['department_id'],
            'assignee_membership_id' => $assignee,
            'due_on' => $input['due_on'] ?? $decision['due_on'],
        ]);
        if ($decision['status'] === 'issued') {
            $this->repo->updateFields((int) $decision['id'], ['status' => 'in_progress']);
            $this->repo->addAction((int) $decision['id'], $this->executive->userId(), 'task_created', 'Implementation task #' . $id . ' created');
        }
        ActivityLogger::log('executive.decision.task_created', 'executive_decision', (int) $decision['id'], 'Implementation task created', ['task_id' => $id]);
        return $id;
    }

    private function dateOrNull(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        return $date === false ? null : $date->format('Y-m-d');
    }
}
