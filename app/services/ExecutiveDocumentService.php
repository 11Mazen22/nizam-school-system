<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ExecutiveDocumentRepository;
use App\Repositories\ExecutiveRepository;
use RuntimeException;
use Throwable;

/**
 * Executive Office document lifecycle.
 *
 * Files are private: they live outside public/, are named randomly, and are
 * only ever streamed through a permission-checked controller action. Every
 * version keeps its own checksum and original filename; a document is
 * archived rather than deleted so its audit history survives.
 */
final class ExecutiveDocumentService
{
    public const CATEGORIES = ['general', 'decision', 'meeting', 'policy', 'correspondence', 'financial', 'hr', 'academic', 'other'];
    public const CONFIDENTIALITY = ['normal', 'restricted'];

    public function __construct(
        private readonly ExecutiveDocumentRepository $repo = new ExecutiveDocumentRepository(),
        private readonly ExecutiveRepository $org = new ExecutiveRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
        private readonly UploadService $uploads = new UploadService(),
    ) {
    }

    public function canManage(): bool
    {
        return $this->executive->can('executive.documents.manage');
    }

    public function canView(array $document): bool
    {
        if (!$this->executive->can('executive.documents.view')) {
            return false;
        }
        return $document['confidentiality'] !== 'restricted'
            || $this->executive->can('executive.documents.confidential');
    }

    public function create(array $input, array $file): int
    {
        if (!$this->canManage()) {
            throw new RuntimeException('forbidden');
        }
        $meta = $this->validateMeta($input);
        return $this->createStored($meta, $this->uploads->storeDocument($file));
    }

    /** Trusted server-side import/test path; the source is already on disk. */
    public function createFromPath(array $input, string $path, string $originalName): int
    {
        if (!$this->canManage()) {
            throw new RuntimeException('forbidden');
        }
        $meta = $this->validateMeta($input);
        return $this->createStored($meta, $this->uploads->storeDocumentFromPath($path, $originalName));
    }

    private function createStored(array $meta, array $stored): int
    {
        try {
            [$id, $reference] = ExecutiveTransaction::run(function () use ($meta, $stored): array {
                $id = $this->repo->create([
                    'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                    'title' => $meta['title'],
                    'description' => $meta['description'],
                    'category' => $meta['category'],
                    'confidentiality' => $meta['confidentiality'],
                    'owner' => $meta['owner'],
                    'department' => $meta['department'],
                    'created_by' => $this->executive->userId(),
                ]);
                $reference = $this->executive->recordReference('DOC', $id);
                $this->repo->setReference($id, $reference);
                $this->repo->addVersion($id, $stored, 1, $this->executive->userId());
                return [$id, $reference];
            });
        } catch (Throwable $e) {
            $this->uploads->delete($stored['stored_name']);
            throw $e;
        }
        ActivityLogger::log('executive.document.created', 'executive_document', $id, 'Executive document registered', [
            'reference' => $reference, 'confidentiality' => $meta['confidentiality'],
        ]);
        return $id;
    }

    public function addVersion(array $document, array $file): int
    {
        if (!$this->canManage()) {
            throw new RuntimeException('forbidden');
        }
        if ($document['status'] !== 'active') {
            throw new RuntimeException('invalid_transition');
        }
        return $this->addStoredVersion($document, $this->uploads->storeDocument($file));
    }

    /** Trusted server-side import/test path; the source is already on disk. */
    public function addVersionFromPath(array $document, string $path, string $originalName): int
    {
        if (!$this->canManage()) {
            throw new RuntimeException('forbidden');
        }
        if ($document['status'] !== 'active') {
            throw new RuntimeException('invalid_transition');
        }
        return $this->addStoredVersion($document, $this->uploads->storeDocumentFromPath($path, $originalName));
    }

    private function addStoredVersion(array $document, array $stored): int
    {
        try {
            $version = ExecutiveTransaction::run(function () use ($document, $stored): int {
                $locked = $this->repo->lockForVersion((int) $document['id']);
                if ($locked === null || $locked['status'] !== 'active') {
                    throw new RuntimeException('invalid_transition');
                }
                $version = $this->repo->nextVersionNumber((int) $document['id']);
                $this->repo->addVersion((int) $document['id'], $stored, $version, $this->executive->userId());
                return $version;
            });
        } catch (Throwable $e) {
            $this->uploads->delete($stored['stored_name']);
            throw $e;
        }
        ActivityLogger::log('executive.document.version', 'executive_document', (int) $document['id'], 'Document version added', [
            'version' => $version, 'checksum' => $stored['checksum_sha256'],
        ]);
        return $version;
    }

    public function updateMeta(array $document, array $input): void
    {
        if (!$this->canManage()) {
            throw new RuntimeException('forbidden');
        }
        $meta = $this->validateMeta($input);
        $this->repo->updateMeta((int) $document['id'], [
            'title' => $meta['title'],
            'description' => $meta['description'],
            'category' => $meta['category'],
            'confidentiality' => $meta['confidentiality'],
            'owner_membership_id' => $meta['owner'],
            'department_id' => $meta['department'],
        ]);
        ActivityLogger::log('executive.document.updated', 'executive_document', (int) $document['id'], 'Document metadata updated');
    }

    public function setArchived(array $document, bool $archived): void
    {
        if (!$this->canManage()) {
            throw new RuntimeException('forbidden');
        }
        $status = $archived ? 'archived' : 'active';
        $this->repo->setStatus((int) $document['id'], $status);
        ActivityLogger::log('executive.document.' . ($archived ? 'archived' : 'restored'), 'executive_document', (int) $document['id'], 'Document ' . $status);
    }

    /**
     * Attach a new file directly to a matter: register the document and link it
     * in one step.
     *
     * A task cannot carry evidence unless someone can attach it from the task,
     * and asking staff to create a document separately and then hunt for it in a
     * link picker is exactly the friction that leaves evidence unrecorded. The
     * document itself is a normal executive document (versioned, archived rather
     * than deleted), so nothing about its lifecycle changes by being filed here.
     *
     * @param array<string,mixed> $file an entry from $_FILES
     */
    public function attachToMatter(string $entityType, int $entityId, array $input, array $file): int
    {
        if (!$this->canManage()) {
            throw new RuntimeException('forbidden');
        }
        if (!in_array($entityType, ['task', 'decision', 'meeting', 'request', 'correspondence'], true)) {
            throw new RuntimeException('validation');
        }
        if (!$this->repo->entityExists($entityType, $entityId)) {
            throw new RuntimeException('not_found');
        }

        $id = $this->create($input, $file);
        $this->repo->link($id, $entityType, $entityId, $this->executive->userId());

        ActivityLogger::log('executive.document.linked', 'executive_document', $id, 'Document attached to record', [
            'entity_type' => $entityType, 'entity_id' => $entityId,
        ]);

        return $id;
    }

    /**
     * Same as attachToMatter, for a file already on disk. The trusted
     * server-side path used by the import tooling and the test suite; the
     * browser path is attachToMatter.
     */
    public function attachToMatterFromPath(string $entityType, int $entityId, array $input, string $path, string $originalName): int
    {
        if (!$this->canManage()) {
            throw new RuntimeException('forbidden');
        }
        if (!in_array($entityType, ['task', 'decision', 'meeting', 'request', 'correspondence'], true)) {
            throw new RuntimeException('validation');
        }
        if (!$this->repo->entityExists($entityType, $entityId)) {
            throw new RuntimeException('not_found');
        }

        $id = $this->createFromPath($input, $path, $originalName);
        $this->repo->link($id, $entityType, $entityId, $this->executive->userId());

        ActivityLogger::log('executive.document.linked', 'executive_document', $id, 'Document attached to record', [
            'entity_type' => $entityType, 'entity_id' => $entityId,
        ]);

        return $id;
    }

    public function link(array $document, string $entityType, int $entityId): void
    {        if (!$this->canManage()) {
            throw new RuntimeException('forbidden');
        }
        if (!in_array($entityType, ['task', 'decision', 'meeting', 'request', 'correspondence'], true)
            || !$this->repo->entityExists($entityType, $entityId)) {
            throw new RuntimeException('validation');
        }
        $this->repo->link((int) $document['id'], $entityType, $entityId, $this->executive->userId());
        ActivityLogger::log('executive.document.linked', 'executive_document', (int) $document['id'], 'Document linked to record', [
            'entity_type' => $entityType, 'entity_id' => $entityId,
        ]);
    }

    public function unlink(array $document, string $entityType, int $entityId): void
    {
        if (!$this->canManage()) {
            throw new RuntimeException('forbidden');
        }
        $this->repo->unlink((int) $document['id'], $entityType, $entityId);
        ActivityLogger::log('executive.document.unlinked', 'executive_document', (int) $document['id'], 'Document link removed', [
            'entity_type' => $entityType, 'entity_id' => $entityId,
        ]);
    }

    /**
     * @return array{bytes:string,filename:string,mime:string,checksum:string,version:int}
     */
    public function download(array $document, ?int $versionNo = null): array
    {
        if (!$this->canView($document)) {
            throw new RuntimeException('forbidden');
        }
        $version = $versionNo === null
            ? $this->repo->latestVersion((int) $document['id'])
            : $this->repo->version((int) $document['id'], $versionNo);
        if ($version === null) {
            throw new RuntimeException('not_found');
        }
        $bytes = UploadService::retrieve((string) $version['stored_name']);
        if ($bytes === null) {
            throw new RuntimeException('not_found');
        }
        if (!hash_equals((string) $version['checksum_sha256'], hash('sha256', $bytes))) {
            throw new RuntimeException('not_found');
        }
        ActivityLogger::log('executive.document.downloaded', 'executive_document', (int) $document['id'], 'Document downloaded', [
            'version' => (int) $version['version_no'],
        ]);
        return [
            'bytes' => $bytes,
            'filename' => (string) $version['original_name'],
            'mime' => (string) $version['mime_type'],
            'checksum' => (string) $version['checksum_sha256'],
            'version' => (int) $version['version_no'],
        ];
    }

    /** @return array{title:string,description:?string,category:string,confidentiality:string,owner:?int,department:?int} */
    private function validateMeta(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        $category = (string) ($input['category'] ?? 'general');
        $confidentiality = (string) ($input['confidentiality'] ?? 'normal');
        if ($title === '' || mb_strlen($title) > 200
            || !in_array($category, self::CATEGORIES, true)
            || !in_array($confidentiality, self::CONFIDENTIALITY, true)) {
            throw new RuntimeException('validation');
        }
        if ($confidentiality === 'restricted' && !$this->executive->can('executive.documents.confidential')) {
            throw new RuntimeException('forbidden');
        }
        $owner = !empty($input['owner_membership_id']) ? (int) $input['owner_membership_id'] : null;
        if ($owner !== null && $this->org->membership($owner) === null) {
            throw new RuntimeException('validation');
        }
        $department = !empty($input['department_id']) ? (int) $input['department_id'] : null;
        if ($department !== null && $this->org->department($department) === null) {
            throw new RuntimeException('validation');
        }
        return [
            'title' => $title,
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'category' => $category,
            'confidentiality' => $confidentiality,
            'owner' => $owner,
            'department' => $department,
        ];
    }
}
