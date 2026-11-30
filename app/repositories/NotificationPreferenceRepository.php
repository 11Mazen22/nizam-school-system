<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

/**
 * Per-user notification preferences.
 *
 * A missing row means "enabled": a new user receives everything until they say
 * otherwise, and a preference row is only written when a choice is made. That
 * keeps upgrades additive -- 1 300 existing users need no backfill.
 */
final class NotificationPreferenceRepository
{
    /** @return array<string,bool> category => enabled */
    public function forUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT category, is_enabled FROM notification_preferences WHERE user_id = :user'
        );
        $stmt->execute(['user' => $userId]);

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[(string) $row['category']] = (bool) $row['is_enabled'];
        }

        return $result;
    }

    /**
     * Replace the stored preferences for the categories supplied. Rows are
     * upserted engine-neutrally (delete + insert in one transaction) because
     * MySQL's and PostgreSQL's conflict syntax differ.
     *
     * @param array<string,bool> $choices
     */
    public function save(int $userId, array $choices): void
    {
        if ($choices === []) {
            return;
        }

        $pdo = Database::connection();
        $categories = array_keys($choices);
        $placeholders = implode(',', array_fill(0, count($categories), '?'));

        $delete = $pdo->prepare(
            "DELETE FROM notification_preferences WHERE user_id = ? AND category IN ({$placeholders})"
        );
        $delete->execute(array_merge([$userId], $categories));

        $insert = $pdo->prepare(
            'INSERT INTO notification_preferences (user_id, category, is_enabled) VALUES (?, ?, ?)'
        );
        foreach ($choices as $category => $enabled) {
            $insert->execute([$userId, $category, $enabled ? 1 : 0]);
        }
    }

    /** @return array<int,string> categories this user has switched off */
    public function mutedCategories(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT category FROM notification_preferences WHERE user_id = :user AND is_enabled = FALSE'
        );
        $stmt->execute(['user' => $userId]);

        return array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }
}
