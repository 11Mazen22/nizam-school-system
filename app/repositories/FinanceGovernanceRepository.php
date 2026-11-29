<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Finance governance: dated periods, per-approver limits and invoice waivers.
 *
 * Money writes here lock the invoice row, exactly like recordPayment(), so two
 * approvers cannot both consume the same remaining balance.
 */
final class FinanceGovernanceRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    // ------------------------------------------------------------- periods

    /** @return list<array<string,mixed>> */
    public function periods(): array
    {
        return $this->db->query(
            'SELECT p.*, u.full_name AS closed_by_name
             FROM finance_periods p
             LEFT JOIN users u ON u.id = p.closed_by
             ORDER BY p.starts_on DESC, p.id DESC'
        )->fetchAll() ?: [];
    }

    public function findPeriod(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM finance_periods WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return array<string,mixed>|null a period whose dates overlap the given range */
    public function overlappingPeriod(string $startsOn, string $endsOn): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM finance_periods
             WHERE starts_on <= :ends AND ends_on >= :starts
             LIMIT 1'
        );
        $stmt->execute(['ends' => $endsOn, 'starts' => $startsOn]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createPeriod(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO finance_periods (label, starts_on, ends_on, status, created_by, created_at)
             VALUES (:label, :starts, :ends, :status, :actor, :now)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function closePeriod(int $id, int $actorId, string $reason, string $at): void
    {
        $this->db->prepare(
            "UPDATE finance_periods
                SET status = 'closed', closed_by = :actor, closed_at = :at, close_reason = :reason
              WHERE id = :id AND status = 'open'"
        )->execute(['actor' => $actorId, 'at' => $at, 'reason' => $reason, 'id' => $id]);
    }

    /** Is the given calendar date inside a closed period? */
    public function isDateLocked(string $date): bool
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM finance_periods
             WHERE status = 'closed' AND starts_on <= :date_start AND ends_on >= :date_end"
        );
        $stmt->execute(['date_start' => $date, 'date_end' => $date]);

        return (int) $stmt->fetchColumn() > 0;
    }

    // -------------------------------------------------------------- limits

    /** @return list<array<string,mixed>> */
    public function limits(): array
    {
        return $this->db->query(
            'SELECT l.*, u.full_name AS user_name, u.username, s.full_name AS set_by_name
             FROM finance_approval_limits l
             JOIN users u ON u.id = l.user_id
             LEFT JOIN users s ON s.id = l.set_by
             ORDER BY u.full_name ASC'
        )->fetchAll() ?: [];
    }

    public function findLimit(int $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM finance_approval_limits WHERE user_id = :user');
        $stmt->execute(['user' => $userId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return list<array<string,mixed>> active accounts that may receive a limit */
    public function activeUsers(): array
    {
        return $this->db->query(
            'SELECT id, username, full_name FROM users WHERE is_active = 1 ORDER BY full_name ASC'
        )->fetchAll() ?: [];
    }

    public function upsertLimit(int $userId, float $maxAmount, int $actorId): void
    {        $existing = $this->findLimit($userId);
        if ($existing === null) {
            $this->db->prepare(
                'INSERT INTO finance_approval_limits (user_id, max_amount, set_by, created_at, updated_at)
                 VALUES (:user, :max, :actor, NOW(), NOW())'
            )->execute(['user' => $userId, 'max' => $maxAmount, 'actor' => $actorId]);

            return;
        }
        $this->db->prepare(
            'UPDATE finance_approval_limits SET max_amount = :max, set_by = :actor, updated_at = NOW() WHERE user_id = :user'
        )->execute(['max' => $maxAmount, 'actor' => $actorId, 'user' => $userId]);
    }

    // ------------------------------------------------------------- waivers

    public function createWaiver(int $invoiceId, float $amount, string $reason, ?int $actorId): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO finance_waivers (invoice_id, amount, reason, status, requested_by, requested_at)
             VALUES (:invoice, :amount, :reason, 'pending', :actor, :now)"
        );
        $stmt->execute([
            'invoice' => $invoiceId,
            'amount' => $amount,
            'reason' => $reason,
            'actor' => $actorId,
            'now' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function findWaiver(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT w.*, i.invoice_number, i.student_id, i.total_amount, i.discount_amount, i.paid_amount,
                    i.status AS invoice_status, s.full_name AS student_name, s.student_code,
                    ur.full_name AS requester_name, ud.full_name AS decider_name
             FROM finance_waivers w
             JOIN student_invoices i ON i.id = w.invoice_id
             JOIN students s ON s.id = i.student_id
             LEFT JOIN users ur ON ur.id = w.requested_by
             LEFT JOIN users ud ON ud.id = w.decided_by
             WHERE w.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function waiversForInvoice(int $invoiceId): array
    {
        $stmt = $this->db->prepare(
            'SELECT w.*, ur.full_name AS requester_name, ud.full_name AS decider_name
             FROM finance_waivers w
             LEFT JOIN users ur ON ur.id = w.requested_by
             LEFT JOIN users ud ON ud.id = w.decided_by
             WHERE w.invoice_id = :invoice
             ORDER BY CASE w.status WHEN \'pending\' THEN 0 ELSE 1 END, w.id DESC'
        );
        $stmt->execute(['invoice' => $invoiceId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function pendingWaivers(int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            "SELECT w.*, i.invoice_number, s.full_name AS student_name, s.student_code, ur.full_name AS requester_name
             FROM finance_waivers w
             JOIN student_invoices i ON i.id = w.invoice_id
             JOIN students s ON s.id = i.student_id
             LEFT JOIN users ur ON ur.id = w.requested_by
             WHERE w.status = 'pending'
             ORDER BY w.requested_at ASC, w.id ASC
             LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    public function markDecided(int $id, string $status, ?int $actorId, ?string $note): void
    {
        $this->db->prepare(
            'UPDATE finance_waivers
                SET status = :status, decided_by = :actor, decided_at = :at, decision_note = :note
              WHERE id = :id AND status = \'pending\''
        )->execute([
            'status' => $status,
            'actor' => $actorId,
            'at' => date('Y-m-d H:i:s'),
            'note' => $note,
            'id' => $id,
        ]);
    }

    /**
     * Apply an approved waiver to its invoice under a row lock.
     *
     * @return array{discount:float,paid:float,status:string}
     * @throws \RuntimeException invoice_not_found|invoice_cancelled|waiver_exceeds_balance
     */
    public function applyWaiver(int $invoiceId, float $amount): array
    {
        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $lock = $this->db->prepare(
                'SELECT total_amount, discount_amount, paid_amount, status
                 FROM student_invoices WHERE id = :id FOR UPDATE'
            );
            $lock->execute(['id' => $invoiceId]);
            $invoice = $lock->fetch();
            if ($invoice === false) {
                throw new \RuntimeException('invoice_not_found');
            }
            if ((string) $invoice['status'] === 'cancelled') {
                throw new \RuntimeException('invoice_cancelled');
            }

            $remaining = round(
                (float) $invoice['total_amount'] - (float) $invoice['discount_amount'] - (float) $invoice['paid_amount'],
                2
            );
            if ($amount > $remaining + 0.001) {
                throw new \RuntimeException('waiver_exceeds_balance');
            }

            $discount = round((float) $invoice['discount_amount'] + $amount, 2);
            $paid = round((float) $invoice['paid_amount'], 2);
            $net = round((float) $invoice['total_amount'] - $discount, 2);
            $status = $paid + 0.001 >= $net ? 'paid' : ($paid > 0.0 ? 'partial' : 'pending');

            $this->db->prepare(
                'UPDATE student_invoices SET discount_amount = :discount, status = :status, updated_at = :now WHERE id = :id'
            )->execute([
                'discount' => $discount,
                'status' => $status,
                'now' => date('Y-m-d H:i:s'),
                'id' => $invoiceId,
            ]);

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return ['discount' => $discount, 'paid' => $paid, 'status' => $status];
        } catch (\Throwable $e) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
