<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ExecutiveRepository;
use App\Repositories\ExecutiveTaskRepository;
use RuntimeException;

/**
 * Shared Executive Office concerns: scoped access, membership validity,
 * reference numbers, notifications, organisation setup and due reminders.
 *
 * Authorisation is decided here and in the domain services, never only by a
 * hidden button. Route middleware remains the first gate; these checks are
 * the second, record-level gate.
 */
final class ExecutiveService
{
    private ?ExecutiveAuthorityService $authority = null;

    public function __construct(
        private readonly ExecutiveRepository $repo = new ExecutiveRepository(),
        private readonly ExecutiveTaskRepository $tasks = new ExecutiveTaskRepository(),
        private readonly InAppNotificationService $notifications = new InAppNotificationService(),
    ) {
        // Membership expiry is recalculated on every Executive Office request,
        // so a temporary membership cannot retain access after its end date.
        $this->repo->expireMemberships();
    }

    public function userId(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    public function isManager(): bool
    {
        return hasPermission('executive.manage');
    }

    /** Effective authority: own role permission plus any in-date delegation. */
    public function can(string $permission): bool
    {
        return $this->authority()->can($permission);
    }

    /** The delegation granting an action, or null for the user's own authority. */
    public function authorityContext(string $permission): ?array
    {
        return $this->authority()->context($permission);
    }

    private function authority(): ExecutiveAuthorityService
    {
        return $this->authority ??= new ExecutiveAuthorityService();
    }

    public function membership(): ?array
    {
        return $this->repo->activeMembershipForUser($this->userId());
    }

    public function membershipId(): ?int
    {
        $membership = $this->membership();
        return $membership === null ? null : (int) $membership['id'];
    }

    public function canViewAll(): bool
    {
        return $this->isManager()
            || $this->can('executive.tasks.manage')
            || $this->can('executive.tasks.review');
    }

    public function position(int $id): ?array
    {
        return $this->repo->position($id);
    }

    public function department(int $id): ?array
    {
        return $this->repo->department($id);
    }

    /** @return array<int, array<string, mixed>> */
    public function membershipOptions(): array
    {
        return $this->repo->assignableMemberships();
    }

    public function recordReference(string $prefix, int $id): string
    {
        return sprintf('EXE-%s-%s-%04d', $prefix, date('Y'), $id);
    }

    public function notifyUser(?int $userId, string $titleEn, string $titleAr, string $bodyEn, string $bodyAr, string $link, string $priority = 'normal'): void
    {
        if ($userId === null || $userId <= 0) {
            return;
        }
        $this->notifications->notify($userId, $titleEn, $titleAr, $bodyEn, $bodyAr, $link, 'system', $priority);
    }

    public function notifyMembership(?int $membershipId, string $titleEn, string $titleAr, string $bodyEn, string $bodyAr, string $link, string $priority = 'normal'): void
    {
        if ($membershipId === null) {
            return;
        }
        $membership = $this->repo->membership($membershipId);
        if ($membership !== null && !empty($membership['user_id'])) {
            $this->notifyUser((int) $membership['user_id'], $titleEn, $titleAr, $bodyEn, $bodyAr, $link, $priority);
        }
    }

    public function notifyManagers(string $titleEn, string $titleAr, string $bodyEn, string $bodyAr, string $link): void
    {
        $this->notifications->notifyAdmins('executive', $titleEn, $titleAr, $bodyEn, $bodyAr, $link, 'system', 'high');
    }

    public function savePosition(?int $id, string $nameEn, string $nameAr, string $code, int $rank, bool $executive, bool $active): int
    {
        $nameEn = trim($nameEn);
        $nameAr = trim($nameAr);
        $code = trim($code);
        if ($nameEn === '' || $nameAr === '' || !preg_match('/^[a-z][a-z0-9_]{1,39}$/', $code)) {
            throw new RuntimeException('validation');
        }
        if ($rank < 1 || $rank > 999) {
            throw new RuntimeException('validation');
        }
        try {
            $saved = $this->repo->savePosition($id, $code, $nameEn, $nameAr, $rank, $executive, $active);
        } catch (\PDOException $e) {
            throw new RuntimeException('duplicate', 0, $e);
        }
        ActivityLogger::log('executive.position.saved', 'executive_position', $saved, 'Executive position saved', ['code' => $code]);
        return $saved;
    }

    public function saveDepartment(?int $id, string $nameEn, string $nameAr, string $code, ?int $parentId, bool $active): int
    {
        $nameEn = trim($nameEn);
        $nameAr = trim($nameAr);
        $code = trim($code);
        if ($nameEn === '' || $nameAr === '' || !preg_match('/^[a-z][a-z0-9_]{1,39}$/', $code)) {
            throw new RuntimeException('validation');
        }
        if ($id !== null && $parentId === $id) {
            throw new RuntimeException('cycle');
        }
        if ($parentId !== null && $this->repo->department($parentId) === null) {
            throw new RuntimeException('validation');
        }
        if ($id !== null && $parentId !== null && $this->isDescendant($parentId, $id)) {
            throw new RuntimeException('cycle');
        }
        try {
            $saved = $this->repo->saveDepartment($id, $code, $nameEn, $nameAr, $parentId, $active);
        } catch (\PDOException $e) {
            throw new RuntimeException('duplicate', 0, $e);
        }
        ActivityLogger::log('executive.department.saved', 'executive_department', $saved, 'Executive department saved', ['code' => $code]);
        return $saved;
    }

    public function saveMembership(?int $id, ?int $userId, ?int $teacherId, int $positionId, ?int $departmentId, string $startsOn, ?string $endsOn, string $status, string $notes): int
    {
        if ($userId === null && $teacherId === null) {
            throw new RuntimeException('identity_required');
        }
        if ($this->repo->position($positionId) === null) {
            throw new RuntimeException('validation');
        }
        if ($departmentId !== null && $this->repo->department($departmentId) === null) {
            throw new RuntimeException('validation');
        }
        if (!in_array($status, ['active', 'suspended', 'ended'], true)) {
            throw new RuntimeException('validation');
        }
        $start = \DateTimeImmutable::createFromFormat('Y-m-d', $startsOn);
        if ($start === false) {
            throw new RuntimeException('validation');
        }
        $end = null;
        if ($endsOn !== null && $endsOn !== '') {
            $end = \DateTimeImmutable::createFromFormat('Y-m-d', $endsOn);
            if ($end === false || $end < $start) {
                throw new RuntimeException('validation');
            }
        }
        if ($this->repo->hasOverlappingActiveMembership($userId, $teacherId, $positionId, $startsOn, $end?->format('Y-m-d'), $id)) {
            throw new RuntimeException('duplicate');
        }
        $data = [
            'user' => $userId, 'teacher' => $teacherId, 'position' => $positionId,
            'department' => $departmentId, 'starts' => $startsOn, 'ends' => $end?->format('Y-m-d'),
            'status' => $status, 'notes' => $notes !== '' ? $notes : null,
            'created_by' => $this->userId(),
        ];
        if ($id === null) {
            $saved = $this->repo->createMembership($data);
        } else {
            $this->repo->updateMembership($id, $data);
            $saved = $id;
        }
        ActivityLogger::log('executive.membership.saved', 'executive_membership', $saved, 'Executive membership saved', [
            'user_id' => $userId, 'teacher_id' => $teacherId, 'position_id' => $positionId, 'status' => $status,
        ]);
        return $saved;
    }

    public function endMembership(int $id): void
    {
        $membership = $this->repo->membership($id);
        if ($membership === null) {
            throw new RuntimeException('not_found');
        }
        $this->repo->updateMembership($id, [
            'user' => $membership['user_id'] ?: null, 'teacher' => $membership['teacher_id'] ?: null,
            'position' => (int) $membership['position_id'], 'department' => $membership['department_id'] ?: null,
            'starts' => $membership['starts_on'], 'ends' => date('Y-m-d'),
            'status' => 'ended', 'notes' => $membership['notes'],
        ]);
        ActivityLogger::log('executive.membership.ended', 'executive_membership', $id, 'Executive membership ended');
    }

    /**
     * Send due-soon and overdue notifications exactly once per task/threshold.
     * Called by the manager action and by the authenticated scheduled endpoint.
     */
    public function runReminders(): int
    {
        $sent = 0;
        $days = (int) SettingsService::get(ExecutiveSetupService::REMINDER_DAYS, ExecutiveSetupService::DEFAULT_REMINDER_DAYS);
        $days = $days >= 1 && $days <= 30 ? $days : ExecutiveSetupService::DEFAULT_REMINDER_DAYS;
        foreach ($this->repo->taskReminderCandidates($days) as $task) {
            if ($this->repo->reminderAlreadySent('task_due', (int) $task['id'], $days)) {
                continue;
            }
            $this->notifyMembership(
                (int) $task['assignee_membership_id'],
                'Executive task due soon',
                'مهمة تنفيذية تقترب من موعدها',
                'Task ' . $task['reference'] . ' is due on ' . $task['due_on'] . '.',
                'المهمة ' . $task['reference'] . ' مستحقة في ' . $task['due_on'] . '.',
                '/executive/tasks/' . (int) $task['id'],
                'high'
            );
            $this->repo->recordReminder('task_due', (int) $task['id'], $days);
            $sent++;
        }
        foreach ($this->repo->overdueTaskReminders() as $task) {
            if ($this->repo->reminderAlreadySent('task_overdue', (int) $task['id'], 1)) {
                continue;
            }
            $this->notifyMembership(
                (int) $task['assignee_membership_id'],
                'Executive task overdue',
                'مهمة تنفيذية متأخرة',
                'Task ' . $task['reference'] . ' became overdue on ' . $task['due_on'] . '.',
                'المهمة ' . $task['reference'] . ' تأخرت عن موعد ' . $task['due_on'] . '.',
                '/executive/tasks/' . (int) $task['id'],
                'high'
            );
            $this->notifyManagers(
                'Executive task overdue',
                'مهمة تنفيذية متأخرة',
                'Task ' . $task['reference'] . ' is overdue. Follow-up is required.',
                'المهمة ' . $task['reference'] . ' متأخرة وتتطلب متابعة.',
                '/executive/follow-up'
            );
            $this->repo->recordReminder('task_overdue', (int) $task['id'], 1);
            $sent++;
        }
        return $sent;
    }

    private function isDescendant(int $candidateParent, int $departmentId): bool
    {
        $seen = [];
        $cursor = $candidateParent;
        while ($cursor !== null && !isset($seen[$cursor])) {
            $seen[$cursor] = true;
            if ($cursor === $departmentId) {
                return true;
            }
            $department = $this->repo->department($cursor);
            $cursor = $department === null || $department['parent_id'] === null ? null : (int) $department['parent_id'];
        }
        return false;
    }
}
