<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BaccalaureateExceptionRepository;
use RuntimeException;

/**
 * Decision 150/2026, Article 10 -- exceptional absence and illness.
 *
 * The decree attaches consequences to three facts: an exceptional absence
 * with a medical report, a second opportunity granted free of charge, and an
 * illness that means the year is not counted against the learner. All three
 * are recorded as an explicit case with the report that supports it and the
 * approval that authorises it. Nothing here changes a mark or an attendance
 * status by itself; it supplies the authoritative basis a human decision can
 * point at, and it refuses to let a consequence exist without that basis.
 */
final class BaccalaureateExceptionService
{
    public const ERR_TYPE = 'type';
    public const ERR_DATES = 'dates';
    public const ERR_REPORT = 'report';
    public const ERR_NOT_FOUND = 'not_found';
    public const ERR_ALREADY_DECIDED = 'already_decided';
    public const ERR_SECOND_NOT_GRANTED = 'second_not_granted';
    public const ERR_SECOND_USED = 'second_used';
    public const ERR_SECOND_DATE = 'second_date';
    public const ERR_REJECT_REASON = 'reject_reason';

    public const TYPES = ['exceptional_absence', 'exam_illness', 'year_illness', 'sudden_illness_exam'];

    public function __construct(private readonly BaccalaureateExceptionRepository $repo = new BaccalaureateExceptionRepository())
    {
    }

    /** @return list<array<string,mixed>> */
    public function cases(int $studentId, int $yearId): array
    {
        return $this->repo->forStudent($studentId, $yearId);
    }

    /**
     * Record a case. It starts pending: only an approval gives it effect.
     */
    public function record(
        int $studentId,
        int $yearId,
        string $type,
        string $fromDate,
        ?string $toDate,
        string $reportReference,
        ?string $reportIssuer,
        bool $grantSecondOpportunity,
        ?string $notes,
        ?int $actorId
    ): int {
        if (!in_array($type, self::TYPES, true)) {
            throw new RuntimeException(self::ERR_TYPE);
        }
        if (!self::isDate($fromDate)) {
            throw new RuntimeException(self::ERR_DATES);
        }
        if ($toDate !== null && $toDate !== '' && (!self::isDate($toDate) || $toDate < $fromDate)) {
            throw new RuntimeException(self::ERR_DATES);
        }
        if (trim($reportReference) === '') {
            throw new RuntimeException(self::ERR_REPORT);
        }

        return $this->repo->create(
            $studentId,
            $yearId,
            $type,
            $fromDate,
            $toDate === '' ? null : $toDate,
            trim($reportReference),
            $reportIssuer === null || trim($reportIssuer) === '' ? null : trim($reportIssuer),
            $grantSecondOpportunity,
            $notes === null || trim($notes) === '' ? null : trim($notes),
            $actorId
        );
    }

    /**
     * Approve a pending case. Article 10 requires approval before the absence
     * or the illness has any effect, so an approved case is never re-decided
     * silently: the service refuses instead of overwriting the record.
     */
    public function approve(int $caseId, ?int $actorId): void
    {
        $case = $this->requireCase($caseId);
        if ((string) $case['approval_status'] !== 'pending') {
            throw new RuntimeException(self::ERR_ALREADY_DECIDED);
        }
        $this->repo->approve($caseId, $actorId);
        ActivityLogger::log('baccalaureate.exception_approved', 'students', (int) $case['student_id'], 'Article 10 case approved', [
            'case_id' => $caseId,
            'type' => (string) $case['case_type'],
            'actor' => $actorId,
        ]);
    }

    public function reject(int $caseId, ?int $actorId, string $reason): void
    {
        $case = $this->requireCase($caseId);
        if ((string) $case['approval_status'] !== 'pending') {
            throw new RuntimeException(self::ERR_ALREADY_DECIDED);
        }
        if (trim($reason) === '') {
            throw new RuntimeException(self::ERR_REJECT_REASON);
        }
        $this->repo->reject($caseId, $actorId, trim($reason));
        ActivityLogger::log('baccalaureate.exception_rejected', 'students', (int) $case['student_id'], 'Article 10 case rejected', [
            'case_id' => $caseId,
            'actor' => $actorId,
        ]);
    }

    /** Mark the free second opportunity as used on a date. */
    public function useSecondOpportunity(int $caseId, string $date, ?int $actorId): void
    {
        $case = $this->requireCase($caseId);
        if ((string) $case['approval_status'] !== 'approved' || (int) $case['second_opportunity_granted'] !== 1) {
            throw new RuntimeException(self::ERR_SECOND_NOT_GRANTED);
        }
        if ($case['second_opportunity_used_on'] !== null) {
            throw new RuntimeException(self::ERR_SECOND_USED);
        }
        if (!self::isDate($date)) {
            throw new RuntimeException(self::ERR_SECOND_DATE);
        }
        $this->repo->markSecondOpportunityUsed($caseId, $date);
        ActivityLogger::log('baccalaureate.second_opportunity_used', 'students', (int) $case['student_id'], 'Free second opportunity used', [
            'case_id' => $caseId,
            'used_on' => $date,
            'actor' => $actorId,
        ]);
    }

    /**
     * What Article 10 currently means for this learner, derived only from
     * approved cases.
     *
     * @return array{cases:list<array<string,mixed>>,approved:int,pending:int,rejected:int,
     *               year_not_counted:bool,second_opportunity_available:bool,
     *               second_opportunity_used:bool,excused_absences:int,unsupported_excused:int}
     */
    public function summary(int $studentId, int $yearId): array
    {
        $cases = $this->repo->forStudent($studentId, $yearId);
        $approved = $pending = $rejected = 0;
        $yearNotCounted = false;
        $secondAvailable = false;
        $secondUsed = false;
        foreach ($cases as $case) {
            $status = (string) $case['approval_status'];
            if ($status === 'pending') {
                $pending++;
                continue;
            }
            if ($status === 'rejected') {
                $rejected++;
                continue;
            }
            $approved++;
            if ((string) $case['case_type'] === 'year_illness') {
                $yearNotCounted = true;
            }
            if ((int) $case['second_opportunity_granted'] === 1) {
                if ($case['second_opportunity_used_on'] === null) {
                    $secondAvailable = true;
                } else {
                    $secondUsed = true;
                }
            }
        }

        $excused = $this->repo->excusedAbsenceCount($studentId, $yearId);

        return [
            'cases' => $cases,
            'approved' => $approved,
            'pending' => $pending,
            'rejected' => $rejected,
            'year_not_counted' => $yearNotCounted,
            'second_opportunity_available' => $secondAvailable,
            'second_opportunity_used' => $secondUsed,
            'excused_absences' => $excused,
            // An excused absence without an approved Article 10 case has no
            // authoritative basis on file; shown as a gap, never assumed away.
            'unsupported_excused' => $approved === 0 ? $excused : 0,
        ];
    }

    /** @return array<string,mixed> */
    private function requireCase(int $caseId): array
    {
        $case = $this->repo->find($caseId);
        if ($case === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        return $case;
    }

    private static function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
