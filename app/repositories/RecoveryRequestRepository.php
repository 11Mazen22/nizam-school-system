<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

/**
 * Storage for school-assisted recovery requests (migration 119).
 *
 * The queue read joins the account and its issued code so the officer screen
 * can show the true state of a request (redeemed / expired) without a second
 * table of duplicated status.
 */
final class RecoveryRequestRepository
{
    private const SELECT = 'SELECT r.*,
                                   u.username, u.full_name, u.is_active AS user_active,
                                   t.code_prefix AS token_prefix,
                                   t.used_at     AS token_used_at,
                                   t.revoked_at  AS token_revoked_at,
                                   t.expires_at  AS token_expires_at
                              FROM account_recovery_requests r
                              LEFT JOIN users u ON u.id = r.user_id
                              LEFT JOIN account_activation_tokens t ON t.id = r.activation_token_id';

    /**
     * @param array{reference:string,user_id:?int,claimed_identifier:string,
     *              requester_name:?string,contact_note:?string,reason:?string,
     *              requested_at:string,requested_ip:?string} $data
     */
    public function create(array $data): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO account_recovery_requests
                (reference, user_id, claimed_identifier, requester_name, contact_note,
                 reason, status, open_slot, requested_at, requested_ip)
             VALUES (:reference, :user, :identifier, :name, :contact,
                 :reason, :status, 1, :requested, :ip)'
        );
        $stmt->execute([
            'reference' => $data['reference'],
            'user' => $data['user_id'],
            'identifier' => $data['claimed_identifier'],
            'name' => $data['requester_name'],
            'contact' => $data['contact_note'],
            'reason' => $data['reason'],
            'status' => 'pending',
            'requested' => $data['requested_at'],
            'ip' => $data['requested_ip'],
        ]);
    }

    public function findByReference(string $reference): ?array
    {
        $stmt = Database::connection()->prepare(self::SELECT . ' WHERE r.reference = :reference LIMIT 1');
        $stmt->execute(['reference' => $reference]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(self::SELECT . ' WHERE r.id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** The one request still in the queue for an account, if any. */
    public function openForUser(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            self::SELECT . " WHERE r.user_id = :user AND r.open_slot = 1
                              AND r.status IN ('pending','verified')
                            LIMIT 1"
        );
        $stmt->execute(['user' => $userId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function recentCountForIp(string $ip, int $minutes): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM account_recovery_requests
              WHERE requested_ip = :ip AND requested_at >= :since'
        );
        $stmt->execute([
            'ip' => $ip,
            'since' => date('Y-m-d H:i:s', time() - max(1, $minutes) * 60),
        ]);

        return (int) $stmt->fetchColumn();
    }

    /** @return list<array<string,mixed>> */
    public function queue(int $limit = 100): array
    {
        $stmt = Database::connection()->prepare(
            self::SELECT . "
             WHERE r.status IN ('pending','verified')
                OR r.requested_at >= :recent
             ORDER BY CASE r.status WHEN 'pending' THEN 0 WHEN 'verified' THEN 1 ELSE 2 END,
                      r.requested_at DESC
             LIMIT " . max(1, min(500, $limit))
        );
        $stmt->execute(['recent' => date('Y-m-d H:i:s', time() - 30 * 86400)]);

        return $stmt->fetchAll();
    }

    /** @return array{pending:int,verified:int,issued:int,awaiting:int} */
    public function counts(): array
    {
        $pdo = Database::connection();
        $pending = (int) $pdo->query(
            "SELECT COUNT(*) FROM account_recovery_requests WHERE status = 'pending'"
        )->fetchColumn();
        $verified = (int) $pdo->query(
            "SELECT COUNT(*) FROM account_recovery_requests WHERE status = 'verified'"
        )->fetchColumn();
        $awaiting = (int) $pdo->query(
            "SELECT COUNT(*) FROM account_recovery_requests r
               JOIN account_activation_tokens t ON t.id = r.activation_token_id
              WHERE r.status = 'approved' AND t.used_at IS NULL AND t.revoked_at IS NULL
                AND t.expires_at > NOW()"
        )->fetchColumn();

        return [
            'pending' => $pending,
            'verified' => $verified,
            'issued' => $this->issuedCount(),
            'awaiting' => $awaiting,
        ];
    }

    private function issuedCount(): int
    {
        return (int) Database::connection()->query(
            "SELECT COUNT(*) FROM account_recovery_requests WHERE status = 'approved'"
        )->fetchColumn();
    }

    public function markVerified(int $id, ?int $userId, ?int $actorId, ?string $note): bool
    {
        $stmt = Database::connection()->prepare(
            "UPDATE account_recovery_requests
                SET status = 'verified', user_id = :user, verified_at = :now,
                    verified_by = :by, verification_note = :note
              WHERE id = :id AND status = 'pending' AND open_slot = 1"
        );
        $stmt->execute([
            'user' => $userId,
            'now' => date('Y-m-d H:i:s'),
            'by' => $actorId,
            'note' => $note,
            'id' => $id,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function markApproved(int $id, ?int $actorId, int $tokenId, string $expiresAt): bool
    {
        $now = date('Y-m-d H:i:s');
        // Native prepared statements reject a named parameter repeated in one
        // statement, so approved_at and issued_at carry separate names.
        $stmt = Database::connection()->prepare(
            "UPDATE account_recovery_requests
                SET status = 'approved', approved_at = :approved, approved_by = :by,
                    activation_token_id = :token, issued_at = :issued, expires_at = :expires,
                    open_slot = NULL
              WHERE id = :id AND status = 'verified' AND open_slot = 1"
        );
        $stmt->execute([
            'approved' => $now,
            'by' => $actorId,
            'token' => $tokenId,
            'issued' => $now,
            'expires' => $expiresAt,
            'id' => $id,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function markRejected(int $id, ?int $actorId, string $reason): bool
    {
        $stmt = Database::connection()->prepare(
            "UPDATE account_recovery_requests
                SET status = 'rejected', rejected_at = :now, rejected_by = :by,
                    rejection_reason = :reason, open_slot = NULL
              WHERE id = :id AND status IN ('pending','verified') AND open_slot = 1"
        );
        $stmt->execute([
            'now' => date('Y-m-d H:i:s'),
            'by' => $actorId,
            'reason' => $reason,
            'id' => $id,
        ]);

        return $stmt->rowCount() === 1;
    }
}
