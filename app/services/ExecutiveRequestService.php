<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ExecutiveRequestRepository;
use RuntimeException;

/** Administrative requests: submission, routing, decision and completion. */
final class ExecutiveRequestService
{
    public const CATEGORIES = ['administrative', 'maintenance', 'resources', 'academic', 'student', 'departmental', 'general'];

    public function __construct(
        private readonly ExecutiveRequestRepository $repo = new ExecutiveRequestRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
    ) {
    }

    public function canView(array $request): bool
    {
        $userId = $this->executive->userId();
        return $this->executive->isManager()
            || $this->executive->can('executive.requests.process')
            || (int) $request['requester_id'] === $userId
            || (int) ($request['assignee_id'] ?? 0) === $userId;
    }

    public function create(array $input): int
    {
        $subject = trim((string) ($input['subject'] ?? ''));
        $category = (string) ($input['category'] ?? 'administrative');
        if ($subject === '' || mb_strlen($subject) > 200 || !in_array($category, self::CATEGORIES, true)) {
            throw new RuntimeException('validation');
        }
        $priority = (string) ($input['priority'] ?? 'normal');
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) {
            throw new RuntimeException('validation');
        }
        $due = trim((string) ($input['due_on'] ?? ''));
        if ($due !== '' && \DateTimeImmutable::createFromFormat('Y-m-d', $due) === false) {
            throw new RuntimeException('validation');
        }
        [$id, $reference] = ExecutiveTransaction::run(function () use ($subject, $input, $category, $priority, $due): array {
            $id = $this->repo->create([
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'subject' => $subject,
                'description' => trim((string) ($input['description'] ?? '')) ?: null,
                'category' => $category,
                'requester' => $this->executive->userId(),
                'department' => !empty($input['department_id']) ? (int) $input['department_id'] : null,
                'assignee' => null,
                'priority' => $priority,
                'due_on' => $due !== '' ? $due : null,
            ]);
            $reference = $this->executive->recordReference('R', $id);
            $this->repo->setReference($id, $reference);
            return [$id, $reference];
        });
        ActivityLogger::log('executive.request.created', 'executive_request', $id, 'Administrative request submitted', ['reference' => $reference, 'category' => $category]);
        $this->executive->notifyManagers(
            'New administrative request',
            'طلب إداري جديد',
            'Request ' . $reference . ' was submitted: ' . $subject,
            'تم تقديم الطلب ' . $reference . ': ' . $subject,
            '/executive/requests/' . $id
        );
        return $id;
    }

    public function assign(array $request, int $assigneeId): void
    {
        $this->requireProcessor();
        if ($assigneeId <= 0) {
            throw new RuntimeException('validation');
        }
        $this->repo->updateFields((int) $request['id'], ['assignee_id' => $assigneeId, 'status' => 'review']);
        ActivityLogger::log('executive.request.assigned', 'executive_request', (int) $request['id'], 'Request routed to reviewer', ['assignee_id' => $assigneeId]);
        $this->executive->notifyUser(
            $assigneeId,
            'Request assigned for review',
            'طلب إداري للمراجعة',
            'Request ' . $request['reference'] . ' was assigned to you.',
            'تم إسناد الطلب ' . $request['reference'] . ' إليك للمراجعة.',
            '/executive/requests/' . (int) $request['id']
        );
    }

    public function decide(array $request, bool $approve, string $note): void
    {
        $this->requireProcessor();
        if (!in_array($request['status'], ['submitted', 'review'], true)) {
            throw new RuntimeException('invalid_transition');
        }
        if (!$approve && trim($note) === '') {
            throw new RuntimeException('reason_required');
        }
        $context = $this->executive->authorityContext('executive.requests.process');
        $this->repo->updateFields((int) $request['id'], [
            'status' => $approve ? 'approved' : 'rejected',
            'decided_by' => $this->executive->userId(),
            'decided_at' => date('Y-m-d H:i:s'),
            'acting_delegation_id' => $context !== null ? (int) $context['id'] : null,
            'decided_for_user_id' => $context !== null ? (int) $context['delegator_user_id'] : null,
            'decision_note' => trim($note) ?: null,
        ]);
        ActivityLogger::log('executive.request.' . ($approve ? 'approved' : 'rejected'), 'executive_request', (int) $request['id'], 'Request decided', ['note' => $note]);
        $this->executive->notifyUser(
            (int) ($request['requester_id'] ?? 0) ?: null,
            $approve ? 'Request approved' : 'Request rejected',
            $approve ? 'تم اعتماد الطلب' : 'تم رفض الطلب',
            'Request ' . $request['reference'] . ' was ' . ($approve ? 'approved' : 'rejected') . '.',
            'تم ' . ($approve ? 'اعتماد' : 'رفض') . ' الطلب ' . $request['reference'] . '.',
            '/executive/requests/' . (int) $request['id'],
            $approve ? 'normal' : 'high'
        );
    }

    public function advance(array $request, string $target): void
    {
        $this->requireProcessor();
        $allowed = match ($request['status']) {
            'approved' => ['in_progress'],
            'in_progress' => ['completed'],
            'completed' => ['closed'],
            default => [],
        };
        if (!in_array($target, $allowed, true)) {
            throw new RuntimeException('invalid_transition');
        }
        $this->repo->updateFields((int) $request['id'], ['status' => $target]);
        ActivityLogger::log('executive.request.' . $target, 'executive_request', (int) $request['id'], 'Request moved to ' . $target);
        if (in_array($target, ['completed', 'closed'], true)) {
            $this->executive->notifyUser(
                (int) ($request['requester_id'] ?? 0) ?: null,
                'Request updated',
                'تم تحديث الطلب',
                'Request ' . $request['reference'] . ' is now ' . $target . '.',
                'أصبحت حالة الطلب ' . $request['reference'] . ': ' . $target . '.',
                '/executive/requests/' . (int) $request['id']
            );
        }
    }

    private function requireProcessor(): void
    {
        if (!$this->executive->can('executive.requests.process')) {
            throw new RuntimeException('forbidden');
        }
    }
}
