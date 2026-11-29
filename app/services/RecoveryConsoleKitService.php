<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Builds the portable Recovery Console kit.
 *
 * The kit is deliberately small and self-contained: PHP + this folder + a
 * database login (or a console code) is everything the manager needs. It does
 * not contain the application source, which is exactly why it still works
 * when the site itself is broken.
 *
 * One builder, two callers: bin/build-recovery-console.php writes a folder on
 * the server, Settings > Security streams the same kit as a ZIP. Keeping the
 * file list, the generated config and the checksums here means the two can
 * never drift apart.
 */
final class RecoveryConsoleKitService
{
    public const FILES = [
        'console.php',
        'verify.php',
        'start.cmd',
        'start.sh',
        'config.example.php',
        'grants-mysql.sql',
        'grants-postgres.sql',
        'README-AR.md',
        'README-EN.md',
    ];

    public static function sourceDirectory(): string
    {
        return dirname(__DIR__, 2) . '/resources/recovery-console';
    }

    /**
     * Write the kit into $outDir.
     *
     * @param array{mode?:string,token?:string,base_url?:string,site_code?:string,with_app_credentials?:bool} $options
     * @return array{directory:string,mode:string,site_code:string,database:string}
     */
    public static function write(string $outDir, array $options = [], bool $force = false): array
    {
        $outDir = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $outDir), DIRECTORY_SEPARATOR);
        if (is_dir($outDir) && !$force) {
            $existing = array_diff(scandir($outDir) ?: [], ['.', '..']);
            if ($existing !== []) {
                throw new RuntimeException('Destination is not empty: ' . $outDir . ' (use --force to replace it)');
            }
        }
        if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
            throw new RuntimeException('Could not create: ' . $outDir);
        }

        $source = self::sourceDirectory();
        foreach (self::FILES as $file) {
            if (!is_file($source . DIRECTORY_SEPARATOR . $file)) {
                throw new RuntimeException('Missing kit file: ' . $file);
            }
            if (!copy($source . DIRECTORY_SEPARATOR . $file, $outDir . DIRECTORY_SEPARATOR . $file)) {
                throw new RuntimeException('Could not write: ' . $outDir . DIRECTORY_SEPARATOR . $file);
            }
        }

        $config = self::configArray($options);
        $written = self::configPhp($config);
        if (file_put_contents($outDir . DIRECTORY_SEPARATOR . 'config.php', $written) === false) {
            throw new RuntimeException('Could not write config.php');
        }

        $checksums = self::fileChecksums();
        if (file_put_contents(
            $outDir . DIRECTORY_SEPARATOR . 'checksums.txt',
            implode("\n", $checksums) . "\n"
        ) === false) {
            throw new RuntimeException('Could not write checksums.txt');
        }

        return [
            'directory' => $outDir,
            'mode' => (string) $config['mode'],
            'site_code' => (string) $config['site_code'],
            'database' => $config['db']['username'] . '@' . $config['db']['host'] . ':' . $config['db']['port'] . '/' . $config['db']['database'],
        ];
    }

    /**
     * The same kit as a single ZIP, for the Settings download.
     *
     * @param array{mode?:string,token?:string,base_url?:string,site_code?:string,with_app_credentials?:bool} $options
     */
    public static function archiveBytes(array $options = []): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The zip extension is not enabled on this server.');
        }

        $path = tempnam(sys_get_temp_dir(), 'nizam-kit-');
        if ($path === false) {
            throw new RuntimeException('Could not create a temporary file.');
        }

        try {
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the archive.');
            }

            $source = self::sourceDirectory();
            foreach (self::FILES as $file) {
                $zip->addFile($source . DIRECTORY_SEPARATOR . $file, 'nizam-recovery-console/' . $file);
            }

            $config = self::configArray($options);
            $configPhp = self::configPhp($config);
            $zip->addFromString('nizam-recovery-console/config.php', $configPhp);

            $checksums = self::fileChecksums();
            $zip->addFromString('nizam-recovery-console/checksums.txt', implode("\n", $checksums) . "\n");
            $zip->close();

            $bytes = file_get_contents($path);
            if (!is_string($bytes)) {
                throw new RuntimeException('Could not read the archive.');
            }
            return $bytes;
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param array{mode?:string,token?:string,base_url?:string,site_code?:string,with_app_credentials?:bool} $options
     * @return array<string,mixed>
     */
    public static function configArray(array $options = []): array
    {
        $appConfig = self::appConfig();
        $driver = (string) ($appConfig['driver'] ?? 'mysql') === 'pgsql' ? 'pgsql' : 'mysql';

        $db = [
            'driver' => $driver,
            'host' => (string) ($appConfig['host'] ?? '127.0.0.1'),
            'port' => (int) ($appConfig['port'] ?? ($driver === 'pgsql' ? 5432 : 3306)),
            'database' => (string) ($appConfig['database'] ?? 'nizam'),
            'username' => 'nizam_recovery',
            'password' => '',
            'charset' => (string) ($appConfig['charset'] ?? 'utf8mb4'),
        ];
        if (!empty($options['with_app_credentials'])) {
            $db['username'] = (string) ($appConfig['username'] ?? 'root');
            $db['password'] = (string) ($appConfig['password'] ?? '');
        }

        $token = trim((string) ($options['token'] ?? ''));
        if ($token !== '') {
            $normalized = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $token));
            if (!str_starts_with($normalized, 'NZC') || strlen($normalized) !== 35) {
                throw new RuntimeException('That is not a console code (it starts with NZC-).');
            }
        }

        $siteCode = (string) ($options['site_code'] ?? '');
        if ($siteCode === '') {
            try {
                $siteCode = RecoverySettingsService::siteCode();
            } catch (Throwable) {
                $siteCode = '';
            }
        }

        $baseUrl = rtrim((string) ($options['base_url'] ?? 'http://127.0.0.1:8099'), '/');

        return [
            'mode' => $token !== '' ? 'api' : 'db',
            'site_code' => $siteCode,
            'lang' => 'ar',
            'allow_remote' => false,
            'db' => $db,
            'api' => [
                'base_url' => $baseUrl,
                'token' => $token,
            ],
        ];
    }

    /** @param array<string,mixed> $config */
    public static function configPhp(array $config): string
    {
        return "<?php\n\n"
            . "/**\n * Generated by Nizam on " . date('Y-m-d H:i') . ".\n"
            . " * Contains database access details. Keep this folder offline and private.\n */\n\n"
            . 'return ' . var_export($config, true) . ";\n";
    }

    /** @return list<string> sha256sum lines for the shipped files */
    private static function fileChecksums(): array
    {
        $source = self::sourceDirectory();
        $lines = [];
        foreach (self::FILES as $file) {
            $lines[] = hash_file('sha256', $source . DIRECTORY_SEPARATOR . $file) . '  ' . $file;
        }

        return $lines;
    }

    /** @return array<string,mixed> */
    private static function appConfig(): array
    {
        try {
            $path = dataPath() . '/config/config.php';
            if (!is_file($path)) {
                return [];
            }
            $config = require $path;
            return is_array($config) ? $config : [];
        } catch (Throwable) {
            return [];
        }
    }
}
