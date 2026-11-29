<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * REQ-9.4 / REQ-K.1 -- employment contracts and the teaching record behind them.
 *
 * A contract is never deleted. Ending it stamps the row and appends an event,
 * so the school can still answer "what was this person engaged to do, and when
 * did it stop" years later.
 */
final class EmploymentContractRepository
{
    public const TYPES = ['permanent', 'fixed_term', 'part_time'];
    public const STATUSES = ['draft', 'active', 'ended', 'terminated'];

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return $this->db->query(
            'SELECT c.*, t.full_name AS teacher_name, t.teacher_code,
                    u.full_name AS created_by_name
               FROM employment_contracts c
               JOIN teachers t ON t.id = c.teacher_id
               LEFT JOIN users u ON u.id = c.created_by
              ORDER BY c.status ASC, c.start_date DESC, c.id DESC'
        )->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function forTeacher(int $teacherId): array
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, t.full_name AS teacher_name, t.teacher_code
               FROM employment_contracts c
               JOIN teachers t ON t.id = c.teacher_id
              WHERE c.teacher_id = :teacher
              ORDER BY c.start_date DESC, c.id DESC'
        );
        $stmt->execute(['teacher' => $teacherId]);

        return $stmt->fetchAll() ?: [];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, t.full_name AS teacher_name, t.teacher_code
               FROM employment_contracts c
               JOIN teachers t ON t.id = c.teacher_id
              WHERE c.id = :id'
        );
        $stmt->execute(['id' => $id]);

        return $stmt->fetch() ?: null;
    }

    public function activeForTeacher(int $teacherId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM employment_contracts
              WHERE teacher_id = :teacher AND status = 'active'
              LIMIT 1"
        );
        $stmt->execute(['teacher' => $teacherId]);

        return $stmt->fetch() ?: null;
    }

    public function numberExists(string $number): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM employment_contracts WHERE contract_number = :n');
        $stmt->execute(['n' => $number]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO employment_contracts
                (teacher_id, contract_number, job_title, contract_type, start_date, end_date,
                 status, signed_on, notes, created_by, created_at, updated_at)
             VALUES
                (:teacher, :number, :title, :type, :start, :ends_on,
                 'draft', :signed, :notes, :actor, :created_at, :updated_at)"
        );
        // Native prepares do not allow one placeholder name to be reused.
        $stmt->execute([
            'teacher' => $data['teacher_id'],
            'number' => $data['contract_number'],
            'title' => $data['job_title'],
            'type' => $data['contract_type'],
            'start' => $data['start_date'],
            'ends_on' => $data['end_date'],
            'signed' => $data['signed_on'],
            'notes' => $data['notes'],
            'actor' => $data['created_by'],
            'created_at' => $data['now'],
            'updated_at' => $data['now'],
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function markActive(int $id, string $at): void
    {
        $stmt = $this->db->prepare(
            "UPDATE employment_contracts SET status = 'active', updated_at = :at
              WHERE id = :id AND status = 'draft'"
        );
        $stmt->execute(['at' => $at, 'id' => $id]);
    }

    public function markClosed(int $id, string $status, string $endedOn, string $reason, string $at): void
    {
        $stmt = $this->db->prepare(
            'UPDATE employment_contracts
                SET status = :status, ended_on = :ended, end_reason = :reason, updated_at = :at
              WHERE id = :id AND status = \'active\''
        );
        $stmt->execute(['status' => $status, 'ended' => $endedOn, 'reason' => $reason, 'at' => $at, 'id' => $id]);
    }

    public function appendEvent(int $contractId, string $action, ?int $actorId, ?string $note, string $at): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO employment_contract_events (contract_id, action, actor_user_id, note, happened_at)
             VALUES (:contract, :action, :actor, :note, :at)'
        );
        $stmt->execute(['contract' => $contractId, 'action' => $action, 'actor' => $actorId, 'note' => $note, 'at' => $at]);
    }

    /** @return list<array<string,mixed>> */
    public function events(int $contractId): array
    {
        $stmt = $this->db->prepare(
            'SELECT e.*, u.full_name AS actor_name
               FROM employment_contract_events e
               LEFT JOIN users u ON u.id = e.actor_user_id
              WHERE e.contract_id = :contract
              ORDER BY e.happened_at ASC, e.id ASC'
        );
        $stmt->execute(['contract' => $contractId]);

        return $stmt->fetchAll() ?: [];
    }

    /** The teaching record: current and archived assignments, never deleted. */
    public function assignmentsForTeacher(int $teacherId): array
    {
        $stmt = $this->db->prepare(
            'SELECT ta.*, s.name_en AS subject_name, c.name AS class_name,
                    y.label AS year_label
               FROM teacher_assignments ta
               JOIN subjects s ON s.id = ta.subject_id
               JOIN classes c ON c.id = ta.class_id
               JOIN academic_years y ON y.id = ta.academic_year_id
              WHERE ta.teacher_id = :teacher
              ORDER BY ta.status ASC, y.label DESC, s.name_en ASC'
        );
        $stmt->execute(['teacher' => $teacherId]);

        return $stmt->fetchAll() ?: [];
    }

    public function activeTeacher(int $teacherId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM teachers WHERE id = :id AND status = 'active'");
        $stmt->execute(['id' => $teacherId]);

        return $stmt->fetch() ?: null;
    }

    /** @return array<string,int> */
    public function summary(): array
    {
        $rows = $this->db->query(
            'SELECT status, COUNT(*) AS n FROM employment_contracts GROUP BY status'
        )->fetchAll() ?: [];
        $out = ['total' => 0];
        foreach (self::STATUSES as $status) {
            $out[$status] = 0;
        }
        foreach ($rows as $row) {
            $out[(string) $row['status']] = (int) $row['n'];
            $out['total'] += (int) $row['n'];
        }

        return $out;
    }
}
