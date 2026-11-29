<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Buildings, floors and the rooms placed on them.
 *
 * `rooms` already existed with a free-text building string; this repository
 * owns the two structured levels above it. A room keeps its optional legacy
 * text untouched, and its structured location is nullable so an unplaced room
 * remains valid.
 */
final class FacilityRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    // ----------------------------------------------------------- buildings

    /** @return list<array<string,mixed>> */
    public function buildings(): array
    {
        return $this->db->query(
            "SELECT b.*,
                    (SELECT COUNT(*) FROM floors f WHERE f.building_id = b.id AND f.is_active = 1) AS floor_count,
                    (SELECT COUNT(*) FROM floors f WHERE f.building_id = b.id) AS floor_total,
                    (SELECT COUNT(*) FROM rooms r WHERE r.building_id = b.id) AS room_count
             FROM buildings b
             ORDER BY b.is_active DESC, b.name_en ASC"
        )->fetchAll() ?: [];
    }

    public function findBuilding(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM buildings WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function findBuildingByCode(string $code): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM buildings WHERE code = :code');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function createBuilding(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO buildings (code, name_en, name_ar, address, is_active, created_at, updated_at)
             VALUES (:code, :name_en, :name_ar, :address, :is_active, :created_at, :updated_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function updateBuilding(int $id, array $data): void
    {
        $data['id'] = $id;
        $this->db->prepare(
            'UPDATE buildings
                SET code = :code, name_en = :name_en, name_ar = :name_ar,
                    address = :address, updated_at = :updated_at
              WHERE id = :id'
        )->execute($data);
    }

    public function setBuildingActive(int $id, bool $active, string $at): void
    {
        $this->db->prepare('UPDATE buildings SET is_active = :active, updated_at = :at WHERE id = :id')
            ->execute(['active' => $active ? 1 : 0, 'at' => $at, 'id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function floors(?int $buildingId = null): array
    {
        $sql = 'SELECT f.*, b.name_en AS building_name_en, b.name_ar AS building_name_ar,
                       b.code AS building_code, b.is_active AS building_active,
                       (SELECT COUNT(*) FROM rooms r WHERE r.floor_id = f.id) AS room_count
                FROM floors f
                JOIN buildings b ON b.id = f.building_id';
        $params = [];
        if ($buildingId !== null) {
            $sql .= ' WHERE f.building_id = :building';
            $params['building'] = $buildingId;
        }
        $sql .= ' ORDER BY b.is_active DESC, b.name_en ASC, f.floor_level ASC, f.code ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    public function findFloor(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM floors WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function findFloorByCode(int $buildingId, string $code): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM floors WHERE building_id = :building AND code = :code');
        $stmt->execute(['building' => $buildingId, 'code' => $code]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function createFloor(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO floors (building_id, code, name_en, name_ar, floor_level, is_active, created_at, updated_at)
             VALUES (:building_id, :code, :name_en, :name_ar, :floor_level, :is_active, :created_at, :updated_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function updateFloor(int $id, array $data): void
    {
        $data['id'] = $id;
        $this->db->prepare(
            'UPDATE floors
                SET code = :code, name_en = :name_en, name_ar = :name_ar,
                    floor_level = :floor_level, updated_at = :updated_at
              WHERE id = :id'
        )->execute($data);
    }

    public function setFloorActive(int $id, bool $active, string $at): void
    {
        $this->db->prepare('UPDATE floors SET is_active = :active, updated_at = :at WHERE id = :id')
            ->execute(['active' => $active ? 1 : 0, 'at' => $at, 'id' => $id]);
    }

    public function activeFloorCount(int $buildingId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM floors WHERE building_id = :building AND is_active = 1');
        $stmt->execute(['building' => $buildingId]);

        return (int) $stmt->fetchColumn();
    }

    // --------------------------------------------------------------- rooms

    /** @return list<array<string,mixed>> */
    public function rooms(): array
    {
        return $this->db->query(
            'SELECT r.id, r.code, r.name_en, r.name_ar, r.capacity, r.kind, r.is_active,
                    r.building AS legacy_building,
                    r.building_id, r.floor_id,
                    b.name_en AS building_name_en, b.name_ar AS building_name_ar,
                    b.code AS building_code,
                    f.name_en AS floor_name_en, f.name_ar AS floor_name_ar,
                    f.floor_level
             FROM rooms r
             LEFT JOIN buildings b ON b.id = r.building_id
             LEFT JOIN floors f ON f.id = r.floor_id
             ORDER BY r.is_active DESC, b.name_en ASC, f.floor_level ASC, r.code ASC'
        )->fetchAll() ?: [];
    }

    public function findRoom(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM rooms WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function roomCountOnFloor(int $floorId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM rooms WHERE floor_id = :floor');
        $stmt->execute(['floor' => $floorId]);

        return (int) $stmt->fetchColumn();
    }

    public function assignRoom(int $roomId, ?int $buildingId, ?int $floorId, string $at): void
    {
        $this->db->prepare(
            'UPDATE rooms SET building_id = :building, floor_id = :floor, updated_at = :at WHERE id = :id'
        )->execute([
            'building' => $buildingId,
            'floor' => $floorId,
            'at' => $at,
            'id' => $roomId,
        ]);
    }

    /**
     * Maps a unique constraint to the service's own error code, so a duplicate
     * building or floor code is a message for the school rather than a 500.
     */
    public function guardUnique(callable $write): mixed
    {
        try {
            return $write();
        } catch (PDOException $e) {
            if (in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                throw new RuntimeException('code_taken');
            }
            throw $e;
        }
    }
}
