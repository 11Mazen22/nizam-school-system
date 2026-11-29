<?php

declare(strict_types=1);

/**
 * Institutional source registry (REQ-26.1).
 *
 *   php tests/source-registry.php
 *
 * What this proves, against the real schema:
 *
 *  1. the register starts empty and is never seeded -- the school's answer is
 *     the only content;
 *  2. a source is refused where the answer is incomplete: no name, a duplicate
 *     name, an unknown kind, no owner, no location, personal data without the
 *     categories held, categories on a source that holds none, a future date,
 *     a next review that does not follow the review that set it, no officer;
 *  3. a review is a dated fact that cannot go backwards, and it keeps the date
 *     it replaced in the audit trail;
 *  4. retirement is a closed state, needs a reason, cannot predate the last
 *     review, and the row is never deleted;
 *  5. the state column is a closed enum set, no application code deletes a
 *     source, every route is permission-guarded and CSRF-protected, and both
 *     locales define every string.
 *
 * It runs inside one transaction and rolls back; the live register is not
 * changed.
 */
use App\Services\SourceRegistryService;

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

$passed = 0;
$failed = 0;
$failures = [];

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");
        return;
    }
    $failed++;
    $failures[] = $label . ($detail === '' ? '' : " [{$detail}]");
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " [{$detail}]") . "\n");
}

/** @param callable():mixed $work */
function refuses(callable $work, string $expected, string $label): void
{
    try {
        $work();
    } catch (Throwable $e) {
        check($e->getMessage() === $expected, $label, $e->getMessage());
        return;
    }
    check(false, $label, 'no exception');
}

$root = dirname(__DIR__);
$db = App\Database::connection();
$repo = new App\Repositories\SourceRegistryRepository();
$service = new SourceRegistryService();

$db->beginTransaction();

try {
    fwrite(STDOUT, "Institutional sources\n" . str_repeat('=', 60) . "\n");

    // ------------------------------------------------------------- fixtures
    $adminRole = (int) $db->query("SELECT id FROM roles WHERE code = 'admin' LIMIT 1")->fetchColumn();
    if ($adminRole <= 0) {
        $adminRole = (int) $db->query('SELECT id FROM roles ORDER BY id LIMIT 1')->fetchColumn();
    }
    $insertUser = $db->prepare(
        'INSERT INTO users (username, password_hash, full_name, role_id) VALUES (:u, :h, :n, :r)'
    );
    $insertUser->execute([
        'u' => 'qa-sources-' . bin2hex(random_bytes(3)),
        'h' => password_hash('Qa-Sources-' . bin2hex(random_bytes(4)), PASSWORD_DEFAULT),
        'n' => 'QA Sources Officer',
        'r' => $adminRole,
    ]);
    $adminId = (int) $db->lastInsertId();

    $permissions = $db->query(
        "SELECT code FROM permissions WHERE code IN ('sources.view','sources.manage') ORDER BY code"
    )->fetchAll(PDO::FETCH_COLUMN);
    check($permissions === ['sources.manage', 'sources.view'], 'Both source permissions exist', implode(',', $permissions));

    $baseline = $repo->counts();

    $_SESSION['user_id'] = $adminId;
    $_SESSION['permissions'] = ['sources.view', 'sources.manage'];

    $_SESSION['permissions'] = ['sources.view'];
    refuses(
        fn () => $service->register('QA SIS export', 'sis', 'Registrar', 'Office server', false, null, null, date('Y-m-d'), null, null, $adminId),
        'forbidden',
        'Reading the register does not allow recording a source'
    );
    $_SESSION['permissions'] = ['sources.view', 'sources.manage'];

    // ------------------------------------------------------------ validation
    fwrite(STDOUT, "\nRefusals\n");
    refuses(
        fn () => $service->register('ab', 'sis', 'Registrar', 'Office server', false, null, null, date('Y-m-d'), null, null, $adminId),
        'name_required',
        'A name shorter than three characters is refused'
    );
    refuses(
        fn () => $service->register('QA SIS export', 'ledger', 'Registrar', 'Office server', false, null, null, date('Y-m-d'), null, null, $adminId),
        'invalid_kind',
        'An invented source kind is refused'
    );
    refuses(
        fn () => $service->register('QA SIS export', 'sis', 'ab', 'Office server', false, null, null, date('Y-m-d'), null, null, $adminId),
        'owner_required',
        'A source without an owner is refused'
    );
    refuses(
        fn () => $service->register('QA SIS export', 'sis', 'Registrar', 'ab', false, null, null, date('Y-m-d'), null, null, $adminId),
        'location_required',
        'A source without a location is refused'
    );
    refuses(
        fn () => $service->register('QA SIS export', 'sis', 'Registrar', 'Office server', true, null, null, date('Y-m-d'), null, null, $adminId),
        'categories_required',
        'A source holding personal data must name the categories held'
    );
    refuses(
        fn () => $service->register('QA SIS export', 'sis', 'Registrar', 'Office server', false, 'Names and phone numbers', null, date('Y-m-d'), null, null, $adminId),
        'unexpected_categories',
        'A source holding no personal data cannot list personal-data categories'
    );
    refuses(
        fn () => $service->register('QA SIS export', 'sis', 'Registrar', 'Office server', false, null, null, date('Y-m-d', strtotime('+1 day')), null, null, $adminId),
        'future_date',
        'A future review date is refused'
    );
    refuses(
        fn () => $service->register('QA SIS export', 'sis', 'Registrar', 'Office server', false, null, null, '2026-02-30', null, null, $adminId),
        'invalid_reviewed_on',
        'An impossible calendar date is refused'
    );
    refuses(
        fn () => $service->register('QA SIS export', 'sis', 'Registrar', 'Office server', false, null, null, date('Y-m-d'), date('Y-m-d'), null, $adminId),
        'next_review_before_review',
        'A next review on the review date is refused'
    );
    refuses(
        fn () => $service->register('QA SIS export', 'sis', 'Registrar', 'Office server', false, null, null, date('Y-m-d'), null, null, 0),
        'actor_required',
        'A source without a named officer is refused'
    );

    // -------------------------------------------------------------- register
    fwrite(STDOUT, "\nRegistration\n");
    $sisId = $service->register(
        'QA SIS export',
        'sis',
        'School registrar',
        'Office server, evening backup',
        true,
        'Names, national identifiers, guardian phone numbers',
        'Read-only export through the reporting screen',
        date('Y-m-d', strtotime('-30 days')),
        date('Y-m-d', strtotime('+60 days')),
        'Nightly export kept by the registrar.',
        $adminId
    );
    $sis = $repo->find($sisId);
    check($sis !== null, 'The source is stored');
    check((string) $sis['kind'] === 'sis', 'The kind is kept');
    check((int) $sis['contains_personal_data'] === 1, 'The personal-data flag is kept');
    check(str_contains((string) $sis['data_categories'], 'national identifiers'), 'The categories held are kept');
    check((string) $sis['status'] === 'active', 'A new source starts active');
    check((int) $sis['created_by'] === $adminId, 'The officer who recorded it is on the row');
    $audit = json_decode((string) $db->query(
        "SELECT metadata FROM activity_logs WHERE action = 'sources.registered' ORDER BY id DESC LIMIT 1"
    )->fetchColumn(), true);
    check(
        is_array($audit) && ($audit['kind'] ?? '') === 'sis'
            && ($audit['contains_personal_data'] ?? null) === true,
        'The audit trail names the kind and whether personal data is held'
    );

    refuses(
        fn () => $service->register('QA SIS export', 'spreadsheet', 'Someone else', 'Shared drive', false, null, null, date('Y-m-d'), null, null, $adminId),
        'source_exists',
        'A second source with the same name is refused'
    );

    $paperId = $service->register(
        'QA paper late register',
        'paper_register',
        'Deputy head',
        'Staff room shelf',
        false,
        null,
        null,
        date('Y-m-d', strtotime('-10 days')),
        null,
        null,
        $adminId
    );
    check($paperId > 0, 'A source holding no personal data is accepted without categories');

    // ---------------------------------------------------------------- review
    fwrite(STDOUT, "\nReview\n");
    refuses(
        fn () => $service->review($sis, date('Y-m-d', strtotime('-31 days')), null, null, $adminId),
        'review_before_last',
        'A review cannot predate the last recorded review'
    );
    refuses(
        fn () => $service->review($sis, date('Y-m-d', strtotime('+1 day')), null, null, $adminId),
        'future_date',
        'A future review is refused'
    );
    refuses(
        fn () => $service->review($sis, date('Y-m-d'), date('Y-m-d'), null, $adminId),
        'next_review_before_review',
        'A next review that does not follow the review is refused'
    );

    $reviewedOn = date('Y-m-d');
    $service->review($sis, $reviewedOn, date('Y-m-d', strtotime('+180 days')), 'Checked with the registrar.', $adminId);
    $sis = $repo->find($sisId);
    check((string) $sis['last_reviewed_on'] === $reviewedOn, 'The review date moves forward');
    check((string) $sis['next_review_on'] === date('Y-m-d', strtotime('+180 days')), 'The next review is what the school wrote down');
    check(str_contains((string) $sis['notes'], 'Checked with the registrar'), 'The review note replaces the previous note');
    $audit = json_decode((string) $db->query(
        "SELECT metadata FROM activity_logs WHERE action = 'sources.reviewed' ORDER BY id DESC LIMIT 1"
    )->fetchColumn(), true);
    check(
        is_array($audit) && ($audit['previous_reviewed_on'] ?? '') === date('Y-m-d', strtotime('-30 days'))
            && ($audit['reviewed_on'] ?? '') === $reviewedOn,
        'The review audit keeps both dates'
    );

    check(
        $repo->counts()['overdue'] === 0,
        'A source whose next review is ahead is not counted overdue'
    );

    // ---------------------------------------------------------------- retire
    fwrite(STDOUT, "\nRetirement\n");
    refuses(
        fn () => $service->retire($paperId > 0 ? $repo->find($paperId) : [], date('Y-m-d', strtotime('-11 days')), 'The register was replaced', $adminId),
        'retired_before_review',
        'A source cannot be retired before its last review'
    );
    refuses(
        fn () => $service->retire($repo->find($paperId), date('Y-m-d'), 'no', $adminId),
        'reason_required',
        'A retirement without a real reason is refused'
    );
    refuses(
        fn () => $service->retire($repo->find($paperId), date('Y-m-d', strtotime('+1 day')), 'The register was replaced', $adminId),
        'future_date',
        'A future retirement date is refused'
    );

    $service->retire($repo->find($paperId), $reviewedOn, 'Replaced by the electronic register this term.', $adminId);
    $paper = $repo->find($paperId);
    check((string) $paper['status'] === 'retired', 'The source moves to retired');
    check((string) $paper['retired_on'] === $reviewedOn, 'The retirement is dated');
    check(str_contains((string) $paper['retired_reason'], 'electronic register'), 'The retirement reason stays on the row');
    check((string) $paper['name'] === 'QA paper late register', 'The retired row keeps its name and history');
    refuses(
        fn () => $service->retire($paper, date('Y-m-d'), 'A second retirement', $adminId),
        'already_retired',
        'A source cannot be retired twice'
    );
    refuses(
        fn () => $service->review($paper, date('Y-m-d'), null, null, $adminId),
        'source_retired',
        'A retired source cannot be reviewed'
    );

    $counts = $repo->counts();
    check(
        $counts['total'] === $baseline['total'] + 2
            && $counts['active'] === $baseline['active'] + 1
            && $counts['retired'] === $baseline['retired'] + 1
            && $counts['personal'] === $baseline['personal'] + 1,
        'The register counts active and retired separately, and only this test moved them',
        json_encode(['before' => $baseline, 'after' => $counts])
    );

    // ------------------------------------------------------------- structure
    fwrite(STDOUT, "\nStructure\n");
    $type = (string) $db->query(
        "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'institutional_sources' AND COLUMN_NAME = 'status'"
    )->fetchColumn();
    preg_match_all("/'([^']+)'/", $type, $matches);
    $states = $matches[1];
    sort($states);
    check($states === ['active', 'retired'], 'A source state is one of the two declared enum values', $type);

    $deletions = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app'));
    foreach ($files as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $source = (string) file_get_contents($file->getPathname());
        if (preg_match('/DELETE\s+FROM\s+institutional_sources/i', $source) === 1) {
            $deletions[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        }
    }
    check($deletions === [], 'No application code deletes a source row', implode(', ', $deletions));

    $migration = (string) file_get_contents($root . '/database/migrations/105_institutional_sources.sql');
    check(
        preg_match('/INSERT\s+(?:IGNORE\s+)?INTO\s+institutional_sources\b/i', $migration) !== 1,
        'The migration seeds no source: the register is the school\'s answer only'
    );

    $index = (string) file_get_contents($root . '/public/index.php');
    preg_match_all('/\$router->(get|post)\(\s*\'(\/sources[^\']*)\'[^;]*;/', $index, $routes, PREG_SET_ORDER);
    check(count($routes) === 4, 'The register screen and its three actions are routed', (string) count($routes));
    $unguarded = [];
    $unprotected = [];
    foreach ($routes as $route) {
        if (!str_contains($route[0], "RoleGuardMiddleware::requiresPermission('sources.")) {
            $unguarded[] = $route[2];
        }
        if ($route[1] === 'post' && !str_contains($route[0], '$csrf')) {
            $unprotected[] = $route[2];
        }
    }
    check($unguarded === [], 'Every source route carries its source permission', implode(', ', $unguarded));
    check($unprotected === [], 'Every source mutation runs through CSRF', implode(', ', $unprotected));

    $en = require $root . '/lang/en.php';
    $ar = require $root . '/lang/ar.php';
    $enKeys = array_values(array_filter(array_keys($en), static fn (string $key): bool => str_starts_with($key, 'sources.')));
    $arKeys = array_values(array_filter(array_keys($ar), static fn (string $key): bool => str_starts_with($key, 'sources.')));
    sort($enKeys);
    sort($arKeys);
    check($enKeys === $arKeys, 'Both locales define exactly the same source strings', implode(', ', array_diff($enKeys, $arKeys)));
    $empty = array_values(array_filter($enKeys, static fn (string $key): bool => trim((string) $en[$key]) === '' || trim((string) $ar[$key]) === ''));
    check($empty === [], 'No source string is left blank', implode(', ', $empty));
    check(count($enKeys) >= 55, 'The register is fully worded in both languages', (string) count($enKeys));

    fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
    fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
    if ($failed > 0) {
        fwrite(STDOUT, "Failures:\n");
        foreach ($failures as $failure) {
            fwrite(STDOUT, "  - {$failure}\n");
        }
    }
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

exit($failed === 0 ? 0 : 1);
