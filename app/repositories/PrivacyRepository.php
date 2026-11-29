<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * The privacy register (REQ-18.6).
 *
 * Three append-only-ish ledgers live here: consent, data-subject requests and
 * incidents. Nothing is deleted: withdrawal, refusal and closure are dated
 * facts on the row. Every write is a single statement so the caller can decide
 * what belongs in one transaction (a fulfilled withdrawal touches two rows).
 */
final class PrivacyRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @param array<string,mixed> $data */
    public function createConsent(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO privacy_consents
                (subject_type, subject_id, purpose, lawful_basis, scope, form,
                 reference, guardian_reference, granted_on, expires_on, recorded_by, created_at)
             VALUES (:subject_type, :subject_id, :purpose, :lawful_basis, :scope, :form,
                     :reference, :guardian_reference, :granted_on, :expires_on, :recorded_by, :created_at)"
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function findConsent(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, u.full_name AS recorder_name
             FROM privacy_consents c
             LEFT JOIN users u ON u.id = c.recorded_by
             WHERE c.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * The consent that currently authorises a purpose, if any. An expired or
     * withdrawn consent is not authority, so it is excluded rather than
     * returned with a flag the caller could forget to read.
     */
    public function activeConsent(string $subjectType, int $subjectId, string $purpose): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM privacy_consents
              WHERE subject_type = :subject_type
                AND subject_id = :subject_id
                AND purpose = :purpose
                AND withdrawn_on IS NULL
                AND (expires_on IS NULL OR expires_on >= :today)
              ORDER BY granted_on DESC, id DESC
              LIMIT 1'
        );
        $stmt->execute([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'purpose' => $purpose,
            'today' => date('Y-m-d'),
        ]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function consents(?string $subjectType = null, ?int $subjectId = null, int $limit = 200): array
    {
        $sql = 'SELECT c.*, u.full_name AS recorder_name,
                       COALESCE(s.full_name, g.full_name, st.full_name) AS subject_name,
                       s.student_code AS subject_code
                  FROM privacy_consents c
                  LEFT JOIN users u ON u.id = c.recorded_by
                  LEFT JOIN students s ON c.subject_type = \'student\' AND s.id = c.subject_id
                  LEFT JOIN guardians g ON c.subject_type = \'guardian\' AND g.id = c.subject_id
                  LEFT JOIN users st ON c.subject_type = \'staff\' AND st.id = c.subject_id
                 WHERE 1 = 1';
        $params = [];
        if ($subjectType !== null && $subjectType !== '') {
            $sql .= ' AND c.subject_type = :subject_type';
            $params['subject_type'] = $subjectType;
        }
        if ($subjectId !== null && $subjectId > 0) {
            $sql .= ' AND c.subject_id = :subject_id';
            $params['subject_id'] = $subjectId;
        }
        $sql .= ' ORDER BY c.granted_on DESC, c.id DESC LIMIT :limit';
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Withdraw once. The `withdrawn_on IS NULL` guard makes a double
     * withdrawal (or two officers acting at the same moment) lose the race
     * instead of overwriting the first, legally significant, record.
     */
    public function withdrawConsent(int $id, string $date, string $reason): int
    {
        $stmt = $this->db->prepare(
            'UPDATE privacy_consents
                SET withdrawn_on = :date, withdrawn_reason = :reason
              WHERE id = :id AND withdrawn_on IS NULL'
        );
        $stmt->execute(['date' => $date, 'reason' => $reason, 'id' => $id]);

        return $stmt->rowCount();
    }

    /** @param array<string,mixed> $data */
    public function createRequest(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO privacy_requests
                (reference, subject_type, subject_id, kind, consent_id, details,
                 status, received_on, created_by, created_at)
             VALUES (:reference, :subject_type, :subject_id, :kind, :consent_id, :details,
                     'received', :received_on, :created_by, :created_at)"
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function findRequest(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, c.full_name AS creator_name, d.full_name AS decider_name
             FROM privacy_requests r
             LEFT JOIN users c ON c.id = r.created_by
             LEFT JOIN users d ON d.id = r.decided_by
             WHERE r.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function requests(?string $status = null, int $limit = 200): array
    {
        $sql = 'SELECT r.*, c.full_name AS creator_name, d.full_name AS decider_name,
                       COALESCE(s.full_name, g.full_name, st.full_name) AS subject_name,
                       s.student_code AS subject_code,
                       pc.purpose AS consent_purpose
                  FROM privacy_requests r
                  LEFT JOIN users c ON c.id = r.created_by
                  LEFT JOIN users d ON d.id = r.decided_by
                  LEFT JOIN students s ON r.subject_type = \'student\' AND s.id = r.subject_id
                  LEFT JOIN guardians g ON r.subject_type = \'guardian\' AND g.id = r.subject_id
                  LEFT JOIN users st ON r.subject_type = \'staff\' AND st.id = r.subject_id
                  LEFT JOIN privacy_consents pc ON pc.id = r.consent_id';
        $params = [];
        if ($status !== null && $status !== '') {
            $sql .= ' WHERE r.status = :status';
            $params['status'] = $status;
        }
        $sql .= ' ORDER BY CASE r.status WHEN \'received\' THEN 0 WHEN \'verified\' THEN 1 ELSE 2 END,
                          r.received_on ASC, r.id ASC LIMIT :limit';
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    public function markVerified(int $id, string $date, string $note): int
    {
        $stmt = $this->db->prepare(
            "UPDATE privacy_requests
                SET status = 'verified', verified_on = :date, verification_note = :note
              WHERE id = :id AND status = 'received'"
        );
        $stmt->execute(['date' => $date, 'note' => $note, 'id' => $id]);

        return $stmt->rowCount();
    }

    public function decideRequest(int $id, string $to, int $actorId, string $date, string $note): int
    {
        $stmt = $this->db->prepare(
            "UPDATE privacy_requests
                SET status = :to, decided_on = :date, decided_by = :actor, decision_note = :note
              WHERE id = :id AND status = 'verified'"
        );
        $stmt->execute([
            'to' => $to,
            'date' => $date,
            'actor' => $actorId,
            'note' => $note,
            'id' => $id,
        ]);

        return $stmt->rowCount();
    }

    /** @param array<string,mixed> $data */
    public function createIncident(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO privacy_incidents
                (reference, discovered_at, description, categories_affected, estimated_records,
                 status, created_by, created_at)
             VALUES (:reference, :discovered_at, :description, :categories_affected, :estimated_records,
                     'open', :created_by, :created_at)"
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function findIncident(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT i.*, u.full_name AS creator_name
             FROM privacy_incidents i
             LEFT JOIN users u ON u.id = i.created_by
             WHERE i.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function incidents(int $limit = 200): array
    {
        $stmt = $this->db->prepare(
            'SELECT i.*, u.full_name AS creator_name
             FROM privacy_incidents i
             LEFT JOIN users u ON u.id = i.created_by
             ORDER BY CASE i.status WHEN \'open\' THEN 0 WHEN \'contained\' THEN 1 ELSE 2 END,
                      i.discovered_at DESC, i.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Move an incident forward. The `from` guard means a stale screen cannot
     * close an incident that was contained by someone else in the meantime.
     */
    public function moveIncident(int $id, string $from, string $to, string $at, ?string $containment, ?string $containedAt, ?string $closedAt): int
    {
        $sql = 'UPDATE privacy_incidents SET status = :to';
        $params = ['to' => $to, 'id' => $id, 'from' => $from];
        if ($containment !== null) {
            $sql .= ', containment = :containment';
            $params['containment'] = $containment;
        }
        if ($containedAt !== null) {
            $sql .= ', contained_at = :contained_at';
            $params['contained_at'] = $containedAt;
        }
        if ($closedAt !== null) {
            $sql .= ', closed_at = :closed_at';
            $params['closed_at'] = $closedAt;
        }
        $sql .= ' WHERE id = :id AND status = :from';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }

    /**
     * Record one notification. Each side is recorded once; a second call is
     * refused by the null guard rather than overwriting the first timestamp.
     */
    public function markNotified(int $id, string $side, string $at): int
    {
        $column = $side === 'center' ? 'notified_center_at' : 'notified_subjects_at';
        $stmt = $this->db->prepare(
            "UPDATE privacy_incidents SET {$column} = :at WHERE id = :id AND {$column} IS NULL"
        );
        $stmt->execute(['at' => $at, 'id' => $id]);

        return $stmt->rowCount();
    }

    /** @return array{consents:int,active:int,requests:int,requests_open:int,incidents:int,incidents_open:int} */
    public function counts(): array
    {
        $consents = (int) $this->db->query('SELECT COUNT(*) FROM privacy_consents')->fetchColumn();
        $active = (int) $this->db->query(
            "SELECT COUNT(*) FROM privacy_consents
              WHERE withdrawn_on IS NULL AND (expires_on IS NULL OR expires_on >= CURRENT_DATE)"
        )->fetchColumn();
        $requests = (int) $this->db->query('SELECT COUNT(*) FROM privacy_requests')->fetchColumn();
        $requestsOpen = (int) $this->db->query(
            "SELECT COUNT(*) FROM privacy_requests WHERE status IN ('received','verified')"
        )->fetchColumn();
        $incidents = (int) $this->db->query('SELECT COUNT(*) FROM privacy_incidents')->fetchColumn();
        $incidentsOpen = (int) $this->db->query(
            "SELECT COUNT(*) FROM privacy_incidents WHERE status <> 'closed'"
        )->fetchColumn();

        return [
            'consents' => $consents,
            'active' => $active,
            'requests' => $requests,
            'requests_open' => $requestsOpen,
            'incidents' => $incidents,
            'incidents_open' => $incidentsOpen,
        ];
    }

    /**
     * Does the named subject exist in the table that owns it? Consent for a
     * person who is not in the school would be a row nobody can ever match to
     * a learner, so it is refused at the door.
     */
    public function subjectExists(string $subjectType, int $subjectId): bool
    {
        $table = match ($subjectType) {
            'student' => 'students',
            'guardian' => 'guardians',
            'staff' => 'users',
            default => null,
        };
        if ($table === null) {
            return false;
        }
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM {$table} WHERE id = :id");
        $stmt->execute(['id' => $subjectId]);

        return (int) $stmt->fetchColumn() === 1;
    }
}
