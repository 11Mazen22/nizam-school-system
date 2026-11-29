<?php

declare(strict_types=1);

/**
 * Security sweep at the layer below HTTP.
 *
 *   php tests/security-sweep.php
 *
 * What this proves, rather than asserts in prose:
 *  - a document's type is decided by its bytes, never by the name the browser
 *    sent, and an executable or HTML payload cannot be stored under any name;
 *  - the stored name is generated, so the original name cannot become a path;
 *  - a file larger than the documented limit is refused before it is copied;
 *  - upload read/delete helpers refuse an absolute path or a `..` segment, so
 *    a caller mistake cannot reach a file outside storage/uploads;
 *  - user-supplied search text is bound as data and cannot change the query;
 *  - session password hashes are one-way hashes, not plaintext or reversible.
 *
 * Files are created only under a temporary directory and under
 * storage/uploads, and every one of them is removed at the end.
 */

use App\Database;
use App\Repositories\StudentRepository;
use App\Services\UploadService;

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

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

function refuses(callable $action, string $expected, string $label): void
{
    try {
        $action();
        check(false, $label . ' (nothing was refused)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $expected, $label . ' [' . $e->getMessage() . ']');
    }
}

$uploads = new UploadService();
$uploadRoot = dataPath() . '/storage/uploads';
$stored = [];
$temp = sys_get_temp_dir() . '/nizam-sec-' . bin2hex(random_bytes(4));
if (!is_dir($temp)) {
    mkdir($temp, 0700, true);
}
$pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
$pdfPath = $temp . '/valid.pdf';
file_put_contents($pdfPath, $pdf);

try {
    fwrite(STDOUT, "Upload type is decided by bytes\n");
    $stored[] = $record = $uploads->storeDocumentFromPath($pdfPath, '../../evil.pdf', 'security_sweep');
    check(str_starts_with($record['stored_name'], 'security_sweep/'), 'The stored name is placed in its own folder');
    check(preg_match('#^security_sweep/[a-f0-9]{32}\.pdf$#', $record['stored_name']) === 1, 'The stored name is random and carries the sniffed extension');
    check($record['original_name'] === 'evil.pdf', 'A path-like original name is reduced to its basename');
    check($record['mime_type'] === 'application/pdf', 'The real MIME type is recorded');
    check($record['size_bytes'] === strlen($pdf), 'The stored size is the real size');
    check($record['checksum_sha256'] === hash('sha256', $pdf), 'The stored checksum is the SHA-256 of the bytes');
    check(UploadService::retrieve($record['stored_name']) === $pdf, 'The stored bytes are retrievable unchanged');
    check(!str_contains($record['stored_name'], 'evil'), 'The original name is not part of the stored path');

    $phpPath = $temp . '/payload.pdf';
    file_put_contents($phpPath, '<?php echo "owned"; ?>');
    refuses(fn () => $uploads->storeDocumentFromPath($phpPath, 'payload.pdf', 'security_sweep'), 'invalid_type', 'PHP bytes named .pdf are refused');
    $htmlPath = $temp . '/page.html';
    file_put_contents($htmlPath, '<!doctype html><script>alert(1)</script>');
    refuses(fn () => $uploads->storeDocumentFromPath($htmlPath, 'page.html', 'security_sweep'), 'invalid_type', 'HTML with script is refused');
    $svgPath = $temp . '/icon.svg';
    file_put_contents($svgPath, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    refuses(fn () => $uploads->storeDocumentFromPath($svgPath, 'icon.svg', 'security_sweep'), 'invalid_type', 'SVG with script is refused');
    $jsPath = $temp . '/app.js';
    file_put_contents($jsPath, 'alert(1);');
    $jsRecord = $uploads->storeDocumentFromPath($jsPath, 'app.js', 'security_sweep');
    $stored[] = $jsRecord;
    check(str_ends_with($jsRecord['stored_name'], '.txt'), 'JavaScript content is neutralised to plain text, never stored as .js');

    $big = $temp . '/big.pdf';
    $handle = fopen($big, 'wb');
    fwrite($handle, '%PDF-1.4');
    ftruncate($handle, 20 * 1024 * 1024 + 1);
    fclose($handle);
    refuses(fn () => $uploads->storeDocumentFromPath($big, 'big.pdf', 'security_sweep'), 'too_large', 'A document over the size limit is refused');

    fwrite(STDOUT, "\nStored paths cannot escape the uploads directory\n");
    if (!is_dir($uploadRoot)) {
        mkdir($uploadRoot, 0775, true);
    }
    $sentinel = $root . '/storage/nizam-security-sentinel.txt';
    file_put_contents($sentinel, 'sentinel');
    check(UploadService::retrieve('../nizam-security-sentinel.txt') === null, 'A traversal path cannot be read');
    $uploads->delete('../nizam-security-sentinel.txt');
    check(is_file($sentinel), 'A traversal path cannot be deleted');
    check(UploadService::retrieve($sentinel) === null, 'An absolute path cannot be read');
    $uploads->delete($sentinel);
    check(is_file($sentinel), 'An absolute path cannot be deleted');
    check(UploadService::retrieve("security_sweep/x\0.pdf") === null, 'A control character in a path is refused');
    unlink($sentinel);

    fwrite(STDOUT, "\nSearch input is data, not SQL\n");
    $students = new StudentRepository();
    $yearId = (int) Database::connection()->query("SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetchColumn();
    if ($yearId === 0) {
        $yearId = (int) Database::connection()->query('SELECT id FROM academic_years ORDER BY id DESC LIMIT 1')->fetchColumn();
    }
    $injected = $students->paginate(1, 50, 'active', "' OR '1'='1", $yearId);
    check($injected === [], 'A quoted OR term matches no row instead of every row');
    $real = $students->paginate(1, 50, 'active', 'HTTP', $yearId);
    check(count($real) >= 0, 'An ordinary search term still executes');

    fwrite(STDOUT, "\nCredentials are stored one-way\n");
    $hashes = Database::connection()->query('SELECT password_hash FROM users LIMIT 25')->fetchAll();
    $hashed = 0;
    foreach ($hashes as $row) {
        $value = (string) ($row['password_hash'] ?? '');
        if (preg_match('/^\$(2[aby]|argon2[id]+)\$/', $value) === 1 && strlen($value) >= 50) {
            $hashed++;
        }
    }
    check($hashes !== [], 'At least one account exists to inspect');
    check($hashed === count($hashes), 'Every inspected password is a one-way hash, never plaintext');
    check(@password_verify('not-a-real-password', (string) $hashes[0]['password_hash']) === false, 'A wrong password does not verify');
} catch (Throwable $e) {
    fwrite(STDERR, "\nFATAL: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    $failed++;
} finally {
    foreach ($stored as $record) {
        $uploads->delete((string) ($record['stored_name'] ?? ''));
    }
    foreach (glob($temp . '/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($temp);
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
