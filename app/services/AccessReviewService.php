<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AccessGovernanceRepository;
use RuntimeException;

/**
 * Access reviews: one recorded cycle over the live accounts.
 *
 * The review does not guess which accounts are "stale" from an invented
 * inactivity threshold. It snapshots objective facts for every account the
 * scope covers -- role, permission count, last sign-in, whether MFA is on,
 * whether the account ever signed in -- and requires a named person to record
 * a decision and a reason for every non-keep decision. Completion is refused
 * while any account is still undecided.
 *
 * Completing a review with an `offboard` decision opens the matching
 * offboarding case, so a review finding is followed by an action rather than
 * filed away.
 */
final class AccessReviewService
{
    public const DECISIONS = ['pending', 'keep', 'reduce', 'suspend', 'offboard'];
    public const SCOPES = ['all', 'privileged'];
    public const STATUSES = ['draft', 'completed'];

    public function __construct(
        private readonly AccessGovernanceRepository $repo = new AccessGovernanceRepository(),
        private readonly OffboardingService $offboarding = new OffboardingService(),
    ) {
    }

    /**
     * @return array{id:int,reference:string,accounts:int}
     */
    public function start(string $title, string $scope, ?int $actorId, ?string $notes = null): array
    {
        $title = trim($title);
        if (mb_strlen($title) < 5) {
            throw new RuntimeException('title_required');
        }
        if (mb_strlen($title) > 190) {
            throw new RuntimeException('title_too_long');
        }
        if (!in_array($scope, self::SCOPES, true)) {
            throw new RuntimeException('invalid_scope');
        }
        $notes = $notes === null ? null : trim($notes);
        if ($notes !== null && mb_strlen($notes) > 500) {
            throw new RuntimeException('field_too_long');
        }

        $candidates = $this->repo->candidates($scope);
        if ($candidates === []) {
            throw new RuntimeException('no_accounts');
        }

        $reference = '';
        $id = DbTransaction::run(function () use ($title, $scope, $actorId, $notes, $candidates, &$reference): int {
            $id = $this->repo->createReview([
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'title' => $title,
                'scope' => $scope,
                'status' => 'draft',
                'started_by' => $actorId,
                'started_at' => date('Y-m-d H:i:s'),
                'notes' => $notes,
            ]);
            $reference = sprintf('AR-%s-%05d', date('Y'), $id);
            $this->repo->setReviewReference($id, $reference);
            foreach ($candidates as $candidate) {
                $this->repo->insertDecision($id, $candidate);
            }

            return $id;
        });

        ActivityLogger::log('access_review.started', 'access_review', $id, 'Access review started', [
            'reference' => $reference,
            'scope' => $scope,
            'accounts' => count($candidates),
        ]);

        return ['id' => $id, 'reference' => $reference, 'accounts' => count($candidates)];
    }

    /** @param array<string,mixed> $review */
    public function decide(array $review, int $userId, string $decision, string $reason, ?int $actorId): void
    {
        if ((string) $review['status'] !== 'draft') {
            throw new RuntimeException('invalid_transition');
        }
        if (!in_array($decision, self::DECISIONS, true) || $decision === 'pending') {
            throw new RuntimeException('invalid_decision');
        }
        $reason = trim($reason);
        if ($decision !== 'keep' && mb_strlen($reason) < 5) {
            throw new RuntimeException('reason_required');
        }
        if (mb_strlen($reason) > 500) {
            throw new RuntimeException('field_too_long');
        }
        $row = $this->repo->decision((int) $review['id'], $userId);
        if ($row === null) {
            throw new RuntimeException('unknown_account');
        }

        DbTransaction::run(function () use ($review, $row, $decision, $reason, $actorId): void {
            $fresh = $this->repo->lockReview((int) $review['id']);
            if ($fresh === null) {
                throw new RuntimeException('review_not_found');
            }
            if ((string) $fresh['status'] !== 'draft') {
                throw new RuntimeException('invalid_transition');
            }
            $this->repo->setDecision(
                (int) $row['id'],
                $decision,
                $reason === '' ? null : $reason,
                $actorId,
                date('Y-m-d H:i:s')
            );
        });

        ActivityLogger::log('access_review.decision', 'access_review', (int) $review['id'], 'Access review decision recorded', [
            'user_id' => $userId,
            'decision' => $decision,
        ]);
    }

    /**
     * @param array<string,mixed> $review
     * @return array{offboarding:int,skipped:int}
     */
    public function complete(array $review, ?int $actorId): array
    {
        $opened = 0;
        $skipped = 0;

        DbTransaction::run(function () use ($review, $actorId, &$opened, &$skipped): void {
            $fresh = $this->repo->lockReview((int) $review['id']);
            if ($fresh === null) {
                throw new RuntimeException('review_not_found');
            }
            if ((string) $fresh['status'] !== 'draft') {
                throw new RuntimeException('invalid_transition');
            }
            if ($this->repo->pendingCount((int) $fresh['id']) > 0) {
                throw new RuntimeException('decisions_pending');
            }

            $this->repo->completeReview((int) $fresh['id'], $actorId, date('Y-m-d H:i:s'));

            foreach ($this->repo->offboardTargets((int) $fresh['id']) as $target) {
                $userId = (int) $target['user_id'];
                $user = $this->repo->user($userId);
                if ($user === null || (int) $user['is_active'] !== 1) {
                    $skipped++;
                    continue;
                }
                $reason = trim((string) ($target['reason'] ?? ''));
                if (mb_strlen($reason) < 5) {
                    $reason = 'Access review decided this account should be offboarded.';
                }
                try {
                    $this->offboarding->open($userId, $reason, null, (int) $fresh['id'], $actorId);
                    $opened++;
                } catch (RuntimeException $e) {
                    // An open case already exists, or the account changed while
                    // the review was open. Neither is a reason to lose the
                    // completed review.
                    $skipped++;
                }
            }
        });

        ActivityLogger::log('access_review.completed', 'access_review', (int) $review['id'], 'Access review completed', [
            'offboarding_opened' => $opened,
            'skipped' => $skipped,
        ]);

        return ['offboarding' => $opened, 'skipped' => $skipped];
    }
}
