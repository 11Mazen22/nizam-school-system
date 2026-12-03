<?php

declare(strict_types=1);

/**
 * Account-recovery contract, without touching a database.
 *
 * These checks cover the parts that can be wrong in ways a human would not
 * notice until a real manager is locked out: key shapes, checksum handling,
 * operator-code routing, password policy, and the readability of temporary
 * passwords.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\AccountActivationService;
use App\Services\AssistedRecoveryService;
use App\Services\PasswordPolicyService;
use App\Services\RecoveryConsoleKitService;
use App\Services\RecoveryConsoleTokenService;
use App\Services\RecoveryKeyService;
use App\Services\RecoveryTokenService;

$passed = 0;
$failed = 0;
function recCheck(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  ok    {$label}\n";
    } else {
        $failed++;
        echo '  FAIL  ' . $label . ($detail !== '' ? " -- {$detail}" : '') . "\n";
    }
}

echo "Account recovery contract\n" . str_repeat('=', 60) . "\n";

// ---------------------------------------------------------------- key shape
$generate = new ReflectionMethod(RecoveryKeyService::class, 'generateKey');
$generate->setAccessible(true);

$keys = [];
for ($i = 0; $i < 50; $i++) {
    $keys[] = (string) $generate->invoke(null);
}

recCheck(
    count(array_unique($keys)) === 50,
    'Generated card keys are unique'
);
recCheck(
    (bool) preg_match('/^NZM(-[0-9A-Z]{4}){7}-[0-9A-Z]$/', $keys[0]),
    'Card key has the printed NZM-XXXX-...-C shape',
    $keys[0]
);

$allWellFormed = true;
foreach ($keys as $key) {
    $allWellFormed = $allWellFormed && RecoveryKeyService::isWellFormed(RecoveryKeyService::normalize($key));
}
recCheck($allWellFormed, 'Every generated key passes its own checksum');

// Forgiving input is what makes a card usable by a human.
$key = $keys[0];
$normalized = RecoveryKeyService::normalize($key);
recCheck(
    RecoveryKeyService::normalize(strtolower(str_replace('-', ' ', $key))) === $normalized,
    'Lowercase and spaced input normalises to the same key'
);
recCheck(
    RecoveryKeyService::normalize(strtr($key, ['0' => 'O', '1' => 'I', 'V' => 'U'])) === $normalized,
    'Look-alike substitutions (O/0, I/1, U/V) are forgiven'
);

// A single altered character must fail the checksum, not reach the database.
$payload = substr($normalized, 3, 24);
$first = $payload[0];
$altered = ($first === '0' ? '1' : '0');
$broken = 'NZM' . $altered . substr($payload, 1) . substr($normalized, -1);
recCheck(
    !RecoveryKeyService::isWellFormed(RecoveryKeyService::normalize($broken)),
    'A single altered payload character fails the checksum'
);
recCheck(
    RecoveryKeyService::isWellFormed('NZM' . str_repeat('0', 28) . '0'),
    'A structurally valid key is left to the database to accept or reject (shape alone never claims the key exists)'
);
recCheck(
    !RecoveryKeyService::isWellFormed('NZM' . str_repeat('0', 28) . '1'),
    'A wrong checksum is rejected before any database lookup'
);

recCheck(
    RecoveryKeyService::format($normalized) === $key,
    'format() reproduces the printed card key exactly'
);

// ------------------------------------------------------- operator-code shape
// The exact string from the support-code generator: five groups of four.
recCheck(
    RecoveryTokenService::looksLikeCode('2BCP-3KMV-9EW3-VFB7-EGSU'),
    'A five-group operator code is recognised'
);
recCheck(
    RecoveryTokenService::looksLikeCode('2bcp3kmv9ew3vfb7egsu'),
    'Operator-code detection is case and dash insensitive'
);
recCheck(
    !RecoveryTokenService::looksLikeCode($keys[1]),
    'A Recovery Card key is never routed as an operator code'
);
recCheck(
    !RecoveryTokenService::looksLikeCode('NZC-ABCD-EFGH-JKMN-PQRS-TUVW-XYZ2'),
    'A console code is never routed as an operator code'
);
recCheck(
    !RecoveryTokenService::looksLikeCode('2BCP-3KMV-9EW3-VFB7-EGS'),
    'A 19-character string is not an operator code'
);
recCheck(
    !RecoveryTokenService::looksLikeCode('2BCP-3KMV-9EW3-VFB7-EGS!'),
    'A 20-character string with punctuation is not an operator code'
);

// ------------------------------------------------------------ password policy
recCheck(
    PasswordPolicyService::validate('') === PasswordPolicyService::ERR_REQUIRED,
    'Empty password is refused'
);
recCheck(
    PasswordPolicyService::validate('Short-1') === PasswordPolicyService::ERR_TOO_SHORT,
    'A password below the minimum length is refused'
);
recCheck(
    PasswordPolicyService::validate('Sunny-Bridge-42', 'Sunny-Bridge-43') === PasswordPolicyService::ERR_MISMATCH,
    'Mismatched confirmation is refused'
);
recCheck(
    PasswordPolicyService::validate('password1234') === PasswordPolicyService::ERR_COMMON,
    'A common password is refused'
);
recCheck(
    PasswordPolicyService::validate('111111111111') === PasswordPolicyService::ERR_WEAK,
    'A single repeated character is refused as weak'
);
recCheck(
    PasswordPolicyService::validate('AhmedHassan-42', 'AhmedHassan-42', 'ahmed') === PasswordPolicyService::ERR_IDENTITY,
    'A password containing the username is refused'
);
recCheck(
    PasswordPolicyService::validate('Hassan-School-42', 'Hassan-School-42', 'khalid', 'Hassan Ali') === PasswordPolicyService::ERR_IDENTITY,
    'A password containing part of the full name is refused'
);

$currentHash = password_hash('Sunny-Bridge-42', PASSWORD_BCRYPT);
recCheck(
    PasswordPolicyService::validate('Sunny-Bridge-42', 'Sunny-Bridge-42', null, null, $currentHash) === PasswordPolicyService::ERR_REUSED,
    'Reusing the current password is refused'
);
recCheck(
    PasswordPolicyService::validate('Sunny-Bridge-99', 'Sunny-Bridge-99', 'khalid', 'Khalid Mansour', $currentHash) === null,
    'A long, unrelated passphrase is accepted'
);
recCheck(
    PasswordPolicyService::validate('مرحبا-بكم-في-المدرسة', 'مرحبا-بكم-في-المدرسة') === null,
    'A long Arabic passphrase is accepted'
);

// ------------------------------------------------------- one-time codes
$code = AccountActivationService::generateCode();
recCheck(
    (bool) preg_match('/^NZA(-[0-9A-HJKMNP-TV-Z]{4}){5}$/', $code),
    'An activation code has the readable NZA-XXXX-... shape',
    $code
);
recCheck(
    strcspn($code, 'ILOU') === strlen($code),
    'Activation codes avoid ambiguous characters (I, L, O, U)'
);
recCheck(
    AccountActivationService::isWellFormed(AccountActivationService::normalize($code)),
    'A generated activation code passes its own routing check'
);
$recovery = AccountActivationService::generateCode(AccountActivationService::PURPOSE_RECOVERY);
recCheck(
    (bool) preg_match('/^NZR(-[0-9A-HJKMNP-TV-Z]{4}){5}$/', $recovery),
    'A recovery code is distinguishable from an activation code'
);

$batch = [];
for ($i = 0; $i < 200; $i++) {
    $batch[] = AccountActivationService::generateCode();
}
recCheck(count(array_unique($batch)) === 200, 'One-time codes do not repeat');

recCheck(
    method_exists(AccountActivationService::class, 'redeem')
        && !method_exists(AssistedRecoveryService::class, 'temporaryPassword'),
    'The administrator path issues a code, not a temporary password'
);

// ------------------------------------------------------ common-password list
$list = dirname(__DIR__) . '/resources/security/common-passwords.txt';
$lines = is_file($list) ? file($list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
recCheck(count($lines ?: []) >= 100, 'The common-password block list is present and populated');

// --------------------------------------------------------- no secret in URL
$controller = (string) file_get_contents(dirname(__DIR__) . '/app/controllers/RecoveryController.php');
recCheck(
    !preg_match('/redirect\([^)]*(recovery_key|new_key|password)/i', $controller),
    'No recovery secret is placed in a redirect URL'
);
recCheck(
    str_contains($controller, 'Response::noStore()'),
    'Recovery responses are marked no-store'
);

// -------------------------------------------- SQL placeholders are not reused
// The bug that broke every card reset on a real database: MySQL runs real
// server-side prepares, and `:now` used twice in one UPDATE raises
// SQLSTATE HY093 ("Invalid parameter number"). A unit test that only checked
// the happy path through emulated prepares never saw it.
$roots = [
    dirname(__DIR__) . '/app',
    dirname(__DIR__) . '/resources/recovery-console',
    dirname(__DIR__) . '/bin',
];
$duplicatePlaceholders = [];
foreach ($roots as $root) {
    if (!is_dir($root)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $line = 0;
        foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
            if (!is_array($token)) {
                continue;
            }
            $line = $token[2];
            if ($token[0] !== T_CONSTANT_ENCAPSED_STRING && $token[0] !== T_ENCAPSED_AND_WHITESPACE) {
                continue;
            }
            $text = $token[1];
            if (preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b/i', $text) !== 1) {
                continue;
            }
            if (!preg_match_all('/:([a-z_][a-z0-9_]*)/i', $text, $matches)) {
                continue;
            }
            $counts = array_count_values($matches[1]);
            $duplicates = array_keys(array_filter($counts, static fn (int $count): bool => $count > 1));
            if ($duplicates !== []) {
                $duplicatePlaceholders[] = basename($file->getPathname()) . ':' . $line
                    . ' (' . implode(', ', $duplicates) . ')';
            }
        }
    }
}
recCheck(
    $duplicatePlaceholders === [],
    'No SQL statement reuses one named placeholder',
    implode('; ', $duplicatePlaceholders)
);

// ------------------------------------------------------- portable console kit
$kitDir = dirname(__DIR__) . '/resources/recovery-console';
$missingKitFiles = array_values(array_filter(
    RecoveryConsoleKitService::FILES,
    static fn (string $file): bool => !is_file($kitDir . '/' . $file)
));
recCheck($missingKitFiles === [], 'The portable console kit ships every file it lists', implode(', ', $missingKitFiles));

$kitConfig = RecoveryConsoleKitService::configArray(['site_code' => 'NZM-TST-123']);
recCheck(
    ($kitConfig['mode'] ?? '') === 'db'
        && ($kitConfig['db']['username'] ?? '') === 'nizam_recovery'
        && ($kitConfig['db']['password'] ?? '') === '',
    'The default kit uses the restricted database account and no password'
);

$apiConfig = RecoveryConsoleKitService::configArray([
    'site_code' => 'NZM-TST-123',
    'token' => 'NZC-' . str_repeat('A', 32),
    'base_url' => 'http://127.0.0.1:8099',
]);
recCheck(
    ($apiConfig['mode'] ?? '') === 'api'
        && ($apiConfig['api']['base_url'] ?? '') === 'http://127.0.0.1:8099',
    'Supplying a console code switches the kit to API mode'
);

$rejectedBadToken = false;
try {
    RecoveryConsoleKitService::configArray(['token' => 'NOT-A-CONSOLE-CODE']);
} catch (RuntimeException) {
    $rejectedBadToken = true;
}
recCheck($rejectedBadToken, 'A malformed console code is rejected, not embedded');

recCheck(
    RecoveryConsoleTokenService::looksLikeCode('NZC-' . str_repeat('A', 32))
        && !RecoveryTokenService::looksLikeCode('NZC-' . str_repeat('A', 32))
        && !RecoveryConsoleTokenService::looksLikeCode((string) $keys[0]),
    'Support, card and console codes are told apart by shape'
);

echo "\n";
echo $failed === 0 ? "PASS: account recovery contract\n" : "FAIL: {$failed} check(s) failed\n";
exit($failed === 0 ? 0 : 1);
