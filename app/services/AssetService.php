<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AssetRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Asset register and maintenance workflow.
 *
 * One rule set for the form and for tests:
 *  - an item is registered once and given a stable code;
 *  - its status is never edited directly -- retirement is a separate,
 *    reasoned action, and repair state follows the maintenance request;
 *  - a repair cannot be "verified" before it was resolved, and a resolved
 *    repair still keeps the item out of service until verification;
 *  - an item with an open maintenance request cannot be retired, because that
 *    would strand the repair history;
 *  - every transition reads the request under `FOR UPDATE` inside a
 *    transaction, so concurrent clicks cannot double-apply a transition.
 */
final class AssetService
{
    public const CATEGORIES = ['it', 'furniture', 'laboratory', 'library', 'sports', 'transport', 'building', 'other'];
    public const CONDITIONS = ['new', 'good', 'fair', 'poor', 'unserviceable'];
    public const ASSET_STATUSES = ['in_service', 'in_repair', 'retired', 'disposed'];
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];
    public const REQUEST_STATUSES = ['reported', 'assigned', 'in_progress', 'resolved', 'verified', 'cancelled'];

    /** Hours promised for a first repair, per priority. */
    public const SLA_HOURS = ['urgent' => 8, 'high' => 24, 'normal' => 72, 'low' => 168];

    public function __construct(
        private readonly AssetRepository $repo = new AssetRepository(),
    ) {
    }

    /**
     * @param array<string,mixed> $input
     * @return array{id:int,code:string}
     */
    public function register(array $input, ?int $actorId = null): array
    {
        $fields = $this->assetFields($input);

        $id = DbTransaction::run(function () use ($fields, $actorId): int {
            $id = $this->repo->createAsset([
                'asset_code' => 'TMP-' . bin2hex(random_bytes(8)),
                'name' => $fields['name'],
                'category' => $fields['category'],
                'serial_no' => $fields['serial_no'],
                'room_id' => $fields['room_id'],
                'custodian_user_id' => $fields['custodian_user_id'],
                'purchase_date' => $fields['purchase_date'],
                'purchase_cost' => $fields['purchase_cost'],
                'condition_state' => $fields['condition_state'],
                'notes' => $fields['notes'],
                'created_by' => $actorId,
            ]);
            $this->repo->setAssetCode($id, sprintf('AST-%s-%05d', date('Y'), $id));

            return $id;
        });

        $asset = $this->repo->findAsset($id);
        $code = (string) ($asset['asset_code'] ?? '');

        ActivityLogger::log('assets.asset.created', 'asset', $id, 'Asset registered', [
            'code' => $code,
            'category' => $fields['category'],
        ]);

        return ['id' => $id, 'code' => $code];
    }

    /** @param array<string,mixed> $asset @param array<string,mixed> $input */
    public function update(array $asset, array $input, ?int $actorId = null): void
    {
        if (in_array((string) $asset['status'], ['retired', 'disposed'], true)) {
            throw new RuntimeException('asset_not_editable');
        }
        $fields = $this->assetFields(array_merge($asset, $input));

        $this->repo->updateAsset((int) $asset['id'], $fields);

        ActivityLogger::log('assets.asset.updated', 'asset', (int) $asset['id'], 'Asset details updated', [
            'code' => (string) $asset['asset_code'],
            'condition' => $fields['condition_state'],
        ]);
    }

    /** @param array<string,mixed> $asset */
    public function retire(array $asset, string $reason, ?int $actorId = null): void
    {
        if (in_array((string) $asset['status'], ['retired', 'disposed'], true)) {
            throw new RuntimeException('invalid_transition');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new RuntimeException('retire_reason_required');
        }
        if (mb_strlen($reason) > 500) {
            throw new RuntimeException('field_too_long');
        }

        DbTransaction::run(function () use ($asset, $reason, $actorId): void {
            $fresh = $this->repo->lockAsset((int) $asset['id']);
            if ($fresh === null) {
                throw new RuntimeException('asset_not_found');
            }
            if (in_array((string) $fresh['status'], ['retired', 'disposed'], true)) {
                throw new RuntimeException('invalid_transition');
            }
            if ($this->repo->openRequestCount((int) $asset['id']) > 0) {
                throw new RuntimeException('open_maintenance');
            }
            $this->repo->retireAsset((int) $asset['id'], $reason, $actorId, date('Y-m-d H:i:s'));
        });

        ActivityLogger::log('assets.asset.retired', 'asset', (int) $asset['id'], 'Asset retired', [
            'reason' => $reason,
        ]);
    }

    /**
     * @param array<string,mixed> $input
     * @return array{id:int,reference:string}
     */
    public function report(int $assetId, array $input, ?int $actorId = null): array
    {
        $asset = $this->repo->findAsset($assetId);
        if ($asset === null) {
            throw new RuntimeException('asset_not_found');
        }
        if (in_array((string) $asset['status'], ['retired', 'disposed'], true)) {
            throw new RuntimeException('asset_retired');
        }

        $problem = trim((string) ($input['problem'] ?? ''));
        if (mb_strlen($problem) < 5) {
            throw new RuntimeException('problem_required');
        }
        if (mb_strlen($problem) > 500) {
            throw new RuntimeException('field_too_long');
        }
        $priority = (string) ($input['priority'] ?? 'normal');
        if (!in_array($priority, self::PRIORITIES, true)) {
            throw new RuntimeException('invalid_priority');
        }

        $reference = '';
        $id = DbTransaction::run(function () use ($assetId, $problem, $priority, $actorId, &$reference): int {
            $id = $this->repo->createRequest([
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'asset_id' => $assetId,
                'reported_by' => $actorId,
                'problem' => $problem,
                'priority' => $priority,
                'due_at' => null,
            ]);
            $reference = sprintf('MNT-%s-%05d', date('Y'), $id);
            $this->repo->setReference($id, $reference);
            $this->repo->addEvent($id, 'reported', null, 'reported', null, $actorId);

            return $id;
        });

        ActivityLogger::log('assets.maintenance.reported', 'asset_maintenance_request', $id, 'Maintenance reported', [
            'reference' => $reference,
            'asset_id' => $assetId,
            'priority' => $priority,
        ]);

        return ['id' => $id, 'reference' => $reference];
    }

    public function assign(int $requestId, int $assigneeId, ?string $priority = null, ?int $actorId = null): void
    {
        if ($assigneeId <= 0 || !$this->repo->activeUserExists($assigneeId)) {
            throw new RuntimeException('invalid_assignee');
        }

        DbTransaction::run(function () use ($requestId, $assigneeId, $priority, $actorId): void {
            $request = $this->repo->lockRequest($requestId);
            if ($request === null) {
                throw new RuntimeException('request_not_found');
            }
            if (!in_array((string) $request['status'], ['reported', 'assigned'], true)) {
                throw new RuntimeException('invalid_transition');
            }
            $resolvedPriority = $priority ?? (string) $request['priority'];
            if (!in_array($resolvedPriority, self::PRIORITIES, true)) {
                throw new RuntimeException('invalid_priority');
            }
            $dueAt = (new DateTimeImmutable('now'))
                ->modify('+' . self::SLA_HOURS[$resolvedPriority] . ' hours')
                ->format('Y-m-d H:i:s');

            $this->repo->updateRequest($requestId, [
                'assigned_to' => $assigneeId,
                'priority' => $resolvedPriority,
                'due_at' => $dueAt,
                'status' => 'assigned',
            ]);
            $this->repo->addEvent(
                $requestId,
                (int) ($request['assigned_to'] ?? 0) > 0 ? 'reassigned' : 'assigned',
                (string) $request['status'],
                'assigned',
                $dueAt,
                $actorId
            );

            (new InAppNotificationService())->notify(
                $assigneeId,
                'Maintenance request assigned',
                'طلب صيانة مُسند إليك',
                'Request ' . $request['reference'] . ' was assigned to you.',
                'تم إسناد طلب الصيانة ' . $request['reference'] . ' إليك.',
                '/maintenance/' . $requestId,
                'system',
                $resolvedPriority === 'urgent' ? 'high' : 'normal'
            );
        });

        ActivityLogger::log('assets.maintenance.assigned', 'asset_maintenance_request', $requestId, 'Maintenance assigned', [
            'assignee_id' => $assigneeId,
        ]);
    }

    public function start(int $requestId, ?int $actorId = null): void
    {
        DbTransaction::run(function () use ($requestId, $actorId): void {
            $request = $this->repo->lockRequest($requestId);
            if ($request === null) {
                throw new RuntimeException('request_not_found');
            }
            if ((string) $request['status'] !== 'assigned') {
                throw new RuntimeException('invalid_transition');
            }
            $asset = $this->repo->lockAsset((int) $request['asset_id']);
            if ($asset === null) {
                throw new RuntimeException('asset_not_found');
            }
            if (in_array((string) $asset['status'], ['retired', 'disposed'], true)) {
                throw new RuntimeException('asset_retired');
            }
            $this->repo->updateRequest($requestId, [
                'status' => 'in_progress',
                'started_at' => date('Y-m-d H:i:s'),
            ]);
            if ((string) $asset['status'] === 'in_service') {
                $this->repo->setAssetStatus((int) $asset['id'], 'in_repair');
            }
            $this->repo->addEvent($requestId, 'started', 'assigned', 'in_progress', null, $actorId);
        });

        ActivityLogger::log('assets.maintenance.started', 'asset_maintenance_request', $requestId, 'Repair started');
    }

    public function resolve(int $requestId, string $resolution, mixed $cost = null, ?int $actorId = null): void
    {
        $resolution = trim($resolution);
        if (mb_strlen($resolution) < 5) {
            throw new RuntimeException('resolution_required');
        }
        if (mb_strlen($resolution) > 1000) {
            throw new RuntimeException('field_too_long');
        }
        $repairCost = $this->cost($cost);

        DbTransaction::run(function () use ($requestId, $resolution, $repairCost, $actorId): void {
            $request = $this->repo->lockRequest($requestId);
            if ($request === null) {
                throw new RuntimeException('request_not_found');
            }
            if (!in_array((string) $request['status'], ['assigned', 'in_progress'], true)) {
                throw new RuntimeException('invalid_transition');
            }
            $this->repo->updateRequest($requestId, [
                'status' => 'resolved',
                'resolved_at' => date('Y-m-d H:i:s'),
                'resolution' => $resolution,
                'repair_cost' => $repairCost,
            ]);
            $this->repo->addEvent($requestId, 'resolved', (string) $request['status'], 'resolved', $resolution, $actorId);
        });

        ActivityLogger::log('assets.maintenance.resolved', 'asset_maintenance_request', $requestId, 'Repair resolved', [
            'resolution' => $resolution,
            'cost' => $repairCost,
        ]);
    }

    public function verify(int $requestId, ?int $actorId = null): void
    {
        DbTransaction::run(function () use ($requestId, $actorId): void {
            $request = $this->repo->lockRequest($requestId);
            if ($request === null) {
                throw new RuntimeException('request_not_found');
            }
            if ((string) $request['status'] !== 'resolved') {
                throw new RuntimeException('invalid_transition');
            }
            $this->repo->updateRequest($requestId, [
                'status' => 'verified',
                'verified_at' => date('Y-m-d H:i:s'),
            ]);
            $this->repo->addEvent($requestId, 'verified', 'resolved', 'verified', null, $actorId);

            $assetId = (int) $request['asset_id'];
            $asset = $this->repo->lockAsset($assetId);
            if ($asset !== null
                && (string) $asset['status'] === 'in_repair'
                && $this->repo->openRequestCount($assetId) === 0) {
                $this->repo->setAssetStatus($assetId, 'in_service');
            }
        });

        ActivityLogger::log('assets.maintenance.verified', 'asset_maintenance_request', $requestId, 'Repair verified');
    }

    public function cancel(int $requestId, string $reason, ?int $actorId = null): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new RuntimeException('cancel_reason_required');
        }
        if (mb_strlen($reason) > 500) {
            throw new RuntimeException('field_too_long');
        }

        DbTransaction::run(function () use ($requestId, $reason, $actorId): void {
            $request = $this->repo->lockRequest($requestId);
            if ($request === null) {
                throw new RuntimeException('request_not_found');
            }
            if (!in_array((string) $request['status'], ['reported', 'assigned', 'in_progress'], true)) {
                throw new RuntimeException('invalid_transition');
            }
            $this->repo->updateRequest($requestId, [
                'status' => 'cancelled',
                'cancelled_at' => date('Y-m-d H:i:s'),
                'cancel_reason' => $reason,
            ]);
            $this->repo->addEvent($requestId, 'cancelled', (string) $request['status'], 'cancelled', $reason, $actorId);

            $assetId = (int) $request['asset_id'];
            $asset = $this->repo->lockAsset($assetId);
            if ($asset !== null
                && (string) $asset['status'] === 'in_repair'
                && $this->repo->openRequestCount($assetId) === 0) {
                $this->repo->setAssetStatus($assetId, 'in_service');
            }
        });

        ActivityLogger::log('assets.maintenance.cancelled', 'asset_maintenance_request', $requestId, 'Maintenance cancelled', [
            'reason' => $reason,
        ]);
    }

    /** @return array<string,int> */
    public function summary(): array
    {
        return $this->repo->summary();
    }

    /**
     * @param array<string,mixed> $input
     * @return array{name:string,category:string,serial_no:?string,room_id:?int,custodian_user_id:?int,
     *     purchase_date:?string,purchase_cost:?string,condition_state:string,notes:?string}
     */
    private function assetFields(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            throw new RuntimeException('invalid_name');
        }
        $category = (string) ($input['category'] ?? 'other');
        if (!in_array($category, self::CATEGORIES, true)) {
            throw new RuntimeException('invalid_category');
        }
        $condition = (string) ($input['condition_state'] ?? 'good');
        if (!in_array($condition, self::CONDITIONS, true)) {
            throw new RuntimeException('invalid_condition');
        }
        $roomId = (int) ($input['room_id'] ?? 0);
        if ($roomId > 0 && !$this->repo->roomExists($roomId)) {
            throw new RuntimeException('unknown_room');
        }
        $custodianId = (int) ($input['custodian_user_id'] ?? 0);
        if ($custodianId > 0 && !$this->repo->activeUserExists($custodianId)) {
            throw new RuntimeException('unknown_custodian');
        }
        $purchaseDate = $this->nullable($input['purchase_date'] ?? null, 10);
        if ($purchaseDate !== null) {
            $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $purchaseDate);
            if ($parsed === false || $parsed->format('Y-m-d') !== $purchaseDate) {
                throw new RuntimeException('invalid_purchase_date');
            }
        }

        return [
            'name' => $name,
            'category' => $category,
            'serial_no' => $this->nullable($input['serial_no'] ?? null, 80),
            'room_id' => $roomId > 0 ? $roomId : null,
            'custodian_user_id' => $custodianId > 0 ? $custodianId : null,
            'purchase_date' => $purchaseDate,
            'purchase_cost' => $this->cost($input['purchase_cost'] ?? null),
            'condition_state' => $condition,
            'notes' => $this->nullable($input['notes'] ?? null, 1000),
        ];
    }

    private function cost(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        if (!is_numeric($raw)) {
            throw new RuntimeException('invalid_cost');
        }
        $cost = (float) $raw;
        if ($cost < 0 || $cost > 100000000) {
            throw new RuntimeException('invalid_cost');
        }

        return number_format($cost, 2, '.', '');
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
