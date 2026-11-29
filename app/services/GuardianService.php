<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\GuardianRepository;
use RuntimeException;

/**
 * The guardian relationship lifecycle (REQ-P.11 / REQ-C.2).
 *
 * A `student_guardians` row is a claim. It only becomes access when an
 * authorised officer verifies it against evidence, and it stops being access
 * the moment it is revoked. The rules are deliberately narrow:
 *
 *  - verification needs a written reference to what was checked and cannot be
 *    repeated on an already-verified link;
 *  - revocation needs a reason and only applies to a verified link;
 *  - re-verifying a revoked link clears the revocation but the append-only
 *    `guardian_link_events` history keeps both steps;
 *  - an unverified link is a data-entry draft and may be removed, but a
 *    verified one must be revoked first so the record is not destroyed.
 *
 * Nothing here invents a documentary standard; the school decides what its
 * officers accept as evidence and writes that into the reference field.
 */
final class GuardianService
{
    private const MIN_REFERENCE = 2;
    private const MAX_REFERENCE = 150;
    private const MIN_REASON = 3;
    private const MAX_REASON = 255;

    public function __construct(private readonly GuardianRepository $repo = new GuardianRepository())
    {
    }

    /** @param array<string,mixed> $link */
    public function verify(array $link, ?int $actorId, string $reference): void
    {
        $studentId = (int) $link['student_id'];
        $guardianId = (int) $link['guardian_id'];
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
        $reference = trim($reference);
        $length = mb_strlen($reference);
        if ($length < self::MIN_REFERENCE || $length > self::MAX_REFERENCE) {
            throw new RuntimeException('reference_invalid');
        }
        if ($link['verified_at'] !== null && $link['revoked_at'] === null) {
            throw new RuntimeException('already_verified');
        }

        $now = date('Y-m-d H:i:s');
        DbTransaction::run(function () use ($studentId, $guardianId, $actorId, $reference, $now): void {
            $this->repo->verifyLink($studentId, $guardianId, $actorId, $reference, $now);
            $this->repo->recordEvent($studentId, $guardianId, 'verified', $actorId, $reference, $now);
        });

        ActivityLogger::log(
            'guardian_link.verified',
            'guardian_link',
            $studentId,
            'Guardian relationship verified',
            ['student_id' => $studentId, 'guardian_id' => $guardianId, 'reference' => $reference, 'actor_id' => $actorId]
        );
    }

    /** @param array<string,mixed> $link */
    public function revoke(array $link, ?int $actorId, string $reason): void
    {
        $studentId = (int) $link['student_id'];
        $guardianId = (int) $link['guardian_id'];
        if ($actorId === null || $actorId <= 0) {
            throw new RuntimeException('actor_required');
        }
        $reason = trim($reason);
        $length = mb_strlen($reason);
        if ($length < self::MIN_REASON || $length > self::MAX_REASON) {
            throw new RuntimeException('reason_invalid');
        }
        if ($link['verified_at'] === null) {
            throw new RuntimeException('link_not_verified');
        }
        if ($link['revoked_at'] !== null) {
            throw new RuntimeException('already_revoked');
        }

        $now = date('Y-m-d H:i:s');
        DbTransaction::run(function () use ($studentId, $guardianId, $actorId, $reason, $now): void {
            $this->repo->revokeLink($studentId, $guardianId, $actorId, $reason, $now);
            $this->repo->recordEvent($studentId, $guardianId, 'revoked', $actorId, $reason, $now);
        });

        ActivityLogger::log(
            'guardian_link.revoked',
            'guardian_link',
            $studentId,
            'Guardian relationship revoked',
            ['student_id' => $studentId, 'guardian_id' => $guardianId, 'reason' => $reason, 'actor_id' => $actorId]
        );
    }

    /**
     * A verified link is part of the record; it is revoked, never deleted.
     *
     * @param array<string,mixed> $link
     */
    public function assertRemovable(array $link): void
    {
        if ($link['verified_at'] !== null && $link['revoked_at'] === null) {
            throw new RuntimeException('revoke_before_removal');
        }
    }
}
