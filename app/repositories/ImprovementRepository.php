<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * School improvement persistence: plans, goals, actions and evidence.
 *
 * Counts are computed in SQL rather than loaded row-by-row, so a plan screen
 * stays one query per level regardless of how many goals it has.
 */
final class ImprovementRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    // --------------------------------------------------------------- plans

    /** @param array{status?:string,q?:string} $filters @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public function paginatePlans(array $filters, int $page = 1, int $perPage = 20): array
    {
        $where = [];
        $params = [];
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'p.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(p.reference LIKE :q1 OR p.title LIKE :q2)';
            $like = '%' . $filters['q'] . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
        }
        $clause = $where === [] ? '1 = 1' : implode(' AND ', $where);

        $count = $this->db->prepare("SELECT COUNT(*) FROM improvement_plans p WHERE {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT p.*, u.full_name AS owner_name,
                    (SELECT COUNT(*) FROM improvement_goals g WHERE g.plan_id = p.id) AS goal_count,
                    (SELECT COUNT(*) FROM improvement_goals g WHERE g.plan_id = p.id AND g.status <> 'open') AS reviewed_count,
                    (SELECT COUNT(*) FROM improvement_actions a
                       JOIN improvement_goals g ON g.id = a.goal_id
                      WHERE g.plan_id = p.id) AS action_count,
                    (SELECT COUNT(*) FROM improvement_actions a
                       JOIN improvement_goals g ON g.id = a.goal_id
                      WHERE g.plan_id = p.id AND a.status = 'done') AS done_count
             FROM improvement_plans p
             LEFT JOIN users u ON u.id = p.owner_id
             WHERE {$clause}
             ORDER BY CASE p.status WHEN 'active' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END,
                      p.created_at DESC, p.id DESC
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

    public function findPlan(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, u.full_name AS owner_name, cb.full_name AS creator_name,
                    comp.full_name AS completer_name, can.full_name AS canceller_name
             FROM improvement_plans p
             LEFT JOIN users u ON u.id = p.owner_id
             LEFT JOIN users cb ON cb.id = p.created_by
             LEFT JOIN users comp ON comp.id = p.completed_by
             LEFT JOIN users can ON can.id = p.cancelled_by
             WHERE p.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function lockPlan(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM improvement_plans WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createPlan(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO improvement_plans
               (reference, title, summary, academic_year_id, owner_id, status, started_on, created_by, created_at)
             VALUES
               (:reference, :title, :summary, :academic_year_id, :owner_id, :status, :started_on, :created_by, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setPlanReference(int $id, string $reference): void
    {
        $this->db->prepare('UPDATE improvement_plans SET reference = :reference WHERE id = :id')
            ->execute(['reference' => $reference, 'id' => $id]);
    }

    public function activatePlan(int $id, string $startedOn): void
    {
        $this->db->prepare(
            "UPDATE improvement_plans SET status = 'active', started_on = :started WHERE id = :id"
        )->execute(['started' => $startedOn, 'id' => $id]);
    }

    public function completePlan(int $id, ?int $actorId, string $at): void
    {
        $this->db->prepare(
            "UPDATE improvement_plans SET status = 'completed', completed_by = :actor, completed_at = :at WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'id' => $id]);
    }

    public function cancelPlan(int $id, ?int $actorId, string $reason, string $at): void
    {
        $this->db->prepare(
            "UPDATE improvement_plans
             SET status = 'cancelled', cancelled_by = :actor, cancelled_at = :at, cancel_reason = :reason
             WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'reason' => $reason, 'id' => $id]);
    }

    /** @return array{draft:int,active:int,completed:int,cancelled:int} */
    public function planSummary(): array
    {
        $out = ['draft' => 0, 'active' => 0, 'completed' => 0, 'cancelled' => 0];
        foreach ($this->db->query('SELECT status, COUNT(*) AS n FROM improvement_plans GROUP BY status') as $row) {
            $status = (string) $row['status'];
            if (array_key_exists($status, $out)) {
                $out[$status] = (int) $row['n'];
            }
        }

        return $out;
    }

    // --------------------------------------------------------------- goals

    /** @return list<array<string,mixed>> */
    public function goals(int $planId): array
    {
        $stmt = $this->db->prepare(
            "SELECT g.*, rev.full_name AS reviewer_name,
                    (SELECT COUNT(*) FROM improvement_actions a WHERE a.goal_id = g.id) AS action_count,
                    (SELECT COUNT(*) FROM improvement_actions a WHERE a.goal_id = g.id AND a.status = 'done') AS done_count,
                    (SELECT COUNT(*) FROM improvement_actions a WHERE a.goal_id = g.id AND a.status NOT IN ('done','cancelled')) AS open_count,
                    (SELECT COUNT(*) FROM improvement_evidence e
                       JOIN improvement_actions a ON a.id = e.action_id
                      WHERE a.goal_id = g.id) AS evidence_count
             FROM improvement_goals g
             LEFT JOIN users rev ON rev.id = g.reviewed_by
             WHERE g.plan_id = :plan
             ORDER BY g.seq ASC"
        );
        $stmt->execute(['plan' => $planId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findGoal(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT g.*, p.status AS plan_status, p.reference AS plan_reference, p.title AS plan_title
             FROM improvement_goals g
             JOIN improvement_plans p ON p.id = g.plan_id
             WHERE g.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function addGoal(int $planId, array $data): int
    {
        $seq = (int) $this->db->query(
            'SELECT COALESCE(MAX(seq), 0) + 1 FROM improvement_goals WHERE plan_id = ' . $planId
        )->fetchColumn();
        $data['seq'] = $seq;
        $stmt = $this->db->prepare(
            'INSERT INTO improvement_goals (plan_id, seq, title, baseline, target, measure, due_on)
             VALUES (:plan_id, :seq, :title, :baseline, :target, :measure, :due_on)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function reviewGoal(int $id, string $status, string $note, ?int $actorId, string $at): void
    {
        $this->db->prepare(
            'UPDATE improvement_goals
             SET status = :status, verdict_note = :note, reviewed_by = :actor, reviewed_at = :at
             WHERE id = :id'
        )->execute(['status' => $status, 'note' => $note, 'actor' => $actorId, 'at' => $at, 'id' => $id]);
    }

    public function openGoalCount(int $planId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM improvement_goals WHERE plan_id = :plan AND status = 'open'"
        );
        $stmt->execute(['plan' => $planId]);

        return (int) $stmt->fetchColumn();
    }

    public function goalCount(int $planId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM improvement_goals WHERE plan_id = :plan');
        $stmt->execute(['plan' => $planId]);

        return (int) $stmt->fetchColumn();
    }

    // ------------------------------------------------------------- actions

    /** @return list<array<string,mixed>> */
    public function actionsForPlan(int $planId): array
    {
        $stmt = $this->db->prepare(
            'SELECT a.*, u.full_name AS owner_name, g.seq AS goal_seq, g.title AS goal_title,
                    (SELECT COUNT(*) FROM improvement_evidence e WHERE e.action_id = a.id) AS evidence_count
             FROM improvement_actions a
             JOIN improvement_goals g ON g.id = a.goal_id
             LEFT JOIN users u ON u.id = a.owner_id
             WHERE g.plan_id = :plan
             ORDER BY g.seq ASC, a.id ASC'
        );
        $stmt->execute(['plan' => $planId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findAction(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT a.*, g.title AS goal_title, g.status AS goal_status, g.plan_id AS plan_id,
                    p.status AS plan_status
             FROM improvement_actions a
             JOIN improvement_goals g ON g.id = a.goal_id
             JOIN improvement_plans p ON p.id = g.plan_id
             WHERE a.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function addAction(int $goalId, array $data): int
    {
        $data['goal_id'] = $goalId;
        $stmt = $this->db->prepare(
            'INSERT INTO improvement_actions (goal_id, description, owner_id, due_on, created_by, created_at)
             VALUES (:goal_id, :description, :owner_id, :due_on, :created_by, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setActionStatus(int $id, string $status, ?string $reason, string $at): void
    {
        $sql = match ($status) {
            'in_progress' => "UPDATE improvement_actions SET status = 'in_progress', started_at = :at WHERE id = :id",
            'done' => "UPDATE improvement_actions SET status = 'done', completed_at = :at WHERE id = :id",
            'cancelled' => "UPDATE improvement_actions
                            SET status = 'cancelled', cancelled_at = :at, cancel_reason = :reason
                            WHERE id = :id",
            default => throw new \InvalidArgumentException('unknown action status'),
        };
        $this->db->prepare($sql)->execute($status === 'cancelled'
            ? ['at' => $at, 'reason' => $reason, 'id' => $id]
            : ['at' => $at, 'id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function evidenceForAction(int $actionId): array
    {
        $stmt = $this->db->prepare(
            'SELECT e.*, u.full_name AS added_by_name
             FROM improvement_evidence e
             LEFT JOIN users u ON u.id = e.added_by
             WHERE e.action_id = :action
             ORDER BY e.id ASC'
        );
        $stmt->execute(['action' => $actionId]);

        return $stmt->fetchAll() ?: [];
    }

    public function addEvidence(int $actionId, string $note, ?int $actorId, string $at): void
    {
        $this->db->prepare(
            'INSERT INTO improvement_evidence (action_id, note, added_by, added_at)
             VALUES (:action, :note, :actor, :at)'
        )->execute(['action' => $actionId, 'note' => $note, 'actor' => $actorId, 'at' => $at]);
    }

    /** @return list<array<string,mixed>> */
    public function evidenceForPlan(int $planId): array
    {
        $stmt = $this->db->prepare(
            'SELECT e.*, u.full_name AS added_by_name
             FROM improvement_evidence e
             JOIN improvement_actions a ON a.id = e.action_id
             JOIN improvement_goals g ON g.id = a.goal_id
             LEFT JOIN users u ON u.id = e.added_by
             WHERE g.plan_id = :plan
             ORDER BY e.id ASC'
        );
        $stmt->execute(['plan' => $planId]);

        return $stmt->fetchAll() ?: [];
    }

    public function evidenceCount(int $actionId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM improvement_evidence WHERE action_id = :action');
        $stmt->execute(['action' => $actionId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * REQ-15.5: goals that are actually ready for a verdict -- the plan is
     * active, the goal is still open, and every action under it is delivered or
     * cancelled with at least one delivery. A goal whose work is unfinished is
     * not a decision; it is still work.
     *
     * @return list<array<string,mixed>>
     */
    public function goalsAwaitingReview(int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            "SELECT g.*, p.reference AS plan_reference, p.title AS plan_title,
                    (SELECT COUNT(*) FROM improvement_actions a
                      WHERE a.goal_id = g.id AND a.status = 'done') AS done_count
               FROM improvement_goals g
               JOIN improvement_plans p ON p.id = g.plan_id
              WHERE g.status = 'open'
                AND p.status = 'active'
                AND (SELECT COUNT(*) FROM improvement_actions a
                      WHERE a.goal_id = g.id AND a.status NOT IN ('done','cancelled')) = 0
                AND (SELECT COUNT(*) FROM improvement_actions a
                      WHERE a.goal_id = g.id AND a.status = 'done') > 0
              ORDER BY g.due_on IS NULL, g.due_on ASC, g.id ASC
              LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function activeUsers(): array
    {
        return $this->db->query(
            'SELECT u.id, u.username, u.full_name
             FROM users u
             WHERE u.is_active = 1
             ORDER BY u.full_name ASC'
        )->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function academicYears(): array
    {
        return $this->db->query(
            'SELECT id, label AS name FROM academic_years ORDER BY start_date DESC, id DESC'
        )->fetchAll() ?: [];
    }
}
