<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Retention policy, legal hold and disposal.
 *
 * The only tables this repository may ever delete from are the transient
 * technical record classes in DISPOSABLE. Academic, financial, HR and audit
 * records have no entry here, so no caller can ask for them.
 */
final class RetentionRepository
{
    /** @var array<string, array{table: string, date: string}> */
    public const DISPOSABLE = [
        'notifications' => ['table' => 'notifications', 'date' => 'created_at'],
        'login_attempts' => ['table' => 'login_attempts', 'date' => 'attempted_at'],
        'request_replays' => ['table' => 'request_replays', 'date' => 'created_at'],
    ];

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    // ------------------------------------------------------------ policies

    /** @return list<array<string,mixed>> */
    public function policies(): array
    {
        return $this->db->query(
            'SELECT p.*, c.full_name AS created_by_name, r.full_name AS retired_by_name
             FROM retention_policies p
             LEFT JOIN users c ON c.id = p.created_by
             LEFT JOIN users r ON r.id = p.retired_by
             ORDER BY p.status ASC, p.domain ASC'
        )->fetchAll() ?: [];
    }

    public function findPolicy(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM retention_policies WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function findPolicyByDomain(string $domain): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM retention_policies WHERE domain = :domain');
        $stmt->execute(['domain' => $domain]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function createPolicy(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO retention_policies
                (domain, label, retention_value, retention_unit, basis, status, created_by, created_at)
             VALUES (:domain, :label, :value, :unit, :basis, :status, :actor, :now)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function retirePolicy(int $id, int $actorId, string $reason, string $at): void
    {
        $this->db->prepare(
            "UPDATE retention_policies
                SET status = 'retired', retired_by = :actor, retired_at = :at, retire_reason = :reason
              WHERE id = :id AND status = 'active'"
        )->execute(['actor' => $actorId, 'at' => $at, 'reason' => $reason, 'id' => $id]);
    }

    // --------------------------------------------------------------- holds

    /** @return list<array<string,mixed>> */
    public function holds(): array
    {
        return $this->db->query(
            'SELECT h.*, p.full_name AS placed_by_name, r.full_name AS released_by_name
             FROM legal_holds h
             LEFT JOIN users p ON p.id = h.placed_by
             LEFT JOIN users r ON r.id = h.released_by
             ORDER BY h.status ASC, h.placed_at DESC'
        )->fetchAll() ?: [];
    }

    public function findHold(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM legal_holds WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Any active hold that covers the class, including a hold on every class. */
    public function activeHoldCovering(string $domain): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM legal_holds
              WHERE status = 'active' AND (domain IS NULL OR domain = :domain)
              ORDER BY id ASC LIMIT 1"
        );
        $stmt->execute(['domain' => $domain]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function anyActiveHold(): ?array
    {
        $row = $this->db->query(
            "SELECT * FROM legal_holds WHERE status = 'active' ORDER BY id ASC LIMIT 1"
        )->fetch();

        return $row ?: null;
    }

    public function placeHold(?string $domain, string $reason, ?string $authority, int $actorId, string $at): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO legal_holds (domain, reason, authority_reference, status, placed_by, placed_at)
             VALUES (:domain, :reason, :authority, 'active', :actor, :at)"
        );
        $stmt->execute([
            'domain' => $domain,
            'reason' => $reason,
            'authority' => $authority,
            'actor' => $actorId,
            'at' => $at,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function releaseHold(int $id, int $actorId, string $reason, string $at): void
    {
        $this->db->prepare(
            "UPDATE legal_holds
                SET status = 'released', released_by = :actor, released_at = :at, release_reason = :reason
              WHERE id = :id AND status = 'active'"
        )->execute(['actor' => $actorId, 'at' => $at, 'reason' => $reason, 'id' => $id]);
    }

    // --------------------------------------------------------- dispositions

    /** @return list<array<string,mixed>> */
    public function dispositions(int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            'SELECT d.*, p.label AS policy_label, p.retention_value, p.retention_unit,
                    ur.full_name AS requester_name, ud.full_name AS decider_name
             FROM retention_dispositions d
             JOIN retention_policies p ON p.id = d.policy_id
             LEFT JOIN users ur ON ur.id = d.requested_by
             LEFT JOIN users ud ON ud.id = d.decided_by
             ORDER BY CASE d.status WHEN \'pending\' THEN 0 ELSE 1 END, d.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    public function findDisposition(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT d.*, p.label AS policy_label, ur.full_name AS requester_name, ud.full_name AS decider_name
             FROM retention_dispositions d
             JOIN retention_policies p ON p.id = d.policy_id
             LEFT JOIN users ur ON ur.id = d.requested_by
             LEFT JOIN users ud ON ud.id = d.decided_by
             WHERE d.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Lock one disposition row for the deciding transaction. */
    public function lockDisposition(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM retention_dispositions WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function pendingForPolicy(int $policyId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM retention_dispositions
              WHERE policy_id = :policy AND status = 'pending'
              ORDER BY id ASC LIMIT 1"
        );
        $stmt->execute(['policy' => $policyId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createDisposition(
        int $policyId,
        string $domain,
        string $cutoff,
        int $count,
        int $actorId,
        string $at
    ): int {
        $stmt = $this->db->prepare(
            "INSERT INTO retention_dispositions
                (policy_id, domain, cutoff_date, eligible_count, status, requested_by, requested_at)
             VALUES (:policy, :domain, :cutoff, :count, 'pending', :actor, :at)"
        );
        $stmt->execute([
            'policy' => $policyId,
            'domain' => $domain,
            'cutoff' => $cutoff,
            'count' => $count,
            'actor' => $actorId,
            'at' => $at,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function markRejected(int $id, int $actorId, string $note, string $at): void
    {
        $this->db->prepare(
            "UPDATE retention_dispositions
                SET status = 'rejected', decided_by = :actor, decided_at = :at, decision_note = :note
              WHERE id = :id AND status = 'pending'"
        )->execute(['actor' => $actorId, 'at' => $at, 'note' => $note, 'id' => $id]);
    }

    public function markCompleted(int $id, int $actorId, ?string $note, int $disposed, string $at): void
    {
        $this->db->prepare(
            "UPDATE retention_dispositions
                SET status = 'completed', decided_by = :actor, decided_at = :at,
                    decision_note = :note, disposed_count = :disposed, executed_at = :executed
              WHERE id = :id AND status = 'pending'"
        )->execute([
            'actor' => $actorId,
            'at' => $at,
            'note' => $note,
            'disposed' => $disposed,
            'executed' => $at,
            'id' => $id,
        ]);
    }

    // ----------------------------------------------------------- the data

    public function countOlderThan(string $domain, string $cutoff): int
    {
        $target = $this->target($domain);
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM ' . $target['table'] . ' WHERE ' . $target['date'] . ' < :cutoff'
        );
        $stmt->execute(['cutoff' => $cutoff]);

        return (int) $stmt->fetchColumn();
    }

    public function deleteOlderThan(string $domain, string $cutoff): int
    {
        $target = $this->target($domain);
        $stmt = $this->db->prepare(
            'DELETE FROM ' . $target['table'] . ' WHERE ' . $target['date'] . ' < :cutoff'
        );
        $stmt->execute(['cutoff' => $cutoff]);

        return $stmt->rowCount();
    }

    /** @return array{table: string, date: string} */
    private function target(string $domain): array
    {
        if (!isset(self::DISPOSABLE[$domain])) {
            throw new \RuntimeException('unknown_domain');
        }

        return self::DISPOSABLE[$domain];
    }
}
