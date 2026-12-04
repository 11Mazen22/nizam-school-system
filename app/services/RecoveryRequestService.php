<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ActivityLogRepository;
use App\Repositories\RecoveryRequestRepository;
use App\Repositories\UserRepository;
use Throwable;

/**
 * The school-assisted recovery path (Route C).
 *
 * A member who has lost the password and every recovery factor files a
 * request from the public recovery page. A recovery officer verifies their
 * identity against the school's own procedure and records that verification;
 * a second, different officer approves it. Only then is a single-use recovery
 * code minted, shown once, and handed over offline. The holder redeems it at
 * /activate and chooses their own password -- the school never sees one.
 *
 * What the software deliberately does not decide:
 *   - how identity is proven (the policy belongs to the school);
 *   - who may act as officer (that is `users.manage` in this build);
 *   - how long a code may live beyond the existing recovery TTL.
 *
 * What it does enforce:
 *   - no approval without a recorded verification;
 *   - no approval by the officer who verified (independence is a data rule);
 *   - one open request per account;
 *   - a rate limit per source address;
 *   - no account-existence disclosure on the public form;
 *   - an audit entry for submission, verification, approval and rejection.
 */
final class RecoveryRequestService
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    /** Crockford-style base32 without I, L, O, U: safe to read over a phone. */
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    private const REFERENCE_PAYLOAD = 6;
    public const REFERENCE_PREFIX = 'RCV';

    /** Public submissions allowed from one address before cooling down. */
    public const MAX_REQUESTS_PER_WINDOW = 6;
    public const WINDOW_MINUTES = 60;

    private static ?bool $available = null;

    public function __construct(
        private readonly RecoveryRequestRepository $requests = new RecoveryRequestRepository(),
        private readonly UserRepository $users = new UserRepository(),
    ) {
    }

    public static function available(): bool
    {
        if (self::$available !== null) {
            return self::$available;
        }
        try {
            \App\Database::connection()->query('SELECT 1 FROM account_recovery_requests LIMIT 1');

            return self::$available = true;
        } catch (Throwable) {
            return self::$available = false;
        }
    }

    /**
     * File a request from the public form.
     *
     * Returns the same shape whether or not the identifier matches an account,
     * so the page cannot be used to enumerate accounts. A resolved account
     * with an open request reuses that request instead of opening a second.
     *
     * @return array{status:'ok', reference:string, existing:bool}
     *     |array{status:'invalid_identifier'|'throttled'|'unavailable'}
     */
    public function submit(
        string $identifier,
        string $name,
        string $contact,
        string $reason,
        string $ip
    ): array {
        if (!self::available()) {
            return ['status' => 'unavailable'];
        }

        $identifier = trim($identifier);
        if ($identifier === '' || mb_strlen($identifier) > 190) {
            return ['status' => 'invalid_identifier'];
        }

        if ($this->requests->recentCountForIp($ip, self::WINDOW_MINUTES) >= self::MAX_REQUESTS_PER_WINDOW) {
            return ['status' => 'throttled'];
        }

        $user = $this->users->findByUsername($identifier);
        $userId = $user === null ? null : (int) $user['id'];

        if ($userId !== null) {
            $open = $this->requests->openForUser($userId);
            if ($open !== null) {
                return ['status' => 'ok', 'reference' => (string) $open['reference'], 'existing' => true];
            }
        }

        $row = [
            'reference' => $this->newReference(),
            'user_id' => $userId,
            'claimed_identifier' => mb_substr($identifier, 0, 190),
            'requester_name' => $this->limit($name, 190),
            'contact_note' => $this->limit($contact, 255),
            'reason' => $this->limit($reason, 500),
            'requested_at' => date('Y-m-d H:i:s'),
            'requested_ip' => $ip,
        ];

        $this->requests->create($row);

        $created = $this->requests->findByReference($row['reference']);
        $this->audit('recovery.request_submitted', $created === null ? null : (int) $created['id'], null, [
            'reference' => $row['reference'],
            'resolved' => $userId !== null,
        ]);

        return ['status' => 'ok', 'reference' => $row['reference'], 'existing' => false];
    }

    /**
     * Record that the officer has verified the requester's identity.
     *
     * When the submitted identifier did not match an account, the officer may
     * name the account from the school record here; the request cannot be
     * approved while no account is attached.
     *
     * @return array{status:'ok', username:string}
     *     |array{status:'not_found'|'not_pending'|'unknown_user'|'unresolved'|'inactive'|'conflict'|'unavailable'}
     */
    public function verify(int $id, ?int $actorId, ?string $username, string $note): array
    {
        if (!self::available()) {
            return ['status' => 'unavailable'];
        }

        $row = $this->requests->find($id);
        if ($row === null) {
            return ['status' => 'not_found'];
        }
        if ((string) $row['status'] !== self::STATUS_PENDING) {
            return ['status' => 'not_pending'];
        }

        $userId = $row['user_id'] === null ? null : (int) $row['user_id'];
        $username = trim((string) $username);
        if ($userId === null && $username !== '') {
            $user = $this->users->findByUsername($username);
            if ($user === null) {
                return ['status' => 'unknown_user'];
            }
            $userId = (int) $user['id'];
        }
        if ($userId === null) {
            return ['status' => 'unresolved'];
        }

        $user = $this->users->find($userId);
        if ($user === null) {
            return ['status' => 'unknown_user'];
        }
        if ((int) $user['is_active'] !== 1) {
            return ['status' => 'inactive'];
        }

        $note = $this->limit($note, 500);
        if (!$this->requests->markVerified($id, $userId, $actorId, $note === '' ? null : $note)) {
            return ['status' => 'conflict'];
        }

        $this->audit('recovery.request_verified', $id, $actorId, [
            'reference' => (string) $row['reference'],
            'username' => (string) $user['username'],
        ]);

        return ['status' => 'ok', 'username' => (string) $user['username']];
    }

    /**
     * Approve a verified request and mint the single-use recovery code.
     *
     * The code is returned once for offline hand-over and is never stored in
     * plaintext (only the token row's digest and password_hash() exist).
     *
     * @return array{status:'ok', code:string, code_prefix:string, expires_at:string,
     *               username:string, full_name:string}
     *     |array{status:'not_found'|'not_verified'|'unresolved'|'inactive'
     *            |'needs_independent_approver'|'conflict'|'unavailable'|'issue_failed'}
     */
    public function approve(int $id, ?int $actorId): array
    {
        if (!self::available()) {
            return ['status' => 'unavailable'];
        }

        $row = $this->requests->find($id);
        if ($row === null) {
            return ['status' => 'not_found'];
        }
        if ((string) $row['status'] !== self::STATUS_VERIFIED) {
            return ['status' => 'not_verified'];
        }
        if ($row['user_id'] === null) {
            return ['status' => 'unresolved'];
        }

        $verifiedBy = $row['verified_by'] === null ? null : (int) $row['verified_by'];
        if ($actorId === null || $verifiedBy === $actorId) {
            return ['status' => 'needs_independent_approver'];
        }

        $userId = (int) $row['user_id'];
        $user = $this->users->find($userId);
        if ($user === null) {
            return ['status' => 'not_found'];
        }
        if ((int) $user['is_active'] !== 1) {
            return ['status' => 'inactive'];
        }

        $issued = (new AccountActivationService())->issue(
            $userId,
            $actorId,
            AccountActivationService::PURPOSE_RECOVERY
        );
        if ($issued['status'] !== 'ok') {
            return ['status' => 'issue_failed'];
        }

        $token = (new AccountActivationService())->activeFor(
            $userId,
            AccountActivationService::PURPOSE_RECOVERY
        );
        if ($token === null) {
            return ['status' => 'issue_failed'];
        }

        if (!$this->requests->markApproved($id, $actorId, (int) $token['id'], (string) $issued['expires_at'])) {
            return ['status' => 'conflict'];
        }

        $this->audit('recovery.request_approved', $id, $actorId, [
            'reference' => (string) $row['reference'],
            'username' => (string) $user['username'],
            'code_prefix' => (string) $issued['code_prefix'],
        ]);

        return [
            'status' => 'ok',
            'code' => (string) $issued['code'],
            'code_prefix' => (string) $issued['code_prefix'],
            'expires_at' => (string) $issued['expires_at'],
            'username' => (string) $user['username'],
            'full_name' => (string) $user['full_name'],
        ];
    }

    /** @return array{status:'ok'}|array{status:'not_found'|'not_pending'|'reason_required'|'unavailable'} */
    public function reject(int $id, ?int $actorId, string $reason): array
    {
        if (!self::available()) {
            return ['status' => 'unavailable'];
        }

        $row = $this->requests->find($id);
        if ($row === null) {
            return ['status' => 'not_found'];
        }
        if (!in_array((string) $row['status'], [self::STATUS_PENDING, self::STATUS_VERIFIED], true)) {
            return ['status' => 'not_pending'];
        }

        $reason = $this->limit(trim($reason), 500);
        if ($reason === '') {
            return ['status' => 'reason_required'];
        }

        if (!$this->requests->markRejected($id, $actorId, $reason)) {
            return ['status' => 'not_pending'];
        }

        $this->audit('recovery.request_rejected', $id, $actorId, [
            'reference' => (string) $row['reference'],
            'reason' => $reason,
        ]);

        return ['status' => 'ok'];
    }

    /** @return list<array<string,mixed>> */
    public function queue(): array
    {
        $rows = $this->requests->queue();
        foreach ($rows as $index => $row) {
            $rows[$index]['effective_status'] = self::deriveStatus($row);
        }

        return $rows;
    }

    /** @return array{pending:int,verified:int,issued:int,awaiting:int} */
    public function counts(): array
    {
        return $this->requests->counts();
    }

    /**
     * An approved request is really redeemed or expired according to its code,
     * not according to a status written at approval time.
     *
     * @param array<string,mixed> $row
     */
    public static function deriveStatus(array $row): string
    {
        $status = (string) ($row['status'] ?? self::STATUS_PENDING);
        if ($status !== self::STATUS_APPROVED) {
            return $status;
        }
        if (!empty($row['token_used_at'])) {
            return 'redeemed';
        }
        if (!empty($row['token_revoked_at'])) {
            return 'expired';
        }
        if (!empty($row['token_expires_at']) && strtotime((string) $row['token_expires_at']) <= time()) {
            return 'expired';
        }

        return self::STATUS_APPROVED;
    }

    private function newReference(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $payload = '';
        for ($i = 0; $i < self::REFERENCE_PAYLOAD; $i++) {
            $payload .= self::ALPHABET[random_int(0, $max)];
        }

        return self::REFERENCE_PREFIX . '-' . $payload;
    }

    private function limit(string $value, int $max): string
    {
        $value = trim($value);

        return $value === '' ? '' : mb_substr($value, 0, $max);
    }

    /** @param array<string,mixed> $metadata */
    private function audit(string $action, ?int $requestId, ?int $actorId, array $metadata): void
    {
        try {
            (new ActivityLogRepository())->insert(
                $actorId,
                $action,
                'recovery_requests',
                $requestId,
                null,
                $metadata,
                (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')
            );
        } catch (Throwable) {
            // The state change is already committed; a failed audit row must
            // not turn a successful step into an error page.
        }
    }
}
