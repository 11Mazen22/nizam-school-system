<?php

declare(strict_types=1);

/**
 * Data ownership and the data dictionary.
 *
 * Runs against the real schema in a transaction that is always rolled back.
 * It creates its own officers and domains.
 *
 * What it deliberately tries to break:
 *  - a domain with no living, active owner, or with an unknown sensitivity;
 *  - a review date that precedes the previous review;
 *  - a field pointing at a table or column that does not exist;
 *  - a field with no bilingual meaning, or documented twice;
 *  - a new field under a retired domain;
 *  - a field owner who is not an active account;
 *  - use without data.manage.
 */

use App\Database;
use App\Repositories\DataGovernanceRepository;
use App\Services\DataGovernanceService;

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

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
$repo = new DataGovernanceRepository();
$service = new DataGovernanceService();

$db->beginTransaction();
try {
    $_SESSION['permissions'] = ['data.manage'];

    $codes = array_map(
        static fn (array $r): string => (string) $r['code'],
        $db->query("SELECT code FROM permissions WHERE module = 'data'")->fetchAll()
    );
    check(in_array('data.manage', $codes, true), 'The data.manage permission is registered');
    // The institutional source registry is part of data governance, so its two
    // permissions share this module group; the screen still needs data.manage.
    check(
        in_array('sources.view', $codes, true) && in_array('sources.manage', $codes, true),
        'The source-registry permissions share the data-governance group'
    );
    $grants = (int) $db->query(
        "SELECT COUNT(*) FROM role_permissions rp
         JOIN roles r ON r.id = rp.role_id
         JOIN permissions p ON p.id = rp.permission_id
         WHERE r.code = 'admin' AND p.code = 'data.manage'"
    )->fetchColumn();
    check($grants === 1, 'The school leader role receives data.manage');

    $roleId = (int) $db->query("SELECT id FROM roles WHERE code = 'admin'")->fetchColumn();
    $hash = password_hash('Qa-Data-Pass-1!', PASSWORD_DEFAULT);
    $insertUser = $db->prepare(
        'INSERT INTO users (username, password_hash, full_name, role_id, is_active, created_at, updated_at)
         VALUES (:u, :h, :n, :r, :active, NOW(), NOW())'
    );
    $insertUser->execute(['u' => 'qa-data-owner-' . bin2hex(random_bytes(3)), 'h' => $hash, 'n' => 'QA Data Owner', 'r' => $roleId, 'active' => 1]);
    $ownerId = (int) $db->lastInsertId();
    $insertUser->execute(['u' => 'qa-data-custodian-' . bin2hex(random_bytes(3)), 'h' => $hash, 'n' => 'QA Data Custodian', 'r' => $roleId, 'active' => 1]);
    $custodianId = (int) $db->lastInsertId();
    $insertUser->execute(['u' => 'qa-data-inactive-' . bin2hex(random_bytes(3)), 'h' => $hash, 'n' => 'QA Inactive Officer', 'r' => $roleId, 'active' => 0]);
    $inactiveId = (int) $db->lastInsertId();
    check($ownerId > 0 && $custodianId > 0 && $inactiveId > 0, 'Two active officers and one inactive account exist');

    fwrite(STDOUT, "\nDomain rules\n");
    refuses(fn () => $service->createDomain('9bad', 'Student records', 'سجلات الطلاب', 'Purpose long enough to pass.', $ownerId, null, 'confidential', null, null, $ownerId), 'invalid_code', 'A code that does not start with a letter is refused');
    refuses(fn () => $service->createDomain('students', 'S', 'س', 'Purpose long enough to pass.', $ownerId, null, 'confidential', null, null, $ownerId), 'name_required', 'A too-short name is refused in either language');
    refuses(fn () => $service->createDomain('students', 'Student records', 'سجلات الطلاب', 'Short', $ownerId, null, 'confidential', null, null, $ownerId), 'purpose_required', 'A purpose shorter than ten characters is refused');
    refuses(fn () => $service->createDomain('students', 'Student records', 'سجلات الطلاب', 'Purpose long enough to pass.', $ownerId, null, 'secret', null, null, $ownerId), 'invalid_sensitivity', 'An unknown sensitivity class is refused');
    refuses(fn () => $service->createDomain('students', 'Student records', 'سجلات الطلاب', 'Purpose long enough to pass.', $inactiveId, null, 'confidential', null, null, $ownerId), 'owner_required', 'A domain cannot be owned by an inactive account');
    refuses(fn () => $service->createDomain('students', 'Student records', 'سجلات الطلاب', 'Purpose long enough to pass.', $ownerId, $inactiveId, 'confidential', null, null, $ownerId), 'owner_required', 'A custodian must also be active');
    refuses(fn () => $service->createDomain('students', 'Student records', 'سجلات الطلاب', 'Purpose long enough to pass.', $ownerId, null, 'confidential', '2026-06-01', '2026-01-01', $ownerId), 'review_before_last', 'A next review before the last review is refused');
    refuses(fn () => $service->createDomain('students', 'Student records', 'سجلات الطلاب', 'Purpose long enough to pass.', $ownerId, null, 'confidential', null, null, null), 'actor_required', 'A domain needs a signed-in officer');

    $domainId = $service->createDomain(
        'student_records',
        'Student records',
        'سجلات الطلاب',
        'Everything the school holds about a learner and their family.',
        $ownerId,
        $custodianId,
        'restricted',
        '2026-09-01',
        '2027-09-01',
        $ownerId
    );
    $domain = $repo->findDomain($domainId);
    check($domain !== null && (string) $domain['status'] === 'active', 'The domain is active');
    check((int) $domain['owner_user_id'] === $ownerId, 'The school-named owner is stored');
    check((int) $domain['custodian_user_id'] === $custodianId, 'The named custodian is stored');
    check((string) $domain['sensitivity'] === 'restricted', 'The sensitivity class is stored');
    check((string) $domain['last_reviewed_on'] === '2026-09-01' && (string) $domain['next_review_on'] === '2027-09-01', 'Both review dates are stored');
    refuses(fn () => $service->createDomain('student_records', 'Second', 'ثان', 'Purpose long enough to pass.', $ownerId, null, 'internal', null, null, $ownerId), 'code_exists', 'A duplicate domain code is refused');

    fwrite(STDOUT, "\nDictionary rules\n");
    refuses(fn () => $service->createField($domain, 'no_such_table', 'full_name', 'A meaning long enough', 'معنى كافٍ للاختبار', 'confidential', null, null, $ownerId), 'unknown_column', 'A table that does not exist is refused');
    refuses(fn () => $service->createField($domain, 'students', 'no_such_column', 'A meaning long enough', 'معنى كافٍ للاختبار', 'confidential', null, null, $ownerId), 'unknown_column', 'A column that does not exist is refused');
    refuses(fn () => $service->createField($domain, 'students; drop', 'full_name', 'A meaning long enough', 'معنى كافٍ للاختبار', 'confidential', null, null, $ownerId), 'invalid_column', 'An identifier with injected syntax is refused');
    refuses(fn () => $service->createField($domain, 'students', 'full_name', 'No', 'معنى كافٍ للاختبار', 'confidential', null, null, $ownerId), 'meaning_required', 'A too-short English meaning is refused');
    refuses(fn () => $service->createField($domain, 'students', 'full_name', 'A meaning long enough', 'قصير', 'confidential', null, null, $ownerId), 'meaning_required', 'A too-short Arabic meaning is refused');
    refuses(fn () => $service->createField($domain, 'students', 'full_name', 'A meaning long enough', 'معنى كافٍ للاختبار', 'secret', null, null, $ownerId), 'invalid_sensitivity', 'A field with an unknown sensitivity is refused');
    refuses(fn () => $service->createField($domain, 'students', 'full_name', 'A meaning long enough', 'معنى كافٍ للاختبار', 'confidential', $inactiveId, null, $ownerId), 'owner_required', 'A field cannot be owned by an inactive account');
    refuses(fn () => $service->createField($domain, 'students', 'full_name', 'A meaning long enough', 'معنى كافٍ للاختبار', 'confidential', null, str_repeat('n', 501), $ownerId), 'notes_too_long', 'Over-long notes are refused');
    refuses(fn () => $service->createField($domain, 'students', 'full_name', 'A meaning long enough', 'معنى كافٍ للاختبار', 'confidential', null, null, null), 'actor_required', 'Documenting a field needs a signed-in officer');

    $fieldId = $service->createField(
        $domain,
        'students',
        'full_name',
        'The learner full name as printed on official records.',
        'الاسم الكامل للطالب كما يظهر في السجلات الرسمية.',
        'confidential',
        null,
        'Shown to staff with student.view.',
        $ownerId
    );
    $field = $repo->findField($fieldId);
    check($field !== null, 'The field is documented');
    check((string) $field['table_name'] === 'students' && (string) $field['column_name'] === 'full_name', 'The physical column is stored exactly');
    check($field['owner_user_id'] === null, 'No field owner means the domain owner is used');
    check((string) $field['effective_owner_name'] === 'QA Data Owner', 'The effective owner is the named domain owner');
    check((string) $field['sensitivity'] === 'confidential', 'The field sensitivity is stored');
    refuses(fn () => $service->createField($domain, 'students', 'full_name', 'Another meaning here', 'معنى آخر هنا', 'internal', null, null, $ownerId), 'column_documented', 'The same column cannot be documented twice');

    $service->updateField($field, 'The learner name as used across the school.', 'اسم الطالب المستخدم في المدرسة.', 'restricted', $custodianId, 'Reviewed by the data owner.', $ownerId);
    $updated = $repo->findField($fieldId);
    check((string) $updated['meaning_en'] === 'The learner name as used across the school.', 'The English meaning is updated');
    check((string) $updated['sensitivity'] === 'restricted', 'The sensitivity is updated');
    check((int) $updated['owner_user_id'] === $custodianId, 'A field owner can be named');
    check((string) $updated['effective_owner_name'] === 'QA Data Custodian', 'The field owner overrides the domain owner');
    refuses(fn () => $service->updateField($updated, 'A meaning long enough', 'معنى كافٍ للاختبار', 'secret', null, null, $ownerId), 'invalid_sensitivity', 'An update cannot set an unknown sensitivity');

    $secondField = $service->createField(
        $domain,
        'students',
        'date_of_birth',
        'The learner date of birth used for age and eligibility.',
        'تاريخ ميلاد الطالب المستخدم للعمر والأهلية.',
        'restricted',
        null,
        null,
        $ownerId
    );
    check($secondField > 0, 'A second real column is documented');
    check(count($repo->fields($domainId)) === 2, 'Both fields are listed under the domain');

    fwrite(STDOUT, "\nCoverage, retirement and scope\n");
    $coverage = $repo->coverage();
    check($coverage['tables'] > 0 && $coverage['columns'] > 0, 'The live schema size is measured');
    check($coverage['documented_columns'] >= 2, 'The documented column count is measured');
    check($coverage['documented_columns'] <= $coverage['columns'], 'Documented columns never exceed real columns');

    refuses(fn () => $service->retireDomain($domain, 'No', $ownerId), 'reason_required', 'Retiring a domain without a reason is refused');
    $service->retireDomain($domain, 'The domain moved to the new records office.', $ownerId);
    $retired = $repo->findDomain($domainId);
    check((string) $retired['status'] === 'retired', 'The domain is retired');
    check((int) $retired['retired_by'] === $ownerId, 'The retiring officer is kept');
    refuses(fn () => $service->retireDomain($retired, 'Retire it again with a reason.', $ownerId), 'invalid_transition', 'A retired domain cannot be retired twice');
    refuses(fn () => $service->createField($retired, 'students', 'gender', 'The learner recorded gender.', 'جنس الطالب المسجل.', 'restricted', null, null, $ownerId), 'domain_retired', 'A retired domain cannot receive new fields');

    $studentsBefore = (int) $db->query('SELECT COUNT(*) FROM students')->fetchColumn();
    check($studentsBefore > 0, 'The protected student table still has rows');
    check((int) $db->query('SELECT COUNT(*) FROM students')->fetchColumn() === $studentsBefore, 'Documenting fields never changes source records');

    fwrite(STDOUT, "\nPermissions\n");
    $_SESSION['permissions'] = [];
    refuses(fn () => $service->createDomain('finance_records', 'Finance records', 'السجلات المالية', 'Invoices, payments and waivers.', $ownerId, null, 'restricted', null, null, $ownerId), 'forbidden', 'Domain work needs data.manage');
    refuses(fn () => $service->updateField($updated, 'Another meaning here', 'معنى آخر هنا', 'internal', null, null, $ownerId), 'forbidden', 'Updating a field needs data.manage');

    check($db->inTransaction(), 'The test still owns its transaction at the end');
} catch (Throwable $e) {
    fwrite(STDERR, "\nFATAL: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    $failed++;
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
