<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/** Executive Office: incoming, outgoing and internal correspondence register. */
final class ExecutiveCorrespondenceRepository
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
        if (($filters['direction'] ?? '') !== '') {
            $where[] = 'c.direction = :direction';
            $params['direction'] = $filters['direction'];
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'c.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(c.subject LIKE :q OR c.reference LIKE :q2 OR c.sender LIKE :q3 OR c.recipient LIKE :q4)';
            $like = '%' . $filters['q'] . '%';
            $params += ['q' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $clause = implode(' AND ', $where);
        $count = $this->db->prepare("SELECT COUNT(*) FROM executive_correspondence c WHERE {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT c.*, d.name_en AS department_name_en, d.name_ar AS department_name_ar
             FROM executive_correspondence c
             LEFT JOIN executive_departments d ON d.id = c.department_id
             WHERE {$clause} ORDER BY c.doc_date DESC, c.id DESC LIMIT :limit OFFSET :offset"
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
            'SELECT c.*, d.name_en AS department_name_en, d.name_ar AS department_name_ar, u.full_name AS creator_name,
                    ud.full_name AS dispatcher_name, ua.full_name AS acknowledger_name
             FROM executive_correspondence c
             LEFT JOIN executive_departments d ON d.id = c.department_id
             LEFT JOIN users u ON u.id = c.created_by
             LEFT JOIN users ud ON ud.id = c.dispatched_by
             LEFT JOIN users ua ON ua.id = c.acknowledged_by
             WHERE c.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO executive_correspondence
               (reference, direction, subject, sender, recipient, doc_date, department_id, confidentiality, status, body, created_by)
             VALUES (:reference, :direction, :subject, :sender, :recipient, :doc_date, :department_id, :confidentiality, :status, :body, :created_by)"
        );
        $stmt->execute($data);
        return (int) $this->db->lastInsertId();
    }

    public function setReference(int $id, string $reference): void
    {
        $stmt = $this->db->prepare('UPDATE executive_correspondence SET reference = :reference WHERE id = :id');
        $stmt->execute(['reference' => $reference, 'id' => $id]);
    }

    public function setStatus(int $id, string $status): void
    {
        $stmt = $this->db->prepare('UPDATE executive_correspondence SET status = :status WHERE id = :id');
        $stmt->execute(['status' => $status, 'id' => $id]);
    }

    public function recordDispatch(int $id, string $date, ?string $note, int $actorId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE executive_correspondence
                SET dispatched_on = :date, dispatched_by = :actor, dispatch_note = :note
              WHERE id = :id AND dispatched_on IS NULL'
        );
        $stmt->execute(['date' => $date, 'actor' => $actorId, 'note' => $note, 'id' => $id]);
    }

    public function recordAcknowledgment(int $id, string $date, ?string $reference, ?string $note, int $actorId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE executive_correspondence
                SET acknowledged_on = :date, acknowledged_by = :actor,
                    acknowledgment_reference = :reference, acknowledgment_note = :note
              WHERE id = :id AND acknowledged_on IS NULL'
        );
        $stmt->execute(['date' => $date, 'actor' => $actorId, 'reference' => $reference, 'note' => $note, 'id' => $id]);
    }

    /** @return list<array<string,mixed>> letters dispatched but not yet acknowledged, oldest first */
    public function awaitingAcknowledgment(int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, reference, subject, recipient, doc_date, dispatched_on
             FROM executive_correspondence
             WHERE dispatched_on IS NOT NULL AND acknowledged_on IS NULL
             ORDER BY dispatched_on ASC, id ASC
             LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }
}
