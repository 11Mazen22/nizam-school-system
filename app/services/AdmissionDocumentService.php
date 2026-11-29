<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AdmissionDocumentRepository;
use App\Repositories\AdmissionsRepository;
use RuntimeException;

/**
 * Nizam -- the working life of an admission, past the first form.
 *
 * The application row holds the current stage. This service owns the two things
 * that make that stage trustworthy: the document checklist behind it and the
 * trail that shows how it got there. A stage is never changed without writing
 * both, because a status with no trail cannot be defended later.
 */
final class AdmissionDocumentService
{
    public const ERR_NOT_FOUND   = 'not_found';
    public const ERR_KIND        = 'kind';
    public const ERR_STATUS      = 'status';
    public const ERR_DECISION    = 'decision';
    public const ERR_ATTACHMENT  = 'attachment';
    public const ERR_RECEIVED    = 'received';

    public const KINDS = AdmissionDocumentRepository::KINDS;

    /** The stages a decision may be recorded from. */
    public const DECIDABLE = ['review', 'assessment', 'decision'];
    private AdmissionDocumentRepository $docs;
    private AdmissionsRepository $applications;

    public function __construct(
        ?AdmissionDocumentRepository $docs = null,
        ?AdmissionsRepository $applications = null,
    ) {
        $this->docs = $docs ?? new AdmissionDocumentRepository();
        $this->applications = $applications ?? new AdmissionsRepository();
    }

    /**
     * Everything the detail screen needs: the application, its checklist, its
     * trail and whether the office may act on it at all.
     *
     * @return array<string,mixed>
     */
    public function sheet(int $applicationId): array
    {
        $application = $this->applications->find($applicationId);
        if ($application === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }

        $checklist = $this->docs->checklist($applicationId);
        $complete = $this->docs->completeness($applicationId);

        return [
            'application' => $application,
            'documents' => $checklist,
            'completeness' => $complete,
            'history' => $this->docs->history($applicationId),
            'decidable' => in_array((string) $application['status'], self::DECIDABLE, true),
        ];
    }

    /**
     * Mark a checklist line received, with a stored file or on paper alone.
     * A file's metadata comes from UploadService, so the caller never has to
     * trust a file name or a guessed MIME type from the request.
     *
     * @param array{original_name?:string,stored_name?:string,mime_type?:string,size_bytes?:int,checksum_sha256?:string}|null $stored
     * @throws RuntimeException 'not_found'|'kind'|'attachment'
     */
    public function receiveDocument(int $applicationId, string $kind, ?array $stored, ?int $actorId, ?string $notes = null): void
    {
        if ($this->applications->find($applicationId) === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (!in_array($kind, self::KINDS, true)) {
            throw new RuntimeException(self::ERR_KIND);
        }

        $this->docs->upsert($applicationId, $kind, [
            'original_name' => $stored['original_name'] ?? null,
            'stored_name' => $stored['stored_name'] ?? null,
            'mime_type' => $stored['mime_type'] ?? null,
            'size_bytes' => $stored['size_bytes'] ?? null,
            'checksum_sha256' => $stored['checksum_sha256'] ?? null,
            'is_received' => 1,
            'received_on' => date('Y-m-d'),
            'verified_by' => $actorId,
            'notes' => $notes === null ? null : mb_substr($notes, 0, 255),
        ]);

        ActivityLogger::log('admissions.document', 'admissions_applications', $applicationId, 'Document received: ' . $kind, [
            'kind' => $kind,
            'file' => $stored['original_name'] ?? null,
        ]);
    }

    /** Record that a checklist line is not in yet. The row stays, so the checklist keeps its shape. */
    public function unpreceiveDocument(int $applicationId, string $kind): void
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new RuntimeException(self::ERR_KIND);
        }
        $this->docs->markNotReceived($applicationId, $kind);
        ActivityLogger::log('admissions.document_cleared', 'admissions_applications', $applicationId, 'Document marked outstanding: ' . $kind, [
            'kind' => $kind,
        ]);
    }

    /** @return array<string,mixed>|null */
    public function findDocument(int $documentId): ?array
    {
        return $this->docs->find($documentId);
    }

    /**
     * Move an application to a new stage, writing the trail entry in the same
     * breath. Moving to the stage it is already in is not an error, but it is
     * not a step either, so no trail row is invented for it.
     *
     * @throws RuntimeException 'not_found'|'status'|'received'
     */
    public function moveStage(int $applicationId, string $status, ?string $note, ?int $actorId): void
    {
        $application = $this->applications->find($applicationId);
        if ($application === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (!in_array($status, AdmissionsRepository::STATUSES, true)) {
            throw new RuntimeException(self::ERR_STATUS);
        }
        if ((string) $application['status'] === $status) {
            return;
        }

        // An offer can only be made on an application whose papers are in.
        // Otherwise the school offers a place it cannot enrol.
        if ($status === 'offer') {
            $complete = $this->docs->completeness($applicationId);
            if ($complete['received'] < $complete['total']) {
                throw new RuntimeException(self::ERR_RECEIVED);
            }
        }

        $this->applications->updateStatus($applicationId, $status, $note);
        $this->docs->recordHistory($applicationId, (string) $application['status'], $status, $note, $actorId);

        ActivityLogger::log('admissions.stage', 'admissions_applications', $applicationId, 'Stage ' . $application['status'] . ' -> ' . $status, [
            'from' => $application['status'],
            'to' => $status,
        ]);
    }

    /**
     * Record the admission decision. Stored as the stage the pipeline actually
     * resumes at (offer / waitlisted / rejected) rather than a free-text word,
     * so the rest of the pipeline can act on it.
     *
     * @throws RuntimeException 'not_found'|'decision'|'status'|'received'
     */
    public function decide(int $applicationId, string $decision, ?string $note, ?int $actorId): void
    {
        $application = $this->applications->find($applicationId);
        if ($application === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (!in_array($decision, ['offer', 'waitlist', 'reject'], true)) {
            throw new RuntimeException(self::ERR_DECISION);
        }
        if (!in_array((string) $application['status'], self::DECIDABLE, true)) {
            throw new RuntimeException(self::ERR_STATUS);
        }
        if ($decision === 'offer') {
            $complete = $this->docs->completeness($applicationId);
            if ($complete['received'] < $complete['total']) {
                throw new RuntimeException(self::ERR_RECEIVED);
            }
        }

        $this->applications->recordDecision($applicationId, $decision, $note);
        $to = match ($decision) {
            'offer' => 'offer',
            'waitlist' => 'waitlisted',
            default => 'rejected',
        };
        $this->docs->recordHistory(
            $applicationId,
            (string) $application['status'],
            $to,
            $note === null ? __('admissions.decision_' . $decision) : $note,
            $actorId
        );

        ActivityLogger::log('admissions.decision', 'admissions_applications', $applicationId, 'Decision: ' . $decision, [
            'from' => $application['status'],
            'decision' => $decision,
        ]);
    }

    /**
     * The office's queue: who is waiting, how long, and what is missing.
     *
     * @return array{waiting:list<array<string,mixed>>,missing_documents:int,longest:int}
     */
    public function waitingReport(int $yearId): array
    {
        $waiting = $this->docs->waiting($yearId);
        $longest = 0;
        foreach ($waiting as $row) {
            $longest = max($longest, (int) $row['days_waiting']);
        }

        return [
            'waiting' => $waiting,
            'missing_documents' => $this->docs->documentsMissing($yearId),
            'longest' => $longest,
        ];
    }
}
