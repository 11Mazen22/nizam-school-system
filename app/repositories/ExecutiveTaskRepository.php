<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/** Executive Office: tasks, their audit timeline and the follow-up queue. */
final class ExecutiveTaskRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /**
     * @param array{status?:string,priority?:string,department?:int,assignee?:int,q?:string,due?:string} $filters
     * @return array{rows: array<int, array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function paginate(array $filters, int $userId, ?int $membershipId, bool $all, int $page = 1, int $perPage = 20): array
    {
        [$where, $params] = $this->where($filters, $userId, $membershipId, $all);

        $count = $this->db->prepare('SELECT COUNT(*) FROM executive_tasks t WHERE ' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT t.*, d.name_en AS department_name_en, d.name_ar AS department_name_ar,
                       COALESCE(u.full_name, te.full_name) AS assignee_name,
                       p.name_en AS position_name_en, p.name_ar AS position_name_ar,
                       creator.full_name AS creator_name
                FROM executive_tasks t
                LEFT JOIN executive_departments d ON d.id = t.department_id
                LEFT JOIN executive_memberships m ON m.id = t.assignee_membership_id
                LEFT JOIN executive_positions p ON p.id = m.position_id
                LEFT JOIN users u ON u.id = m.user_id
                LEFT JOIN teachers te ON te.id = m.teacher_id
                LEFT JOIN users creator ON creator.id = t.created_by
                WHERE {$where}
                ORDER BY CASE t.priority WHEN 'critical' THEN 0 WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 WHEN 'normal' THEN 3 ELSE 4 END,
                         CASE WHEN t.due_on IS NULL THEN 1 ELSE 0 END, t.due_on ASC, t.id DESC
                LIMIT :limit OFFSET :offset";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** @return array<int, array<string, mixed>> */
    public function followUp(int $userId, ?int $membershipId, bool $all): array
    {
        $scope = $all ? '1 = 1' : '(t.assignee_membership_id = :mid OR t.created_by = :uid)';
        $params = $all ? [] : ['mid' => $membershipId ?? 0, 'uid' => $userId];
        $sql = "SELECT t.*, COALESCE(u.full_name, te.full_name) AS assignee_name,
                       d.name_en AS department_name_en, d.name_ar AS department_name_ar,
                       " . $this->daysOverdueSql('t.due_on') . " AS days_overdue
                FROM executive_tasks t
                LEFT JOIN executive_memberships m ON m.id = t.assignee_membership_id
                LEFT JOIN users u ON u.id = m.user_id
                LEFT JOIN teachers te ON te.id = m.teacher_id
                LEFT JOIN executive_departments d ON d.id = t.department_id
                WHERE {$scope}
                  AND t.status NOT IN ('completed','cancelled')
                  AND (t.due_on IS NULL OR t.due_on <= " . $this->daysAheadSql(3) . " OR t.assignee_membership_id IS NULL)
                ORDER BY CASE WHEN t.due_on IS NULL THEN 1 ELSE 0 END, t.due_on ASC, t.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT t.*, d.name_en AS department_name_en, d.name_ar AS department_name_ar,
                    COALESCE(u.full_name, te.full_name) AS assignee_name, m.user_id AS assignee_user_id,
                    p.name_en AS position_name_en, p.name_ar AS position_name_ar,
                    creator.full_name AS creator_name, verifier.full_name AS verifier_name,
                    verified_for.full_name AS verified_for_name
             FROM executive_tasks t
             LEFT JOIN executive_departments d ON d.id = t.department_id
             LEFT JOIN executive_memberships m ON m.id = t.assignee_membership_id
             LEFT JOIN executive_positions p ON p.id = m.position_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers te ON te.id = m.teacher_id
             LEFT JOIN users creator ON creator.id = t.created_by
             LEFT JOIN users verifier ON verifier.id = t.verified_by
             LEFT JOIN users verified_for ON verified_for.id = t.verified_for_user_id
             WHERE t.id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<int, array<string, mixed>> */
    public function updates(int $taskId): array
    {
        $stmt = $this->db->prepare(
            'SELECT tu.*, u.full_name AS actor, af.full_name AS acting_for
             FROM executive_task_updates tu
             LEFT JOIN users u ON u.id = tu.user_id
             LEFT JOIN users af ON af.id = tu.acting_for_user_id
             WHERE tu.task_id = :id ORDER BY tu.id ASC'
        );
        $stmt->execute(['id' => $taskId]);
        return $stmt->fetchAll();
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO executive_tasks
               (reference, title, description, source, source_id, priority, status, department_id, assignee_membership_id, created_by, start_on, due_on)
             VALUES (:reference, :title, :description, :source, :source_id, :priority, :status, :department_id, :assignee, :created_by, :start_on, :due_on)"
        );
        $stmt->execute($data);
        return (int) $this->db->lastInsertId();
    }

    public function setReference(int $id, string $reference): void
    {
        $stmt = $this->db->prepare('UPDATE executive_tasks SET reference = :reference WHERE id = :id');
        $stmt->execute(['reference' => $reference, 'id' => $id]);
    }

    public function updateFields(int $id, array $fields): void
    {
        $allowed = ['title', 'description', 'priority', 'status', 'department_id', 'assignee_membership_id', 'start_on', 'due_on', 'progress', 'submitted_at', 'completed_at', 'verified_by', 'verified_at', 'acting_delegation_id', 'verified_for_user_id', 'completion_note', 'cancel_reason'];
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
        $stmt = $this->db->prepare('UPDATE executive_tasks SET ' . implode(', ', $sets) . ' WHERE id = :id');
        $stmt->execute($params);
    }

    public function addUpdate(int $taskId, string $kind, ?string $from, ?string $to, ?int $progress, ?string $body, int $userId, ?int $delegationId = null, ?int $actingForUserId = null): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO executive_task_updates (task_id, user_id, delegation_id, acting_for_user_id, kind, status_from, status_to, progress, body)
             VALUES (:task, :user, :delegation, :acting_for, :kind, :from_status, :to_status, :progress, :body)'
        );
        $stmt->execute([
            'task' => $taskId, 'user' => $userId, 'delegation' => $delegationId,
            'acting_for' => $actingForUserId, 'kind' => $kind,
            'from_status' => $from, 'to_status' => $to,
            'progress' => $progress, 'body' => $body,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function openForUser(int $userId, ?int $membershipId, int $limit = 6): array
    {
        $stmt = $this->db->prepare(
            "SELECT t.id, t.reference, t.title, t.status, t.priority, t.due_on
             FROM executive_tasks t
             WHERE t.status NOT IN ('completed','cancelled')
               AND (t.assignee_membership_id = :mid OR t.created_by = :uid)
             ORDER BY CASE WHEN t.due_on IS NULL THEN 1 ELSE 0 END, t.due_on ASC, t.id DESC
             LIMIT :limit"
        );
        $stmt->bindValue('mid', $membershipId ?? 0, PDO::PARAM_INT);
        $stmt->bindValue('uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function upcoming(int $limit = 5): array
    {
        $stmt = $this->db->prepare(
            "SELECT t.id, t.reference, t.title, t.status, t.due_on,
                    COALESCE(u.full_name, te.full_name) AS assignee_name
             FROM executive_tasks t
             LEFT JOIN executive_memberships m ON m.id = t.assignee_membership_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers te ON te.id = m.teacher_id
             WHERE t.status NOT IN ('completed','cancelled') AND t.due_on IS NOT NULL
             ORDER BY t.due_on ASC LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @param array{status?:string,priority?:string,department?:int,assignee?:int,q?:string,due?:string} $filters
     * @return array{0:string,1:array<string,mixed>}
     */
    private function where(array $filters, int $userId, ?int $membershipId, bool $all): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!$all) {
            $where[] = '(t.assignee_membership_id = :scope_mid OR t.created_by = :scope_uid)';
            $params['scope_mid'] = $membershipId ?? 0;
            $params['scope_uid'] = $userId;
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = 't.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['priority'] ?? '') !== '') {
            $where[] = 't.priority = :priority';
            $params['priority'] = $filters['priority'];
        }
        if (!empty($filters['department'])) {
            $where[] = 't.department_id = :department';
            $params['department'] = (int) $filters['department'];
        }
        if (!empty($filters['assignee'])) {
            $where[] = 't.assignee_membership_id = :assignee';
            $params['assignee'] = (int) $filters['assignee'];
        }
        if (($filters['due'] ?? '') === 'overdue') {
            $where[] = 't.status NOT IN (\'completed\',\'cancelled\') AND t.due_on < CURRENT_DATE';
        } elseif (($filters['due'] ?? '') === 'week') {
            $where[] = 't.due_on BETWEEN CURRENT_DATE AND ' . $this->daysAheadSql(7);
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(t.title LIKE :q OR t.reference LIKE :q2 OR t.description LIKE :q3)';
            $like = '%' . $filters['q'] . '%';
            $params['q'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Whole days between today and a past date, as a portable expression.
     * MySQL has DATEDIFF from two dates; Postgres subtracts dates directly and
     * returns an integer day count.
     */
    private function daysOverdueSql(string $column): string
    {
        return $this->pgsql()
            ? "CASE WHEN {$column} < CURRENT_DATE THEN (CURRENT_DATE - {$column}) ELSE 0 END"
            : "CASE WHEN {$column} < CURRENT_DATE THEN DATEDIFF(CURRENT_DATE, {$column}) ELSE 0 END";
    }

    /** A date N whole days from today, as a portable expression. */
    private function daysAheadSql(int $days): string
    {
        return $this->pgsql()
            ? "(CURRENT_DATE + {$days})"
            : "DATE_ADD(CURRENT_DATE, INTERVAL {$days} DAY)";
    }

    private function pgsql(): bool
    {
        return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
    }
}
