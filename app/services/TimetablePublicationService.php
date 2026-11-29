<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TimetablePublicationRepository;
use RuntimeException;

/**
 * REQ-11.3 -- a published timetable is a controlled state.
 *
 * Publishing stamps a version, an actor and a SHA-256 fingerprint of the
 * exact slots that were issued. Any later edit makes the state visibly stale
 * until a new version is published. Withdrawal is recorded with its actor and
 * reason. Neither action is ever erased.
 */
final class TimetablePublicationService
{
    public function __construct(
        private readonly TimetablePublicationRepository $repo = new TimetablePublicationRepository(),
    ) {
    }

    /** @return array{slots:int,hash:string} */
    public function fingerprint(int $yearId): array
    {
        $rows = $this->repo->snapshotRows($yearId);
        $parts = [];
        foreach ($rows as $row) {
            $parts[] = implode(':', [
                (int) $row['class_id'],
                (int) $row['day_of_week'],
                (int) $row['period_number'],
                (int) $row['subject_id'],
                (int) $row['teacher_id'],
                (int) $row['room_id'],
            ]);
        }

        return ['slots' => count($rows), 'hash' => hash('sha256', implode('|', $parts))];
    }

    /**
     * @return array{state:string,version:int,slots:int,hash:string,stale:bool,published_at:?string,publisher:?string,withdrawn_at:?string,withdrawer:?string,note:?string,current_slots:int}
     */
    public function state(int $yearId): array
    {
        $current = $this->fingerprint($yearId);
        $row = $this->repo->current($yearId);
        if ($row === null) {
            return [
                'state' => 'never_published', 'version' => 0, 'slots' => 0,
                'hash' => $current['hash'], 'stale' => false,
                'published_at' => null, 'publisher' => null,
                'withdrawn_at' => null, 'withdrawer' => null, 'note' => null,
                'current_slots' => $current['slots'],
            ];
        }

        $withdrawn = $row['withdrawn_at'] !== null;
        $stale = !$withdrawn && ($row['snapshot_hash'] !== $current['hash'] || (int) $row['slot_count'] !== $current['slots']);

        return [
            'state' => $withdrawn ? 'withdrawn' : 'published',
            'version' => (int) $row['version'],
            'slots' => (int) $row['slot_count'],
            'hash' => (string) $row['snapshot_hash'],
            'stale' => $stale,
            'published_at' => $row['published_at'],
            'publisher' => $row['publisher_name'] ?? null,
            'withdrawn_at' => $row['withdrawn_at'],
            'withdrawer' => $row['withdrawer_name'] ?? null,
            'note' => $row['note'],
            'current_slots' => $current['slots'],
        ];
    }

    /**
     * @throws RuntimeException 'no_slots'|'actor_required'
     */
    public function publish(int $yearId, ?int $actorId, ?string $note = null): int
    {
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
        $current = $this->fingerprint($yearId);
        if ($current['slots'] === 0) {
            throw new RuntimeException('no_slots');
        }
        $row = $this->repo->current($yearId);
        $version = ($row === null ? 0 : (int) $row['version']) + 1;

        $this->repo->store($yearId, $version, $current['slots'], $current['hash'], $actorId, $note, false);
        $this->repo->appendEvent($yearId, 'published', $version, $current['slots'], $current['hash'], $actorId, $note);
        ActivityLogger::log('timetable.published', 'timetables', $yearId,
            "Timetable version {$version} published ({$current['slots']} slots)");

        return $version;
    }

    /**
     * @throws RuntimeException 'not_published'|'already_withdrawn'|'note_required'|'actor_required'
     */
    public function withdraw(int $yearId, ?int $actorId, ?string $note = null): void
    {
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
        $note = trim((string) $note);
        if ($note === '') {
            throw new RuntimeException('note_required');
        }
        $row = $this->repo->current($yearId);
        if ($row === null) {
            throw new RuntimeException('not_published');
        }
        if ($row['withdrawn_at'] !== null) {
            throw new RuntimeException('already_withdrawn');
        }

        $this->repo->store($yearId, (int) $row['version'], (int) $row['slot_count'], (string) $row['snapshot_hash'], $actorId, $note, true);
        $this->repo->appendEvent($yearId, 'withdrawn', (int) $row['version'], (int) $row['slot_count'], (string) $row['snapshot_hash'], $actorId, $note);
        ActivityLogger::log('timetable.withdrawn', 'timetables', $yearId,
            "Timetable version {$row['version']} withdrawn: {$note}");
    }

    /** @return list<array<string,mixed>> */
    public function history(int $yearId): array
    {
        return $this->repo->events($yearId);
    }
}
