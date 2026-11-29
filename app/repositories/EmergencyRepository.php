<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Emergency plans and drills.
 *
 * A plan is a controlled document: it is drafted, approved by a named person,
 * and eventually retired with a reason. Drills are the evidence that the plan
 * was actually exercised. Nothing here seeds a plan or invents a schedule.
 */
final class EmergencyRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    // --------------------------------------------------------------- plans

    /** @param array{status?:string,type?:string,q?:string} $filters @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public function paginatePlans(array $filters, int $page = 1, int $perPage = 20): array
    {
        $where = [];
        $params = [];
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'p.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['type'] ?? '') !== '') {
            $where[] = 'p.plan_type = :type';
            $params['type'] = $filters['type'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(p.reference LIKE :q1 OR p.title LIKE :q2)';
            $like = '%' . $filters['q'] . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
        }
        $clause = $where === [] ? '1 = 1' : implode(' AND ', $where);

        $count = $this->db->prepare("SELECT COUNT(*) FROM emergency_plans p WHERE {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT p.*, u.full_name AS approver_name,
                    (SELECT COUNT(*) FROM emergency_drills d WHERE d.plan_id = p.id) AS drill_count,
                    (SELECT MAX(d.drilled_on) FROM emergency_drills d WHERE d.plan_id = p.id) AS last_drilled_on
             FROM emergency_plans p
             LEFT JOIN users u ON u.id = p.approved_by
             WHERE {$clause}
             ORDER BY CASE p.status WHEN 'approved' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END,
                      p.next_review_on IS NULL, p.next_review_on ASC, p.id DESC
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
            'SELECT p.*, ua.full_name AS approver_name, ur.full_name AS retirer_name,
                    uc.full_name AS creator_name,
                    (SELECT COUNT(*) FROM emergency_drills d WHERE d.plan_id = p.id) AS drill_count,
                    (SELECT MAX(d.drilled_on) FROM emergency_drills d WHERE d.plan_id = p.id) AS last_drilled_on
             FROM emergency_plans p
             LEFT JOIN users ua ON ua.id = p.approved_by
             LEFT JOIN users ur ON ur.id = p.retired_by
             LEFT JOIN users uc ON uc.id = p.created_by
             WHERE p.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createPlan(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO emergency_plans
               (reference, plan_type, title, scope, version, summary, status,
                next_review_on, created_by, created_at)
             VALUES
               (:reference, :plan_type, :title, :scope, :version, :summary, :status,
                :next_review_on, :created_by, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setReference(int $id, string $reference): void
    {
        $this->db->prepare('UPDATE emergency_plans SET reference = :reference WHERE id = :id')
            ->execute(['reference' => $reference, 'id' => $id]);
    }

    public function approvePlan(int $id, int $actorId, string $at): void
    {
        $this->db->prepare(
            "UPDATE emergency_plans SET status = 'approved', approved_by = :actor, approved_at = :at WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'id' => $id]);
    }

    public function retirePlan(int $id, int $actorId, string $reason, string $at): void
    {
        $this->db->prepare(
            "UPDATE emergency_plans SET status = 'retired', retired_by = :actor, retired_at = :at, retire_reason = :reason WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'reason' => $reason, 'id' => $id]);
    }

    // --------------------------------------------------------------- drills

    /** @return list<array<string,mixed>> */
    public function drillsForPlan(int $planId): array
    {
        $stmt = $this->db->prepare(
            'SELECT d.*, uc.full_name AS conductor_name, ur.full_name AS recorder_name
             FROM emergency_drills d
             LEFT JOIN users uc ON uc.id = d.conducted_by
             LEFT JOIN users ur ON ur.id = d.recorded_by
             WHERE d.plan_id = :plan
             ORDER BY d.drilled_on DESC, d.id DESC'
        );
        $stmt->execute(['plan' => $planId]);

        return $stmt->fetchAll() ?: [];
    }

    public function addDrill(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO emergency_drills
               (plan_id, drilled_on, outcome, duration_minutes, participants, zones,
                findings, follow_up, conducted_by, recorded_by, created_at)
             VALUES
               (:plan_id, :drilled_on, :outcome, :duration_minutes, :participants, :zones,
                :findings, :follow_up, :conducted_by, :recorded_by, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /** @return array{draft:int,approved:int,retired:int,overdue:int,drills:int} */
    public function summary(): array
    {
        return [
            'draft' => (int) $this->db->query("SELECT COUNT(*) FROM emergency_plans WHERE status = 'draft'")->fetchColumn(),
            'approved' => (int) $this->db->query("SELECT COUNT(*) FROM emergency_plans WHERE status = 'approved'")->fetchColumn(),
            'retired' => (int) $this->db->query("SELECT COUNT(*) FROM emergency_plans WHERE status = 'retired'")->fetchColumn(),
            'overdue' => (int) $this->db->query(
                "SELECT COUNT(*) FROM emergency_plans WHERE status = 'approved' AND next_review_on IS NOT NULL AND next_review_on < CURRENT_DATE"
            )->fetchColumn(),
            'drills' => (int) $this->db->query('SELECT COUNT(*) FROM emergency_drills')->fetchColumn(),
        ];
    }
}
