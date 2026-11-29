<?php

/**
 * Nizam Recovery Console -- readiness check.
 *
 * Run this once after copying the kit and editing config.php:
 *
 *     php verify.php            (same result in a browser)
 *
 * It reads only. It never creates, changes or deletes anything, and it never
 * prints a password. If a check fails, the message says exactly what to fix
 * (usually: run grants-mysql.sql / grants-postgres.sql, or correct config.php).
 *
 * Exit code 0 = ready. Exit code 1 = at least one check failed.
 */

declare(strict_types=1);

$isCli = PHP_SAPI === 'cli';
$lang = 'ar';
if (!$isCli) {
    $lang = (($_GET['lang'] ?? '') === 'en') ? 'en' : 'ar';
} elseif (in_array('--en', $argv ?? [], true)) {
    $lang = 'en';
}

$rows = [];

/** @param 'ok'|'warn'|'fail' $state */
function v_row(array &$rows, string $state, string $ar, string $en, string $detail = ''): void
{
    $rows[] = ['state' => $state, 'ar' => $ar, 'en' => $en, 'detail' => $detail];
}

function v_has_ext(string $name): bool
{
    return extension_loaded($name);
}

$configPath = __DIR__ . '/config.php';
$config = null;

v_row(
    $rows,
    version_compare(PHP_VERSION, '8.1.0', '>=') ? 'ok' : 'fail',
    'إصدار PHP 8.1 أو أحدث',
    'PHP 8.1 or newer',
    PHP_VERSION
);

if (!v_has_ext('pdo')) {
    v_row($rows, 'fail', 'إضافة PDO', 'PDO extension', 'missing');
}

if (!is_file($configPath)) {
    v_row(
        $rows,
        'fail',
        'ملف config.php موجود',
        'config.php exists',
        'copy config.example.php to config.php'
    );
} else {
    $config = require $configPath;
    if (!is_array($config)) {
        v_row($rows, 'fail', 'ملف config.php صالح', 'config.php returns an array', 'not an array');
        $config = null;
    } else {
        v_row($rows, 'ok', 'ملف config.php صالح', 'config.php returns an array');
    }
}

$mode = is_array($config) ? (string) ($config['mode'] ?? 'db') : 'db';
if (!in_array($mode, ['db', 'api'], true)) {
    v_row($rows, 'fail', 'الوضع (mode) صحيح', 'mode is db or api', $mode);
    $mode = 'db';
} else {
    v_row($rows, 'ok', 'الوضع المختار', 'mode', $mode);
}

$siteCode = is_array($config) ? trim((string) ($config['site_code'] ?? '')) : '';
if ($siteCode === '') {
    v_row(
        $rows,
        'warn',
        'رمز الموقع مضبوط',
        'site code is set',
        'copy it from Settings > Security (it is not a secret)'
    );
} elseif (!preg_match('/^NZM-[A-Z0-9]{3}-[A-Z0-9]{3}$/', $siteCode)) {
    v_row($rows, 'warn', 'شكل رمز الموقع', 'site code shape', $siteCode);
} else {
    v_row($rows, 'ok', 'رمز الموقع مضبوط', 'site code is set', $siteCode);
}

if ($mode === 'db') {
    $db = is_array($config) ? ($config['db'] ?? []) : [];
    $driver = (string) ($db['driver'] ?? 'mysql');
    $driver = $driver === 'pgsql' ? 'pgsql' : 'mysql';
    $ext = $driver === 'pgsql' ? 'pdo_pgsql' : 'pdo_mysql';

    v_row(
        $rows,
        v_has_ext($ext) ? 'ok' : 'fail',
        'إضافة قاعدة البيانات ' . $ext,
        'database extension ' . $ext,
        v_has_ext($ext) ? '' : 'enable it in php.ini'
    );

    $pdo = null;
    if (v_has_ext($ext)) {
        try {
            $dsn = $driver === 'pgsql'
                ? sprintf('pgsql:host=%s;port=%d;dbname=%s', $db['host'] ?? '', (int) ($db['port'] ?? 5432), $db['database'] ?? '')
                : sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    $db['host'] ?? '',
                    (int) ($db['port'] ?? 3306),
                    $db['database'] ?? '',
                    $db['charset'] ?? 'utf8mb4'
                );
            $pdo = new PDO((string) $dsn, (string) ($db['username'] ?? ''), (string) ($db['password'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            v_row($rows, 'ok', 'الاتصال بقاعدة البيانات', 'database connection', $driver);
        } catch (Throwable $e) {
            v_row(
                $rows,
                'fail',
                'الاتصال بقاعدة البيانات',
                'database connection',
                $e->getMessage()
            );
        }
    }

    if ($pdo instanceof PDO) {
        foreach (['users', 'roles', 'activity_logs'] as $table) {
            try {
                $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 1');
                v_row($rows, 'ok', 'جدول ' . $table . ' موجود', 'table ' . $table . ' exists');
            } catch (Throwable $e) {
                v_row($rows, 'fail', 'جدول ' . $table . ' موجود', 'table ' . $table . ' exists', $e->getMessage());
            }
        }

        try {
            $pdo->query('SELECT id, username, full_name, is_active FROM users LIMIT 1');
            v_row($rows, 'ok', 'قراءة الحسابات', 'read accounts');
        } catch (Throwable $e) {
            v_row($rows, 'fail', 'قراءة الحسابات', 'read accounts', $e->getMessage());
        }

        $required = ['password_hash', 'failed_attempts', 'locked_until'];
        $optional = ['must_change_password', 'session_epoch'];
        foreach ($required as $column) {
            try {
                $pdo->query('SELECT ' . $column . ' FROM users LIMIT 1');
            } catch (Throwable $e) {
                v_row($rows, 'fail', 'عمود ' . $column, 'column ' . $column, $e->getMessage());
            }
        }
        foreach ($optional as $column) {
            try {
                $pdo->query('SELECT ' . $column . ' FROM users LIMIT 1');
            } catch (Throwable) {
                v_row(
                    $rows,
                    'warn',
                    'عمود ' . $column . ' (اختياري)',
                    'column ' . $column . ' (optional)',
                    'apply migration 065 for forced password change / session revocation'
                );
            }
        }

        // A write privilege test that touches zero rows: it either proves the
        // grant exists or fails before changing anything.
        try {
            $pdo->exec('UPDATE users SET failed_attempts = failed_attempts WHERE 1 = 0');
            $pdo->exec('UPDATE users SET password_hash = password_hash WHERE 1 = 0');
            v_row($rows, 'ok', 'صلاحية تغيير كلمة المرور', 'permission to change passwords');
        } catch (Throwable $e) {
            v_row(
                $rows,
                'fail',
                'صلاحية تغيير كلمة المرور',
                'permission to change passwords',
                'run grants-mysql.sql / grants-postgres.sql: ' . $e->getMessage()
            );
        }
    }
} else {
    $api = is_array($config) ? ($config['api'] ?? []) : [];
    v_row(
        $rows,
        v_has_ext('curl') ? 'ok' : 'fail',
        'إضافة cURL',
        'cURL extension',
        v_has_ext('curl') ? '' : 'enable it in php.ini'
    );

    $baseUrl = trim((string) ($api['base_url'] ?? ''));
    if (!preg_match('#^https?://#i', $baseUrl)) {
        v_row($rows, 'fail', 'عنوان الموقع', 'site address', $baseUrl === '' ? 'empty' : $baseUrl);
    } else {
        v_row($rows, 'ok', 'عنوان الموقع', 'site address', $baseUrl);
    }

    $token = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($api['token'] ?? '')));
    if (!str_starts_with($token, 'NZC') || strlen($token) !== 35) {
        v_row(
            $rows,
            'fail',
            'رمز وحدة الاستعادة',
            'console code',
            'issue one in Settings > Security and paste it into config.php'
        );
    } else {
        v_row($rows, 'ok', 'شكل رمز وحدة الاستعادة', 'console code shape');

        if (v_has_ext('curl') && preg_match('#^https?://#i', $baseUrl)) {
            $ch = curl_init(rtrim($baseUrl, '/') . '/recovery-console/api');
            if ($ch !== false) {
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode(['token' => (string) ($api['token'] ?? ''), 'action' => 'site']),
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 10,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                ]);
                $body = curl_exec($ch);
                $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_close($ch);
                $decoded = is_string($body) ? json_decode($body, true) : null;
                if ($status === 200 && is_array($decoded) && ($decoded['ok'] ?? false) === true) {
                    v_row($rows, 'ok', 'الاتصال بالموقع', 'site connection', 'site_code=' . (string) ($decoded['site_code'] ?? ''));
                } else {
                    v_row(
                        $rows,
                        'fail',
                        'الاتصال بالموقع',
                        'site connection',
                        $status === 401 ? 'code rejected or expired' : ('HTTP ' . $status)
                    );
                }
            }
        }
    }
}

// Optional integrity check when the kit shipped with checksums.txt.
$checksumFile = __DIR__ . '/checksums.txt';
if (is_file($checksumFile)) {
    $bad = [];
    foreach (file($checksumFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (!preg_match('/^([a-f0-9]{64})\s+\*?(.+)$/i', trim($line), $m)) {
            continue;
        }
        $file = __DIR__ . '/' . basename($m[2]);
        if (!is_file($file) || !hash_equals(strtolower($m[1]), hash_file('sha256', $file))) {
            $bad[] = basename($m[2]);
        }
    }
    v_row(
        $rows,
        $bad === [] ? 'ok' : 'fail',
        'سلامة ملفات الوحدة',
        'kit file integrity',
        $bad === [] ? '' : implode(', ', $bad)
    );
}

$failed = count(array_filter($rows, static fn (array $r): bool => $r['state'] === 'fail'));

if ($isCli) {
    foreach ($rows as $row) {
        $tag = strtoupper($row['state']);
        $label = $lang === 'ar' ? $row['ar'] : $row['en'];
        echo str_pad($tag, 5) . '  ' . $label . ($row['detail'] !== '' ? '  [' . $row['detail'] . ']' : '') . PHP_EOL;
    }
    echo PHP_EOL . ($failed === 0
        ? ($lang === 'ar' ? 'الوحدة جاهزة للاستخدام.' : 'The console is ready.')
        : ($lang === 'ar' ? 'عدد المشكلات: ' . $failed : 'Problems: ' . $failed)) . PHP_EOL;
    exit($failed === 0 ? 0 : 1);
}

header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
?><!DOCTYPE html>
<html lang="<?= $lang ?>" dir="<?= $lang === 'ar' ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $lang === 'ar' ? 'فحص وحدة الاستعادة' : 'Recovery Console check' ?></title>
<style>
body{font-family:"Segoe UI",Tahoma,sans-serif;background:#F7F8F5;color:#0F2E22;margin:0;padding:2rem 1rem}
main{max-width:760px;margin:0 auto;background:#fff;border:1px solid #DCE4DE;border-radius:14px;padding:1.6rem}
h1{font-size:1.2rem;margin:0 0 1rem}
table{width:100%;border-collapse:collapse}
th,td{text-align:start;padding:.55rem .6rem;border-bottom:1px solid #EDF1EE;font-size:.9rem;vertical-align:top}
.tag{font-weight:700;font-size:.72rem;letter-spacing:.04em}
.ok{color:#0F5132}.warn{color:#8A5A00}.fail{color:#B42318}
.detail{display:block;color:#64748B;font-size:.78rem;margin-top:.15rem;word-break:break-word}
footer{margin-top:1rem;font-size:.9rem}
</style>
</head>
<body>
<main>
<h1><?= $lang === 'ar' ? 'فحص وحدة الاستعادة' : 'Recovery Console check' ?></h1>
<table>
<thead><tr>
<th><?= $lang === 'ar' ? 'الحالة' : 'State' ?></th>
<th><?= $lang === 'ar' ? 'الفحص' : 'Check' ?></th>
</tr></thead>
<tbody>
<?php foreach ($rows as $row): ?>
<tr>
<td class="tag <?= $row['state'] ?>"><?= strtoupper($row['state']) ?></td>
<td><?= htmlspecialchars($lang === 'ar' ? $row['ar'] : $row['en'], ENT_QUOTES, 'UTF-8') ?>
<?php if ($row['detail'] !== ''): ?><span class="detail"><?= htmlspecialchars($row['detail'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<footer class="<?= $failed === 0 ? 'ok' : 'fail' ?>">
<?= $failed === 0
    ? ($lang === 'ar' ? 'الوحدة جاهزة للاستخدام.' : 'The console is ready.')
    : ($lang === 'ar' ? 'عدد المشكلات: ' . $failed : 'Problems: ' . $failed) ?>
</footer>
</main>
</body>
</html>
