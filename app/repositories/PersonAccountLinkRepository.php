<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * REQ-3.2 -- the persisted link between a person and their login.
 *
 * One row is the current state of one link; `person_account_link_events` is
 * its append-only history. A link is never deleted: revoking it stamps
 * `unlinked_at`, so the school keeps the whole story of who had access when.
 */
final class PersonAccountLinkRepository
{
    /** The person tables a link may point at, with the column that names them. */
    public const PERSONS = [
        'teacher' => ['table' => 'teachers', 'name' => 'full_name', 'status' => 'status'],
        'guardian' => ['table' => 'guardians', 'name' => 'full_name', 'status' => null],
        'student' => ['table' => 'students', 'name' => 'full_name', 'status' => 'status'],
    ];

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return list<array<string,mixed>> */
    public function activeLinks(): array
    {
        return $this->db->query(
            'SELECT l.*, u.username, u.full_name AS user_name, u.is_active AS user_active,
                    u.role_id, r.code AS role_code, b.full_name AS linked_by_name
               FROM person_account_links l
               JOIN users u ON u.id = l.user_id
               LEFT JOIN roles r ON r.id = u.role_id
               LEFT JOIN users b ON b.id = l.linked_by
              WHERE l.unlinked_at IS NULL
              ORDER BY u.full_name ASC, l.person_type ASC'
        )->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> Every link ever made for one account. */
    public function linksForUser(int $userId, bool $includeUnlinked = true): array
    {
        $sql = 'SELECT l.*, b.full_name AS linked_by_name, x.full_name AS unlinked_by_name
                  FROM person_account_links l
                  LEFT JOIN users b ON b.id = l.linked_by
                  LEFT JOIN users x ON x.id = l.unlinked_by
                 WHERE l.user_id = :user';
        if (!$includeUnlinked) {
            $sql .= ' AND l.unlinked_at IS NULL';
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY l.linked_at DESC, l.id DESC');
        $stmt->execute(['user' => $userId]);

        return $stmt->fetchAll() ?: [];
    }

    public function activeLink(int $userId, string $personType): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM person_account_links
              WHERE user_id = :user AND person_type = :type AND unlinked_at IS NULL
              LIMIT 1'
        );
        $stmt->execute(['user' => $userId, 'type' => $personType]);

        return $stmt->fetch() ?: null;
    }

    public function activeForPerson(string $personType, int $personId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM person_account_links
              WHERE person_type = :type AND person_id = :person AND unlinked_at IS NULL
              LIMIT 1'
        );
        $stmt->execute(['type' => $personType, 'person' => $personId]);

        return $stmt->fetch() ?: null;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT l.*, u.username, u.full_name AS user_name
               FROM person_account_links l
               JOIN users u ON u.id = l.user_id
              WHERE l.id = :id'
        );
        $stmt->execute(['id' => $id]);

        return $stmt->fetch() ?: null;
    }

    public function create(int $userId, string $personType, int $personId, int $actorId, string $at): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO person_account_links (user_id, person_type, person_id, linked_at, linked_by)
             VALUES (:user, :type, :person, :at, :actor)'
        );
        $stmt->execute([
            'user' => $userId,
            'type' => $personType,
            'person' => $personId,
            'at' => $at,
            'actor' => $actorId,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function deactivate(int $linkId, int $actorId, string $reason, string $at): void
    {
        $stmt = $this->db->prepare(
            'UPDATE person_account_links
                SET unlinked_at = :at, unlinked_by = :actor, unlink_reason = :reason
              WHERE id = :id AND unlinked_at IS NULL'
        );
        $stmt->execute(['at' => $at, 'actor' => $actorId, 'reason' => $reason, 'id' => $linkId]);
    }

    public function appendEvent(int $linkId, string $action, ?int $actorId, ?string $note, string $at): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO person_account_link_events (link_id, action, actor_user_id, note, happened_at)
             VALUES (:link, :action, :actor, :note, :at)'
        );
        $stmt->execute([
            'link' => $linkId,
            'action' => $action,
            'actor' => $actorId,
            'note' => $note,
            'at' => $at,
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function events(int $linkId): array
    {
        $stmt = $this->db->prepare(
            'SELECT e.*, a.full_name AS actor_name
               FROM person_account_link_events e
               LEFT JOIN users a ON a.id = e.actor_user_id
              WHERE e.link_id = :link
              ORDER BY e.happened_at ASC, e.id ASC'
        );
        $stmt->execute(['link' => $linkId]);

        return $stmt->fetchAll() ?: [];
    }

    public function activeUser(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.*, r.code AS role_code
               FROM users u LEFT JOIN roles r ON r.id = u.role_id
              WHERE u.id = :id AND u.is_active = 1'
        );
        $stmt->execute(['id' => $userId]);

        return $stmt->fetch() ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function activeUsers(): array
    {
        return $this->db->query(
            'SELECT u.id, u.username, u.full_name, r.code AS role_code
               FROM users u LEFT JOIN roles r ON r.id = u.role_id
              WHERE u.is_active = 1
              ORDER BY u.full_name ASC'
        )->fetchAll() ?: [];
    }

    /**
     * Active people who do not yet have a login, grouped by person type.
     *
     * This is the list an administrator chooses from when provisioning an
     * account. It is scoped to the signed-in school, and a person who already
     * has an active link is omitted so the same person cannot be given a
     * second account by accident.
     *
     * @return array{teacher:list<array{id:int,code:string,full_name:string,email:?string}>,
     *               student:list<array{id:int,code:string,full_name:string,email:?string}>,
     *               guardian:list<array{id:int,code:string,full_name:string,email:?string}>}
     */
    public function selectablePersons(?int $schoolId = null): array
    {
        $schoolId = $schoolId ?? \App\Services\TenantContext::schoolId();
        $empty = ['teacher' => [], 'student' => [], 'guardian' => []];
        if ($schoolId === null) {
            return $empty;
        }

        $queries = [
            'teacher' => "SELECT t.id, t.teacher_code AS code, t.full_name, t.email
                            FROM teachers t
                           WHERE t.school_id = :school AND t.status = 'active'
                             AND NOT EXISTS (
                                 SELECT 1 FROM person_account_links l
                                  WHERE l.person_type = 'teacher' AND l.person_id = t.id
                                    AND l.unlinked_at IS NULL)
                           ORDER BY t.full_name ASC",
            'student' => "SELECT s.id, s.student_code AS code, s.full_name, NULL AS email
                            FROM students s
                           WHERE s.school_id = :school AND s.status = 'active'
                             AND NOT EXISTS (
                                 SELECT 1 FROM person_account_links l
                                  WHERE l.person_type = 'student' AND l.person_id = s.id
                                    AND l.unlinked_at IS NULL)
                           ORDER BY s.full_name ASC",
            'guardian' => "SELECT g.id, CONCAT('guardian.', g.id) AS code, g.full_name, g.email
                             FROM guardians g
                            WHERE g.school_id = :school
                              AND NOT EXISTS (
                                  SELECT 1 FROM person_account_links l
                                   WHERE l.person_type = 'guardian' AND l.person_id = g.id
                                     AND l.unlinked_at IS NULL)
                            ORDER BY g.full_name ASC",
        ];

        $result = $empty;
        foreach ($queries as $type => $sql) {
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['school' => $schoolId]);
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $result[$type][] = [
                    'id' => (int) $row['id'],
                    'code' => (string) $row['code'],
                    'full_name' => (string) $row['full_name'],
                    'email' => isset($row['email']) && $row['email'] !== '' ? (string) $row['email'] : null,
                ];
            }
        }

        return $result;
    }

    /**
     * The authoritative fields a new login is derived from.
     *
     * A teacher or learner code is issued by the school's own record; a
     * guardian has no code column, so the row id is the stable identifier.
     * Nothing here is invented: the name, status, code and e-mail all come
     * from the person record the school already maintains.
     *
     * @return array{id:int, full_name:string, status:string, login_code:string, email:?string}|null
     */
    public function personLoginDetails(string $personType, int $personId, ?int $schoolId = null): ?array
    {
        $tenant = $schoolId === null ? '' : ' AND school_id = :school';
        $params = ['id' => $personId];
        if ($schoolId !== null) {
            $params['school'] = $schoolId;
        }

        $sql = match ($personType) {
            'teacher' => 'SELECT id, full_name, status, teacher_code AS login_code, email
                            FROM teachers WHERE id = :id' . $tenant,
            'student' => "SELECT id, full_name, status, student_code AS login_code,
                                 NULL AS email
                            FROM students WHERE id = :id" . $tenant,
            'guardian' => "SELECT id, full_name, 'active' AS status,
                                  NULL AS login_code, email
                             FROM guardians WHERE id = :id" . $tenant,
            default => null,
        };
        if ($sql === null) {
            return null;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return $row === false ? null : [
            'id' => (int) $row['id'],
            'full_name' => (string) $row['full_name'],
            'status' => (string) $row['status'],
            'login_code' => $personType === 'guardian'
                ? 'guardian.' . (int) $row['id']
                : (string) $row['login_code'],
            'email' => isset($row['email']) && $row['email'] !== '' ? (string) $row['email'] : null,
        ];
    }

    /** The person row a link points at, or null when it no longer exists. */
    public function person(string $personType, int $personId): ?array
    {
        $meta = self::PERSONS[$personType] ?? null;
        if ($meta === null) {
            return null;
        }
        $columns = 'id, ' . $meta['name'] . ' AS full_name';
        if ($meta['status'] !== null) {
            $columns .= ', ' . $meta['status'] . ' AS status';
        }
        $stmt = $this->db->prepare(
            'SELECT ' . $columns . ' FROM ' . $meta['table'] . ' WHERE id = :id'
        );
        $stmt->execute(['id' => $personId]);

        return $stmt->fetch() ?: null;
    }

    /**
     * People of one type who have no active account.
     *
     * @return list<array<string,mixed>>
     */
    public function unlinkedPeople(string $personType): array
    {
        $meta = self::PERSONS[$personType] ?? null;
        if ($meta === null) {
            return [];
        }
        $sql = 'SELECT p.id, p.' . $meta['name'] . ' AS full_name';
        if ($meta['status'] !== null) {
            $sql .= ', p.' . $meta['status'] . ' AS status';
        }
        $sql .= ' FROM ' . $meta['table'] . ' p
                  WHERE NOT EXISTS (
                      SELECT 1 FROM person_account_links l
                       WHERE l.person_type = :type AND l.person_id = p.id AND l.unlinked_at IS NULL
                  )';
        if ($meta['status'] !== null) {
            $sql .= " AND p." . $meta['status'] . " = 'active'";
        }
        $sql .= ' ORDER BY p.' . $meta['name'] . ' ASC LIMIT 500';
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['type' => $personType]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> Revoked links, newest first. */
    public function revokedLinks(int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            'SELECT l.*, u.username, u.full_name AS user_name, x.full_name AS unlinked_by_name
               FROM person_account_links l
               JOIN users u ON u.id = l.user_id
               LEFT JOIN users x ON x.id = l.unlinked_by
              WHERE l.unlinked_at IS NOT NULL
              ORDER BY l.unlinked_at DESC, l.id DESC
              LIMIT ' . max(1, min(500, $limit))
        );
        $stmt->execute();

        return $stmt->fetchAll() ?: [];
    }

    /** The account currently holding a person, for an honest "already linked" message. */
    public function accountHolderName(string $personType, int $personId): ?string
    {
        $stmt = $this->db->prepare(
            'SELECT u.full_name
               FROM person_account_links l
               JOIN users u ON u.id = l.user_id
              WHERE l.person_type = :type AND l.person_id = :person AND l.unlinked_at IS NULL
              LIMIT 1'
        );
        $stmt->execute(['type' => $personType, 'person' => $personId]);
        $name = $stmt->fetchColumn();

        return $name === false ? null : (string) $name;
    }

    /** Measured counts for the identity screen. @return array<string,int> */
    public function summary(): array
    {
        $out = ['accounts' => 0, 'linked_accounts' => 0, 'links' => 0, 'revoked' => 0];
        $out['accounts'] = (int) $this->db->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn();
        $out['linked_accounts'] = (int) $this->db->query(
            'SELECT COUNT(DISTINCT user_id) FROM person_account_links WHERE unlinked_at IS NULL'
        )->fetchColumn();
        $out['links'] = (int) $this->db->query(
            'SELECT COUNT(*) FROM person_account_links WHERE unlinked_at IS NULL'
        )->fetchColumn();
        $out['revoked'] = (int) $this->db->query(
            'SELECT COUNT(*) FROM person_account_links WHERE unlinked_at IS NOT NULL'
        )->fetchColumn();

        return $out;
    }
}
