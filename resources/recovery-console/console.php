<?php

declare(strict_types=1);

/**
 * Nizam - portable Recovery Console (single file).
 *
 * Runs on the school machine with the PHP runtime that already ships with the
 * installation. It is deliberately independent of the application: if the
 * site is broken, its config is wrong, or a migration is half applied, this
 * file still starts and can reveal a username, unlock an account, or set a
 * temporary password.
 *
 * Two modes, chosen in config.php:
 *   'db'  - talks to the database directly (default; works offline)
 *   'api' - asks the running site to perform the action (hosted installs)
 *
 * Nothing here is a new recovery authority: it performs the same operations
 * as the Users screen, and it refuses to run unless it is reached from
 * localhost.
 */

if (PHP_SAPI !== 'cli-server' && PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; form-action 'self'; base-uri 'none'");

$configFile = __DIR__ . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    echo 'config.php is missing. Restore it from a fresh download of the Recovery Console.';
    exit;
}
$config = require $configFile;
if (!is_array($config)) {
    http_response_code(500);
    echo 'config.php did not return a configuration array.';
    exit;
}

$allowRemote = ($config['allow_remote'] ?? false) === true;
$remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
if (!$allowRemote && !in_array($remote, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    echo 'This console only answers requests from the machine it is running on.';
    exit;
}

session_name('nizam_recovery_console');
session_start();

$config['lang'] = in_array($config['lang'] ?? 'ar', ['ar', 'en'], true) ? $config['lang'] : 'ar';
if (isset($_GET['lang']) && in_array($_GET['lang'], ['ar', 'en'], true)) {
    $config['lang'] = $_GET['lang'];
    $_SESSION['lang'] = $config['lang'];
} elseif (isset($_SESSION['lang']) && in_array($_SESSION['lang'], ['ar', 'en'], true)) {
    $config['lang'] = $_SESSION['lang'];
}
$lang = $config['lang'];

$t = [
    'ar' => [
        'app' => 'وحدة استعادة الحسابات',
        'sub' => 'أداة محلية تعمل بدون إنترنت',
        'mode_db' => 'اتصال مباشر بقاعدة البيانات',
        'mode_api' => 'اتصال بالموقع عبر رمز وحدة الاستعادة',
        'mode' => 'الطريقة',
        'site' => 'رمز الموقع',
        'intro' => 'اكتب اسم المستخدم أو جزءًا من الاسم للعثور على الحساب. لا تحتاج هذه الأداة إلى تسجيل دخول، لكنها تعمل على جهاز المدرسة فقط.',
        'search' => 'اسم المستخدم أو الاسم',
        'lookup' => 'بحث',
        'results' => 'الحسابات',
        'none' => 'لا يوجد حساب مطابق.',
        'username' => 'اسم المستخدم',
        'full_name' => 'الاسم',
        'status' => 'الحالة',
        'active' => 'نشط',
        'inactive' => 'موقوف',
        'locked' => 'مقفل',
        'unlocked' => 'غير مقفل',
        'must_change' => 'يجب تغيير كلمة المرور',
        'reset' => 'إصدار رمز استرداد',
        'unlock' => 'إلغاء القفل',
        'confirm_reset' => 'إصدار رمز استرداد لمرة واحدة لهذا الحساب؟ سيختار صاحبه كلمة مرور جديدة في شاشة التفعيل.',
        'temp_title' => 'رمز الاسترداد',
        'temp_once' => 'يظهر مرة واحدة. سلّمه لصاحب الحساب ليستخدمه في شاشة التفعيل، ثم أغلق هذه الصفحة.',
        'temp_expires' => 'تنتهي الصلاحية',
        'temp_for' => 'الحساب',
        'done_unlock' => 'أُلغي قفل الحساب.',
        'error' => 'تعذّر تنفيذ العملية',
        'error_db' => 'تعذّر الاتصال بقاعدة البيانات. راجع config.php وتأكد من تشغيل الخادم.',
        'error_api' => 'تعذّر الاتصال بالموقع. تحقّق من العنوان والرمز في config.php.',
        'error_api_auth' => 'رمز وحدة الاستعادة غير صالح أو منتهي. أنشئ رمزًا جديدًا من شاشة الأمان في الموقع.',
        'error_inactive' => 'هذا الحساب موقوف؛ لا يمكن إصدار رمز له.',
        'error_unavailable' => 'قاعدة البيانات لم تُحدَّث بعد لتدعم رموز الاسترداد. طبّق الترحيلات أولاً.',
        'error_not_found' => 'لم يعد هذا الحساب موجودًا.',
        'error_csrf' => 'انتهت صلاحية الصفحة. أعد المحاولة.',
        'no_js' => 'تعمل هذه الأداة بدون جافاسكربت.',
        'note' => 'بعد الانتهاء، أغلق نافذة وحدة الاستعادة. لا تنسخ هذا المجلد إلى جهاز مشترك.',
    ],
    'en' => [
        'app' => 'Account Recovery Console',
        'sub' => 'A local tool that works offline',
        'mode_db' => 'Direct database connection',
        'mode_api' => 'Site connection with a console code',
        'mode' => 'Mode',
        'site' => 'Site code',
        'intro' => 'Type a username or part of a name to find the account. This tool needs no sign-in, but it only runs on the school machine.',
        'search' => 'Username or name',
        'lookup' => 'Search',
        'results' => 'Accounts',
        'none' => 'No matching account.',
        'username' => 'Username',
        'full_name' => 'Name',
        'status' => 'Status',
        'active' => 'Active',
        'inactive' => 'Disabled',
        'locked' => 'Locked',
        'unlocked' => 'Not locked',
        'must_change' => 'Must change password',
        'reset' => 'Issue a recovery code',
        'unlock' => 'Unlock',
        'confirm_reset' => 'Issue a one-time recovery code for this account? Its holder will choose a new password at the activation screen.',
        'temp_title' => 'Recovery code',
        'temp_once' => 'Shown once. Hand it to the account holder for the activation screen, then close this page.',
        'temp_expires' => 'Expires',
        'temp_for' => 'Account',
        'done_unlock' => 'The account was unlocked.',
        'error' => 'The action could not be completed',
        'error_db' => 'Could not reach the database. Check config.php and make sure the server is running.',
        'error_api' => 'Could not reach the site. Check the address and code in config.php.',
        'error_api_auth' => 'The console code is invalid or expired. Issue a new one from the site’s Security screen.',
        'error_inactive' => 'This account is disabled; a code cannot be issued for it.',
        'error_unavailable' => 'The database has not been upgraded to support recovery codes yet. Apply the migrations first.',
        'error_not_found' => 'That account no longer exists.',
        'error_csrf' => 'The page expired. Try again.',
        'no_js' => 'This tool works without JavaScript.',
        'note' => 'When finished, close the console window. Do not copy this folder to a shared machine.',
    ],
];
$tr = static fn (string $key): string => $t[$lang][$key] ?? $key;
$e = static fn (?string $value): string => htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

function console_redirect(): never
{
    header('Location: ' . ($_SERVER['PHP_SELF'] ?? '/console.php'));
    exit;
}

function console_csrf(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** @return array{0:?PDO,1:?string} */
function console_db(array $config): array
{
    $db = $config['db'] ?? [];
    $driver = ($db['driver'] ?? 'mysql') === 'pgsql' ? 'pgsql' : 'mysql';
    try {
        $dsn = $driver === 'pgsql'
            ? sprintf('pgsql:host=%s;port=%d;dbname=%s', $db['host'], (int) $db['port'], $db['database'])
            : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $db['host'], (int) $db['port'], $db['database'], $db['charset'] ?? 'utf8mb4');
        return [new PDO($dsn, (string) $db['username'], (string) $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]), $driver];
    } catch (Throwable) {
        return [null, $driver];
    }
}

/** @return array{ok:bool,data?:array<string,mixed>,error?:string} */
function console_api(array $config, string $action, array $payload = []): array
{
    $api = $config['api'] ?? [];
    $url = rtrim((string) ($api['base_url'] ?? ''), '/') . '/recovery-console/api';
    $body = json_encode(['token' => (string) ($api['token'] ?? ''), 'action' => $action] + $payload, JSON_UNESCAPED_UNICODE);
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'curl_missing'];
    }
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    if (!is_string($response)) {
        return ['ok' => false, 'error' => 'network'];
    }
    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'network'];
    }
    if ($status === 401) {
        return ['ok' => false, 'error' => 'unauthorized'];
    }
    return $decoded;
}

/** @return array<string,mixed> */
function console_lookup(array $config, string $query): array
{
    if (($config['mode'] ?? 'db') === 'api') {
        $result = console_api($config, 'admins');
        if (!($result['ok'] ?? false)) {
            return ['ok' => false, 'error' => $result['error'] ?? 'network'];
        }
        $needle = mb_strtolower($query);
        $matches = array_values(array_filter($result['admins'] ?? [], static function (array $admin) use ($needle): bool {
            return $needle === ''
                || str_contains(mb_strtolower((string) $admin['username']), $needle)
                || str_contains(mb_strtolower((string) $admin['full_name']), $needle);
        }));
        return ['ok' => true, 'users' => array_map(static fn (array $a): array => $a + [
            'is_active' => true, 'locked_until' => null, 'must_change_password' => false,
        ], $matches)];
    }

    [$pdo] = console_db($config);
    if ($pdo === null) {
        return ['ok' => false, 'error' => 'db'];
    }
    // Two distinct placeholders on purpose: MySQL runs real server-side
    // prepares, which reject one name reused twice (SQLSTATE HY093).
    $stmt = $pdo->prepare(
        'SELECT id, username, full_name, is_active, locked_until, must_change_password
         FROM users
         WHERE LOWER(username) LIKE :q_name OR LOWER(full_name) LIKE :q_full
         ORDER BY full_name ASC
         LIMIT 50'
    );
    $needle = '%' . mb_strtolower($query) . '%';
    $stmt->execute(['q_name' => $needle, 'q_full' => $needle]);
    return ['ok' => true, 'users' => $stmt->fetchAll()];
}

/** A one-time code in the same shape the application expects. */
function console_activation_code(): string
{
    $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    $max = strlen($alphabet) - 1;
    $payload = '';
    for ($i = 0; $i < 20; $i++) {
        $payload .= $alphabet[random_int(0, $max)];
    }
    return 'NZR-' . implode('-', str_split($payload, 4));
}

function console_normalize_code(string $code): string
{
    $value = strtoupper(trim($code));
    $value = (string) preg_replace('/[^A-Z0-9]+/', '', $value);
    return strtr($value, ['O' => '0', 'I' => '1', 'L' => '1', 'U' => 'V']);
}

/** True when migration 117 has been applied on this database. */
function console_has_activation_table(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT 1 FROM account_activation_tokens LIMIT 1');
        return true;
    } catch (Throwable) {
        return false;
    }
}

/** @return array{ok:bool,error?:string,code?:string,expires_at?:string,user?:array<string,mixed>} */
function console_reset(array $config, int $userId): array
{
    if (($config['mode'] ?? 'db') === 'api') {
        $result = console_api($config, 'reset', ['user_id' => $userId]);
        if (!($result['ok'] ?? false)) {
            return ['ok' => false, 'error' => $result['error'] ?? 'network'];
        }
        return [
            'ok' => true,
            'code' => (string) ($result['code'] ?? ''),
            'expires_at' => (string) ($result['expires_at'] ?? ''),
            'user' => $result['user'] ?? [],
        ];
    }

    [$pdo] = console_db($config);
    if ($pdo === null) {
        return ['ok' => false, 'error' => 'db'];
    }
    $find = $pdo->prepare('SELECT id, username, full_name, is_active FROM users WHERE id = :id');
    $find->execute(['id' => $userId]);
    $user = $find->fetch();
    if ($user === false) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    if ((int) $user['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'inactive'];
    }
    if (!console_has_activation_table($pdo)) {
        return ['ok' => false, 'error' => 'unavailable'];
    }

    $code = console_activation_code();
    $normalized = console_normalize_code($code);
    $digest = hash('sha256', $normalized);
    $algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    $hash = password_hash($normalized, $algorithm);
    $now = date('Y-m-d H:i:s');
    $expires = date('Y-m-d H:i:s', time() + 24 * 3600);

    // One active recovery code per account. A spent code stays as history.
    $pdo->beginTransaction();
    try {
        $revoke = $pdo->prepare(
            "UPDATE account_activation_tokens
                SET active_slot = NULL, revoked_at = :now, revoked_by = NULL
              WHERE user_id = :user AND purpose = 'recovery' AND active_slot = 1"
        );
        $revoke->execute(['now' => $now, 'user' => $userId]);

        $insert = $pdo->prepare(
            "INSERT INTO account_activation_tokens
                (user_id, purpose, code_prefix, code_digest, code_hash, active_slot, issued_at, expires_at)
             VALUES (:user, 'recovery', :prefix, :digest, :hash, 1, :issued, :expires)"
        );
        $insert->execute([
            'user' => $userId,
            'prefix' => substr($normalized, 0, 3) . '-' . substr($normalized, 3, 4),
            'digest' => $digest,
            'hash' => $hash,
            'issued' => $now,
            'expires' => $expires,
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'unavailable'];
    }

    try {
        $log = $pdo->prepare(
            'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address)
             VALUES (NULL, :action, :type, :id, :description, :ip)'
        );
        $log->execute([
            'action' => 'recovery.console_code_issued',
            'type' => 'users',
            'id' => $userId,
            'description' => 'One-time recovery code issued by the Recovery Console',
            'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
        ]);
    } catch (Throwable) {
        // The code is committed; audit is best-effort in the offline kit.
    }

    return ['ok' => true, 'code' => $code, 'expires_at' => $expires, 'user' => $user];
}

/** @return array{ok:bool,error?:string} */
function console_unlock(array $config, int $userId): array
{
    if (($config['mode'] ?? 'db') === 'api') {
        $result = console_api($config, 'unlock', ['user_id' => $userId]);
        return ($result['ok'] ?? false) ? ['ok' => true] : ['ok' => false, 'error' => $result['error'] ?? 'network'];
    }

    [$pdo] = console_db($config);
    if ($pdo === null) {
        return ['ok' => false, 'error' => 'db'];
    }
    $stmt = $pdo->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = :id');
    $stmt->execute(['id' => $userId]);
    return $stmt->rowCount() > 0 ? ['ok' => true] : ['ok' => false, 'error' => 'not_found'];
}

$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals(console_csrf(), $csrf)) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => $tr('error_csrf')];
        console_redirect();
    }

    $action = (string) ($_POST['action'] ?? '');
    $userId = (int) ($_POST['user_id'] ?? 0);

    if ($action === 'reset' && $userId > 0) {
        $result = console_reset($config, $userId);
        $_SESSION['flash'] = $result['ok']
            ? ['type' => 'temp', 'code' => $result['code'], 'expires_at' => $result['expires_at'] ?? '', 'user' => $result['user']]
            : ['type' => 'error', 'message' => $tr('error_' . ($result['error'] ?? 'error'))];
    } elseif ($action === 'unlock' && $userId > 0) {
        $result = console_unlock($config, $userId);
        $_SESSION['flash'] = $result['ok']
            ? ['type' => 'success', 'message' => $tr('done_unlock')]
            : ['type' => 'error', 'message' => $tr('error_' . ($result['error'] ?? 'error'))];
    }

    console_redirect();
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$query = trim((string) ($_GET['q'] ?? ''));
$lookup = null;
if ($query !== '') {
    $lookup = console_lookup($config, $query);
    if (!($lookup['ok'] ?? false)) {
        $errorKey = ($lookup['error'] ?? '') === 'db' ? 'error_db' : 'error_api';
        if (($lookup['error'] ?? '') === 'unauthorized') {
            $errorKey = 'error_api_auth';
        }
        $flash = ['type' => 'error', 'message' => $tr($errorKey)];
        $lookup = null;
    }
}

$mode = ($config['mode'] ?? 'db') === 'api' ? 'api' : 'db';
$siteCode = (string) ($config['site_code'] ?? '');
?>
<!DOCTYPE html>
<html lang="<?= $e($lang) ?>" dir="<?= $lang === 'ar' ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= $e($tr('app')) ?></title>
<style>
  :root { --ink:#0f172a; --muted:#64748b; --line:#dbe3ee; --brand:#6d28d9; --danger:#b91c1c; --ok:#047857; }
  * { box-sizing: border-box; }
  body { margin:0; background:#eef2f7; color:var(--ink); font-family:"Segoe UI",Tahoma,Arial,sans-serif; }
  .wrap { width:min(880px,100%); margin:0 auto; padding:1.5rem 1rem 3rem; }
  .brand { display:flex; align-items:center; gap:.75rem; margin-bottom:1rem; }
  .brand-mark { width:44px; height:44px; border-radius:12px; background:var(--brand); color:#fff; display:grid; place-items:center; font-weight:800; }
  .brand-name { font-weight:800; }
  .brand-sub { color:var(--muted); font-size:.82rem; }
  .lang { margin-inline-start:auto; display:flex; gap:.35rem; }
  .lang a { border:1px solid var(--line); background:#fff; color:var(--ink); padding:.25rem .6rem; border-radius:8px; text-decoration:none; font-size:.82rem; }
  .lang a.active { background:var(--brand); color:#fff; border-color:var(--brand); }
  .card { background:#fff; border:1px solid var(--line); border-radius:16px; padding:1.15rem 1.25rem; box-shadow:0 10px 30px rgba(15,23,42,.06); margin-bottom:1rem; }
  .badges { display:flex; flex-wrap:wrap; gap:.5rem; margin-bottom:1rem; }
  .badge { font-size:.76rem; padding:.3rem .6rem; border-radius:999px; background:#f1f5f9; color:#475569; border:1px solid var(--line); }
  .badge b { color:var(--ink); }
  h1 { font-size:1.35rem; margin:.1rem 0 .4rem; }
  p { color:#475569; line-height:1.6; }
  form.inline { display:flex; flex-wrap:wrap; gap:.5rem; }
  input[type=search], input[type=text] { flex:1 1 240px; min-width:0; padding:.6rem .75rem; border:1px solid var(--line); border-radius:10px; font:inherit; }
  button { font:inherit; cursor:pointer; border:0; border-radius:10px; padding:.6rem .9rem; background:var(--brand); color:#fff; font-weight:600; }
  button.secondary { background:#fff; color:var(--ink); border:1px solid var(--line); }
  button.danger { background:#fff; color:var(--danger); border:1px solid #fecaca; }
  table { width:100%; border-collapse:collapse; font-size:.9rem; }
  th, td { text-align:start; padding:.55rem .4rem; border-bottom:1px solid #eef2f7; vertical-align:middle; }
  th { color:var(--muted); font-size:.75rem; text-transform:uppercase; letter-spacing:.03em; }
  .mono { font-family:ui-monospace,Consolas,monospace; }
  .pill { font-size:.72rem; padding:.15rem .5rem; border-radius:999px; }
  .pill.ok { background:#ecfdf5; color:var(--ok); }
  .pill.off { background:#fef2f2; color:var(--danger); }
  .alert { border-radius:10px; padding:.75rem .9rem; margin-bottom:1rem; font-size:.9rem; }
  .alert.error { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; }
  .alert.success { background:#ecfdf5; border:1px solid #bbf7d0; color:#065f46; }
  .temp { background:#faf5ff; border:1px solid #c4b5fd; border-radius:12px; padding:1rem; text-align:center; }
  .temp code { font-size:1.3rem; font-weight:800; letter-spacing:.07em; direction:ltr; unicode-bidi:isolate; }
  .note { color:var(--muted); font-size:.8rem; }
  @media (max-width:640px) { th:nth-child(2), td:nth-child(2) { display:none; } }
</style>
</head>
<body>
<div class="wrap">
  <header class="brand">
    <div class="brand-mark">N</div>
    <div>
      <div class="brand-name"><?= $e($tr('app')) ?></div>
      <div class="brand-sub"><?= $e($tr('sub')) ?></div>
    </div>
    <div class="lang">
      <a href="?lang=ar<?= $query !== '' ? '&q=' . rawurlencode($query) : '' ?>" class="<?= $lang === 'ar' ? 'active' : '' ?>">عربي</a>
      <a href="?lang=en<?= $query !== '' ? '&q=' . rawurlencode($query) : '' ?>" class="<?= $lang === 'en' ? 'active' : '' ?>">English</a>
    </div>
  </header>

  <div class="badges">
    <span class="badge"><?= $e($tr('mode')) ?>: <b><?= $e($tr($mode === 'api' ? 'mode_api' : 'mode_db')) ?></b></span>
    <?php if ($siteCode !== ''): ?><span class="badge"><?= $e($tr('site')) ?>: <b dir="ltr"><?= $e($siteCode) ?></b></span><?php endif; ?>
    <span class="badge"><?= $e($tr('no_js')) ?></span>
  </div>

  <?php if ($flash !== null): ?>
    <?php if (($flash['type'] ?? '') === 'temp'): ?>
      <div class="card temp">
        <div class="note"><?= $e($tr('temp_title')) ?> — <?= $e((string) ($flash['user']['username'] ?? '')) ?></div>
        <p><code><?= $e((string) ($flash['code'] ?? '')) ?></code></p>
        <?php if (($flash['expires_at'] ?? '') !== ''): ?>
          <div class="note"><?= $e($tr('temp_expires')) ?>: <span dir="ltr"><?= $e((string) $flash['expires_at']) ?></span></div>
        <?php endif; ?>
        <div class="note"><?= $e($tr('temp_once')) ?></div>
      </div>
    <?php elseif (($flash['type'] ?? '') === 'success'): ?>
      <div class="alert success"><?= $e((string) ($flash['message'] ?? '')) ?></div>
    <?php else: ?>
      <div class="alert error"><b><?= $e($tr('error')) ?>:</b> <?= $e((string) ($flash['message'] ?? '')) ?></div>
    <?php endif; ?>
  <?php endif; ?>

  <main class="card">
    <h1><?= $e($tr('app')) ?></h1>
    <p><?= $e($tr('intro')) ?></p>
    <form class="inline" method="get" action="console.php">
      <input type="search" name="q" value="<?= $e($query) ?>" placeholder="<?= $e($tr('search')) ?>" aria-label="<?= $e($tr('search')) ?>" autofocus>
      <button type="submit"><?= $e($tr('lookup')) ?></button>
    </form>
  </main>

  <?php if ($lookup !== null): ?>
    <section class="card">
      <h2 style="font-size:1rem;margin:.1rem 0 .8rem;"><?= $e($tr('results')) ?> (<?= count($lookup['users']) ?>)</h2>
      <?php if ($lookup['users'] === []): ?>
        <p class="note"><?= $e($tr('none')) ?></p>
      <?php else: ?>
        <table>
          <thead>
            <tr>
              <th><?= $e($tr('username')) ?></th>
              <th><?= $e($tr('full_name')) ?></th>
              <th><?= $e($tr('status')) ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($lookup['users'] as $user): ?>
            <?php
              $active = (int) ($user['is_active'] ?? 0) === 1;
              $locked = !empty($user['locked_until']) && strtotime((string) $user['locked_until']) > time();
            ?>
            <tr>
              <td class="mono"><?= $e((string) $user['username']) ?></td>
              <td><?= $e((string) $user['full_name']) ?></td>
              <td>
                <span class="pill <?= $active ? 'ok' : 'off' ?>"><?= $e($tr($active ? 'active' : 'inactive')) ?></span>
                <?php if ($locked): ?><span class="pill off"><?= $e($tr('locked')) ?></span><?php endif; ?>
                <?php if (!empty($user['must_change_password'])): ?><span class="pill"><?= $e($tr('must_change')) ?></span><?php endif; ?>
              </td>
              <td>
                <form method="post" action="console.php" style="display:flex;gap:.4rem;flex-wrap:wrap;justify-content:flex-end;"
                      onsubmit="return confirm(<?= htmlspecialchars(json_encode($tr('confirm_reset'), JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>);">
                  <input type="hidden" name="csrf" value="<?= $e(console_csrf()) ?>">
                  <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                  <button type="submit" name="action" value="reset" <?= $active ? '' : 'disabled' ?>><?= $e($tr('reset')) ?></button>
                  <button type="submit" name="action" value="unlock" class="secondary"><?= $e($tr('unlock')) ?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <p class="note"><?= $e($tr('note')) ?></p>
</div>
</body>
</html>
