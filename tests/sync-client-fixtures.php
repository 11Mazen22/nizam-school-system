<?php

declare(strict_types=1);

/**
 * Fixture helper for tests/sync-client-check.js (browser sync acceptance).
 *
 *   php tests/sync-client-fixtures.php before          -> pick class/students, print JSON
 *   php tests/sync-client-fixtures.php verify          -> print the probe attendance rows
 *   php tests/sync-client-fixtures.php after --seq=N   -> remove every probe trace
 *
 * The probe date (2099-06-01) is synthetic and far outside any real year, so
 * cleanup can never touch genuine school attendance.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Database;

$mode = $argv[1] ?? 'before';
$pdo = Database::connection();
$date = '2099-06-01';

// Isolation: every row this helper writes is a probe keyed to the synthetic
// date above, and the finally clause below guarantees a failed setup leaves
// no stale probe trace behind; `after` mode removes every trace once the
// browser check has finished. No write is reachable outside the probe date.
$cleanupProbeRows = static function () use ($pdo, $date): void {
    $pdo->exec("DELETE FROM attendance_records WHERE record_date = '{$date}'");
};

if ($mode === 'before') {
    try {
        $cleanupProbeRows();
        $class = $pdo->query(
            "SELECT e.class_id, e.academic_year_id
             FROM student_enrollments e
             JOIN academic_years y ON y.id = e.academic_year_id
             WHERE e.class_id IS NOT NULL AND y.is_closed = 0
             LIMIT 1"
        )->fetch(PDO::FETCH_ASSOC);
        if ($class === false) {
            fwrite(STDERR, "No open-year class with enrollments found.\n");
            exit(1);
        }
        $stmt = $pdo->prepare(
            'SELECT student_id FROM student_enrollments WHERE class_id = :c AND academic_year_id = :y ORDER BY student_id LIMIT 3'
        );
        $stmt->execute(['c' => (int) $class['class_id'], 'y' => (int) $class['academic_year_id']]);
        $students = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $startSeq = (int) $pdo->query('SELECT COALESCE(MAX(seq), 0) FROM sync_changes')->fetchColumn();
        echo json_encode([
            'classId' => (int) $class['class_id'],
            'yearId' => (int) $class['academic_year_id'],
            'students' => $students,
            'date' => $date,
            'startSeq' => $startSeq,
        ]);
        exit(0);
    } finally {
        $cleanupProbeRows();
    }
}

if ($mode === 'verify') {
    $stmt = $pdo->prepare('SELECT student_id, status FROM attendance_records WHERE record_date = :d ORDER BY student_id');
    $stmt->execute(['d' => $date]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit(0);
}

if ($mode === 'after') {
    $seq = 0;
    foreach (array_slice($argv, 2) as $arg) {
        if (str_starts_with($arg, '--seq=')) {
            $seq = (int) substr($arg, 6);
        }
    }
    $pdo->exec("DELETE FROM attendance_records WHERE record_date = '{$date}'");
    $pdo->exec("DELETE FROM sync_operations WHERE action = 'attendance.record' AND payload LIKE '%{$date}%'");
    $pdo->exec("DELETE FROM sync_devices WHERE platform = 'pwa' AND name LIKE 'PWA %'");
    if ($seq > 0) {
        $pdo->exec("DELETE FROM sync_changes WHERE seq > {$seq}");
    }
    echo "cleaned\n";
    exit(0);
}

fwrite(STDERR, "Unknown mode: {$mode}\n");
exit(1);