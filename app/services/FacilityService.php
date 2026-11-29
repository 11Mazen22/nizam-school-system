<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\FacilityRepository;
use RuntimeException;

/**
 * The physical school model: buildings, floors, and which room is where.
 *
 * Rules that matter to a real school:
 *
 *  - A building and a floor have a short unique code and both an English and an
 *    Arabic name, because the school operates bilingually.
 *  - A floor always belongs to one building; a room on a floor is therefore
 *    also in that building, and the two can never disagree.
 *  - Nothing is hard-deleted. A building or floor is deactivated instead, so a
 *    past timetable that names the location stays readable.
 *  - A building cannot be deactivated while it still has an active floor, and a
 *    floor cannot be deactivated while a room is still placed on it. The school
 *    moves the rooms first, explicitly.
 *  - A room cannot be placed on an inactive building or floor.
 */
final class FacilityService
{
    private const CODE_PATTERN = '/^[a-z0-9][a-z0-9._-]{1,29}$/';

    public function __construct(private readonly FacilityRepository $repo = new FacilityRepository())
    {
    }

    /** @return array{0:string,1:string,2:string,3:?string} */
    private function buildingInput(string $code, string $nameEn, string $nameAr, string $address): array
    {
        $code = strtolower(trim($code));
        $nameEn = trim($nameEn);
        $nameAr = trim($nameAr);
        $address = trim($address);

        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw new RuntimeException('code_invalid');
        }
        if (mb_strlen($nameEn) < 2 || mb_strlen($nameEn) > 120 || mb_strlen($nameAr) < 2 || mb_strlen($nameAr) > 120) {
            throw new RuntimeException('name_invalid');
        }
        if (mb_strlen($address) > 255) {
            throw new RuntimeException('address_invalid');
        }

        return [$code, $nameEn, $nameAr, $address === '' ? null : $address];
    }

    public function createBuilding(string $code, string $nameEn, string $nameAr, string $address): int
    {
        [$code, $nameEn, $nameAr, $address] = $this->buildingInput($code, $nameEn, $nameAr, $address);

        if ($this->repo->findBuildingByCode($code) !== null) {
            throw new RuntimeException('code_taken');
        }

        $now = date('Y-m-d H:i:s');
        $id = $this->repo->guardUnique(fn (): int => $this->repo->createBuilding([
            'code' => $code,
            'name_en' => $nameEn,
            'name_ar' => $nameAr,
            'address' => $address,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

        ActivityLogger::log('facility.building_created', 'building', $id, "Building {$code} created", ['code' => $code]);

        return $id;
    }

    /** @param array<string,mixed> $building */
    public function updateBuilding(array $building, string $code, string $nameEn, string $nameAr, string $address): void
    {
        [$code, $nameEn, $nameAr, $address] = $this->buildingInput($code, $nameEn, $nameAr, $address);
        $id = (int) $building['id'];

        $existing = $this->repo->findBuildingByCode($code);
        if ($existing !== null && (int) $existing['id'] !== $id) {
            throw new RuntimeException('code_taken');
        }

        $this->repo->guardUnique(fn () => $this->repo->updateBuilding($id, [
            'code' => $code,
            'name_en' => $nameEn,
            'name_ar' => $nameAr,
            'address' => $address,
            'updated_at' => date('Y-m-d H:i:s'),
        ]));

        ActivityLogger::log('facility.building_updated', 'building', $id, "Building {$code} updated", ['code' => $code]);
    }

    /** @param array<string,mixed> $building */
    public function setBuildingActive(array $building, bool $active): void
    {
        $id = (int) $building['id'];
        if (!$active && $this->repo->activeFloorCount($id) > 0) {
            throw new RuntimeException('building_has_active_floors');
        }

        $this->repo->setBuildingActive($id, $active, date('Y-m-d H:i:s'));
        ActivityLogger::log(
            $active ? 'facility.building_activated' : 'facility.building_deactivated',
            'building',
            $id,
            'Building ' . (string) $building['code'] . ($active ? ' activated' : ' deactivated')
        );
    }

    /** @return array{0:string,1:string,2:string,3:int} */
    private function floorInput(string $code, string $nameEn, string $nameAr, int $level): array
    {
        $code = strtolower(trim($code));
        $nameEn = trim($nameEn);
        $nameAr = trim($nameAr);

        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw new RuntimeException('code_invalid');
        }
        if (mb_strlen($nameEn) < 2 || mb_strlen($nameEn) > 120 || mb_strlen($nameAr) < 2 || mb_strlen($nameAr) > 120) {
            throw new RuntimeException('name_invalid');
        }
        if ($level < -10 || $level > 100) {
            throw new RuntimeException('level_invalid');
        }

        return [$code, $nameEn, $nameAr, $level];
    }

    public function createFloor(int $buildingId, string $code, string $nameEn, string $nameAr, int $level): int
    {
        $building = $this->repo->findBuilding($buildingId);
        if ($building === null) {
            throw new RuntimeException('building_not_found');
        }
        if ((int) $building['is_active'] !== 1) {
            throw new RuntimeException('building_inactive');
        }

        [$code, $nameEn, $nameAr, $level] = $this->floorInput($code, $nameEn, $nameAr, $level);
        if ($this->repo->findFloorByCode($buildingId, $code) !== null) {
            throw new RuntimeException('code_taken');
        }

        $now = date('Y-m-d H:i:s');
        $id = $this->repo->guardUnique(fn (): int => $this->repo->createFloor([
            'building_id' => $buildingId,
            'code' => $code,
            'name_en' => $nameEn,
            'name_ar' => $nameAr,
            'floor_level' => $level,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

        ActivityLogger::log(
            'facility.floor_created',
            'floor',
            $id,
            "Floor {$code} created in building " . (string) $building['code'],
            ['building_id' => $buildingId, 'code' => $code]
        );

        return $id;
    }

    /** @param array<string,mixed> $floor */
    public function updateFloor(array $floor, string $code, string $nameEn, string $nameAr, int $level): void
    {
        $id = (int) $floor['id'];
        $buildingId = (int) $floor['building_id'];
        [$code, $nameEn, $nameAr, $level] = $this->floorInput($code, $nameEn, $nameAr, $level);

        $existing = $this->repo->findFloorByCode($buildingId, $code);
        if ($existing !== null && (int) $existing['id'] !== $id) {
            throw new RuntimeException('code_taken');
        }

        $this->repo->guardUnique(fn () => $this->repo->updateFloor($id, [
            'code' => $code,
            'name_en' => $nameEn,
            'name_ar' => $nameAr,
            'floor_level' => $level,
            'updated_at' => date('Y-m-d H:i:s'),
        ]));

        ActivityLogger::log('facility.floor_updated', 'floor', $id, "Floor {$code} updated", ['code' => $code]);
    }

    /** @param array<string,mixed> $floor */
    public function setFloorActive(array $floor, bool $active): void
    {
        $id = (int) $floor['id'];
        if (!$active && $this->repo->roomCountOnFloor($id) > 0) {
            throw new RuntimeException('floor_has_rooms');
        }

        $this->repo->setFloorActive($id, $active, date('Y-m-d H:i:s'));
        ActivityLogger::log(
            $active ? 'facility.floor_activated' : 'facility.floor_deactivated',
            'floor',
            $id,
            'Floor ' . (string) $floor['code'] . ($active ? ' activated' : ' deactivated')
        );
    }

    /**
     * Places a room, clears its placement, or moves it between floors. When a
     * floor is given, its building is authoritative; the two may not disagree.
     *
     * @param array<string,mixed> $room
     */
    public function assignRoom(array $room, ?int $buildingId, ?int $floorId): void
    {
        $roomId = (int) $room['id'];

        if ($buildingId !== null) {
            $building = $this->repo->findBuilding($buildingId);
            if ($building === null) {
                throw new RuntimeException('building_not_found');
            }
            if ((int) $building['is_active'] !== 1) {
                throw new RuntimeException('building_inactive');
            }
        }

        if ($floorId !== null) {
            $floor = $this->repo->findFloor($floorId);
            if ($floor === null) {
                throw new RuntimeException('floor_not_found');
            }
            if ((int) $floor['is_active'] !== 1) {
                throw new RuntimeException('floor_inactive');
            }
            if ($buildingId !== null && (int) $floor['building_id'] !== $buildingId) {
                throw new RuntimeException('floor_not_in_building');
            }
            $buildingId = (int) $floor['building_id'];
        }

        $this->repo->assignRoom($roomId, $buildingId, $floorId, date('Y-m-d H:i:s'));
        ActivityLogger::log(
            'facility.room_placed',
            'room',
            $roomId,
            'Room ' . (string) $room['code'] . ' location updated',
            ['building_id' => $buildingId, 'floor_id' => $floorId]
        );
    }
}
