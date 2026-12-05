<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Middleware\AcademicYearContext;
use App\Repositories\AnnouncementRepository;
use App\Repositories\AttendanceRepository;
use App\Repositories\UserRepository;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Nizam -- the durable operation inbox and its domain rules.
 *
 * Every queued operation is recorded in sync_operations BEFORE it is
 * applied, keyed by a client-minted operation_id. A replay of the same id
 * is answered from the stored outcome and never applied twice. Permissions
 * are re-read from the database at push time -- an offline lease snapshot
 * authorizes queueing, never acceptance.
 *
 * Conflict policy is per domain, not blanket last-write-wins:
 *   - attendance is append-only per student/date: an existing server record
 *     makes the operation 'conflicted' and carries the server row back;
 *   - announcement drafts use optimistic versioning (base_version against
 *     updated_at) and refuse to touch anything no longer a draft;
 *   - homework is create-only as a draft, exactly like the web product;
 *   - notification read-state is personal and idempotent.
 * A conflicted operation stays visible as conflicted until a member with
 * settings.manage resolves it; it is never shown as officially applied.
 */
final class SyncPushService
{
    private const ENTITY_FOR_ACTION = [
        'attendance.record' => 'attendance_records',
        'homework.create' => 'homework_assignments',
        'announcement.create' => 'announcements',
        'announcement.update' => 'announcements',
        'notification.read' => 'notifications',
    ];

    private const MAX_OPERATIONS = 100;

    private PDO $db;

    public function __construct(
        private readonly UserRepository $users = new UserRepository(),
        private readonly SyncDeviceService $devices = new SyncDeviceService(),
    ) {
        $this->db = Database::connection();
    }

    /**
     * @param array<int,array<string,mixed>> $operations
     * @return array<int,array<string,mixed>>
     */
    public function push(array $device, array $user, array $operations): array
    {
        $permissions = $this->users->permissionCodesFor((int) $user['id']);
        $allowed = SyncDeviceService::operationsFor($permissions);
        $results = [];

        foreach (array_slice($operations, 0, self::MAX_OPERATIONS) as $op) {
            $opId = strtolower(trim((string) ($op['operation_id'] ?? '')));
            if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $opId)) {
                $results[] = ['operation_id' => $opId, 'status' => 'rejected', 'result' => ['error' => 'invalid_operation_id']];
                continue;
            }

            $existing = $this->devices->findByOperationId($opId);
            if ($existing !== null) {
                if ((int) $existing['user_id'] !== (int) $user['id']) {
                    $results[] = ['operation_id' => $opId, 'status' => 'rejected', 'result' => ['error' => 'operation_id_conflict']];
                    continue;
                }
                $results[] = [
                    'operation_id' => $opId,
                    'status' => $existing['status'],
                    'result' => json_decode((string) ($existing['result'] ?? 'null'), true),
                    'conflict' => json_decode((string) ($existing['conflict'] ?? 'null'), true),
                    'replayed' => true,
                ];
                continue;
            }

            $action = (string) ($op['action'] ?? '');
            $payload = is_array($op['payload'] ?? null) ? $op['payload'] : [];
            $baseVersion = isset($op['base_version']) ? (string) $op['base_version'] : null;
            $entityId = isset($payload['entity_id']) ? (int) $payload['entity_id'] : null;

            $this->db->prepare(
                'INSERT INTO sync_operations
                   (operation_id, device_id, user_id, school_id, entity_type, entity_id, action, base_version, payload, status)
                 VALUES (:op, :device, :user, :school, :entity, :entity_id, :action, :base, :payload, \'pending_review\')'
            )->execute([
                'op' => $opId,
                'device' => (int) $device['id'],
                'user' => (int) $user['id'],
                'school' => $user['school_id'] !== null ? (int) $user['school_id'] : null,
                'entity' => self::ENTITY_FOR_ACTION[$action] ?? 'unknown',
                'entity_id' => $entityId,
                'action' => $action,
                'base' => $baseVersion,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ]);

            try {
                if (!in_array($action, $allowed, true)) {
                    throw new RuntimeException('forbidden');
                }
                [$status, $result, $conflict] = $this->apply($action, $user, $payload, $baseVersion);
            } catch (RuntimeException $e) {
                [$status, $result, $conflict] = ['rejected', ['error' => $e->getMessage()], null];
            } catch (PDOException) {
                [$status, $result, $conflict] = ['rejected', ['error' => 'storage_error'], null];
            }

            $this->db->prepare(
                'UPDATE sync_operations SET status = :status, result = :result, conflict = :conflict,
                        processed_at = CURRENT_TIMESTAMP, entity_id = COALESCE(entity_id, :entity_id)
                 WHERE operation_id = :op'
            )->execute([
                'status' => $status,
                'result' => $result !== null ? json_encode($result, JSON_UNESCAPED_UNICODE) : null,
                'conflict' => $conflict !== null ? json_encode($conflict, JSON_UNESCAPED_UNICODE) : null,
                'entity_id' => isset($result['entity_id']) ? (int) $result['entity_id'] : null,
                'op' => $opId,
            ]);

            $results[] = ['operation_id' => $opId, 'status' => $status, 'result' => $result, 'conflict' => $conflict];
        }

        return $results;
    }

    /**
     * @return array{0: string, 1: ?array<string,mixed>, 2: ?array<string,mixed>}
     */
    private function apply(string $action, array $user, array $payload, ?string $baseVersion, bool $force = false): array
    {
        switch ($action) {
            case 'notification.read':
                $id = (int) ($payload['notification_id'] ?? 0);
                $stmt = $this->db->prepare('SELECT id FROM notifications WHERE id = :id AND user_id = :user');
                $stmt->execute(['id' => $id, 'user' => (int) $user['id']]);
                if ($stmt->fetchColumn() === false) {
                    throw new RuntimeException('not_found');
                }
                $this->db->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :user')
                    ->execute(['id' => $id, 'user' => (int) $user['id']]);
                return ['accepted', ['entity_id' => $id], null];

            case 'attendance.record':
                return $this->applyAttendance($user, $payload, $force);

            case 'homework.create':
                $year = $this->requireYear($user, (int) ($payload['academic_year_id'] ?? 0));
                $this->requireClassInSchool($user, (int) ($payload['class_id'] ?? 0));
                $id = (new HomeworkService())->create((int) $year['id'], $payload, (int) $user['id']);
                return ['accepted', ['entity_id' => $id], null];

            case 'announcement.create':
                $created = (new AnnouncementService())->saveDraft($payload, (int) $user['id']);
                return ['accepted', ['entity_id' => $created['id'], 'reference' => $created['reference']], null];

            case 'announcement.update':
                return $this->applyAnnouncementUpdate($user, $payload, $baseVersion, $force);

            default:
                throw new RuntimeException('unknown_action');
        }
    }

    /** @return array{0: string, 1: ?array<string,mixed>, 2: ?array<string,mixed>} */
    private function applyAttendance(array $user, array $payload, bool $force): array
    {
        $classId = (int) ($payload['class_id'] ?? 0);
        $studentId = (int) ($payload['student_id'] ?? 0);
        $date = (string) ($payload['record_date'] ?? '');
        $status = (string) ($payload['status'] ?? '');
        $notes = isset($payload['notes']) ? trim((string) $payload['notes']) : null;

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new RuntimeException('invalid_date');
        }
        if (!in_array($status, ['present', 'absent', 'late', 'excused'], true)) {
            throw new RuntimeException('invalid_status');
        }

        $year = $this->requireYear($user, (int) ($payload['academic_year_id'] ?? 0));
        if (dbBool($year['is_closed'] ?? false)) {
            throw new RuntimeException('year_closed');
        }
        $this->requireClassInSchool($user, $classId);

        $stmt = $this->db->prepare('SELECT school_id FROM students WHERE id = :id');
        $stmt->execute(['id' => $studentId]);
        $studentSchool = $stmt->fetchColumn();
        if ($studentSchool === false || (int) $studentSchool !== (int) $user['school_id']) {
            throw new RuntimeException('unknown_student');
        }

        // Attendance is only ever recorded against a real placement -- the
        // sync path cannot invent one any more than the web path can.
        $stmt = $this->db->prepare(
            'SELECT id FROM student_enrollments WHERE student_id = :student AND academic_year_id = :year AND class_id = :class'
        );
        $stmt->execute(['student' => $studentId, 'year' => (int) $year['id'], 'class' => $classId]);
        if ($stmt->fetchColumn() === false) {
            throw new RuntimeException('not_enrolled');
        }

        $stmt = $this->db->prepare('SELECT * FROM attendance_records WHERE student_id = :student AND record_date = :date');
        $stmt->execute(['student' => $studentId, 'date' => $date]);
        $serverRow = $stmt->fetch();
        if ($serverRow !== false && !$force) {
            return ['conflicted', null, ['reason' => 'already_recorded', 'server' => $serverRow]];
        }

        if ($force) {
            (new AttendanceRepository())->upsert(
                (int) $year['id'], $classId, $studentId, $date, $status, $notes ?: null, (int) $user['id']
            );
        } else {
            AcademicYearContext::set($year);
            (new AttendanceService())->saveSheet($classId, $date, [
                $studentId => ['status' => $status, 'notes' => $notes],
            ], (int) $user['id']);
        }

        $stmt = $this->db->prepare('SELECT id FROM attendance_records WHERE student_id = :student AND record_date = :date');
        $stmt->execute(['student' => $studentId, 'date' => $date]);
        return ['accepted', ['entity_id' => (int) $stmt->fetchColumn()], null];
    }

    /** @return array{0: string, 1: ?array<string,mixed>, 2: ?array<string,mixed>} */
    private function applyAnnouncementUpdate(array $user, array $payload, ?string $baseVersion, bool $force): array
    {
        $id = (int) ($payload['entity_id'] ?? 0);
        $repo = new AnnouncementRepository();
        $record = $repo->find($id);
        if ($record === null || (int) $record['school_id'] !== (int) $user['school_id']) {
            throw new RuntimeException('not_found');
        }
        if ((string) $record['status'] !== 'draft') {
            return ['conflicted', null, ['reason' => 'not_editable', 'server' => $this->announcementSubset($record)]];
        }
        if (!$force && !$this->versionsMatch($baseVersion, (string) $record['updated_at'])) {
            return ['conflicted', null, ['reason' => 'version_mismatch', 'server' => $this->announcementSubset($record)]];
        }

        (new AnnouncementService())->updateDraft($record, $payload, (int) $user['id']);
        return ['accepted', ['entity_id' => $id], null];
    }

    /**
     * Resolve a conflicted operation. accept_local re-applies the queued
     * payload through the same domain rules with the conflict check lifted
     * (attendance overwrite, or a draft that is still a draft); if the server
     * state moved on in a way the rules still refuse, the conflict stands.
     * keep_server and discard close the operation without applying anything.
     *
     * @return array<string,mixed>
     */
    public function resolve(string $operationId, string $resolution, array $adminUser): array
    {
        if (!in_array($resolution, ['accept_local', 'keep_server', 'discard'], true)) {
            throw new RuntimeException('invalid_resolution');
        }
        $op = $this->devices->findByOperationId($operationId);
        if ($op === null || !in_array($op['status'], ['conflicted', 'pending_review'], true)) {
            throw new RuntimeException('not_resolvable');
        }

        $status = 'rejected';
        $result = ['resolution' => $resolution];
        if ($resolution === 'accept_local') {
            $payload = json_decode((string) $op['payload'], true) ?: [];
            $owner = $this->users->findForAuth((int) $op['user_id']);
            if ($owner === null) {
                throw new RuntimeException('owner_missing');
            }
            // The owner's CURRENT permissions still gate acceptance, even
            // when an administrator resolves on their behalf.
            $ownerAllowed = SyncDeviceService::operationsFor($this->users->permissionCodesFor((int) $owner['id']));
            if (!in_array((string) $op['action'], $ownerAllowed, true)) {
                throw new RuntimeException('forbidden');
            }
            try {
                [$applied, $appliedResult, $conflict] = $this->apply(
                    (string) $op['action'], $owner, $payload, $op['base_version'] !== null ? (string) $op['base_version'] : null, true
                );
                if ($applied === 'accepted') {
                    $status = 'accepted';
                    $result = ($appliedResult ?? []) + ['resolution' => $resolution];
                } else {
                    $result = ['resolution' => $resolution, 'error' => 'still_conflicted', 'conflict' => $conflict];
                }
            } catch (RuntimeException $e) {
                $result = ['resolution' => $resolution, 'error' => $e->getMessage()];
            }
        }

        $this->db->prepare(
            'UPDATE sync_operations SET status = :status, result = :result, resolved_by = :by,
                    resolved_at = CURRENT_TIMESTAMP, resolution = :resolution
             WHERE operation_id = :op'
        )->execute([
            'status' => $status,
            'result' => json_encode($result, JSON_UNESCAPED_UNICODE),
            'by' => (int) $adminUser['id'],
            'resolution' => $resolution,
            'op' => strtolower(trim($operationId)),
        ]);

        ActivityLogger::log('sync.resolve', 'sync_operations', (int) $op['id'],
            sprintf('Sync operation %s resolved as %s', $operationId, $resolution));

        return ['operation_id' => $operationId, 'status' => $status, 'result' => $result];
    }

    /** @return array<string,mixed> */
    private function requireYear(array $user, int $yearId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM academic_years WHERE id = :id AND school_id = :school');
        $stmt->execute(['id' => $yearId, 'school' => (int) $user['school_id']]);
        $year = $stmt->fetch();
        if ($year === false) {
            throw new RuntimeException('unknown_year');
        }
        return $year;
    }

    private function requireClassInSchool(array $user, int $classId): void
    {
        $stmt = $this->db->prepare('SELECT school_id FROM classes WHERE id = :id');
        $stmt->execute(['id' => $classId]);
        $school = $stmt->fetchColumn();
        if ($school === false || (int) $school !== (int) $user['school_id']) {
            throw new RuntimeException('unknown_class');
        }
    }

    private function versionsMatch(?string $baseVersion, string $serverUpdatedAt): bool
    {
        if ($baseVersion === null || $baseVersion === '') {
            return false;
        }
        $base = strtotime($baseVersion);
        $server = strtotime($serverUpdatedAt);
        return $base !== false && $server !== false && $base === $server;
    }

    /** @return array<string,mixed> */
    private function announcementSubset(array $record): array
    {
        $keys = ['id', 'reference', 'title_en', 'title_ar', 'body_en', 'body_ar', 'audience',
            'audience_class_id', 'priority', 'status', 'publish_at', 'expires_at', 'updated_at'];
        return array_intersect_key($record, array_flip($keys));
    }
}