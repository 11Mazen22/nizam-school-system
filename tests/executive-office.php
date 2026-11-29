<?php

declare(strict_types=1);

/** Executive Office contract and lifecycle tests (core + documents + delegations). Runs in one transaction and rolls back. */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\ExecutiveDocumentRepository;
use App\Repositories\ExecutiveRepository;
use App\Repositories\ExecutiveTaskRepository;
use App\Services\ExecutiveAuthorityService;
use App\Services\ExecutiveCorrespondenceService;
use App\Services\ExecutiveDecisionService;
use App\Services\ExecutiveDocumentService;
use App\Services\ExecutiveDelegationService;
use App\Services\ExecutiveMeetingService;
use App\Repositories\ExecutiveRequestRepository;
use App\Services\ExecutiveRequestService;
use App\Services\ExecutiveService;
use App\Services\ExecutiveSetupService;
use App\Services\Documents\DocumentEngine;
use App\Services\ExecutiveTaskService;
use App\Services\SettingsService;
use App\Services\UploadService;

$passed = 0;
$failed = 0;
$failures = [];
$documentTestFiles = [];
$temporarySourceFiles = [];

/** Record one stored upload path returned by the service, never a directory. */
function recordDocumentTestFile(string $storedName): void
{
    global $documentTestFiles;
    if ($storedName !== '') {
        $documentTestFiles[] = $storedName;
    }
}

function recordTemporarySource(string $path): string
{
    global $temporarySourceFiles;
    $temporarySourceFiles[] = $path;
    return $path;
}

function check(bool $condition, string $label): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");
        return;
    }
    $failed++;
    $failures[] = $label;
    fwrite(STDOUT, "  FAIL  {$label}\n");
}

function expectFailure(callable $fn, string $message, string $label): void
{
    try {
        $fn();
        check(false, $label . ' (expected failure)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $message, $label);
    }
}

function asUser(int $id, array $permissions): void
{
    $_SESSION['user_id'] = $id;
    $_SESSION['permissions'] = $permissions;
}

$db = Database::connection();
$db->beginTransaction();
$aborted = null;

try {
    fwrite(STDOUT, "Executive Office lifecycle tests\n" . str_repeat('=', 60) . "\n");

    $adminId = (int) $db->query("SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1")->fetchColumn();
    if ($adminId <= 0) {
        throw new RuntimeException('No active admin user available for the test.');
    }

    $allExecutivePermissions = array_map(
        static fn (array $row): string => (string) $row['code'],
        $db->query("SELECT code FROM permissions WHERE module = 'executive' ORDER BY code")->fetchAll()
    );
    check(count($allExecutivePermissions) === 18, '18 executive permissions are registered');
    check(in_array('executive.configure', $allExecutivePermissions, true), 'configuration permission exists');
    check(in_array('executive.tasks.review', $allExecutivePermissions, true), 'task review permission exists');
    check(in_array('executive.documents.view', $allExecutivePermissions, true), 'document view permission exists');
    check(in_array('executive.delegations.view', $allExecutivePermissions, true), 'delegation view permission exists');

    $staffRoleId = (int) $db->query("SELECT id FROM roles WHERE code = 'staff'")->fetchColumn();
    $staffGrants = array_map(
        static fn (array $row): string => (string) $row['code'],
        $db->query("SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = {$staffRoleId} AND p.module = 'executive' ORDER BY p.code")->fetchAll()
    );
    check($staffGrants === ['executive.delegations.view', 'executive.view'], 'staff role receives view and delegation visibility only');
    $adminGrants = (int) $db->query("SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id JOIN roles r ON r.id = rp.role_id WHERE r.code = 'admin' AND p.module = 'executive'")->fetchColumn();
    check($adminGrants === 18, 'admin receives every executive permission');

    $suffix = substr(bin2hex(random_bytes(3)), 0, 6);
    $stmt = $db->prepare("INSERT INTO users (username, password_hash, full_name, email, role_id, is_active, created_at, updated_at) VALUES (:u, :p, :n, :e, :r, 1, NOW(), NOW())");
    $stmt->execute(['u' => 'exec_staff_' . $suffix, 'p' => password_hash('TestOnly!2026', PASSWORD_DEFAULT), 'n' => 'Executive Test Staff', 'e' => 'exec_' . $suffix . '@example.test', 'r' => $staffRoleId]);
    $staffId = (int) $db->lastInsertId();
    $stmt->execute(['u' => 'exec_other_' . $suffix, 'p' => password_hash('TestOnly!2026', PASSWORD_DEFAULT), 'n' => 'Executive Other Staff', 'e' => 'exec_other_' . $suffix . '@example.test', 'r' => $staffRoleId]);
    $otherStaffId = (int) $db->lastInsertId();

    asUser($adminId, $allExecutivePermissions);
    $executive = new ExecutiveService();
    $org = new ExecutiveRepository();
    $tasks = new ExecutiveTaskRepository();
    $taskService = new ExecutiveTaskService();
    $docRepo = new ExecutiveDocumentRepository();
    $docService = new ExecutiveDocumentService();
    $delegateService = new ExecutiveDelegationService();
    $delegateRepo = new \App\Repositories\ExecutiveDelegationRepository();

    $positionId = (int) $db->query("SELECT id FROM executive_positions WHERE code = 'executive_coordinator'")->fetchColumn();
    check($positionId > 0, 'suggested position templates were seeded');
    $departmentId = $executive->saveDepartment(null, 'Test Governance', 'حوكمة اختبارية', 'test_gov_' . $suffix, null, true);
    $adminMembership = $executive->saveMembership(null, $adminId, null, $positionId, $departmentId, date('Y-m-d'), null, 'active', 'Test membership');
    $staffMembership = $executive->saveMembership(null, $staffId, null, $positionId, $departmentId, date('Y-m-d'), null, 'active', 'Test membership');
    $otherMembership = $executive->saveMembership(null, $otherStaffId, null, $positionId, $departmentId, date('Y-m-d'), null, 'active', 'Test membership');
    check($adminMembership > 0 && $staffMembership > 0 && $otherMembership > 0, 'test memberships link existing user accounts');
    expectFailure(
        static fn () => $executive->saveMembership(null, $staffId, null, $positionId, $departmentId, date('Y-m-d'), null, 'active', ''),
        'duplicate',
        'overlapping active membership is rejected'
    );

    $taskId = $taskService->create([
        'title' => 'Test executive assignment',
        'description' => 'Lifecycle test',
        'priority' => 'high',
        'department_id' => $departmentId,
        'assignee_membership_id' => $staffMembership,
        'due_on' => date('Y-m-d', strtotime('+2 days')),
    ]);
    $task = $tasks->find($taskId);
    check($task !== null && $task['status'] === 'assigned', 'task is created assigned to its owner');
    check(str_starts_with((string) $task['reference'], 'EXE-T-'), 'task receives a reference number');

    $staffPermissions = ['executive.view'];
    asUser($staffId, $staffPermissions);
    check($taskService->canView($task), 'assignee can view the task');
    expectFailure(static fn () => $taskService->create(['title' => 'Unauthorised']), 'forbidden', 'staff cannot create executive tasks');
    $taskService->updateProgress($task, 40, 'Started');
    $task = $tasks->find($taskId);
    check((int) $task['progress'] === 40, 'assignee updates progress');
    $taskService->changeStatus($task, 'acknowledged');
    $task = $tasks->find($taskId);
    $taskService->changeStatus($task, 'in_progress');
    $task = $tasks->find($taskId);
    $taskService->changeStatus($task, 'awaiting_review', 'Ready for review');
    $task = $tasks->find($taskId);
    check($task['status'] === 'awaiting_review', 'assignee submits the task for review');
    expectFailure(static fn () => $taskService->verify($task, 'Self approval'), 'forbidden', 'assignee cannot verify their own completion');

    asUser($otherStaffId, $staffPermissions);
    check(!$taskService->canView($task), 'unrelated staff cannot view the task');

    asUser($adminId, $allExecutivePermissions);
    $taskService->verify($task, 'Checked');
    $task = $tasks->find($taskId);
    check($task['status'] === 'completed' && (int) $task['progress'] === 100, 'authorised verification completes the task');
    check((int) $task['verified_by'] === $adminId, 'verifier identity is preserved');
    expectFailure(static fn () => $taskService->updateProgress($task, 80, 'Late change'), 'invalid_transition', 'completed task cannot silently regress');
    check(count($tasks->updates($taskId)) >= 4, 'task timeline records creation, progress, submission and verification');

    // ---- Organisation chart ----
    // The chart is a read-only rendering: it must nest departments by parent
    // and place each active member under the department their membership
    // names, without inventing anyone.
    $childDepartmentId = $executive->saveDepartment(null, 'Test Child Unit', 'وحدة تابعة اختبارية', 'test_child_' . $suffix, $departmentId, true);
    $chart = $org->organisationChart(true);
    $findNode = static function (array $nodes, int $wanted) use (&$findNode): ?array {
        foreach ($nodes as $node) {
            if ($node['id'] === $wanted) {
                return $node;
            }
            $found = $findNode($node['children'], $wanted);
            if ($found !== null) {
                return $found;
            }
        }
        return null;
    };
    $parentNode = $findNode($chart['roots'], $departmentId);
    check($parentNode !== null, 'the chart contains the test department');
    check($parentNode !== null && $findNode($parentNode['children'], $childDepartmentId) !== null, 'a child department is nested under its parent');
    check(!in_array($childDepartmentId, array_map(static fn (array $n): int => $n['id'], $chart['roots']), true), 'the child department is not also listed as a root');
    check($findNode($parentNode['children'] ?? [], $childDepartmentId)['people'] === [], 'an empty child department is drawn with no people rather than omitted');

    $peopleInParent = array_map('intval', array_column($parentNode['people'] ?? [], 'id'));
    check(in_array($adminMembership, $peopleInParent, true), 'the chart places an appointed member under their department');
    check(in_array($staffMembership, $peopleInParent, true), 'every member of the department appears, not just the first');

    $memberlessDepartmentId = $executive->saveDepartment(null, 'Test Empty Office', 'مكتب فارغ اختباري', 'test_empty_' . $suffix, null, true);
    $emptyNode = $findNode($org->organisationChart(true)['roots'], $memberlessDepartmentId);
    check($emptyNode !== null && $emptyNode['people'] === [], 'a department with no members still appears in the chart');

    $inactiveDepartmentId = $executive->saveDepartment(null, 'Test Retired Office', 'مكتب ملغى اختباري', 'test_retired_' . $suffix, null, false);
    check($findNode($org->organisationChart(true)['roots'], $inactiveDepartmentId) === null, 'the active chart omits an inactive department');
    $fullChart = $org->organisationChart(false);
    $retiredNode = $findNode($fullChart['roots'], $inactiveDepartmentId);
    check($retiredNode !== null && $retiredNode['is_active'] === false, 'the full chart keeps an inactive department, marked inactive');
    check($fullChart['total_departments'] >= $chart['total_departments'], 'the full chart counts every department it draws');

    // ---- Document lifecycle ----
    $docRepo = new ExecutiveDocumentRepository();
    $docService = new ExecutiveDocumentService();

    $pdfPath = recordTemporarySource((string) tempnam(sys_get_temp_dir(), 'nizam_doc_pdf_'));
    $pdfContents = "%PDF-1.4\n" . str_repeat("test document bytes for lifecycle check\n", 4);
    file_put_contents($pdfPath, $pdfContents);

    $docId = $docService->createFromPath([
        'title' => 'Lifecycle test document',
        'description' => 'Created by the automated document lifecycle test.',
        'category' => 'general',
        'confidentiality' => 'normal',
        'owner_membership_id' => $staffMembership,
        'department_id' => $departmentId,
    ], $pdfPath, 'lifecycle-test.pdf');
    $createdVersion = $docRepo->latestVersion($docId);
    recordDocumentTestFile((string) (($createdVersion ?? [])['stored_name'] ?? ''));
    $doc = $docRepo->find($docId);
    check($doc !== null && str_starts_with((string) $doc['reference'], 'EXE-DOC-'), 'document receives a reference number');
    check((int) $doc['version_count'] === 1, 'document starts with one version');
    $versions = $docRepo->versions($docId);
    check(count($versions) === 1 && (string) $versions[0]['original_name'] === 'lifecycle-test.pdf', 'document version records original name');

    $updatedDoc = $docRepo->find($docId);
    $docService->updateMeta($updatedDoc, [
        'title' => 'Lifecycle test document (updated)',
        'description' => 'Metadata updated by the automated lifecycle test.',
        'category' => 'decision',
        'confidentiality' => 'normal',
        'owner_membership_id' => null,
        'department_id' => null,
    ]);
    $updatedDoc = $docRepo->find($docId);
    check($updatedDoc['title'] === 'Lifecycle test document (updated)' && $updatedDoc['category'] === 'decision', 'document metadata can be updated');

    // Restricted document access is a real permission boundary, not just a form option.
    $restrictedPdfPath = recordTemporarySource((string) tempnam(sys_get_temp_dir(), 'nizam_doc_restricted_'));
    file_put_contents($restrictedPdfPath, "%PDF-1.4\nrestricted document bytes\n");
    $restrictedDocId = $docService->createFromPath([
        'title' => 'Restricted test document',
        'description' => 'Created by the automated document lifecycle test.',
        'category' => 'general',
        'confidentiality' => 'restricted',
    ], $restrictedPdfPath, 'restricted-test.pdf');
    $restrictedVersion = $docRepo->latestVersion($restrictedDocId);
    recordDocumentTestFile((string) (($restrictedVersion ?? [])['stored_name'] ?? ''));
    $restrictedDoc = $docRepo->find($restrictedDocId);
    check($restrictedDoc !== null && $restrictedDoc['confidentiality'] === 'restricted', 'restricted document is created by an authorised holder');
    // An ordinary executive viewer with document visibility, but not the
    // confidential permission, must still be denied restricted bytes.
    asUser($staffId, ['executive.view', 'executive.documents.view']);
    expectFailure(
        static function () use ($docService, $restrictedDoc) {
            $docService->download($restrictedDoc);
        },
        'forbidden',
        'restricted document is not downloadable by a viewer without the confidential permission'
    );

    // Version history and versioned download (a document manager action).
    asUser($adminId, $allExecutivePermissions);
    $csvPath = recordTemporarySource((string) tempnam(sys_get_temp_dir(), 'nizam_doc_csv_'));
    $csvContents = "id,name\n1,first\n";
    file_put_contents($csvPath, $csvContents);
    $doc = $docRepo->find($docId);
    $versionNo = $docService->addVersionFromPath($doc, $csvPath, 'lifecycle-update.csv');
    $latest = $docRepo->latestVersion($docId);
    recordDocumentTestFile((string) (($latest ?? [])['stored_name'] ?? ''));
    check((int) $latest['version_no'] === $versionNo && (string) $latest['original_name'] === 'lifecycle-update.csv', 'second version is recorded with its own original name');
    $download = $docService->download($doc, $versionNo);
    check($download['version'] === $versionNo && $download['mime'] === 'text/csv'
        && $download['bytes'] === $csvContents
        && hash_equals(hash('sha256', $csvContents), $download['checksum']), 'versioned download returns the correct version, bytes and checksum');
    $latestDownload = $docService->download($doc);
    check($latestDownload['version'] === (int) $latest['version_no']
        && $latestDownload['bytes'] === $csvContents, 'latest download returns the newest version without an explicit version number');

    $doc = $docRepo->find($docId);
    $docService->link($doc, 'task', (int) $taskId);
    check(count($docRepo->forEntity('task', (int) $taskId)) === 1, 'document is linked from the source record');
    check(count($docRepo->links($docId)) === 1, 'document shows its link in its own history');
    $docService->unlink($doc, 'task', (int) $taskId);
    check(count($docRepo->forEntity('task', (int) $taskId)) === 0, 'document link can be removed');
    $nonexistentDocService = $docService;
    expectFailure(
        static function () use ($nonexistentDocService, $doc) {
            $nonexistentDocService->link($doc, 'nonexistent', 123);
        },
        'validation',
        'linking a document to a nonexistent record is rejected'
    );

    // ---- Attaching evidence from the record itself ----
    // A task or letter can take its own file in one step, so staff never have
    // to create a document elsewhere and then find it in a link picker.
    $attachPath = recordTemporarySource((string) tempnam(sys_get_temp_dir(), 'nizam_attach_'));
    $attachBytes = "%PDF-1.4\ntask evidence bytes\n";
    file_put_contents($attachPath, $attachBytes);
    $attachedDocId = $docService->attachToMatterFromPath('task', (int) $taskId, [
        'title' => 'Evidence attached from the task',
        'description' => 'Attached by the automated test.',
        'category' => 'general',
        'confidentiality' => 'normal',
    ], $attachPath, 'task-evidence.pdf');
    $attachedVersion = $docRepo->latestVersion($attachedDocId);
    recordDocumentTestFile((string) (($attachedVersion ?? [])['stored_name'] ?? ''));
    check($attachedDocId > 0, 'a file can be attached from the task itself');
    check(count($docRepo->forEntity('task', (int) $taskId)) === 1, 'the attached file is linked to the task');
    $attachedDoc = $docRepo->find($attachedDocId);
    check($attachedDoc !== null && str_starts_with((string) $attachedDoc['reference'], 'EXE-DOC-'), 'an attached file is a normal executive document with a reference');
    check(count($docRepo->versions($attachedDocId)) === 1, 'an attached file gets its first version');
    check(
        (int) $db->query("SELECT COUNT(*) FROM executive_document_links WHERE document_id = {$attachedDocId} AND entity_type = 'task' AND entity_id = {$taskId}")->fetchColumn() === 1,
        'the attachment produces exactly one link row'
    );

    expectFailure(
        static function () use ($docService, $attachPath) {
            $docService->attachToMatterFromPath('task', 999999, [
                'title' => 'Orphan evidence',
                'category' => 'general',
                'confidentiality' => 'normal',
            ], $attachPath, 'orphan.pdf');
        },
        'not_found',
        'attaching to a task that does not exist is refused'
    );
    expectFailure(
        static function () use ($docService, $attachPath, $taskId) {
            $docService->attachToMatterFromPath('nonsense', (int) $taskId, [
                'title' => 'Wrong kind',
                'category' => 'general',
                'confidentiality' => 'normal',
            ], $attachPath, 'wrong.pdf');
        },
        'validation',
        'attaching to an unsupported record type is refused'
    );

    // A viewer without the manage permission cannot attach, even to a record
    // they can see.
    asUser($staffId, ['executive.view', 'executive.documents.view']);
    expectFailure(
        static function () use ($docService, $attachPath, $taskId) {
            $docService->attachToMatterFromPath('task', (int) $taskId, [
                'title' => 'Sneaky evidence',
                'category' => 'general',
                'confidentiality' => 'normal',
            ], $attachPath, 'sneaky.pdf');
        },
        'forbidden',
        'attaching evidence requires the document manage permission'
    );
    asUser($adminId, $allExecutivePermissions);

    // Archive removes it from active views and blocks further versions.
    $docService->setArchived($doc, true);
    $archivedDoc = $docRepo->find($docId);
    check($archivedDoc['status'] === 'archived', 'document can be archived');
    asUser($staffId, $staffPermissions);
    $archivedView = $docRepo->paginate(['status' => 'active']);
    check(empty(array_filter($archivedView['rows'], static fn ($r): bool => (int) $r['id'] === $docId)), 'archived document is excluded from the active list');
    asUser($adminId, $allExecutivePermissions);
    expectFailure(
        static function () use ($docService, $archivedDoc, $csvPath) {
            $docService->addVersionFromPath($archivedDoc, $csvPath, 'after-archive.csv');
        },
        'invalid_transition',
        'archived document cannot receive new versions'
    );
    $docService->setArchived($archivedDoc, false);

    // Delegation lifecycle and live authority.
    $today = date('Y-m-d');
    $futureStart = date('Y-m-d', strtotime('+7 days'));
    $futureEnd = date('Y-m-d', strtotime('+21 days'));
    $endDate = date('Y-m-d', strtotime('+14 days'));

    $approvalsDelegationId = $delegateService->create([
        'delegator_membership_id' => $adminMembership,
        'delegate_membership_id' => $staffMembership,
        'scope' => 'approvals',
        'starts_on' => $today,
        'ends_on' => $endDate,
        'reason' => 'Delegated for the automated lifecycle test.',
    ]);
    $approvalsDelegation = $delegateRepo->find($approvalsDelegationId);
    check($approvalsDelegation['status'] === 'active' && (int) $approvalsDelegation['approved_by'] === $adminId, 'today-start scope approvals delegation becomes active immediately');

    asUser($staffId, ['executive.view']);
    check((new ExecutiveAuthorityService())->can('executive.decisions.approve'), 'delegated staff gains decision-approval authority');
    check(!((new ExecutiveAuthorityService())->can('executive.tasks.manage')), 'delegated staff does not gain task-management authority from an approvals delegation');
    check((new ExecutiveAuthorityService())->can('executive.decisions.view'), 'scope approvals also grants decision visibility');

    asUser($adminId, $allExecutivePermissions);
    $delegateService->revoke($approvalsDelegationId, 'Test revocation ended this delegation.');
    $approvalsDelegation = $delegateRepo->find($approvalsDelegationId);
    check($approvalsDelegation['status'] === 'revoked', 'revoked delegation is recorded');
    asUser($staffId, ['executive.view']);
    check(!(new ExecutiveAuthorityService())->can('executive.decisions.approve'), 'revoked delegation denies authority immediately');

    // Future-start delegation is not yet active today.
    asUser($adminId, $allExecutivePermissions);
    $futureDelegationId = $delegateService->create([
        'delegator_membership_id' => $adminMembership,
        'delegate_membership_id' => $staffMembership,
        'scope' => 'tasks',
        'starts_on' => $futureStart,
        'ends_on' => $futureEnd,
        'reason' => 'Future start for the automated lifecycle test.',
    ]);
    $futureDelegation = $delegateRepo->find($futureDelegationId);
    check($futureDelegation['status'] === 'pending' && (int) $futureDelegation['approved_by'] === $adminId, 'future-start delegation is recorded as pending');
    asUser($staffId, ['executive.view']);
    check(!(new ExecutiveAuthorityService())->can('executive.tasks.review'), 'future-start delegation does not grant authority today');
    asUser($adminId, $allExecutivePermissions);
    expectFailure(
        static function () use ($delegateService, $adminMembership, $staffMembership, $futureStart, $futureEnd) {
            $delegateService->create([
                'delegator_membership_id' => $adminMembership,
                'delegate_membership_id' => $staffMembership,
                'scope' => 'tasks',
                'starts_on' => $futureStart,
                'ends_on' => $futureEnd,
                'reason' => 'Would overlap.',
            ]);
        },
        'duplicate',
        'overlapping future delegation is rejected'
    );

    // Delegated approval attribution on a decision.
    $decisionService = new ExecutiveDecisionService();
    $decisionId = $decisionService->create([
        'subject' => 'Delegation attribution decision',
        'body' => 'A decision reviewed by a delegated user in the automated test.',
        'department_id' => $departmentId,
        'owner_membership_id' => $staffMembership,
        'due_on' => date('Y-m-d', strtotime('+10 days')),
    ]);
    $decision = (new \App\Repositories\ExecutiveDecisionRepository())->find($decisionId);
    $decisionService->act($decision, 'submit');
    $decision = (new \App\Repositories\ExecutiveDecisionRepository())->find($decisionId);
    check($decision['status'] === 'review', 'decision can be submitted to review');

    $adminQueue = (new \App\Services\ExecutiveApprovalService())->queue();
    check(
        in_array($decisionId, array_map('intval', array_column($adminQueue['decisions'], 'id')), true),
        'approval centre lists a decision awaiting approval'
    );
    asUser($staffId, ['executive.view']);
    $plainQueue = (new \App\Services\ExecutiveApprovalService())->queue();
    check(
        $plainQueue['can']['decisions'] === false && $plainQueue['decisions'] === [],
        'approval centre hides decisions the member cannot approve'
    );

    asUser($adminId, $allExecutivePermissions);
    $delegateService->create([
        'delegator_membership_id' => $adminMembership,
        'delegate_membership_id' => $staffMembership,
        'scope' => 'approvals',
        'starts_on' => $today,
        'ends_on' => $endDate,
        'reason' => 'Delegated for decision attribution test.',
    ]);
    asUser($staffId, ['executive.view']);
    // A fresh service instance mirrors a new request: delegated authority is
    // resolved live for the current session rather than reused from the
    // administrator context that drafted the decision.
    $delegatedDecisionService = new ExecutiveDecisionService();
    $delegatedDecisionService->act($decision, 'approve', 'Approved under delegated authority');
    $decision = (new \App\Repositories\ExecutiveDecisionRepository())->find($decisionId);
    check($decision['status'] === 'approved' && (int) $decision['approved_by'] === $staffId && (int) $decision['approved_for_user_id'] === $adminId, 'delegated approval records both the actor and the office holder');
    $actions = (new \App\Repositories\ExecutiveDecisionRepository())->actions($decisionId);
    $delegatedActionVisible = false;
    foreach ($actions as $action) {
        if ((int) ($action['acting_for_user_id'] ?? 0) === $adminId) {
            $delegatedActionVisible = true;
            break;
        }
    }
    check($delegatedActionVisible, 'delegated approval is visible in the approval history');

    // Delegated request decision attribution.
    $requestService = new ExecutiveRequestService();
    $requestId = $requestService->create([
        'subject' => 'Delegation attribution request',
        'description' => 'A request decided by a delegated user in the automated test.',
        'category' => 'administrative',
        'department_id' => $departmentId,
        'due_on' => date('Y-m-d', strtotime('+10 days')),
    ]);
    $requestRepo = new \App\Repositories\ExecutiveRequestRepository();
    $request = $requestRepo->find($requestId);
    $requestService->assign($request, $staffId);
    $request = $requestRepo->find($requestId);
    check($request['status'] === 'review', 'request is routed to the delegated reviewer');
    asUser($staffId, ['executive.view']);
    $delegatedQueue = (new \App\Services\ExecutiveApprovalService())->queue();
    check(
        $delegatedQueue['can']['requests'] === true
        && in_array($requestId, array_map('intval', array_column($delegatedQueue['requests'], 'id')), true),
        'delegated authority puts a routed request in the approval centre'
    );
    $requestService->decide($request, true, 'Approved under delegated authority');
    $request = $requestRepo->find($requestId);
    check((int) $request['decided_by'] === $staffId && (int) $request['decided_for_user_id'] === $adminId, 'delegated request decision records both the actor and the office holder');

    asUser($adminId, $allExecutivePermissions);
    $decisionService = new ExecutiveDecisionService();
    expectFailure(
        static fn () => $decisionService->act($decision, 'reject', 'Invalid transition check'),
        'invalid_transition',
        'an approved decision cannot be rejected'
    );
    $decision = (new \App\Repositories\ExecutiveDecisionRepository())->find($decisionId);
    check($decision['status'] === 'approved', 'the rejected transition left the approved decision unchanged');

    $reminderTask = $taskService->create([
        'title' => 'Reminder test task',
        'priority' => 'normal',
        'assignee_membership_id' => $staffMembership,
        'due_on' => date('Y-m-d', strtotime('+1 day')),
    ]);
    $sentFirst = (new ExecutiveService())->runReminders();
    check($sentFirst >= 1, 'due-soon reminder is generated');
    $sentSecond = (new ExecutiveService())->runReminders();
    check($sentSecond === 0, 'reminder run is idempotent');

    // The reminder lead time is a real setting consumed by runReminders(): a
    // task outside the window stays quiet until the window is widened.
    $leadTask = $taskService->create([
        'title' => 'Lead time reminder test task',
        'priority' => 'normal',
        'assignee_membership_id' => $staffMembership,
        'due_on' => date('Y-m-d', strtotime('+5 days')),
    ]);
    $reminderRows = static fn (int $id, int $threshold): int => (int) $db->query(
        "SELECT COUNT(*) FROM executive_reminders WHERE entity_type = 'task_due' AND entity_id = {$id} AND threshold_days = {$threshold}"
    )->fetchColumn();
    SettingsService::set(ExecutiveSetupService::REMINDER_DAYS, 3, 'int');
    (new ExecutiveService())->runReminders();
    check($reminderRows($leadTask, 3) === 0, 'a task beyond the configured reminder lead time is not reminded');
    SettingsService::set(ExecutiveSetupService::REMINDER_DAYS, 7, 'int');
    (new ExecutiveService())->runReminders();
    check($reminderRows($leadTask, 7) === 1, 'widening the reminder lead time brings the task into the window');
    SettingsService::set(ExecutiveSetupService::REMINDER_DAYS, 3, 'int');

    $audit = (int) $db->query("SELECT COUNT(*) FROM activity_logs WHERE entity_type = 'executive_task' AND entity_id = {$taskId}")->fetchColumn();
    check($audit >= 2, 'critical task actions are written to the audit log');
    $auditPage = $org->audit(['q' => 'Executive task created'], 1);
    check($auditPage['total'] >= 1 && $auditPage['rows'] !== [], 'the Executive audit viewer searches descriptions and actions');
    $taskAudit = $org->audit(['entity_type' => 'executive_task'], 1, 10);
    check($taskAudit['total'] >= $audit && count($taskAudit['rows']) <= 10, 'the Executive audit viewer filters and paginates its own entity namespace');
    $auditFacets = $org->auditFacets();
    check(in_array('executive_task', $auditFacets['entity_types'], true), 'the Executive audit viewer publishes only real filter facets');

    asUser($adminId, $allExecutivePermissions);

    // Regression: the request register referenced a joined alias that was never
    // declared, so /executive/requests answered 500 for every user.
    $requestRepo = new ExecutiveRequestRepository();
    $requestId = (new ExecutiveRequestService())->create([
        'subject' => 'Administrative request test',
        'description' => 'Regression coverage for the register query',
        'category' => 'administrative',
        'department_id' => $departmentId,
        'priority' => 'normal',
        'due_on' => '',
    ]);
    $register = $requestRepo->paginate([], $adminId, true, 1);
    $listed = array_values(array_filter($register['rows'], static fn (array $row): bool => (int) $row['id'] === $requestId));
    check($listed !== [], 'administrative request register lists the created request');
    check($listed !== [] && array_key_exists('decided_for_name', $listed[0]), 'request register resolves the acting-for join');
    $single = $requestRepo->find($requestId);
    check($single !== null && array_key_exists('decider_name', $single), 'single request resolves its decider join');

    $correspondenceId = (new ExecutiveCorrespondenceService())->create([
        'direction' => 'outgoing',
        'subject' => 'Correspondence document test',
        'sender' => 'Executive Office',
        'recipient' => 'Education Directorate',
        'doc_date' => date('Y-m-d'),
        'department_id' => $departmentId,
        'confidentiality' => 'normal',
        'body' => 'Memo body rendered by the document engine.',
    ]);
    $engine = new DocumentEngine();
    $memo = $engine->html('executive-correspondence', ['id' => (string) $correspondenceId], [], false);
    check(str_contains($memo, 'Correspondence document test') && str_contains($memo, 'Memo body rendered'), 'correspondence document reproduces the memo from the register');
    $report = $engine->html('executive-report', ['from' => date('Y-m-01'), 'to' => date('Y-m-t')], [], false);
    check(str_contains($report, __('executive.reports.metric.tasks_created')), 'executive report document renders the repository metrics');

    // ------------------------------ Editing an existing membership
    // The edit path must apply the create-time guards, including the overlap
    // check with the row being edited excluded from its own conflict query.
    $secondPositionId = (int) $db->query("SELECT id FROM executive_positions WHERE id <> {$positionId} ORDER BY position_rank, id LIMIT 1")->fetchColumn();
    check($secondPositionId > 0, 'a second position template is available for the membership edit tests');
    $otherSecond = $executive->saveMembership(null, $otherStaffId, null, $secondPositionId, $departmentId, date('Y-m-d', strtotime('-5 days')), null, 'active', 'Second concurrent appointment');
    $editedStart = date('Y-m-d', strtotime('-30 days'));
    $editedEnd = date('Y-m-d', strtotime('+120 days'));
    $executive->saveMembership($adminMembership, $adminId, null, $positionId, $departmentId, $editedStart, $editedEnd, 'suspended', 'Edited by the automated test');
    $editedMembership = $org->membership($adminMembership);
    check($editedMembership['starts_on'] === $editedStart && $editedMembership['ends_on'] === $editedEnd, 'membership edit persists the membership period');
    check($editedMembership['status'] === 'suspended' && $editedMembership['notes'] === 'Edited by the automated test', 'membership edit persists status and notes');
    check((int) $editedMembership['position_id'] === $positionId && (int) $editedMembership['department_id'] === $departmentId, 'membership edit persists position and department');
    $executive->saveMembership($adminMembership, $adminId, null, $positionId, $departmentId, $editedStart, $editedEnd, 'active', 'Edited by the automated test');
    check($org->membership($adminMembership)['status'] === 'active', 'a membership being edited is excluded from its own overlap check');
    expectFailure(
        static fn () => $executive->saveMembership($otherSecond, $otherStaffId, null, $positionId, $departmentId, date('Y-m-d'), null, 'active', 'Overlaps an existing appointment'),
        'duplicate',
        'moving an appointment onto an overlapping position is rejected on edit'
    );
    expectFailure(
        static fn () => $executive->saveMembership($adminMembership, $adminId, null, $positionId, $departmentId, $editedEnd, date('Y-m-d', strtotime('-1 day')), 'active', ''),
        'validation',
        'membership edit rejects a period that ends before it starts'
    );

    $setup = new ExecutiveSetupService();
    $setupState = $setup->state();
    check(count($setupState['gates']) === 4, 'guided setup exposes four mandatory gates');
    check($setupState['ready'] === true, 'guided setup readiness opens once structure, members, coverage and roles exist');
    check(count($setupState['responsibilities']) === 7, 'guided setup covers all seven responsibility areas');
    $activatedAt = $setup->activate($adminId);
    check($activatedAt !== '' && (new ExecutiveSetupService())->state()['completed_at'] === $activatedAt, 'activation is persisted through the readiness gate');
    $db->exec("UPDATE executive_memberships SET status = 'ended'");
    check((new ExecutiveSetupService())->state()['ready'] === false, 'closing the member gate reopens the readiness block');
    expectFailure(
        static fn () => (new ExecutiveSetupService())->activate($adminId),
        'not_ready',
        'activation is refused while a mandatory gate is closed'
    );

    $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    $aborted = $e;
} finally {
    // The transaction rollback removes the database rows but never the bytes on
    // disk. Delete only the exact stored paths this run created; never glob a
    // shared upload directory.
    $uploads = new UploadService();
    foreach ($documentTestFiles as $storedName) {
        $uploads->delete($storedName);
    }
    foreach ($temporarySourceFiles as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

if ($aborted !== null) {
    fwrite(STDERR, "ABORTED: " . $aborted->getMessage() . "\n" . $aborted->getTraceAsString() . "\n");
    exit(2);
}

fwrite(STDOUT, str_repeat('-', 60) . "\n");
fwrite(STDOUT, "Rolled back all test records.\n");
fwrite(STDOUT, sprintf("%d passed, %d failed\n", $passed, $failed));
exit($failed === 0 ? 0 : 1);
