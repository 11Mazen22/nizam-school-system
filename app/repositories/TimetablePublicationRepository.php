<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

final class TimetablePublicationRepository
{
    public function current(int $yearId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.*, u.full_name AS publisher_name, w.full_name AS withdrawer_name
               FROM timetable_publications p
               LEFT JOIN users u ON u.id = p.published_by
               LEFT JOIN users w ON w.id = p.withdrawn_by
              WHERE p.academic_year_id = :year'
        );
        $stmt->execute(['year' => $yearId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * The exact slots a publication covers, in a stable order. Used both to
     * count and to fingerprint; the same query feeds both so the fingerprint
     * can never describe a different set than the count.
     *
     * @return list<array<string,mixed>>
     */
    public function snapshotRows(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT class_id, day_of_week, period_number, subject_id,
                    COALESCE(teacher_id, 0) AS teacher_id, COALESCE(room_id, 0) AS room_id
               FROM timetables
              WHERE academic_year_id = :year
              ORDER BY class_id, day_of_week, period_number, id'
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll();
    }

    /** Insert or update the one current row for the year. */
    public function store(int $yearId, int $version, int $slots, string $hash, int $actor, ?string $note, bool $withdraw): void
    {
        $pdo = Database::connection();
        $existing = $this->current($yearId);
        if ($existing === null) {
            $stmt = $pdo->prepare(
                'INSERT INTO timetable_publications
                    (academic_year_id, version, slot_count, snapshot_hash, published_by, published_at,
                     withdrawn_by, withdrawn_at, note, updated_at)
                 VALUES (:year, :version, :slots, :hash, :publisher, :published, :withdrawer, :withdrawn, :note, NOW())'
            );
            $stmt->execute([
                'year' => $yearId,
                'version' => $version,
                'slots' => $slots,
                'hash' => $hash,
                'publisher' => $withdraw ? null : $actor,
                'published' => $withdraw ? null : date('Y-m-d H:i:s'),
                'withdrawer' => $withdraw ? $actor : null,
                'withdrawn' => $withdraw ? date('Y-m-d H:i:s') : null,
                'note' => $note,
            ]);

            return;
        }

        if ($withdraw) {
            $stmt = $pdo->prepare(
                'UPDATE timetable_publications
                    SET withdrawn_by = :actor, withdrawn_at = NOW(), note = :note, updated_at = NOW()
                  WHERE academic_year_id = :year'
            );
            $stmt->execute(['actor' => $actor, 'note' => $note, 'year' => $yearId]);

            return;
        }

        $stmt = $pdo->prepare(
            'UPDATE timetable_publications
                SET version = :version, slot_count = :slots, snapshot_hash = :hash,
                    published_by = :actor, published_at = NOW(),
                    withdrawn_by = NULL, withdrawn_at = NULL, note = :note, updated_at = NOW()
              WHERE academic_year_id = :year'
        );
        $stmt->execute([
            'version' => $version, 'slots' => $slots, 'hash' => $hash,
            'actor' => $actor, 'note' => $note, 'year' => $yearId,
        ]);
    }

    public function appendEvent(int $yearId, string $action, int $version, int $slots, string $hash, ?int $actor, ?string $note): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO timetable_publication_events
                (academic_year_id, action, version, slot_count, snapshot_hash, actor_user_id, note, created_at)
             VALUES (:year, :action, :version, :slots, :hash, :actor, :note, NOW())'
        );
        $stmt->execute([
            'year' => $yearId, 'action' => $action, 'version' => $version,
            'slots' => $slots, 'hash' => $hash, 'actor' => $actor, 'note' => $note,
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function events(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT e.*, u.full_name AS actor_name
               FROM timetable_publication_events e
               LEFT JOIN users u ON u.id = e.actor_user_id
              WHERE e.academic_year_id = :year
              ORDER BY e.id DESC'
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll();
    }
}
