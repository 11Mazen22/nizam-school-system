<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Nizam -- decision #11 / §O-18 image upload handling (student/teacher
 * photos, school logo). Every layer §O-18 asked for: (1) strict MIME +
 * extension whitelist, re-encoded on upload so a disguised-executable never
 * survives as bytes worth executing; (2) a randomly generated filename,
 * never the name the browser sent; (3) storage outside any path a browser
 * can request directly -- a controller streams the file back, per §S-10 by
 * database id, never a client-supplied path (see StudentController::photo()
 * / TeacherController::photo() / SettingsController::logo()).
 *
 * Validation and re-encoding are identical for every deployment target --
 * only the final write/read/delete step branches on whether Supabase
 * Storage is actually configured (SUPABASE_URL + SUPABASE_SERVICE_ROLE_KEY
 * in the environment). The cloud path uploads to Supabase Storage. The
 * local path writes to disk under storage/uploads/ -- for the offline
 * XAMPP deployment exactly as originally built, and for the online target
 * onto the platform's persistent volume (NIZAM_DATA_PATH), because a
 * container's own disk is ephemeral -- a redeploy or restart can wipe
 * local files, which the offline deployment never had to consider.
 */
final class UploadService
{
    private const MAX_BYTES = 2 * 1024 * 1024; // 2 MB -- a photo/logo, not a document
    private const DOCUMENT_MAX_BYTES = 20 * 1024 * 1024;
    /** @var array<string,string> real (finfo-detected) MIME -> canonical extension */
    private const ALLOWED_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];
    /** @var array<string,string> canonical MIME => extension for office documents */
    private const DOCUMENT_MIME = [
        'application/pdf' => 'pdf',
        'text/plain' => 'txt',
        'text/csv' => 'csv',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
    ];

    /** Supabase Storage bucket for the pgsql/online path -- private, mirrors the local storage/uploads/ directory name. */
    private const BUCKET = 'uploads';

    /**
     * @param array{name:string,type:string,tmp_name:string,error:int,size:int} $file one $_FILES[...] entry
     * @param 'students'|'teachers'|'school' $type subfolder under storage/uploads/
     * @param int $maxDimension optional longest-edge cap; signature/stamp art
     *   is embedded into documents, so a 4000px phone photo of a signature
     *   would inflate every printed page for no visible gain
     * @return string relative path to store in the DB, e.g. "students/ab12....jpg"
     * @throws RuntimeException 'no_file'|'upload_error'|'too_large'|'invalid_type'|'not_an_image'|'write_failed'
     */
    public function store(array $file, string $type, int $maxDimension = 0): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('no_file');
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('upload_error');
        }
        // Trust filesize() over the client-declared 'size' field -- $_FILES
        // is otherwise trusted enough here because is_uploaded_file() below
        // confirms tmp_name genuinely came from this request's own upload,
        // not an attacker-supplied path.
        if (!is_uploaded_file($file['tmp_name']) || filesize($file['tmp_name']) > self::MAX_BYTES) {
            throw new RuntimeException('too_large');
        }

        // Real, sniffed content type -- never the client-declared 'type' field,
        // which is fully attacker-controlled and routinely wrong.
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $realMime = $finfo !== false ? finfo_file($finfo, $file['tmp_name']) : false;
        if ($finfo !== false) {
            finfo_close($finfo);
        }
        if ($realMime === false || !isset(self::ALLOWED_MIME[$realMime])) {
            throw new RuntimeException('invalid_type');
        }
        $extension = self::ALLOWED_MIME[$realMime];

        // getimagesize() additionally confirms the bytes actually decode as a
        // real raster image (not, say, a valid-looking header on garbage
        // data) -- belt-and-braces alongside the MIME sniff before anything
        // touches GD.
        $dimensions = @getimagesize($file['tmp_name']);
        if ($dimensions === false) {
            throw new RuntimeException('not_an_image');
        }

        // Re-encoding (decision #11's original control): decode then
        // re-save through GD, which only ever emits a clean image stream --
        // this is what neutralizes a polyglot file (valid image bytes with a
        // malicious payload appended/embedded) regardless of what container
        // tricks produced it, and strips EXIF/metadata as a side effect.
        $image = $realMime === 'image/png' ? @imagecreatefrompng($file['tmp_name']) : @imagecreatefromjpeg($file['tmp_name']);
        if ($image === false) {
            throw new RuntimeException('not_an_image');
        }

        // A signature is usually transparent PNG line art. imagepng() only
        // writes the alpha channel when imagesavealpha is on; without it the
        // transparent background round-trips to a solid block, which would
        // print behind every signature.
        imagealphablending($image, false);
        imagesavealpha($image, true);

        if ($maxDimension > 0) {
            $width = imagesx($image);
            $height = imagesy($image);
            $longest = max($width, $height);
            if ($longest > $maxDimension) {
                $ratio = $maxDimension / $longest;
                $scaled = imagescale(
                    $image,
                    max(1, (int) round($width * $ratio)),
                    max(1, (int) round($height * $ratio)),
                    IMG_BICUBIC
                );
                if ($scaled !== false) {
                    imagedestroy($image);
                    $image = $scaled;
                    imagealphablending($image, false);
                    imagesavealpha($image, true);
                }
            }
        }

        // §O-18 layer 1: a randomly generated filename, never the name the
        // browser sent.
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $relativePath = $type . '/' . $filename;

        if (self::isCloudStorage()) {
            // Cloud-storage deployment -- encode into memory (GD writes to
            // the output buffer when the filename argument is omitted) and
            // ship the bytes to Supabase Storage.
            ob_start();
            $written = $extension === 'png' ? imagepng($image) : imagejpeg($image, null, 90);
            $contents = ob_get_clean();
            imagedestroy($image);
            if (!$written || $contents === false || $contents === '') {
                throw new RuntimeException('write_failed');
            }
            try {
                self::storage()->upload(self::BUCKET, $relativePath, $contents, $extension === 'png' ? 'image/png' : 'image/jpeg');
            } catch (RuntimeException) {
                throw new RuntimeException('write_failed');
            }
            return $relativePath;
        }

        $dir = self::directory($type);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            imagedestroy($image);
            throw new RuntimeException('write_failed');
        }

        $absolute = $dir . '/' . $filename;
        $written = $extension === 'png'
            ? imagepng($image, $absolute)
            : imagejpeg($image, $absolute, 90);
        imagedestroy($image);

        if (!$written) {
            throw new RuntimeException('write_failed');
        }

        return $relativePath;
    }

    /**
     * Store a document uploaded through a normal multipart request.
     *
     * @param array{name:string,type:string,tmp_name:string,error:int,size:int} $file
     * @return array{stored_name:string,original_name:string,mime_type:string,size_bytes:int,checksum_sha256:string}
     * @throws RuntimeException 'no_file'|'upload_error'|'too_large'|'invalid_type'|'write_failed'
     */
    public function storeDocument(array $file, string $type = 'executive_documents'): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('no_file');
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('upload_error');
        }
        if (!is_uploaded_file((string) $file['tmp_name'])) {
            throw new RuntimeException('upload_error');
        }
        return $this->persistDocument((string) $file['tmp_name'], (string) ($file['name'] ?? 'document'), $type);
    }

    /**
     * Store a document from a path already controlled by the server (trusted
     * import or automated lifecycle test). Never pass a request parameter as
     * $path: this bypasses the is_uploaded_file() check by design.
     *
     * @return array{stored_name:string,original_name:string,mime_type:string,size_bytes:int,checksum_sha256:string}
     */
    public function storeDocumentFromPath(string $path, string $originalName, string $type = 'executive_documents'): array
    {
        if (!is_file($path)) {
            throw new RuntimeException('no_file');
        }
        return $this->persistDocument($path, $originalName, $type);
    }

    /** @return array{stored_name:string,original_name:string,mime_type:string,size_bytes:int,checksum_sha256:string} */
    private function persistDocument(string $path, string $originalName, string $type): array
    {
        $size = filesize($path);
        if ($size === false || $size <= 0 || $size > self::DOCUMENT_MAX_BYTES) {
            throw new RuntimeException('too_large');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $realMime = $finfo !== false ? finfo_file($finfo, $path) : false;
        if ($finfo !== false) {
            finfo_close($finfo);
        }
        $realMime = is_string($realMime) ? strtolower($realMime) : '';

        $originalName = basename(str_replace('\\', '/', $originalName));
        $originalName = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName));
        $originalExt = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        $mime = $realMime;
        $extension = self::DOCUMENT_MIME[$realMime] ?? null;

        // finfo reports OOXML packages as application/zip or octet-stream on
        // some Windows builds. Accept that only when the original extension
        // is a supported OOXML type AND the package really contains the
        // required [Content_Types].xml plus its document folder.
        if (($realMime === 'application/zip' || $realMime === 'application/octet-stream')
            && in_array($originalExt, ['docx', 'xlsx', 'pptx'], true)
            && $this->isValidOoxml($path, $originalExt)) {
            $extension = $originalExt;
            $mime = match ($extension) {
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            };
        }

        // A plain-text sniff cannot distinguish CSV/TXT reliably; choose the
        // extension the user supplied only after the bytes were sniffed as text.
        if ($realMime === 'text/plain' && in_array($originalExt, ['csv', 'txt'], true)) {
            $extension = $originalExt;
            $mime = $originalExt === 'csv' ? 'text/csv' : 'text/plain';
        }

        if ($extension === null || !in_array($extension, self::DOCUMENT_MIME, true)) {
            throw new RuntimeException('invalid_type');
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('write_failed');
        }

        $storedName = $type . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
        if (self::isCloudStorage()) {
            try {
                self::storage()->upload(self::BUCKET, $storedName, $contents, $mime);
            } catch (RuntimeException) {
                throw new RuntimeException('write_failed');
            }
        } else {
            $dir = self::directory($type);
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new RuntimeException('write_failed');
            }
            if (file_put_contents(self::root() . '/' . $storedName, $contents, LOCK_EX) === false) {
                throw new RuntimeException('write_failed');
            }
        }

        return [
            'stored_name' => $storedName,
            'original_name' => mb_substr($originalName !== '' ? $originalName : ('document.' . $extension), 0, 200),
            'mime_type' => $mime,
            'size_bytes' => $size,
            'checksum_sha256' => hash('sha256', $contents),
        ];
    }

    private function isValidOoxml(string $path, string $extension): bool
    {
        if (!class_exists(\ZipArchive::class)) {
            return false;
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return false;
        }
        $requiredDir = match ($extension) {
            'docx' => 'word/',
            'xlsx' => 'xl/',
            'pptx' => 'ppt/',
        };
        $valid = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName($requiredDir) !== false;
        $zip->close();
        return $valid;
    }

    /** Removes a previously stored file. Only ever called with a path this class itself generated and the caller read back from its own database row -- never client input (§S-10). */
    public function delete(?string $relativePath): void
    {
        $relativePath = self::safeRelative($relativePath);
        if ($relativePath === null) {
            return;
        }

        if (self::isCloudStorage()) {
            try {
                self::storage()->delete(self::BUCKET, $relativePath);
            } catch (RuntimeException) {
                // Best-effort, matching the local-disk branch's @unlink --
                // a delete failure here must never block the caller's own
                // (already-committed) database update.
            }
            return;
        }

        $absolute = self::root() . '/' . $relativePath;
        if (is_file($absolute)) {
            @unlink($absolute);
        }
    }

    /**
     * Streams a stored file back with an explicitly-set Content-Type
     * (§O-18 layer 2) -- never left for Apache to guess from the extension.
     * The caller resolves $relativePath from a database row it already
     * looked up by id; this method never accepts anything from the request
     * directly (§S-10).
     */
    public function stream(?string $relativePath): void
    {
        $contents = self::retrieve($relativePath);
        if ($contents === null) {
            \App\ErrorHandler::renderNotFound();
            return;
        }
        \App\Response::inlineFile($contents, self::contentType($relativePath));
    }

    /**
     * Raw bytes of a stored file, or null if there is none / it can't be
     * read -- for a caller that embeds the bytes itself rather than sending
     * them as the HTTP response (ExportService::logoDataUri(), which embeds
     * the school logo into an exported PDF as a data: URI). Same §S-10
     * contract as stream(): $relativePath always comes from a database row
     * the caller already looked up, never client input.
     */
    public static function retrieve(?string $relativePath): ?string
    {
        $relativePath = self::safeRelative($relativePath);
        if ($relativePath === null) {
            return null;
        }

        if (self::isCloudStorage()) {
            try {
                return self::storage()->download(self::BUCKET, $relativePath);
            } catch (RuntimeException) {
                return null;
            }
        }

        $absolute = self::root() . '/' . $relativePath;
        if (!is_file($absolute)) {
            return null;
        }
        return (string) file_get_contents($absolute);
    }

    private static function contentType(?string $relativePath): string
    {
        $extension = strtolower(pathinfo((string) $relativePath, PATHINFO_EXTENSION));
        return $extension === 'png' ? 'image/png' : 'image/jpeg';
    }

    /**
     * A stored path is a class-generated relative path such as
     * "executive_documents/<32 hex>.pdf". Refusing any absolute path or a
     * `..` segment here means a caller mistake can never read or unlink a
     * file outside the uploads directory, even though callers are already
     * required to use database-owned paths (A'S-10 / A'O-18).
     */
    private static function safeRelative(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }
        $path = str_replace('\\', '/', $path);
        $path = trim($path);
        if ($path === '' || str_starts_with($path, '/') || preg_match('#(^|/)\.\.(/|$)#', $path) === 1) {
            return null;
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return null;
        }

        return $path;
    }

    private static function isCloudStorage(): bool
    {
        // The real cloud-vs-disk switch -- Supabase Storage credentials in
        // the environment -- not the database driver. A Postgres deployment
        // with its own persistent volume (Railway-native) keeps files on
        // disk; a Supabase deployment uploads them. Every branch that reads
        // or writes a file uses this same predicate so store/delete/retrieve
        // can never disagree about where a file lives.
        return SupabaseStorageClient::configured();
    }

    private static function storage(): SupabaseStorageClient
    {
        return new SupabaseStorageClient();
    }

    private static function directory(string $type): string
    {
        return self::root() . '/' . $type;
    }

    /** storage/uploads -- outside public/, already unreachable by direct URL under the root deny-all .htaccess (§S-4); storage/uploads/.htaccess adds the O-18 execution-lockout as defense in depth. Local-disk (mysql) deployment only. */
    private static function root(): string
    {
        return dataPath() . '/storage/uploads';
    }
}
