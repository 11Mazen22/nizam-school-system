<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-12.5 -- transport routes and stops.
 *
 * Real database, rolled-back transaction. Proves the stop rules, the boarding
 * order, and that a passenger cannot be silently detached from a withdrawn
 * stop.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\TransportRepository;
use App\Services\TransportService;

$pdo = Database::connection();
$passed = 0;
$failed = 0;

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");

        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . "\n");
}

function expected(string $code, callable $fn, string $label): void
{
    try {
        $fn();
        check(false, $label, 'no exception');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $code, $label, $e->getMessage());
    }
}

fwrite(STDOUT, "Transport routes and stops (REQ-12.5)\n");
fwrite(STDOUT, str_repeat('=', 60) . "\n");

$pdo->beginTransaction();
try {
    $repo = new TransportRepository();
    $service = new TransportService($repo);

    $suffix = (string) random_int(100000, 999999);
    $routeId = $repo->createRoute([
        'route_name' => 'Stop Test Route ' . $suffix,
        'vehicle_number' => 'T-' . $suffix,
        'driver_name' => 'Test Driver',
        'driver_phone' => '01000000000',
        'capacity' => 2,
        'fee_amount' => 0.0,
    ]);
    check($routeId > 0, 'A transport route is created');

    $first = $service->addStop($routeId, '  First   Stop ', null, '07:15', '14:30', null);
    check($first > 0, 'A stop is added without an explicit order');
    $stops = $repo->stopsForRoute($routeId);
    check(count($stops) === 1 && (int) $stops[0]['sequence_no'] === 1, 'The first stop is placed at order 1');
    check($stops[0]['name'] === 'First Stop', 'Stop names are whitespace-normalised');
    check($stops[0]['pickup_time'] === '07:15:00', 'The pickup time is stored as a real time');
    check($stops[0]['fee_amount'] === null, 'A stop without its own price inherits the route fee');

    $second = $service->addStop($routeId, 'Second Stop', 2, '07:30', null, 25.5);
    $third = $service->addStop($routeId, 'Third Stop', null, null, null, 0.0);
    check($second > 0 && $third > 0, 'Further stops are added');
    $stops = $repo->stopsForRoute($routeId);
    check(count($stops) === 3 && (int) $stops[2]['sequence_no'] === 3, 'An automatic stop takes the next order');
    check((float) $stops[1]['fee_amount'] === 25.5, 'A stop can carry its own price');

    expected('stop_duplicate', fn () => $service->addStop($routeId, 'First Stop', null, null, null, null),
        'A duplicate stop name inside the route is refused');
    expected('stop_duplicate', fn () => $service->addStop($routeId, 'Fourth Stop', 2, null, null, null),
        'A duplicate stop order inside the route is refused');
    expected('invalid_time', fn () => $service->addStop($routeId, 'Bad Time', null, '25:00', null, null),
        'An impossible pickup time is refused');
    expected('invalid_fee', fn () => $service->addStop($routeId, 'Bad Fee', null, null, null, -1.0),
        'A negative stop fee is refused');
    expected('invalid_stop_name', fn () => $service->addStop($routeId, '   ', null, null, null, null),
        'An empty stop name is refused');
    expected('route_not_found', fn () => $service->addStop(999999, 'Nowhere', null, null, null, null),
        'A stop cannot be added to a missing route');

    // Reorder: third, first, second.
    $service->reorder($routeId, [$third, $first, $second]);
    $stops = $repo->stopsForRoute($routeId);
    check(array_map(static fn (array $s): int => (int) $s['id'], $stops) === [$third, $first, $second],
        'Stops are reordered by the submitted sequence');
    check(array_map(static fn (array $s): int => (int) $s['sequence_no'], $stops) === [1, 2, 3],
        'Reordering leaves a gap-free sequence');
    expected('invalid_order', fn () => $service->reorder($routeId, [$first, $second]),
        'A reorder that omits a stop is refused');
    expected('invalid_order', fn () => $service->reorder($routeId, [$first, $second, 999999]),
        'A reorder that adds a foreign stop is refused');

    $otherRoute = $repo->createRoute([
        'route_name' => 'Other Stop Route ' . $suffix,
        'vehicle_number' => 'O-' . $suffix,
        'driver_name' => 'Other Driver',
        'driver_phone' => '01111111111',
        'capacity' => 5,
        'fee_amount' => 0.0,
    ]);
    $foreignStop = $service->addStop($otherRoute, 'Foreign Stop', 1, null, null, null);

    $students = $pdo->query("SELECT id FROM students WHERE status = 'active' ORDER BY id LIMIT 2")->fetchAll();
    check(count($students) === 2, 'Two active learners exist for the passenger test');
    $studentA = (int) $students[0]['id'];
    $studentB = (int) $students[1]['id'];

    $service->assignStudent($studentA, $routeId, $first);
    $passengers = $repo->getStudentsForRoute($routeId);
    check(count($passengers) === 1, 'A learner is assigned to the route');
    check($passengers[0]['stop_name'] === 'First Stop', 'The passenger list shows the chosen stop');
    check($passengers[0]['pickup_point'] === 'First Stop', 'The pickup point defaults to the stop name');
    check($repo->activeStudentsAtStop($first) === 1, 'The stop counts its active passenger');

    expected('stop_not_on_route', fn () => $service->assignStudent($studentB, $routeId, $foreignStop),
        'A stop from another route is refused');
    expected('stop_in_use', fn () => $service->deactivateStop($first),
        'A stop with an active passenger cannot be withdrawn');
    check((bool) $repo->findStop($first)['is_active'], 'The refused withdrawal changed nothing');

    $service->assignStudent($studentB, $routeId, null);
    check($repo->activeStudentsAtStop($first) === 1, 'A learner assigned without a stop does not join another stop');
    check(count($repo->getStudentsForRoute($routeId)) === 2, 'Both learners are on the route');
    check($repo->activeStudentsAtStop($first) === 1, 'The stop still has its own passenger');

    // Move the passenger away, then the stop is free.
    $service->assignStudent($studentA, $routeId, $second);
    check($repo->activeStudentsAtStop($first) === 0, 'A learner can be moved to another stop');

    $service->deactivateStop($first);
    check(!(bool) $repo->findStop($first)['is_active'], 'A free stop is withdrawn');
    check(count($repo->stopsForRoute($routeId, true)) === 2, 'Withdrawn stops leave the active list');
    check(count($repo->stopsForRoute($routeId)) === 3, 'Withdrawn stops keep their history');

    expected('stop_inactive', fn () => $service->assignStudent($studentA, $routeId, $first),
        'A withdrawn stop cannot take new passengers');
    $service->reactivateStop($first);
    check((bool) $repo->findStop($first)['is_active'], 'A withdrawn stop can be restored');
    expected('stop_not_found', fn () => $service->deactivateStop(999999),
        'Withdrawing a missing stop is refused');

    // Capacity still wins over a valid stop.
    $seated = (int) $pdo->query("SELECT COUNT(*) FROM student_transport WHERE route_id = {$routeId} AND status = 'active'")->fetchColumn();
    check($seated === 2, 'The route holds exactly its two passengers');
} catch (Throwable $e) {
    check(false, 'Transport stops ran to completion', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "Transport stops: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
