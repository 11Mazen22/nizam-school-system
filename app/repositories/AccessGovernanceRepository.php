<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Access reviews and offboarding persistence.
 *
 * The review stores a snapshot of each account's facts at review time (role,
 * permission count, last sign-in, MFA state) so the decision can be read later
 * even after the account changes. The snapshot is not a live join; that is the
 * point of a review record.
 */
final class AccessGovernanceRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    // ------------------------------------------------------------ reviews

    /** @param array{status?:string,q?:string} $filters @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public function paginateReviews(array $filters, int $page = 1, int $perPage = 20): array
    {
        $where = [];
        $params = [];
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'r.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(r.reference LIKE :q1 OR r.title LIKE :q2)';
            $like = '%' . $filters['q'] . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
        }
        $clause = $where === [] ? '1 = 1' : implode(' AND ', $where);

        $count = $this->db->prepare("SELECT COUNT(*) FROM access_reviews r WHERE {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT r.*, u.full_name AS starter_name,
                    (SELECT COUNT(*) FROM access_review_decisions d WHERE d.review_id = r.id) AS account_count,
                    (SELECT COUNT(*) FROM access_review_decisions d WHERE d.review_id = r.id AND d.decision = 'pending') AS pending_count,
                    (SELECT COUNT(*) FROM access_review_decisions d WHERE d.review_id = r.id AND d.decision = 'offboard') AS offboard_count
             FROM access_reviews r
             LEFT JOIN users u ON u.id = r.started_by
             WHERE {$clause}
             ORDER BY r.started_at DESC, r.id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function findReview(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, u.full_name AS starter_name, c.full_name AS completer_name
             FROM access_reviews r
             LEFT JOIN users u ON u.id = r.started_by
             LEFT JOIN users c ON c.id = r.completed_by
             WHERE r.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function lockReview(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM access_reviews WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createReview(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO access_reviews (reference, title, scope, status, started_by, started_at, notes)
             VALUES (:reference, :title, :scope, :status, :started_by, :started_at, :notes)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setReviewReference(int $id, string $reference): void
    {
        $this->db->prepare('UPDATE access_reviews SET reference = :reference WHERE id = :id')
            ->execute(['reference' => $reference, 'id' => $id]);
    }

    public function completeReview(int $id, ?int $actorId, string $at): void
    {
        $this->db->prepare(
            "UPDATE access_reviews SET status = 'completed', completed_by = :actor, completed_at = :at WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'id' => $id]);
    }

    /**
     * Snapshot the accounts a review must cover. `privileged` is a named role
     * set (the roles that can administer the system), not an invented
     * permission-count threshold.
     *
     * @return list<array<string,mixed>>
     */
    public function candidates(string $scope): array
    {
        $privileged = ['admin', 'owner', 'principal', 'director'];
        $params = [];
        $extra = '';
        if ($scope === 'privileged') {
            $placeholders = [];
            foreach ($privileged as $i => $code) {
                $placeholders[] = ':role' . $i;
                $params['role' . $i] = $code;
            }
            $extra = ' AND r.code IN (' . implode(', ', $placeholders) . ')';
        }

        $stmt = $this->db->prepare(
            "SELECT u.id AS user_id, u.username, u.full_name, r.code AS role_code,
                    (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = u.role_id) AS permission_count,
                    u.last_login_at,
                    CASE WHEN u.mfa_enabled_at IS NULL THEN 0 ELSE 1 END AS mfa_enabled,
                    CASE WHEN u.last_login_at IS NULL THEN 1 ELSE 0 END AS never_signed_in
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.is_active = 1{$extra}
             ORDER BY u.id ASC"
        );
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    public function insertDecision(int $reviewId, array $candidate): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO access_review_decisions
               (review_id, user_id, role_code, permission_count, last_login_at, mfa_enabled, never_signed_in, decision)
             VALUES (:review_id, :user_id, :role_code, :permission_count, :last_login_at, :mfa_enabled, :never_signed_in, 'pending')"
        );
        $stmt->execute([
            'review_id' => $reviewId,
            'user_id' => (int) $candidate['user_id'],
            'role_code' => $candidate['role_code'],
            'permission_count' => (int) $candidate['permission_count'],
            'last_login_at' => $candidate['last_login_at'],
            'mfa_enabled' => (int) $candidate['mfa_enabled'],
            'never_signed_in' => (int) $candidate['never_signed_in'],
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function decisions(int $reviewId): array
    {
        $stmt = $this->db->prepare(
            'SELECT d.*, u.full_name, u.username, u.is_active, decider.full_name AS decider_name
             FROM access_review_decisions d
             JOIN users u ON u.id = d.user_id
             LEFT JOIN users decider ON decider.id = d.decided_by
             WHERE d.review_id = :review
             ORDER BY CASE d.decision WHEN \'pending\' THEN 0 ELSE 1 END, u.full_name ASC'
        );
        $stmt->execute(['review' => $reviewId]);

        return $stmt->fetchAll() ?: [];
    }

    public function decision(int $reviewId, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM access_review_decisions WHERE review_id = :review AND user_id = :user'
        );
        $stmt->execute(['review' => $reviewId, 'user' => $userId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function setDecision(int $id, string $decision, ?string $reason, ?int $actorId, string $at): void
    {
        $this->db->prepare(
            'UPDATE access_review_decisions
             SET decision = :decision, reason = :reason, decided_by = :actor, decided_at = :at
             WHERE id = :id'
        )->execute(['decision' => $decision, 'reason' => $reason, 'actor' => $actorId, 'at' => $at, 'id' => $id]);
    }

    public function pendingCount(int $reviewId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM access_review_decisions WHERE review_id = :review AND decision = 'pending'"
        );
        $stmt->execute(['review' => $reviewId]);

        return (int) $stmt->fetchColumn();
    }

    /** @return list<array<string,mixed>> */
    public function offboardTargets(int $reviewId): array
    {
        $stmt = $this->db->prepare(
            "SELECT d.user_id, d.reason, u.full_name FROM access_review_decisions d
             JOIN users u ON u.id = d.user_id
             WHERE d.review_id = :review AND d.decision = 'offboard'"
        );
        $stmt->execute(['review' => $reviewId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array{reviews:int,completed:int,pending_decisions:int,offboard:int} */
    public function reviewSummary(): array
    {
        $out = ['reviews' => 0, 'completed' => 0, 'pending_decisions' => 0, 'offboard' => 0];
        $out['reviews'] = (int) $this->db->query('SELECT COUNT(*) FROM access_reviews')->fetchColumn();
        $out['completed'] = (int) $this->db->query("SELECT COUNT(*) FROM access_reviews WHERE status = 'completed'")->fetchColumn();
        $out['pending_decisions'] = (int) $this->db->query("SELECT COUNT(*) FROM access_review_decisions WHERE decision = 'pending'")->fetchColumn();
        $out['offboard'] = (int) $this->db->query("SELECT COUNT(*) FROM access_review_decisions WHERE decision = 'offboard'")->fetchColumn();

        return $out;
    }

    // -------------------------------------------------------- offboarding

    /** @param array{status?:string,q?:string} $filters @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public function paginateCases(array $filters, int $page = 1, int $perPage = 20): array
    {
        $where = [];
        $params = [];
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'c.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(c.reference LIKE :q1 OR u.full_name LIKE :q2 OR c.reason LIKE :q3)';
            $like = '%' . $filters['q'] . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
        }
        $clause = $where === [] ? '1 = 1' : implode(' AND ', $where);

        $count = $this->db->prepare(
            "SELECT COUNT(*) FROM offboarding_cases c JOIN users u ON u.id = c.user_id WHERE {$clause}"
        );
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT c.*, u.full_name, u.username, u.is_active,
                    (SELECT COUNT(*) FROM offboarding_tasks t WHERE t.case_id = c.id) AS task_count,
                    (SELECT COUNT(*) FROM offboarding_tasks t WHERE t.case_id = c.id AND t.is_done = 1) AS done_count
             FROM offboarding_cases c
             JOIN users u ON u.id = c.user_id
             WHERE {$clause}
             ORDER BY CASE c.status WHEN 'open' THEN 0 ELSE 1 END, c.opened_at DESC, c.id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function findCase(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, u.full_name, u.username, u.is_active, u.last_login_at,
                    o.full_name AS opener_name, comp.full_name AS completer_name, can.full_name AS canceller_name
             FROM offboarding_cases c
             JOIN users u ON u.id = c.user_id
             LEFT JOIN users o ON o.id = c.opened_by
             LEFT JOIN users comp ON comp.id = c.completed_by
             LEFT JOIN users can ON can.id = c.cancelled_by
             WHERE c.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function lockCase(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM offboarding_cases WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createCase(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO offboarding_cases (reference, user_id, status, last_working_day, reason, review_id, opened_by, opened_at)
             VALUES (:reference, :user_id, :status, :last_working_day, :reason, :review_id, :opened_by, :opened_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setCaseReference(int $id, string $reference): void
    {
        $this->db->prepare('UPDATE offboarding_cases SET reference = :reference WHERE id = :id')
            ->execute(['reference' => $reference, 'id' => $id]);
    }

    public function insertTask(int $caseId, string $taskKey): void
    {
        $this->db->prepare(
            "INSERT INTO offboarding_tasks (case_id, task_key, is_done) VALUES (:case_id, :task_key, 0)"
        )->execute(['case_id' => $caseId, 'task_key' => $taskKey]);
    }

    /** @return list<array<string,mixed>> */
    public function tasks(int $caseId): array
    {
        $stmt = $this->db->prepare(
            'SELECT t.*, u.full_name AS done_by_name
             FROM offboarding_tasks t
             LEFT JOIN users u ON u.id = t.done_by
             WHERE t.case_id = :case
             ORDER BY t.id ASC'
        );
        $stmt->execute(['case' => $caseId]);

        return $stmt->fetchAll() ?: [];
    }

    public function setTaskDone(int $caseId, string $taskKey, bool $done, ?string $note, ?int $actorId, string $at): void
    {
        $this->db->prepare(
            'UPDATE offboarding_tasks
             SET is_done = :done, note = :note, done_by = :actor, done_at = :at
             WHERE case_id = :case AND task_key = :key'
        )->execute([
            'done' => $done ? 1 : 0,
            'note' => $note,
            'actor' => $done ? $actorId : null,
            'at' => $done ? $at : null,
            'case' => $caseId,
            'key' => $taskKey,
        ]);
    }

    public function completeCase(int $id, ?int $actorId, string $at): void
    {
        $this->db->prepare(
            "UPDATE offboarding_cases SET status = 'completed', completed_by = :actor, completed_at = :at WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'id' => $id]);
    }

    public function cancelCase(int $id, ?int $actorId, string $reason, string $at): void
    {
        $this->db->prepare(
            "UPDATE offboarding_cases
             SET status = 'cancelled', cancelled_by = :actor, cancelled_at = :at, cancel_reason = :reason
             WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'reason' => $reason, 'id' => $id]);
    }

    public function openCaseExists(int $userId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM offboarding_cases WHERE user_id = :user AND status = 'open'"
        );
        $stmt->execute(['user' => $userId]);

        return (bool) $stmt->fetchColumn();
    }

    public function user(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.*, r.code AS role_code, r.name_en AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function activeUsers(): array
    {
        return $this->db->query(
            'SELECT u.id, u.username, u.full_name, r.name_en AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.is_active = 1
             ORDER BY u.full_name ASC'
        )->fetchAll() ?: [];
    }

    /**
     * Perform the revocation. The account is deactivated, its session epoch is
     * raised (every live session fails the guard immediately), MFA is cleared
     * and a password change is forced for any later re-enable.
     */
    public function revokeAccess(int $userId): void
    {
        $this->db->prepare(
            'UPDATE users
             SET is_active = 0,
                 session_epoch = session_epoch + 1,
                 mfa_secret = NULL,
                 mfa_enabled_at = NULL,
                 must_change_password = 1,
                 updated_at = :at
             WHERE id = :id'
        )->execute(['at' => date('Y-m-d H:i:s'), 'id' => $userId]);
    }

    /** @return array{open:int,completed:int,cancelled:int} */
    public function caseSummary(): array
    {
        $out = ['open' => 0, 'completed' => 0, 'cancelled' => 0];
        foreach ($this->db->query('SELECT status, COUNT(*) AS n FROM offboarding_cases GROUP BY status') as $row) {
            $status = (string) $row['status'];
            if (array_key_exists($status, $out)) {
                $out[$status] = (int) $row['n'];
            }
        }

        return $out;
    }
}
