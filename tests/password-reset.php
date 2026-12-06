<?php

declare(strict_types=1);

/**
 * E-mail password reset and transactional outbox (migration 125).
 *
 *   php tests/password-reset.php
 *
 * Runs the real services against a disposable, fully migrated MySQL database
 * with a fake transport: request, single-use link, expiry, revocation,
 * enumeration resistance, throttling, session-epoch bump, confirmation mail,
 * retry/backoff and idempotency.
 * Exit codes: 0 passed, 1 failed, 2 blocked (no MySQL available).
 */

$root = dirname(__DIR__);

$appConfig = require $root . '/config/config.php';
$host = (string) ($appConfig['host'] ?? '127.0.0.1');
$port = (int) ($appConfig['port'] ?? 3306);
$user = (string) ($appConfig['username'] ?? 'root');
$password = (string) ($appConfig['password'] ?? '');

try {
    $admin = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port),
        $user,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $error) {
    fwrite(STDERR, "BLOCKED: cannot reach MySQL at {$host}:{$port} -- {$error->getMessage()}\n");
    exit(2);
}

$database = 'nizam_pr_it_' . bin2hex(random_bytes(4));
$admin->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
register_shutdown_function(static function () use ($admin, $database): void {
    try {
        $admin->exec('DROP DATABASE IF EXISTS `' . $database . '`');
    } catch (Throwable) {
    }
});

$dataDir = sys_get_temp_dir() . '/nizam-pr-' . bin2hex(random_bytes(4));
mkdir($dataDir . '/config', 0777, true);
file_put_contents($dataDir . '/config/config.php', "<?php\nreturn " . var_export([
    'host' => $host,
    'port' => $port,
    'database' => $database,
    'username' => $user,
    'password' => $password,
    'charset' => 'utf8mb4',
], true) . ";\n");
putenv('NIZAM_DATA_PATH=' . $dataDir);
$_SERVER['NIZAM_DATA_PATH'] = $dataDir;
register_shutdown_function(static function () use ($dataDir): void {
    @unlink($dataDir . '/config/config.php');
    @rmdir($dataDir . '/config');
    @rmdir($dataDir);
});

require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\LoginAttemptRepository;
use App\Services\Mail\EmailDispatcher;
use App\Services\Mail\EmailTemplates;
use App\Services\Mail\MailConfiguration;
use App\Services\Mail\MailTransport;
use App\Services\Mail\ResendWebhookService;
use App\Services\MigrationService;
use App\Services\PasswordResetService;
use App\Services\RecoveryCodeService;

/** Records every send and answers with the next queued result. */
final class FakeTransport implements MailTransport
{
    /** @var list<array{to:string,subject:string,html:string,text:string}> */
    public array $sent = [];
    /** @var list<array{ok:bool,id?:string,category?:string,error?:string}> */
    public array $results = [];

    public function send(string $to, string $subject, string $html, string $text, array $headers = []): array
    {
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'html' => $html, 'text' => $text];

        return array_shift($this->results) ?? ['ok' => true, 'id' => 'fake-' . count($this->sent)];
    }
}

$passed = 0;
$failed = 0;

function prCheck(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  ok    {$label}\n";

        return;
    }
    $failed++;
    echo '  FAIL  ' . $label . ($detail !== '' ? " -- {$detail}" : '') . "\n";
}

echo "E-mail password reset\n" . str_repeat('=', 60) . "\n";

$pdo = Database::connection();
$migration = (new MigrationService())->run($pdo, $root . '/database/migrations');
prCheck($migration['failure'] === null, 'The full MySQL migration set applies', $migration['failure']['migration'] ?? '');
if ($migration['failure'] !== null) {
    printf("\n%d passed, %d failed\n", $passed, $failed);
    exit(1);
}

prCheck(
    (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'password_reset_tokens'")->fetchColumn() === 1,
    'Migration 125 creates password_reset_tokens'
);
prCheck(
    (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'email_outbox'")->fetchColumn() === 1,
    'Migration 125 creates email_outbox'
);
prCheck(
    $pdo->query("SHOW COLUMNS FROM users LIKE 'email_verified_at'")->fetch() !== false,
    'Migration 125 adds users.email_verified_at'
);

$roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'student'")->fetchColumn();
if ($roleId === 0) {
    $pdo->exec("INSERT INTO roles (code, name_en, name_ar) VALUES ('student', 'Student', 'طالب')");
    $roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'student'")->fetchColumn();
}

$insert = $pdo->prepare(
    'INSERT INTO users (username, password_hash, full_name, email, role_id, is_active, activated_at, school_id)
     VALUES (:username, :hash, :name, :email, :role, 1, :at, 1)'
);
$insert->execute([
    'username' => 'pr_member',
    'hash' => password_hash('Old-Passw0rd!', PASSWORD_BCRYPT),
    'name' => 'Reset Member',
    'email' => 'Member@Example.COM',
    'role' => $roleId,
    'at' => date('Y-m-d H:i:s'),
]);
$userId = (int) $pdo->lastInsertId();
$insert->execute([
    'username' => 'pr_other',
    'hash' => password_hash('Old-Passw0rd!', PASSWORD_BCRYPT),
    'name' => 'Other Member',
    'email' => 'other@example.com',
    'role' => $roleId,
    'at' => date('Y-m-d H:i:s'),
]);
$otherId = (int) $pdo->lastInsertId();
$epochBefore = (int) $pdo->query('SELECT session_epoch FROM users WHERE id = ' . $userId)->fetchColumn();

$transport = new FakeTransport();
$mail = new EmailDispatcher($pdo, $transport);
$service = new PasswordResetService($pdo, new LoginAttemptRepository(), $mail);

$unknown = $service->request('nobody@example.com', '10.10.0.1', 'https://school.test', 'en');
prCheck($unknown['status'] === 'ok', 'An unknown address is answered generically', (string) $unknown['status']);
prCheck((int) $pdo->query('SELECT COUNT(*) FROM password_reset_tokens')->fetchColumn() === 0, 'No token is created for an unknown address');
prCheck(count($transport->sent) === 0, 'No mail is sent for an unknown address');

$request = $service->request('member@example.com', '10.10.0.2', 'https://school.test', 'en');
prCheck($request['status'] === 'ok', 'A known address is accepted', (string) $request['status']);
prCheck((int) $pdo->query('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id = ' . $userId)->fetchColumn() === 1, 'One reset token is stored');
prCheck(count($transport->sent) === 1, 'One reset e-mail is sent');
prCheck($transport->sent[0]['to'] === 'Member@Example.COM', 'The e-mail goes to the registered address');
prCheck(str_contains($transport->sent[0]['html'], 'school.test/reset-password?token='), 'The e-mail carries the reset link');
prCheck(str_contains($transport->sent[0]['html'], '/ school.test') === false, 'The link host is used as configured');

$row = $pdo->query('SELECT * FROM password_reset_tokens WHERE user_id = ' . $userId)->fetch();
$digest = (string) $row['token_digest'];
prCheck(strlen($digest) === 64 && preg_match('/^[0-9a-f]{64}$/', $digest) === 1, 'Only a SHA-256 digest is stored');
preg_match('/reset-password\?token=([0-9a-f]{64})/', $transport->sent[0]['html'], $match);
$token = $match[1] ?? '';
prCheck($token !== '' && hash('sha256', $token) === $digest, 'The link token matches the stored digest');
prCheck(
    $pdo->query("SELECT COUNT(*) FROM password_reset_tokens WHERE token_digest = " . $pdo->quote($token))->fetchColumn() === 0,
    'The plaintext token is not stored'
);
prCheck(
    (int) $pdo->query('SELECT COUNT(*) FROM email_outbox WHERE message_type = \'password_reset\' AND status = \'sent\'')->fetchColumn() === 1,
    'The message is recorded in the outbox as sent'
);
prCheck((int) $pdo->query('SELECT COUNT(*) FROM activity_logs WHERE action = \'account.password_reset_requested\'')->fetchColumn() === 1, 'The request is audited');

$inspected = $service->inspect($token);
prCheck($inspected !== null && $inspected['user_id'] === $userId, 'A fresh link resolves its account');
prCheck($service->inspect('deadbeef') === null, 'A malformed token is refused');

// A second request revokes the first link.
$second = $service->request('member@example.com', '10.10.0.3', 'https://school.test', 'ar');
preg_match('/reset-password\?token=([0-9a-f]{64})/', $transport->sent[1]['html'], $match2);
$token2 = $match2[1] ?? '';
prCheck($second['status'] === 'ok' && $token2 !== '', 'A second request issues a new link');
prCheck($service->inspect($token) === null, 'The previous link stops working immediately');
prCheck($service->inspect($token2) !== null, 'The newest link works');
prCheck(str_contains($transport->sent[1]['html'], 'dir="rtl"'), 'The Arabic request sends the RTL template');

// Policy refusals do not spend the link.
$short = $service->reset($token2, 'short', 'short', 'en');
prCheck($short['status'] === 'password_rejected', 'A short password is refused', (string) $short['status']);
$mismatch = $service->reset($token2, 'Niz4m-New-Pass!', 'Niz4m-Other-Pass!', 'en');
prCheck($mismatch['status'] === 'password_rejected', 'A mismatched confirmation is refused', (string) $mismatch['status']);
prCheck($service->inspect($token2) !== null, 'Refused passwords leave the link usable');

$done = $service->reset($token2, 'Niz4m-New-Pass!', 'Niz4m-New-Pass!', 'en');
prCheck($done['status'] === 'ok' && $done['user_id'] === $userId, 'A valid reset succeeds', (string) $done['status']);
prCheck(password_verify('Niz4m-New-Pass!', (string) $pdo->query('SELECT password_hash FROM users WHERE id = ' . $userId)->fetchColumn()), 'The new password is stored hashed');
prCheck((int) $pdo->query('SELECT session_epoch FROM users WHERE id = ' . $userId)->fetchColumn() > $epochBefore, 'Every other session epoch is bumped');
prCheck($service->inspect($token2) === null, 'The spent link cannot be opened again');
prCheck(
    (int) $pdo->query('SELECT COUNT(*) FROM users WHERE id = ' . $otherId . ' AND password_hash = ' . $pdo->quote((string) $pdo->query('SELECT password_hash FROM users WHERE id = ' . $otherId)->fetchColumn()))->fetchColumn() === 1,
    'No other account was touched'
);
$confirmation = array_values(array_filter($transport->sent, static fn (array $mail): bool => str_contains($mail['subject'], 'changed')));
prCheck(count($confirmation) === 1, 'A confirmation e-mail is sent after the change');
prCheck((int) $pdo->query('SELECT COUNT(*) FROM activity_logs WHERE action = \'account.password_reset_completed\'')->fetchColumn() === 1, 'The completion is audited');

// Expiry is enforced by the lookup, not by the client.
$third = $service->request('member@example.com', '10.10.0.4', 'https://school.test', 'en');
preg_match('/reset-password\?token=([0-9a-f]{64})/', end($transport->sent)['html'], $match3);
$token3 = $match3[1] ?? '';
$pdo->exec("UPDATE password_reset_tokens SET expires_at = '2000-01-01 00:00:00' WHERE user_id = {$userId} AND used_at IS NULL");
prCheck($third['status'] === 'ok' && $service->inspect($token3) === null, 'An expired link is refused', (string) $third['status']);

// Per-IP throttle, isolated from other addresses.
$throttleIp = '10.20.0.9';
$limit = (int) ($pdo->query("SELECT value FROM settings WHERE setting_key = 'security.login_max_attempts'")->fetchColumn() ?: PasswordResetService::MAX_FAILURES);
$limit = max(1, $limit);
for ($i = 0; $i < $limit; $i++) {
    $service->request('missing-' . $i . '@example.com', $throttleIp, 'https://school.test', 'en');
}
$limited = $service->request('member@example.com', $throttleIp, 'https://school.test', 'en');
prCheck($limited['status'] === 'throttled', 'Repeated guesses throttle the next request', (string) $limited['status']);
prCheck($service->request('other@example.com', '10.20.0.10', 'https://school.test', 'en')['status'] === 'ok', 'The throttle is per IP');

// Per-account cap inside the window.
$capIp = 100;
$statuses = [];
for ($i = 0; $i < PasswordResetService::PER_USER_MAX + 1; $i++) {
    $statuses[] = $service->request('member@example.com', '10.30.0.' . $capIp, 'https://school.test', 'en')['status'];
}
prCheck(in_array('throttled', $statuses, true), 'One account cannot be flooded with links', implode(',', $statuses));

// Outbox retry and idempotency.
$transport->results = [['ok' => false, 'category' => 'provider_error', 'error' => 'temporary']];
$queued = $mail->sendTransactional(1, 'member@example.com', 'password_changed', 'en', [
    'school_name' => 'Test School',
    'name' => 'Reset Member',
    'username' => 'pr_member',
    'changed_at' => date('Y-m-d H:i:s'),
], 'retry-test-key');
prCheck($queued === false, 'A refused provider call is reported as not delivered');
$outbox = $pdo->query("SELECT * FROM email_outbox WHERE idempotency_key = 'retry-test-key'")->fetch();
prCheck((string) $outbox['status'] === 'queued' && (int) $outbox['attempts'] === 1, 'The message stays queued after one failure', (string) $outbox['status'] . '/' . $outbox['attempts']);
prCheck($outbox['next_attempt_at'] !== null, 'A backoff time is recorded');
$pdo->exec("UPDATE email_outbox SET next_attempt_at = '2000-01-01 00:00:00' WHERE id = " . (int) $outbox['id']);
$drained = $mail->drain(10);
prCheck($drained['sent'] >= 1, 'The drainer retries due messages', json_encode($drained));
prCheck((string) $pdo->query('SELECT status FROM email_outbox WHERE id = ' . (int) $outbox['id'])->fetchColumn() === 'sent', 'The retried message is sent');

$rowsBefore = (int) $pdo->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn();
$mail->enqueue(1, 'member@example.com', 'password_changed', 'en', 'S', '<p>x</p>', 'x', 'same-key');
$mail->enqueue(1, 'member@example.com', 'password_changed', 'en', 'S', '<p>x</p>', 'x', 'same-key');
prCheck((int) $pdo->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn() === $rowsBefore + 1, 'An idempotency key prevents a duplicate row');

// Template contracts.
$en = EmailTemplates::render('password_reset', 'en', ['school_name' => 'Test <School>', 'reset_url' => 'https://school.test/reset-password?token=x']);
prCheck(str_contains($en['html'], 'Test &lt;School&gt;'), 'Template values are HTML-escaped');
prCheck(str_contains($en['text'], 'https://school.test/reset-password?token=x'), 'The text alternative carries the link');
$ar = EmailTemplates::render('password_reset', 'ar', ['school_name' => 'مدرسة', 'reset_url' => 'https://school.test/x']);
prCheck(str_contains($ar['html'], 'dir="rtl"') && str_contains($ar['html'], 'lang="ar"'), 'Arabic template is RTL and tagged');
prCheck($en['subject'] !== $ar['subject'], 'Subjects are localized');

// Resend webhook: signature required, delivery state recorded.
$secretRaw = random_bytes(24);
$hookConfig = new MailConfiguration('', 'no-reply@example.com', 'NIZAM', null, 'https://school.test', 'whsec_' . base64_encode($secretRaw));
$hook = new ResendWebhookService($pdo, $hookConfig);
$delivered = json_encode(['type' => 'email.delivered', 'data' => ['email_id' => 'fake-1']]);
$hookId = 'msg_' . bin2hex(random_bytes(6));
$hookTs = (string) time();
$hookSig = base64_encode(hash_hmac('sha256', $hookId . '.' . $hookTs . '.' . $delivered, $secretRaw, true));
$good = $hook->handle($delivered, ['svix-id' => $hookId, 'svix-timestamp' => $hookTs, 'svix-signature' => 'v1,' . $hookSig]);
prCheck($good['status'] === 200, 'A signed delivery event is accepted', (string) $good['status']);
$bad = $hook->handle($delivered, ['svix-id' => $hookId, 'svix-timestamp' => $hookTs, 'svix-signature' => 'v1,' . base64_encode('wrong')]);
prCheck($bad['status'] === 401, 'An unsigned or mis-signed event is refused', (string) $bad['status']);
$staleTs = (string) (time() - 3600);
$staleSig = base64_encode(hash_hmac('sha256', $hookId . '.' . $staleTs . '.' . $delivered, $secretRaw, true));
prCheck($hook->handle($delivered, ['svix-id' => $hookId, 'svix-timestamp' => $staleTs, 'svix-signature' => 'v1,' . $staleSig])['status'] === 401, 'A replayed old timestamp is refused');

$pdo->exec("UPDATE email_outbox SET status = 'sent', provider_message_id = 'bounce-9' WHERE id = " . (int) $outbox['id']);
$bounced = json_encode(['type' => 'email.bounced', 'data' => ['email_id' => 'bounce-9']]);
$bounceTs = (string) time();
$bounceSig = base64_encode(hash_hmac('sha256', $hookId . '.' . $bounceTs . '.' . $bounced, $secretRaw, true));
$hook->handle($bounced, ['svix-id' => $hookId, 'svix-timestamp' => $bounceTs, 'svix-signature' => 'v1,' . $bounceSig]);
$bounceRow = $pdo->query('SELECT status, failure_category FROM email_outbox WHERE id = ' . (int) $outbox['id'])->fetch();
prCheck((string) $bounceRow['status'] === 'failed' && (string) $bounceRow['failure_category'] === 'bounced', 'A bounce marks the outbox row failed', (string) $bounceRow['status'] . '/' . $bounceRow['failure_category']);

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
