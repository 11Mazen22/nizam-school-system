<?php

declare(strict_types=1);

/**
 * Nizam -- read-only production status.
 *
 *   php bin/production-status.php
 *
 * Prints the live schema version and the row counts of the records a school
 * actually recognises (classes, students, teachers, timetable slots, weekly
 * assessments). Used to answer "is this deployment really carrying the
 * school's data?" without opening the database to the network and without
 * touching a single row: every statement here is a SELECT.
 *
 * It reads the same generated config as the application, so in the container
 * it is run through packaging-online/entrypoint.sh with
 * NIZAM_MIGRATE_ON_START=0 -- that writes the least-privilege runtime config
 * and then hands over to this script.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Database;
use App\Services\MigrationService;

$pdo = Database::connection();
$driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
$migrationsDir = dirname(__DIR__) . '/database/' . ($driver === 'pgsql' ? 'migrations-pg' : 'migrations');

$counts = [
    'academic_years' => 'academic years',
    'grades' => 'grades',
    'classes' => 'classes',
    'subjects' => 'subjects',
    'teachers' => 'teachers',
    'students' => 'students (all statuses)',
    'student_enrollments' => 'enrollments',
    'timetables' => 'timetable slots',
    'assessment_schedules' => 'weekly assessment rows',
    'exam_scores' => 'exam scores',
    'attendance_records' => 'attendance records',
    'users' => 'user accounts',
];

printf("Driver: %s\n", $driver);
try {
    $version = (string) $pdo->query('SELECT MAX(migration) FROM migrations')->fetchColumn();
    $applied = count((new MigrationService())->getAppliedMigrations($pdo));
    printf("Schema: %d migrations applied, latest %s\n", $applied, $version !== '' ? $version : '(none)');
} catch (Throwable) {
    echo "Schema: no migrations table (fresh database)\n";
}

$year = null;
try {
    $year = $pdo->query(
        'SELECT label, is_active FROM academic_years ORDER BY is_active DESC, id DESC LIMIT 1'
    )->fetch();
} catch (Throwable) {
    // Reported by the counts below as zero rows.
}

if ($year !== false && $year !== null) {
    printf("Academic year: %s%s\n", (string) $year['label'], ((int) $year['is_active'] === 1 ? ' (active)' : ''));
}

echo "\n";
$width = max(array_map('strlen', array_values($counts)));
foreach ($counts as $table => $label) {
    try {
        $total = (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
        printf("  %-{$width}s : %d\n", $label, $total);
    } catch (Throwable) {
        printf("  %-{$width}s : (table missing)\n", $label);
    }
}

try {
    $quality = $pdo->query(
        "SELECT COUNT(DISTINCT s.id) AS students,
                COUNT(DISTINCT CASE WHEN s.gender IS NOT NULL THEN s.id END) AS genders,
                COUNT(DISTINCT CASE WHEN s.religion IS NOT NULL THEN s.id END) AS religions,
                COUNT(DISTINCT CASE WHEN s.second_language IS NOT NULL THEN s.id END) AS second_languages,
                COUNT(DISTINCT CASE WHEN s.date_of_birth IS NOT NULL THEN s.id END) AS birth_dates,
                COUNT(DISTINCT CASE WHEN sg.student_id IS NOT NULL THEN s.id END) AS guardian_links
         FROM students s
         JOIN student_enrollments e ON e.student_id = s.id AND e.status = 'active'
         JOIN academic_years ay ON ay.id = e.academic_year_id AND ay.is_active = 1
         LEFT JOIN student_guardians sg ON sg.student_id = s.id
         WHERE s.status = 'active'"
    )->fetch();
    if (is_array($quality)) {
        echo "\nSource-backed student fields (active year):\n";
        printf("  gender            : %d / %d\n", (int) $quality['genders'], (int) $quality['students']);
        printf("  religion          : %d / %d\n", (int) $quality['religions'], (int) $quality['students']);
        printf("  second language   : %d / %d\n", (int) $quality['second_languages'], (int) $quality['students']);
        printf("  birth date        : %d / %d\n", (int) $quality['birth_dates'], (int) $quality['students']);
        printf("  guardian linked   : %d / %d\n", (int) $quality['guardian_links'], (int) $quality['students']);
    }
} catch (Throwable) {
    // Older schemas can still use this read-only status command; the table
    // counts above remain useful until migration 032/036 is applied.
}

// The release gate that matters most before an application deploy: is the
// official package marked as loaded here, and does the class structure match
// the corrected school package? Every statement is a SELECT.
echo "\nOfficial data gate:\n";
$markerPath = dataPath() . '/storage/official-data-seed.json';
if (!is_file($markerPath)) {
    echo "  seed marker        : ABSENT (a boot would refuse to seed a populated database)\n";
} else {
    $marker = json_decode((string) file_get_contents($markerPath), true);
    if (is_array($marker)) {
        printf(
            "  seed marker        : present, version %s, year %s, seeded %s\n",
            (string) ($marker['official_data_version'] ?? '?'),
            (string) ($marker['academic_year'] ?? '?'),
            (string) ($marker['seeded_at'] ?? '?')
        );
    } else {
        echo "  seed marker        : present but unreadable\n";
    }
}

try {
    $sections = (int) $pdo->query("SELECT COUNT(*) FROM classes WHERE name LIKE 'C%'")->fetchColumn();
    $c12 = (int) $pdo->query("SELECT COUNT(*) FROM classes WHERE name = 'C12'")->fetchColumn();
    printf("  third-secondary    : %d section(s); class C12 %s\n", $sections, $c12 === 0 ? 'absent' : 'PRESENT');
    $pending = (int) $pdo->query(
        "SELECT COUNT(*) FROM student_enrollments e
           JOIN students s ON s.id = e.student_id
           JOIN academic_years ay ON ay.id = e.academic_year_id AND ay.is_active = 1
          WHERE e.status = 'active' AND e.class_id IS NULL"
    )->fetchColumn();
    printf("  learners w/o class : %d (source section with no school class)\n", $pending);
} catch (Throwable) {
    echo "  third-secondary    : (class structure not readable on this schema)\n";
}

// Shared-platform preflight. Read-only: schools, their population, and the
// privilege boundary that keeps a school administrator out of platform.*.
echo "\nTenant inventory:\n";
try {
    $schools = $pdo->query('SELECT id, name, slug, status FROM schools ORDER BY id')->fetchAll();
    if ($schools === []) {
        echo "  schools            : none (isolated single-school install or unprovisioned)\n";
    }
    foreach ($schools as $school) {
        $counts = [];
        foreach (['students', 'teachers', 'classes', 'users'] as $table) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE school_id = ?');
            $stmt->execute([(int) $school['id']]);
            $counts[] = $table . ' ' . (int) $stmt->fetchColumn();
        }
        printf(
            "  school #%d        : %s (%s), %s, %s\n",
            (int) $school['id'],
            (string) $school['name'],
            (string) $school['slug'],
            (string) $school['status'],
            implode(', ', $counts)
        );
    }
    $platformAdmins = (int) $pdo->query(
        "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
          WHERE r.code = 'platform_admin' AND u.is_platform_admin = 1 AND u.school_id IS NULL"
    )->fetchColumn();
    printf("  platform operators : %d (school_id NULL)\n", $platformAdmins);
    $leaks = (int) $pdo->query(
        "SELECT COUNT(*) FROM role_permissions rp
           JOIN roles r ON r.id = rp.role_id
           JOIN permissions p ON p.id = rp.permission_id
          WHERE p.code LIKE 'platform.%' AND r.code <> 'platform_admin'"
    )->fetchColumn();
    printf("  platform grants    : %d outside platform_admin %s\n", $leaks, $leaks === 0 ? '(clean)' : '(LEAK)');
} catch (Throwable) {
    echo "  schools            : (migration 116 not applied)\n";
}
