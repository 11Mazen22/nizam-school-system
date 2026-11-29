<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\NotificationPreferenceRepository;
use App\Repositories\NotificationRepository;

/**
 * In-app notification engine.
 * Every service that wants to fire a notification calls this class.
 * The bell dropdown in the layout reads from the same notifications table.
 */
final class InAppNotificationService
{
    private const CATEGORIES = ['system', 'academic', 'welfare'];
    private const PRIORITIES = ['normal', 'high'];

    /**
     * Categories a person may switch off for themselves. `system` is absent on
     * purpose: account, security and operational notices are not silenceable.
     */
    public const MUTABLE_CATEGORIES = ['academic', 'welfare'];

    public function __construct(
        private readonly NotificationRepository $repo = new NotificationRepository(),
        private readonly NotificationPreferenceRepository $preferences = new NotificationPreferenceRepository(),
    ) {
    }

    /** Send to one specific user, unless they have switched this category off. */
    public function notify(int $userId, string $titleEn, string $titleAr, string $bodyEn, string $bodyAr, ?string $link = null, string $category = 'system', string $priority = 'normal'): void
    {
        $category = self::category($category);
        if (!$this->allows($userId, $category)) {
            return;
        }
        $this->repo->create($userId, $titleEn, $titleAr, $bodyEn, $bodyAr, self::internalLink($link), $category, self::priority($priority));
    }

    /**
     * Whether this user currently accepts notifications in this category.
     * A missing preference row means enabled -- silence is always a choice.
     */
    public function allows(int $userId, string $category): bool
    {
        if (!in_array($category, self::MUTABLE_CATEGORIES, true)) {
            return true;
        }

        return $this->preferences->forUser($userId)[$category] ?? true;
    }

    /** @return array<string,bool> every category with its current state */
    public function preferenceMap(int $userId): array
    {
        $stored = $this->preferences->forUser($userId);
        $map = [];
        foreach (self::CATEGORIES as $category) {
            $map[$category] = $stored[$category] ?? true;
        }

        return $map;
    }

    /**
     * Store this user's own choices. Unknown and immutable categories are
     * dropped rather than trusted, so a crafted form cannot silence `system`.
     *
     * @param array<string,mixed> $choices
     */
    public function updatePreferences(int $userId, array $choices): void
    {
        $clean = [];
        foreach (self::MUTABLE_CATEGORIES as $category) {
            if (array_key_exists($category, $choices)) {
                $value = $choices[$category];
                $clean[$category] = in_array($value, ['1', 1, true, 'on', 'true'], true);
            }
        }
        DbTransaction::run(fn () => $this->preferences->save($userId, $clean));
    }

    /**
     * One notification per standing condition.
     * Visiting a page again never produces a second copy of the same warning;
     * the condition ends by being resolved, not by being duplicated.
     */
    public function notifyOnce(int $userId, string $dedupeKey, string $titleEn, string $titleAr, string $bodyEn, string $bodyAr, ?string $link = null, string $category = 'system', string $priority = 'normal'): bool
    {
        if (!$this->allows($userId, self::category($category))) {
            return false;
        }

        return $this->repo->upsertOnce(
            $userId,
            $dedupeKey,
            $titleEn,
            $titleAr,
            $bodyEn,
            $bodyAr,
            self::internalLink($link),
            self::category($category),
            self::priority($priority)
        );
    }

    /** @param list<string> $keys */
    public function resolve(int $userId, array $keys): int
    {
        return $this->repo->resolveKeys($userId, $keys);
    }

    /** @return list<string> */
    public function openKeys(int $userId, string $prefix): array
    {
        return $this->repo->openKeys($userId, $prefix);
    }

    /** @return list<int> */
    public function ownersWithOpen(string $prefix): array
    {
        return $this->repo->ownersWithOpen($prefix);
    }

    /** Broadcast to all active admin users. */
    public function notifyAdmins(string $key, string $titleEn, string $titleAr, string $bodyEn, string $bodyAr, ?string $link = null, string $category = 'system', string $priority = 'normal'): void
    {
        foreach ($this->repo->adminUserIds() as $uid) {
            $this->notify((int) $uid, $titleEn, $titleAr, $bodyEn, $bodyAr, $link, $category, $priority);
        }
    }

    /**
     * Broadcast once per dedupe key to every active admin. A re-save of the
     * same condition updates the existing open notification instead of
     * stacking a duplicate. Returns the number of admins that received it.
     */
    public function notifyAdminsOnce(string $dedupeKey, string $titleEn, string $titleAr, string $bodyEn, string $bodyAr, ?string $link = null, string $category = 'system', string $priority = 'normal'): int
    {
        $created = 0;
        foreach ($this->repo->adminUserIds() as $uid) {
            if ($this->notifyOnce((int) $uid, $dedupeKey, $titleEn, $titleAr, $bodyEn, $bodyAr, $link, $category, $priority)) {
                $created++;
            }
        }

        return $created;
    }

    /** Broadcast to every active user. */
    public function notifyAll(string $titleEn, string $titleAr, string $bodyEn, string $bodyAr, ?string $link = null, string $category = 'system', string $priority = 'normal'): void
    {
        foreach ($this->repo->allActiveUserIds() as $uid) {
            $this->notify((int) $uid, $titleEn, $titleAr, $bodyEn, $bodyAr, $link, $category, $priority);
        }
    }

    public function unreadCount(int $userId): int
    {
        return $this->repo->unreadCount($userId);
    }

    public function recent(int $userId, int $limit = 20, ?string $category = null): array
    {
        return $this->repo->recent($userId, $limit, $category);
    }

    public function markRead(int $id, int $userId): void
    {
        $this->repo->markRead($id, $userId);
    }

    public function findForUser(int $id, int $userId): ?array
    {
        return $this->repo->findForUser($id, $userId);
    }

    /** A notification must only ever navigate inside this application. */
    public static function internalLink(?string $link): ?string
    {
        if ($link === null || $link === '') {
            return null;
        }
        if (strlen($link) > 255 || !preg_match('~^/(?!/)[^\\\\\x00-\x1F]*$~D', $link)) {
            return null;
        }
        $parts = parse_url($link);
        return is_array($parts) && !isset($parts['scheme'], $parts['host'], $parts['user'], $parts['pass']) ? $link : null;
    }

    public static function category(?string $category): string
    {
        return self::isCategory($category) ? $category : 'system';
    }

    public static function isCategory(?string $category): bool
    {
        return in_array($category, self::CATEGORIES, true);
    }

    private static function priority(string $priority): string
    {
        return in_array($priority, self::PRIORITIES, true) ? $priority : 'normal';
    }

    public function markAllRead(int $userId): void
    {
        $this->repo->markAllRead($userId);
    }
}
