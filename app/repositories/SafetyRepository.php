<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Safety inspections, checklist lines and findings.
 *
 * Counts are computed in SQL so an inspection sheet stays one query per level.
 */
final class SafetyRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @param array{status?:string,area?:string,q?:string} $filters @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public function paginateInspections(array $filters, int $page = 1, int $perPage = 20): array
    {
        $where = [];
        $params = [];
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'i.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['area'] ?? '') !== '') {
            $where[] = 'i.area = :area';
            $params['area'] = $filters['area'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(i.reference LIKE :q1 OR i.summary LIKE :q2)';
            $like = '%' . $filters['q'] . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
        }
        $clause = $where === [] ? '1 = 1' : implode(' AND ', $where);

        $count = $this->db->prepare("SELECT COUNT(*) FROM safety_inspections i WHERE {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT i.*, u.full_name AS inspector_name,
                    (SELECT COUNT(*) FROM safety_check_items c WHERE c.inspection_id = i.id) AS check_count,
                    (SELECT COUNT(*) FROM safety_findings f WHERE f.inspection_id = i.id) AS finding_count,
                    (SELECT COUNT(*) FROM safety_findings f WHERE f.inspection_id = i.id AND f.status <> 'verified') AS unresolved_count
             FROM safety_inspections i
             LEFT JOIN users u ON u.id = i.inspector_id
             WHERE {$clause}
             ORDER BY CASE i.status WHEN 'open' THEN 0 ELSE 1 END, i.inspected_on DESC, i.id DESC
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

    public function findInspection(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT i.*, ui.full_name AS inspector_name, uc.full_name AS creator_name, ux.full_name AS closer_name,
                    (SELECT COUNT(*) FROM safety_check_items c WHERE c.inspection_id = i.id) AS check_count,
                    (SELECT COUNT(*) FROM safety_findings f WHERE f.inspection_id = i.id) AS finding_count,
                    (SELECT COUNT(*) FROM safety_findings f WHERE f.inspection_id = i.id AND f.status = \'open\') AS open_count,
                    (SELECT COUNT(*) FROM safety_findings f WHERE f.inspection_id = i.id AND f.status = \'corrected\') AS corrected_count
             FROM safety_inspections i
             LEFT JOIN users ui ON ui.id = i.inspector_id
             LEFT JOIN users uc ON uc.id = i.created_by
             LEFT JOIN users ux ON ux.id = i.closed_by
             WHERE i.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createInspection(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO safety_inspections
               (reference, area, inspected_on, inspector_id, summary, status, created_by, created_at)
             VALUES
               (:reference, :area, :inspected_on, :inspector_id, :summary, :status, :created_by, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setReference(int $id, string $reference): void
    {
        $this->db->prepare('UPDATE safety_inspections SET reference = :reference WHERE id = :id')
            ->execute(['reference' => $reference, 'id' => $id]);
    }

    public function closeInspection(int $id, int $actorId, string $at): void
    {
        $this->db->prepare(
            "UPDATE safety_inspections SET status = 'closed', closed_by = :actor, closed_at = :at WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function checkItems(int $inspectionId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM safety_check_items WHERE inspection_id = :inspection ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute(['inspection' => $inspectionId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findCheckItem(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, i.status AS inspection_status FROM safety_check_items c
             JOIN safety_inspections i ON i.id = c.inspection_id WHERE c.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function addCheckItem(int $inspectionId, array $data): int
    {
        $data['inspection_id'] = $inspectionId;
        $stmt = $this->db->prepare(
            'INSERT INTO safety_check_items (inspection_id, label, result, note, sort_order, created_at)
             VALUES (:inspection_id, :label, :result, :note, :sort_order, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /** @return list<array<string,mixed>> */
    public function findings(int $inspectionId): array
    {
        $stmt = $this->db->prepare(
            'SELECT f.*, ucc.full_name AS corrector_name, uvv.full_name AS verifier_name, ucr.full_name AS creator_name
             FROM safety_findings f
             LEFT JOIN users ucc ON ucc.id = f.corrected_by
             LEFT JOIN users uvv ON uvv.id = f.verified_by
             LEFT JOIN users ucr ON ucr.id = f.created_by
             WHERE f.inspection_id = :inspection
             ORDER BY CASE f.severity WHEN \'critical\' THEN 0 WHEN \'high\' THEN 1 WHEN \'medium\' THEN 2 ELSE 3 END,
                      f.id ASC'
        );
        $stmt->execute(['inspection' => $inspectionId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findFinding(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT f.*, i.status AS inspection_status FROM safety_findings f
             JOIN safety_inspections i ON i.id = f.inspection_id WHERE f.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function addFinding(int $inspectionId, array $data): int
    {
        $data['inspection_id'] = $inspectionId;
        $stmt = $this->db->prepare(
            'INSERT INTO safety_findings
               (inspection_id, check_item_id, severity, description, corrective_action, due_on,
                status, created_by, created_at)
             VALUES
               (:inspection_id, :check_item_id, :severity, :description, :corrective_action, :due_on,
                :status, :created_by, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function correctFinding(int $id, int $actorId, string $note, string $at): void
    {
        $this->db->prepare(
            "UPDATE safety_findings
                SET status = 'corrected', corrected_by = :actor, corrected_at = :at, correction_note = :note
              WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'note' => $note, 'id' => $id]);
    }

    public function verifyFinding(int $id, int $actorId, string $note, string $at): void
    {
        $this->db->prepare(
            "UPDATE safety_findings
                SET status = 'verified', verified_by = :actor, verified_at = :at, verification_note = :note
              WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'note' => $note, 'id' => $id]);
    }

    /** @return array{open:int,closed:int,unresolved:int,critical_open:int} */
    public function summary(): array
    {
        return [
            'open' => (int) $this->db->query("SELECT COUNT(*) FROM safety_inspections WHERE status = 'open'")->fetchColumn(),
            'closed' => (int) $this->db->query("SELECT COUNT(*) FROM safety_inspections WHERE status = 'closed'")->fetchColumn(),
            'unresolved' => (int) $this->db->query("SELECT COUNT(*) FROM safety_findings WHERE status <> 'verified'")->fetchColumn(),
            'critical_open' => (int) $this->db->query(
                "SELECT COUNT(*) FROM safety_findings WHERE status <> 'verified' AND severity = 'critical'"
            )->fetchColumn(),
        ];
    }
}
