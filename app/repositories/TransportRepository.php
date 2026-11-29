<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class TransportRepository
{
    public function allRoutes(): array
    {
        $stmt = Database::connection()->query(
            'SELECT r.*,
                    (SELECT COUNT(*) FROM student_transport st WHERE st.route_id = r.id AND st.status = \'active\') AS assigned_students
             FROM transport_routes r
             ORDER BY r.route_name ASC'
        );
        return $stmt->fetchAll() ?: [];
    }

    public function findRoute(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM transport_routes WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createRoute(array $data): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO transport_routes (
                route_name, vehicle_number, driver_name, driver_phone, capacity, fee_amount, is_active, created_at
             ) VALUES (
                :name, :vehicle, :driver, :phone, :capacity, :fee, TRUE, :now
             )'
        );
        $stmt->execute([
            'name'     => $data['route_name'],
            'vehicle'  => $data['vehicle_number'],
            'driver'   => $data['driver_name'],
            'phone'    => $data['driver_phone'],
            'capacity' => $data['capacity'] ?? 30,
            'fee'      => $data['fee_amount'] ?? 0.00,
            'now'      => date('Y-m-d H:i:s'),
        ]);
        return (int) $pdo->lastInsertId();
    }

    public function getStudentsForRoute(int $routeId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT st.*, s.student_code, s.full_name, s.phone, s.address,
                    c.name AS class_name, ts.name AS stop_name, ts.sequence_no AS stop_sequence
             FROM student_transport st
             JOIN students s ON s.id = st.student_id
             LEFT JOIN transport_stops ts ON ts.id = st.stop_id
             LEFT JOIN student_enrollments se ON se.student_id = s.id AND se.status = \'active\'
             LEFT JOIN classes c ON c.id = se.class_id
             WHERE st.route_id = :route_id
             ORDER BY COALESCE(ts.sequence_no, 32767) ASC, s.full_name ASC'
        );
        $stmt->execute(['route_id' => $routeId]);
        return $stmt->fetchAll() ?: [];
    }

    // ── Stops (REQ-12.5) ───────────────────────────────────────────────────

    /** @return list<array<string,mixed>> */
    public function stopsForRoute(int $routeId, bool $activeOnly = false): array
    {
        $sql = 'SELECT ts.*,
                       (SELECT COUNT(*) FROM student_transport st
                         WHERE st.stop_id = ts.id AND st.status = \'active\') AS assigned_students
                  FROM transport_stops ts
                 WHERE ts.route_id = :route';
        if ($activeOnly) {
            $sql .= ' AND ts.is_active = TRUE';
        }
        $sql .= ' ORDER BY ts.sequence_no ASC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute(['route' => $routeId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findStop(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM transport_stops WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** True when the route already has a stop with this name or number. */
    public function stopSlotTaken(int $routeId, string $name, int $sequence, ?int $ignoreId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM transport_stops
                 WHERE route_id = :r AND (name = :name OR sequence_no = :seq)';
        $params = ['r' => $routeId, 'name' => $name, 'seq' => $sequence];
        if ($ignoreId !== null) {
            $sql .= ' AND id <> :ignore';
            $params['ignore'] = $ignoreId;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function nextStopSequence(int $routeId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(MAX(sequence_no), 0) + 1 FROM transport_stops WHERE route_id = :r'
        );
        $stmt->execute(['r' => $routeId]);

        return (int) $stmt->fetchColumn();
    }

    public function createStop(int $routeId, string $name, int $sequence, ?string $pickup, ?string $dropoff, ?float $fee): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO transport_stops
                (route_id, name, sequence_no, pickup_time, dropoff_time, fee_amount, is_active, created_at)
             VALUES (:route, :name, :seq, :pickup, :dropoff, :fee, TRUE, :now)'
        );
        $stmt->execute([
            'route' => $routeId, 'name' => $name, 'seq' => $sequence,
            'pickup' => $pickup, 'dropoff' => $dropoff, 'fee' => $fee,
            'now' => date('Y-m-d H:i:s'),
        ]);

        return (int) $pdo->lastInsertId();
    }

    public function updateStop(int $id, string $name, ?string $pickup, ?string $dropoff, ?float $fee): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE transport_stops
                SET name = :name, pickup_time = :pickup, dropoff_time = :dropoff, fee_amount = :fee
              WHERE id = :id'
        );
        $stmt->execute(['name' => $name, 'pickup' => $pickup, 'dropoff' => $dropoff, 'fee' => $fee, 'id' => $id]);
    }

    public function setStopActive(int $id, bool $active): void
    {
        $stmt = Database::connection()->prepare('UPDATE transport_stops SET is_active = :active WHERE id = :id');
        $stmt->execute(['active' => $active ? 1 : 0, 'id' => $id]);
    }

    /** Count passengers actively assigned to a stop. */
    public function activeStudentsAtStop(int $stopId): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM student_transport WHERE stop_id = :s AND status = 'active'"
        );
        $stmt->execute(['s' => $stopId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Reorder every stop of a route in one unit of work.
     *
     * The unique (route, sequence) key means two stops cannot briefly share a
     * number. Every stop is first moved into a private range above 10000 and
     * then written to its new position, so a reorder is atomic and valid at
     * every step.
     *
     * @param list<int> $orderedIds exactly the route's stops, in the new order
     */
    public function reorderStops(int $routeId, array $orderedIds): void
    {
        $pdo = Database::connection();
        $owns = !$pdo->inTransaction();
        if ($owns) {
            $pdo->beginTransaction();
        }
        try {
            $shift = $pdo->prepare(
                'UPDATE transport_stops SET sequence_no = sequence_no + 10000 WHERE route_id = :r'
            );
            $shift->execute(['r' => $routeId]);

            $place = $pdo->prepare(
                'UPDATE transport_stops SET sequence_no = :seq WHERE id = :id AND route_id = :r'
            );
            foreach (array_values($orderedIds) as $index => $stopId) {
                $place->execute(['seq' => $index + 1, 'id' => (int) $stopId, 'r' => $routeId]);
            }
            if ($owns) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($owns && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Put a student on a route.
     *
     * Capacity is enforced: a bus with 30 seats must not accept a 31st child
     * because nobody counted. Re-assigning a student who is already active on
     * the route is allowed and does not consume a second seat.
     *
     * @throws \RuntimeException route_not_found|route_full
     */
    public function assignStudent(int $studentId, int $routeId, ?string $pickup = null, ?string $dropoff = null, ?int $stopId = null): void
    {
        $pdo = Database::connection();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $routeStmt = $pdo->prepare(
                'SELECT id, capacity FROM transport_routes WHERE id = :id FOR UPDATE'
            );
            $routeStmt->execute(['id' => $routeId]);
            $route = $routeStmt->fetch();
            if ($route === false) {
                throw new \RuntimeException('route_not_found');
            }

            $existingStmt = $pdo->prepare(
                'SELECT id, status FROM student_transport
                 WHERE student_id = :s AND route_id = :r FOR UPDATE'
            );
            $existingStmt->execute(['s' => $studentId, 'r' => $routeId]);
            $existing = $existingStmt->fetch();
            $alreadyActive = $existing !== false && (string) $existing['status'] === 'active';

            if (!$alreadyActive) {
                $countStmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM student_transport WHERE route_id = :r AND status = 'active'"
                );
                $countStmt->execute(['r' => $routeId]);
                if ((int) $countStmt->fetchColumn() >= (int) $route['capacity']) {
                    throw new \RuntimeException('route_full');
                }
            }

            $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
                ? 'INSERT INTO student_transport (student_id, route_id, stop_id, pickup_point, dropoff_point, status, created_at)
                   VALUES (:s, :r, :stop, :pick, :drop, :status, :now)
                   ON CONFLICT (student_id, route_id) DO UPDATE SET
                   stop_id = EXCLUDED.stop_id,
                   pickup_point = EXCLUDED.pickup_point, dropoff_point = EXCLUDED.dropoff_point, status = EXCLUDED.status'
                : 'INSERT INTO student_transport (student_id, route_id, stop_id, pickup_point, dropoff_point, status, created_at)
                   VALUES (:s, :r, :stop, :pick, :drop, :status, :now)
                   ON DUPLICATE KEY UPDATE
                   stop_id = VALUES(stop_id),
                   pickup_point = VALUES(pickup_point), dropoff_point = VALUES(dropoff_point), status = VALUES(status)';

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                's'      => $studentId,
                'r'      => $routeId,
                'stop'   => $stopId,
                'pick'   => $pickup,
                'drop'   => $dropoff,
                'status' => 'active',
                'now'    => date('Y-m-d H:i:s'),
            ]);

            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
