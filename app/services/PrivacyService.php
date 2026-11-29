<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PrivacyRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Privacy register: consent, data-subject requests and personal-data breaches
 * (REQ-18.6).
 *
 * The rules here are deliberately narrow. They record what the school was
 * told, by whom, on what form, and what it did about it. They do **not**
 * decide whether a purpose is lawful, how long a record may be kept, or
 * whether a breach must be reported: those are the school's legal decisions.
 * What the code guarantees is that a consent cannot silently cover a second
 * purpose, a withdrawal is dated rather than erased, a request cannot skip
 * identity verification, and an incident keeps the moment it was discovered
 * separate from the moment the regulator and the people were told.
 *
 * Egypt's Personal Data Protection Law 151/2020 and its Executive Regulations
 * (Decree 816/2025) require the controller to keep exactly these facts. The
 * mapping is in docs/privacy-pdpl-mapping.md and is pending the school's
 * legal review; the register does not claim compliance on its own.
 */
final class PrivacyService
{
    public const SUBJECT_TYPES = ['student', 'guardian', 'staff'];
    public const LAWFUL_BASES = [
        'consent',
        'contract',
        'legal_obligation',
        'vital_interest',
        'public_task',
        'legitimate_interest',
    ];
    public const FORMS = ['paper', 'electronic'];
    public const REQUEST_KINDS = ['access', 'correction', 'erasure', 'restrict', 'object', 'withdraw_consent'];
    public const REQUEST_STATUSES = ['received', 'verified', 'fulfilled', 'refused'];
    public const INCIDENT_STATUSES = ['open', 'contained', 'closed'];

    public function __construct(
        private readonly PrivacyRepository $repo = new PrivacyRepository(),
    ) {
    }

    /**
     * Record a consent that already exists on paper or in an electronic form.
     * The row is evidence of the form, not a substitute for it: the reference
     * must name the signed record.
     */
    public function registerConsent(
        string $subjectType,
        int $subjectId,
        string $purpose,
        string $lawfulBasis,
        string $scope,
        string $form,
        string $reference,
        ?string $guardianReference,
        string $grantedOn,
        ?string $expiresOn,
        ?int $actorId
    ): int {
        $this->requireManage();
        if (!in_array($subjectType, self::SUBJECT_TYPES, true)) {
            throw new RuntimeException('invalid_subject_type');
        }
        if ($subjectId <= 0) {
            throw new RuntimeException('subject_required');
        }
        if (!$this->repo->subjectExists($subjectType, $subjectId)) {
            throw new RuntimeException('subject_not_found');
        }
        $purpose = $this->text($purpose, 3, 120, 'purpose_required');
        $scope = $this->text($scope, 10, 500, 'scope_required');
        if (!in_array($lawfulBasis, self::LAWFUL_BASES, true)) {
            throw new RuntimeException('invalid_lawful_basis');
        }
        if (!in_array($form, self::FORMS, true)) {
            throw new RuntimeException('invalid_form');
        }
        $reference = $this->text($reference, 3, 120, 'reference_required');
        $guardianReference = $this->optionalText($guardianReference, 3, 120, 'invalid_guardian_reference');

        // A learner is a child in this register, and the law requires the
        // guardian's explicit consent for a child's data. A consent for a
        // learner without the guardian's signed reference is therefore not a
        // consent the school can rely on.
        if ($subjectType === 'student' && $lawfulBasis === 'consent' && $guardianReference === null) {
            throw new RuntimeException('guardian_reference_required');
        }

        $grantedOn = $this->date($grantedOn, 'invalid_granted_on');
        if ($grantedOn > date('Y-m-d')) {
            throw new RuntimeException('future_date');
        }
        $expiresOn = $expiresOn === null || trim($expiresOn) === '' ? null : $this->date($expiresOn, 'invalid_expires_on');
        if ($expiresOn !== null && $expiresOn <= $grantedOn) {
            throw new RuntimeException('expiry_before_grant');
        }

        // One live consent per subject and purpose. Two overlapping consents
        // cannot say which one a processing activity relied on.
        if ($this->repo->activeConsent($subjectType, $subjectId, $purpose) !== null) {
            throw new RuntimeException('consent_exists');
        }
        $this->requireActor($actorId);

        $id = $this->repo->createConsent([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'purpose' => $purpose,
            'lawful_basis' => $lawfulBasis,
            'scope' => $scope,
            'form' => $form,
            'reference' => $reference,
            'guardian_reference' => $guardianReference,
            'granted_on' => $grantedOn,
            'expires_on' => $expiresOn,
            'recorded_by' => $actorId,
            'created_at' => $this->now(),
        ]);
        ActivityLogger::log('privacy.consent_recorded', 'privacy_consent', $id, 'Consent recorded', [
            'subject_type' => $subjectType,
            'purpose' => $purpose,
            'lawful_basis' => $lawfulBasis,
            'form' => $form,
            'granted_on' => $grantedOn,
            'expires_on' => $expiresOn,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $consent */
    public function withdrawConsent(array $consent, string $date, string $reason, ?int $actorId): void
    {
        $this->requireManage();
        $consent = $this->repo->findConsent((int) ($consent['id'] ?? 0))
            ?? throw new RuntimeException('consent_not_found');
        if ((string) ($consent['withdrawn_on'] ?? '') !== '') {
            throw new RuntimeException('already_withdrawn');
        }
        $date = $this->date($date, 'invalid_withdrawn_on');
        if ($date > date('Y-m-d')) {
            throw new RuntimeException('future_date');
        }
        if ($date < (string) $consent['granted_on']) {
            throw new RuntimeException('withdrawn_before_grant');
        }
        $reason = $this->text($reason, 5, 500, 'reason_required');
        $this->requireActor($actorId);

        $changed = $this->repo->withdrawConsent((int) $consent['id'], $date, $reason);
        if ($changed !== 1) {
            throw new RuntimeException('already_withdrawn');
        }
        ActivityLogger::log('privacy.consent_withdrawn', 'privacy_consent', (int) $consent['id'], 'Consent withdrawn', [
            'purpose' => (string) $consent['purpose'],
            'granted_on' => (string) $consent['granted_on'],
            'withdrawn_on' => $date,
            'reason' => $reason,
        ]);
    }

    public function recordRequest(
        string $subjectType,
        int $subjectId,
        string $kind,
        ?int $consentId,
        string $details,
        string $receivedOn,
        ?int $actorId
    ): int {
        $this->requireManage();
        if (!in_array($subjectType, self::SUBJECT_TYPES, true)) {
            throw new RuntimeException('invalid_subject_type');
        }
        if ($subjectId <= 0) {
            throw new RuntimeException('subject_required');
        }
        if (!$this->repo->subjectExists($subjectType, $subjectId)) {
            throw new RuntimeException('subject_not_found');
        }
        if (!in_array($kind, self::REQUEST_KINDS, true)) {
            throw new RuntimeException('invalid_kind');
        }
        $details = $this->text($details, 10, 1000, 'details_required');
        $receivedOn = $this->date($receivedOn, 'invalid_received_on');
        if ($receivedOn > date('Y-m-d')) {
            throw new RuntimeException('future_date');
        }

        $consentId = $consentId !== null && $consentId > 0 ? $consentId : null;
        if ($kind === 'withdraw_consent') {
            if ($consentId === null) {
                throw new RuntimeException('consent_required');
            }
            $consent = $this->repo->findConsent($consentId) ?? throw new RuntimeException('consent_not_found');
            if ((string) $consent['subject_type'] !== $subjectType
                || (int) $consent['subject_id'] !== $subjectId) {
                throw new RuntimeException('consent_subject_mismatch');
            }
            if ((string) ($consent['withdrawn_on'] ?? '') !== '') {
                throw new RuntimeException('already_withdrawn');
            }
        } elseif ($consentId !== null) {
            // A link that the request does not need is not kept: it would
            // imply a relationship between the request and a consent that no
            // rule supports.
            throw new RuntimeException('unexpected_consent');
        }
        $this->requireActor($actorId);

        $id = $this->repo->createRequest([
            'reference' => $this->reference('DSR'),
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'kind' => $kind,
            'consent_id' => $consentId,
            'details' => $details,
            'received_on' => $receivedOn,
            'created_by' => $actorId,
            'created_at' => $this->now(),
        ]);
        ActivityLogger::log('privacy.request_received', 'privacy_request', $id, 'Data-subject request received', [
            'subject_type' => $subjectType,
            'kind' => $kind,
            'received_on' => $receivedOn,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $request */
    public function verifyRequest(array $request, string $note, ?int $actorId): void
    {
        $this->requireManage();
        $request = $this->repo->findRequest((int) ($request['id'] ?? 0))
            ?? throw new RuntimeException('request_not_found');
        if ((string) $request['status'] !== 'received') {
            throw new RuntimeException('invalid_transition');
        }
        $note = $this->text($note, 5, 500, 'verification_note_required');
        $this->requireActor($actorId);

        if ($this->repo->markVerified((int) $request['id'], date('Y-m-d'), $note) !== 1) {
            throw new RuntimeException('invalid_transition');
        }
        ActivityLogger::log('privacy.request_verified', 'privacy_request', (int) $request['id'], 'Requester identity verified', [
            'kind' => (string) $request['kind'],
            'note' => $note,
        ]);
    }

    /**
     * Fulfil or refuse a verified request. Fulfilling a withdrawal request also
     * withdraws the named consent in the same transaction, so the register can
     * never show "request fulfilled" beside a consent that is still live.
     *
     * @param array<string,mixed> $request
     */
    public function decideRequest(array $request, string $decision, string $note, ?int $actorId): void
    {
        $this->requireManage();
        $request = $this->repo->findRequest((int) ($request['id'] ?? 0))
            ?? throw new RuntimeException('request_not_found');
        if ((string) $request['status'] !== 'verified') {
            throw new RuntimeException('invalid_transition');
        }
        if (!in_array($decision, ['fulfilled', 'refused'], true)) {
            throw new RuntimeException('invalid_decision');
        }
        $note = $this->text($note, 5, 1000, 'decision_note_required');
        $this->requireActor($actorId);

        DbTransaction::run(function () use ($request, $decision, $note, $actorId): void {
            if ($decision === 'fulfilled' && (string) $request['kind'] === 'withdraw_consent') {
                $consentId = (int) ($request['consent_id'] ?? 0);
                $consent = $this->repo->findConsent($consentId) ?? throw new RuntimeException('consent_not_found');
                if ((string) ($consent['withdrawn_on'] ?? '') !== '') {
                    throw new RuntimeException('already_withdrawn');
                }
                if ($this->repo->withdrawConsent(
                    $consentId,
                    date('Y-m-d'),
                    'Withdrawn on data-subject request ' . (string) $request['reference']
                ) !== 1) {
                    throw new RuntimeException('already_withdrawn');
                }
                ActivityLogger::log('privacy.consent_withdrawn', 'privacy_consent', $consentId, 'Consent withdrawn', [
                    'purpose' => (string) $consent['purpose'],
                    'granted_on' => (string) $consent['granted_on'],
                    'withdrawn_on' => date('Y-m-d'),
                    'reason' => 'Data-subject request ' . (string) $request['reference'],
                ]);
            }
            if ($this->repo->decideRequest((int) $request['id'], $decision, $actorId, date('Y-m-d'), $note) !== 1) {
                throw new RuntimeException('invalid_transition');
            }
        });

        ActivityLogger::log(
            'privacy.request_' . $decision,
            'privacy_request',
            (int) $request['id'],
            'Data-subject request ' . $decision,
            ['kind' => (string) $request['kind'], 'note' => $note]
        );
    }

    public function recordIncident(
        string $discoveredAt,
        string $description,
        string $categoriesAffected,
        ?int $estimatedRecords,
        ?int $actorId
    ): int {
        $this->requireManage();
        $discoveredAt = $this->moment($discoveredAt);
        if ($discoveredAt > $this->now()) {
            throw new RuntimeException('future_date');
        }
        $description = $this->text($description, 10, 1000, 'description_required');
        $categoriesAffected = $this->text($categoriesAffected, 3, 300, 'categories_required');
        if ($estimatedRecords !== null && $estimatedRecords < 1) {
            // Zero records is not a personal-data breach; unknown is null.
            throw new RuntimeException('invalid_record_count');
        }
        $this->requireActor($actorId);

        $id = $this->repo->createIncident([
            'reference' => $this->reference('INC'),
            'discovered_at' => $discoveredAt,
            'description' => $description,
            'categories_affected' => $categoriesAffected,
            'estimated_records' => $estimatedRecords,
            'created_by' => $actorId,
            'created_at' => $this->now(),
        ]);
        ActivityLogger::log('privacy.incident_recorded', 'privacy_incident', $id, 'Personal-data incident recorded', [
            'discovered_at' => $discoveredAt,
            'estimated_records' => $estimatedRecords,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $incident */
    public function containIncident(array $incident, string $containment, ?int $actorId): void
    {
        $this->requireManage();
        $incident = $this->repo->findIncident((int) ($incident['id'] ?? 0))
            ?? throw new RuntimeException('incident_not_found');
        if ((string) $incident['status'] !== 'open') {
            throw new RuntimeException('invalid_transition');
        }
        $containment = $this->text($containment, 10, 1000, 'containment_required');
        $this->requireActor($actorId);

        if ($this->repo->moveIncident((int) $incident['id'], 'open', 'contained', $this->now(), $containment, $this->now(), null) !== 1) {
            throw new RuntimeException('invalid_transition');
        }
        ActivityLogger::log('privacy.incident_contained', 'privacy_incident', (int) $incident['id'], 'Incident contained', [
            'containment' => $containment,
        ]);
    }

    /** @param array<string,mixed> $incident */
    public function closeIncident(array $incident, ?int $actorId): void
    {
        $this->requireManage();
        $incident = $this->repo->findIncident((int) ($incident['id'] ?? 0))
            ?? throw new RuntimeException('incident_not_found');
        if ((string) $incident['status'] !== 'contained') {
            throw new RuntimeException('invalid_transition');
        }
        $this->requireActor($actorId);

        if ($this->repo->moveIncident((int) $incident['id'], 'contained', 'closed', $this->now(), null, null, $this->now()) !== 1) {
            throw new RuntimeException('invalid_transition');
        }
        ActivityLogger::log('privacy.incident_closed', 'privacy_incident', (int) $incident['id'], 'Incident closed', []);
    }

    /** @param array<string,mixed> $incident */
    public function notifyIncident(array $incident, string $side, ?int $actorId): void
    {
        $this->requireManage();
        $incident = $this->repo->findIncident((int) ($incident['id'] ?? 0))
            ?? throw new RuntimeException('incident_not_found');
        if (!in_array($side, ['center', 'subjects'], true)) {
            throw new RuntimeException('invalid_notification_side');
        }
        $this->requireActor($actorId);

        $at = $this->now();
        if ($this->repo->markNotified((int) $incident['id'], $side, $at) !== 1) {
            throw new RuntimeException('already_notified');
        }
        ActivityLogger::log(
            'privacy.incident_notified',
            'privacy_incident',
            (int) $incident['id'],
            $side === 'center' ? 'Regulator notified' : 'Affected people notified',
            ['side' => $side, 'at' => $at]
        );
    }

    private function requireManage(): void
    {
        if (!hasPermission('privacy.manage')) {
            throw new RuntimeException('forbidden');
        }
    }

    private function requireActor(?int $actorId): void
    {
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
    }

    private function text(string $value, int $min, int $max, string $error): string
    {
        $value = trim($value);
        $length = mb_strlen($value);
        if ($length < $min || $length > $max) {
            throw new RuntimeException($error);
        }

        return $value;
    }

    private function optionalText(?string $value, int $min, int $max, string $error): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $this->text($value, $min, $max, $error);
    }

    private function date(string $value, string $error): string
    {
        $value = trim($value);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            throw new RuntimeException($error);
        }

        return $value;
    }

    private function moment(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) === 1) {
            $value .= ':00';
        }
        $value = str_replace('T', ' ', $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value) === 1) {
            $value .= ':00';
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
        if ($parsed === false || $parsed->format('Y-m-d H:i:s') !== $value) {
            throw new RuntimeException('invalid_moment');
        }

        return $value;
    }

    private function reference(string $prefix): string
    {
        return $prefix . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
