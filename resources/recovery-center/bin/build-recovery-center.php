<?php

declare(strict_types=1);

/**
 * Build the distributable Nizam Admin Recovery Center.
 *
 *   php bin/build-recovery-center.php
 *   php bin/build-recovery-center.php --with-php
 *   php bin/build-recovery-center.php --with-php="C:\path\to\php"
 *   php bin/build-recovery-center.php --out="D:\packages"
 *
 * Output:
 *   dist/NizamRecoveryCenter-<version>/        ready-to-run folder
 *   dist/NizamRecoveryCenter-<version>.zip     the same folder as one file
 *   dist/NizamRecoveryCenter-<version>/checksums.txt
 *
 * The real config/config.php and storage/ are never copied: the package must
 * be safe to email or put on a USB stick. The owner configures it once after
 * unpacking. With --with-php the package also carries a private PHP runtime,
 * so the school computer needs nothing installed.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$version = trim((string) @file_get_contents($root . '/VERSION')) ?: '1.0.0';
$outRoot = $root . '/dist';
$withPhp = null;

foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--with-php') {
        $withPhp = '';
    } elseif (str_starts_with($argument, '--with-php=')) {
        $withPhp = substr($argument, strlen('--with-php='));
    } elseif (str_starts_with($argument, '--out=')) {
        $outRoot = rtrim(substr($argument, strlen('--out=')), '/\\');
    } elseif ($argument === '--help' || $argument === '-h') {
        echo "Usage: php bin/build-recovery-center.php [--with-php[=php.exe]] [--out=DIR]\n";
        exit(0);
    }
}

function fail(string $message): never
{
    fwrite(STDERR, "BUILD FAILED: {$message}\n");
    exit(1);
}

function removeTree(string $path): void
{
    if (!is_dir($path)) {
        if (is_file($path)) {
            @unlink($path);
        }
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($path);
}

function copyTree(string $source, string $target, array $skip = []): void
{
    if (!is_dir($target) && !@mkdir($target, 0775, true) && !is_dir($target)) {
        fail('cannot create ' . $target);
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($items as $item) {
        $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($source) + 1));
        foreach ($skip as $pattern) {
            if ($relative === $pattern || str_starts_with($relative, rtrim($pattern, '/') . '/')) {
                continue 2;
            }
        }
        $destination = $target . '/' . $relative;
        if ($item->isDir()) {
            if (!is_dir($destination) && !@mkdir($destination, 0775, true) && !is_dir($destination)) {
                fail('cannot create ' . $destination);
            }
            continue;
        }
        if (!@copy($item->getPathname(), $destination)) {
            fail('cannot copy ' . $relative);
        }
    }
}

$packageName = 'NizamRecoveryCenter-' . $version;
$stage = $outRoot . '/' . $packageName;
$zipPath = $outRoot . '/' . $packageName . '.zip';

echo "Nizam Admin Recovery Center {$version} -- build\n";
echo str_repeat('=', 58) . "\n";

if (!is_file($root . '/app/index.php') || !is_file($root . '/VERSION')) {
    fail('run this script from the recovery-center package (bin/ is missing its siblings)');
}

// Fresh stage. Never build on top of an older package.
removeTree($stage);
if (!is_dir($stage) && !@mkdir($stage, 0775, true) && !is_dir($stage)) {
    fail('cannot create ' . $stage);
}

$topLevel = [
    'app',
    'bin',
    'config',
    'documentation',
    'setup',
    'tests',
    'VERSION',
    'README.md',
    'README-AR.md',
    'RecoveryCenter.cmd',
    'Stop-RecoveryCenter.cmd',
    'launch.ps1',
    'stop.ps1',
];

foreach ($topLevel as $item) {
    $source = $root . '/' . $item;
    if (!file_exists($source)) {
        fail("required package item is missing: {$item}");
    }
    if (is_dir($source)) {
        $skip = $item === 'config' ? ['config.php'] : [];
        copyTree($source, $stage . '/' . $item, $skip);
        continue;
    }
    if (!@copy($source, $stage . '/' . $item)) {
        fail('cannot copy ' . $item);
    }
}

// A real credential file must never travel.
if (is_file($stage . '/config/config.php')) {
    fail('config/config.php leaked into the package');
}
if (is_dir($stage . '/storage')) {
    removeTree($stage . '/storage');
}
if (!is_file($stage . '/config/config.example.php')) {
    fail('config/config.example.php is missing');
}

// Optional private PHP runtime.
if ($withPhp !== null) {
    if ($withPhp === '') {
        $candidates = [
            $root . '/runtime/php/php.exe',
            (string) (getenv('RC_PHP') ?: ''),
            (string) (getenv('ProgramFiles') ?: '') . '/Hadaba Al-Ahram School/runtime/php/php.exe',
        ];
        foreach ($candidates as $candidate) {
            if ($candidate !== '' && is_file($candidate)) {
                $withPhp = $candidate;
                break;
            }
        }
    }
    if ($withPhp === '' || !is_file($withPhp)) {
        fail('--with-php was given but php.exe was not found; pass --with-php="C:\\path\\to\\php.exe"');
    }
    $runtimeDir = dirname($withPhp);
    copyTree($runtimeDir, $stage . '/runtime/php');
    echo "Bundled PHP runtime: {$runtimeDir}\n";
    if (!is_file($stage . '/runtime/php/php.exe')) {
        fail('the bundled runtime does not contain php.exe');
    }
}

// Checksums over everything the owner will run. Sorted for a stable diff.
$files = [];
$items = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS)
);
foreach ($items as $item) {
    if ($item->isFile()) {
        $files[] = str_replace('\\', '/', substr($item->getPathname(), strlen($stage) + 1));
    }
}
sort($files, SORT_STRING);

$checksums = '';
foreach ($files as $relative) {
    $checksums .= hash_file('sha256', $stage . '/' . $relative) . '  ' . $relative . "\n";
}
if (@file_put_contents($stage . '/checksums.txt', $checksums, LOCK_EX) === false) {
    fail('cannot write checksums.txt');
}

$manifest = [
    'name' => 'Nizam Admin Recovery Center',
    'version' => $version,
    'built_at' => date(DATE_ATOM),
    'php_minimum' => '8.1',
    'files' => count($files),
    'bytes' => array_sum(array_map(static fn (string $file): int => (int) filesize($stage . '/' . $file), $files)),
    'bundled_php' => $withPhp !== null,
];
@file_put_contents($stage . '/build.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

// ZIP. ZipArchive is present in the school's PHP build; a clear failure is
// better than a half-described package.
if (!class_exists('ZipArchive')) {
    fail('the zip extension is not enabled in this PHP build; the folder is ready at ' . $stage);
}
@unlink($zipPath);
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
    fail('cannot create ' . $zipPath);
}
$zip->addEmptyDir($packageName);
$zipFiles = $files;
$zipFiles[] = 'checksums.txt';
$zipFiles[] = 'build.json';
$zipFiles = array_values(array_unique($zipFiles));
sort($zipFiles, SORT_STRING);
foreach ($zipFiles as $relative) {
    $zip->addFile($stage . '/' . $relative, $packageName . '/' . $relative);
}
$zip->close();

// The ZIP must contain the same checksum file, and no config.
$verify = new ZipArchive();
if ($verify->open($zipPath) !== false) {
    $hasChecksums = $verify->locateName($packageName . '/checksums.txt') !== false;
    $hasConfig = $verify->locateName($packageName . '/config/config.php') !== false;
    $verify->close();
    if (!$hasChecksums) {
        fail('checksums.txt is missing from the ZIP');
    }
    if ($hasConfig) {
        fail('config/config.php leaked into the ZIP');
    }
}

$size = (int) filesize($zipPath);
echo str_repeat('-', 58) . "\n";
printf("Folder : %s\n", $stage);
printf("ZIP    : %s (%.1f MB)\n", $zipPath, $size / 1048576);
printf("Files  : %d (checksums.txt included)\n", count($files) + 2);
echo "\nNext: unpack on the owner's computer, run setup\\configure-recovery.ps1,\n";
echo "      then setup\\verify.php, then RecoveryCenter.cmd.\n";
exit(0);
