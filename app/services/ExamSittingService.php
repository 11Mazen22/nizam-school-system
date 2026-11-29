<?php

declare(strict_types=1);

namespace App\Services;

use App\Middleware\AcademicYearContext;
use App\Repositories\ExamSittingRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Examination scheduling (REQ-5.11).
 *
 * Authorising an exceptional opportunity and scheduling the actual sitting are
 * two different acts (Article 10). This service owns the second one:
 *
 *   - a sitting has a real date, a start and an end, an optional room, an
 *     optional class and subject scope, a type and a closed status;
 *   - a room, an invigilator and a learner cannot be in two overlapping
 *     sittings at once;
 *   - capacity is enforced when a candidate is added;
 *   - a replacement or exceptional candidate must rest on an approved,
 *     unused Article 10 opportunity or carry a written authorisation
 *     reference -- scheduling never invents an entitlement;
 *   - a sitting is published only when it has candidates and a lead
 *     invigilator, and completed only when every candidate has an outcome;
 *   - nothing is deleted: a sitting is cancelled and an assignment is ended.
 *
 * No examination duration, pass mark or number of invigilators is invented;
 * those come from the school's own examination regulations.
 */
final class ExamSittingService
{
    public const TYPES = ['regular', 'replacement', 'exceptional'];
    public const STATUSES = ['planned', 'open', 'completed', 'cancelled'];
    public const CANDIDATE_STATUSES = ['invited', 'confirmed', 'attended', 'absent', 'cancelled'];
    public const ROLES = ['lead', 'assistant'];

    public function __construct(
        private readonly ExamSittingRepository $repo = new ExamSittingRepository(),
        private readonly InAppNotificationService $notifications = new InAppNotificationService(),
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function forExam(int $examId): array
    {
        return $this->repo->forExam($examId);
    }

    public function find(int $id): ?array
    {
        return $this->repo->find($id);
    }

    /** @return list<array<string,mixed>> */
    public function candidates(int $sittingId): array
    {
        return $this->repo->candidates($sittingId);
    }

    /** @return list<array<string,mixed>> */
    public function invigilators(int $sittingId): array
    {
        return $this->repo->invigilators($sittingId);
    }

    /** @return list<array<string,mixed>> */
    public function rooms(): array
    {
        return $this->repo->activeRooms();
    }

    /** @return list<array<string,mixed>> */
    public function users(): array
    {
        return $this->repo->activeUsers();
    }

    /** @return list<array<string,mixed>> */
    public function classes(int $yearId): array
    {
        return $this->repo->classesForYear($yearId);
    }

    /**
     * @throws RuntimeException 'exam_not_found'|'year_closed'|'type_invalid'|'date_invalid'|'date_past'
     *                          |'time_invalid'|'time_order'|'subject_not_found'|'class_not_found'
     *                          |'room_not_found'|'capacity_invalid'|'notes_too_long'|'room_conflict'
     */
    public function create(
        int $examId,
        string $type,
        string $date,
        string $start,
        string $end,
        ?int $roomId,
        ?int $subjectId,
        ?int $classId,
        ?int $capacity,
        string $notes,
        ?int $actorId,
    ): int {
        $exam = $this->repo->exam($examId);
        if ($exam === null) {
            throw new RuntimeException('exam_not_found');
        }
        $yearId = (int) $exam['academic_year_id'];
        if ($yearId !== AcademicYearContext::activeYearId() || AcademicYearContext::isClosed()) {
            throw new RuntimeException('year_closed');
        }
        if (!in_array($type, self::TYPES, true)) {
            throw new RuntimeException('type_invalid');
        }

        $day = DateTimeImmutable::createFromFormat('!Y-m-d', trim($date));
        if ($day === false || $day->format('Y-m-d') !== trim($date)) {
            throw new RuntimeException('date_invalid');
        }
        if ($day->format('Y-m-d') < date('Y-m-d')) {
            throw new RuntimeException('date_past');
        }

        $start = trim($start);
        $end = trim($end);
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) !== 1
            || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end) !== 1) {
            throw new RuntimeException('time_invalid');
        }
        if ($end <= $start) {
            throw new RuntimeException('time_order');
        }

        if ($subjectId !== null && $subjectId > 0) {
            if (!$this->repo->subjectExists($subjectId)) {
                throw new RuntimeException('subject_not_found');
            }
        } else {
            $subjectId = null;
        }

        if ($classId !== null && $classId > 0) {
            if ($this->repo->classInYear($classId, $yearId) === null) {
                throw new RuntimeException('class_not_found');
            }
        } else {
            $classId = null;
        }

        if ($roomId !== null && $roomId > 0) {
            $room = $this->repo->room($roomId);
            if ($room === null) {
                throw new RuntimeException('room_not_found');
            }
            if ($capacity === null || $capacity <= 0) {
                $capacity = $room['capacity'] === null ? null : (int) $room['capacity'];
            }
            if ($this->repo->roomConflicts($yearId, $day->format('Y-m-d'), $start, $end, $roomId, null) !== []) {
                throw new RuntimeException('room_conflict');
            }
        } else {
            $roomId = null;
        }

        if ($capacity !== null && ($capacity < 1 || $capacity > 1000)) {
            throw new RuntimeException('capacity_invalid');
        }

        $notes = trim($notes);
        if (mb_strlen($notes) > 500) {
            throw new RuntimeException('notes_too_long');
        }

        $now = date('Y-m-d H:i:s');
        $id = $this->repo->create([
            'exam_id' => $examId,
            'academic_year_id' => $yearId,
            'subject_id' => $subjectId,
            'class_id' => $classId,
            'sitting_type' => $type,
            'scheduled_date' => $day->format('Y-m-d'),
            'start_time' => $start . ':00',
            'end_time' => $end . ':00',
            'room_id' => $roomId,
            'capacity' => $capacity,
            'status' => 'planned',
            'notes' => $notes === '' ? null : $notes,
            'created_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        ActivityLogger::log(
            'exam.sitting_created',
            'exam_sittings',
            $id,
            sprintf('Sitting #%d created for exam #%d (%s)', $id, $examId, $type),
            ['exam_id' => $examId, 'type' => $type, 'date' => $day->format('Y-m-d'), 'actor_id' => $actorId]
        );

        return $id;
    }

    /**
     * Publish a planned sitting: it becomes visible to candidates and its
     * invigilators are notified. Both a candidate list and a lead invigilator
     * are required, because an empty sitting is not an examination.
     *
     * @param array<string,mixed> $sitting
     * @throws RuntimeException 'invalid_transition'|'no_candidates'|'lead_invigilator_required'
     */
    public function publish(array $sitting, ?int $actorId): void
    {
        if ((string) $sitting['status'] !== 'planned') {
            throw new RuntimeException('invalid_transition');
        }
        if ($this->repo->candidateCount((int) $sitting['id']) < 1) {
            throw new RuntimeException('no_candidates');
        }
        if ($this->repo->activeLeadCount((int) $sitting['id']) < 1) {
            throw new RuntimeException('lead_invigilator_required');
        }

        $this->repo->setStatus((int) $sitting['id'], 'open');
        $this->repo->markNotified((int) $sitting['id']);

        $title = 'Sitting notice';
        $titleAr = 'إشعار جلوس';
        $body = sprintf('A sitting for %s is scheduled on %s at %s.', (string) ($sitting['exam_en'] ?? 'the exam'), (string) $sitting['scheduled_date'], substr((string) $sitting['start_time'], 0, 5));
        $bodyAr = sprintf('تم تحديد جلسة لامتحان %s يوم %s الساعة %s.', (string) ($sitting['exam_ar'] ?? ''), (string) $sitting['scheduled_date'], substr((string) $sitting['start_time'], 0, 5));

        foreach ($this->repo->invigilators((int) $sitting['id']) as $invigilator) {
            if ($invigilator['removed_at'] !== null) {
                continue;
            }
            $this->notifications->notifyOnce(
                (int) $invigilator['user_id'],
                'exam_sitting:' . (int) $sitting['id'] . ':invigilator',
                $title,
                $titleAr,
                $body,
                $bodyAr,
                '/exam-sittings/' . (int) $sitting['id'],
                'system',
                'high'
            );
        }

        foreach ($this->repo->candidates((int) $sitting['id']) as $candidate) {
            if ((string) $candidate['status'] === 'cancelled') {
                continue;
            }
            $userId = $this->repo->linkedStudentUser((int) $candidate['student_id']);
            if ($userId === null) {
                continue;
            }
            $this->notifications->notifyOnce(
                $userId,
                'exam_sitting:' . (int) $sitting['id'] . ':candidate:' . $userId,
                $title,
                $titleAr,
                $body,
                $bodyAr,
                '/exam-sittings/' . (int) $sitting['id'],
                'academic',
                'high'
            );
        }

        ActivityLogger::log('exam.sitting_published', 'exam_sittings', (int) $sitting['id'],
            'Sitting #' . (int) $sitting['id'] . ' published to candidates', ['actor_id' => $actorId]);
    }

    /**
     * @param array<string,mixed> $sitting
     * @throws RuntimeException 'invalid_transition'|'attendance_incomplete'
     */
    public function complete(array $sitting, ?int $actorId): void
    {
        if ((string) $sitting['status'] !== 'open') {
            throw new RuntimeException('invalid_transition');
        }
        foreach ($this->repo->candidates((int) $sitting['id']) as $candidate) {
            if (in_array((string) $candidate['status'], ['invited', 'confirmed'], true)) {
                throw new RuntimeException('attendance_incomplete');
            }
        }

        $this->repo->setStatus((int) $sitting['id'], 'completed');
        ActivityLogger::log('exam.sitting_completed', 'exam_sittings', (int) $sitting['id'],
            'Sitting #' . (int) $sitting['id'] . ' completed', ['actor_id' => $actorId]);
    }

    /**
     * @param array<string,mixed> $sitting
     * @throws RuntimeException 'already_completed'|'already_cancelled'|'reason_required'
     */
    public function cancel(array $sitting, string $reason, ?int $actorId): void
    {
        $status = (string) $sitting['status'];
        if ($status === 'completed') {
            throw new RuntimeException('already_completed');
        }
        if ($status === 'cancelled') {
            throw new RuntimeException('already_cancelled');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw new RuntimeException('reason_required');
        }

        $this->repo->setStatus((int) $sitting['id'], 'cancelled');
        ActivityLogger::log('exam.sitting_cancelled', 'exam_sittings', (int) $sitting['id'],
            'Sitting #' . (int) $sitting['id'] . ' cancelled: ' . $reason, ['actor_id' => $actorId]);
    }

    /**
     * @param array<string,mixed> $sitting
     * @throws RuntimeException 'sitting_closed'|'student_not_found'|'student_not_enrolled'
     *                          |'student_not_in_class'|'already_scheduled'|'sitting_full'
     *                          |'authorization_required'|'candidate_conflict'|'notes_too_long'
     */
    public function addCandidate(array $sitting, string $studentCode, string $authorization, string $notes, ?int $actorId): int
    {
        if (!in_array((string) $sitting['status'], ['planned', 'open'], true)) {
            throw new RuntimeException('sitting_closed');
        }

        $student = $this->repo->studentByCode(trim($studentCode));
        if ($student === null) {
            throw new RuntimeException('student_not_found');
        }
        $studentId = (int) $student['id'];
        $yearId = (int) $sitting['academic_year_id'];
        $classId = $this->repo->studentClassInYear($studentId, $yearId);
        if ($classId === null) {
            throw new RuntimeException('student_not_enrolled');
        }
        if ($sitting['class_id'] !== null && (int) $sitting['class_id'] !== $classId) {
            throw new RuntimeException('student_not_in_class');
        }
        if ($this->repo->candidateExists((int) $sitting['id'], $studentId)) {
            throw new RuntimeException('already_scheduled');
        }
        if ($sitting['capacity'] !== null && $this->repo->candidateCount((int) $sitting['id']) >= (int) $sitting['capacity']) {
            throw new RuntimeException('sitting_full');
        }

        $authorization = trim($authorization);
        $type = (string) $sitting['sitting_type'];
        if ($type !== 'regular') {
            if ($authorization === '' && !$this->repo->hasApprovedOpportunity($studentId, $yearId)) {
                throw new RuntimeException('authorization_required');
            }
        }
        if (mb_strlen($authorization) > 160) {
            throw new RuntimeException('notes_too_long');
        }
        $notes = trim($notes);
        if (mb_strlen($notes) > 500) {
            throw new RuntimeException('notes_too_long');
        }

        $date = (string) $sitting['scheduled_date'];
        $start = substr((string) $sitting['start_time'], 0, 5);
        $end = substr((string) $sitting['end_time'], 0, 5);
        if ($this->repo->candidateConflicts($studentId, $date, $start, $end, (int) $sitting['id']) !== []) {
            throw new RuntimeException('candidate_conflict');
        }

        $attempt = $type === 'regular'
            ? null
            : $this->repo->nextAttemptNumber((int) $sitting['exam_id'], $studentId, $sitting['subject_id'] === null ? null : (int) $sitting['subject_id']);

        $now = date('Y-m-d H:i:s');
        $id = $this->repo->addCandidate([
            'sitting_id' => (int) $sitting['id'],
            'student_id' => $studentId,
            'attempt_number' => $attempt,
            'status' => 'invited',
            'authorization_reference' => $authorization === '' ? null : $authorization,
            'notes' => $notes === '' ? null : $notes,
            'created_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        ActivityLogger::log(
            'exam.candidate_scheduled',
            'exam_sitting_candidates',
            $id,
            sprintf('Student #%d invited to sitting #%d', $studentId, (int) $sitting['id']),
            ['sitting_id' => (int) $sitting['id'], 'attempt' => $attempt, 'actor_id' => $actorId]
        );

        $userId = $this->repo->linkedStudentUser($studentId);
        if ($userId !== null && (string) $sitting['status'] === 'open') {
            $this->notifications->notifyOnce(
                $userId,
                'exam_sitting:' . (int) $sitting['id'] . ':candidate:' . $userId,
                'Sitting notice',
                'إشعار جلوس',
                'You have been invited to a sitting on ' . $date . ' at ' . $start . '.',
                'تمت دعوتك لجلسة يوم ' . $date . ' الساعة ' . $start . '.',
                '/exam-sittings/' . (int) $sitting['id'],
                'academic',
                'high'
            );
        }

        return $id;
    }

    /**
     * @param array<string,mixed> $sitting
     * @param array<string,mixed> $candidate
     * @throws RuntimeException 'candidate_not_in_sitting'|'sitting_not_open'|'sitting_cancelled'
     *                          |'status_invalid'|'sitting_completed'
     */
    public function markCandidate(array $sitting, array $candidate, string $status, ?int $actorId): void
    {
        if ((int) $candidate['sitting_id'] !== (int) $sitting['id']) {
            throw new RuntimeException('candidate_not_in_sitting');
        }
        if (!in_array($status, ['confirmed', 'attended', 'absent', 'cancelled'], true)) {
            throw new RuntimeException('status_invalid');
        }
        if ((string) $sitting['status'] === 'cancelled') {
            throw new RuntimeException('sitting_cancelled');
        }
        if ((string) $sitting['status'] === 'planned') {
            throw new RuntimeException('sitting_not_open');
        }
        if ((string) $sitting['status'] === 'completed' && $status === 'cancelled') {
            throw new RuntimeException('sitting_completed');
        }

        $this->repo->markCandidate((int) $candidate['id'], $status);
        ActivityLogger::log(
            'exam.candidate_' . $status,
            'exam_sitting_candidates',
            (int) $candidate['id'],
            sprintf('Candidate #%d marked %s in sitting #%d', (int) $candidate['id'], $status, (int) $sitting['id']),
            ['sitting_id' => (int) $sitting['id'], 'actor_id' => $actorId]
        );
    }

    /**
     * @param array<string,mixed> $sitting
     * @throws RuntimeException 'sitting_closed'|'role_invalid'|'user_not_found'
     *                          |'already_invigilating'|'invigilator_conflict'
     */
    public function addInvigilator(array $sitting, int $userId, string $role, ?int $actorId): int
    {
        if (!in_array((string) $sitting['status'], ['planned', 'open'], true)) {
            throw new RuntimeException('sitting_closed');
        }
        if (!in_array($role, self::ROLES, true)) {
            throw new RuntimeException('role_invalid');
        }
        if (!$this->repo->userExists($userId)) {
            throw new RuntimeException('user_not_found');
        }
        if ($this->repo->activeInvigilator((int) $sitting['id'], $userId) !== null) {
            throw new RuntimeException('already_invigilating');
        }

        $date = (string) $sitting['scheduled_date'];
        $start = substr((string) $sitting['start_time'], 0, 5);
        $end = substr((string) $sitting['end_time'], 0, 5);
        if ($this->repo->invigilatorConflicts($userId, $date, $start, $end, (int) $sitting['id']) !== []) {
            throw new RuntimeException('invigilator_conflict');
        }

        $id = $this->repo->addInvigilator([
            'sitting_id' => (int) $sitting['id'],
            'user_id' => $userId,
            'role' => $role,
            'assigned_by' => $actorId,
            'assigned_at' => date('Y-m-d H:i:s'),
        ]);

        $this->notifications->notifyOnce(
            $userId,
            'exam_sitting:' . (int) $sitting['id'] . ':invigilator',
            'Invigilation assignment',
            'تكليف بالإشراف',
            'You are assigned to a sitting on ' . $date . ' at ' . $start . '.',
            'تم تكليفك بالإشراف على جلسة يوم ' . $date . ' الساعة ' . $start . '.',
            '/exam-sittings/' . (int) $sitting['id'],
            'system',
            'normal'
        );

        ActivityLogger::log('exam.invigilator_assigned', 'exam_sitting_invigilators', $id,
            sprintf('User #%d assigned as %s to sitting #%d', $userId, $role, (int) $sitting['id']),
            ['sitting_id' => (int) $sitting['id'], 'actor_id' => $actorId]);

        return $id;
    }

    /**
     * @param array<string,mixed> $sitting
     * @param array<string,mixed> $invigilator
     * @throws RuntimeException 'invigilator_not_in_sitting'|'already_removed'|'sitting_completed'
     */
    public function removeInvigilator(array $sitting, array $invigilator, ?int $actorId): void
    {
        if ((int) $invigilator['sitting_id'] !== (int) $sitting['id']) {
            throw new RuntimeException('invigilator_not_in_sitting');
        }
        if ($invigilator['removed_at'] !== null) {
            throw new RuntimeException('already_removed');
        }
        if ((string) $sitting['status'] === 'completed') {
            throw new RuntimeException('sitting_completed');
        }

        $this->repo->removeInvigilator((int) $invigilator['id'], $actorId);
        ActivityLogger::log('exam.invigilator_removed', 'exam_sitting_invigilators', (int) $invigilator['id'],
            'Invigilator removed from sitting #' . (int) $sitting['id'], ['actor_id' => $actorId]);
    }
}
