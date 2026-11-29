<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AccessGovernanceRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Offboarding: a recorded checklist that ends in an actual revocation.
 *
 * The checklist has two kinds of item. Human items (handover, assets,
 * knowledge transfer) must be ticked by a person. Access items (account
 * suspended, sessions revoked, MFA cleared) are performed by completion
 * itself, so they can never be ticked ahead of the act they describe.
 *
 * Completing a case deactivates the account, raises its session epoch (which
 * makes every live session fail the authorization guard on its next request),
 * clears MFA and forces a password change. Cancelling a case cancels the
 * checklist; it never reactivates an account, because cancellation is not an
 * undo of a revocation that did not happen.
 */
final class OffboardingService
{
    /** Human checklist items that must be done before completion. */
    public const HUMAN_TASKS = [
        'handover',
        'assets_returned',
        'data_transferred',
    ];

    /** Items performed by completion; never ticked by hand. */
    public const AUTOMATIC_TASKS = [
        'access_suspended',
        'sessions_revoked',
        'mfa_reset',
    ];

    public const TASKS = [
        'handover',
        'assets_returned',
        'data_transferred',
        'access_suspended',
        'sessions_revoked',
        'mfa_reset',
    ];

    public const STATUSES = ['open', 'completed', 'cancelled'];

    public function __construct(
        private readonly AccessGovernanceRepository $repo = new AccessGovernanceRepository(),
    ) {
    }

    /**
     * @return array{id:int,reference:string}
     */
    public function open(
        int $userId,
        string $reason,
        ?string $lastWorkingDay,
        ?int $reviewId,
        ?int $actorId
    ): array {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new RuntimeException('reason_required');
        }
        if (mb_strlen($reason) > 500) {
            throw new RuntimeException('field_too_long');
        }
        $user = $this->repo->user($userId);
        if ($user === null) {
            throw new RuntimeException('unknown_user');
        }
        if ((int) $user['is_active'] !== 1) {
            throw new RuntimeException('already_inactive');
        }
        if ($this->repo->openCaseExists($userId)) {
            throw new RuntimeException('open_case_exists');
        }
        $day = $this->date($lastWorkingDay);

        $reference = '';
        $id = DbTransaction::run(function () use ($userId, $reason, $day, $reviewId, $actorId, &$reference): int {
            $id = $this->repo->createCase([
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'user_id' => $userId,
                'status' => 'open',
                'last_working_day' => $day,
                'reason' => $reason,
                'review_id' => $reviewId,
                'opened_by' => $actorId,
                'opened_at' => date('Y-m-d H:i:s'),
            ]);
            $reference = sprintf('OB-%s-%05d', date('Y'), $id);
            $this->repo->setCaseReference($id, $reference);
            foreach (self::TASKS as $key) {
                $this->repo->insertTask($id, $key);
            }

            return $id;
        });

        ActivityLogger::log('offboarding.opened', 'offboarding_case', $id, 'Offboarding case opened', [
            'reference' => $reference,
            'user_id' => $userId,
        ]);

        return ['id' => $id, 'reference' => $reference];
    }

    /** @param array<string,mixed> $case */
    public function tick(array $case, string $taskKey, bool $done, ?string $note, ?int $actorId): void
    {
        if ((string) $case['status'] !== 'open') {
            throw new RuntimeException('invalid_transition');
        }
        if (!in_array($taskKey, self::TASKS, true)) {
            throw new RuntimeException('unknown_task');
        }
        if (in_array($taskKey, self::AUTOMATIC_TASKS, true)) {
            throw new RuntimeException('automatic_task');
        }
        $note = $note === null ? null : trim($note);
        if ($note !== null && mb_strlen($note) > 500) {
            throw new RuntimeException('field_too_long');
        }

        DbTransaction::run(function () use ($case, $taskKey, $done, $note, $actorId): void {
            $fresh = $this->repo->lockCase((int) $case['id']);
            if ($fresh === null) {
                throw new RuntimeException('case_not_found');
            }
            if ((string) $fresh['status'] !== 'open') {
                throw new RuntimeException('invalid_transition');
            }
            $this->repo->setTaskDone((int) $fresh['id'], $taskKey, $done, $note ?: null, $actorId, date('Y-m-d H:i:s'));
        });

        ActivityLogger::log(
            $done ? 'offboarding.task_done' : 'offboarding.task_reopened',
            'offboarding_case',
            (int) $case['id'],
            'Offboarding checklist item updated',
            ['task' => $taskKey]
        );
    }

    /** @param array<string,mixed> $case */
    public function complete(array $case, ?int $actorId): void
    {
        DbTransaction::run(function () use ($case, $actorId): void {
            $fresh = $this->repo->lockCase((int) $case['id']);
            if ($fresh === null) {
                throw new RuntimeException('case_not_found');
            }
            if ((string) $fresh['status'] !== 'open') {
                throw new RuntimeException('invalid_transition');
            }

            $done = [];
            foreach ($this->repo->tasks((int) $fresh['id']) as $task) {
                if ((int) $task['is_done'] === 1) {
                    $done[(string) $task['task_key']] = true;
                }
            }
            foreach (self::HUMAN_TASKS as $key) {
                if (!isset($done[$key])) {
                    throw new RuntimeException('checklist_incomplete');
                }
            }

            $at = date('Y-m-d H:i:s');
            $this->repo->revokeAccess((int) $fresh['user_id']);
            foreach (self::AUTOMATIC_TASKS as $key) {
                $this->repo->setTaskDone((int) $fresh['id'], $key, true, 'Performed when the case was completed.', $actorId, $at);
            }
            $this->repo->completeCase((int) $fresh['id'], $actorId, $at);
        });

        ActivityLogger::log('offboarding.completed', 'offboarding_case', (int) $case['id'], 'Offboarding completed and access revoked', [
            'user_id' => (int) $case['user_id'],
        ]);
    }

    /** @param array<string,mixed> $case */
    public function cancel(array $case, string $reason, ?int $actorId): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new RuntimeException('cancel_reason_required');
        }
        if (mb_strlen($reason) > 500) {
            throw new RuntimeException('field_too_long');
        }

        DbTransaction::run(function () use ($case, $reason, $actorId): void {
            $fresh = $this->repo->lockCase((int) $case['id']);
            if ($fresh === null) {
                throw new RuntimeException('case_not_found');
            }
            if ((string) $fresh['status'] !== 'open') {
                throw new RuntimeException('invalid_transition');
            }
            $this->repo->cancelCase((int) $fresh['id'], $actorId, $reason, date('Y-m-d H:i:s'));
        });

        ActivityLogger::log('offboarding.cancelled', 'offboarding_case', (int) $case['id'], 'Offboarding case cancelled', [
            'reason' => $reason,
        ]);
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
