<?php

declare(strict_types=1);

/**
 * Sync engine PG twin acceptance (migration 121, PostgreSQL ledger).
 *
 * Run against a disposable Postgres that has the full migrations-pg ledger
 * applied, e.g.:
 *   docker run -d --name nizam-pg-test -e POSTGRES_PASSWORD=test \
 *       -e POSTGRES_DB=nizam -p 55433:5432 postgres:16
 *   php -r '... MigrationService::run($pdo, "database/migrations-pg") ...'
 *   php tests/sync-engine-pg.php [--port=55433]
 *
 * Verifies capture triggers, tenant resolution, payload minimization,
 * tombstones, RLS and the least-privilege nizam_app write path. All probe
 * writes happen inside a rolled-back transaction.
 */

$port = '55433';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--port=')) {
        $port = substr($arg, 7);
    }
}

$pdo = new PDO("pgsql:host=127.0.0.1;port={$port};dbname=nizam", 'postgres', 'test', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$ok = 0;
$fail = 0;
function check(bool $c, string $label, string $detail = ''): void
{
    global $ok, $fail;
    if ($c) {
        $ok++;
        echo "  ok    $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label" . ($detail !== '' ? " -- $detail" : '') . "\n";
    }
}
function ins(PDO $pdo, string $sql, array $params): int
{
    $stmt = $pdo->prepare($sql . ' RETURNING id');
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

echo "Sync engine PG acceptance\n" . str_repeat('=', 60) . "\n";

$triggers = (int) $pdo->query("SELECT COUNT(*) FROM pg_trigger WHERE tgname LIKE 'sync_capture_%' AND NOT tgisinternal")->fetchColumn();
check($triggers === 13, '13 capture triggers exist', "found $triggers");
$rls = (int) $pdo->query("SELECT COUNT(*) FROM pg_tables WHERE tablename IN ('sync_devices','sync_changes','sync_operations') AND rowsecurity")->fetchColumn();
check($rls === 3, 'RLS enabled on all three sync tables');
$grants = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.role_table_grants WHERE grantee = 'nizam_app' AND table_name IN ('sync_devices','sync_changes','sync_operations')")->fetchColumn();
check($grants >= 12, 'nizam_app has full DML grants', "grants=$grants");

$pdo->beginTransaction();
try {
    $school = ins($pdo, "INSERT INTO schools (name, name_ar, slug) VALUES ('Sync Probe School', 'مدرسة الاختبار', 'sync-probe')", []);
    $role = ins($pdo, "INSERT INTO roles (code, name_en, name_ar) VALUES ('probe_role', 'Probe', 'اختبار')", []);
    $user = ins($pdo, "INSERT INTO users (username, password_hash, full_name, role_id, school_id, activated_at) VALUES ('probe', 'x', 'Probe User', :r, :s, CURRENT_TIMESTAMP)", ['r' => $role, 's' => $school]);
    $year = ins($pdo, "INSERT INTO academic_years (label, start_date, end_date, school_id) VALUES ('2099', '2099-01-01', '2099-12-31', :s)", ['s' => $school]);
    $grade = ins($pdo, "INSERT INTO grades (name_en, name_ar, sort_order, school_id) VALUES ('G1', 'أول', 1, :s)", ['s' => $school]);
    $class = ins($pdo, "INSERT INTO classes (grade_id, academic_year_id, name, school_id) VALUES (:g, :y, 'A', :s)", ['g' => $grade, 'y' => $year, 's' => $school]);
    ins($pdo, "INSERT INTO subjects (code, name_en, name_ar, school_id) VALUES ('PRB', 'Probe', 'اختبار', :s)", ['s' => $school]);
    $student = ins($pdo, "INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, national_id, phone, school_id) VALUES ('PRB-1', 'Probe Student', 'm', '2080-01-01', 'muslim', '99999999999999', '01000000000', :s)", ['s' => $school]);
    ins($pdo, "INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date) VALUES (:st, :y, :g, :c, '2099-01-01')", ['st' => $student, 'y' => $year, 'g' => $grade, 'c' => $class]);

    $before = (int) $pdo->query('SELECT COALESCE(MAX(seq),0) FROM sync_changes')->fetchColumn();
    check($before >= 4, 'Fixture writes were captured', "before=$before");

    $att = ins($pdo, "INSERT INTO attendance_records (academic_year_id, class_id, student_id, record_date, status, notes) VALUES (:y, :c, :st, '2099-02-01', 'present', 'pg probe')", ['y' => $year, 'c' => $class, 'st' => $student]);
    $pdo->exec("UPDATE attendance_records SET status = 'late' WHERE id = $att");
    $pdo->exec("DELETE FROM attendance_records WHERE id = $att");
    $pdo->exec("UPDATE students SET full_name = 'Probe Student Renamed' WHERE id = $student");
    ins($pdo, "INSERT INTO notifications (user_id, title_en, title_ar, body_en, body_ar) VALUES (:u, 't', 't', 'b', 'b')", ['u' => $user]);

    $rows = $pdo->query("SELECT seq, school_id, entity_type, entity_id, op, payload FROM sync_changes WHERE seq > $before ORDER BY seq")->fetchAll();
    check(count($rows) === 5, 'Five probe changes captured', 'got ' . count($rows));
    foreach ($rows as $r) {
        check((int) $r['school_id'] === $school, "Tenant resolved for {$r['entity_type']} {$r['op']}");
    }
    $studentRow = null;
    $deleteRow = null;
    foreach ($rows as $r) {
        if ($r['entity_type'] === 'students') {
            $studentRow = json_decode($r['payload'], true);
        }
        if ($r['op'] === 'delete') {
            $deleteRow = json_decode($r['payload'], true);
        }
    }
    check($studentRow !== null && !isset($studentRow['national_id']) && !isset($studentRow['phone']) && !isset($studentRow['date_of_birth']) && !isset($studentRow['religion']) && !isset($studentRow['gender']), 'PG student payload minimized');
    check(($studentRow['full_name'] ?? '') === 'Probe Student Renamed', 'PG payload carries the updated row');
    check($deleteRow !== null && array_keys($deleteRow) === ['id'], 'PG delete is a tombstone');

    // The runtime role is least-privilege nizam_app: the trigger's INSERT
    // into sync_changes must pass RLS and grants without superuser help.
    $pdo->exec('SET LOCAL ROLE nizam_app');
    $pdo->exec("INSERT INTO subjects (code, name_en, name_ar, school_id) VALUES ('RLSP', 'R', 'ر', $school)");
    $n = (int) $pdo->query("SELECT COUNT(*) FROM sync_changes WHERE school_id = $school AND entity_type = 'subjects' AND payload->>'code' = 'RLSP'")->fetchColumn();
    check($n === 1, 'nizam_app trigger write passes RLS');
    $pdo->exec("INSERT INTO sync_devices (user_id, device_uid, name, platform) VALUES ($user, '00000000-0000-4000-8000-000000000001', 'probe', 'pwa')");
    check(true, 'nizam_app can insert sync_devices');
    $pdo->exec('RESET ROLE');
} finally {
    $pdo->rollBack();
}
$left = (int) $pdo->query('SELECT COUNT(*) FROM sync_changes')->fetchColumn();
check($left === 0, 'Probe rolled back cleanly', "left=$left");

echo str_repeat('=', 60) . "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);