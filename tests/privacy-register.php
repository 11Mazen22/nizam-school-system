<?php

declare(strict_types=1);

/**
 * Privacy register (REQ-18.6).
 *
 *   php tests/privacy-register.php
 *
 * What this proves, against the real schema:
 *
 *  1. consent is refused where it is not evidenced: unknown subject, learner
 *     without the guardian's reference, future or inverted dates, a second
 *     live consent for the same purpose;
 *  2. a withdrawal is a dated fact on the same row, never a deletion, and it
 *     frees the purpose for a new consent;
 *  3. a data-subject request cannot skip identity verification, a withdrawal
 *     request must name its consent, and fulfilling one withdraws the consent
 *     in the same transaction -- a raced decision leaves the consent live;
 *  4. an incident keeps discovery, containment, closure and the two
 *     notifications as separate facts, each recorded once;
 *  5. the lifecycle columns are closed enum sets, no application code deletes
 *     a privacy row, every route is permission-guarded, and both locales
 *     define every string.
 *
 * It runs inside one transaction and rolls back; the live register is not
 * changed.
 */
use App\Services\PrivacyService;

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
$service = new PrivacyService();

$db->beginTransaction();

try {
    fwrite(STDOUT, "Privacy register\n" . str_repeat('=', 60) . "\n");

    // ------------------------------------------------------------- fixtures
    $adminRole = (int) $db->query("SELECT id FROM roles WHERE code = 'admin' LIMIT 1")->fetchColumn();
    if ($adminRole <= 0) {
        $adminRole = (int) $db->query('SELECT id FROM roles ORDER BY id LIMIT 1')->fetchColumn();
    }
    $hash = password_hash('Qa-Privacy-' . bin2hex(random_bytes(4)), PASSWORD_DEFAULT);
    $insertUser = $db->prepare(
        'INSERT INTO users (username, password_hash, full_name, role_id) VALUES (:u, :h, :n, :r)'
    );
    $insertUser->execute([
        'u' => 'qa-privacy-' . bin2hex(random_bytes(3)),
        'h' => $hash,
        'n' => 'QA Privacy Officer',
        'r' => $adminRole,
    ]);
    $adminId = (int) $db->lastInsertId();

    $insertUser->execute([
        'u' => 'qa-privacy-other-' . bin2hex(random_bytes(3)),
        'h' => $hash,
        'n' => 'QA Second Officer',
        'r' => $adminRole,
    ]);
    $secondOfficerId = (int) $db->lastInsertId();

    $suffix = bin2hex(random_bytes(3));
    $db->exec(
        "INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
         VALUES ('QA-PR-{$suffix}', 'QA Privacy Learner', 'm', '2012-01-01', 'muslim', 'active')"
    );
    $studentId = (int) $db->lastInsertId();
    $db->exec(
        "INSERT INTO guardians (full_name, phone, relationship_type, created_at, updated_at)
         VALUES ('QA Privacy Guardian', '01000000000', 'father', NOW(), NOW())"
    );
    $guardianId = (int) $db->lastInsertId();
    check($studentId > 0 && $guardianId > 0 && $adminId > 0, 'A learner, a guardian and two officers exist');

    // ----------------------------------------------------------- permissions
    $permissionRows = $db->query(
        "SELECT code FROM permissions WHERE code IN ('privacy.view','privacy.manage') ORDER BY code"
    )->fetchAll(PDO::FETCH_COLUMN);
    check($permissionRows === ['privacy.manage', 'privacy.view'], 'Both privacy permissions exist', implode(',', $permissionRows));

    $_SESSION['user_id'] = $adminId;
    $_SESSION['permissions'] = ['privacy.view', 'privacy.manage'];

    $_SESSION['permissions'] = ['privacy.view'];
    refuses(
        fn () => $service->registerConsent('guardian', $guardianId, 'QA copy', 'consent', 'Scope of the QA copy', 'paper', 'REF-1', null, date('Y-m-d'), null, $adminId),
        'forbidden',
        'Reading the register does not allow recording a consent'
    );
    $_SESSION['permissions'] = ['privacy.view', 'privacy.manage'];

    // --------------------------------------------------------------- consent
    fwrite(STDOUT, "\nConsent\n");
    refuses(
        fn () => $service->registerConsent('visitor', $guardianId, 'QA gate', 'consent', 'Scope of the QA gate', 'paper', 'REF-2', null, date('Y-m-d'), null, $adminId),
        'invalid_subject_type',
        'An unknown data-subject type is refused'
    );
    refuses(
        fn () => $service->registerConsent('guardian', 99999999, 'QA gate', 'consent', 'Scope of the QA gate', 'paper', 'REF-3', null, date('Y-m-d'), null, $adminId),
        'subject_not_found',
        'A consent for a person who is not in the school is refused'
    );
    refuses(
        fn () => $service->registerConsent('student', $studentId, 'QA media', 'consent', 'Photographs in the school magazine', 'electronic', 'REF-4', null, date('Y-m-d'), null, $adminId),
        'guardian_reference_required',
        'A learner consent without the guardian reference is refused'
    );
    refuses(
        fn () => $service->registerConsent('guardian', $guardianId, 'QA', 'consent', 'Too short scope', 'paper', 'REF-5', null, date('Y-m-d'), null, $adminId),
        'purpose_required',
        'A purpose shorter than three characters is refused'
    );
    refuses(
        fn () => $service->registerConsent('guardian', $guardianId, 'QA contact', 'consent', 'Short', 'paper', 'REF-6', null, date('Y-m-d'), null, $adminId),
        'scope_required',
        'A scope shorter than ten characters is refused'
    );
    refuses(
        fn () => $service->registerConsent('guardian', $guardianId, 'QA contact', 'guessing', 'Guardian phone calls', 'paper', 'REF-7', null, date('Y-m-d'), null, $adminId),
        'invalid_lawful_basis',
        'An invented lawful basis is refused'
    );
    refuses(
        fn () => $service->registerConsent('guardian', $guardianId, 'QA contact', 'consent', 'Guardian phone calls', 'verbal', 'REF-8', null, date('Y-m-d'), null, $adminId),
        'invalid_form',
        'A consent form that is neither paper nor electronic is refused'
    );
    refuses(
        fn () => $service->registerConsent('guardian', $guardianId, 'QA contact', 'consent', 'Guardian phone calls', 'paper', 'REF-9', null, date('Y-m-d', strtotime('+1 day')), null, $adminId),
        'future_date',
        'A future grant date is refused'
    );
    refuses(
        fn () => $service->registerConsent('guardian', $guardianId, 'QA contact', 'consent', 'Guardian phone calls', 'paper', 'REF-10', null, '2026-02-30', null, $adminId),
        'invalid_granted_on',
        'An impossible calendar date is refused'
    );
    refuses(
        fn () => $service->registerConsent('guardian', $guardianId, 'QA contact', 'consent', 'Guardian phone calls', 'paper', 'REF-11', null, date('Y-m-d'), date('Y-m-d'), $adminId),
        'expiry_before_grant',
        'An expiry on the grant date is refused'
    );
    refuses(
        fn () => $service->registerConsent('guardian', $guardianId, 'QA contact', 'consent', 'Guardian phone calls', 'paper', 'REF-12', null, date('Y-m-d'), null, 0),
        'actor_required',
        'A consent without a named officer is refused'
    );

    $consentId = $service->registerConsent(
        'guardian',
        $guardianId,
        'QA guardian contact',
        'consent',
        'Phone calls and messages about the learner',
        'paper',
        'QA-CONSENT-1',
        null,
        date('Y-m-d', strtotime('-2 days')),
        null,
        $adminId
    );
    $consent = $db->query("SELECT * FROM privacy_consents WHERE id = {$consentId}")->fetch();
    check($consent !== false, 'The consent is stored');
    check((string) $consent['reference'] === 'QA-CONSENT-1', 'The signed form reference is kept verbatim');
    check((string) $consent['form'] === 'paper', 'The form it was given in is kept');
    check((int) $consent['recorded_by'] === $adminId, 'The officer who recorded it is on the row');
    $audit = $db->query(
        "SELECT metadata FROM activity_logs WHERE action = 'privacy.consent_recorded' ORDER BY id DESC LIMIT 1"
    )->fetchColumn();
    $auditMeta = json_decode((string) $audit, true);
    check(
        is_array($auditMeta) && ($auditMeta['purpose'] ?? '') === 'QA guardian contact'
            && ($auditMeta['lawful_basis'] ?? '') === 'consent',
        'The audit trail names the purpose and the lawful basis'
    );

    refuses(
        fn () => $service->registerConsent('guardian', $guardianId, 'QA guardian contact', 'legitimate_interest', 'A second basis on the same purpose', 'electronic', 'QA-CONSENT-2', null, date('Y-m-d'), null, $adminId),
        'consent_exists',
        'A second live consent for the same purpose is refused even with another basis'
    );

    // A consent recorded after it had already expired does not authorise the
    // purpose today, so it must not block a fresh one.
    $expiredId = $service->registerConsent(
        'guardian',
        $guardianId,
        'QA photography',
        'consent',
        'Photographs for the school magazine',
        'paper',
        'QA-CONSENT-EXPIRED',
        null,
        date('Y-m-d', strtotime('-40 days')),
        date('Y-m-d', strtotime('-20 days')),
        $adminId
    );
    check(is_array($db->query("SELECT id FROM privacy_consents WHERE id = {$expiredId} AND expires_on < CURDATE()")->fetch()), 'An already-expired consent can be recorded for history');
    $freshId = $service->registerConsent(
        'guardian',
        $guardianId,
        'QA photography',
        'consent',
        'Photographs for the school magazine',
        'electronic',
        'QA-CONSENT-FRESH',
        null,
        date('Y-m-d'),
        null,
        $adminId
    );
    check($freshId > 0, 'An expired consent does not block a current one for the same purpose');

    refuses(
        fn () => $service->withdrawConsent(['id' => $consentId], date('Y-m-d'), 'no', $adminId),
        'reason_required',
        'A withdrawal without a real reason is refused'
    );
    refuses(
        fn () => $service->withdrawConsent(['id' => $consentId], date('Y-m-d', strtotime('-10 days')), 'The family changed their mind', $adminId),
        'withdrawn_before_grant',
        'A withdrawal dated before the grant is refused'
    );
    refuses(
        fn () => $service->withdrawConsent(['id' => 99999999], date('Y-m-d'), 'The family changed their mind', $adminId),
        'consent_not_found',
        'Withdrawing a consent that does not exist is refused'
    );

    $withdrawnOn = date('Y-m-d');
    $service->withdrawConsent($consent, $withdrawnOn, 'The family changed their mind', $adminId);
    $withdrawn = $db->query("SELECT * FROM privacy_consents WHERE id = {$consentId}")->fetch();
    check((string) $withdrawn['withdrawn_on'] === $withdrawnOn, 'The withdrawal is dated on the same row');
    check((string) $withdrawn['withdrawn_reason'] === 'The family changed their mind', 'The withdrawal reason is kept');
    check((string) $withdrawn['reference'] === 'QA-CONSENT-1', 'The original form evidence is not erased by the withdrawal');
    $audit = json_decode((string) $db->query(
        "SELECT metadata FROM activity_logs WHERE action = 'privacy.consent_withdrawn' ORDER BY id DESC LIMIT 1"
    )->fetchColumn(), true);
    check(
        is_array($audit) && ($audit['granted_on'] ?? '') === (string) $consent['granted_on']
            && ($audit['withdrawn_on'] ?? '') === $withdrawnOn,
        'The withdrawal audit keeps both dates'
    );
    refuses(
        fn () => $service->withdrawConsent($withdrawn, date('Y-m-d'), 'A second withdrawal attempt', $adminId),
        'already_withdrawn',
        'A consent cannot be withdrawn twice'
    );
    $replacementId = $service->registerConsent(
        'guardian',
        $guardianId,
        'QA guardian contact',
        'consent',
        'Phone calls and messages about the learner',
        'paper',
        'QA-CONSENT-3',
        null,
        date('Y-m-d'),
        null,
        $adminId
    );
    check($replacementId > 0, 'Withdrawal frees the purpose for a new, separately evidenced consent');

    // -------------------------------------------------------------- requests
    fwrite(STDOUT, "\nData-subject requests\n");
    refuses(
        fn () => $service->recordRequest('guardian', $guardianId, 'withdraw_consent', null, 'Please stop using my phone number.', date('Y-m-d'), $adminId),
        'consent_required',
        'A withdrawal request must name the consent it concerns'
    );
    refuses(
        fn () => $service->recordRequest('student', $studentId, 'withdraw_consent', $replacementId, 'Please stop using my phone number.', date('Y-m-d'), $adminId),
        'consent_subject_mismatch',
        'A withdrawal request cannot name another person\'s consent'
    );
    refuses(
        fn () => $service->recordRequest('guardian', $guardianId, 'access', $replacementId, 'Please send me a copy of my data.', date('Y-m-d'), $adminId),
        'unexpected_consent',
        'An access request cannot carry an unrelated consent link'
    );
    refuses(
        fn () => $service->recordRequest('guardian', $guardianId, 'access', null, 'short', date('Y-m-d'), $adminId),
        'details_required',
        'A request without a real description is refused'
    );
    refuses(
        fn () => $service->recordRequest('guardian', $guardianId, 'access', null, 'Please send me a copy of my data.', date('Y-m-d', strtotime('+1 day')), $adminId),
        'future_date',
        'A future received date is refused'
    );

    $accessId = $service->recordRequest(
        'guardian',
        $guardianId,
        'access',
        null,
        'Please send me a copy of the data held about my family.',
        date('Y-m-d'),
        $adminId
    );
    $access = $db->query("SELECT * FROM privacy_requests WHERE id = {$accessId}")->fetch();
    check((string) $access['status'] === 'received', 'A new request starts received');
    check(
        preg_match('/^DSR-\d{8}-[0-9A-F]{8}$/', (string) $access['reference']) === 1,
        'The request carries a readable reference',
        (string) $access['reference']
    );
    refuses(
        fn () => $service->decideRequest($access, 'fulfilled', 'Sent by email', $adminId),
        'invalid_transition',
        'A request cannot be decided before identity is verified'
    );
    refuses(
        fn () => $service->verifyRequest($access, 'seen', $adminId),
        'verification_note_required',
        'A verification without a real note is refused'
    );
    $service->verifyRequest($access, 'Guardian attended in person with national ID', $adminId);
    $access = $db->query("SELECT * FROM privacy_requests WHERE id = {$accessId}")->fetch();
    check((string) $access['status'] === 'verified', 'Verification moves the request to verified');
    check((string) $access['verified_on'] === date('Y-m-d'), 'The verification is dated');
    check(str_contains((string) $access['verification_note'], 'national ID'), 'The identity check is described');
    refuses(
        fn () => $service->verifyRequest($access, 'A second attempt to verify', $adminId),
        'invalid_transition',
        'A request cannot be verified twice'
    );
    refuses(
        fn () => $service->decideRequest($access, 'fulfilled', 'no', $adminId),
        'decision_note_required',
        'A decision without a real reason is refused'
    );
    $service->decideRequest($access, 'refused', 'The requested copy would disclose another person\'s data.', $adminId);
    $access = $db->query("SELECT * FROM privacy_requests WHERE id = {$accessId}")->fetch();
    check((string) $access['status'] === 'refused', 'A refusal is recorded');
    check((int) $access['decided_by'] === $adminId, 'The deciding officer is named');
    check((string) $access['decided_on'] === date('Y-m-d'), 'The decision is dated');

    // Fulfilling a withdrawal request withdraws the consent in the same unit
    // of work.
    $withdrawRequestId = $service->recordRequest(
        'guardian',
        $guardianId,
        'withdraw_consent',
        $replacementId,
        'Please stop using my phone number for school messages.',
        date('Y-m-d'),
        $adminId
    );
    $withdrawRequest = $db->query("SELECT * FROM privacy_requests WHERE id = {$withdrawRequestId}")->fetch();
    $service->verifyRequest($withdrawRequest, 'Guardian confirmed by callback on the registered number', $adminId);
    $withdrawRequest = $db->query("SELECT * FROM privacy_requests WHERE id = {$withdrawRequestId}")->fetch();
    $service->decideRequest($withdrawRequest, 'fulfilled', 'Consent withdrawn and confirmed to the guardian', $adminId);
    $consentAfter = $db->query("SELECT * FROM privacy_consents WHERE id = {$replacementId}")->fetch();
    $withdrawRequest = $db->query("SELECT * FROM privacy_requests WHERE id = {$withdrawRequestId}")->fetch();
    check((string) $consentAfter['withdrawn_on'] === date('Y-m-d'), 'Fulfilment withdraws the named consent');
    check(str_contains((string) $consentAfter['withdrawn_reason'], (string) $withdrawRequest['reference']), 'The consent records which request withdrew it');
    check((string) $withdrawRequest['status'] === 'fulfilled', 'The request is fulfilled');

    // A raced decision: another officer already settled the row after this
    // officer loaded it. The consent must not be withdrawn by the loser.
    $raceConsent = $service->registerConsent(
        'guardian',
        $guardianId,
        'QA race purpose',
        'consent',
        'A purpose used to prove transaction rollback',
        'paper',
        'QA-CONSENT-RACE',
        null,
        date('Y-m-d'),
        null,
        $adminId
    );
    $raceRequestId = $service->recordRequest(
        'guardian',
        $guardianId,
        'withdraw_consent',
        $raceConsent,
        'Please withdraw the race purpose consent.',
        date('Y-m-d'),
        $adminId
    );
    $stale = $db->query("SELECT * FROM privacy_requests WHERE id = {$raceRequestId}")->fetch();
    $service->verifyRequest($stale, 'Guardian confirmed in person', $adminId);
    $stale = $db->query("SELECT * FROM privacy_requests WHERE id = {$raceRequestId}")->fetch();
    $db->exec("UPDATE privacy_requests SET status = 'fulfilled', decision_note = 'Settled by the second officer' WHERE id = {$raceRequestId}");
    refuses(
        fn () => $service->decideRequest($stale, 'fulfilled', 'This officer lost the race', $adminId),
        'invalid_transition',
        'A stale decision is refused'
    );
    $raceConsentAfter = $db->query("SELECT * FROM privacy_consents WHERE id = {$raceConsent}")->fetch();
    check($raceConsentAfter['withdrawn_on'] === null, 'A stale decision does not withdraw the consent (the unit of work rolled back)');
    check(
        (string) $db->query("SELECT decision_note FROM privacy_requests WHERE id = {$raceRequestId}")->fetchColumn() === 'Settled by the second officer',
        'The winning decision is untouched'
    );

    // ------------------------------------------------------------- incidents
    fwrite(STDOUT, "\nIncidents\n");
    refuses(
        fn () => $service->recordIncident(date('Y-m-d H:i:s', strtotime('+1 hour')), 'A future incident description', 'Names and phone numbers', null, $adminId),
        'future_date',
        'An incident cannot be discovered in the future'
    );
    refuses(
        fn () => $service->recordIncident(date('Y-m-d H:i:s'), 'Short', 'Names', null, $adminId),
        'description_required',
        'An incident without a real description is refused'
    );
    refuses(
        fn () => $service->recordIncident(date('Y-m-d H:i:s'), 'A mailing list exposed the guardian addresses', 'Names', 0, $adminId),
        'invalid_record_count',
        'A breach estimated at zero records is refused'
    );

    $discovered = date('Y-m-d H:i:s', strtotime('-3 hours'));
    $incidentId = $service->recordIncident(
        $discovered,
        'A mailing list exposed guardian addresses to the wrong recipients.',
        'Guardian names, phone numbers and email addresses',
        42,
        $adminId
    );
    $incident = $db->query("SELECT * FROM privacy_incidents WHERE id = {$incidentId}")->fetch();
    check((string) $incident['status'] === 'open', 'A new incident starts open');
    check((string) $incident['discovered_at'] === $discovered, 'The discovery moment is kept as reported');
    check((int) $incident['estimated_records'] === 42, 'The estimated record count is kept');
    check($incident['notified_center_at'] === null && $incident['notified_subjects_at'] === null, 'Discovery is not the same fact as notification');
    refuses(
        fn () => $service->closeIncident($incident, $adminId),
        'invalid_transition',
        'An incident cannot be closed before it is contained'
    );
    refuses(
        fn () => $service->containIncident($incident, 'short', $adminId),
        'containment_required',
        'A containment without a real action is refused'
    );
    $service->containIncident($incident, 'Recalled the message and reset the list to blind copy.', $adminId);
    $incident = $db->query("SELECT * FROM privacy_incidents WHERE id = {$incidentId}")->fetch();
    check((string) $incident['status'] === 'contained', 'Containment moves the incident forward');
    check(str_contains((string) $incident['containment'], 'Recalled'), 'The containment action is recorded');
    check($incident['contained_at'] !== null, 'The moment of containment is dated');

    $service->notifyIncident($incident, 'center', $adminId);
    $incident = $db->query("SELECT * FROM privacy_incidents WHERE id = {$incidentId}")->fetch();
    check($incident['notified_center_at'] !== null, 'The regulator notification is dated');
    check(
        strtotime((string) $incident['notified_center_at']) >= strtotime($discovered),
        'Notification cannot precede discovery'
    );
    refuses(
        fn () => $service->notifyIncident($incident, 'center', $adminId),
        'already_notified',
        'The regulator is recorded once'
    );
    $service->notifyIncident($incident, 'subjects', $adminId);
    $incident = $db->query("SELECT * FROM privacy_incidents WHERE id = {$incidentId}")->fetch();
    check($incident['notified_subjects_at'] !== null, 'The subject notification is dated separately');
    $service->closeIncident($incident, $adminId);
    $incident = $db->query("SELECT * FROM privacy_incidents WHERE id = {$incidentId}")->fetch();
    check((string) $incident['status'] === 'closed' && $incident['closed_at'] !== null, 'Closure dates the incident');

    $auditCount = (int) $db->query(
        "SELECT COUNT(*) FROM activity_logs WHERE action LIKE 'privacy.%' AND entity_type IN ('privacy_consent','privacy_request','privacy_incident')"
    )->fetchColumn();
    check($auditCount >= 12, 'Every privacy move is audited', (string) $auditCount);

    // ------------------------------------------------------------- structure
    fwrite(STDOUT, "\nStructure\n");
    $stateSets = [];
    foreach ($db->query(
        "SELECT TABLE_NAME AS t, COLUMN_TYPE AS ct FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('privacy_requests','privacy_incidents')
            AND COLUMN_NAME = 'status'"
    ) as $row) {
        preg_match_all("/'([^']+)'/", (string) $row['ct'], $matches);
        $states = $matches[1];
        sort($states);
        $stateSets[(string) $row['t']] = $states;
    }
    check(
        ($stateSets['privacy_requests'] ?? []) === ['fulfilled', 'received', 'refused', 'verified'],
        'A request state is one of the four declared enum values',
        implode(',', $stateSets['privacy_requests'] ?? [])
    );
    check(
        ($stateSets['privacy_incidents'] ?? []) === ['closed', 'contained', 'open'],
        'An incident state is one of the three declared enum values',
        implode(',', $stateSets['privacy_incidents'] ?? [])
    );

    $deletions = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app'));
    foreach ($files as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $source = (string) file_get_contents($file->getPathname());
        if (preg_match('/DELETE\s+FROM\s+privacy_/i', $source) === 1) {
            $deletions[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        }
    }
    check($deletions === [], 'No application code deletes a privacy row', implode(', ', $deletions));

    $index = (string) file_get_contents($root . '/public/index.php');
    preg_match_all('/\$router->(get|post)\(\s*\'(\/privacy[^\']*)\'[^;]*;/', $index, $routes, PREG_SET_ORDER);
    check(count($routes) >= 12, 'Every privacy screen and action is routed', (string) count($routes));
    $unguarded = [];
    foreach ($routes as $route) {
        if (!str_contains($route[0], "RoleGuardMiddleware::requiresPermission('privacy.")) {
            $unguarded[] = $route[2];
        }
    }
    check($unguarded === [], 'Every privacy route carries its privacy permission', implode(', ', $unguarded));
    $unprotected = [];
    foreach ($routes as $route) {
        if ($route[1] === 'post' && !str_contains($route[0], '$csrf')) {
            $unprotected[] = $route[2];
        }
    }
    check($unprotected === [], 'Every privacy mutation runs through CSRF', implode(', ', $unprotected));

    $en = require $root . '/lang/en.php';
    $ar = require $root . '/lang/ar.php';
    $enKeys = array_values(array_filter(array_keys($en), static fn (string $key): bool => str_starts_with($key, 'privacy.')));
    $arKeys = array_values(array_filter(array_keys($ar), static fn (string $key): bool => str_starts_with($key, 'privacy.')));
    sort($enKeys);
    sort($arKeys);
    check($enKeys === $arKeys, 'Both locales define exactly the same privacy strings', implode(', ', array_diff($enKeys, $arKeys)));
    $empty = array_values(array_filter($enKeys, static fn (string $key): bool => trim((string) $en[$key]) === '' || trim((string) $ar[$key]) === ''));
    check($empty === [], 'No privacy string is left blank', implode(', ', $empty));
    check(count($enKeys) >= 120, 'The register is fully worded in both languages', (string) count($enKeys));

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
