<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Asset register and maintenance lifecycle.
 *
 * Every clock comparison is made against a timestamp the caller supplies, so
 * "overdue" means the same thing on MySQL and PostgreSQL and can be tested
 * with a fixed clock. State transitions read the row with `FOR UPDATE` inside
 * the caller's transaction, so two people pressing "verify" at the same time
 * cannot both win.
 */
final class AssetRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /**
     * @param array{q?:string,category?:string,status?:string,condition?:string} $filters
     * @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int}
     */
    public function paginateAssets(array $filters, int $page = 1, int $perPage = 20): array
    {
        $where = ['1 = 1'];
        $params = [];
        foreach (['category' => 'a.category', 'status' => 'a.status', 'condition' => 'a.condition_state'] as $key => $column) {
            if (($filters[$key] ?? '') !== '') {
                $where[] = "{$column} = :{$key}";
                $params[$key] = $filters[$key];
            }
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(a.asset_code LIKE :q1 OR a.name LIKE :q2 OR a.serial_no LIKE :q3)';
            $like = '%' . $filters['q'] . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }
        $clause = implode(' AND ', $where);

        $count = $this->db->prepare("SELECT COUNT(*) FROM assets a WHERE {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT a.*, r.code AS room_code, r.name_en AS room_name_en, r.name_ar AS room_name_ar,
                    u.full_name AS custodian_name,
                    (SELECT COUNT(*) FROM asset_maintenance_requests m
                      WHERE m.asset_id = a.id AND m.status IN ('reported','assigned','in_progress','resolved')) AS open_requests
             FROM assets a
             LEFT JOIN rooms r ON r.id = a.room_id
             LEFT JOIN users u ON u.id = a.custodian_user_id
             WHERE {$clause}
             ORDER BY CASE a.status WHEN 'in_repair' THEN 0 WHEN 'in_service' THEN 1 ELSE 2 END,
                      a.name ASC, a.id ASC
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

    public function findAsset(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT a.*, r.code AS room_code, r.name_en AS room_name_en, r.name_ar AS room_name_ar,
                    u.full_name AS custodian_name, c.full_name AS creator_name
             FROM assets a
             LEFT JOIN rooms r ON r.id = a.room_id
             LEFT JOIN users u ON u.id = a.custodian_user_id
             LEFT JOIN users c ON c.id = a.created_by
             WHERE a.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Read an asset under a row lock; only valid inside a transaction. */
    public function lockAsset(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM assets WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createAsset(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO assets
               (asset_code, name, category, serial_no, room_id, custodian_user_id, purchase_date,
                purchase_cost, condition_state, notes, created_by)
             VALUES (:asset_code, :name, :category, :serial_no, :room_id, :custodian_user_id, :purchase_date,
                :purchase_cost, :condition_state, :notes, :created_by)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setAssetCode(int $id, string $code): void
    {
        $this->db->prepare('UPDATE assets SET asset_code = :code WHERE id = :id')
            ->execute(['code' => $code, 'id' => $id]);
    }

    /** @param array<string,mixed> $fields */
    public function updateAsset(int $id, array $fields): void
    {
        $allowed = ['name', 'category', 'serial_no', 'room_id', 'custodian_user_id', 'purchase_date',
            'purchase_cost', 'condition_state', 'notes'];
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
        $this->db->prepare('UPDATE assets SET ' . implode(', ', $sets) . ' WHERE id = :id')
            ->execute($params);
    }

    public function setAssetStatus(int $id, string $status): void
    {
        $this->db->prepare('UPDATE assets SET status = :status, updated_at = :at WHERE id = :id')
            ->execute(['status' => $status, 'at' => date('Y-m-d H:i:s'), 'id' => $id]);
    }

    public function retireAsset(int $id, string $reason, ?int $actorId, string $at): void
    {
        $this->db->prepare(
            "UPDATE assets
             SET status = 'retired', retired_at = :at, retired_by = :actor, retire_reason = :reason, updated_at = :at2
             WHERE id = :id"
        )->execute(['at' => $at, 'at2' => $at, 'actor' => $actorId, 'reason' => $reason, 'id' => $id]);
    }

    public function openRequestCount(int $assetId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM asset_maintenance_requests
             WHERE asset_id = :asset AND status IN ('reported','assigned','in_progress','resolved')"
        );
        $stmt->execute(['asset' => $assetId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array{status?:string,priority?:string,overdue?:bool,q?:string,asset_id?:int} $filters
     * @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int}
     */
    public function paginateRequests(array $filters, int $page = 1, int $perPage = 20, ?string $now = null): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'm.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['priority'] ?? '') !== '') {
            $where[] = 'm.priority = :priority';
            $params['priority'] = $filters['priority'];
        }
        if ((int) ($filters['asset_id'] ?? 0) > 0) {
            $where[] = 'm.asset_id = :asset_id';
            $params['asset_id'] = (int) $filters['asset_id'];
        }
        if (($filters['overdue'] ?? false) === true) {
            $where[] = "m.due_at IS NOT NULL AND m.due_at < :now AND m.status IN ('reported','assigned','in_progress')";
            $params['now'] = $now ?? date('Y-m-d H:i:s');
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(m.reference LIKE :q1 OR m.problem LIKE :q2 OR a.name LIKE :q3 OR a.asset_code LIKE :q4)';
            $like = '%' . $filters['q'] . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $clause = implode(' AND ', $where);

        $count = $this->db->prepare(
            "SELECT COUNT(*) FROM asset_maintenance_requests m JOIN assets a ON a.id = m.asset_id WHERE {$clause}"
        );
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT m.*, a.name AS asset_name, a.asset_code, assignee.full_name AS assignee_name,
                    reporter.full_name AS reporter_name,
                    CASE WHEN m.due_at IS NOT NULL AND m.due_at < :now2
                              AND m.status IN ('reported','assigned','in_progress') THEN 1 ELSE 0 END AS is_overdue
             FROM asset_maintenance_requests m
             JOIN assets a ON a.id = m.asset_id
             LEFT JOIN users assignee ON assignee.id = m.assigned_to
             LEFT JOIN users reporter ON reporter.id = m.reported_by
             WHERE {$clause}
             ORDER BY CASE m.status WHEN 'in_progress' THEN 0 WHEN 'assigned' THEN 1 WHEN 'reported' THEN 2
                                    WHEN 'resolved' THEN 3 ELSE 4 END,
                      CASE WHEN m.due_at IS NULL THEN 1 ELSE 0 END, m.due_at ASC, m.id DESC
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
            "SELECT m.*, a.name AS asset_name, a.asset_code, a.status AS asset_status,
                    assignee.full_name AS assignee_name, reporter.full_name AS reporter_name,
                    verifier.full_name AS verifier_name
             FROM asset_maintenance_requests m
             JOIN assets a ON a.id = m.asset_id
             LEFT JOIN users assignee ON assignee.id = m.assigned_to
             LEFT JOIN users reporter ON reporter.id = m.reported_by
             LEFT JOIN users verifier ON verifier.id = (SELECT actor_id FROM asset_maintenance_events e
                                                        WHERE e.request_id = m.id AND e.event = 'verified'
                                                        ORDER BY e.id DESC LIMIT 1)
             WHERE m.id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Read the current state under a row lock; only valid inside a transaction. */
    public function lockRequest(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM asset_maintenance_requests WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createRequest(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO asset_maintenance_requests
               (reference, asset_id, reported_by, problem, priority, status, due_at)
             VALUES (:reference, :asset_id, :reported_by, :problem, :priority, 'reported', :due_at)"
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setReference(int $id, string $reference): void
    {
        $this->db->prepare('UPDATE asset_maintenance_requests SET reference = :reference WHERE id = :id')
            ->execute(['reference' => $reference, 'id' => $id]);
    }

    /** @param array<string,mixed> $fields */
    public function updateRequest(int $id, array $fields): void
    {
        $allowed = ['priority', 'status', 'assigned_to', 'due_at', 'started_at', 'resolved_at', 'verified_at',
            'resolution', 'repair_cost', 'cancelled_at', 'cancel_reason'];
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
        $this->db->prepare('UPDATE asset_maintenance_requests SET ' . implode(', ', $sets) . ' WHERE id = :id')
            ->execute($params);
    }

    public function addEvent(int $requestId, string $event, ?string $from, string $to, ?string $note, ?int $actorId): void
    {
        $this->db->prepare(
            'INSERT INTO asset_maintenance_events (request_id, event, from_status, to_status, note, actor_id)
             VALUES (:request_id, :event, :from_status, :to_status, :note, :actor_id)'
        )->execute([
            'request_id' => $requestId,
            'event' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'actor_id' => $actorId,
        ]);
    }

    /** @return array<int,array<string,mixed>> */
    public function events(int $requestId): array
    {
        $stmt = $this->db->prepare(
            'SELECT e.*, actor.full_name AS actor_name
             FROM asset_maintenance_events e
             LEFT JOIN users actor ON actor.id = e.actor_id
             WHERE e.request_id = :id ORDER BY e.id ASC'
        );
        $stmt->execute(['id' => $requestId]);

        return $stmt->fetchAll();
    }

    /** @return array<string,int> */
    public function summary(?string $now = null): array
    {
        $now ??= date('Y-m-d H:i:s');
        $out = ['assets_total' => 0, 'in_service' => 0, 'in_repair' => 0, 'retired' => 0,
            'open_requests' => 0, 'overdue' => 0];
        foreach ($this->db->query('SELECT status, COUNT(*) AS n FROM assets GROUP BY status') as $row) {
            $out['assets_total'] += (int) $row['n'];
            if (array_key_exists((string) $row['status'], $out)) {
                $out[(string) $row['status']] = (int) $row['n'];
            }
        }
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM asset_maintenance_requests WHERE status IN ('reported','assigned','in_progress')"
        );
        $stmt->execute();
        $out['open_requests'] = (int) $stmt->fetchColumn();

        $overdue = $this->db->prepare(
            "SELECT COUNT(*) FROM asset_maintenance_requests
             WHERE due_at IS NOT NULL AND due_at < :now AND status IN ('reported','assigned','in_progress')"
        );
        $overdue->execute(['now' => $now]);
        $out['overdue'] = (int) $overdue->fetchColumn();

        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public function assetsForSelect(): array
    {
        return $this->db->query(
            "SELECT id, asset_code, name, status FROM assets
             WHERE status IN ('in_service','in_repair') ORDER BY name"
        )->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public function selectableUsers(): array
    {
        return $this->db->query(
            'SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name'
        )->fetchAll();
    }

    public function activeUserExists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $id]);

        return (bool) $stmt->fetchColumn();
    }

    public function roomExists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM rooms WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return (bool) $stmt->fetchColumn();
    }
}
