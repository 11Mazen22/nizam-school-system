<?php

declare(strict_types=1);

/**
 * Build a portable Nizam Recovery Console folder (and optionally a ZIP).
 *
 *   php bin/build-recovery-console.php                    Build into storage/recovery-console
 *   php bin/build-recovery-console.php --out D:\Kit       Build somewhere else
 *   php bin/build-recovery-console.php --zip              Also produce a .zip next to it
 *   php bin/build-recovery-console.php --token NZC-...    Pre-fill API mode with a console code
 *
 * The folder is self-contained: PHP + that folder + database details (or a
 * console code) is all the manager needs. It deliberately does NOT contain the
 * application source, so it keeps working when the site itself is broken.
 *
 * By default the generated config.php uses the restricted `nizam_recovery`
 * database account with an empty password, and grants-mysql.sql /
 * grants-postgres.sql create it. Pass --with-app-credentials only if you
 * understand that this copies the application's own database login into a
 * portable file; those credentials are stronger than the console needs.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\RecoveryConsoleKitService;

$args = array_values(array_slice($argv ?? [], 1));

/** @return array{0:?string,1:?string} value, error */
function buildOption(array $args, string $name): array
{
    $index = array_search($name, $args, true);
    if ($index === false) {
        return [null, null];
    }
    $value = $args[$index + 1] ?? null;
    if ($value === null || str_starts_with($value, '--')) {
        return [null, $name . ' needs a value'];
    }
    return [(string) $value, null];
}

function buildFlag(array $args, string $name): bool
{
    return in_array($name, $args, true);
}

function buildFail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

if (buildFlag($args, '--help') || buildFlag($args, '-h')) {
    fwrite(STDOUT, "Build the portable Recovery Console\n\n");
    fwrite(STDOUT, "  php bin/build-recovery-console.php [--out DIR] [--zip]\n");
    fwrite(STDOUT, "      [--token NZC-...] [--base-url URL] [--site-code NZM-XXX-XXX]\n");
    fwrite(STDOUT, "      [--with-app-credentials] [--force]\n\n");
    fwrite(STDOUT, "  --out DIR               Destination folder (default storage/recovery-console)\n");
    fwrite(STDOUT, "  --zip                   Also write nizam-recovery-console.zip beside the folder\n");
    fwrite(STDOUT, "  --token NZC-...         Pre-fill API mode and embed this console code\n");
    fwrite(STDOUT, "  --base-url URL          Site address for API mode (default 127.0.0.1:8099)\n");
    fwrite(STDOUT, "  --site-code NZM-...     Override the site code (default: from the database)\n");
    fwrite(STDOUT, "  --with-app-credentials  Use the application DB login instead of nizam_recovery\n");
    fwrite(STDOUT, "  --force                 Overwrite an existing destination folder\n");
    exit(0);
}

[$outArg, $outError] = buildOption($args, '--out');
if ($outError !== null) {
    buildFail($outError);
}
[$tokenArg, $tokenError] = buildOption($args, '--token');
if ($tokenError !== null) {
    buildFail($tokenError);
}
[$baseUrlArg, $baseUrlError] = buildOption($args, '--base-url');
if ($baseUrlError !== null) {
    buildFail($baseUrlError);
}
[$siteCodeArg, $siteCodeError] = buildOption($args, '--site-code');
if ($siteCodeError !== null) {
    buildFail($siteCodeError);
}

$out = $outArg !== null && $outArg !== ''
    ? $outArg
    : dirname(__DIR__) . '/storage/recovery-console';

$options = [
    'token' => (string) ($tokenArg ?? ''),
    'base_url' => (string) ($baseUrlArg ?? 'http://127.0.0.1:8099'),
    'site_code' => (string) ($siteCodeArg ?? ''),
    'with_app_credentials' => buildFlag($args, '--with-app-credentials'),
];

try {
    $result = RecoveryConsoleKitService::write($out, $options, buildFlag($args, '--force'));
} catch (Throwable $e) {
    buildFail($e->getMessage());
}

fwrite(STDOUT, 'Recovery Console built: ' . $result['directory'] . "\n");
fwrite(STDOUT, 'Mode: ' . $result['mode'] . "\n");
fwrite(STDOUT, 'Site code: ' . ($result['site_code'] !== '' ? $result['site_code'] : '(not set yet)') . "\n");
fwrite(STDOUT, 'Database: ' . $result['database'] . "\n");

if ($result['mode'] === 'db' && !$options['with_app_credentials']) {
    fwrite(STDOUT, "\nNext: run grants-mysql.sql (or grants-postgres.sql), set the password in\n");
    fwrite(STDOUT, "config.php, then run `php verify.php` inside the folder.\n");
}

if (buildFlag($args, '--zip')) {
    $zipPath = dirname($result['directory']) . DIRECTORY_SEPARATOR . 'nizam-recovery-console.zip';
    try {
        $bytes = RecoveryConsoleKitService::archiveBytes($options);
        if (file_put_contents($zipPath, $bytes) === false) {
            throw new RuntimeException('Could not write the zip.');
        }
        fwrite(STDOUT, "\nZip: {$zipPath}\n");
    } catch (Throwable $e) {
        buildFail($e->getMessage());
    }
}

fwrite(STDOUT, "Nothing was changed in the school database.\n");
