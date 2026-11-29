<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * The in-app help and feedback queue.
 */
final class HelpRepository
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
            "INSERT INTO feedback_entries
                (category, subject, message, page_path, status, submitted_by, submitted_at)
             VALUES (:category, :subject, :message, :page, 'new', :actor, :at)"
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT f.*, us.full_name AS submitter_name, uh.full_name AS handler_name
             FROM feedback_entries f
             LEFT JOIN users us ON us.id = f.submitted_by
             LEFT JOIN users uh ON uh.id = f.handled_by
             WHERE f.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function queue(int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            'SELECT f.*, us.full_name AS submitter_name, uh.full_name AS handler_name
             FROM feedback_entries f
             LEFT JOIN users us ON us.id = f.submitted_by
             LEFT JOIN users uh ON uh.id = f.handled_by
             ORDER BY CASE f.status WHEN \'new\' THEN 0 WHEN \'reviewed\' THEN 1 ELSE 2 END, f.submitted_at ASC, f.id ASC
             LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function mine(int $userId, int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            'SELECT f.*, uh.full_name AS handler_name
             FROM feedback_entries f
             LEFT JOIN users uh ON uh.id = f.handled_by
             WHERE f.submitted_by = :user
             ORDER BY f.submitted_at DESC, f.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('user', $userId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    public function updateStatus(
        int $id,
        string $from,
        string $to,
        int $actorId,
        ?string $note,
        string $at
    ): int {
        $stmt = $this->db->prepare(
            'UPDATE feedback_entries
                SET status = :next_status, handled_by = :actor, handled_at = :at, response_note = :note
              WHERE id = :id AND status = :from_status'
        );
        $stmt->execute([
            'next_status' => $to,
            'actor' => $actorId,
            'at' => $at,
            'note' => $note,
            'id' => $id,
            'from_status' => $from,
        ]);

        return $stmt->rowCount();
    }
}
