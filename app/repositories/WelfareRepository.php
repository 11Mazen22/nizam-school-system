<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class WelfareRepository
{
    // ── Disciplinary ─────────────────────────────────────────────────────────

    /**
     * @return array<int, array<string,mixed>>
     */
    public function disciplinaryForStudent(int $studentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT d.*, u.full_name AS reporter_name
             FROM disciplinary_records d
             LEFT JOIN users u ON u.id = d.reported_by
             WHERE d.student_id = :sid
             ORDER BY d.incident_date DESC'
        );
        $stmt->execute(['sid' => $studentId]);
        return $stmt->fetchAll();
    }

    public function allDisciplinary(int $yearId, ?string $type = null, ?string $severity = null): array
    {
        $sql    = 'SELECT d.*, s.full_name, s.student_code,
                          u.full_name AS reporter_name, o.full_name AS owner_name,
                          (SELECT COUNT(*) FROM disciplinary_incident_events e WHERE e.record_id = d.id) AS event_count
                   FROM disciplinary_records d
                   JOIN students s ON s.id = d.student_id
                   LEFT JOIN users u ON u.id = d.reported_by
                   LEFT JOIN users o ON o.id = d.owner_user_id
                   WHERE d.academic_year_id = :year';
        $params = ['year' => $yearId];
        if ($type !== null)     { $sql .= ' AND d.type = :type';         $params['type']     = $type; }
        if ($severity !== null) { $sql .= ' AND d.severity = :severity'; $params['severity'] = $severity; }
        $sql .= ' ORDER BY d.incident_date DESC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function createDisciplinary(
        int $yearId, int $studentId, string $date, string $type, string $severity,
        string $title, string $description, ?string $actionTaken, ?int $reportedBy
    ): int {
        $pdo  = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO disciplinary_records
             (academic_year_id, student_id, incident_date, type, severity, title, description, action_taken, reported_by, status, owner_user_id)
             VALUES (:year, :sid, :date, :type, :sev, :title, :desc, :action, :by, \'reported\', :owner)'
        );
        $stmt->execute([
            'year' => $yearId, 'sid' => $studentId, 'date' => $date, 'type' => $type,
            'sev' => $severity, 'title' => $title, 'desc' => $description,
            'action' => $actionTaken, 'by' => $reportedBy, 'owner' => $reportedBy,
        ]);
        $id = (int) $pdo->lastInsertId();
        $this->appendIncidentEvent($id, 'reported', 'reported', $reportedBy,
            'Incident reported: ' . $title);

        return $id;
    }

    /** Append-only: the lifecycle history is never updated or deleted. */
    public function appendIncidentEvent(
        int $recordId, string $fromStatus, string $toStatus, ?int $actorId, string $note
    ): void {
        $stmt = Database::connection()->prepare(
            'INSERT INTO disciplinary_incident_events
             (record_id, from_status, to_status, actor_user_id, note, created_at)
             VALUES (:rid, :from, :to, :actor, :note, NOW())'
        );
        $stmt->execute([
            'rid' => $recordId, 'from' => $fromStatus, 'to' => $toStatus,
            'actor' => $actorId, 'note' => $note,
        ]);
    }

    /**
     * Move the current state and stamp the matching column, in the same
     * transaction as the history row. Only the service decides which move is
     * legal; this method only writes what it is told.
     */
    public function transitionDisciplinary(int $id, string $to, string $note, ?int $actorId): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "UPDATE disciplinary_records
                SET status = :to,
                    owner_user_id = COALESCE(:actor, owner_user_id),
                    assessed_at   = CASE WHEN :to1 = 'assessed'   THEN NOW() ELSE assessed_at END,
                    assessment_note = CASE WHEN :to2 = 'assessed' THEN :note1 ELSE assessment_note END,
                    responded_at  = CASE WHEN :to3 = 'responded'  THEN NOW() ELSE responded_at END,
                    response_summary = CASE WHEN :to4 = 'responded' THEN :note2 ELSE response_summary END,
                    resolved_at   = CASE WHEN :to5 = 'resolved'   THEN NOW() ELSE resolved_at END,
                    resolution_summary = CASE WHEN :to6 = 'resolved' THEN :note3 ELSE resolution_summary END,
                    reviewed_at   = CASE WHEN :to7 = 'reviewed'   THEN NOW() ELSE reviewed_at END,
                    review_outcome = CASE WHEN :to8 = 'reviewed'  THEN :note4 ELSE review_outcome END,
                    voided_at     = CASE WHEN :to9 = 'voided'     THEN NOW() ELSE voided_at END,
                    void_reason   = CASE WHEN :to10 = 'voided'    THEN :note5 ELSE void_reason END
              WHERE id = :id"
        );
        $stmt->execute([
            'to' => $to, 'actor' => $actorId, 'id' => $id,
            'to1' => $to, 'to2' => $to, 'to3' => $to, 'to4' => $to, 'to5' => $to,
            'to6' => $to, 'to7' => $to, 'to8' => $to, 'to9' => $to, 'to10' => $to,
            'note1' => $note, 'note2' => $note, 'note3' => $note, 'note4' => $note, 'note5' => $note,
        ]);
    }

    /** @return list<array<string,mixed>> newest last */
    public function incidentEvents(int $recordId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT e.*, u.full_name AS actor_name
               FROM disciplinary_incident_events e
               LEFT JOIN users u ON u.id = e.actor_user_id
              WHERE e.record_id = :rid
              ORDER BY e.id ASC'
        );
        $stmt->execute(['rid' => $recordId]);

        return $stmt->fetchAll();
    }

    public function findDisciplinary(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT d.*, s.full_name, s.student_code,
                    u.full_name AS reporter_name, o.full_name AS owner_name
               FROM disciplinary_records d
               JOIN students s ON s.id = d.student_id
               LEFT JOIN users u ON u.id = d.reported_by
               LEFT JOIN users o ON o.id = d.owner_user_id
              WHERE d.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    // ── Health ───────────────────────────────────────────────────────────────

    public function healthForStudent(int $studentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT h.*, u.full_name AS logger_name
             FROM health_records h
             LEFT JOIN users u ON u.id = h.logged_by
             WHERE h.student_id = :sid AND h.status = \'active\'
             ORDER BY h.date_logged DESC'
        );
        $stmt->execute(['sid' => $studentId]);
        return $stmt->fetchAll();
    }

    public function allHealth(?string $recordType = null): array
    {
        $sql = 'SELECT h.*, s.full_name, s.student_code, u.full_name AS logger_name
                FROM health_records h
                JOIN students s ON s.id = h.student_id
                LEFT JOIN users u ON u.id = h.logged_by
                WHERE h.status = \'active\'';
        $params = [];
        if ($recordType !== null) { $sql .= ' AND h.record_type = :type'; $params['type'] = $recordType; }
        $sql .= ' ORDER BY h.date_logged DESC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function createHealth(
        int $studentId, string $recordType, string $dateLogged,
        string $title, string $details, ?int $loggedBy
    ): int {
        $pdo  = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO health_records (student_id, record_type, date_logged, title, details, logged_by)
             VALUES (:sid, :type, :date, :title, :details, :by)'
        );
        $stmt->execute([
            'sid' => $studentId, 'type' => $recordType, 'date' => $dateLogged,
            'title' => $title, 'details' => $details, 'by' => $loggedBy,
        ]);
        return (int) $pdo->lastInsertId();
    }

    public function findHealth(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM health_records WHERE id = :id');
        $stmt->execute(['id' => $id]);

        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Void, never erase. The row and its content remain for the audit trail;
     * the active registers stop listing it.
     */
    public function voidHealth(int $id, string $reason, ?int $userId): void
    {
        Database::connection()->prepare(
            'UPDATE health_records
                SET status = \'voided\', void_reason = :reason, voided_at = NOW(), voided_by = :by
              WHERE id = :id AND status = \'active\''
        )->execute(['id' => $id, 'reason' => $reason, 'by' => $userId]);
    }
}
