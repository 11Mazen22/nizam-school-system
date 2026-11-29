<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Shared planning spaces, notes and replies.
 */
final class CollaborationRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @param array{active?:string,q?:string} $filters @return list<array<string,mixed>> */
    public function spaces(array $filters): array
    {
        $where = [];
        $params = [];
        if (($filters['active'] ?? '') === '1' || ($filters['active'] ?? '') === '0') {
            $where[] = 's.is_active = :active';
            $params['active'] = (int) $filters['active'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(s.code LIKE :q1 OR s.name_en LIKE :q2 OR s.name_ar LIKE :q3)';
            $like = '%' . $filters['q'] . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
        }
        $clause = $where === [] ? '1 = 1' : implode(' AND ', $where);

        $stmt = $this->db->prepare(
            "SELECT s.*, sub.name_en AS subject_name,
                    (SELECT COUNT(*) FROM planning_notes n WHERE n.space_id = s.id) AS note_count,
                    (SELECT COUNT(*) FROM planning_replies r
                       JOIN planning_notes n ON n.id = r.note_id
                      WHERE n.space_id = s.id) AS reply_count,
                    (SELECT MAX(n.created_at) FROM planning_notes n WHERE n.space_id = s.id) AS last_note_at
             FROM planning_spaces s
             LEFT JOIN subjects sub ON sub.id = s.subject_id
             WHERE {$clause}
             ORDER BY s.is_active DESC, s.name_en ASC"
        );
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    public function findSpace(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT s.*, sub.name_en AS subject_name, u.full_name AS creator_name
             FROM planning_spaces s
             LEFT JOIN subjects sub ON sub.id = s.subject_id
             LEFT JOIN users u ON u.id = s.created_by
             WHERE s.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function findSpaceByCode(string $code): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM planning_spaces WHERE code = :code');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createSpace(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO planning_spaces (code, name_en, name_ar, subject_id, description, is_active, created_by, created_at)
             VALUES (:code, :name_en, :name_ar, :subject_id, :description, 1, :created_by, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setActive(int $id, bool $active): void
    {
        $this->db->prepare('UPDATE planning_spaces SET is_active = :active WHERE id = :id')
            ->execute(['active' => $active ? 1 : 0, 'id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function notes(int $spaceId): array
    {
        $stmt = $this->db->prepare(
            'SELECT n.*, u.full_name AS author_name,
                    (SELECT COUNT(*) FROM planning_replies r WHERE r.note_id = n.id) AS reply_count
             FROM planning_notes n
             LEFT JOIN users u ON u.id = n.author_id
             WHERE n.space_id = :space
             ORDER BY n.is_pinned DESC, n.created_at DESC, n.id DESC'
        );
        $stmt->execute(['space' => $spaceId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findNote(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT n.*, s.is_active AS space_active, s.code AS space_code
             FROM planning_notes n
             JOIN planning_spaces s ON s.id = n.space_id
             WHERE n.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function addNote(int $spaceId, array $data): int
    {
        $data['space_id'] = $spaceId;
        $stmt = $this->db->prepare(
            'INSERT INTO planning_notes (space_id, author_id, title, body, created_at)
             VALUES (:space_id, :author_id, :title, :body, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setPinned(int $noteId, bool $pinned): void
    {
        $this->db->prepare('UPDATE planning_notes SET is_pinned = :pinned WHERE id = :id')
            ->execute(['pinned' => $pinned ? 1 : 0, 'id' => $noteId]);
    }

    /** @return list<array<string,mixed>> */
    public function repliesForSpace(int $spaceId): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, u.full_name AS author_name
             FROM planning_replies r
             JOIN planning_notes n ON n.id = r.note_id
             LEFT JOIN users u ON u.id = r.author_id
             WHERE n.space_id = :space
             ORDER BY r.id ASC'
        );
        $stmt->execute(['space' => $spaceId]);

        return $stmt->fetchAll() ?: [];
    }

    public function addReply(int $noteId, string $body, ?int $actorId, string $at): void
    {
        $this->db->prepare(
            'INSERT INTO planning_replies (note_id, author_id, body, created_at)
             VALUES (:note, :actor, :body, :at)'
        )->execute(['note' => $noteId, 'actor' => $actorId, 'body' => $body, 'at' => $at]);
    }

    /** @return array{spaces:int,active:int,notes:int,replies:int} */
    public function summary(): array
    {
        $out = [];
        $out['spaces'] = (int) $this->db->query('SELECT COUNT(*) FROM planning_spaces')->fetchColumn();
        $out['active'] = (int) $this->db->query('SELECT COUNT(*) FROM planning_spaces WHERE is_active = 1')->fetchColumn();
        $out['notes'] = (int) $this->db->query('SELECT COUNT(*) FROM planning_notes')->fetchColumn();
        $out['replies'] = (int) $this->db->query('SELECT COUNT(*) FROM planning_replies')->fetchColumn();

        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function subjects(): array
    {
        return $this->db->query(
            'SELECT id, name_en, name_ar FROM subjects WHERE is_active = 1 ORDER BY name_en ASC'
        )->fetchAll() ?: [];
    }
}
