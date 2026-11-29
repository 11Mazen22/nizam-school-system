<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TransportRepository;
use PDOException;
use RuntimeException;

/**
 * REQ-12.5 -- transport routes and their stops.
 *
 * A route is the vehicle; a stop is an ordered place on that route. The rules
 * that matter to the school live here, not in the controller:
 *
 *   - a stop always belongs to exactly one route;
 *   - a stop number and a stop name are unique inside their route;
 *   - pickup/drop-off times are real times, never free text;
 *   - a route fee applies unless the school priced the stop separately, and a
 *     stop price is never invented;
 *   - a stop with active passengers cannot be withdrawn until they are moved;
 *   - a reorder must list every stop of the route exactly once.
 *
 * Nothing here imposes a legal route length, a stop count or a ticket price.
 */
final class TransportService
{
    public function __construct(private readonly TransportRepository $repo = new TransportRepository())
    {
    }

    public function addStop(
        int $routeId,
        string $name,
        ?int $sequence,
        ?string $pickup,
        ?string $dropoff,
        ?float $fee,
    ): int {
        if ($this->repo->findRoute($routeId) === null) {
            throw new RuntimeException('route_not_found');
        }
        $name = $this->cleanName($name);
        $pickup = $this->cleanTime($pickup);
        $dropoff = $this->cleanTime($dropoff);
        $sequence = $this->sequence($routeId, $sequence);
        $fee = $this->fee($fee);

        if ($this->repo->stopSlotTaken($routeId, $name, $sequence)) {
            throw new RuntimeException('stop_duplicate');
        }

        try {
            return $this->repo->createStop($routeId, $name, $sequence, $pickup, $dropoff, $fee);
        } catch (PDOException $e) {
            // The two unique keys are the last line of defence for two writers.
            if ($e->getCode() === '23000') {
                throw new RuntimeException('stop_duplicate');
            }
            throw $e;
        }
    }

    public function updateStop(int $stopId, string $name, ?string $pickup, ?string $dropoff, ?float $fee): void
    {
        $stop = $this->repo->findStop($stopId);
        if ($stop === null) {
            throw new RuntimeException('stop_not_found');
        }
        $name = $this->cleanName($name);
        $pickup = $this->cleanTime($pickup);
        $dropoff = $this->cleanTime($dropoff);
        $fee = $this->fee($fee);
        if ($this->repo->stopSlotTaken((int) $stop['route_id'], $name, (int) $stop['sequence_no'], $stopId)) {
            throw new RuntimeException('stop_duplicate');
        }
        $this->repo->updateStop($stopId, $name, $pickup, $dropoff, $fee);
        ActivityLogger::log('transport.stop_updated', 'transport_stops', $stopId,
            'Transport stop details updated');
    }

    /**
     * Withdraw a stop. It is deactivated, never deleted, and only when nobody
     * is actively assigned to it: a passenger cannot be silently dropped.
     */
    public function deactivateStop(int $stopId): void
    {
        $stop = $this->repo->findStop($stopId);
        if ($stop === null) {
            throw new RuntimeException('stop_not_found');
        }
        if ($this->repo->activeStudentsAtStop($stopId) > 0) {
            throw new RuntimeException('stop_in_use');
        }
        $this->repo->setStopActive($stopId, false);
        ActivityLogger::log('transport.stop_deactivated', 'transport_stops', $stopId,
            'Transport stop withdrawn from the route');
    }

    public function reactivateStop(int $stopId): void
    {
        $stop = $this->repo->findStop($stopId);
        if ($stop === null) {
            throw new RuntimeException('stop_not_found');
        }
        $this->repo->setStopActive($stopId, true);
        ActivityLogger::log('transport.stop_reactivated', 'transport_stops', $stopId,
            'Transport stop restored to the route');
    }

    /** @param list<int> $orderedIds */
    public function reorder(int $routeId, array $orderedIds): void
    {
        $stops = $this->repo->stopsForRoute($routeId);
        $existing = array_map(static fn (array $stop): int => (int) $stop['id'], $stops);
        $given = array_map('intval', $orderedIds);
        sort($existing);
        $sortedGiven = $given;
        sort($sortedGiven);
        if ($existing === [] || $existing !== $sortedGiven) {
            throw new RuntimeException('invalid_order');
        }
        $this->repo->reorderStops($routeId, $given);
        ActivityLogger::log('transport.stops_reordered', 'transport_routes', $routeId,
            'Transport stops reordered');
    }

    /**
     * Put a learner on a route, optionally at a named stop. A stop from another
     * route is refused; when the stop is chosen the pickup point defaults to
     * its name so the passenger list is readable without retyping.
     */
    public function assignStudent(
        int $studentId,
        int $routeId,
        ?int $stopId,
        ?string $pickup = null,
        ?string $dropoff = null,
    ): void {
        if ($studentId <= 0) {
            throw new RuntimeException('missing_fields');
        }
        $pickup = $pickup === null ? null : (trim($pickup) ?: null);
        $dropoff = $dropoff === null ? null : (trim($dropoff) ?: null);

        if ($stopId !== null && $stopId > 0) {
            $stop = $this->repo->findStop($stopId);
            if ($stop === null) {
                throw new RuntimeException('stop_not_found');
            }
            if ((int) $stop['route_id'] !== $routeId) {
                throw new RuntimeException('stop_not_on_route');
            }
            if (!(bool) $stop['is_active']) {
                throw new RuntimeException('stop_inactive');
            }
            $pickup ??= (string) $stop['name'];
        } else {
            $stopId = null;
        }

        $this->repo->assignStudent($studentId, $routeId, $pickup, $dropoff, $stopId);
        ActivityLogger::log('transport.student_assigned', 'transport_routes', $routeId,
            sprintf('Learner #%d assigned to the route', $studentId));
    }

    private function cleanName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new RuntimeException('invalid_stop_name');
        }

        return $name;
    }

    private function cleanTime(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);
        if ($value === '') {
            return null;
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
            throw new RuntimeException('invalid_time');
        }

        return $value . ':00';
    }

    private function sequence(int $routeId, ?int $sequence): int
    {
        if ($sequence === null || $sequence <= 0) {
            return $this->repo->nextStopSequence($routeId);
        }
        if ($sequence > 9999) {
            throw new RuntimeException('invalid_sequence');
        }

        return $sequence;
    }

    private function fee(?float $fee): ?float
    {
        if ($fee === null) {
            return null;
        }
        if (!is_finite($fee) || $fee < 0) {
            throw new RuntimeException('invalid_fee');
        }

        // Kept explicit so a price is stored to the piastre, not rounded by a
        // cast somewhere else.
        return round($fee, 2);
    }
}
