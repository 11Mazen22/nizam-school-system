<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Executive Office: organisation, dashboard, calendar and report reads.
 *
 * Every write that changes an official record goes through a domain service
 * so it can be validated, authorised and audited in one place. This class
 * only reads and performs the small organisation CRUD operations, which are
 * themselves wrapped by ExecutiveService.
 */
final class ExecutiveRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return array<int, array<string, mixed>> */
    public function positions(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM executive_positions';
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        return $this->db->query($sql . ' ORDER BY position_rank ASC, name_en ASC')->fetchAll();
    }

    public function position(int $id): ?array
    {
        return $this->one('SELECT * FROM executive_positions WHERE id = :id', ['id' => $id]);
    }

    public function savePosition(?int $id, string $code, string $nameEn, string $nameAr, int $rank, bool $executive, bool $active): int
    {
        if ($id === null) {
            $stmt = $this->db->prepare(
                'INSERT INTO executive_positions (code, name_en, name_ar, position_rank, is_executive, is_active) VALUES (:code, :en, :ar, :rank, :exec, :active)'
            );
            $stmt->execute(['code' => $code, 'en' => $nameEn, 'ar' => $nameAr, 'rank' => $rank, 'exec' => $executive ? 1 : 0, 'active' => $active ? 1 : 0]);
            return (int) $this->db->lastInsertId();
        }
        $stmt = $this->db->prepare(
            'UPDATE executive_positions SET code = :code, name_en = :en, name_ar = :ar, position_rank = :rank, is_executive = :exec, is_active = :active WHERE id = :id'
        );
        $stmt->execute(['code' => $code, 'en' => $nameEn, 'ar' => $nameAr, 'rank' => $rank, 'exec' => $executive ? 1 : 0, 'active' => $active ? 1 : 0, 'id' => $id]);
        return $id;
    }

    /** @return array<int, array<string, mixed>> */
    public function departments(bool $activeOnly = false): array
    {
        $sql = 'SELECT d.*, p.name_en AS parent_name_en, p.name_ar AS parent_name_ar
                FROM executive_departments d
                LEFT JOIN executive_departments p ON p.id = d.parent_id';
        if ($activeOnly) {
            $sql .= ' WHERE d.is_active = 1';
        }
        return $this->db->query($sql . ' ORDER BY d.name_en ASC')->fetchAll();
    }

    public function department(int $id): ?array
    {
        return $this->one('SELECT * FROM executive_departments WHERE id = :id', ['id' => $id]);
    }

    /**
     * The organisation as a tree, ready to draw.
     *
     * Departments are read in one query and nested in PHP rather than with a
     * recursive CTE, so the same code runs on MySQL and PostgreSQL. Each node
     * carries only the people whose membership names it, which is what makes
     * an empty department visibly empty rather than simply missing.
     *
     * @return array<int, array<string, mixed>> root departments, children nested
     */
    public function organisationChart(bool $activeOnly = true): array
    {
        $departments = $this->departments($activeOnly);
        $memberships = $this->memberships($activeOnly ? 'active' : null);

        $people = [];
        foreach ($memberships as $membership) {
            $departmentId = $membership['department_id'] === null ? null : (int) $membership['department_id'];
            $people[$departmentId][] = $membership;
        }

        $nodes = [];
        foreach ($departments as $department) {
            $id = (int) $department['id'];
            $nodes[$id] = [
                'id' => $id,
                'code' => (string) $department['code'],
                'name_en' => (string) $department['name_en'],
                'name_ar' => (string) $department['name_ar'],
                'is_active' => (int) $department['is_active'] === 1,
                'parent_id' => $department['parent_id'] === null ? null : (int) $department['parent_id'],
                'people' => $people[$id] ?? [],
                'children' => [],
            ];
        }
        // Anyone with no department is shown once, under an explicit
        // unassigned group, so a person never disappears from the chart.
        $unassigned = $people[null] ?? [];

        $roots = [];
        foreach ($nodes as $id => $node) {
            $parentId = $node['parent_id'];
            if ($parentId !== null && isset($nodes[$parentId]) && $parentId !== $id) {
                $nodes[$parentId]['children'][] = $id;
            } else {
                $roots[] = $id;
            }
        }

        // A parent cycle (only possible through direct database edits) must not
        // hide departments: anything not reachable from a root is promoted.
        $reachable = [];
        $stack = $roots;
        while ($stack !== []) {
            $current = array_pop($stack);
            if (isset($reachable[$current])) {
                continue;
            }
            $reachable[$current] = true;
            foreach ($nodes[$current]['children'] as $child) {
                $stack[] = $child;
            }
        }
        foreach (array_keys($nodes) as $id) {
            if (!isset($reachable[$id])) {
                $nodes[$id]['parent_id'] = null;
                $roots[] = $id;
            }
        }

        $build = static function (int $id) use (&$build, &$nodes): array {
            $node = $nodes[$id];
            $children = [];
            foreach ($node['children'] as $childId) {
                $children[] = $build($childId);
            }
            $node['children'] = $children;
            return $node;
        };

        $tree = [];
        foreach ($roots as $id) {
            $tree[] = $build($id);
        }

        return [
            'roots' => $tree,
            'unassigned' => $unassigned,
            'total_people' => count($memberships),
            'total_departments' => count($departments),
        ];
    }

    public function saveDepartment(?int $id, string $code, string $nameEn, string $nameAr, ?int $parentId, bool $active): int
    {
        if ($id === null) {
            $stmt = $this->db->prepare(
                'INSERT INTO executive_departments (code, name_en, name_ar, parent_id, is_active) VALUES (:code, :en, :ar, :parent, :active)'
            );
            $stmt->execute(['code' => $code, 'en' => $nameEn, 'ar' => $nameAr, 'parent' => $parentId, 'active' => $active ? 1 : 0]);
            return (int) $this->db->lastInsertId();
        }
        $stmt = $this->db->prepare(
            'UPDATE executive_departments SET code = :code, name_en = :en, name_ar = :ar, parent_id = :parent, is_active = :active WHERE id = :id'
        );
        $stmt->execute(['code' => $code, 'en' => $nameEn, 'ar' => $nameAr, 'parent' => $parentId, 'active' => $active ? 1 : 0, 'id' => $id]);
        return $id;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function memberships(?string $status = 'active'): array
    {
        $sql = "SELECT m.*, p.name_en AS position_name_en, p.name_ar AS position_name_ar, p.position_rank AS position_rank,
                       d.name_en AS department_name_en, d.name_ar AS department_name_ar,
                       u.full_name AS user_name, u.username, u.email,
                       t.full_name AS teacher_name, t.teacher_code
                FROM executive_memberships m
                JOIN executive_positions p ON p.id = m.position_id
                LEFT JOIN executive_departments d ON d.id = m.department_id
                LEFT JOIN users u ON u.id = m.user_id
                LEFT JOIN teachers t ON t.id = m.teacher_id";
        $params = [];
        if ($status !== null && $status !== 'all') {
            $sql .= ' WHERE m.status = :status';
            $params['status'] = $status;
        }
        $sql .= ' ORDER BY p.position_rank ASC, COALESCE(u.full_name, t.full_name) ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function membership(int $id): ?array
    {
        return $this->one(
            "SELECT m.*, p.name_en AS position_name_en, p.name_ar AS position_name_ar,
                    d.name_en AS department_name_en, d.name_ar AS department_name_ar,
                    u.full_name AS user_name, u.email, t.full_name AS teacher_name, t.teacher_code
             FROM executive_memberships m
             JOIN executive_positions p ON p.id = m.position_id
             LEFT JOIN executive_departments d ON d.id = m.department_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers t ON t.id = m.teacher_id
             WHERE m.id = :id",
            ['id' => $id]
        );
    }

    public function activeMembershipForUser(int $userId): ?array
    {
        return $this->one(
            "SELECT m.*, p.name_en AS position_name_en, p.name_ar AS position_name_ar
             FROM executive_memberships m
             JOIN executive_positions p ON p.id = m.position_id
             WHERE m.user_id = :uid AND m.status = 'active'
               AND m.starts_on <= CURRENT_DATE
               AND (m.ends_on IS NULL OR m.ends_on >= CURRENT_DATE)
             ORDER BY m.starts_on DESC, m.id DESC LIMIT 1",
            ['uid' => $userId]
        );
    }

    public function membershipLabel(int $id): ?string
    {
        return $this->one(
            "SELECT COALESCE(u.full_name, t.full_name, '') AS person_name, p.name_en, p.name_ar
             FROM executive_memberships m
             JOIN executive_positions p ON p.id = m.position_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers t ON t.id = m.teacher_id
             WHERE m.id = :id",
            ['id' => $id]
        )['person_name'] ?? null;
    }

    public function createMembership(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO executive_memberships (user_id, teacher_id, position_id, department_id, starts_on, ends_on, status, notes, created_by)
             VALUES (:user, :teacher, :position, :department, :starts, :ends, :status, :notes, :created_by)'
        );
        $stmt->execute($data);
        return (int) $this->db->lastInsertId();
    }

    public function updateMembership(int $id, array $data): void
    {
        $stmt = $this->db->prepare(
            'UPDATE executive_memberships
             SET user_id = :user, teacher_id = :teacher, position_id = :position, department_id = :department,
                 starts_on = :starts, ends_on = :ends, status = :status, notes = :notes
             WHERE id = :id'
        );
        // Bind only the columns the statement names: the create path's payload
        // also carries created_by, and native prepares reject an extra key.
        $stmt->execute([
            'user' => $data['user'], 'teacher' => $data['teacher'], 'position' => $data['position'],
            'department' => $data['department'], 'starts' => $data['starts'], 'ends' => $data['ends'],
            'status' => $data['status'], 'notes' => $data['notes'], 'id' => $id,
        ]);
    }

    /** Reject a second active appointment of the same person to the same position in an overlapping period. */
    public function hasOverlappingActiveMembership(?int $userId, ?int $teacherId, int $positionId, string $startsOn, ?string $endsOn, ?int $excludeId): bool
    {
        // The effective end is substituted in PHP rather than with a SQL
        // COALESCE over a bound parameter: PostgreSQL types COALESCE(:end,
        // 'text') as text, and comparing a DATE column to text fails there.
        $effectiveEnd = $endsOn ?? '9999-12-31';
        $sql = "SELECT COUNT(*) FROM executive_memberships
                WHERE status IN ('active','suspended') AND position_id = :position
                  AND starts_on <= :ends
                  AND (ends_on IS NULL OR ends_on >= :starts)
                  AND ((:uid_a IS NOT NULL AND user_id = :uid_b) OR (:tid_a IS NOT NULL AND teacher_id = :tid_b))";
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude';
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'position' => $positionId, 'ends' => $effectiveEnd, 'starts' => $startsOn,
            'uid_a' => $userId, 'uid_b' => $userId, 'tid_a' => $teacherId, 'tid_b' => $teacherId,
        ] + ($excludeId !== null ? ['exclude' => $excludeId] : []));
        return (int) $stmt->fetchColumn() > 0;
    }

    /** Expire dated memberships so access is recalculated on the very next request. */
    public function expireMemberships(): int
    {
        $stmt = $this->db->prepare(
            "UPDATE executive_memberships SET status = 'ended'
             WHERE status = 'active' AND ends_on IS NOT NULL AND ends_on < CURRENT_DATE"
        );
        $stmt->execute();
        return $stmt->rowCount();
    }

    /** @return array<int, array<string, mixed>> */
    public function selectableUsers(): array
    {
        return $this->db->query(
            "SELECT u.id, u.full_name, u.username, r.code AS role_code
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.is_active = 1 ORDER BY u.full_name ASC"
        )->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function selectableTeachers(): array
    {
        return $this->db->query(
            "SELECT id, full_name, teacher_code FROM teachers WHERE status = 'active' ORDER BY full_name ASC"
        )->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function assignableMemberships(): array
    {
        return $this->db->query(
            "SELECT m.id, m.user_id, COALESCE(u.full_name, t.full_name) AS person_name,
                    p.name_en AS position_name_en, p.name_ar AS position_name_ar,
                    d.name_en AS department_name_en, d.name_ar AS department_name_ar
             FROM executive_memberships m
             JOIN executive_positions p ON p.id = m.position_id
             LEFT JOIN executive_departments d ON d.id = m.department_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers t ON t.id = m.teacher_id
             WHERE m.status = 'active' AND (m.ends_on IS NULL OR m.ends_on >= CURRENT_DATE)
             ORDER BY p.position_rank ASC, person_name ASC"
        )->fetchAll();
    }

    /**
     * Dashboard figures, scoped for a staff member to their own assignments.
     *
     * @return array<string, int>
     */
    public function stats(int $userId, ?int $membershipId, bool $all): array
    {
        $taskScope = $all ? '1 = 1' : '(assignee_membership_id = :task_mid OR created_by = :task_uid)';
        $taskParams = $all ? [] : ['task_mid' => $membershipId ?? 0, 'task_uid' => $userId];

        $tasks = $this->scalar(
            "SELECT COUNT(*) FROM executive_tasks WHERE {$taskScope}
               AND status NOT IN ('completed','cancelled')",
            $taskParams
        );
        $overdue = $this->scalar(
            "SELECT COUNT(*) FROM executive_tasks WHERE {$taskScope}
               AND status NOT IN ('completed','cancelled') AND due_on IS NOT NULL AND due_on < CURRENT_DATE",
            $taskParams
        );
        $awaiting = $this->scalar(
            "SELECT COUNT(*) FROM executive_tasks WHERE {$taskScope} AND status = 'awaiting_review'",
            $taskParams
        );

        $requestScope = $all ? '1 = 1' : '(requester_id = :req_uid OR assignee_id = :req_uid2)';
        $requestParams = $all ? [] : ['req_uid' => $userId, 'req_uid2' => $userId];
        $requests = $this->scalar(
            "SELECT COUNT(*) FROM executive_requests WHERE {$requestScope}
               AND status IN ('submitted','review','approved','in_progress')",
            $requestParams
        );

        if ($all) {
            $decisions = $this->scalar("SELECT COUNT(*) FROM executive_decisions WHERE status IN ('draft','review','approved','issued','in_progress')");
            $meetings = $this->scalar("SELECT COUNT(*) FROM executive_meetings WHERE status = 'scheduled' AND scheduled_at >= NOW()");
            $members = $this->scalar("SELECT COUNT(*) FROM executive_memberships WHERE status = 'active'");
            $departments = $this->scalar('SELECT COUNT(*) FROM executive_departments WHERE is_active = 1');
        } else {
            $decisions = 0;
            $meetings = $this->scalar(
                "SELECT COUNT(*) FROM executive_meetings mt
                 JOIN executive_meeting_attendees a ON a.meeting_id = mt.id
                 WHERE a.membership_id = :mid AND mt.status = 'scheduled' AND mt.scheduled_at >= NOW()",
                ['mid' => $membershipId ?? 0]
            );
            $members = 0;
            $departments = 0;
        }

        return [
            'open_tasks' => $tasks,
            'overdue_tasks' => $overdue,
            'awaiting_review' => $awaiting,
            'open_requests' => $requests,
            'open_decisions' => $decisions,
            'upcoming_meetings' => $meetings,
            'active_members' => $members,
            'active_departments' => $departments,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function recentActivity(int $limit = 12): array
    {
        $stmt = $this->db->prepare(
            "SELECT a.action, a.entity_type, a.entity_id, a.description, a.created_at, u.full_name AS actor
             FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id
             WHERE a.entity_type LIKE 'executive%' OR a.action LIKE 'executive.%'
             ORDER BY a.id DESC LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Complete, filterable audit trail for the Executive Office. The global
     * activity log contains the rest of the school; this contract deliberately
     * admits only Executive entity/action namespaces so the viewer cannot drift
     * into an unscoped general-purpose log screen.
     *
     * @param array{q?:string,action?:string,entity_type?:string,from?:string,to?:string} $filters
     * @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int}
     */
    public function audit(array $filters, int $page = 1, int $perPage = 30): array
    {
        $perPage = max(10, min(50, $perPage));
        $where = ["(a.entity_type LIKE 'executive%' OR a.action LIKE 'executive.%')"];
        $params = [];

        $action = trim((string) ($filters['action'] ?? ''));
        if ($action !== '') {
            $where[] = 'a.action = :action';
            $params['action'] = $action;
        }
        $entityType = trim((string) ($filters['entity_type'] ?? ''));
        if ($entityType !== '') {
            $where[] = 'a.entity_type = :entity_type';
            $params['entity_type'] = $entityType;
        }
        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like = '%' . $term . '%';
            $where[] = '(a.action LIKE :q_action OR a.description LIKE :q_description OR u.full_name LIKE :q_actor OR u.username LIKE :q_username)';
            $params['q_action'] = $like;
            $params['q_description'] = $like;
            $params['q_actor'] = $like;
            $params['q_username'] = $like;
        }
        $from = trim((string) ($filters['from'] ?? ''));
        if ($from !== '') {
            $where[] = 'a.created_at >= :from_at';
            $params['from_at'] = $from . ' 00:00:00';
        }
        $to = trim((string) ($filters['to'] ?? ''));
        if ($to !== '') {
            $where[] = 'a.created_at < :to_at';
            $params['to_at'] = date('Y-m-d 00:00:00', strtotime($to . ' +1 day'));
        }

        $whereSql = implode(' AND ', $where);
        $count = $this->db->prepare(
            'SELECT COUNT(*) FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id WHERE ' . $whereSql
        );
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($pages, max(1, $page));

        $stmt = $this->db->prepare(
            'SELECT a.id, a.user_id, a.action, a.entity_type, a.entity_id,
                    a.description, a.metadata, a.ip_address, a.created_at,
                    u.full_name AS actor, u.username
             FROM activity_logs a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE ' . $whereSql . '
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'rows' => $stmt->fetchAll() ?: [],
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    /** @return array{actions:list<string>,entity_types:list<string>} */
    public function auditFacets(): array
    {
        $actions = $this->db->query(
            "SELECT DISTINCT action FROM activity_logs
             WHERE action LIKE 'executive.%' OR entity_type LIKE 'executive%'
             ORDER BY action"
        )->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $entities = $this->db->query(
            "SELECT DISTINCT entity_type FROM activity_logs
             WHERE entity_type IS NOT NULL
               AND (action LIKE 'executive.%' OR entity_type LIKE 'executive%')
             ORDER BY entity_type"
        )->fetchAll(PDO::FETCH_COLUMN) ?: [];

        return [
            'actions' => array_values(array_map('strval', $actions)),
            'entity_types' => array_values(array_map('strval', $entities)),
        ];
    }

    /**
     * Calendar entries the viewer is allowed to see: meetings they attend (or
     * every meeting for a manager), their task deadlines, decision deadlines
     * (managers) and request deadlines they raised or review.
     *
     * @return array<int, array{date: string, kind: string, title: string, href: string, status: string}>
     */
    public function calendarEvents(string $from, string $to, int $userId, ?int $membershipId, bool $all): array
    {
        $events = [];

        $meetingSql = "SELECT mt.id, mt.title, DATE(mt.scheduled_at) AS day, mt.status
                       FROM executive_meetings mt";
        $params = ['from' => $from, 'to' => $to];
        if (!$all) {
            $meetingSql .= ' JOIN executive_meeting_attendees a ON a.meeting_id = mt.id AND a.membership_id = :mid';
            $params['mid'] = $membershipId ?? 0;
        }
        $meetingSql .= ' WHERE DATE(mt.scheduled_at) BETWEEN :from AND :to AND mt.status <> \'cancelled\'';
        foreach ($this->rows($meetingSql, $params) as $row) {
            $events[] = ['date' => $row['day'], 'kind' => 'meeting', 'title' => $row['title'], 'href' => '/executive/meetings/' . (int) $row['id'], 'status' => $row['status']];
        }

        $taskSql = "SELECT id, title, due_on AS day, status FROM executive_tasks
                    WHERE due_on BETWEEN :from AND :to AND status <> 'cancelled'";
        $taskParams = ['from' => $from, 'to' => $to];
        if (!$all) {
            $taskSql .= ' AND (assignee_membership_id = :mid OR created_by = :uid)';
            $taskParams['mid'] = $membershipId ?? 0;
            $taskParams['uid'] = $userId;
        }
        foreach ($this->rows($taskSql, $taskParams) as $row) {
            $events[] = ['date' => $row['day'], 'kind' => 'task', 'title' => $row['title'], 'href' => '/executive/tasks/' . (int) $row['id'], 'status' => $row['status']];
        }

        if ($all) {
            foreach ($this->rows(
                "SELECT id, subject, due_on AS day, status FROM executive_decisions
                 WHERE due_on BETWEEN :from AND :to AND status NOT IN ('cancelled','closed')",
                ['from' => $from, 'to' => $to]
            ) as $row) {
                $events[] = ['date' => $row['day'], 'kind' => 'decision', 'title' => $row['subject'], 'href' => '/executive/decisions/' . (int) $row['id'], 'status' => $row['status']];
            }
        }

        foreach ($this->rows(
            "SELECT id, subject, due_on AS day, status FROM executive_requests
             WHERE due_on BETWEEN :from AND :to AND status NOT IN ('completed','closed','cancelled')
               AND (" . ($all ? '1 = 1' : 'requester_id = :uid OR assignee_id = :uid2') . ')',
            $all ? ['from' => $from, 'to' => $to] : ['from' => $from, 'to' => $to, 'uid' => $userId, 'uid2' => $userId]
        ) as $row) {
            $events[] = ['date' => $row['day'], 'kind' => 'request', 'title' => $row['subject'], 'href' => '/executive/requests/' . (int) $row['id'], 'status' => $row['status']];
        }

        usort($events, static fn (array $a, array $b): int => [$a['date'], $a['kind']] <=> [$b['date'], $b['kind']]);
        return $events;
    }

    /**
     * Report totals for an explicit date window. Missing inputs are reported
     * as zero only where the query genuinely found none.
     *
     * @return array<string, int|float|null>
     */
    public function report(string $from, string $to, ?int $departmentId): array
    {
        $params = ['from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59'];
        $dept = '';
        if ($departmentId !== null) {
            $dept = ' AND department_id = :dept';
            $params['dept'] = $departmentId;
        }

        $created = $this->scalar("SELECT COUNT(*) FROM executive_tasks WHERE created_at BETWEEN :from AND :to" . $dept, $params);
        $completed = $this->scalar(
            "SELECT COUNT(*) FROM executive_tasks WHERE completed_at BETWEEN :from AND :to AND status = 'completed'" . $dept,
            $params
        );
        $overdue = $this->scalar(
            "SELECT COUNT(*) FROM executive_tasks WHERE status NOT IN ('completed','cancelled')
               AND due_on < CURRENT_DATE AND created_at <= :to" . $dept,
            ['to' => $params['to']] + ($departmentId !== null ? ['dept' => $departmentId] : [])
        );
        $decisionsIssued = $this->scalar(
            "SELECT COUNT(*) FROM executive_decisions WHERE issued_on BETWEEN :from_date AND :to_date" . $dept,
            ['from_date' => $from, 'to_date' => $to] + ($departmentId !== null ? ['dept' => $departmentId] : [])
        );
        $decisionsImplemented = $this->scalar(
            "SELECT COUNT(*) FROM executive_decisions WHERE status IN ('implemented','verified','closed')
               AND issued_on BETWEEN :from_date AND :to_date" . $dept,
            ['from_date' => $from, 'to_date' => $to] + ($departmentId !== null ? ['dept' => $departmentId] : [])
        );
        $requestsReceived = $this->scalar(
            "SELECT COUNT(*) FROM executive_requests WHERE created_at BETWEEN :from AND :to" . $dept,
            $params
        );
        $requestsClosed = $this->scalar(
            "SELECT COUNT(*) FROM executive_requests WHERE status IN ('completed','closed')
               AND created_at BETWEEN :from AND :to" . $dept,
            $params
        );
        $meetingsHeld = $this->scalar(
            "SELECT COUNT(*) FROM executive_meetings WHERE scheduled_at BETWEEN :from AND :to AND status = 'held'",
            $params
        );
        // MySQL's TIMESTAMPDIFF(HOUR, ...) truncates each row to whole hours;
        // FLOOR over the Postgres epoch difference reproduces that exactly, so
        // the average is the same number on both platforms.
        $completionHours = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? 'AVG(FLOOR(EXTRACT(EPOCH FROM (completed_at - created_at)) / 3600))'
            : 'AVG(TIMESTAMPDIFF(HOUR, created_at, completed_at))';
        $avgCompletion = $this->scalar(
            "SELECT {$completionHours} FROM executive_tasks
             WHERE completed_at BETWEEN :from AND :to" . $dept,
            $params
        );

        return [
            'tasks_created' => $created,
            'tasks_completed' => $completed,
            'tasks_overdue' => $overdue,
            'completion_rate' => $created > 0 ? round($completed / $created * 100, 1) : null,
            'avg_completion_hours' => $avgCompletion === null ? null : round((float) $avgCompletion, 1),
            'decisions_issued' => $decisionsIssued,
            'decisions_implemented' => $decisionsImplemented,
            'requests_received' => $requestsReceived,
            'requests_closed' => $requestsClosed,
            'meetings_held' => $meetingsHeld,
        ];
    }

    /** @return array<int, array<string, mixed>> task counts grouped by department, scoped to the window */
    public function departmentWorkload(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(d.name_en, 'Unassigned') AS department_en,
                    COALESCE(d.name_ar, 'غير مسند') AS department_ar,
                    COUNT(t.id) AS total,
                    SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END) AS completed,
                    SUM(CASE WHEN t.status NOT IN ('completed','cancelled') AND t.due_on < CURRENT_DATE THEN 1 ELSE 0 END) AS overdue
             FROM executive_tasks t
             LEFT JOIN executive_departments d ON d.id = t.department_id
             WHERE t.created_at BETWEEN :from AND :to
             GROUP BY t.department_id, d.name_en, d.name_ar
             ORDER BY total DESC"
        );
        $stmt->execute(['from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']);
        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function taskReminderCandidates(int $withinDays): array
    {
        $ahead = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? '(CURRENT_DATE + (:days * 1))'
            : 'DATE_ADD(CURRENT_DATE, INTERVAL :days DAY)';
        $stmt = $this->db->prepare(
            "SELECT t.id, t.reference, t.title, t.due_on, t.assignee_membership_id,
                    m.user_id AS assignee_user_id
             FROM executive_tasks t
             LEFT JOIN executive_memberships m ON m.id = t.assignee_membership_id
             WHERE t.status NOT IN ('completed','cancelled')
               AND t.due_on IS NOT NULL
               AND t.due_on BETWEEN CURRENT_DATE AND {$ahead}
               AND t.assignee_membership_id IS NOT NULL"
        );
        $stmt->bindValue('days', $withinDays, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function overdueTaskReminders(): array
    {
        return $this->db->query(
            "SELECT t.id, t.reference, t.title, t.due_on, t.assignee_membership_id, m.user_id AS assignee_user_id
             FROM executive_tasks t
             LEFT JOIN executive_memberships m ON m.id = t.assignee_membership_id
             WHERE t.status NOT IN ('completed','cancelled')
               AND t.due_on IS NOT NULL AND t.due_on < CURRENT_DATE
               AND t.assignee_membership_id IS NOT NULL"
        )->fetchAll();
    }

    public function reminderAlreadySent(string $type, int $entityId, int $threshold): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM executive_reminders WHERE entity_type = :type AND entity_id = :id AND threshold_days = :threshold'
        );
        $stmt->execute(['type' => $type, 'id' => $entityId, 'threshold' => $threshold]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function recordReminder(string $type, int $entityId, int $threshold): void
    {
        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO executive_reminders (entity_type, entity_id, threshold_days) VALUES (:type, :id, :threshold)'
        );
        $stmt->execute(['type' => $type, 'id' => $entityId, 'threshold' => $threshold]);
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql, array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private function one(string $sql, array $params = []): ?array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function scalar(string $sql, array $params = []): int|float|null
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        if ($value === false || $value === null) {
            return 0;
        }
        return is_numeric($value) ? $value + 0 : (int) $value;
    }
}
