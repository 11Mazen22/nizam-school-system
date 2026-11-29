<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Trips and their participant list.
 *
 * Counts are computed in SQL so a trip sheet stays one query per level.
 */
final class TripRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @param array{status?:string,q?:string} $filters @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public function paginate(array $filters, int $page = 1, int $perPage = 20): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (($filters['status'] ?? '') !== '') {
            $where[] = 't.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(t.title LIKE :q1 OR t.destination LIKE :q2 OR t.reference LIKE :q3)';
            $like = '%' . $filters['q'] . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
        }
        $clause = implode(' AND ', $where);

        $count = $this->db->prepare("SELECT COUNT(*) FROM trips t WHERE {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT t.*, u.full_name AS lead_name,
                    (SELECT COUNT(*) FROM trip_participants p WHERE p.trip_id = t.id) AS participant_count,
                    (SELECT COUNT(*) FROM trip_participants p WHERE p.trip_id = t.id AND p.status = 'consented') AS consented_count,
                    (SELECT COUNT(*) FROM trip_participants p WHERE p.trip_id = t.id AND p.status = 'invited') AS pending_count
             FROM trips t
             LEFT JOIN users u ON u.id = t.lead_user_id
             WHERE {$clause}
             ORDER BY CASE t.status WHEN 'planned' THEN 0 WHEN 'approved' THEN 1 WHEN 'completed' THEN 2 ELSE 3 END,
                      t.starts_at ASC, t.id ASC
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

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT t.*, ul.full_name AS lead_name, ua.full_name AS approver_name,
                    uc.full_name AS completer_name, ux.full_name AS canceller_name,
                    (SELECT COUNT(*) FROM trip_participants p WHERE p.trip_id = t.id) AS participant_count,
                    (SELECT COUNT(*) FROM trip_participants p WHERE p.trip_id = t.id AND p.status = \'consented\') AS consented_count,
                    (SELECT COUNT(*) FROM trip_participants p WHERE p.trip_id = t.id AND p.status = \'declined\') AS declined_count,
                    (SELECT COUNT(*) FROM trip_participants p WHERE p.trip_id = t.id AND p.status = \'invited\') AS pending_count
             FROM trips t
             LEFT JOIN users ul ON ul.id = t.lead_user_id
             LEFT JOIN users ua ON ua.id = t.approved_by
             LEFT JOIN users uc ON uc.id = t.completed_by
             LEFT JOIN users ux ON ux.id = t.cancelled_by
             WHERE t.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO trips
               (reference, title, destination, purpose, starts_at, ends_at, lead_user_id,
                cost_per_student, status, created_by, created_at)
             VALUES
               (:reference, :title, :destination, :purpose, :starts_at, :ends_at, :lead_user_id,
                :cost_per_student, :status, :created_by, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function setReference(int $id, string $reference): void
    {
        $this->db->prepare('UPDATE trips SET reference = :reference WHERE id = :id')
            ->execute(['reference' => $reference, 'id' => $id]);
    }

    public function approve(int $id, int $actorId, string $at): void
    {
        $this->db->prepare(
            "UPDATE trips SET status = 'approved', approved_by = :actor, approved_at = :at WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'id' => $id]);
    }

    public function complete(int $id, int $actorId, string $at): void
    {
        $this->db->prepare(
            "UPDATE trips SET status = 'completed', completed_by = :actor, completed_at = :at WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'id' => $id]);
    }

    public function cancel(int $id, int $actorId, string $reason, string $at): void
    {
        $this->db->prepare(
            "UPDATE trips SET status = 'cancelled', cancelled_by = :actor, cancelled_at = :at, cancellation_reason = :reason
              WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'reason' => $reason, 'id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function participants(int $tripId): array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, s.full_name AS student_name, s.student_code,
                    g.full_name AS guardian_name, g.phone AS guardian_phone,
                    u.full_name AS decided_by_name
             FROM trip_participants p
             JOIN students s ON s.id = p.student_id
             LEFT JOIN guardians g ON g.id = p.guardian_id
             LEFT JOIN users u ON u.id = p.decided_by
             WHERE p.trip_id = :trip
             ORDER BY CASE p.status WHEN \'invited\' THEN 0 WHEN \'consented\' THEN 1 WHEN \'declined\' THEN 2 ELSE 3 END,
                      s.full_name ASC'
        );
        $stmt->execute(['trip' => $tripId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findParticipant(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, t.status AS trip_status, s.full_name AS student_name, s.student_code
             FROM trip_participants p
             JOIN trips t ON t.id = p.trip_id
             JOIN students s ON s.id = p.student_id
             WHERE p.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function addParticipant(int $tripId, array $data): int
    {
        $data['trip_id'] = $tripId;
        $stmt = $this->db->prepare(
            'INSERT INTO trip_participants (trip_id, student_id, status, medical_note, created_by, created_at)
             VALUES (:trip_id, :student_id, :status, :medical_note, :created_by, :created_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function recordDecision(int $id, string $status, ?int $guardianId, ?string $note, int $actorId, string $at): void
    {
        $this->db->prepare(
            'UPDATE trip_participants
                SET status = :status, guardian_id = :guardian, decision_note = :note,
                    decided_by = :actor, decided_at = :at
              WHERE id = :id'
        )->execute([
            'status' => $status,
            'guardian' => $guardianId,
            'note' => $note,
            'actor' => $actorId,
            'at' => $at,
            'id' => $id,
        ]);
    }

    public function withdraw(int $id, string $reason, int $actorId, string $at): void
    {
        $this->db->prepare(
            "UPDATE trip_participants
                SET status = 'withdrawn', withdrawal_reason = :reason, decided_by = :actor, decided_at = :at
              WHERE id = :id"
        )->execute(['reason' => $reason, 'actor' => $actorId, 'at' => $at, 'id' => $id]);
    }

    /** @return list<array<string,mixed>> guardians linked to a student */
    public function guardiansForStudent(int $studentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT g.id, g.full_name, g.phone, sg.relationship, sg.is_primary
             FROM student_guardians sg
             JOIN guardians g ON g.id = sg.guardian_id
             WHERE sg.student_id = :student
             ORDER BY sg.is_primary DESC, g.full_name ASC'
        );
        $stmt->execute(['student' => $studentId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Linked guardians for many students in one query, grouped by student id.
     *
     * @param list<int> $studentIds
     * @return array<int,list<array<string,mixed>>>
     */
    public function guardiansForStudents(array $studentIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $stmt = $this->db->query(
            'SELECT sg.student_id, g.id, g.full_name, g.phone, sg.relationship, sg.is_primary
             FROM student_guardians sg
             JOIN guardians g ON g.id = sg.guardian_id
             WHERE sg.student_id IN (' . implode(',', $ids) . ')
             ORDER BY sg.is_primary DESC, g.full_name ASC'
        );
        $grouped = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $grouped[(int) $row['student_id']][] = $row;
        }

        return $grouped;
    }

    public function isGuardianOf(int $guardianId, int $studentId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM student_guardians WHERE guardian_id = :guardian AND student_id = :student'
        );
        $stmt->execute(['guardian' => $guardianId, 'student' => $studentId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /** @return list<array<string,mixed>> students already invited to this trip, for the participant picker */
    public function participantStudentIds(int $tripId): array
    {
        $stmt = $this->db->prepare('SELECT student_id FROM trip_participants WHERE trip_id = :trip');
        $stmt->execute(['trip' => $tripId]);

        return array_map(static fn (array $row): int => (int) $row['student_id'], $stmt->fetchAll() ?: []);
    }

    /** @return array{planned:int,approved:int,completed:int,cancelled:int,consent_outstanding:int} */
    public function summary(): array
    {
        return [
            'planned' => (int) $this->db->query("SELECT COUNT(*) FROM trips WHERE status = 'planned'")->fetchColumn(),
            'approved' => (int) $this->db->query("SELECT COUNT(*) FROM trips WHERE status = 'approved'")->fetchColumn(),
            'completed' => (int) $this->db->query("SELECT COUNT(*) FROM trips WHERE status = 'completed'")->fetchColumn(),
            'cancelled' => (int) $this->db->query("SELECT COUNT(*) FROM trips WHERE status = 'cancelled'")->fetchColumn(),
            'consent_outstanding' => (int) $this->db->query(
                "SELECT COUNT(*) FROM trip_participants p JOIN trips t ON t.id = p.trip_id
                 WHERE p.status = 'invited' AND t.status IN ('planned','approved')"
            )->fetchColumn(),
        ];
    }
}
