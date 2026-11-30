<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

/** Decision 150/2026, Article 10: the exception case file, append-only facts. */
final class BaccalaureateExceptionRepository
{
    /** @return list<array<string,mixed>> */
    public function forStudent(int $studentId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.*, u.full_name AS approved_by_name, cr.full_name AS created_by_name
               FROM baccalaureate_exception_cases c
               LEFT JOIN users u ON u.id = c.approved_by
               LEFT JOIN users cr ON cr.id = c.created_by
              WHERE c.student_id = :student AND c.academic_year_id = :year
              ORDER BY c.from_date DESC, c.id DESC'
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);
        return $stmt->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM baccalaureate_exception_cases WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function create(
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
        $stmt = Database::connection()->prepare(
            'INSERT INTO baccalaureate_exception_cases
                (student_id, academic_year_id, case_type, from_date, to_date, report_reference,
                 report_issuer, second_opportunity_granted, notes, created_by)
             VALUES
                (:student, :year, :type, :from_date, :to_date, :report,
                 :issuer, :granted, :notes, :actor)'
        );
        $stmt->execute([
            'student' => $studentId,
            'year' => $yearId,
            'type' => $type,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'report' => $reportReference,
            'issuer' => $reportIssuer,
            'granted' => $grantSecondOpportunity ? 1 : 0,
            'notes' => $notes,
            'actor' => $actorId,
        ]);
        return (int) Database::connection()->lastInsertId();
    }

    public function approve(int $id, ?int $actorId): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE baccalaureate_exception_cases
                SET approval_status = 'approved', approved_by = :actor,
                    approved_at = CURRENT_TIMESTAMP, rejection_reason = NULL
              WHERE id = :id"
        );
        $stmt->execute(['actor' => $actorId, 'id' => $id]);
    }

    public function reject(int $id, ?int $actorId, string $reason): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE baccalaureate_exception_cases
                SET approval_status = 'rejected', approved_by = :actor,
                    approved_at = CURRENT_TIMESTAMP, rejection_reason = :reason,
                    second_opportunity_granted = FALSE, second_opportunity_used_on = NULL
              WHERE id = :id"
        );
        $stmt->execute(['actor' => $actorId, 'reason' => $reason, 'id' => $id]);
    }

    public function markSecondOpportunityUsed(int $id, string $date): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE baccalaureate_exception_cases SET second_opportunity_used_on = :used WHERE id = :id'
        );
        $stmt->execute(['used' => $date, 'id' => $id]);
    }

    /** Excused attendance rows recorded for the learner in the year. */
    public function excusedAbsenceCount(int $studentId, int $yearId): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM attendance_records
              WHERE student_id = :student AND academic_year_id = :year AND status = 'excused'"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);
        return (int) $stmt->fetchColumn();
    }
}
