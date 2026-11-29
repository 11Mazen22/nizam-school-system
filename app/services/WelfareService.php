<?php

declare(strict_types=1);

namespace App\Services;

use App\Middleware\AcademicYearContext;
use App\Repositories\WelfareRepository;
use RuntimeException;

final class WelfareService
{
    private const TYPES     = ['infraction', 'reward'];
    private const SEVERITIES= ['low', 'medium', 'high'];
    private const HEALTH_TYPES = ['allergy', 'medication', 'clinic_visit', 'condition'];

    /**
     * REQ-E.2 -- the incident lifecycle is explicit. A report is assessed,
     * answered, resolved and then reviewed; a mistaken entry is voided from
     * `reported` only, with a written reason. Nothing else is a legal move.
     */
    public const STATUSES = ['reported', 'assessed', 'responded', 'resolved', 'reviewed', 'voided'];

    private const TRANSITIONS = [
        'reported'  => ['assessed', 'voided'],
        'assessed'  => ['responded'],
        'responded' => ['resolved'],
        'resolved'  => ['reviewed'],
        'reviewed'  => [],
        'voided'    => [],
    ];

    /** The written note each move requires, keyed by destination. */
    private const REQUIRED_NOTE = [
        'assessed'  => 'assessment_note',
        'responded' => 'response_summary',
        'resolved'  => 'resolution_summary',
        'reviewed'  => 'review_outcome',
        'voided'    => 'void_reason',
    ];

    public function __construct(
        private readonly WelfareRepository $repo = new WelfareRepository(),
        private readonly InAppNotificationService $notif = new InAppNotificationService(),
    ) {
    }

    // ── Discipline ───────────────────────────────────────────────────────────

    /** @throws RuntimeException 'no_active_year'|'validation_error' */
    public function logDisciplinary(
        int $studentId, string $date, string $type, string $severity,
        string $title, string $description, ?string $actionTaken, ?int $userId
    ): int {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) { throw new RuntimeException('no_active_year'); }
        if (!in_array($type, self::TYPES, true) || !in_array($severity, self::SEVERITIES, true)
            || $title === '' || $description === '') {
            throw new RuntimeException('validation_error');
        }

        $id = $this->repo->createDisciplinary(
            $yearId, $studentId, $date, $type, $severity, $title, $description, $actionTaken, $userId
        );

        ActivityLogger::log('welfare.discipline.create', 'students', $studentId,
            "Discipline log: {$type}/{$severity} — {$title}");

        // Notify admins about high-severity infractions, once per incident.
        if ($type === 'infraction' && $severity === 'high') {
            $this->notif->notifyAdminsOnce(
                'welfare.high_severity.' . $id,
                'High-Severity Incident Logged',
                'تم تسجيل حادثة عالية الخطورة',
                "A high-severity discipline record was logged: {$title}",
                "تم تسجيل سلوك عالي الخطورة: {$title}",
                "/welfare/discipline/{$id}"
            );
        }

        return $id;
    }

    public function deleteDisciplinary(int $id): void
    {
        // Kept for the legacy route name only. A recorded incident is history:
        // it is voided with a reason, never erased (REQ-E.2).
        throw new RuntimeException('use_void');
    }

    /**
     * Move one incident to the next legal state, stamping the current-state
     * column and appending one history row in the same transaction.
     *
     * @throws RuntimeException 'not_found'|'illegal_transition'|'note_required'|'no_active_year'
     */
    public function transitionDisciplinary(int $id, string $to, string $note, ?int $userId): void
    {
        if (!in_array($to, self::STATUSES, true)) {
            throw new RuntimeException('illegal_transition');
        }
        $note = trim($note);
        if ($note === '') {
            throw new RuntimeException('note_required');
        }

        $pdo = \App\Database::connection();
        DbTransaction::run(function () use ($id, $to, $note, $userId, $pdo): void {
            $record = $this->repo->findDisciplinary($id);
            if ($record === null) {
                throw new RuntimeException('not_found');
            }
            $from = (string) $record['status'];
            if (!in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
                throw new RuntimeException('illegal_transition');
            }
            $this->repo->transitionDisciplinary($id, $to, $note, $userId);
            $this->repo->appendIncidentEvent($id, $from, $to, $userId, $note);
        });

        ActivityLogger::log('welfare.discipline.' . $to, 'disciplinary_records', $id, $note);

        if ($to === 'voided') {
            $this->notif->notifyOnce(
                (int) ($userId ?? 0),
                'welfare.voided.' . $id,
                'Incident Voided',
                'تم إلغاء حادثة',
                'A discipline incident was voided: ' . $note,
                'تم إلغاء تسجيل حادثة: ' . $note,
                '/welfare/discipline'
            );
        }
    }

    /** @return list<array<string,mixed>> */
    public function incidentHistory(int $id): array
    {
        return $this->repo->incidentEvents($id);
    }

    public function findDisciplinary(int $id): ?array
    {
        return $this->repo->findDisciplinary($id);
    }

    /** The next legal states for a record, for the screen to render. */
    public function nextStates(string $status): array
    {
        return self::TRANSITIONS[$status] ?? [];
    }

    public function getDisciplinaryForStudent(int $studentId): array
    {
        return $this->repo->disciplinaryForStudent($studentId);
    }

    public function getAllDisciplinary(?string $type = null, ?string $severity = null): array
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) { return []; }
        return $this->repo->allDisciplinary($yearId, $type, $severity);
    }

    // ── Health ───────────────────────────────────────────────────────────────

    /** @throws RuntimeException 'validation_error' */
    public function logHealth(
        int $studentId, string $recordType, string $dateLogged,
        string $title, string $details, ?int $userId
    ): int {
        if (!in_array($recordType, self::HEALTH_TYPES, true) || $title === '' || $details === '') {
            throw new RuntimeException('validation_error');
        }
        $id = $this->repo->createHealth($studentId, $recordType, $dateLogged, $title, $details, $userId);
        ActivityLogger::log('welfare.health.create', 'students', $studentId,
            "Health record: {$recordType} — {$title}");
        return $id;
    }

    /**
     * Void a mistaken health entry with a written reason (REQ-32.8).
     *
     * @throws RuntimeException 'not_found'|'already_voided'|'reason_required'
     */
    public function voidHealth(int $id, string $reason, ?int $userId): void
    {
        $record = $this->repo->findHealth($id);
        if ($record === null) {
            throw new RuntimeException('not_found');
        }
        if ((string) ($record['status'] ?? 'active') === 'voided') {
            throw new RuntimeException('already_voided');
        }
        $reason = trim($reason);
        if (mb_strlen($reason, 'UTF-8') < 5) {
            throw new RuntimeException('reason_required');
        }

        DbTransaction::run(fn () => $this->repo->voidHealth($id, $reason, $userId));
        ActivityLogger::log(
            'welfare.health.void',
            'health_records',
            $id,
            sprintf('Voided health record "%s" for student %d: %s', (string) $record['title'], (int) $record['student_id'], $reason)
        );
    }

    public function getHealthForStudent(int $studentId): array
    {
        return $this->repo->healthForStudent($studentId);
    }

    public function getAllHealth(?string $type = null): array
    {
        return $this->repo->allHealth($type);
    }
}
