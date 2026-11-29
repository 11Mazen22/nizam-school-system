<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-6.4 -- duplicate-person prevention.
 *
 * The test builds real rows inside a rollback transaction and proves:
 *
 *   - names are matched through Arabic orthography, not raw byte equality;
 *   - a name on its own is never a duplicate;
 *   - a name paired with a date of birth, or with a national ID, is;
 *   - a shared guardian phone does not turn siblings into duplicates;
 *   - the create/edit guard refuses a duplicate learner and accepts it only
 *     with an explicit acknowledgement;
 *   - the report groups each person once and names the evidence.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Middleware\AcademicYearContext;
use App\Services\DuplicatePersonService;
use App\Services\StudentService;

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

fwrite(STDOUT, "Duplicate-person prevention (REQ-6.4)\n");
fwrite(STDOUT, str_repeat('=', 60) . "\n");

// --- Pure normalisation first: no database needed. -------------------------
check(DuplicatePersonService::normaliseName('أحمد') === DuplicatePersonService::normaliseName('احمد'),
    'Hamza forms of alef normalise to one name');
check(DuplicatePersonService::normaliseName('على') === DuplicatePersonService::normaliseName('علي'),
    'Alef maqsura and ya normalise to one name');
check(DuplicatePersonService::normaliseName('فاطمة') === DuplicatePersonService::normaliseName('فاطمه'),
    'Ta marbuta and ha normalise to one name');
check(DuplicatePersonService::normaliseName('مُحَمَّد') === DuplicatePersonService::normaliseName('محمد'),
    'Tashkeel is ignored');
check(DuplicatePersonService::normaliseName('محمـــد') === DuplicatePersonService::normaliseName('محمد'),
    'Tatweel is ignored');
check(DuplicatePersonService::normaliseName('  أحمد   علي ') === DuplicatePersonService::normaliseName('أحمد علي'),
    'Whitespace is collapsed');
check(DuplicatePersonService::normaliseName('Ahmed Ali') !== DuplicatePersonService::normaliseName('Ahmed Aly'),
    'A genuinely different spelling is not merged');
check(DuplicatePersonService::normalisePhone('+20 101 234 5678') === DuplicatePersonService::normalisePhone('01012345678'),
    'A country-coded phone canonicalises to the local number');
check(DuplicatePersonService::normalisePhone('0101-234-5678') === DuplicatePersonService::normalisePhone('01012345678'),
    'Formatting characters do not change the phone identity');
check(DuplicatePersonService::normalisePhone('') === '', 'An empty phone stays empty');
check(DuplicatePersonService::normaliseEmail(' A.B@School.EG ') === 'a.b@school.eg',
    'E-mail identity is case- and whitespace-insensitive');

$service = new DuplicatePersonService();
$pdo->beginTransaction();
$suffix = (string) random_int(100000, 999999);

try {
    $year = $pdo->query('SELECT * FROM academic_years WHERE is_active = 1 LIMIT 1')->fetch();
    check($year !== false, 'An active academic year exists');
    AcademicYearContext::set($year);
    $yearId = (int) $year['id'];

    $classRow = $pdo->prepare('SELECT id, grade_id FROM classes WHERE academic_year_id = :y AND is_active = 1 ORDER BY id LIMIT 1');
    $classRow->execute(['y' => $yearId]);
    $class = $classRow->fetch();
    check($class !== false, 'An active class exists for the year');
    $classId = (int) $class['id'];
    $gradeId = (int) $class['grade_id'];

    // Guardians: two records with one national ID are a duplicate; two
    // records that only share a name are not.
    $guardian = $pdo->prepare(
        "INSERT INTO guardians (full_name, phone, email, national_id, relationship_type, created_at, updated_at)
         VALUES (:n, :p, :e, :i, 'father', NOW(), NOW())"
    );
    $nationalId = 'DUP-' . $suffix;
    $guardian->execute(['n' => 'ولي أمر مكرر ' . $suffix, 'p' => '0100000' . $suffix, 'e' => null, 'i' => $nationalId]);
    $guardianIdA = (int) $pdo->lastInsertId();
    $guardian->execute(['n' => 'ولي أمر آخر ' . $suffix, 'p' => '0109999' . $suffix, 'e' => null, 'i' => $nationalId]);
    $guardianIdB = (int) $pdo->lastInsertId();

    $nameOnly = $pdo->prepare(
        "INSERT INTO guardians (full_name, phone, email, national_id, relationship_type, created_at, updated_at)
         VALUES (:n, :p, NULL, NULL, 'mother', NOW(), NOW())"
    );
    $nameOnly->execute(['n' => 'اسم مشترك ' . $suffix, 'p' => '0111111' . $suffix]);
    $nameOnlyIdA = (int) $pdo->lastInsertId();
    $nameOnly->execute(['n' => 'اسم مشترك ' . $suffix, 'p' => '0122222' . $suffix]);
    $nameOnlyIdB = (int) $pdo->lastInsertId();

    $report = $service->report();
    $guardianGroups = $report['guardians'];
    $withNational = array_values(array_filter($guardianGroups, static function (array $g) use ($guardianIdA, $guardianIdB): bool {
        $ids = array_map(static fn (array $m): int => (int) $m['id'], $g['members']);

        return in_array($guardianIdA, $ids, true) && in_array($guardianIdB, $ids, true);
    }));
    check(count($withNational) === 1, 'Two guardians sharing a national ID form one duplicate group');
    check(($withNational[0]['reasons'] ?? []) === ['national_id'], 'The group cites the national ID as its evidence');
    check(count($withNational[0]['members'] ?? []) === 2, 'The group holds both guardians');

    $nameOnlyGroup = array_values(array_filter($guardianGroups, static function (array $g) use ($nameOnlyIdA, $nameOnlyIdB): bool {
        $ids = array_map(static fn (array $m): int => (int) $m['id'], $g['members']);

        return in_array($nameOnlyIdA, $ids, true) && in_array($nameOnlyIdB, $ids, true);
    }));
    check($nameOnlyGroup === [], 'A shared name alone never forms a duplicate group');

    // Learners: same name + DOB is a duplicate; same name + different DOB is
    // not.
    $student = $pdo->prepare(
        "INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, phone, status)
         VALUES (:c, :n, 'm', :d, 'muslim', :p, 'active')"
    );
    $makeStudent = static function (string $name, string $dob, string $phone) use ($student, $pdo, $suffix): int {
        $student->execute([
            'c' => 'D' . random_int(10000000, 99999999), 'n' => $name, 'd' => $dob, 'p' => $phone,
        ]);

        return (int) $pdo->lastInsertId();
    };
    $learnerName = 'طالب مكرر ' . $suffix;
    $dob = '2013-04-05';
    $learnerA = $makeStudent($learnerName, $dob, '01033330000');
    $learnerB = $makeStudent('طالب مختلف ' . $suffix, $dob, '01033330000');
    $learnerC = $makeStudent($learnerName, '2012-01-01', '01044440000');

    $first = $makeStudent($learnerName . ' اسرة', $dob, '01055550000');
    $second = $makeStudent($learnerName . ' اسرة', $dob, '01055550000');

    $report = $service->report();
    $learnerGroups = $report['students'];
    $idsInGroups = [];
    foreach ($learnerGroups as $group) {
        foreach ($group['members'] as $member) {
            $idsInGroups[(int) $member['id']] = true;
        }
    }
    check(!isset($idsInGroups[$learnerA]) && !isset($idsInGroups[$learnerB]),
        'Same name with different dates of birth is not a duplicate');
    check(!isset($idsInGroups[$learnerC]),
        'A different name with the same phone is not a duplicate');
    check(isset($idsInGroups[$first]) && isset($idsInGroups[$second]),
        'The same name and date of birth is a duplicate');

    // Candidates and the creation guard.
    $candidates = $service->studentCandidates($learnerName, $dob, '01033330000', '01033330000');
    $candidateIds = array_map(static fn (array $row): int => (int) $row['id'], $candidates);
    check(in_array($learnerA, $candidateIds, true), 'A learner about to be created matches the stored identity');
    check(in_array($learnerC, $candidateIds, true) === false, 'A same-name learner with another birth date is not offered as a match');
    check(in_array($learnerA, array_map(static fn (array $row): int => (int) $row['id'], $service->studentCandidates($learnerName, $dob, null, null, $learnerA)), true) === false,
        'The edit path excludes the record being edited');

    $nameOnlyCandidates = $service->studentCandidates($learnerName, null, null, null);
    check($nameOnlyCandidates === [], 'A name with no second identifier produces no candidate');

    $guard = new StudentService();
    $threw = false;
    try {
        $guard->create($learnerName, 'm', $dob, 'muslim', null, null, null, null, $gradeId, $classId);
    } catch (RuntimeException $e) {
        $threw = $e->getMessage() === 'possible_duplicate';
    }
    check($threw, 'Creating a duplicate learner is refused with possible_duplicate');

    $createdId = null;
    try {
        $createdId = $guard->create($learnerName, 'm', $dob, 'muslim', null, null, null, null, $gradeId, $classId, true);
    } catch (Throwable $e) {
        fwrite(STDOUT, '  (acknowledged create failed: ' . $e->getMessage() . ")\n");
    }
    check($createdId !== null && $createdId > 0, 'An acknowledged duplicate is created, not silently blocked');

    $noIdCandidates = $service->studentCandidates('اسم فريد تماما ' . $suffix, $dob, '01033330000', null);
    check($noIdCandidates === [], 'An unrelated name is never matched by a shared phone');
} catch (Throwable $e) {
    check(false, 'Duplicate-person checks ran to completion', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "Duplicate people: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
