<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ExecutiveTaskRepository;
use RuntimeException;

/**
 * Executive task lifecycle. A task is completed only by an authorised
 * verification step -- never by reaching 100% or by passing its due date.
 */
final class ExecutiveTaskService
{
    private const TRANSITIONS = [
        'new' => ['acknowledged', 'in_progress', 'on_hold', 'cancelled'],
        'assigned' => ['acknowledged', 'in_progress', 'on_hold', 'cancelled'],
        'acknowledged' => ['in_progress', 'on_hold', 'cancelled'],
        'in_progress' => ['awaiting_review', 'on_hold', 'cancelled'],
        'returned' => ['in_progress', 'awaiting_review', 'cancelled'],
        'awaiting_review' => ['returned'],
        'on_hold' => ['in_progress', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly ExecutiveTaskRepository $repo = new ExecutiveTaskRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
    ) {
    }

    public function canView(array $task): bool
    {
        return $this->executive->canViewAll()
            || (int) ($task['created_by'] ?? 0) === $this->executive->userId()
            || (int) ($task['assignee_user_id'] ?? 0) === $this->executive->userId();
    }

    public function create(array $input): int
    {
        if (!$this->executive->can('executive.tasks.manage')) {
            throw new RuntimeException('forbidden');
        }
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 200) {
            throw new RuntimeException('validation');
        }
        $priority = (string) ($input['priority'] ?? 'normal');
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent', 'critical'], true)) {
            throw new RuntimeException('validation');
        }
        $assignee = !empty($input['assignee_membership_id']) ? (int) $input['assignee_membership_id'] : null;
        $department = !empty($input['department_id']) ? (int) $input['department_id'] : null;
        $due = $this->dateOrNull($input['due_on'] ?? null);
        $start = $this->dateOrNull($input['start_on'] ?? null);
        if ($due !== null && $start !== null && $due < $start) {
            throw new RuntimeException('validation');
        }
        $status = $assignee !== null ? 'assigned' : 'new';

        [$id, $reference] = ExecutiveTransaction::run(function () use ($title, $input, $priority, $assignee, $department, $due, $start, $status): array {
            $id = $this->repo->create([
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'title' => $title,
                'description' => trim((string) ($input['description'] ?? '')) ?: null,
                'source' => (string) ($input['source'] ?? 'manual'),
                'source_id' => !empty($input['source_id']) ? (int) $input['source_id'] : null,
                'priority' => $priority,
                'status' => $status,
                'department_id' => $department,
                'assignee' => $assignee,
                'created_by' => $this->executive->userId(),
                'start_on' => $start,
                'due_on' => $due,
            ]);
            $reference = $this->executive->recordReference('T', $id);
            $this->repo->setReference($id, $reference);
            $this->repo->addUpdate($id, 'created', null, $status, 0, 'Task created', $this->executive->userId());
            return [$id, $reference];
        });

        ActivityLogger::log('executive.task.created', 'executive_task', $id, 'Executive task created', [
            'reference' => $reference, 'assignee_membership_id' => $assignee, 'priority' => $priority,
        ]);
        $this->executive->notifyMembership(
            $assignee,
            'New executive task',
            'مهمة تنفيذية جديدة',
            'You have been assigned task ' . $reference . ': ' . $title,
            'تم إسناد المهمة ' . $reference . ' إليك: ' . $title,
            '/executive/tasks/' . $id,
            $priority === 'urgent' || $priority === 'critical' ? 'high' : 'normal'
        );
        return $id;
    }

    public function updateDetails(array $task, array $input): void
    {
        if (!$this->executive->can('executive.tasks.manage')) {
            throw new RuntimeException('forbidden');
        }
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 200) {
            throw new RuntimeException('validation');
        }
        $priority = (string) ($input['priority'] ?? $task['priority']);
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent', 'critical'], true)) {
            throw new RuntimeException('validation');
        }
        $due = $this->dateOrNull($input['due_on'] ?? null);
        $oldDue = $task['due_on'];
        $this->repo->updateFields((int) $task['id'], [
            'title' => $title,
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'priority' => $priority,
            'department_id' => !empty($input['department_id']) ? (int) $input['department_id'] : null,
            'start_on' => $this->dateOrNull($input['start_on'] ?? null),
            'due_on' => $due,
        ]);
        if ((string) $oldDue !== (string) $due) {
            $this->repo->addUpdate((int) $task['id'], 'status', (string) $task['status'], (string) $task['status'], null, 'Deadline changed from ' . ($oldDue ?? 'none') . ' to ' . ($due ?? 'none'), $this->executive->userId());
            ActivityLogger::log('executive.task.deadline_changed', 'executive_task', (int) $task['id'], 'Task deadline changed', ['from' => $oldDue, 'to' => $due]);
        }
        ActivityLogger::log('executive.task.updated', 'executive_task', (int) $task['id'], 'Task details updated');
    }

    public function assign(array $task, ?int $membershipId): void
    {
        if (!$this->executive->can('executive.tasks.manage')) {
            throw new RuntimeException('forbidden');
        }
        $old = $task['assignee_membership_id'];
        $status = in_array($task['status'], ['new'], true) ? 'assigned' : $task['status'];
        $this->repo->updateFields((int) $task['id'], [
            'assignee_membership_id' => $membershipId,
            'status' => $membershipId !== null && $task['status'] === 'new' ? 'assigned' : $status,
        ]);
        $this->repo->addUpdate((int) $task['id'], 'assignment', (string) $task['status'], $status, null, $membershipId === null ? 'Assignment removed' : 'Task reassigned', $this->executive->userId());
        ActivityLogger::log('executive.task.assigned', 'executive_task', (int) $task['id'], 'Task ownership changed', ['from' => $old, 'to' => $membershipId]);
        $this->executive->notifyMembership(
            $membershipId,
            'Executive task assigned',
            'تم إسناد مهمة تنفيذية',
            'Task ' . $task['reference'] . ' has been assigned to you.',
            'تم إسناد المهمة ' . $task['reference'] . ' إليك.',
            '/executive/tasks/' . (int) $task['id']
        );
    }

    public function changeStatus(array $task, string $target, string $comment = ''): void
    {
        $manager = $this->executive->isManager() || $this->executive->can('executive.tasks.manage');
        $userId = $this->executive->userId();
        $isAssignee = (int) ($task['assignee_user_id'] ?? 0) === $userId;
        if (!$manager && !$isAssignee) {
            throw new RuntimeException('forbidden');
        }
        if (!in_array($target, self::TRANSITIONS[$task['status']] ?? [], true)) {
            throw new RuntimeException('invalid_transition');
        }
        if (in_array($target, ['on_hold', 'cancelled', 'returned'], true) && !$manager) {
            throw new RuntimeException('forbidden');
        }
        if ($target === 'returned' && trim($comment) === '') {
            throw new RuntimeException('reason_required');
        }
        if ($target === 'cancelled' && trim($comment) === '') {
            throw new RuntimeException('reason_required');
        }

        $fields = ['status' => $target];
        if ($target === 'awaiting_review') {
            $fields['submitted_at'] = date('Y-m-d H:i:s');
        }
        if ($target === 'cancelled') {
            $fields['cancel_reason'] = trim($comment);
        }
        if ($target === 'in_progress' && (int) $task['progress'] === 0 && !$isAssignee) {
            $fields['progress'] = max(1, (int) $task['progress']);
        }
        $this->repo->updateFields((int) $task['id'], $fields);
        $this->repo->addUpdate((int) $task['id'], 'status', (string) $task['status'], $target, null, trim($comment) !== '' ? trim($comment) : null, $userId);
        ActivityLogger::log('executive.task.status', 'executive_task', (int) $task['id'], 'Task status changed', [
            'from' => $task['status'], 'to' => $target, 'comment' => $comment,
        ]);

        if ($target === 'awaiting_review') {
            $this->executive->notifyManagers(
                'Task awaiting review',
                'مهمة بانتظار المراجعة',
                'Task ' . $task['reference'] . ' was submitted for review.',
                'تم تقديم المهمة ' . $task['reference'] . ' للمراجعة.',
                '/executive/tasks/' . (int) $task['id']
            );
        }
        if ($target === 'returned') {
            $this->executive->notifyMembership(
                $task['assignee_membership_id'] !== null ? (int) $task['assignee_membership_id'] : null,
                'Task returned for revision',
                'أعيدت المهمة للمراجعة',
                'Task ' . $task['reference'] . ' was returned: ' . $comment,
                'أعيدت المهمة ' . $task['reference'] . ': ' . $comment,
                '/executive/tasks/' . (int) $task['id'],
                'high'
            );
        }
    }

    public function updateProgress(array $task, int $progress, string $note): void
    {
        $manager = $this->executive->isManager() || $this->executive->can('executive.tasks.manage');
        $isAssignee = (int) ($task['assignee_user_id'] ?? 0) === $this->executive->userId();
        if (!$manager && !$isAssignee) {
            throw new RuntimeException('forbidden');
        }
        if (in_array($task['status'], ['completed', 'cancelled'], true)) {
            throw new RuntimeException('invalid_transition');
        }
        if ($progress < 0 || $progress > 100) {
            throw new RuntimeException('validation');
        }
        $this->repo->updateFields((int) $task['id'], ['progress' => $progress]);
        $this->repo->addUpdate((int) $task['id'], 'progress', null, null, $progress, trim($note) ?: null, $this->executive->userId());
        ActivityLogger::log('executive.task.progress', 'executive_task', (int) $task['id'], 'Task progress updated', ['progress' => $progress]);
    }

    public function addComment(array $task, string $comment): void
    {
        if (!$this->canView($task) || trim($comment) === '') {
            throw new RuntimeException('forbidden');
        }
        $this->repo->addUpdate((int) $task['id'], 'comment', null, null, null, trim($comment), $this->executive->userId());
    }

    public function verify(array $task, string $note): void
    {
        if (!$this->executive->can('executive.tasks.review')) {
            throw new RuntimeException('forbidden');
        }
        if ($task['status'] !== 'awaiting_review') {
            throw new RuntimeException('invalid_transition');
        }
        $context = $this->executive->authorityContext('executive.tasks.review');
        $delegationId = $context !== null ? (int) $context['id'] : null;
        $actingFor = $context !== null ? (int) $context['delegator_user_id'] : null;
        $this->repo->updateFields((int) $task['id'], [
            'status' => 'completed',
            'progress' => 100,
            'completed_at' => date('Y-m-d H:i:s'),
            'verified_by' => $this->executive->userId(),
            'verified_at' => date('Y-m-d H:i:s'),
            'acting_delegation_id' => $delegationId,
            'verified_for_user_id' => $actingFor,
            'completion_note' => trim($note) ?: null,
        ]);
        $this->repo->addUpdate((int) $task['id'], 'review', 'awaiting_review', 'completed', 100, trim($note) ?: 'Completion verified', $this->executive->userId(), $delegationId, $actingFor);
        ActivityLogger::log('executive.task.verified', 'executive_task', (int) $task['id'], 'Task completion verified', ['note' => $note]);
        $this->executive->notifyMembership(
            $task['assignee_membership_id'] !== null ? (int) $task['assignee_membership_id'] : null,
            'Task completion verified',
            'تم اعتماد إنجاز المهمة',
            'Task ' . $task['reference'] . ' was reviewed and completed.',
            'تمت مراجعة المهمة ' . $task['reference'] . ' واعتماد إنجازها.',
            '/executive/tasks/' . (int) $task['id']
        );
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
