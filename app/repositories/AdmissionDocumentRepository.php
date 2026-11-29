<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

/**
 * Nizam -- admissions documents and stage history.
 *
 * Two narrow concerns that both hang off one application: which papers the
 * family has handed in, and how the application moved through the pipeline.
 * Kept apart from AdmissionsRepository (which owns the application row) so the
 * current state and the record of how it got there stay distinguishable.
 */
final class AdmissionDocumentRepository
{
    /** The checklist every application is measured against, in display order. */
    public const KINDS = [
        'birth_certificate',
        'identity',
        'photo',
        'previous_school',
        'medical',
        'report_card',
        'other',
    ];

    /** @return list<array<string,mixed>> checklist rows, merged with the required set */
    public function checklist(int $applicationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM admissions_documents WHERE application_id = :app ORDER BY id ASC'
        );
        $stmt->execute(['app' => $applicationId]);
        $byKind = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $byKind[(string) $row['kind']] = $row;
        }

        $rows = [];
        foreach (self::KINDS as $kind) {
            $rows[] = $byKind[$kind] ?? [
                'id' => null,
                'application_id' => $applicationId,
                'kind' => $kind,
                'is_received' => 0,
                'received_on' => null,
                'original_name' => null,
                'stored_name' => null,
                'mime_type' => null,
                'size_bytes' => null,
                'notes' => null,
            ];
        }

        return $rows;
    }

    /** @return array<string,mixed>|null */
    public function findByKind(int $applicationId, string $kind): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM admissions_documents WHERE application_id = :app AND kind = :kind'
        );
        $stmt->execute(['app' => $applicationId, 'kind' => $kind]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM admissions_documents WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Record a document as received, with or without a file. One row per kind,
     * so a second upload corrects the first.
     *
     * @param array<string,mixed> $data
     */
    public function upsert(int $applicationId, string $kind, array $data): int
    {
        $existing = $this->findByKind($applicationId, $kind);
        $pdo = Database::connection();

        if ($existing === null) {
            $stmt = $pdo->prepare(
                'INSERT INTO admissions_documents
                    (application_id, kind, original_name, stored_name, mime_type, size_bytes,
                     checksum_sha256, is_received, received_on, verified_by, notes)
                 VALUES
                    (:app, :kind, :original, :stored, :mime, :size,
                     :checksum, :received, :received_on, :verifier, :notes)'
            );
            $stmt->execute([
                'app' => $applicationId,
                'kind' => $kind,
                'original' => $data['original_name'] ?? null,
                'stored' => $data['stored_name'] ?? null,
                'mime' => $data['mime_type'] ?? null,
                'size' => $data['size_bytes'] ?? null,
                'checksum' => $data['checksum_sha256'] ?? null,
                'received' => (int) ($data['is_received'] ?? 1),
                'received_on' => $data['received_on'] ?? date('Y-m-d'),
                'verifier' => $data['verified_by'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            return (int) $pdo->lastInsertId();
        }

        $stmt = $pdo->prepare(
            'UPDATE admissions_documents
             SET original_name = COALESCE(:original, original_name),
                 stored_name = COALESCE(:stored, stored_name),
                 mime_type = COALESCE(:mime, mime_type),
                 size_bytes = COALESCE(:size, size_bytes),
                 checksum_sha256 = COALESCE(:checksum, checksum_sha256),
                 is_received = :received,
                 received_on = COALESCE(:received_on, received_on),
                 verified_by = :verifier,
                 notes = COALESCE(:notes, notes)
             WHERE id = :id'
        );
        $stmt->execute([
            'original' => $data['original_name'] ?? null,
            'stored' => $data['stored_name'] ?? null,
            'mime' => $data['mime_type'] ?? null,
            'size' => $data['size_bytes'] ?? null,
            'checksum' => $data['checksum_sha256'] ?? null,
            'received' => (int) ($data['is_received'] ?? 1),
            'received_on' => $data['received_on'] ?? null,
            'verifier' => $data['verified_by'] ?? null,
            'notes' => $data['notes'] ?? null,
            'id' => (int) $existing['id'],
        ]);

        return (int) $existing['id'];
    }

    public function markNotReceived(int $applicationId, string $kind): void
    {
        Database::connection()
            ->prepare('UPDATE admissions_documents SET is_received = 0, received_on = NULL WHERE application_id = :app AND kind = :kind')
            ->execute(['app' => $applicationId, 'kind' => $kind]);
    }

    /** @return array{received:int,total:int,missing:list<string>} */
    public function completeness(int $applicationId): array
    {
        $received = 0;
        $missing = [];
        foreach ($this->checklist($applicationId) as $row) {
            if ((int) $row['is_received'] === 1) {
                $received++;
            } else {
                $missing[] = (string) $row['kind'];
            }
        }

        return ['received' => $received, 'total' => count(self::KINDS), 'missing' => $missing];
    }

    /** Append one step to the trail. History is never edited. */
    public function recordHistory(int $applicationId, ?string $from, string $to, ?string $note, ?int $actorId): void
    {
        Database::connection()->prepare(
            'INSERT INTO admissions_history (application_id, from_status, to_status, note, actor_id, created_at)
             VALUES (:app, :from, :to, :note, :actor, NOW())'
        )->execute([
            'app' => $applicationId,
            'from' => $from,
            'to' => $to,
            'note' => $note === null ? null : mb_substr($note, 0, 500),
            'actor' => $actorId,
        ]);
    }

    /** @return list<array<string,mixed>> newest first */
    public function history(int $applicationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT h.*, u.full_name AS actor_name
             FROM admissions_history h
             LEFT JOIN users u ON u.id = h.actor_id
             WHERE h.application_id = :app
             ORDER BY h.created_at DESC, h.id DESC'
        );
        $stmt->execute(['app' => $applicationId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * How long each waiting application has been in its current stage, so the
     * office can see who is being forgotten rather than only who is new.
     *
     * @return list<array<string,mixed>>
     */
    public function waiting(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT a.id, a.application_number, a.applicant_name, a.status,
                    COALESCE(
                      (SELECT MAX(h.created_at) FROM admissions_history h
                       WHERE h.application_id = a.id AND h.to_status = a.status),
                      a.created_at
                    ) AS since
             FROM admissions_applications a
             WHERE a.academic_year_id = :year
               AND a.status NOT IN ('enrolled', 'rejected')
             ORDER BY since ASC"
        );
        $stmt->execute(['year' => $yearId]);

        $rows = [];
        $today = new \DateTimeImmutable(date('Y-m-d'));
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $since = new \DateTimeImmutable(substr((string) $row['since'], 0, 10));
            $row['days_waiting'] = max(0, (int) $since->diff($today)->format('%a'));
            $rows[] = $row;
        }

        return $rows;
    }

    /** Count of applications per stage, for the pipeline header. */
    public function documentsMissing(int $yearId): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM admissions_applications a
             WHERE a.academic_year_id = :year
               AND a.status IN ('application', 'review', 'assessment', 'decision')
               AND (SELECT COUNT(*) FROM admissions_documents d
                    WHERE d.application_id = a.id AND d.is_received = 1) < :expected"
        );
        $stmt->execute(['year' => $yearId, 'expected' => count(self::KINDS)]);

        return (int) $stmt->fetchColumn();
    }
}
