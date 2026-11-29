<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/** Executive Office: document metadata, versions and polymorphic record links. */
final class ExecutiveDocumentRepository
{
    private const ENTITY_TABLES = [
        'task' => 'executive_tasks',
        'decision' => 'executive_decisions',
        'meeting' => 'executive_meetings',
        'request' => 'executive_requests',
        'correspondence' => 'executive_correspondence',
    ];

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int} */
    public function paginate(array $filters, int $page = 1, int $perPage = 20): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'd.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['category'] ?? '') !== '') {
            $where[] = 'd.category = :category';
            $params['category'] = $filters['category'];
        }
        if (($filters['allow_restricted'] ?? true) === false) {
            $where[] = "d.confidentiality <> 'restricted'";
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(d.title LIKE :q OR d.reference LIKE :q2 OR d.description LIKE :q3)';
            $like = '%' . $filters['q'] . '%';
            $params += ['q' => $like, 'q2' => $like, 'q3' => $like];
        }
        $clause = implode(' AND ', $where);
        $count = $this->db->prepare("SELECT COUNT(*) FROM executive_documents d WHERE {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT d.*, dep.name_en AS department_name_en, dep.name_ar AS department_name_ar,
                    COALESCE(u.full_name, t.full_name) AS owner_name,
                    (SELECT COUNT(*) FROM executive_document_versions v WHERE v.document_id = d.id) AS version_count,
                    (SELECT COUNT(*) FROM executive_document_links l WHERE l.document_id = d.id) AS link_count,
                    (SELECT v.original_name FROM executive_document_versions v WHERE v.document_id = d.id ORDER BY v.version_no DESC LIMIT 1) AS latest_file
             FROM executive_documents d
             LEFT JOIN executive_departments dep ON dep.id = d.department_id
             LEFT JOIN executive_memberships m ON m.id = d.owner_membership_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers t ON t.id = m.teacher_id
             WHERE {$clause}
             ORDER BY d.id DESC LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();
        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT d.*, dep.name_en AS department_name_en, dep.name_ar AS department_name_ar,
                    COALESCE(u.full_name, t.full_name) AS owner_name, creator.full_name AS creator_name,
                    (SELECT COUNT(*) FROM executive_document_versions v WHERE v.document_id = d.id) AS version_count,
                    (SELECT COUNT(*) FROM executive_document_links l WHERE l.document_id = d.id) AS link_count
             FROM executive_documents d
             LEFT JOIN executive_departments dep ON dep.id = d.department_id
             LEFT JOIN executive_memberships m ON m.id = d.owner_membership_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers t ON t.id = m.teacher_id
             LEFT JOIN users creator ON creator.id = d.created_by
             WHERE d.id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<int, array<string, mixed>> */
    public function versions(int $documentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT v.*, u.full_name AS uploaded_by_name FROM executive_document_versions v
             LEFT JOIN users u ON u.id = v.uploaded_by
             WHERE v.document_id = :id ORDER BY v.version_no DESC'
        );
        $stmt->execute(['id' => $documentId]);
        return $stmt->fetchAll();
    }

    public function version(int $documentId, int $versionNo): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM executive_document_versions WHERE document_id = :document AND version_no = :version'
        );
        $stmt->execute(['document' => $documentId, 'version' => $versionNo]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function latestVersion(int $documentId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM executive_document_versions WHERE document_id = :id ORDER BY version_no DESC LIMIT 1'
        );
        $stmt->execute(['id' => $documentId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO executive_documents
               (reference, title, description, category, confidentiality, status, owner_membership_id, department_id, created_by)
             VALUES (:reference, :title, :description, :category, :confidentiality, 'active', :owner, :department, :created_by)"
        );
        $stmt->execute($data);
        return (int) $this->db->lastInsertId();
    }

    public function setReference(int $id, string $reference): void
    {
        $stmt = $this->db->prepare('UPDATE executive_documents SET reference = :reference WHERE id = :id');
        $stmt->execute(['reference' => $reference, 'id' => $id]);
    }

    public function updateMeta(int $id, array $fields): void
    {
        $allowed = ['title', 'description', 'category', 'confidentiality', 'owner_membership_id', 'department_id'];
        $sets = [];
        $params = ['id' => $id];
        foreach ($fields as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $sets[] = "{$key} = :{$key}";
                $params[$key] = $value;
            }
        }
        if ($sets === []) {
            return;
        }
        $this->db->prepare('UPDATE executive_documents SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
    }

    public function setStatus(int $id, string $status): void
    {
        $stmt = $this->db->prepare('UPDATE executive_documents SET status = :status WHERE id = :id');
        $stmt->execute(['status' => $status, 'id' => $id]);
    }

    /** Lock the document row before computing the next version, making concurrent uploads serial. */
    public function lockForVersion(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, status FROM executive_documents WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function nextVersionNumber(int $documentId): int
    {
        $stmt = $this->db->prepare('SELECT COALESCE(MAX(version_no), 0) + 1 FROM executive_document_versions WHERE document_id = :id');
        $stmt->execute(['id' => $documentId]);
        return (int) $stmt->fetchColumn();
    }

    public function addVersion(int $documentId, array $file, int $versionNo, int $userId): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO executive_document_versions
               (document_id, version_no, original_name, stored_name, mime_type, size_bytes, checksum_sha256, uploaded_by)
             VALUES (:document, :version, :original, :stored, :mime, :size, :checksum, :user)'
        );
        $stmt->execute([
            'document' => $documentId, 'version' => $versionNo,
            'original' => $file['original_name'], 'stored' => $file['stored_name'],
            'mime' => $file['mime_type'], 'size' => $file['size_bytes'],
            'checksum' => $file['checksum_sha256'], 'user' => $userId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /** @return array<int, array<string, mixed>> */
    public function links(int $documentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT l.*, u.full_name AS linked_by FROM executive_document_links l
             LEFT JOIN users u ON u.id = l.created_by
             WHERE l.document_id = :id ORDER BY l.created_at DESC'
        );
        $stmt->execute(['id' => $documentId]);
        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function forEntity(string $entityType, int $entityId): array
    {
        if (!isset(self::ENTITY_TABLES[$entityType])) {
            return [];
        }
        $stmt = $this->db->prepare(
            "SELECT d.*, (SELECT COUNT(*) FROM executive_document_versions v WHERE v.document_id = d.id) AS version_count,
                    (SELECT v.original_name FROM executive_document_versions v WHERE v.document_id = d.id ORDER BY v.version_no DESC LIMIT 1) AS latest_file
             FROM executive_document_links l
             JOIN executive_documents d ON d.id = l.document_id
             WHERE l.entity_type = :type AND l.entity_id = :entity AND d.status = 'active'
             ORDER BY d.id DESC"
        );
        $stmt->execute(['type' => $entityType, 'entity' => $entityId]);
        return $stmt->fetchAll();
    }

    public function link(int $documentId, string $entityType, int $entityId, int $userId): void
    {
        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO executive_document_links (document_id, entity_type, entity_id, created_by)
             VALUES (:document, :type, :entity, :user)'
        );
        $stmt->execute(['document' => $documentId, 'type' => $entityType, 'entity' => $entityId, 'user' => $userId]);
    }

    public function unlink(int $documentId, string $entityType, int $entityId): void
    {
        $stmt = $this->db->prepare(
            'DELETE FROM executive_document_links WHERE document_id = :document AND entity_type = :type AND entity_id = :entity'
        );
        $stmt->execute(['document' => $documentId, 'type' => $entityType, 'entity' => $entityId]);
    }

    public function entityExists(string $entityType, int $entityId): bool
    {
        $table = self::ENTITY_TABLES[$entityType] ?? null;
        if ($table === null || $entityId <= 0) {
            return false;
        }
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM {$table} WHERE id = :id");
        $stmt->execute(['id' => $entityId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Recent records offered in the document "link to a matter" picker.
     *
     * @return array<string, array<int, array{id:int,label:string}>>
     */
    public function linkableEntities(): array
    {
        $result = [];
        $queries = [
            'task' => "SELECT id, CONCAT(reference, ' — ', title) AS label FROM executive_tasks ORDER BY id DESC LIMIT 50",
            'decision' => "SELECT id, CONCAT(reference, ' — ', subject) AS label FROM executive_decisions ORDER BY id DESC LIMIT 50",
            'meeting' => "SELECT id, CONCAT(title, ' — ', DATE(scheduled_at)) AS label FROM executive_meetings ORDER BY scheduled_at DESC LIMIT 50",
            'request' => "SELECT id, CONCAT(reference, ' — ', subject) AS label FROM executive_requests ORDER BY id DESC LIMIT 50",
            'correspondence' => "SELECT id, CONCAT(reference, ' — ', subject) AS label FROM executive_correspondence ORDER BY id DESC LIMIT 50",
        ];
        foreach ($queries as $type => $sql) {
            $rows = [];
            foreach ($this->db->query($sql)->fetchAll() as $row) {
                $rows[] = ['id' => (int) $row['id'], 'label' => (string) $row['label']];
            }
            $result[$type] = $rows;
        }
        return $result;
    }

    public function entityLabel(string $entityType, int $entityId): ?string
    {
        $table = self::ENTITY_TABLES[$entityType] ?? null;
        if ($table === null) {
            return null;
        }
        $title = match ($entityType) {
            'task' => "CONCAT(reference, ' — ', title)",
            'decision' => "CONCAT(reference, ' — ', subject)",
            'meeting' => "CONCAT(title, ' — ', DATE(scheduled_at))",
            'request' => "CONCAT(reference, ' — ', subject)",
            'correspondence' => "CONCAT(reference, ' — ', subject)",
        };
        $stmt = $this->db->prepare("SELECT {$title} AS label FROM {$table} WHERE id = :id");
        $stmt->execute(['id' => $entityId]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (string) $value;
    }
}
