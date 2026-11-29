<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ExecutiveCorrespondenceRepository;
use RuntimeException;

/** Official correspondence register: incoming, outgoing and internal. */
final class ExecutiveCorrespondenceService
{
    public function __construct(
        private readonly ExecutiveCorrespondenceRepository $repo = new ExecutiveCorrespondenceRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
    ) {
    }

    public function create(array $input): int
    {
        if (!hasPermission('executive.correspondence.manage')) {
            throw new RuntimeException('forbidden');
        }
        $subject = trim((string) ($input['subject'] ?? ''));
        $direction = (string) ($input['direction'] ?? 'incoming');
        $docDate = trim((string) ($input['doc_date'] ?? ''));
        if ($subject === '' || mb_strlen($subject) > 200
            || !in_array($direction, ['incoming', 'outgoing', 'internal'], true)
            || \DateTimeImmutable::createFromFormat('Y-m-d', $docDate) === false) {
            throw new RuntimeException('validation');
        }
        $confidentiality = (string) ($input['confidentiality'] ?? 'normal');
        if (!in_array($confidentiality, ['normal', 'restricted'], true)) {
            throw new RuntimeException('validation');
        }
        [$id, $reference] = ExecutiveTransaction::run(function () use ($input, $direction, $subject, $docDate, $confidentiality): array {
            $id = $this->repo->create([
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'direction' => $direction,
                'subject' => $subject,
                'sender' => trim((string) ($input['sender'] ?? '')) ?: null,
                'recipient' => trim((string) ($input['recipient'] ?? '')) ?: null,
                'doc_date' => $docDate,
                'department_id' => !empty($input['department_id']) ? (int) $input['department_id'] : null,
                'confidentiality' => $confidentiality,
                'status' => 'registered',
                'body' => trim((string) ($input['body'] ?? '')) ?: null,
                'created_by' => $this->executive->userId(),
            ]);
            $reference = $this->executive->recordReference('C', $id);
            $this->repo->setReference($id, $reference);
            return [$id, $reference];
        });
        ActivityLogger::log('executive.correspondence.created', 'executive_correspondence', $id, 'Correspondence registered', [
            'reference' => $reference, 'direction' => $direction, 'confidentiality' => $confidentiality,
        ]);
        return $id;
    }

    public function setStatus(array $record, string $status): void
    {
        if (!hasPermission('executive.correspondence.manage')) {
            throw new RuntimeException('forbidden');
        }
        if (!in_array($status, ['registered', 'in_progress', 'answered', 'archived'], true)) {
            throw new RuntimeException('validation');
        }
        $this->repo->setStatus((int) $record['id'], $status);
        ActivityLogger::log('executive.correspondence.status', 'executive_correspondence', (int) $record['id'], 'Correspondence status changed', ['status' => $status]);
    }

    /**
     * The letter left the office. One dated fact, recorded once, never before
     * the letter's own date and never in the future.
     */
    public function dispatch(array $record, string $date, ?string $note, ?int $actorId): void
    {
        if (!hasPermission('executive.correspondence.manage')) {
            throw new RuntimeException('forbidden');
        }
        if (($record['dispatched_on'] ?? null) !== null) {
            throw new RuntimeException('already_dispatched');
        }
        $date = $this->date($date);
        if ($date > date('Y-m-d')) {
            throw new RuntimeException('future_date');
        }
        if ($date < (string) $record['doc_date']) {
            throw new RuntimeException('date_before_letter');
        }
        $note = $this->note($note);
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }

        $this->repo->recordDispatch((int) $record['id'], $date, $note, $actorId);
        ActivityLogger::log('executive.correspondence.dispatched', 'executive_correspondence', (int) $record['id'], 'Correspondence dispatched', [
            'dispatched_on' => $date,
        ]);
    }

    /**
     * The other side confirmed receipt. Cannot precede dispatch, is recorded
     * once, and keeps the receipt reference when one was given.
     */
    public function acknowledge(array $record, string $date, ?string $reference, ?string $note, ?int $actorId): void
    {
        if (!hasPermission('executive.correspondence.manage')) {
            throw new RuntimeException('forbidden');
        }
        if (($record['acknowledged_on'] ?? null) !== null) {
            throw new RuntimeException('already_acknowledged');
        }
        if (($record['dispatched_on'] ?? null) === null) {
            throw new RuntimeException('dispatch_required');
        }
        $date = $this->date($date);
        if ($date > date('Y-m-d')) {
            throw new RuntimeException('future_date');
        }
        if ($date < (string) $record['dispatched_on']) {
            throw new RuntimeException('date_before_dispatch');
        }
        $reference = trim((string) $reference);
        if (mb_strlen($reference) > 60) {
            throw new RuntimeException('validation');
        }
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }

        $this->repo->recordAcknowledgment(
            (int) $record['id'],
            $date,
            $reference === '' ? null : $reference,
            $this->note($note),
            $actorId
        );
        ActivityLogger::log('executive.correspondence.acknowledged', 'executive_correspondence', (int) $record['id'], 'Correspondence acknowledged', [
            'acknowledged_on' => $date,
        ]);
    }

    private function date(string $value): string
    {
        $value = trim($value);
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new RuntimeException('invalid_date');
        }

        return $value;
    }

    private function note(?string $value): ?string
    {
        $value = trim((string) $value);
        if (mb_strlen($value) > 500) {
            throw new RuntimeException('validation');
        }

        return $value === '' ? null : $value;
    }
}
