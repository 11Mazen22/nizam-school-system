<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\UserRepository;
use PDO;
use RuntimeException;

/**
 * Nizam -- the cloud side of the school-local edge gateway.
 *
 * A gateway is the same codebase on school hardware, linked to the cloud as
 * a registered 'gateway' device. These three doors serve ONLY that platform
 * and only a member with settings.manage:
 *
 *   - fullPull: the change log again, but each change carries the CURRENT
 *     full row (minus the same sensitive roster fields device pulls never
 *     see) so the replica converges on real columns, not mirror subsets.
 *   - reference: the small identity/reference tables the change log does not
 *     capture (school, roles, permissions, users' auth fields, years, grades,
 *     device registrations). Password HASHES travel -- never plaintext --
 *     because the gateway must authenticate previously provisioned members
 *     with the same rules, and session_epoch propagation is what lets a
 *     cloud password reset kill gateway leases too.
 *   - entityRow: one current row, for reconciling a relayed operation whose
 *     cloud verdict differed from the gateway's provisional local one.
 *
 * The gateway is a controlled replica, never a second source of official
 * data: every operation it relays is re-judged here against the owner's
 * CURRENT permissions (SyncRelayService), exactly like a direct push.
 */
final class SyncGatewayService
{
    /** Entities replicated to a gateway. Notifications are personal: they never leave for a gateway. */
    public const REPLICATED_ENTITIES = [
        'classes', 'subjects', 'students', 'student_enrollments', 'teachers',
        'teacher_assignments', 'timetables', 'homework_assignments',
        'attendance_records', 'exam_sittings', 'exam_scores', 'announcements',
    ];

    /** Same minimization as the capture triggers (migration 121). */
    private const EXCLUDED_FIELDS = [
        'national_id', 'source_student_code', 'gender', 'gender_source', 'date_of_birth',
        'religion', 'inclusion_category', 'religion_source', 'second_language',
        'second_language_source', 'phone', 'guardian_phone', 'address',
        'class_attribute_raw', 'import_source', 'class_attribute_source', 'email',
    ];

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** Throws unless the caller is a gateway device held by a settings.manage member. */
    public static function guard(array $device, array $user): void
    {
        if (($device['platform'] ?? '') !== 'gateway') {
            throw new RuntimeException('gateway_only');
        }
        $permissions = (new UserRepository())->permissionCodesFor((int) $user['id']);
        if (!in_array('settings.manage', $permissions, true)) {
            throw new RuntimeException('forbidden');
        }
    }

    /**
     * @return array{sequence: int, changes: array<int,array<string,mixed>>, scanned_through: int, has_more: bool}
     */
    public function fullPull(array $user, int $since, int $limit): array
    {
        $schoolId = (int) $user['school_id'];
        $limit = max(1, min(500, $limit));

        $stmt = $this->db->prepare('SELECT COALESCE(MAX(seq), 0) FROM sync_changes WHERE school_id = :school');
        $stmt->execute(['school' => $schoolId]);
        $sequence = (int) $stmt->fetchColumn();

        $placeholders = implode(',', array_fill(0, count(self::REPLICATED_ENTITIES), '?'));
        $stmt = $this->db->prepare(
            "SELECT seq, entity_type, entity_id, op, created_at
             FROM sync_changes
             WHERE school_id = ? AND seq > ? AND entity_type IN ($placeholders)
             ORDER BY seq
             LIMIT " . ($limit + 1)
        );
        $stmt->execute(array_merge([$schoolId, $since], self::REPLICATED_ENTITIES));
        $rows = $stmt->fetchAll();

        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        $changes = [];
        $scannedThrough = $since;
        foreach ($rows as $row) {
            $scannedThrough = (int) $row['seq'];
            $type = (string) $row['entity_type'];
            $id = (int) $row['entity_id'];

            if ((string) $row['op'] === 'delete') {
                $changes[] = ['seq' => (int) $row['seq'], 'entity_type' => $type, 'entity_id' => $id,
                    'op' => 'delete', 'payload' => ['id' => $id], 'at' => $row['created_at']];
                continue;
            }

            $current = $this->currentRow($type, $id);
            if ($current === null) {
                // Inserted then deleted before the gateway caught up: the
                // tombstone is the truth, not the stale insert payload.
                $changes[] = ['seq' => (int) $row['seq'], 'entity_type' => $type, 'entity_id' => $id,
                    'op' => 'delete', 'payload' => ['id' => $id], 'at' => $row['created_at']];
                continue;
            }
            $changes[] = ['seq' => (int) $row['seq'], 'entity_type' => $type, 'entity_id' => $id,
                'op' => 'upsert', 'payload' => $this->minimize($type, $current), 'at' => $row['created_at']];
        }

        return [
            'sequence' => $sequence,
            'changes' => $changes,
            'scanned_through' => $scannedThrough,
            'has_more' => $hasMore,
        ];
    }

    /**
     * Identity and reference tables, school-scoped where they carry a school.
     * Global tables (roles, permissions, role_permissions) travel whole --
     * they are small, shared vocabulary, not school data.
     *
     * @return array<string,mixed>
     */
    public function reference(array $user): array
    {
        $schoolId = (int) $user['school_id'];

        $school = $this->db->prepare(
            'SELECT id, slug, name, name_ar, status, logo_path, country, region, timezone,
                    default_locale, currency, date_format, number_format, school_week,
                    school_type, school_structure, settings, provisioned_at
             FROM schools WHERE id = :id'
        );
        $school->execute(['id' => $schoolId]);

        $users = $this->db->prepare(
            'SELECT id, school_id, username, password_hash, full_name, role_id, is_active,
                    is_platform_admin, session_epoch, must_change_password, activated_at,
                    mfa_secret, mfa_enabled_at
             FROM users WHERE school_id = :school'
        );
        $users->execute(['school' => $schoolId]);

        $years = $this->db->prepare('SELECT * FROM academic_years WHERE school_id = :school');
        $years->execute(['school' => $schoolId]);
        $grades = $this->db->prepare('SELECT * FROM grades WHERE school_id = :school');
        $grades->execute(['school' => $schoolId]);
        $devices = $this->db->prepare('SELECT * FROM sync_devices WHERE school_id = :school');
        $devices->execute(['school' => $schoolId]);

        // FK targets of the replicated entities that the change log does not
        // capture. Installation-wide vocabulary, small by nature.
        $referenceTables = [];
        foreach (['buildings', 'floors', 'rooms', 'academic_terms', 'exams', 'announcement_templates'] as $table) {
            $referenceTables[$table] = $this->db->query("SELECT * FROM $table")->fetchAll();
        }

        return [
            'school' => $school->fetch() ?: null,
            'roles' => $this->db->query('SELECT * FROM roles')->fetchAll(),
            'permissions' => $this->db->query('SELECT * FROM permissions')->fetchAll(),
            'role_permissions' => $this->db->query('SELECT * FROM role_permissions')->fetchAll(),
            'users' => $users->fetchAll(),
            'academic_years' => $years->fetchAll(),
            'grades' => $grades->fetchAll(),
            'sync_devices' => $devices->fetchAll(),
        ] + $referenceTables;
    }

    /**
     * One current row for reconciliation. Scoped by the change log: a row
     * this school never touched is not the gateway's to read.
     *
     * @return array<string,mixed>|null
     */
    public function entityRow(array $user, string $type, int $id): ?array
    {
        if (!in_array($type, self::REPLICATED_ENTITIES, true)) {
            throw new RuntimeException('unknown_entity');
        }
        $stmt = $this->db->prepare(
            'SELECT 1 FROM sync_changes WHERE school_id = :school AND entity_type = :type AND entity_id = :id LIMIT 1'
        );
        $stmt->execute(['school' => (int) $user['school_id'], 'type' => $type, 'id' => $id]);
        if ($stmt->fetchColumn() === false) {
            return null;
        }
        $row = $this->currentRow($type, $id);
        return $row === null ? null : $this->minimize($type, $row);
    }

    /** @return array<string,mixed>|null */
    private function currentRow(string $type, int $id): ?array
    {
        // $type is whitelisted above; unquoted keeps MySQL and PostgreSQL happy.
        $stmt = $this->db->prepare("SELECT * FROM $type WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function minimize(string $type, array $row): array
    {
        foreach (self::EXCLUDED_FIELDS as $field) {
            unset($row[$field]);
        }
        if ($type === 'students' || $type === 'teachers') {
            unset($row['notes']);
        }
        return $row;
    }
}