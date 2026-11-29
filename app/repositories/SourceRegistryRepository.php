<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Institutional source registry (REQ-26.1).
 *
 * One row per place records live. A retired source stays in the table: the
 * question "where did that list come from?" must remain answerable after the
 * list is gone.
 */
final class SourceRegistryRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO institutional_sources
                (name, kind, owner_name, location, contains_personal_data, data_categories,
                 access_method, last_reviewed_on, next_review_on, notes, created_by, created_at)
             VALUES (:name, :kind, :owner_name, :location, :contains_personal_data, :data_categories,
                     :access_method, :last_reviewed_on, :next_review_on, :notes, :created_by, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT s.*, u.full_name AS creator_name
             FROM institutional_sources s
             LEFT JOIN users u ON u.id = s.created_by
             WHERE s.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function findByName(string $name): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM institutional_sources WHERE name = :name LIMIT 1');
        $stmt->execute(['name' => $name]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function all(?string $status = null, int $limit = 300): array
    {
        $sql = 'SELECT s.*, u.full_name AS creator_name
                  FROM institutional_sources s
                  LEFT JOIN users u ON u.id = s.created_by';
        $params = [];
        if ($status !== null && $status !== '') {
            $sql .= ' WHERE s.status = :status';
            $params['status'] = $status;
        }
        $sql .= ' ORDER BY CASE s.status WHEN \'active\' THEN 0 ELSE 1 END, s.name ASC LIMIT :limit';
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    public function markReviewed(int $id, string $reviewedOn, ?string $nextReviewOn, ?string $notes, string $updatedAt): int
    {
        $stmt = $this->db->prepare(
            "UPDATE institutional_sources
                SET last_reviewed_on = :reviewed_on,
                    next_review_on = :next_review_on,
                    notes = COALESCE(:notes, notes),
                    updated_at = :updated_at
              WHERE id = :id AND status = 'active'"
        );
        $stmt->execute([
            'reviewed_on' => $reviewedOn,
            'next_review_on' => $nextReviewOn,
            'notes' => $notes,
            'updated_at' => $updatedAt,
            'id' => $id,
        ]);

        return $stmt->rowCount();
    }

    public function retire(int $id, string $on, string $reason, string $updatedAt): int
    {
        $stmt = $this->db->prepare(
            "UPDATE institutional_sources
                SET status = 'retired', retired_on = :on, retired_reason = :reason, updated_at = :updated_at
              WHERE id = :id AND status = 'active'"
        );
        $stmt->execute(['on' => $on, 'reason' => $reason, 'updated_at' => $updatedAt, 'id' => $id]);

        return $stmt->rowCount();
    }

    /** @return array{total:int,active:int,personal:int,retired:int,overdue:int} */
    public function counts(): array
    {
        $row = $this->db->query(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active,
                    SUM(CASE WHEN status = 'active' AND contains_personal_data = TRUE THEN 1 ELSE 0 END) AS personal,
                    SUM(CASE WHEN status = 'retired' THEN 1 ELSE 0 END) AS retired,
                    SUM(CASE WHEN status = 'active' AND next_review_on IS NOT NULL AND next_review_on < CURRENT_DATE THEN 1 ELSE 0 END) AS overdue
               FROM institutional_sources"
        )->fetch();

        return [
            'total' => (int) ($row['total'] ?? 0),
            'active' => (int) ($row['active'] ?? 0),
            'personal' => (int) ($row['personal'] ?? 0),
            'retired' => (int) ($row['retired'] ?? 0),
            'overdue' => (int) ($row['overdue'] ?? 0),
        ];
    }
}
