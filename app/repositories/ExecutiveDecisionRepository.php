<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/** Executive Office: decision register, approval history and implementation. */
final class ExecutiveDecisionRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int} */
    public function paginate(array $filters, int $page = 1, int $perPage = 20): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'd.status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['department'])) {
            $where[] = 'd.department_id = :department';
            $params['department'] = (int) $filters['department'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(d.subject LIKE :q OR d.reference LIKE :q2 OR d.body LIKE :q3)';
            $like = '%' . $filters['q'] . '%';
            $params += ['q' => $like, 'q2' => $like, 'q3' => $like];
        }
        $clause = implode(' AND ', $where);

        $count = $this->db->prepare("SELECT COUNT(*) FROM executive_decisions d WHERE {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $sql = "SELECT d.*, dep.name_en AS department_name_en, dep.name_ar AS department_name_ar,
                       COALESCE(u.full_name, te.full_name) AS owner_name,
                       creator.full_name AS creator_name
                FROM executive_decisions d
                LEFT JOIN executive_departments dep ON dep.id = d.department_id
                LEFT JOIN executive_memberships m ON m.id = d.owner_membership_id
                LEFT JOIN users u ON u.id = m.user_id
                LEFT JOIN teachers te ON te.id = m.teacher_id
                LEFT JOIN users creator ON creator.id = d.created_by
                WHERE {$clause}
                ORDER BY CASE d.status WHEN 'draft' THEN 0 WHEN 'review' THEN 1 WHEN 'approved' THEN 2 WHEN 'issued' THEN 3 ELSE 4 END,
                         d.id DESC
                LIMIT :limit OFFSET :offset";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();
        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT d.*, dep.name_en AS department_name_en, dep.name_ar AS department_name_ar,
                    COALESCE(u.full_name, te.full_name) AS owner_name, m.user_id AS owner_user_id,
                    creator.full_name AS creator_name, approver.full_name AS approver_name,
                    approved_for.full_name AS approved_for_name, mt.title AS meeting_title
             FROM executive_decisions d
             LEFT JOIN executive_departments dep ON dep.id = d.department_id
             LEFT JOIN executive_memberships m ON m.id = d.owner_membership_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers te ON te.id = m.teacher_id
             LEFT JOIN users creator ON creator.id = d.created_by
             LEFT JOIN users approver ON approver.id = d.approved_by
             LEFT JOIN users approved_for ON approved_for.id = d.approved_for_user_id
             LEFT JOIN executive_meetings mt ON mt.id = d.source_meeting_id
             WHERE d.id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<int, array<string, mixed>> */
    public function actions(int $id): array
    {
        $stmt = $this->db->prepare(
            'SELECT a.*, u.full_name AS actor, af.full_name AS acting_for
             FROM executive_decision_actions a
             LEFT JOIN users u ON u.id = a.user_id
             LEFT JOIN users af ON af.id = a.acting_for_user_id
             WHERE a.decision_id = :id ORDER BY a.id ASC'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetchAll();
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO executive_decisions
               (reference, subject, body, status, department_id, owner_membership_id, created_by, issued_on, effective_on, due_on, source_meeting_id)
             VALUES (:reference, :subject, :body, :status, :department_id, :owner, :created_by, :issued_on, :effective_on, :due_on, :meeting)"
        );
        $stmt->execute($data);
        return (int) $this->db->lastInsertId();
    }

    public function setReference(int $id, string $reference): void
    {
        $stmt = $this->db->prepare('UPDATE executive_decisions SET reference = :reference WHERE id = :id');
        $stmt->execute(['reference' => $reference, 'id' => $id]);
    }

    public function updateFields(int $id, array $fields): void
    {
        $allowed = ['subject', 'body', 'status', 'department_id', 'owner_membership_id', 'approved_by', 'approved_at', 'acting_delegation_id', 'approved_for_user_id', 'issued_on', 'effective_on', 'due_on', 'rejection_reason'];
        $sets = [];
        $params = ['id' => $id];
        foreach ($fields as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $sets[] = "{$key} = :{$key}";
                $params[$key] = $value;
            }
        }
        if ($sets === []) {
            return;
        }
        $this->db->prepare('UPDATE executive_decisions SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
    }

    public function addAction(int $id, int $userId, string $action, ?string $comment, ?int $delegationId = null, ?int $actingForUserId = null): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO executive_decision_actions (decision_id, user_id, delegation_id, acting_for_user_id, action, comment)
             VALUES (:id, :user, :delegation, :acting_for, :action, :comment)'
        );
        $stmt->execute([
            'id' => $id, 'user' => $userId, 'delegation' => $delegationId,
            'acting_for' => $actingForUserId, 'action' => $action, 'comment' => $comment,
        ]);
    }

    /**
     * REQ-15.5: decisions waiting for an approval decision, for the shared
     * approval inbox. Only `review` can be approved or rejected.
     *
     * @return list<array<string,mixed>>
     */
    public function awaitingApproval(int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            "SELECT d.*, dep.name_en AS department_name_en, dep.name_ar AS department_name_ar,
                    creator.full_name AS creator_name
               FROM executive_decisions d
               LEFT JOIN executive_departments dep ON dep.id = d.department_id
               LEFT JOIN users creator ON creator.id = d.created_by
              WHERE d.status = 'review'
              ORDER BY d.created_at ASC, d.id ASC
              LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, array<string, mixed>> decisions awaiting implementation or already overdue */
    public function followUp(): array
    {
        // Postgres subtracts dates directly; MySQL needs DATEDIFF. Both return
        // a whole-day count, so the rendered "overdue" figure is identical.
        $overdue = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? 'CASE WHEN d.due_on < CURRENT_DATE THEN (CURRENT_DATE - d.due_on) ELSE 0 END'
            : 'CASE WHEN d.due_on < CURRENT_DATE THEN DATEDIFF(CURRENT_DATE, d.due_on) ELSE 0 END';
        return $this->db->query(
            "SELECT d.*, dep.name_en AS department_name_en, dep.name_ar AS department_name_ar,
                    COALESCE(u.full_name, te.full_name) AS owner_name,
                    {$overdue} AS days_overdue
             FROM executive_decisions d
             LEFT JOIN executive_departments dep ON dep.id = d.department_id
             LEFT JOIN executive_memberships m ON m.id = d.owner_membership_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers te ON te.id = m.teacher_id
             WHERE d.status IN ('issued','in_progress')
                OR (d.due_on IS NOT NULL AND d.due_on < CURRENT_DATE AND d.status NOT IN ('implemented','verified','closed','cancelled','rejected'))
             ORDER BY d.due_on IS NULL, d.due_on ASC, d.id DESC"
        )->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function recent(int $limit = 6): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, reference, subject, status, created_at FROM executive_decisions ORDER BY id DESC LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
