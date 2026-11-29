<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/** Executive Office: time-bounded delegated authority. */
final class ExecutiveDelegationRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return array<int, array<string, mixed>> */
    public function all(?string $status = null, ?int $delegateUserId = null): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($status !== null && $status !== 'all') {
            $where[] = 'd.status = :status';
            $params['status'] = $status;
        }
        if ($delegateUserId !== null) {
            $where[] = 'delegate.user_id = :delegate_user';
            $params['delegate_user'] = $delegateUserId;
        }
        $stmt = $this->db->prepare(
            "SELECT d.*,
                    COALESCE(du.full_name, dt.full_name) AS delegate_name,
                    COALESCE(gu.full_name, gt.full_name) AS delegator_name,
                    dp.name_en AS delegate_position_en, dp.name_ar AS delegate_position_ar,
                    gp.name_en AS delegator_position_en, gp.name_ar AS delegator_position_ar,
                    delegate.user_id AS delegate_user_id, delegator.user_id AS delegator_user_id,
                    approver.full_name AS approver_name, revoker.full_name AS revoker_name
             FROM executive_delegations d
             JOIN executive_memberships delegator ON delegator.id = d.delegator_membership_id
             JOIN executive_memberships delegate ON delegate.id = d.delegate_membership_id
             JOIN executive_positions gp ON gp.id = delegator.position_id
             JOIN executive_positions dp ON dp.id = delegate.position_id
             LEFT JOIN users du ON du.id = delegate.user_id
             LEFT JOIN teachers dt ON dt.id = delegate.teacher_id
             LEFT JOIN users gu ON gu.id = delegator.user_id
             LEFT JOIN teachers gt ON gt.id = delegator.teacher_id
             LEFT JOIN users approver ON approver.id = d.approved_by
             LEFT JOIN users revoker ON revoker.id = d.revoked_by
             WHERE " . implode(' AND ', $where) . '
             ORDER BY CASE d.status WHEN \'active\' THEN 0 WHEN \'pending\' THEN 1 ELSE 2 END, d.ends_on ASC, d.id DESC'
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT d.*, COALESCE(du.full_name, dt.full_name) AS delegate_name,
                    COALESCE(gu.full_name, gt.full_name) AS delegator_name,
                    delegate.user_id AS delegate_user_id, delegator.user_id AS delegator_user_id
             FROM executive_delegations d
             JOIN executive_memberships delegator ON delegator.id = d.delegator_membership_id
             JOIN executive_memberships delegate ON delegate.id = d.delegate_membership_id
             LEFT JOIN users du ON du.id = delegate.user_id
             LEFT JOIN teachers dt ON dt.id = delegate.teacher_id
             LEFT JOIN users gu ON gu.id = delegator.user_id
             LEFT JOIN teachers gt ON gt.id = delegator.teacher_id
             WHERE d.id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO executive_delegations
               (delegator_membership_id, delegate_membership_id, scope, starts_on, ends_on, status, reason, created_by, approved_by, approved_at)
             VALUES (:delegator, :delegate, :scope, :starts, :ends, :status, :reason, :created_by, :approved_by, :approved_at)"
        );
        $stmt->execute($data);
        return (int) $this->db->lastInsertId();
    }

    public function approve(int $id, int $userId): void
    {
        $stmt = $this->db->prepare(
            "UPDATE executive_delegations
             SET status = CASE WHEN starts_on <= CURRENT_DATE THEN 'active' ELSE 'pending' END,
                 approved_by = :user, approved_at = NOW()
             WHERE id = :id AND approved_at IS NULL AND status = 'pending'"
        );
        $stmt->execute(['user' => $userId, 'id' => $id]);
    }

    public function revoke(int $id, int $userId, string $reason): void
    {
        $stmt = $this->db->prepare(
            "UPDATE executive_delegations
             SET status = 'revoked', revoked_by = :user, revoked_at = NOW(), revocation_reason = :reason
             WHERE id = :id AND status <> 'revoked'"
        );
        $stmt->execute(['user' => $userId, 'reason' => $reason, 'id' => $id]);
    }

    public function hasOverlap(int $delegateMembershipId, string $scope, string $startsOn, string $endsOn): bool
    {
        $scopeClause = $scope === 'all' ? '' : "AND (d.scope = :scope OR d.scope = 'all')";
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM executive_delegations d
             WHERE d.delegate_membership_id = :delegate
               AND d.status IN ('pending','active')
               AND d.starts_on <= :ends AND d.ends_on >= :starts
               {$scopeClause}"
        );
        $params = ['delegate' => $delegateMembershipId, 'starts' => $startsOn, 'ends' => $endsOn];
        if ($scope !== 'all') {
            $params['scope'] = $scope;
        }
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Approved, in-date delegations to one user where both memberships are
     * still active. This is the single query that makes expiry and revocation
     * take effect on the very next request.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeForUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT d.*, delegator.user_id AS delegator_user_id,
                    COALESCE(gu.full_name, gt.full_name) AS delegator_name
             FROM executive_delegations d
             JOIN executive_memberships delegate ON delegate.id = d.delegate_membership_id
             JOIN executive_memberships delegator ON delegator.id = d.delegator_membership_id
             LEFT JOIN users gu ON gu.id = delegator.user_id
             LEFT JOIN teachers gt ON gt.id = delegator.teacher_id
             WHERE delegate.user_id = :uid AND delegate.status = 'active'
               AND (delegate.ends_on IS NULL OR delegate.ends_on >= CURRENT_DATE)
               AND delegator.status = 'active'
               AND (delegator.ends_on IS NULL OR delegator.ends_on >= CURRENT_DATE)
               AND d.status IN ('active','pending') AND d.approved_at IS NOT NULL
               AND d.starts_on <= CURRENT_DATE AND d.ends_on >= CURRENT_DATE
             ORDER BY d.ends_on ASC, d.id DESC"
        );
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetchAll();
    }

    public function expireDue(): int
    {
        $stmt = $this->db->prepare("UPDATE executive_delegations SET status = 'expired' WHERE status = 'active' AND ends_on < CURRENT_DATE");
        $stmt->execute();
        return $stmt->rowCount();
    }
}
