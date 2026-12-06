<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class NotificationRepository
{
    /** Insert one notification row for a single user. Returns new id. */
    public function create(int $userId, string $titleEn, string $titleAr, string $bodyEn, string $bodyAr, ?string $link, string $category = 'system', string $priority = 'normal'): int
    {
        $pdo  = Database::connection();
        // Database::insert, not lastInsertId(): the PostgreSQL sync_capture
        // trigger on notifications corrupts the session's lastval().
        return Database::insert(
            $pdo,
            'INSERT INTO notifications (user_id, category, priority, title_en, title_ar, body_en, body_ar, link)
             VALUES (:uid, :cat, :pri, :ten, :tar, :ben, :bar, :lnk)',
            [
                'uid' => $userId,
                'cat' => $category,
                'pri' => $priority,
                'ten' => $titleEn,
                'tar' => $titleAr,
                'ben' => $bodyEn,
                'bar' => $bodyAr,
                'lnk' => $link,
            ]
        );
    }

    /**
     * Create the notification for a standing condition, or revive it.
     *
     * `dedupe_key` identifies the condition (plan 42 overdue for review on
     * 2026-11-01), so the same condition cannot produce a second row. When the
     * condition ended earlier the row was resolved; the same key becoming
     * actionable again reopens that row instead of stacking a new one.
     *
     * @return bool true when the notification was created or revived
     */
    public function upsertOnce(int $userId, string $dedupeKey, string $titleEn, string $titleAr, string $bodyEn, string $bodyAr, ?string $link, string $category = 'system', string $priority = 'normal'): bool
    {
        $pdo = Database::connection();

        $reopen = $pdo->prepare(
            'UPDATE notifications
             SET resolved_at = NULL, is_read = 0, created_at = NOW(),
                 title_en = :ten, title_ar = :tar, body_en = :ben, body_ar = :bar,
                 link = :lnk, category = :cat, priority = :pri
             WHERE user_id = :uid AND dedupe_key = :key AND resolved_at IS NOT NULL'
        );
        $reopen->execute([
            'uid' => $userId,
            'key' => $dedupeKey,
            'ten' => $titleEn,
            'tar' => $titleAr,
            'ben' => $bodyEn,
            'bar' => $bodyAr,
            'lnk' => $link,
            'cat' => $category,
            'pri' => $priority,
        ]);
        if ($reopen->rowCount() > 0) {
            return true;
        }

        $insert = $pdo->prepare(
            $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
                ? 'INSERT INTO notifications (user_id, category, priority, title_en, title_ar, body_en, body_ar, link, dedupe_key)
                   VALUES (:uid, :cat, :pri, :ten, :tar, :ben, :bar, :lnk, :key)
                   ON CONFLICT DO NOTHING'
                : 'INSERT INTO notifications (user_id, category, priority, title_en, title_ar, body_en, body_ar, link, dedupe_key)
                   VALUES (:uid, :cat, :pri, :ten, :tar, :ben, :bar, :lnk, :key)
                   ON DUPLICATE KEY UPDATE id = id'
        );
        $insert->execute([
            'uid' => $userId,
            'cat' => $category,
            'pri' => $priority,
            'ten' => $titleEn,
            'tar' => $titleAr,
            'ben' => $bodyEn,
            'bar' => $bodyAr,
            'lnk' => $link,
            'key' => $dedupeKey,
        ]);

        return $insert->rowCount() > 0;
    }

    /**
     * Mark conditions of this prefix as no longer current.
     *
     * @param list<string> $keys
     */
    public function resolveKeys(int $userId, array $keys): int
    {
        $keys = array_values(array_filter($keys, static fn ($k): bool => is_string($k) && $k !== ''));
        if ($keys === []) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $stmt = Database::connection()->prepare(
            "UPDATE notifications SET resolved_at = NOW(), is_read = 1
             WHERE user_id = ? AND resolved_at IS NULL AND dedupe_key IN ({$placeholders})"
        );
        $stmt->execute(array_merge([$userId], $keys));

        return $stmt->rowCount();
    }

    /** @return list<string> still-current condition keys for one user */
    public function openKeys(int $userId, string $prefix): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT dedupe_key FROM notifications
             WHERE user_id = :uid AND resolved_at IS NULL AND dedupe_key LIKE :prefix'
        );
        $stmt->execute(['uid' => $userId, 'prefix' => $prefix]);

        return array_values(array_filter($stmt->fetchAll(PDO::FETCH_COLUMN)));
    }

    /** @return list<int> users holding a still-current condition of this prefix */
    public function ownersWithOpen(string $prefix): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT DISTINCT user_id FROM notifications
             WHERE resolved_at IS NULL AND dedupe_key LIKE :prefix'
        );
        $stmt->execute(['prefix' => $prefix]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Unread count for the bell badge. */
    public function unreadCount(int $userId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0'
        );
        $stmt->execute(['uid' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Latest N notifications for the dropdown or inbox (read + unread).
     * @return array<int, array<string,mixed>>
     */
    public function recent(int $userId, int $limit = 20, ?string $category = null): array
    {
        $sql = 'SELECT * FROM notifications WHERE user_id = :uid';
        if ($category !== null) {
            $sql .= ' AND category = :cat';
        }
        $sql .= ' ORDER BY created_at DESC LIMIT :lim';
        
        $stmt = Database::connection()->prepare($sql);
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        if ($category !== null) {
            $stmt->bindValue(':cat', $category, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $limit,  PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Mark one notification read. */
    public function markRead(int $id, int $userId): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :uid'
        );
        $stmt->execute(['id' => $id, 'uid' => $userId]);
    }

    /** Notification detail only when it belongs to the current user. */
    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM notifications WHERE id = :id AND user_id = :uid'
        );
        $stmt->execute(['id' => $id, 'uid' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Mark every unread notification for a user as read. */
    public function markAllRead(int $userId): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND is_read = 0'
        );
        $stmt->execute(['uid' => $userId]);
    }

    /** IDs of all active admin users — used by broadcast helpers. */
    public function adminUserIds(): array
    {
        $stmt = Database::connection()->query(
            "SELECT u.id FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE r.code = 'admin' AND u.is_active = 1"
        );
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /** IDs of all active users (admin + staff). */
    public function allActiveUserIds(): array
    {
        $stmt = Database::connection()->query(
            'SELECT id FROM users WHERE is_active = 1'
        );
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
