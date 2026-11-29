<?php

declare(strict_types=1);

/**
 * The guardian balance must be the invoice arithmetic, not a display choice.
 *
 * The test creates its own guardian, link and invoice inside a transaction
 * (the production database may have no guardian records yet), then asks
 * PortalService what the family portal would show. The invoice is
 * total − discount − paid, so a portal that ignores the discount or the payment
 * cannot pass. Everything is rolled back.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\PortalService;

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
    $yearId = (int) ($db->query('SELECT id FROM academic_years ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    check($yearId > 0, 'An academic year exists to bill against');

    $studentId = (int) ($db->query(
        "SELECT se.student_id FROM student_enrollments se
         WHERE se.academic_year_id = {$yearId} AND se.status = 'active'
         ORDER BY se.student_id LIMIT 1"
    )->fetchColumn() ?: 0);
    check($studentId > 0, 'An active enrolled student exists to project');

    $roleId = (int) ($db->query('SELECT id FROM roles ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    check($roleId > 0, 'A role exists for the fixture guardian account');

    if ($yearId === 0 || $studentId === 0 || $roleId === 0) {
        throw new RuntimeException('fixture prerequisites missing');
    }

    $username = 'qa_family_balance_' . bin2hex(random_bytes(4));
    $db->prepare(
        'INSERT INTO users (username, password_hash, full_name, role_id, is_active, failed_attempts, session_epoch, must_change_password, created_at, updated_at)
         VALUES (:u, :p, :n, :r, 1, 0, 1, 0, NOW(), NOW())'
    )->execute([
        'u' => $username,
        'p' => password_hash('QaPass!2026', PASSWORD_DEFAULT),
        'n' => 'QA Balance Guardian',
        'r' => $roleId,
    ]);
    $userId = (int) $db->lastInsertId();

    $db->prepare(
        "INSERT INTO guardians (full_name, phone, relationship_type, user_id, created_at, updated_at)
         VALUES (:n, :ph, 'father', :u, NOW(), NOW())"
    )->execute(['n' => 'QA Balance Guardian', 'ph' => '0000000000', 'u' => $userId]);
    $guardianId = (int) $db->lastInsertId();

    $db->prepare(
        'INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, is_emergency, can_pickup, receives_reports, created_at)
         VALUES (:s, :g, :r, 1, 1, 1, 1, NOW())'
    )->execute(['s' => $studentId, 'g' => $guardianId, 'r' => 'father']);

    $db->prepare(
        'INSERT INTO student_invoices
            (invoice_number, student_id, academic_year_id, title, total_amount, discount_amount, paid_amount, status, due_date, created_at, updated_at)
         VALUES (:n, :s, :y, :t, 1000, 100, 400, :st, :d, NOW(), NOW())'
    )->execute([
        'n' => 'QA-FAMILY-BALANCE-' . $studentId,
        's' => $studentId,
        'y' => $yearId,
        't' => 'Family balance test invoice',
        'st' => 'partial',
        'd' => date('Y-m-d', strtotime('+30 days')),
    ]);

    $portal = (new PortalService())->childProfile($studentId, $yearId, $userId);

    $expected = 0.0;
    foreach ($portal['invoices'] as $invoice) {
        if ((string) $invoice['status'] === 'cancelled') {
            continue;
        }
        $expected += (float) $invoice['total_amount']
            - (float) $invoice['discount_amount']
            - (float) $invoice['paid_amount'];
    }
    $expected = round($expected, 2);

    check(abs($expected - 500.0) < 0.01, 'The invoice leaves 500.00 (1000 − 100 − 400)');
    check(
        abs((float) $portal['balance'] - $expected) < 0.01,
        'The family portal balance equals the invoice arithmetic (discount and payment honoured)'
    );
    check(
        !array_key_exists('pay', $portal) && !array_key_exists('payment_form', $portal),
        'The portal projection exposes no payment action'
    );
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
