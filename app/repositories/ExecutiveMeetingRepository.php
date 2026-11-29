<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/** Executive Office: meeting register, attendance and approved minutes. */
final class ExecutiveMeetingRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return array<int, array<string, mixed>> */
    public function all(string $scope = 'upcoming'): array
    {
        $where = match ($scope) {
            'past' => "m.scheduled_at < NOW()",
            'cancelled' => "m.status = 'cancelled'",
            default => "m.scheduled_at >= NOW() AND m.status = 'scheduled'",
        };
        $stmt = $this->db->query(
            "SELECT m.*, u.full_name AS organizer_name,
                    (SELECT COUNT(*) FROM executive_meeting_attendees a WHERE a.meeting_id = m.id) AS attendee_count,
                    (SELECT COUNT(*) FROM executive_meeting_attendees a WHERE a.meeting_id = m.id AND a.status = 'attended') AS attended_count
             FROM executive_meetings m LEFT JOIN users u ON u.id = m.organizer_id
             WHERE {$where} ORDER BY m.scheduled_at " . ($scope === 'past' || $scope === 'cancelled' ? 'DESC' : 'ASC')
        );
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT m.*, u.full_name AS organizer_name, a.full_name AS approver_name
             FROM executive_meetings m
             LEFT JOIN users u ON u.id = m.organizer_id
             LEFT JOIN users a ON a.id = m.approved_by
             WHERE m.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<int, array<string, mixed>> */
    public function attendees(int $meetingId): array
    {
        $stmt = $this->db->prepare(
            "SELECT a.*, COALESCE(u.full_name, t.full_name) AS person_name,
                    p.name_en AS position_name_en, p.name_ar AS position_name_ar,
                    d.name_en AS department_name_en, d.name_ar AS department_name_ar
             FROM executive_meeting_attendees a
             JOIN executive_memberships m ON m.id = a.membership_id
             JOIN executive_positions p ON p.id = m.position_id
             LEFT JOIN executive_departments d ON d.id = m.department_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers t ON t.id = m.teacher_id
             WHERE a.meeting_id = :id
             ORDER BY p.position_rank ASC, person_name ASC"
        );
        $stmt->execute(['id' => $meetingId]);
        return $stmt->fetchAll();
    }

    public function isAttendee(int $meetingId, int $membershipId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM executive_meeting_attendees WHERE meeting_id = :meeting AND membership_id = :membership'
        );
        $stmt->execute(['meeting' => $meetingId, 'membership' => $membershipId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO executive_meetings (title, purpose, scheduled_at, location, type, status, organizer_id)
             VALUES (:title, :purpose, :scheduled_at, :location, :type, 'scheduled', :organizer)"
        );
        $stmt->execute($data);
        return (int) $this->db->lastInsertId();
    }

    /** @param int[] $membershipIds */
    public function invite(int $meetingId, array $membershipIds): int
    {
        $stmt = $this->db->prepare(
            "INSERT IGNORE INTO executive_meeting_attendees (meeting_id, membership_id, status) VALUES (:meeting, :membership, 'invited')"
        );
        $added = 0;
        foreach (array_unique($membershipIds) as $id) {
            if ($id > 0) {
                $stmt->execute(['meeting' => $meetingId, 'membership' => $id]);
                $added += $stmt->rowCount();
            }
        }
        return $added;
    }

    public function setAttendance(int $meetingId, int $membershipId, string $status): void
    {
        $stmt = $this->db->prepare(
            'UPDATE executive_meeting_attendees SET status = :status WHERE meeting_id = :meeting AND membership_id = :membership'
        );
        $stmt->execute(['status' => $status, 'meeting' => $meetingId, 'membership' => $membershipId]);
    }

    public function update(int $id, array $fields): void
    {
        $allowed = ['title', 'purpose', 'scheduled_at', 'location', 'type', 'status', 'minutes', 'minutes_status', 'approved_by', 'approved_at'];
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
        $this->db->prepare('UPDATE executive_meetings SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
    }

    /** @return array<int, array<string, mixed>> */
    public function upcoming(int $limit = 5): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, title, scheduled_at, location, status FROM executive_meetings
             WHERE scheduled_at >= NOW() AND status = 'scheduled' ORDER BY scheduled_at ASC LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> upcoming meetings for one attendee */
    public function upcomingForUser(?int $membershipId, int $limit = 5): array
    {
        if ($membershipId === null) {
            return [];
        }
        $stmt = $this->db->prepare(
            "SELECT m.id, m.title, m.scheduled_at, m.location, m.status
             FROM executive_meetings m
             JOIN executive_meeting_attendees a ON a.meeting_id = m.id AND a.membership_id = :mid
             WHERE m.scheduled_at >= NOW() AND m.status = 'scheduled'
             ORDER BY m.scheduled_at ASC LIMIT :limit"
        );
        $stmt->bindValue('mid', $membershipId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> tasks created from a meeting */
    public function actionItems(int $meetingId): array
    {
        $stmt = $this->db->prepare(
            "SELECT t.id, t.reference, t.title, t.status, t.due_on,
                    COALESCE(u.full_name, te.full_name) AS assignee_name
             FROM executive_tasks t
             LEFT JOIN executive_memberships m ON m.id = t.assignee_membership_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers te ON te.id = m.teacher_id
             WHERE t.source = 'meeting' AND t.source_id = :id ORDER BY t.id ASC"
        );
        $stmt->execute(['id' => $meetingId]);
        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> decisions arising from a meeting */
    public function decisions(int $meetingId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, reference, subject, status FROM executive_decisions WHERE source_meeting_id = :id ORDER BY id ASC'
        );
        $stmt->execute(['id' => $meetingId]);
        return $stmt->fetchAll();
    }
}
