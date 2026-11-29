<?php

declare(strict_types=1);

/**
 * Timetable conflicts must be impossible at the database, not merely hidden by
 * the form. A second writer -- an import, a script, a double-clicked save --
 * must be stopped by the unique keys themselves, not by a service check it
 * never went through.
 *
 * This test deliberately bypasses TimetableService and writes raw rows.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;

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

$db = Database::connection();
$db->beginTransaction();

try {
    $slot = $db->query(
        'SELECT t.* FROM timetables t ORDER BY t.id LIMIT 1'
    )->fetch(PDO::FETCH_ASSOC);

    check($slot !== false, 'The QA database has at least one timetable slot to test against');

    if ($slot === false) {
        throw new RuntimeException('no timetable rows');
    }

    $columns = $db->query('SHOW COLUMNS FROM timetables')->fetchAll(PDO::FETCH_COLUMN);
    check(in_array('room_id', $columns, true), 'Timetable rows carry a room, so a class clash can be isolated');

    $insert = static function (array $override) use ($db, $slot): void {
        $row = array_merge($slot, $override);
        unset($row['id']);

        $fields = array_keys($row);
        $sql = 'INSERT INTO timetables (' . implode(', ', $fields) . ') VALUES ('
            . implode(', ', array_map(static fn (string $f): string => ':' . $f, $fields)) . ')';
        $stmt = $db->prepare($sql);
        $params = [];
        foreach ($row as $field => $value) {
            $params[$field] = $value;
        }
        $stmt->execute($params);
    };

    // Same class, same day, same period, different teacher and room: the class
    // unique key must reject it even though no service was involved.
    $otherTeacher = (int) $db->query('SELECT id FROM teachers WHERE id <> ' . (int) $slot['teacher_id'] . ' ORDER BY id LIMIT 1')->fetchColumn();
    check($otherTeacher > 0, 'A second teacher exists to attempt the clash with');

    $clashClassRejected = false;
    try {
        $insert([
            'teacher_id' => $otherTeacher,
            'room_id' => null,
        ]);
    } catch (PDOException $e) {
        $clashClassRejected = (int) $e->errorInfo[1] === 1062;
    }
    check($clashClassRejected, 'A second writer cannot double-book a class slot (unique key, not UI)');

    // Same teacher, same day, same period, different class: the teacher key.
    $otherClass = $db->query(
        'SELECT c.id FROM classes c WHERE c.id <> ' . (int) $slot['class_id'] . ' ORDER BY c.id LIMIT 1'
    )->fetchColumn();

    if ((int) $otherClass > 0) {
        $clashTeacherRejected = false;
        try {
            $insert([
                'class_id' => (int) $otherClass,
                'room_id' => null,
            ]);
        } catch (PDOException $e) {
            $clashTeacherRejected = (int) $e->errorInfo[1] === 1062;
        }
        check($clashTeacherRejected, 'A second writer cannot double-book a teacher slot (unique key, not UI)');
    }

    // A genuinely free slot must still be accepted. The combination of day
    // and period is searched for, so this case always runs: a test that skips
    // its positive control can pass while rejecting every insert.
    $free = null;
    for ($day = 1; $day <= 5 && $free === null; $day++) {
        for ($period = 1; $period <= 8; $period++) {
            $busy = (int) $db->query(
                'SELECT COUNT(*) FROM timetables WHERE academic_year_id = ' . (int) $slot['academic_year_id']
                . ' AND day_of_week = ' . $day
                . ' AND period_number = ' . $period
                . ' AND (class_id = ' . (int) $slot['class_id'] . ' OR teacher_id = ' . (int) $slot['teacher_id'] . ')'
            )->fetchColumn();
            if ($busy === 0) {
                $free = [$day, $period];
                break;
            }
        }
    }
    check($free !== null, 'A free day/period exists for the positive control');

    if ($free !== null) {
        $accepted = true;
        try {
            $insert([
                'day_of_week' => $free[0],
                'period_number' => $free[1],
                'room_id' => null,
            ]);
        } catch (PDOException $e) {
            $accepted = false;
        }
        check($accepted, 'A genuinely free slot is still accepted');
    }

} catch (Throwable $e) {
    $failed++;
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('-', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
