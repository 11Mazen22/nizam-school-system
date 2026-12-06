<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Announcements, their bilingual templates, and the acknowledgement ledger.
 *
 * Publication is state, not a boolean: a row moves draft -> scheduled or
 * published -> withdrawn, and the withdrawn row keeps its publisher, time and
 * reason. Acknowledgement is unique per reader, enforced by the schema and
 * checked before insert so a repeated click is a no-op rather than an error.
 */
final class AnnouncementRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return list<array<string,mixed>> */
    public function templates(bool $activeOnly = false): array
    {
        $sql = 'SELECT t.*, u.full_name AS creator_name FROM announcement_templates t
                LEFT JOIN users u ON u.id = t.created_by';
        if ($activeOnly) {
            $sql .= ' WHERE t.is_active = 1';
        }
        $sql .= ' ORDER BY t.is_active DESC, t.name_en ASC, t.id ASC';

        return $this->db->query($sql)->fetchAll() ?: [];
    }

    public function findTemplate(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM announcement_templates WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createTemplate(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO announcement_templates
               (code, name_en, name_ar, audience, title_en, title_ar, body_en, body_ar, is_active, created_by)
             VALUES (:code, :name_en, :name_ar, :audience, :title_en, :title_ar, :body_en, :body_ar, :is_active, :created_by)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string,mixed> $fields */
    public function updateTemplate(int $id, array $fields): void
    {
        $allowed = ['name_en', 'name_ar', 'audience', 'title_en', 'title_ar', 'body_en', 'body_ar', 'is_active'];
        $sets = [];
        $params = ['id' => $id, 'updated_at' => date('Y-m-d H:i:s')];
        foreach ($fields as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $sets[] = "{$key} = :{$key}";
                $params[$key] = $value;
            }
        }
        if ($sets === []) {
            return;
        }
        $sets[] = 'updated_at = :updated_at';
        $this->db->prepare('UPDATE announcement_templates SET ' . implode(', ', $sets) . ' WHERE id = :id')
            ->execute($params);
    }

    public function setTemplateActive(int $id, bool $active): void
    {
        $this->db->prepare('UPDATE announcement_templates SET is_active = :active, updated_at = :at WHERE id = :id')
            ->execute(['active' => $active ? 1 : 0, 'at' => date('Y-m-d H:i:s'), 'id' => $id]);
    }

    public function setTemplateCode(int $id, string $code): void
    {
        $this->db->prepare('UPDATE announcement_templates SET code = :code WHERE id = :id')
            ->execute(['code' => $code, 'id' => $id]);
    }

    /**
     * @param array{status?:string,audience?:string,q?:string} $filters
     * @param bool $canManage when false, only published items are returned
     * @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int}
     */
    public function paginate(array $filters, bool $canManage, int $viewerId, int $page = 1, int $perPage = 20): array
    {
        $where = [];
        $params = [];
        if ($canManage) {
            if (($filters['status'] ?? '') !== '') {
                $where[] = 'a.status = :status';
                $params['status'] = $filters['status'];
            }
        } else {
            $where[] = "a.status = 'published'";
        }
        if (($filters['audience'] ?? '') !== '') {
            $where[] = 'a.audience = :audience';
            $params['audience'] = $filters['audience'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(a.reference LIKE :q1 OR a.title_en LIKE :q2 OR a.title_ar LIKE :q3 OR a.body_en LIKE :q4 OR a.body_ar LIKE :q5)';
            $like = '%' . $filters['q'] . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like];
        }
        $clause = $where === [] ? '1 = 1' : implode(' AND ', $where);

        $count = $this->db->prepare("SELECT COUNT(*) FROM announcements a WHERE {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $stmt = $this->db->prepare(
            "SELECT a.*, u.full_name AS publisher_name,
                    (SELECT COUNT(*) FROM announcement_acknowledgements k WHERE k.announcement_id = a.id) AS ack_count,
                    (SELECT COUNT(*) FROM announcement_acknowledgements k
                      WHERE k.announcement_id = a.id AND k.user_id = :viewer) AS viewer_ack
             FROM announcements a
             LEFT JOIN users u ON u.id = a.published_by
             WHERE {$clause}
             ORDER BY CASE a.priority WHEN 'urgent' THEN 0 WHEN 'important' THEN 1 ELSE 2 END,
                      CASE WHEN a.published_at IS NULL THEN 1 ELSE 0 END,
                      a.published_at DESC, a.id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('viewer', $viewerId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT a.*, u.full_name AS publisher_name, w.full_name AS withdrawer_name,
                    t.name_en AS template_name_en, t.name_ar AS template_name_ar,
                    (SELECT COUNT(*) FROM announcement_acknowledgements k WHERE k.announcement_id = a.id) AS ack_count
             FROM announcements a
             LEFT JOIN users u ON u.id = a.published_by
             LEFT JOIN users w ON w.id = a.withdrawn_by
             LEFT JOIN announcement_templates t ON t.id = a.template_id
             WHERE a.id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Read the row under a lock; only valid inside a transaction. */
    public function lock(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM announcements WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function create(array $data): int
    {
        // Database::insert, not lastInsertId(): the PostgreSQL sync_capture
        // trigger on announcements corrupts the session's lastval().
        return \App\Database::insert(
            $this->db,
            'INSERT INTO announcements
               (reference, template_id, title_en, title_ar, body_en, body_ar, audience, audience_class_id,
                priority, status, publish_at, expires_at, created_by)
             VALUES (:reference, :template_id, :title_en, :title_ar, :body_en, :body_ar, :audience, :audience_class_id,
                :priority, :status, :publish_at, :expires_at, :created_by)',
            $data
        );
    }

    public function setReference(int $id, string $reference): void
    {
        $this->db->prepare('UPDATE announcements SET reference = :reference WHERE id = :id')
            ->execute(['reference' => $reference, 'id' => $id]);
    }

    /** @param array<string,mixed> $fields */
    public function update(int $id, array $fields): void
    {
        $allowed = ['template_id', 'title_en', 'title_ar', 'body_en', 'body_ar', 'audience',
            'audience_class_id', 'priority', 'publish_at', 'expires_at'];
        $sets = [];
        $params = ['id' => $id, 'updated_at' => date('Y-m-d H:i:s')];
        foreach ($fields as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $sets[] = "{$key} = :{$key}";
                $params[$key] = $value;
            }
        }
        if ($sets === []) {
            return;
        }
        $sets[] = 'updated_at = :updated_at';
        $this->db->prepare('UPDATE announcements SET ' . implode(', ', $sets) . ' WHERE id = :id')
            ->execute($params);
    }

    public function markPublished(int $id, ?int $actorId, string $at, ?string $scheduledFor = null): void
    {
        if ($scheduledFor !== null) {
            $this->db->prepare(
                "UPDATE announcements
                 SET status = 'scheduled', publish_at = :publish_at, published_by = :actor, updated_at = :at
                 WHERE id = :id"
            )->execute(['publish_at' => $scheduledFor, 'actor' => $actorId, 'at' => $at, 'id' => $id]);

            return;
        }
        $this->db->prepare(
            "UPDATE announcements
             SET status = 'published', published_by = :actor, published_at = :at, publish_at = :at2, updated_at = :at3
             WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'at2' => $at, 'at3' => $at, 'id' => $id]);
    }

    /** Move every scheduled announcement whose time has come into published. */
    public function releaseDue(string $now): int
    {
        $stmt = $this->db->prepare(
            "UPDATE announcements
             SET status = 'published', published_at = publish_at, updated_at = :at
             WHERE status = 'scheduled' AND publish_at IS NOT NULL AND publish_at <= :now"
        );
        $stmt->execute(['at' => $now, 'now' => $now]);

        return $stmt->rowCount();
    }

    public function withdraw(int $id, ?int $actorId, string $reason, string $at): void
    {
        $this->db->prepare(
            "UPDATE announcements
             SET status = 'withdrawn', withdrawn_by = :actor, withdrawn_at = :at,
                 withdraw_reason = :reason, updated_at = :at2
             WHERE id = :id"
        )->execute(['actor' => $actorId, 'at' => $at, 'at2' => $at, 'reason' => $reason, 'id' => $id]);
    }

    public function hasAcknowledged(int $announcementId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1 FROM announcement_acknowledgements WHERE announcement_id = :announcement AND user_id = :user'
        );
        $stmt->execute(['announcement' => $announcementId, 'user' => $userId]);

        return (bool) $stmt->fetchColumn();
    }

    public function acknowledge(int $announcementId, int $userId): void
    {
        $this->db->prepare(
            'INSERT INTO announcement_acknowledgements (announcement_id, user_id) VALUES (:announcement, :user)'
        )->execute(['announcement' => $announcementId, 'user' => $userId]);
    }

    /** @return list<array<string,mixed>> */
    public function acknowledgements(int $announcementId): array
    {
        $stmt = $this->db->prepare(
            'SELECT k.*, u.full_name, u.username
             FROM announcement_acknowledgements k
             JOIN users u ON u.id = k.user_id
             WHERE k.announcement_id = :announcement
             ORDER BY k.acknowledged_at ASC, k.id ASC'
        );
        $stmt->execute(['announcement' => $announcementId]);

        return $stmt->fetchAll() ?: [];
    }

    public function activeUserExists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $id]);

        return (bool) $stmt->fetchColumn();
    }

    public function classExists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM classes WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return (bool) $stmt->fetchColumn();
    }

    /** @return list<array<string,mixed>> */
    public function classesForSelect(): array
    {
        return $this->db->query('SELECT id, name FROM classes ORDER BY name ASC')->fetchAll() ?: [];
    }

    /** @return array<string,int> */
    public function summary(string $now): array
    {
        $out = ['draft' => 0, 'published' => 0, 'withdrawn' => 0, 'scheduled' => 0, 'acks' => 0];
        foreach ($this->db->query('SELECT status, COUNT(*) AS n FROM announcements GROUP BY status') as $row) {
            $status = (string) $row['status'];
            if (array_key_exists($status, $out)) {
                $out[$status] = (int) $row['n'];
            }
        }
        $out['acks'] = (int) $this->db->query(
            'SELECT COUNT(*) FROM announcement_acknowledgements'
        )->fetchColumn();
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM announcements WHERE status = 'scheduled' AND publish_at IS NOT NULL AND publish_at <= :now"
        );
        $stmt->execute(['now' => $now]);
        $out['due'] = (int) $stmt->fetchColumn();

        return $out;
    }
}
