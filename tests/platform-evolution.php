<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

putenv('NIZAM_MULTI_SCHOOL=1');
require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\GuardianRepository;
use App\Repositories\StudentRepository;
use App\Repositories\TeacherIntelligenceRepository;
use App\Repositories\TeacherRepository;
use App\Services\ModuleManager;
use App\Services\PlatformService;
use App\Services\SettingsService;
use App\Services\TeacherInsightService;
use App\Services\TenantContext;

/**
 * Platform evolution checks: tenant isolation, per-school modules, school
 * provisioning, teacher attention evidence and private follow-up.
 *
 * The teacher-intelligence and guardian cases run inside a transaction that is
 * always rolled back, so the school's real records are untouched. The
 * provisioning case must commit (PlatformService owns its transaction), so it
 * registers one uniquely named QA school and removes every row it created at
 * the end, including on failure.
 */
$pdo = Database::connection();
if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
    throw new RuntimeException('This integration fixture requires MySQL/MariaDB');
}

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new LogicException('FAIL: ' . $message);
    }
};

$throws = static function (callable $fn, string $expectedClass, string $message) use ($check): void {
    try {
        $fn();
    } catch (Throwable $e) {
        $check($e instanceof $expectedClass, $message . ' (got ' . $e::class . ': ' . $e->getMessage() . ')');

        return;
    }
    throw new LogicException('FAIL: ' . $message . ' (no exception thrown)');
};

TenantContext::reset();
$activeYearId = (int) $pdo->query('SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1')->fetchColumn();
$check($activeYearId > 0, 'An active academic year is required');

// =====================================================================
// 1. Teacher educational intelligence and private follow-up
// =====================================================================
$pdo->beginTransaction();
try {
    $teacherId = (int) $pdo->query(
        "SELECT t.id FROM teachers t
         JOIN teacher_assignments ta ON ta.teacher_id = t.id AND ta.status = 'active'
         WHERE t.school_id = 1 AND t.status = 'active'
         GROUP BY t.id ORDER BY COUNT(*) DESC, t.id ASC LIMIT 1"
    )->fetchColumn();
    $check($teacherId > 0, 'A teacher with active assignments is required');

    $intel = new TeacherIntelligenceRepository();
    $roster = $intel->roster($teacherId, $activeYearId);
    $check(count($roster) >= 3, 'The chosen teacher needs at least three learners');

    $assignment = $intel->assignments($teacherId, $activeYearId)[0] ?? null;
    $check($assignment !== null, 'The chosen teacher needs an active assignment');

    $classId = (int) $assignment['class_id'];
    $subjectId = (int) $assignment['subject_id'];

    $chosen = array_slice($roster, 0, 3);
    $studentIds = array_map(static fn (array $r): int => (int) $r['student_id'], $chosen);

    $insertAssessment = $pdo->prepare(
        'INSERT INTO assessments (academic_year_id, class_id, subject_id, teacher_id, assessment_type,
                                  title, assessment_date, max_score, created_by)
         VALUES (:year, :class, :subject, :teacher, \'weekly\', :title, :date, 100, 1)'
    );
    $insertScore = $pdo->prepare(
        'INSERT INTO assessment_scores (assessment_id, student_id, status, score)
         VALUES (:assessment, :student, \'scored\', :score)'
    );

    // Learner 1: three low marks -> needs attention with the exact evidence.
    // Learner 2: three high marks -> excellent.
    // Learner 3: four marks falling from 80 to 30 -> declining.
    $plans = [
        $studentIds[0] => [30, 35, 40],
        $studentIds[1] => [90, 92, 94],
        $studentIds[2] => [80, 60, 40, 30],
    ];
    $slot = 0;
    foreach ($plans as $studentId => $scores) {
        foreach ($scores as $index => $score) {
            // The school's uq_assessment_slot is (year, class, subject, type,
            // date), so each synthetic assessment needs its own day.
            $slot++;
            $insertAssessment->execute([
                'year' => $activeYearId,
                'class' => $classId,
                'subject' => $subjectId,
                'teacher' => $teacherId,
                'title' => 'QA insight check ' . $studentId . '-' . $index,
                'date' => date('Y-m-d', strtotime('-' . (40 - $slot) . ' days')),
            ]);
            $insertScore->execute([
                'assessment' => (int) $pdo->lastInsertId(),
                'student' => $studentId,
                'score' => $score,
            ]);
        }
    }

    $service = new TeacherInsightService();
    $insights = $service->forTeacher($teacherId, $activeYearId);
    $check(count($insights['students']) === count($roster), 'Every enrolled learner must be evaluated');
    $check($insights['summary']['learners'] === count($roster), 'The summary must count every learner');

    $byStudent = [];
    foreach ($insights['students'] as $row) {
        $byStudent[(int) $row['student_id']] = $row;
    }
    $sum = 0;
    foreach (['needs_attention', 'monitor', 'improving', 'excellent', 'on_track'] as $statusKey) {
        $sum += (int) $insights['summary'][$statusKey];
    }
    $check($sum === count($roster), 'The status summary must add up to the roster size');

    $low = $byStudent[$studentIds[0]];
    $check($low['status'] === TeacherInsightService::STATUS_NEEDS_ATTENTION, 'Three low marks must flag a learner');
    $check($low['recent_average'] === 35.0, 'Recent average must be the mean of the last three marks (got ' . var_export($low['recent_average'], true) . ')');
    $check($low['scored_count'] === 3, 'The scored count must come from the records');
    $lowCodes = array_column($low['reasons'], 'code');
    $check(in_array('reason_low_recent', $lowCodes, true), 'A low recent average must carry its reason code');
    $lowReason = null;
    foreach ($low['reasons'] as $reason) {
        if ($reason['code'] === 'reason_low_recent') {
            $lowReason = $reason;
        }
    }
    $check($lowReason !== null && $lowReason['params']['avg'] === 35.0 && $lowReason['params']['count'] === 3,
        'The reason must expose the numbers it was computed from');

    $high = $byStudent[$studentIds[1]];
    $check($high['status'] === TeacherInsightService::STATUS_EXCELLENT, 'Three high marks with no missing work must be excellent');
    $check($high['recent_average'] === 92.0, 'Excellent average must be correct');

    $declining = $byStudent[$studentIds[2]];
    $check($declining['status'] === TeacherInsightService::STATUS_NEEDS_ATTENTION, 'A sustained decline must flag a learner');
    $check($declining['change'] !== null && $declining['change'] < 0, 'A decline must report a negative change');
    $decliningCodes = array_column($declining['reasons'], 'code');
    $check(in_array('reason_declining', $decliningCodes, true), 'A decline must carry its reason code');
    $check(in_array('action_review_recent', $declining['actions'], true), 'A decline must suggest reviewing recent work');

    // Evidence must be reproducible outside the service.
    $recentRows = $pdo->prepare(
        "SELECT sc.score, a.max_score FROM assessment_scores sc
         JOIN assessments a ON a.id = sc.assessment_id
         WHERE sc.student_id = :student AND a.class_id = :class AND a.subject_id = :subject
           AND a.status <> 'cancelled' AND sc.status = 'scored'
         ORDER BY a.assessment_date DESC, a.id DESC LIMIT 3"
    );
    $recentRows->execute(['student' => $studentIds[0], 'class' => $classId, 'subject' => $subjectId]);
    $manual = array_map(static fn (array $r): float => round(((float) $r['score'] / (float) $r['max_score']) * 100, 1), $recentRows->fetchAll());
    $check(abs((array_sum($manual) / count($manual)) - (float) $low['recent_average']) < 0.05,
        'The shown average must match the stored assessment rows');

    // A learner in none of this teacher's classes must not be reachable.
    $outside = (int) $pdo->query(
        'SELECT s.id FROM students s WHERE s.school_id = 1 AND s.status = \'active\'
         AND s.id NOT IN (' . implode(',', array_map('intval', $studentIds)) . ')
         AND NOT EXISTS (SELECT 1 FROM student_enrollments e WHERE e.student_id = s.id AND e.class_id = ' . $classId . ')
         LIMIT 1'
    )->fetchColumn();
    $check($outside > 0, 'A learner outside the class is required');
    $check($service->studentInsight($teacherId, $outside, $activeYearId) === null,
        'A teacher must not open a learner outside their classes');

    // Private observation + follow-up, inside the transaction.
    $observationId = $service->recordObservation($teacherId, $studentIds[0], $activeYearId, [
        'category' => 'academic',
        'observation' => 'QA: reviewed the last three assessments and agreed a re-teaching session.',
        'action_taken' => 'QA: short re-teaching session scheduled.',
        'follow_up_on' => date('Y-m-d', strtotime('+7 days')),
    ], 1);
    $check($observationId > 0, 'A teacher observation was not stored');
    $saved = $pdo->query("SELECT * FROM teacher_observations WHERE id = {$observationId}")->fetch();
    $check((int) $saved['school_id'] === 1 && (int) $saved['student_id'] === $studentIds[0],
        'The observation must be tenant-scoped and linked to the learner');

    $otherTeacher = (int) $pdo->query('SELECT id FROM teachers WHERE id <> ' . $teacherId . ' LIMIT 1')->fetchColumn();
    $throws(
        static fn () => $service->updateFollowUp($observationId, $otherTeacher, 'QA', 'closed', null),
        RuntimeException::class,
        'Another teacher must not close this observation'
    );
    $service->updateFollowUp($observationId, $teacherId, 'QA: improved on the next quiz.', 'closed', null);
    $closed = $pdo->query("SELECT status, outcome FROM teacher_observations WHERE id = {$observationId}")->fetch();
    $check($closed['status'] === 'closed' && str_contains((string) $closed['outcome'], 'improved'),
        'The follow-up outcome was not stored');
    $check($service->observationsFor($studentIds[0], $activeYearId) !== [], 'The observation timeline must read back');

    // Guardian relationship scope: only linked, verified children.
    $guardianId = (int) Database::insert($pdo,
        'INSERT INTO guardians (school_id, full_name, phone, created_at, updated_at) VALUES (1, :name, :phone, NOW(), NOW())',
        ['name' => 'QA Guardian', 'phone' => '0000000000']
    );
    $otherGuardianId = (int) Database::insert($pdo,
        'INSERT INTO guardians (school_id, full_name, phone, created_at, updated_at) VALUES (1, :name, :phone, NOW(), NOW())',
        ['name' => 'QA Other Guardian', 'phone' => '0000000001']
    );
    $link = $pdo->prepare(
        'INSERT INTO student_guardians (student_id, guardian_id, relationship, verified_at, created_at)
         VALUES (:student, :guardian, \'father\', NOW(), NOW())'
    );
    $link->execute(['student' => $studentIds[0], 'guardian' => $guardianId]);
    $link->execute(['student' => $studentIds[1], 'guardian' => $guardianId]);
    $link->execute(['student' => $studentIds[0], 'guardian' => $otherGuardianId]);

    $guardians = new GuardianRepository();
    $mine = $guardians->getStudentsForGuardian($guardianId, true);
    $theirs = $guardians->getStudentsForGuardian($otherGuardianId, true);
    $check(count($mine) === 2, 'A guardian must see exactly their linked children');
    $check(count($theirs) === 1 && (int) $theirs[0]['id'] === $studentIds[0],
        'A guardian must not see another family\'s child');

    echo "PASS: teacher attention statuses, evidence numbers, class boundary, private observation + follow-up, guardian child scope\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    TenantContext::reset();
}

// =====================================================================
// 2. Platform provisioning, per-school modules and tenant isolation
// =====================================================================
$platform = new PlatformService();
$run = date('YmdHis') . '-' . random_int(1000, 9999);
$slug = 'qa-evo-' . $run;
$username = 'qa_evo_' . str_replace('-', '_', $run);
$schoolId = 0;
$schoolIds = [];
$before = (int) $pdo->query('SELECT COUNT(*) FROM schools')->fetchColumn();

try {
    $result = $platform->provision([
        'name' => 'QA Evolution School',
        'name_ar' => 'مدرسة اختبار التطوير',
        'slug' => $slug,
        'default_locale' => 'ar',
        'admin_full_name' => 'QA Platform Admin',
        'admin_username' => $username,
        'admin_email' => '',
    ], null);
    $schoolId = (int) $result['school_id'];
    $schoolIds[] = $schoolId;
    $adminId = (int) $result['admin_id'];

    $school = $platform->find($schoolId);
    $check($school !== null && $school['status'] === 'active' && $school['provisioned_at'] !== null,
        'A provisioned school must be active and stamped');
    $admin = $pdo->query("SELECT school_id, is_platform_admin, is_active, activated_at FROM users WHERE id = {$adminId}")->fetch();
    $check((int) $admin['school_id'] === $schoolId && (int) $admin['is_platform_admin'] === 0,
        'The first administrator must belong to the new school, not to the platform');
    $check($admin['activated_at'] === null, 'The first administrator starts pending activation');
    $check(($result['code'] ?? '') !== '' && str_starts_with((string) $result['code'], 'NZA-'),
        'Provisioning returns a one-time activation code, not a password');
    $moduleCount = (int) $pdo->query("SELECT COUNT(*) FROM school_modules WHERE school_id = {$schoolId}")->fetchColumn();
    $catalogCount = (int) $pdo->query('SELECT COUNT(*) FROM installed_modules')->fetchColumn();
    $check($moduleCount === $catalogCount, 'Every catalog module must be seeded for the new school');
    $settingCount = (int) $pdo->query("SELECT COUNT(*) FROM settings WHERE school_id = {$schoolId}")->fetchColumn();
    $check($settingCount > 0, 'The new school must inherit the installation defaults');

    $countAfter = (int) $pdo->query('SELECT COUNT(*) FROM schools')->fetchColumn();
    $check($countAfter === $before + 1, 'Provisioning must add exactly one school');

    $throws(
        static fn () => $platform->provision([
            'name' => 'Duplicate', 'name_ar' => 'مكرر', 'slug' => $slug,
            'admin_full_name' => 'Dup', 'admin_username' => 'dup_' . $run,
        ], null),
        InvalidArgumentException::class,
        'A duplicate slug must be refused'
    );
    $check((int) $pdo->query('SELECT COUNT(*) FROM schools')->fetchColumn() === $before + 1,
        'A refused duplicate must not leave a school behind');
    $throws(
        static fn () => $platform->provision([
            'name' => 'Duplicate admin', 'name_ar' => 'مكرر', 'slug' => 'qa-evo-dup-' . $run,
            'admin_full_name' => 'Dup', 'admin_username' => $username,
        ], null),
        InvalidArgumentException::class,
        'A duplicate administrator username must be refused'
    );
    $check((int) $pdo->query('SELECT COUNT(*) FROM schools')->fetchColumn() === $before + 1,
        'A refused provisioning must roll back completely');

    // Per-school module activation and dependency enforcement.
    TenantContext::set($schoolId);
    ModuleManager::resetCache();
    $modules = ModuleManager::forSchool($schoolId);
    $check($modules->isEnabled('analytics'), 'The new school inherits the catalog state');
    $disable = $modules->setEnabled('transport', false);
    $check($disable['success'] === true, 'A leaf module must be disableable per school');
    $check($modules->isEnabled('transport') === false, 'The disabled module must report disabled');
    TenantContext::set(1);
    ModuleManager::resetCache();
    $check((new ModuleManager())->isEnabled('transport') === true,
        'Disabling a module for school B must not disable it for school A');
    $core = ModuleManager::forSchool($schoolId)->setEnabled('academics', false);
    $check($core['success'] === false && $core['error'] === 'core_module',
        'A core module must not be disabled');

    // Dependency enforcement, exercised against an explicit override: a school
    // whose academics row was switched off must not be able to enable a module
    // that depends on it.
    $pdo->prepare("UPDATE school_modules SET is_enabled = 0 WHERE school_id = :s AND module_key IN ('academics','attendance')")
        ->execute(['s' => $schoolId]);
    ModuleManager::resetCache();
    $blocked = ModuleManager::forSchool($schoolId)->setEnabled('attendance', true);
    $check($blocked['success'] === false && $blocked['error'] === 'missing_dependency:academics',
        'A module must not be enabled without its prerequisite (got ' . var_export($blocked, true) . ')');

    // Per-school settings do not leak.
    TenantContext::set($schoolId);
    SettingsService::set('school.name', 'QA Evolution School', 'string');
    $check(SettingsService::get('school.name') === 'QA Evolution School', 'The school setting must persist');
    TenantContext::set(1);
    $check(SettingsService::get('school.name') !== 'QA Evolution School',
        'A school setting must not overwrite the installation setting');

    // A tenant id from another school is not readable.
    $pdo->prepare(
        'INSERT INTO students (school_id, student_code, full_name, status, created_at, updated_at)
         VALUES (:school, :code, :name, \'active\', NOW(), NOW())'
    )->execute(['school' => $schoolId, 'code' => 'QA' . substr($run, -8), 'name' => 'QA Tenant Student']);
    $qaStudentId = (int) $pdo->lastInsertId();

    TenantContext::set($schoolId);
    $check((new StudentRepository())->find($qaStudentId) !== null, 'The owning school must read its learner');
    TenantContext::set(1);
    $check((new StudentRepository())->find($qaStudentId) === null, 'School A must not read school B\'s learner');

    $platform->update($schoolId, [
        'name' => 'QA Evolution School (renamed)',
        'name_ar' => 'مدرسة اختبار التطوير',
        'slug' => $slug,
        'default_locale' => 'en',
    ], null);
    $renamed = $platform->find($schoolId);
    $check($renamed['name'] === 'QA Evolution School (renamed)' && $renamed['default_locale'] === 'en',
        'A school identity edit must persist');

    // Suspension blocks the school without disabling accounts permanently.
    $platform->setStatus($schoolId, 'suspended', null);
    $check($platform->find($schoolId)['status'] === 'suspended', 'Suspension must be recorded');
    $check((int) $pdo->query("SELECT is_active FROM users WHERE id = {$adminId}")->fetchColumn() === 1,
        'Suspension must not mass-disable accounts');
    $platform->setStatus($schoolId, 'active', null);
    $check($platform->find($schoolId)['status'] === 'active', 'Reactivation must be recorded');

    $platformRole = $pdo->query(
        "SELECT COUNT(*) FROM role_permissions rp
         JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
         WHERE r.code = 'platform_admin'"
    )->fetchColumn();
    $check((int) $platformRole === 2, 'The platform role must hold exactly the platform permissions');
    $studentPerm = $pdo->query(
        "SELECT COUNT(*) FROM role_permissions rp
         JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
         WHERE r.code = 'platform_admin' AND p.module IN ('students','finance','exams')"
    )->fetchColumn();
    $check((int) $studentPerm === 0, 'The platform role must not hold student/finance/exam permissions');

    echo "PASS: school provisioning atomicity, per-school modules + dependency guard, settings isolation, tenant-scoped reads, status lifecycle, platform role boundary\n";
} finally {
    TenantContext::reset();
    ModuleManager::resetCache();

    foreach ($schoolIds as $id) {
        $pdo->prepare('DELETE FROM teacher_observations WHERE school_id = :s')->execute(['s' => $id]);
        $pdo->prepare('DELETE FROM platform_audit_events WHERE school_id = :s')->execute(['s' => $id]);
        $pdo->prepare('DELETE FROM students WHERE school_id = :s')->execute(['s' => $id]);
        $pdo->prepare('DELETE FROM users WHERE school_id = :s')->execute(['s' => $id]);
        $pdo->prepare('DELETE FROM school_modules WHERE school_id = :s')->execute(['s' => $id]);
        $pdo->prepare('DELETE FROM settings WHERE school_id = :s')->execute(['s' => $id]);
        $pdo->prepare('DELETE FROM schools WHERE id = :s')->execute(['s' => $id]);
    }
    if ($schoolIds !== []) {
        // A failed provisioning leaves no school id; a successful one is gone.
        $left = (int) $pdo->query('SELECT COUNT(*) FROM schools WHERE slug LIKE \'qa-evo-%\'')->fetchColumn();
        if ($left !== 0) {
            fwrite(STDERR, "WARNING: {$left} QA school row(s) could not be removed.\n");
        }
    }
}
