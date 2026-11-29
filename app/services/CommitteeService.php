<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CommitteeRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * The committee layer's rules.
 *
 *  - A committee has a short unique code and both names, and is deactivated
 *    rather than deleted so its minutes stay readable.
 *  - It cannot be deactivated while an action is still open.
 *  - Exactly one active chair; a chair is replaced explicitly, and the current
 *    chair's membership cannot simply be ended.
 *  - A meeting needs an active chair before it is scheduled, cannot be marked
 *    held before its scheduled time, and needs written minutes to be held.
 *  - An action belongs to the committee (and, when linked, to one of its held
 *    meetings), has a real owner and a due date that is not already past.
 *  - Completing an action requires a written outcome; a closed action accepts
 *    nothing more.
 *
 * No quorum, notice period or statutory composition is invented: those belong
 * to the school's own by-laws, so only the structural invariants live here.
 */
final class CommitteeService
{
    private const CODE_PATTERN = '/^[a-z0-9][a-z0-9._-]{1,29}$/';
    private const KINDS = ['standing', 'ad_hoc'];
    private const SEATS = ['chair', 'secretary', 'member'];

    public function __construct(private readonly CommitteeRepository $repo = new CommitteeRepository())
    {
    }

    /** @param array<string,mixed> $committee */
    private function assertActive(array $committee): void
    {
        if ((int) $committee['is_active'] !== 1) {
            throw new RuntimeException('committee_inactive');
        }
    }

    private function cleanCode(string $code): string
    {
        $code = strtolower(trim($code));
        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw new RuntimeException('code_invalid');
        }

        return $code;
    }

    private function cleanNames(string $nameEn, string $nameAr): array
    {
        $nameEn = trim($nameEn);
        $nameAr = trim($nameAr);
        if (mb_strlen($nameEn) < 2 || mb_strlen($nameEn) > 150 || mb_strlen($nameAr) < 2 || mb_strlen($nameAr) > 150) {
            throw new RuntimeException('name_invalid');
        }

        return [$nameEn, $nameAr];
    }

    public function createCommittee(string $code, string $nameEn, string $nameAr, string $purpose, string $kind, ?int $actorId): int
    {
        $code = $this->cleanCode($code);
        [$nameEn, $nameAr] = $this->cleanNames($nameEn, $nameAr);
        $purpose = trim($purpose);
        if (mb_strlen($purpose) > 1000) {
            throw new RuntimeException('purpose_too_long');
        }
        if (!in_array($kind, self::KINDS, true)) {
            throw new RuntimeException('kind_invalid');
        }
        if ($this->repo->findCommitteeByCode($code) !== null) {
            throw new RuntimeException('code_taken');
        }

        $now = date('Y-m-d H:i:s');
        $id = $this->repo->guardUnique(fn (): int => $this->repo->createCommittee([
            'code' => $code,
            'name_en' => $nameEn,
            'name_ar' => $nameAr,
            'purpose' => $purpose === '' ? null : $purpose,
            'kind' => $kind,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

        ActivityLogger::log('committee.created', 'committee', $id, "Committee {$code} created", ['actor_id' => $actorId]);

        return $id;
    }

    /** @param array<string,mixed> $committee */
    public function updateCommittee(array $committee, string $code, string $nameEn, string $nameAr, string $purpose, string $kind, ?int $actorId): void
    {
        $id = (int) $committee['id'];
        $code = $this->cleanCode($code);
        [$nameEn, $nameAr] = $this->cleanNames($nameEn, $nameAr);
        $purpose = trim($purpose);
        if (mb_strlen($purpose) > 1000) {
            throw new RuntimeException('purpose_too_long');
        }
        if (!in_array($kind, self::KINDS, true)) {
            throw new RuntimeException('kind_invalid');
        }
        $existing = $this->repo->findCommitteeByCode($code);
        if ($existing !== null && (int) $existing['id'] !== $id) {
            throw new RuntimeException('code_taken');
        }

        $this->repo->guardUnique(fn () => $this->repo->updateCommittee($id, [
            'code' => $code,
            'name_en' => $nameEn,
            'name_ar' => $nameAr,
            'purpose' => $purpose === '' ? null : $purpose,
            'kind' => $kind,
            'updated_at' => date('Y-m-d H:i:s'),
        ]));

        ActivityLogger::log('committee.updated', 'committee', $id, "Committee {$code} updated", ['actor_id' => $actorId]);
    }

    /** @param array<string,mixed> $committee */
    public function setCommitteeActive(array $committee, bool $active, ?int $actorId): void
    {
        $id = (int) $committee['id'];
        if (!$active && $this->repo->openActionCount($id) > 0) {
            throw new RuntimeException('committee_has_open_actions');
        }

        $this->repo->setCommitteeActive($id, $active, date('Y-m-d H:i:s'));
        ActivityLogger::log(
            $active ? 'committee.activated' : 'committee.deactivated',
            'committee',
            $id,
            'Committee ' . (string) $committee['code'] . ($active ? ' activated' : ' deactivated'),
            ['actor_id' => $actorId]
        );
    }

    /** @param array<string,mixed> $committee */
    public function addMember(array $committee, int $userId, string $seat, ?int $actorId): int
    {
        $this->assertActive($committee);
        if (!in_array($seat, self::SEATS, true)) {
            throw new RuntimeException('seat_invalid');
        }
        if (!$this->repo->userExists($userId)) {
            throw new RuntimeException('user_not_found');
        }
        if ($this->repo->activeMembership((int) $committee['id'], $userId) !== null) {
            throw new RuntimeException('already_member');
        }
        if ($seat === 'chair' && $this->repo->activeChair((int) $committee['id']) !== null) {
            throw new RuntimeException('chair_taken');
        }

        $id = $this->repo->createMembership([
            'committee_id' => (int) $committee['id'],
            'user_id' => $userId,
            'seat' => $seat,
            'appointed_at' => date('Y-m-d'),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log(
            'committee.member_added',
            'committee_member',
            $id,
            'Member added to committee ' . (string) $committee['code'] . ' as ' . $seat,
            ['committee_id' => (int) $committee['id'], 'user_id' => $userId, 'seat' => $seat, 'actor_id' => $actorId]
        );

        return $id;
    }

    /** @param array<string,mixed> $committee @param array<string,mixed> $member */
    public function endMember(array $committee, array $member, ?int $actorId): void
    {
        if ((int) $committee['id'] !== (int) $member['committee_id']) {
            throw new RuntimeException('member_not_in_committee');
        }
        if ($member['ended_at'] !== null) {
            throw new RuntimeException('membership_already_ended');
        }
        if ((string) $member['seat'] === 'chair') {
            throw new RuntimeException('chair_must_be_replaced');
        }

        $this->repo->endMembership((int) $member['id'], date('Y-m-d'));
        ActivityLogger::log(
            'committee.member_ended',
            'committee_member',
            (int) $member['id'],
            'Membership ended on committee ' . (string) $committee['code'],
            ['committee_id' => (int) $committee['id'], 'actor_id' => $actorId]
        );
    }

    /**
     * Replaces the chair in one step: the old chair's seat ends today and the
     * new person becomes the single active chair. An existing member is
     * promoted rather than duplicated.
     *
     * @param array<string,mixed> $committee
     */
    public function setChair(array $committee, int $userId, ?int $actorId): void
    {
        $this->assertActive($committee);
        if (!$this->repo->userExists($userId)) {
            throw new RuntimeException('user_not_found');
        }

        $current = $this->repo->activeChair((int) $committee['id']);
        if ($current !== null && (int) $current['user_id'] === $userId) {
            return;
        }

        if ($current !== null) {
            $this->repo->endMembership((int) $current['id'], date('Y-m-d'));
        }

        $membership = $this->repo->activeMembership((int) $committee['id'], $userId);
        if ($membership !== null) {
            $this->repo->changeSeat((int) $membership['id'], 'chair');
            $membershipId = (int) $membership['id'];
        } else {
            $membershipId = $this->repo->createMembership([
                'committee_id' => (int) $committee['id'],
                'user_id' => $userId,
                'seat' => 'chair',
                'appointed_at' => date('Y-m-d'),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        ActivityLogger::log(
            'committee.chair_set',
            'committee_member',
            $membershipId,
            'Chair set on committee ' . (string) $committee['code'],
            ['committee_id' => (int) $committee['id'], 'user_id' => $userId, 'actor_id' => $actorId]
        );
    }

    /** @param array<string,mixed> $committee */
    public function addMeeting(array $committee, string $scheduledAt, string $location, string $agenda, ?int $actorId): int
    {
        $this->assertActive($committee);
        if ($this->repo->activeChair((int) $committee['id']) === null) {
            throw new RuntimeException('chair_required');
        }

        $scheduled = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $scheduledAt)
            ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $scheduledAt)
            ?: DateTimeImmutable::createFromFormat('Y-m-d H:i', $scheduledAt);
        if ($scheduled === false) {
            throw new RuntimeException('scheduled_at_invalid');
        }

        $location = trim($location);
        if (mb_strlen($location) > 150) {
            throw new RuntimeException('location_too_long');
        }
        $agenda = trim($agenda);
        if (mb_strlen($agenda) > 2000) {
            throw new RuntimeException('agenda_too_long');
        }

        $id = $this->repo->createMeeting([
            'committee_id' => (int) $committee['id'],
            'scheduled_at' => $scheduled->format('Y-m-d H:i:s'),
            'location' => $location === '' ? null : $location,
            'agenda' => $agenda === '' ? null : $agenda,
            'status' => 'planned',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log(
            'committee.meeting_scheduled',
            'committee_meeting',
            $id,
            'Meeting scheduled for committee ' . (string) $committee['code'],
            ['committee_id' => (int) $committee['id'], 'actor_id' => $actorId]
        );

        return $id;
    }

    /** @param array<string,mixed> $committee @param array<string,mixed> $meeting */
    public function holdMeeting(array $committee, array $meeting, string $minutes, ?int $actorId): void
    {
        if ((int) $meeting['committee_id'] !== (int) $committee['id']) {
            throw new RuntimeException('meeting_not_in_committee');
        }
        if ((string) $meeting['status'] !== 'planned') {
            throw new RuntimeException('meeting_not_planned');
        }
        if (strtotime((string) $meeting['scheduled_at']) > time()) {
            throw new RuntimeException('meeting_in_future');
        }
        $minutes = trim($minutes);
        if ($minutes === '') {
            throw new RuntimeException('minutes_required');
        }

        $this->repo->holdMeeting((int) $meeting['id'], $minutes, date('Y-m-d H:i:s'));
        ActivityLogger::log(
            'committee.meeting_held',
            'committee_meeting',
            (int) $meeting['id'],
            'Meeting held for committee ' . (string) $committee['code'],
            ['committee_id' => (int) $committee['id'], 'actor_id' => $actorId]
        );
    }

    /** @param array<string,mixed> $committee @param array<string,mixed> $meeting */
    public function cancelMeeting(array $committee, array $meeting, ?int $actorId): void
    {
        if ((int) $meeting['committee_id'] !== (int) $committee['id']) {
            throw new RuntimeException('meeting_not_in_committee');
        }
        if ((string) $meeting['status'] !== 'planned') {
            throw new RuntimeException('meeting_not_planned');
        }

        $this->repo->cancelMeeting((int) $meeting['id']);
        ActivityLogger::log(
            'committee.meeting_cancelled',
            'committee_meeting',
            (int) $meeting['id'],
            'Meeting cancelled for committee ' . (string) $committee['code'],
            ['committee_id' => (int) $committee['id'], 'actor_id' => $actorId]
        );
    }

    /** @param array<string,mixed> $committee */
    public function addAction(array $committee, ?int $meetingId, string $title, int $ownerId, string $dueDate, ?int $actorId): int
    {
        $this->assertActive($committee);
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 200) {
            throw new RuntimeException('title_invalid');
        }
        if (!$this->repo->userExists($ownerId)) {
            throw new RuntimeException('owner_not_found');
        }

        $due = DateTimeImmutable::createFromFormat('!Y-m-d', trim($dueDate));
        if ($due === false || $due->format('Y-m-d') !== trim($dueDate)) {
            throw new RuntimeException('due_date_invalid');
        }
        if ($due->format('Y-m-d') < date('Y-m-d')) {
            throw new RuntimeException('due_date_past');
        }

        if ($meetingId !== null && $meetingId > 0) {
            $meeting = $this->repo->findMeeting($meetingId);
            if ($meeting === null || (int) $meeting['committee_id'] !== (int) $committee['id']) {
                throw new RuntimeException('meeting_not_in_committee');
            }
            if ((string) $meeting['status'] !== 'held') {
                throw new RuntimeException('meeting_not_held');
            }
        } else {
            $meetingId = null;
        }

        $id = $this->repo->createAction([
            'committee_id' => (int) $committee['id'],
            'meeting_id' => $meetingId,
            'title' => $title,
            'owner_user_id' => $ownerId,
            'due_date' => $due->format('Y-m-d'),
            'status' => 'open',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log(
            'committee.action_opened',
            'committee_action',
            $id,
            'Action opened by committee ' . (string) $committee['code'],
            ['committee_id' => (int) $committee['id'], 'owner_user_id' => $ownerId, 'actor_id' => $actorId]
        );

        return $id;
    }

    /** @param array<string,mixed> $committee @param array<string,mixed> $action */
    public function completeAction(array $committee, array $action, string $outcome, ?int $actorId): void
    {
        if ((int) $action['committee_id'] !== (int) $committee['id']) {
            throw new RuntimeException('action_not_in_committee');
        }
        if ((string) $action['status'] !== 'open') {
            throw new RuntimeException('action_already_closed');
        }
        $outcome = trim($outcome);
        if ($outcome === '') {
            throw new RuntimeException('outcome_required');
        }
        if (mb_strlen($outcome) > 1000) {
            throw new RuntimeException('outcome_too_long');
        }

        $this->repo->completeAction((int) $action['id'], $outcome, date('Y-m-d H:i:s'));
        ActivityLogger::log(
            'committee.action_completed',
            'committee_action',
            (int) $action['id'],
            'Action completed by committee ' . (string) $committee['code'],
            ['committee_id' => (int) $committee['id'], 'actor_id' => $actorId]
        );
    }

    /** @param array<string,mixed> $committee @param array<string,mixed> $action */
    public function cancelAction(array $committee, array $action, ?int $actorId): void
    {
        if ((int) $action['committee_id'] !== (int) $committee['id']) {
            throw new RuntimeException('action_not_in_committee');
        }
        if ((string) $action['status'] !== 'open') {
            throw new RuntimeException('action_already_closed');
        }

        $this->repo->cancelAction((int) $action['id']);
        ActivityLogger::log(
            'committee.action_cancelled',
            'committee_action',
            (int) $action['id'],
            'Action cancelled by committee ' . (string) $committee['code'],
            ['committee_id' => (int) $committee['id'], 'actor_id' => $actorId]
        );
    }
}
