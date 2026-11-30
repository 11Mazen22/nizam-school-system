<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;
use PDOException;
use RuntimeException;

/**
 * The committee layer: the body, who sits on it, when it met and what it
 * decided to do. Nothing is hard-deleted; memberships and actions are closed.
 */
final class CommitteeRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return list<array<string,mixed>> */
    public function committees(): array
    {
        return $this->db->query(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM committee_members m
                      WHERE m.committee_id = c.id AND m.ended_at IS NULL) AS member_count,
                    (SELECT u.full_name FROM committee_members m JOIN users u ON u.id = m.user_id
                      WHERE m.committee_id = c.id AND m.ended_at IS NULL AND m.seat = 'chair' LIMIT 1) AS chair_name,
                    (SELECT COUNT(*) FROM committee_meetings mt
                      WHERE mt.committee_id = c.id AND mt.status = 'planned') AS planned_meetings,
                    (SELECT COUNT(*) FROM committee_actions a
                      WHERE a.committee_id = c.id AND a.status = 'open') AS open_actions
             FROM committees c
             ORDER BY c.is_active DESC, c.name_en ASC"
        )->fetchAll() ?: [];
    }

    public function findCommittee(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM committees WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function findCommitteeByCode(string $code): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM committees WHERE code = :code');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function createCommittee(array $data): int
    {
        $this->db->prepare(
            'INSERT INTO committees (code, name_en, name_ar, purpose, kind, is_active, created_at, updated_at)
             VALUES (:code, :name_en, :name_ar, :purpose, :kind, :is_active, :created_at, :updated_at)'
        )->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function updateCommittee(int $id, array $data): void
    {
        $data['id'] = $id;
        $this->db->prepare(
            'UPDATE committees
                SET code = :code, name_en = :name_en, name_ar = :name_ar, purpose = :purpose,
                    kind = :kind, updated_at = :updated_at
              WHERE id = :id'
        )->execute($data);
    }

    public function setCommitteeActive(int $id, bool $active, string $at): void
    {
        $this->db->prepare('UPDATE committees SET is_active = :active, updated_at = :at WHERE id = :id')
            ->execute(['active' => $active ? 1 : 0, 'at' => $at, 'id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function members(int $committeeId): array
    {
        $stmt = $this->db->prepare(
            'SELECT m.*, u.full_name, u.username, r.name_en AS role_name
             FROM committee_members m
             JOIN users u ON u.id = m.user_id
             JOIN roles r ON r.id = u.role_id
             WHERE m.committee_id = :committee
             ORDER BY m.ended_at IS NOT NULL,
                      CASE m.seat WHEN \'chair\' THEN 1 WHEN \'secretary\' THEN 2 WHEN \'member\' THEN 3 ELSE 4 END,
                      u.full_name'
        );
        $stmt->execute(['committee' => $committeeId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findMembership(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM committee_members WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function activeMembership(int $committeeId, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM committee_members
              WHERE committee_id = :committee AND user_id = :user AND ended_at IS NULL LIMIT 1'
        );
        $stmt->execute(['committee' => $committeeId, 'user' => $userId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function activeChair(int $committeeId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM committee_members
              WHERE committee_id = :committee AND ended_at IS NULL AND seat = 'chair' LIMIT 1"
        );
        $stmt->execute(['committee' => $committeeId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function createMembership(array $data): int
    {
        $this->db->prepare(
            'INSERT INTO committee_members (committee_id, user_id, seat, appointed_at, created_at)
             VALUES (:committee_id, :user_id, :seat, :appointed_at, :created_at)'
        )->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function endMembership(int $id, string $endedAt): void
    {
        $this->db->prepare('UPDATE committee_members SET ended_at = :ended WHERE id = :id')
            ->execute(['ended' => $endedAt, 'id' => $id]);
    }

    public function changeSeat(int $id, string $seat): void
    {
        $this->db->prepare('UPDATE committee_members SET seat = :seat WHERE id = :id')
            ->execute(['seat' => $seat, 'id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function meetings(int $committeeId): array
    {
        $stmt = $this->db->prepare(
            'SELECT mt.*,
                    (SELECT COUNT(*) FROM committee_actions a WHERE a.meeting_id = mt.id) AS action_count
             FROM committee_meetings mt
             WHERE mt.committee_id = :committee
             ORDER BY mt.scheduled_at DESC, mt.id DESC'
        );
        $stmt->execute(['committee' => $committeeId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findMeeting(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM committee_meetings WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function createMeeting(array $data): int
    {
        $this->db->prepare(
            'INSERT INTO committee_meetings (committee_id, scheduled_at, location, agenda, status, created_at)
             VALUES (:committee_id, :scheduled_at, :location, :agenda, :status, :created_at)'
        )->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function holdMeeting(int $id, string $minutes, string $heldAt): void
    {
        $this->db->prepare(
            "UPDATE committee_meetings SET status = 'held', minutes = :minutes, held_at = :held WHERE id = :id"
        )->execute(['minutes' => $minutes, 'held' => $heldAt, 'id' => $id]);
    }

    public function cancelMeeting(int $id): void
    {
        $this->db->prepare("UPDATE committee_meetings SET status = 'cancelled' WHERE id = :id")
            ->execute(['id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function actions(int $committeeId): array
    {
        $stmt = $this->db->prepare(
            'SELECT a.*, u.full_name AS owner_name,
                    (SELECT mt.scheduled_at FROM committee_meetings mt WHERE mt.id = a.meeting_id) AS meeting_at
             FROM committee_actions a
             JOIN users u ON u.id = a.owner_user_id
             WHERE a.committee_id = :committee
             ORDER BY a.status = \'open\' DESC, a.due_date ASC, a.id ASC'
        );
        $stmt->execute(['committee' => $committeeId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findAction(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM committee_actions WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function createAction(array $data): int
    {
        $this->db->prepare(
            'INSERT INTO committee_actions (committee_id, meeting_id, title, owner_user_id, due_date, status, created_at)
             VALUES (:committee_id, :meeting_id, :title, :owner_user_id, :due_date, :status, :created_at)'
        )->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function completeAction(int $id, string $outcome, string $at): void
    {
        $this->db->prepare(
            "UPDATE committee_actions SET status = 'done', outcome = :outcome, completed_at = :at WHERE id = :id"
        )->execute(['outcome' => $outcome, 'at' => $at, 'id' => $id]);
    }

    public function cancelAction(int $id): void
    {
        $this->db->prepare("UPDATE committee_actions SET status = 'cancelled' WHERE id = :id")
            ->execute(['id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function activeUsers(): array
    {
        return $this->db->query(
            "SELECT u.id, u.full_name, u.username, r.name_en AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.is_active = 1
             ORDER BY u.full_name"
        )->fetchAll() ?: [];
    }

    public function userExists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE id = :id AND is_active = 1 LIMIT 1');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    public function openActionCount(int $committeeId): int
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM committee_actions WHERE committee_id = :committee AND status = 'open'");
        $stmt->execute(['committee' => $committeeId]);

        return (int) $stmt->fetchColumn();
    }

    /** Maps a unique-code collision to the service's own error code. */
    public function guardUnique(callable $write): mixed
    {
        try {
            return $write();
        } catch (PDOException $e) {
            if (in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                throw new RuntimeException('code_taken');
            }
            throw $e;
        }
    }
}
