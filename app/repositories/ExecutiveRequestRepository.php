<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/** Executive Office: administrative request register and its review trail. */
final class ExecutiveRequestRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int} */
    public function paginate(array $filters, int $userId, bool $all, int $page = 1, int $perPage = 20): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!$all) {
            $where[] = '(r.requester_id = :scope_uid OR r.assignee_id = :scope_uid2)';
            $params['scope_uid'] = $userId;
            $params['scope_uid2'] = $userId;
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'r.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['category'] ?? '') !== '') {
            $where[] = 'r.category = :category';
            $params['category'] = $filters['category'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(r.subject LIKE :q OR r.reference LIKE :q2 OR r.description LIKE :q3)';
            $like = '%' . $filters['q'] . '%';
            $params += ['q' => $like, 'q2' => $like, 'q3' => $like];
        }
        $clause = implode(' AND ', $where);
        $count = $this->db->prepare("SELECT COUNT(*) FROM executive_requests r WHERE {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT r.*, dep.name_en AS department_name_en, dep.name_ar AS department_name_ar,
                    requester.full_name AS requester_name, assignee.full_name AS assignee_name,
                    decider.full_name AS decider_name, decided_for.full_name AS decided_for_name
             FROM executive_requests r
             LEFT JOIN executive_departments dep ON dep.id = r.department_id
             LEFT JOIN users requester ON requester.id = r.requester_id
             LEFT JOIN users assignee ON assignee.id = r.assignee_id
             LEFT JOIN users decider ON decider.id = r.decided_by
             LEFT JOIN users decided_for ON decided_for.id = r.decided_for_user_id
             WHERE {$clause}
             ORDER BY CASE r.status WHEN 'submitted' THEN 0 WHEN 'review' THEN 1 WHEN 'approved' THEN 2 WHEN 'in_progress' THEN 3 ELSE 4 END,
                      CASE WHEN r.due_on IS NULL THEN 1 ELSE 0 END, r.due_on ASC, r.id DESC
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

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT r.*, dep.name_en AS department_name_en, dep.name_ar AS department_name_ar,
                    requester.full_name AS requester_name, assignee.full_name AS assignee_name,
                    decider.full_name AS decider_name, decided_for.full_name AS decided_for_name
             FROM executive_requests r
             LEFT JOIN executive_departments dep ON dep.id = r.department_id
             LEFT JOIN users requester ON requester.id = r.requester_id
             LEFT JOIN users assignee ON assignee.id = r.assignee_id
             LEFT JOIN users decider ON decider.id = r.decided_by
             LEFT JOIN users decided_for ON decided_for.id = r.decided_for_user_id
             WHERE r.id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO executive_requests
               (reference, subject, description, category, status, requester_id, department_id, assignee_id, priority, due_on)
             VALUES (:reference, :subject, :description, :category, 'submitted', :requester, :department, :assignee, :priority, :due_on)"
        );
        $stmt->execute($data);
        return (int) $this->db->lastInsertId();
    }

    public function setReference(int $id, string $reference): void
    {
        $stmt = $this->db->prepare('UPDATE executive_requests SET reference = :reference WHERE id = :id');
        $stmt->execute(['reference' => $reference, 'id' => $id]);
    }

    public function updateFields(int $id, array $fields): void
    {
        $allowed = ['status', 'department_id', 'assignee_id', 'priority', 'due_on', 'decided_by', 'decided_at', 'acting_delegation_id', 'decided_for_user_id', 'decision_note'];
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
        $this->db->prepare('UPDATE executive_requests SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
    }

    /** @return array<int, array<string, mixed>> */
    public function followUp(int $userId, bool $all): array
    {
        $scope = $all ? '1 = 1' : '(r.requester_id = :uid OR r.assignee_id = :uid2)';
        $params = $all ? [] : ['uid' => $userId, 'uid2' => $userId];
        $overdue = $this->pgsql()
            ? 'CASE WHEN r.due_on < CURRENT_DATE THEN (CURRENT_DATE - r.due_on) ELSE 0 END'
            : 'CASE WHEN r.due_on < CURRENT_DATE THEN DATEDIFF(CURRENT_DATE, r.due_on) ELSE 0 END';
        $ahead = $this->pgsql()
            ? '(CURRENT_DATE + 3)'
            : 'DATE_ADD(CURRENT_DATE, INTERVAL 3 DAY)';
        $stmt = $this->db->prepare(
            "SELECT r.*, requester.full_name AS requester_name,
                    {$overdue} AS days_overdue
             FROM executive_requests r
             LEFT JOIN users requester ON requester.id = r.requester_id
             WHERE {$scope}
               AND r.status NOT IN ('completed','closed','rejected','cancelled')
               AND (r.due_on IS NULL OR r.due_on <= {$ahead})
             ORDER BY r.due_on IS NULL, r.due_on ASC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private function pgsql(): bool
    {
        return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
    }

    /** @return array<int, array<string, mixed>> */
    public function recent(int $userId, bool $all, int $limit = 5): array
    {
        $scope = $all ? '1 = 1' : '(requester_id = :uid OR assignee_id = :uid2)';
        $params = $all ? [] : ['uid' => $userId, 'uid2' => $userId];
        $stmt = $this->db->prepare(
            "SELECT id, reference, subject, status, created_at FROM executive_requests
             WHERE {$scope} ORDER BY id DESC LIMIT :limit"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
