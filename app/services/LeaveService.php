<?php

declare(strict_types=1);

namespace App\Services;

use App\Middleware\AcademicYearContext;
use App\Repositories\HrRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * REQ-K.2 -- staff leave with balances and a recorded decision.
 *
 * An approved leave is drawn from an entitlement for one teacher, one
 * academic year and one leave type. The school enters the entitlement; the
 * service never invents one. `unpaid` is the one type that draws no balance,
 * because it is unpaid by definition.
 *
 * Rules enforced here:
 *  - the end date cannot precede the start date;
 *  - the number of days is calendar days inclusive, snapshotted on the row so
 *    a later date edit cannot silently change what was approved;
 *  - a teacher cannot hold two overlapping pending/approved leaves;
 *  - approval is refused when the requested days exceed the remaining balance;
 *  - only a pending request can be decided, once.
 */
final class LeaveService
{
    /** Types that draw on an entitlement. `unpaid` is unlimited on purpose. */
    public const BALANCED_TYPES = ['annual', 'sick', 'emergency'];
    public const TYPES = ['annual', 'sick', 'emergency', 'unpaid'];
    public const MAX_ENTITLEMENT = 366.0;

    public function __construct(private readonly HrRepository $repo = new HrRepository())
    {
    }

    public static function countDays(string $start, string $end): float
    {
        $from = new DateTimeImmutable($start);
        $to = new DateTimeImmutable($end);
        if ($to < $from) {
            throw new RuntimeException('invalid_range');
        }

        return (float) ($from->diff($to)->days + 1);
    }

    /**
     * @throws RuntimeException 'no_active_year'|'invalid_range'|'validation_error'|'overlapping_leave'
     */
    public function request(int $teacherId, string $type, string $start, string $end, string $reason, ?int $actorId = null): int
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            throw new RuntimeException('no_active_year');
        }
        if ($teacherId <= 0 || !in_array($type, self::TYPES, true) || trim($reason) === '') {
            throw new RuntimeException('validation_error');
        }
        $days = self::countDays($start, $end);
        if ($this->repo->hasOverlappingLeave($teacherId, $start, $end)) {
            throw new RuntimeException('overlapping_leave');
        }

        $id = $this->repo->createLeave([
            'teacher_id' => $teacherId,
            'academic_year_id' => $yearId,
            'leave_type' => $type,
            'start_date' => $start,
            'end_date' => $end,
            'days_count' => $days,
            'reason' => trim($reason),
        ]);

        ActivityLogger::log('hr.leave.request', 'staff_leaves', $id,
            "{$type} leave {$start}..{$end} ({$days} day(s))");

        return $id;
    }

    /**
     * Approve or reject. Approval checks the remaining balance for balanced
     * types and records who decided and when.
     *
     * @throws RuntimeException 'not_found'|'not_pending'|'invalid_status'|'insufficient_balance'
     */
    public function decide(int $leaveId, string $status, ?int $actorId, ?string $note = null): void
    {
        if (!in_array($status, ['approved', 'rejected'], true)) {
            throw new RuntimeException('invalid_status');
        }
        $leave = $this->repo->findLeave($leaveId);
        if ($leave === null) {
            throw new RuntimeException('not_found');
        }
        if ((string) $leave['status'] !== 'pending') {
            throw new RuntimeException('not_pending');
        }

        if ($status === 'approved' && in_array((string) $leave['leave_type'], self::BALANCED_TYPES, true)) {
            $balance = $this->balance(
                (int) $leave['teacher_id'],
                (int) $leave['academic_year_id'],
                (string) $leave['leave_type'],
                $leaveId
            );
            if ((float) $leave['days_count'] > $balance['remaining']) {
                throw new RuntimeException('insufficient_balance');
            }
        }

        if (!$this->repo->updateLeaveStatus($leaveId, $status, (int) ($actorId ?? 0), $note)) {
            throw new RuntimeException('not_pending');
        }

        ActivityLogger::log('hr.leave.' . $status, 'staff_leaves', $leaveId,
            $status === 'approved' ? 'Leave approved' : 'Leave rejected');
    }

    /**
     * @return array{entitled:float,taken:float,remaining:float,type:string,unlimited:bool}
     */
    public function balance(int $teacherId, int $yearId, string $type, ?int $excludeLeaveId = null): array
    {
        if (!in_array($type, self::BALANCED_TYPES, true)) {
            return ['entitled' => 0.0, 'taken' => 0.0, 'remaining' => INF, 'type' => $type, 'unlimited' => true];
        }
        $entitlement = $this->repo->entitlement($teacherId, $yearId, $type);
        $entitled = $entitlement === null ? 0.0 : (float) $entitlement['entitled_days'];
        $taken = $this->repo->approvedDays($teacherId, $yearId, $type, $excludeLeaveId);

        return [
            'entitled' => $entitled,
            'taken' => $taken,
            'remaining' => max(0.0, $entitled - $taken),
            'type' => $type,
            'unlimited' => false,
        ];
    }

    /** @throws RuntimeException 'invalid_days' */
    public function setEntitlement(int $teacherId, int $yearId, string $type, float $days, ?int $actorId): void
    {
        if (!in_array($type, self::TYPES, true) || $days < 0 || $days > self::MAX_ENTITLEMENT) {
            throw new RuntimeException('invalid_days');
        }
        $this->repo->upsertEntitlement($teacherId, $yearId, $type, $days, $actorId);
        ActivityLogger::log('hr.leave.entitlement', 'teachers', $teacherId,
            "{$type} entitlement set to {$days} day(s) for year {$yearId}");
    }

    /**
     * Entitlement and balance for every teacher in a year, for the HR screen.
     *
     * @param list<array<string,mixed>> $teachers
     * @return array<int, array<string, array<string,mixed>>>
     */
    public function matrix(int $yearId, array $teachers): array
    {
        $stored = $this->repo->entitlementsForYear($yearId);
        $out = [];
        foreach ($teachers as $teacher) {
            $id = (int) $teacher['id'];
            foreach (self::TYPES as $type) {
                $balance = $this->balance($id, $yearId, $type);
                $out[$id][$type] = $balance + [
                    'stored' => isset($stored[$id][$type]),
                ];
            }
        }

        return $out;
    }
}
