<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\UserRepository;
use RuntimeException;

/**
 * Nizam -- the cloud door a gateway relays its LAN operations through.
 *
 * A gateway forwards operations its local devices queued while the school
 * was offline. Each operation carries the id of the member who actually
 * performed it; the gateway's own token only opens the door. Acceptance is
 * judged per operation against the OWNER's current cloud permissions and
 * the ordinary domain rules (SyncPushService), so a stale local lease or a
 * permission revoked in the cloud can never be laundered into an accepted
 * write. Replays answer from the stored outcome, exactly like direct pushes.
 */
final class SyncRelayService
{
    private const MAX_OPERATIONS = 100;

    public function __construct(
        private readonly UserRepository $users = new UserRepository(),
        private readonly SyncPushService $push = new SyncPushService(),
    ) {
    }

    /**
     * @param array<string,mixed> $gatewayDevice
     * @param array<string,mixed> $gatewayUser
     * @param array<int,array<string,mixed>> $operations
     * @return array<int,array<string,mixed>>
     */
    public function relay(array $gatewayDevice, array $gatewayUser, array $operations): array
    {
        SyncGatewayService::guard($gatewayDevice, $gatewayUser);
        $results = [];

        foreach (array_slice($operations, 0, self::MAX_OPERATIONS) as $op) {
            $opId = strtolower(trim((string) ($op['operation_id'] ?? '')));
            $ownerId = (int) ($op['user_id'] ?? 0);
            $owner = $ownerId > 0 ? $this->users->findForAuth($ownerId) : null;

            if ($owner === null
                || (int) $owner['is_active'] !== 1
                || (int) ($owner['school_id'] ?? 0) !== (int) $gatewayUser['school_id']
            ) {
                $results[] = ['operation_id' => $opId, 'status' => 'rejected',
                    'result' => ['error' => 'unknown_owner'], 'conflict' => null];
                continue;
            }

            try {
                $pushed = $this->push->push($gatewayDevice, $owner, [$op]);
                $results[] = $pushed[0];
            } catch (RuntimeException $e) {
                $results[] = ['operation_id' => $opId, 'status' => 'rejected',
                    'result' => ['error' => $e->getMessage()], 'conflict' => null];
            }
        }

        return $results;
    }
}