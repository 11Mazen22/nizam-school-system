<?php

declare(strict_types=1);

/**
 * The physical school model: buildings, floors and room placement (REQ-G.1).
 *
 * Drives the real repository and service inside a transaction that is always
 * rolled back. It deliberately tries to break:
 *
 *  - codes must be short, lowercase and unique;
 *  - a floor needs a real building and a sensible level;
 *  - a room's building and floor may never disagree;
 *  - a room cannot be placed on an inactive building or floor;
 *  - a building with an active floor cannot be deactivated, and a floor with a
 *    room on it cannot be deactivated;
 *  - nothing is hard-deleted, and every change is written to the audit trail.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\FacilityRepository;
use App\Services\FacilityService;

$passed = 0;
$failed = 0;

function check(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");

        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}\n");
}

function refuses(callable $action, string $expected, string $label): void
{
    try {
        $action();
        check(false, $label . ' (nothing was refused)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $expected, $label . ' [' . $e->getMessage() . ']');
    }
}

$db = Database::connection();
$repo = new FacilityRepository();
$service = new FacilityService($repo);
$suffix = strtolower(bin2hex(random_bytes(3)));
$code = 'probe-' . $suffix;
$floorCode = 'f-' . $suffix;
$roomCode = 'room-' . $suffix;

$hasTable = static function (string $table) use ($db): bool {
    try {
        $db->query('SELECT 1 FROM ' . $table . ' LIMIT 1');

        return true;
    } catch (Throwable) {
        return false;
    }
};

fwrite(STDOUT, "Physical model schema\n");
check($hasTable('buildings'), 'The buildings table exists');
check($hasTable('floors'), 'The floors table exists');
$roomColumns = [];
foreach ($db->query('SELECT * FROM rooms LIMIT 1') ?: [] as $row) {
    $roomColumns = array_keys($row);
}
if ($roomColumns === []) {
    // An empty rooms table still has a describable shape.
    foreach ($db->query('DESCRIBE rooms') as $column) {
        $roomColumns[] = (string) $column['Field'];
    }
}
check(in_array('building_id', $roomColumns, true), 'A room has a structured building link');
check(in_array('floor_id', $roomColumns, true), 'A room has a structured floor link');

$db->beginTransaction();

try {
    // --- Buildings --------------------------------------------------------
    fwrite(STDOUT, "\nBuildings\n");
    refuses(fn () => $service->createBuilding('Upper Main', 'Upper Main', 'المبنى العلوي', ''), 'code_invalid', 'An uppercase/spaced code is refused');
    refuses(fn () => $service->createBuilding('x', 'Short', 'قصير جداً', ''), 'code_invalid', 'A one-character code is refused');
    refuses(fn () => $service->createBuilding('a' . str_repeat('b', 30), 'Long', 'طويل جداً', ''), 'code_invalid', 'A 31-character code is refused');
    refuses(fn () => $service->createBuilding($code, 'A', 'ب', ''), 'name_invalid', 'A one-character name is refused');
    refuses(fn () => $service->createBuilding($code, 'Main Building', 'المبنى الرئيسي', str_repeat('a', 256)), 'address_invalid', 'A 256-character address is refused');

    $buildingId = $service->createBuilding($code, 'Main Building', 'المبنى الرئيسي', '12 Nile Street');
    check($buildingId > 0, 'A valid building is created');
    $building = $repo->findBuilding($buildingId);
    check($building !== null, 'The building is stored');
    check((string) $building['code'] === $code, 'The code is stored lowercase');
    check((string) $building['name_ar'] === 'المبنى الرئيسي', 'The Arabic name survives unchanged');
    check((int) $building['is_active'] === 1, 'A new building starts active');
    check(count($repo->buildings()) >= 1, 'The building appears in the list');

    refuses(fn () => $service->createBuilding($code, 'Another', 'آخر', ''), 'code_taken', 'A duplicate building code is refused');

    $service->updateBuilding($building, $code, 'Main Building (edited)', 'المبنى الرئيسي (معدل)', '');
    $building = $repo->findBuilding($buildingId);
    check((string) $building['name_en'] === 'Main Building (edited)', 'An update changes the building name');
    check($building['address'] === null, 'An emptied address is stored as null, not an empty string');

    // --- Floors -----------------------------------------------------------
    fwrite(STDOUT, "\nFloors\n");
    refuses(fn () => $service->createFloor(0, $floorCode, 'First Floor', 'الدور الأول', 1), 'building_not_found', 'A floor needs a real building');
    refuses(fn () => $service->createFloor($buildingId, $floorCode, 'First Floor', 'الدور الأول', 101), 'level_invalid', 'A level above 100 is refused');
    refuses(fn () => $service->createFloor($buildingId, $floorCode, 'First Floor', 'الدور الأول', -11), 'level_invalid', 'A level below -10 is refused');

    $floorId = $service->createFloor($buildingId, $floorCode, 'First Floor', 'الدور الأول', 1);
    check($floorId > 0, 'A valid floor is created');
    $floor = $repo->findFloor($floorId);
    check((int) $floor['building_id'] === $buildingId, 'The floor belongs to its building');
    check((int) $floor['floor_level'] === 1, 'The floor level is stored');

    refuses(fn () => $service->createFloor($buildingId, $floorCode, 'Duplicate', 'مكرر', 2), 'code_taken', 'A duplicate floor code in the same building is refused');

    $otherBuilding = $service->createBuilding('other-' . $suffix, 'Annex', 'الملحق', '');
    $otherFloor = $service->createFloor($otherBuilding, $floorCode, 'First Floor', 'الدور الأول', 1);
    check($otherFloor !== $floorId, 'The same floor code is allowed in a different building');

    // --- Room placement ---------------------------------------------------
    fwrite(STDOUT, "\nRoom placement\n");
    $db->prepare('INSERT INTO rooms (code, name_en, name_ar, capacity, kind, is_active) VALUES (:c, :en, :ar, 30, \'classroom\', 1)')
        ->execute(['c' => $roomCode, 'en' => 'Probe Room', 'ar' => 'قاعة اختبار']);
    $roomId = (int) $db->lastInsertId();
    $room = $repo->findRoom($roomId);
    check($room !== null, 'A probe room exists');
    check($room['building_id'] === null, 'A room starts without a structured location');

    $service->assignRoom($room, $buildingId, $floorId);
    $room = $repo->findRoom($roomId);
    check((int) $room['building_id'] === $buildingId && (int) $room['floor_id'] === $floorId, 'A room is placed on a building and floor');

    $service->assignRoom($room, null, $floorId);
    $room = $repo->findRoom($roomId);
    check((int) $room['building_id'] === $buildingId, 'Choosing only a floor derives its building');

    refuses(fn () => $service->assignRoom($room, $otherBuilding, $floorId), 'floor_not_in_building', 'A floor from another building is refused');
    refuses(fn () => $service->assignRoom($room, 999999, null), 'building_not_found', 'A missing building is refused');
    refuses(fn () => $service->assignRoom($room, null, 999999), 'floor_not_found', 'A missing floor is refused');

    // --- Deactivation rules ----------------------------------------------
    fwrite(STDOUT, "\nDeactivation rules\n");
    refuses(fn () => $service->setBuildingActive($building, false), 'building_has_active_floors', 'A building with an active floor cannot be deactivated');
    refuses(fn () => $service->setFloorActive($floor, false), 'floor_has_rooms', 'A floor with a room on it cannot be deactivated');

    $service->assignRoom($room, null, null);
    $room = $repo->findRoom($roomId);
    check($room['building_id'] === null && $room['floor_id'] === null, 'A room location can be cleared');

    $service->setFloorActive($floor, false);
    check((int) $repo->findFloor($floorId)['is_active'] === 0, 'A floor with no rooms can be deactivated');
    refuses(fn () => $service->assignRoom($room, $buildingId, $floorId), 'floor_inactive', 'A room cannot be placed on an inactive floor');

    $service->setBuildingActive($building, false);
    check((int) $repo->findBuilding($buildingId)['is_active'] === 0, 'A building with no active floor can be deactivated');
    refuses(fn () => $service->createFloor($buildingId, 'new-' . $suffix, 'New Floor', 'دور جديد', 2), 'building_inactive', 'An inactive building cannot receive a new floor');
    refuses(fn () => $service->assignRoom($room, $buildingId, null), 'building_inactive', 'A room cannot be placed on an inactive building');

    $service->setFloorActive($floor, true);
    $service->setBuildingActive($building, true);
    check((int) $repo->findBuilding($buildingId)['is_active'] === 1, 'A building can be reactivated');

    // --- Audit ------------------------------------------------------------
    fwrite(STDOUT, "\nAudit trail\n");
    $actions = $db->prepare("SELECT action FROM activity_logs WHERE action LIKE 'facility.%' ORDER BY id DESC LIMIT 30");
    $actions->execute();
    $logged = array_column($actions->fetchAll(), 'action');
    foreach (['facility.building_created', 'facility.building_updated', 'facility.floor_created', 'facility.room_placed', 'facility.floor_deactivated', 'facility.building_deactivated'] as $expected) {
        check(in_array($expected, $logged, true), 'Audit trail records ' . $expected);
    }
} catch (Throwable $e) {
    check(false, 'The facilities suite ran to completion (' . $e->getMessage() . ')');
} finally {
    $db->rollBack();
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
