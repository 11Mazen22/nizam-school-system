<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * REQ-15.5 -- the one shared record of an approval decision.
 *
 * The domain services own their state machines; this table only remembers that
 * a named person decided a named thing, and why. It is append-only: there is no
 * update method and no delete method on purpose.
 */
final class ApprovalRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function record(
        string $source,
        int $subjectId,
        string $subjectLabel,
        string $action,
        ?string $note,
        ?int $actorId,
        string $at
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO approval_decisions (source, subject_id, subject_label, action, note, actor_id, decided_at)
             VALUES (:source, :subject, :label, :action, :note, :actor, :at)'
        );
        $stmt->execute([
            'source' => $source,
            'subject' => $subjectId,
            'label' => $subjectLabel,
            'action' => $action,
            'note' => $note,
            'actor' => $actorId,
            'at' => $at,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @param list<string>|null $sources the only sources the viewer may read;
     *        null means unfiltered (used by the engine itself, never by a screen)
     * @return list<array<string,mixed>>
     */
    public function history(int $limit = 100, ?array $sources = null): array
    {
        if ($sources !== null && $sources === []) {
            return [];
        }
        $sql = 'SELECT a.*, u.full_name AS actor_name
                  FROM approval_decisions a
                  LEFT JOIN users u ON u.id = a.actor_id';
        $params = [];
        if ($sources !== null) {
            $placeholders = [];
            foreach (array_values($sources) as $index => $source) {
                $key = 'source' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $source;
            }
            $sql .= ' WHERE a.source IN (' . implode(', ', $placeholders) . ')';
        }
        $sql .= ' ORDER BY a.decided_at DESC, a.id DESC LIMIT :limit';
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function historyFor(string $source, int $subjectId): array
    {
        $stmt = $this->db->prepare(
            'SELECT a.*, u.full_name AS actor_name
               FROM approval_decisions a
               LEFT JOIN users u ON u.id = a.actor_id
              WHERE a.source = :source AND a.subject_id = :subject
              ORDER BY a.decided_at ASC, a.id ASC'
        );
        $stmt->execute(['source' => $source, 'subject' => $subjectId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @param list<string>|null $sources @return array<string,int> source => decisions taken */
    public function counts(?array $sources = null): array
    {
        if ($sources !== null && $sources === []) {
            return [];
        }
        $sql = 'SELECT source, COUNT(*) AS n FROM approval_decisions';
        $params = [];
        if ($sources !== null) {
            $placeholders = [];
            foreach (array_values($sources) as $index => $source) {
                $key = 'source' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $source;
            }
            $sql .= ' WHERE source IN (' . implode(', ', $placeholders) . ')';
        }
        $sql .= ' GROUP BY source ORDER BY source';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $out = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $out[(string) $row['source']] = (int) $row['n'];
        }

        return $out;
    }
}
