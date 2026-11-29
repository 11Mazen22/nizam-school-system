<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ExecutiveMeetingRepository;
use RuntimeException;

/** Executive meetings: invitations, attendance, minutes and linked actions. */
final class ExecutiveMeetingService
{
    public function __construct(
        private readonly ExecutiveMeetingRepository $repo = new ExecutiveMeetingRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
        private readonly ExecutiveDecisionService $decisions = new ExecutiveDecisionService(),
        private readonly ExecutiveTaskService $tasks = new ExecutiveTaskService(),
    ) {
    }

    public function create(array $input): int
    {
        if (!$this->executive->isManager()) {
            throw new RuntimeException('forbidden');
        }
        $title = trim((string) ($input['title'] ?? ''));
        $scheduled = trim((string) ($input['scheduled_at'] ?? ''));
        $when = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $scheduled);
        if ($title === '' || mb_strlen($title) > 200 || $when === false) {
            throw new RuntimeException('validation');
        }
        $type = (string) ($input['type'] ?? 'executive');
        if (!in_array($type, ['executive', 'departmental', 'emergency', 'review', 'other'], true)) {
            throw new RuntimeException('validation');
        }
        $attendees = array_values(array_unique(array_filter(array_map('intval', $input['attendees'] ?? []))));
        if ($attendees === []) {
            throw new RuntimeException('attendees_required');
        }

        $id = ExecutiveTransaction::run(function () use ($title, $input, $when, $type, $attendees): int {
            $id = $this->repo->create([
                'title' => $title,
                'purpose' => trim((string) ($input['purpose'] ?? '')) ?: null,
                'scheduled_at' => $when->format('Y-m-d H:i:s'),
                'location' => trim((string) ($input['location'] ?? '')) ?: null,
                'type' => $type,
                'organizer' => $this->executive->userId(),
            ]);
            $this->repo->invite($id, $attendees);
            return $id;
        });

        foreach ($attendees as $membershipId) {
            $this->executive->notifyMembership(
                $membershipId,
                'Executive meeting invitation',
                'دعوة لاجتماع تنفيذي',
                'You are invited to "' . $title . '" on ' . $when->format('Y-m-d H:i') . '.',
                'أنت مدعو لاجتماع "' . $title . '" في ' . $when->format('Y-m-d H:i') . '.',
                '/executive/meetings/' . $id
            );
        }
        ActivityLogger::log('executive.meeting.created', 'executive_meeting', $id, 'Meeting scheduled', ['title' => $title, 'attendees' => count($attendees)]);
        return $id;
    }

    public function setAttendance(array $meeting, int $membershipId, string $status): void
    {
        if (!$this->executive->isManager()) {
            throw new RuntimeException('forbidden');
        }
        if (!in_array($status, ['invited', 'attended', 'absent', 'excused'], true) || !$this->repo->isAttendee((int) $meeting['id'], $membershipId)) {
            throw new RuntimeException('validation');
        }
        $this->repo->setAttendance((int) $meeting['id'], $membershipId, $status);
        ActivityLogger::log('executive.meeting.attendance', 'executive_meeting', (int) $meeting['id'], 'Attendance updated', ['membership' => $membershipId, 'status' => $status]);
    }

    public function markHeld(array $meeting): void
    {
        if (!$this->executive->isManager()) {
            throw new RuntimeException('forbidden');
        }
        $this->repo->update((int) $meeting['id'], ['status' => 'held']);
        ActivityLogger::log('executive.meeting.held', 'executive_meeting', (int) $meeting['id'], 'Meeting marked held');
    }

    public function saveMinutes(array $meeting, string $minutes): void
    {
        if (!$this->executive->isManager()) {
            throw new RuntimeException('forbidden');
        }
        if ($meeting['minutes_status'] === 'approved') {
            throw new RuntimeException('minutes_approved');
        }
        $this->repo->update((int) $meeting['id'], [
            'minutes' => trim($minutes),
            'minutes_status' => trim($minutes) === '' ? 'none' : 'draft',
        ]);
        ActivityLogger::log('executive.meeting.minutes_saved', 'executive_meeting', (int) $meeting['id'], 'Meeting minutes saved');
    }

    public function approveMinutes(array $meeting): void
    {
        if (!$this->executive->isManager()) {
            throw new RuntimeException('forbidden');
        }
        if ($meeting['minutes_status'] !== 'draft' || trim((string) $meeting['minutes']) === '') {
            throw new RuntimeException('invalid_transition');
        }
        $this->repo->update((int) $meeting['id'], [
            'minutes_status' => 'approved',
            'approved_by' => $this->executive->userId(),
            'approved_at' => date('Y-m-d H:i:s'),
        ]);
        ActivityLogger::log('executive.meeting.minutes_approved', 'executive_meeting', (int) $meeting['id'], 'Meeting minutes approved');
    }

    public function createDecision(array $meeting, array $input): int
    {
        if (!$this->executive->isManager()) {
            throw new RuntimeException('forbidden');
        }
        $input['source_meeting_id'] = (int) $meeting['id'];
        return $this->decisions->create($input);
    }

    public function createActionItem(array $meeting, array $input): int
    {
        if (!$this->executive->isManager()) {
            throw new RuntimeException('forbidden');
        }
        $input['source'] = 'meeting';
        $input['source_id'] = (int) $meeting['id'];
        return $this->tasks->create($input);
    }
}
