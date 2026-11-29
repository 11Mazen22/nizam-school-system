<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Front office: the intake register, its append-only trail and the visitor log.
 *
 * Every clock comparison is made against a timestamp passed in by the caller
 * (never a dialect-specific DATEDIFF), so the same SQL runs on MySQL and
 * PostgreSQL and "overdue" means exactly one thing on both engines.
 */
final class FrontOfficeRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /**
     * @param array{status?:string,category?:string,channel?:string,priority?:string,overdue?:bool,q?:string} $filters
     * @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int}
     */
    public function paginateRequests(array $filters, int $page = 1, int $perPage = 20, ?string $now = null): array
    {
        $where = ['1 = 1'];
        $params = [];
        foreach (['status', 'category', 'channel', 'priority'] as $field) {
            if (($filters[$field] ?? '') !== '') {
                $where[] = "r.{$field} = :{$field}";
                $params[$field] = $filters[$field];
            }
        }
        if (($filters['overdue'] ?? false) === true) {
            $where[] = "r.due_at IS NOT NULL AND r.due_at < :now AND r.status NOT IN ('resolved', 'closed')";
            $params['now'] = $now ?? date('Y-m-d H:i:s');
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(r.reference LIKE :q OR r.subject LIKE :q2 OR r.requester_name LIKE :q3 OR r.requester_phone LIKE :q4)';
            $like = '%' . $filters['q'] . '%';
            $params += ['q' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $clause = implode(' AND ', $where);

        $count = $this->db->prepare("SELECT COUNT(*) FROM front_office_requests r WHERE {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT r.*, assignee.full_name AS assignee_name, creator.full_name AS creator_name,
                    student.full_name AS student_name, student.student_code AS student_code,
                    CASE WHEN r.due_at IS NOT NULL AND r.due_at < :now2
                              AND r.status NOT IN ('resolved', 'closed') THEN 1 ELSE 0 END AS is_overdue
             FROM front_office_requests r
             LEFT JOIN users assignee ON assignee.id = r.assigned_to
             LEFT JOIN users creator ON creator.id = r.created_by
             LEFT JOIN students student ON student.id = r.student_id
             WHERE {$clause}
             ORDER BY CASE r.status WHEN 'new' THEN 0 WHEN 'assigned' THEN 1 WHEN 'in_progress' THEN 2
                                    WHEN 'resolved' THEN 3 ELSE 4 END,
                      CASE WHEN r.due_at IS NULL THEN 1 ELSE 0 END, r.due_at ASC, r.id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('now2', $now ?? date('Y-m-d H:i:s'));
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function findRequest(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT r.*, assignee.full_name AS assignee_name, creator.full_name AS creator_name,
                    escalated.full_name AS escalated_name,
                    student.full_name AS student_name, student.student_code AS student_code
             FROM front_office_requests r
             LEFT JOIN users assignee ON assignee.id = r.assigned_to
             LEFT JOIN users creator ON creator.id = r.created_by
             LEFT JOIN users escalated ON escalated.id = r.escalated_to
             LEFT JOIN students student ON student.id = r.student_id
             WHERE r.id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createRequest(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO front_office_requests
               (reference, channel, category, subject, body, requester_name, requester_phone,
                requester_email, student_id, priority, status, due_at, created_by)
             VALUES (:reference, :channel, :category, :subject, :body, :requester_name, :requester_phone,
                :requester_email, :student_id, :priority, 'new', :due_at, :created_by)"
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setReference(int $id, string $reference): void
    {
        $this->db->prepare('UPDATE front_office_requests SET reference = :reference WHERE id = :id')
            ->execute(['reference' => $reference, 'id' => $id]);
    }

    public function updateRequest(int $id, array $fields): void
    {
        $allowed = ['status', 'assigned_to', 'priority', 'due_at', 'resolved_at', 'resolved_by',
            'resolution_note', 'closed_at', 'closed_by'];
        $sets = [];
        $params = ['id' => $id, 'updated_at' => date('Y-m-d H:i:s')];
        foreach ($fields as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $sets[] = "{$key} = :{$key}";
                $params[$key] = $value;
            }
        }
        if ($sets === []) {
            return;
        }
        $sets[] = 'updated_at = :updated_at';
        $this->db->prepare('UPDATE front_office_requests SET ' . implode(', ', $sets) . ' WHERE id = :id')
            ->execute($params);
    }

    public function addEvent(int $requestId, string $event, ?string $from, string $to, ?string $note, ?int $actorId): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO front_office_request_events (request_id, event, from_status, to_status, note, actor_id)
             VALUES (:request_id, :event, :from_status, :to_status, :note, :actor_id)'
        );
        $stmt->execute([
            'request_id' => $requestId,
            'event' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'actor_id' => $actorId,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function events(int $requestId): array
    {
        $stmt = $this->db->prepare(
            'SELECT e.*, actor.full_name AS actor_name
             FROM front_office_request_events e
             LEFT JOIN users actor ON actor.id = e.actor_id
             WHERE e.request_id = :id ORDER BY e.id ASC'
        );
        $stmt->execute(['id' => $requestId]);

        return $stmt->fetchAll();
    }

    /**
     * @return array{new:int,assigned:int,in_progress:int,resolved:int,closed:int,open:int,overdue:int,visitors_on_site:int}
     */
    public function summary(?string $now = null): array
    {
        $now ??= date('Y-m-d H:i:s');
        $rows = $this->db->query(
            "SELECT status, COUNT(*) AS n FROM front_office_requests GROUP BY status"
        )->fetchAll();
        $out = ['new' => 0, 'assigned' => 0, 'in_progress' => 0, 'resolved' => 0, 'closed' => 0,
            'open' => 0, 'overdue' => 0, 'visitors_on_site' => 0];
        foreach ($rows as $row) {
            $status = (string) $row['status'];
            $count = (int) $row['n'];
            if (array_key_exists($status, $out)) {
                $out[$status] = $count;
            }
            if (!in_array($status, ['resolved', 'closed'], true)) {
                $out['open'] += $count;
            }
        }
        $overdue = $this->db->prepare(
            "SELECT COUNT(*) FROM front_office_requests
             WHERE due_at IS NOT NULL AND due_at < :now AND status NOT IN ('resolved', 'closed')"
        );
        $overdue->execute(['now' => $now]);
        $out['overdue'] = (int) $overdue->fetchColumn();

        $onSite = $this->db->prepare("SELECT COUNT(*) FROM front_office_visitors WHERE status = 'on_site'");
        $onSite->execute();
        $out['visitors_on_site'] = (int) $onSite->fetchColumn();

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    public function overdueRequests(int $limit = 5, ?string $now = null): array
    {
        $stmt = $this->db->prepare(
            "SELECT r.*, assignee.full_name AS assignee_name
             FROM front_office_requests r
             LEFT JOIN users assignee ON assignee.id = r.assigned_to
             WHERE r.due_at IS NOT NULL AND r.due_at < :now AND r.status NOT IN ('resolved', 'closed')
             ORDER BY r.due_at ASC LIMIT :limit"
        );
        $stmt->bindValue('now', $now ?? date('Y-m-d H:i:s'));
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function selectableUsers(): array
    {
        return $this->db->query(
            'SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name'
        )->fetchAll();
    }

    /**
     * Active users who can own a front-office request. Escalation must land on
     * somebody who can actually resolve it, not on an arbitrary account.
     *
     * @return array<int, array<string, mixed>>
     */
    public function escalationManagers(): array
    {
        return $this->db->query(
            "SELECT DISTINCT u.id, u.full_name
             FROM users u
             JOIN role_permissions rp ON rp.role_id = u.role_id
             JOIN permissions p ON p.id = rp.permission_id
             WHERE u.is_active = 1 AND p.code = 'front_office.manage'
             ORDER BY u.full_name"
        )->fetchAll();
    }

    public function escalateRequest(int $id, int $toUserId, ?int $actorId, string $reason, string $at): void
    {
        $this->db->prepare(
            "UPDATE front_office_requests
                SET assigned_to = :to,
                    escalated_at = :at,
                    escalated_to = :to2,
                    escalated_by = :actor,
                    escalation_reason = :reason,
                    escalation_count = escalation_count + 1,
                    status = CASE WHEN status = 'new' THEN 'assigned' ELSE status END,
                    updated_at = :at2
              WHERE id = :id"
        )->execute([
            'to' => $toUserId,
            'at' => $at,
            'to2' => $toUserId,
            'actor' => $actorId,
            'reason' => $reason,
            'at2' => $at,
            'id' => $id,
        ]);
    }

    /**
     * @param array{status?:string,q?:string,on_site?:bool} $filters
     * @return array<int, array<string, mixed>>
     */
    public function visitors(array $filters = [], int $limit = 100): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'v.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['on_site'] ?? false) === true) {
            $where[] = "v.status = 'on_site'";
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(v.full_name LIKE :q OR v.organization LIKE :q2 OR v.purpose LIKE :q3 OR v.badge_no LIKE :q4)';
            $like = '%' . $filters['q'] . '%';
            $params += ['q' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $stmt = $this->db->prepare(
            'SELECT v.*, host.full_name AS host_name, creator.full_name AS creator_name
             FROM front_office_visitors v
             LEFT JOIN users host ON host.id = v.host_user_id
             LEFT JOIN users creator ON creator.id = v.created_by
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY CASE v.status WHEN \'on_site\' THEN 0 WHEN \'expected\' THEN 1 ELSE 2 END,
                      v.checked_in_at DESC, v.id DESC
             LIMIT :limit'
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function findVisitor(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM front_office_visitors WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createVisitor(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO front_office_visitors
               (full_name, id_document, phone, organization, host_user_id, purpose, badge_no,
                expected_out_at, checked_in_at, status, notes, created_by)
             VALUES (:full_name, :id_document, :phone, :organization, :host_user_id, :purpose, :badge_no,
                :expected_out_at, :checked_in_at, 'on_site', :notes, :created_by)"
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setVisitorBadge(int $id, string $badge): void
    {
        $this->db->prepare('UPDATE front_office_visitors SET badge_no = :badge WHERE id = :id')
            ->execute(['badge' => $badge, 'id' => $id]);
    }

    public function checkOutVisitor(int $id, string $at): void
    {
        $this->db->prepare(
            "UPDATE front_office_visitors
             SET status = 'checked_out', checked_out_at = :at, updated_at = :at2
             WHERE id = :id AND status = 'on_site'"
        )->execute(['at' => $at, 'at2' => $at, 'id' => $id]);
    }
}
