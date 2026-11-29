<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\FrontOfficeRepository;
use App\Repositories\StudentRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Front office workflow: intake -> assignment -> work -> resolution -> closing,
 * with an SLA clock that is derived once from the priority.
 *
 * The rules live here, not in the controller and not in the form: a receptionist
 * posting a form and a test calling this class get exactly the same refusals.
 *
 * Deliberate limits:
 *  - a request cannot jump from `new` to `resolved`; someone must own it first,
 *    so the answer to the parent always has a named person behind it;
 *  - resolving requires a written answer of at least five characters; closing
 *    is only possible after resolution, because closing is the record that the
 *    answer was accepted, not a way to hide an unanswered request;
 *  - the SLA deadline is set at assignment and never recomputed on a later
 *    status change, so the overdue history cannot be erased by editing.
 */
final class FrontOfficeService
{
    public const CHANNELS = ['counter', 'phone', 'email', 'portal', 'letter'];
    public const CATEGORIES = ['general', 'complaint', 'academic', 'finance', 'transport', 'health', 'facilities', 'conduct', 'suggestion'];
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];
    public const STATUSES = ['new', 'assigned', 'in_progress', 'resolved', 'closed'];

    /** Hours allowed for a first resolution, per priority. */
    public const SLA_HOURS = ['urgent' => 4, 'high' => 24, 'normal' => 72, 'low' => 120];

    public function __construct(
        private readonly FrontOfficeRepository $repo = new FrontOfficeRepository(),
        private readonly StudentRepository $students = new StudentRepository(),
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int,reference:string}
     */
    public function submit(array $input, ?int $actorId = null): array
    {
        $subject = trim((string) ($input['subject'] ?? ''));
        $requester = trim((string) ($input['requester_name'] ?? ''));
        $channel = (string) ($input['channel'] ?? 'counter');
        $category = (string) ($input['category'] ?? 'general');
        $priority = (string) ($input['priority'] ?? 'normal');

        if (mb_strlen($subject) < 3 || mb_strlen($subject) > 200) {
            throw new RuntimeException('invalid_subject');
        }
        if ($requester === '' || mb_strlen($requester) > 150) {
            throw new RuntimeException('invalid_requester');
        }
        if (!in_array($channel, self::CHANNELS, true)) {
            throw new RuntimeException('invalid_channel');
        }
        if (!in_array($category, self::CATEGORIES, true)) {
            throw new RuntimeException('invalid_category');
        }
        if (!in_array($priority, self::PRIORITIES, true)) {
            throw new RuntimeException('invalid_priority');
        }

        $phone = $this->nullable($input['requester_phone'] ?? null, 40);
        $email = $this->nullable($input['requester_email'] ?? null, 190);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('invalid_email');
        }

        $studentId = null;
        $studentCode = $this->nullable($input['student_code'] ?? null, 40);
        if ($studentCode !== null) {
            $student = $this->students->findActiveByCode($studentCode);
            if ($student === null) {
                throw new RuntimeException('unknown_student');
            }
            $studentId = (int) $student['id'];
        }

        // Works both standalone and inside a caller's transaction (a test, a
        // bulk import): the request and its first trail entry are atomic, and a
        // refusal leaves the caller's transaction usable.
        $db = \App\Database::connection();
        $owns = !$db->inTransaction();
        $savepoint = 'front_office_submit';
        if ($owns) {
            $db->beginTransaction();
        } else {
            $db->exec('SAVEPOINT ' . $savepoint);
        }
        try {
            $id = $this->repo->createRequest([
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'channel' => $channel,
                'category' => $category,
                'subject' => $subject,
                'body' => $this->nullable($input['body'] ?? null, 5000),
                'requester_name' => $requester,
                'requester_phone' => $phone,
                'requester_email' => $email,
                'student_id' => $studentId,
                'priority' => $priority,
                'due_at' => null,
                'created_by' => $actorId,
            ]);
            $reference = sprintf('FO-%s-%05d', date('Y'), $id);
            $this->repo->setReference($id, $reference);
            $this->repo->addEvent($id, 'submitted', null, 'new', null, $actorId);
            if ($owns) {
                $db->commit();
            } else {
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
        } catch (\Throwable $e) {
            if ($owns) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
            } else {
                $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
            }
            throw $e;
        }

        ActivityLogger::log('front_office.request.submitted', 'front_office_request', $id, 'Front office request recorded', [
            'reference' => $reference, 'channel' => $channel, 'category' => $category, 'priority' => $priority,
        ]);

        return ['id' => $id, 'reference' => $reference];
    }

    /** Route the request to a named owner and start the SLA clock. */
    public function assign(array $request, int $assigneeId, ?string $priority = null, ?int $actorId = null): void
    {
        if (!in_array($request['status'], ['new', 'assigned', 'in_progress'], true)) {
            throw new RuntimeException('invalid_transition');
        }
        if ($assigneeId <= 0) {
            throw new RuntimeException('invalid_assignee');
        }
        $priority = $priority ?? (string) $request['priority'];
        if (!in_array($priority, self::PRIORITIES, true)) {
            throw new RuntimeException('invalid_priority');
        }

        // The clock starts when someone becomes responsible. A reassignment keeps
        // the original deadline unless the priority changes, in which case the
        // tighter/looser promise is measured from now -- and the reason is in the
        // trail as a `reassigned` event.
        $dueAt = $request['due_at'];
        if ($dueAt === null || $priority !== (string) $request['priority']) {
            $dueAt = (new DateTimeImmutable('now'))
                ->modify('+' . self::SLA_HOURS[$priority] . ' hours')
                ->format('Y-m-d H:i:s');
        }

        $fields = [
            'assigned_to' => $assigneeId,
            'priority' => $priority,
            'due_at' => $dueAt,
            'status' => $request['status'] === 'in_progress' ? 'in_progress' : 'assigned',
        ];
        $this->repo->updateRequest((int) $request['id'], $fields);
        $this->repo->addEvent(
            (int) $request['id'],
            (int) ($request['assigned_to'] ?? 0) > 0 ? 'reassigned' : 'assigned',
            (string) $request['status'],
            (string) $fields['status'],
            // Language-neutral: the deadline itself, no English words inside a
            // trail that an Arabic session also renders.
            (string) $dueAt,
            $actorId
        );

        ActivityLogger::log('front_office.request.assigned', 'front_office_request', (int) $request['id'], 'Front office request assigned', [
            'assignee_id' => $assigneeId, 'priority' => $priority, 'due_at' => $dueAt,
        ]);

        (new InAppNotificationService())->notify(
            $assigneeId,
            'Front office request assigned',
            'طلب مكتب استقبال مُسند إليك',
            'Request ' . $request['reference'] . ' was assigned to you.',
            'تم إسناد الطلب ' . $request['reference'] . ' إليك.',
            '/front-office/requests/' . (int) $request['id'],
            'system',
            $priority === 'urgent' ? 'high' : 'normal'
        );
    }

    /**
     * Hand a breached request to a manager.
     *
     * The original deadline is deliberately kept: escalation changes who owns
     * the breach, never whether it happened. The manager must be an active
     * account that already holds `front_office.manage`, and the reason is
     * required so the trail says why the desk gave up on the first owner.
     *
     * @param array<string, mixed> $request
     */
    public function escalate(array $request, int $managerId, string $reason, ?int $actorId = null): void
    {
        if (in_array($request['status'], ['resolved', 'closed'], true)) {
            throw new RuntimeException('invalid_transition');
        }
        $dueAt = $request['due_at'];
        if ($dueAt === null || (string) $dueAt >= date('Y-m-d H:i:s')) {
            throw new RuntimeException('not_overdue');
        }
        if ($managerId <= 0) {
            throw new RuntimeException('invalid_escalation_target');
        }
        $eligible = array_map(static fn (array $row): int => (int) $row['id'], $this->repo->escalationManagers());
        if (!in_array($managerId, $eligible, true)) {
            throw new RuntimeException('invalid_escalation_target');
        }
        if ((int) ($request['escalated_to'] ?? 0) === $managerId) {
            throw new RuntimeException('already_escalated');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new RuntimeException('escalation_reason_required');
        }

        $now = date('Y-m-d H:i:s');
        $this->repo->escalateRequest((int) $request['id'], $managerId, $actorId, $reason, $now);
        $this->repo->addEvent(
            (int) $request['id'],
            'escalated',
            (string) $request['status'],
            (string) $request['status'] === 'new' ? 'assigned' : (string) $request['status'],
            $reason,
            $actorId
        );

        ActivityLogger::log('front_office.request.escalated', 'front_office_request', (int) $request['id'], 'Front office request escalated', [
            'manager_id' => $managerId, 'reason' => $reason, 'due_at' => $dueAt,
        ]);

        (new InAppNotificationService())->notify(
            $managerId,
            'Front office request escalated',
            'طلب مكتب استقبال مُصعّد إليك',
            'Request ' . $request['reference'] . ' passed its SLA and was escalated to you: ' . $reason,
            'تجاوز الطلب ' . $request['reference'] . ' مدته المحددة وصُعّد إليك: ' . $reason,
            '/front-office/requests/' . (int) $request['id'],
            'system',
            'high'
        );
    }

    /** The owner has started working on it. */
    public function start(array $request, ?int $actorId = null): void
    {
        if ($request['status'] !== 'assigned') {
            throw new RuntimeException('invalid_transition');
        }
        $this->repo->updateRequest((int) $request['id'], ['status' => 'in_progress']);
        $this->repo->addEvent((int) $request['id'], 'started', 'assigned', 'in_progress', null, $actorId);
        ActivityLogger::log('front_office.request.started', 'front_office_request', (int) $request['id'], 'Work started on front office request');
    }

    /** Answer the requester. The note is the answer, so it is required. */
    public function resolve(array $request, string $note, ?int $actorId = null): void
    {
        if (!in_array($request['status'], ['assigned', 'in_progress'], true)) {
            throw new RuntimeException('invalid_transition');
        }
        $note = trim($note);
        if (mb_strlen($note) < 5) {
            throw new RuntimeException('resolution_required');
        }
        if (mb_strlen($note) > 1000) {
            throw new RuntimeException('resolution_too_long');
        }
        $now = date('Y-m-d H:i:s');
        $this->repo->updateRequest((int) $request['id'], [
            'status' => 'resolved',
            'resolved_at' => $now,
            'resolved_by' => $actorId,
            'resolution_note' => $note,
        ]);
        $this->repo->addEvent((int) $request['id'], 'resolved', (string) $request['status'], 'resolved', $note, $actorId);
        ActivityLogger::log('front_office.request.resolved', 'front_office_request', (int) $request['id'], 'Front office request resolved', [
            'resolution' => $note,
        ]);
    }

    /** Closing records that the answer was accepted. Only after resolution. */
    public function close(array $request, ?int $actorId = null): void
    {
        if ($request['status'] !== 'resolved') {
            throw new RuntimeException('invalid_transition');
        }
        $now = date('Y-m-d H:i:s');
        $this->repo->updateRequest((int) $request['id'], [
            'status' => 'closed',
            'closed_at' => $now,
            'closed_by' => $actorId,
        ]);
        $this->repo->addEvent((int) $request['id'], 'closed', 'resolved', 'closed', null, $actorId);
        ActivityLogger::log('front_office.request.closed', 'front_office_request', (int) $request['id'], 'Front office request closed');
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int,badge:string}
     */
    public function checkInVisitor(array $input, ?int $actorId = null): array
    {
        $name = trim((string) ($input['full_name'] ?? ''));
        $purpose = trim((string) ($input['purpose'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150) {
            throw new RuntimeException('invalid_visitor_name');
        }
        if (mb_strlen($purpose) < 2 || mb_strlen($purpose) > 200) {
            throw new RuntimeException('invalid_purpose');
        }
        $hostId = (int) ($input['host_user_id'] ?? 0);
        $expectedOut = $this->nullable($input['expected_out_at'] ?? null, 19);
        if ($expectedOut !== null && DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $expectedOut) === false) {
            $expectedOut = null;
        }

        $id = $this->repo->createVisitor([
            'full_name' => $name,
            'id_document' => $this->nullable($input['id_document'] ?? null, 60),
            'phone' => $this->nullable($input['phone'] ?? null, 40),
            'organization' => $this->nullable($input['organization'] ?? null, 150),
            'host_user_id' => $hostId > 0 ? $hostId : null,
            'purpose' => $purpose,
            'badge_no' => null,
            'expected_out_at' => $expectedOut === null ? null : str_replace('T', ' ', $expectedOut) . ':00',
            'checked_in_at' => date('Y-m-d H:i:s'),
            'notes' => $this->nullable($input['notes'] ?? null, 500),
            'created_by' => $actorId,
        ]);
        $badge = sprintf('V-%s-%04d', date('ymd'), $id);
        $this->repo->setVisitorBadge($id, $badge);
        ActivityLogger::log('front_office.visitor.checked_in', 'front_office_visitor', $id, 'Visitor checked in', [
            'badge' => $badge, 'host_user_id' => $hostId ?: null,
        ]);

        return ['id' => $id, 'badge' => $badge];
    }

    public function checkOutVisitor(int $visitorId, ?int $actorId = null): void
    {
        $visitor = $this->repo->findVisitor($visitorId);
        if ($visitor === null) {
            throw new RuntimeException('visitor_not_found');
        }
        if ($visitor['status'] !== 'on_site') {
            throw new RuntimeException('already_checked_out');
        }
        $this->repo->checkOutVisitor($visitorId, date('Y-m-d H:i:s'));
        ActivityLogger::log('front_office.visitor.checked_out', 'front_office_visitor', $visitorId, 'Visitor checked out');
    }

    /** @return array{new:int,assigned:int,in_progress:int,resolved:int,closed:int,open:int,overdue:int,visitors_on_site:int} */
    public function summary(): array
    {
        return $this->repo->summary();
    }

    private function nullable(mixed $value, int $max): ?string
    {
        $value = $value === null ? null : trim((string) $value);
        if ($value === null || $value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            throw new RuntimeException('field_too_long');
        }

        return $value;
    }
}
