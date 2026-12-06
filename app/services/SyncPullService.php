<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use PDO;

/**
 * Nizam -- role-scoped pull from the server change log.
 *
 * The client tracks a single monotonic sequence per school. Every pull
 * returns changes after that sequence that the member is allowed to see,
 * plus the school's latest sequence so the client can advance even over
 * rows it must not receive. Visibility is permission-scoped per entity and
 * tenant-scoped per school; notifications are additionally personal, and
 * members without announcements.manage only ever pull published ones.
 */
final class SyncPullService
{
    private const ENTITY_PERMISSIONS = [
        'classes' => 'classes.view',
        'subjects' => 'subjects.view',
        'students' => 'students.view',
        'student_enrollments' => 'students.view',
        'teachers' => 'teachers.view',
        'teacher_assignments' => 'teachers.view',
        'timetables' => 'timetable.view',
        'homework_assignments' => 'homework.view',
        'attendance_records' => 'attendance.view',
        'exam_sittings' => 'exams.view',
        'exam_scores' => 'grades.view',
        'announcements' => 'announcements.view',
    ];

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /**
     * @param string[] $permissions current permission codes
     * @return array{sequence: int, changes: array<int,array<string,mixed>>, scanned_through: int, has_more: bool}
     */
    public function pull(array $user, array $permissions, int $since, int $limit): array
    {
        $schoolId = (int) $user['school_id'];
        $limit = max(1, min(500, $limit));

        $stmt = $this->db->prepare('SELECT COALESCE(MAX(seq), 0) FROM sync_changes WHERE school_id = :school');
        $stmt->execute(['school' => $schoolId]);
        $sequence = (int) $stmt->fetchColumn();

        $types = [];
        foreach (self::ENTITY_PERMISSIONS as $entity => $permission) {
            if (in_array($permission, $permissions, true)) {
                $types[] = $entity;
            }
        }
        $types[] = 'notifications';

        $placeholders = implode(',', array_fill(0, count($types), '?'));
        $stmt = $this->db->prepare(
            "SELECT seq, entity_type, entity_id, op, payload, created_at
             FROM sync_changes
             WHERE school_id = ? AND seq > ? AND entity_type IN ($placeholders)
             ORDER BY seq
             LIMIT " . ($limit + 1)
        );
        $stmt->execute(array_merge([$schoolId, $since], $types));
        $rows = $stmt->fetchAll();

        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        $canManageAnnouncements = in_array('announcements.manage', $permissions, true);
        $changes = [];
        $scannedThrough = $since;
        foreach ($rows as $row) {
            $scannedThrough = (int) $row['seq'];
            $payload = json_decode((string) $row['payload'], true) ?: [];

            if ($row['entity_type'] === 'notifications'
                && (int) ($payload['user_id'] ?? 0) !== (int) $user['id']) {
                continue;
            }
            if ($row['entity_type'] === 'announcements' && !$canManageAnnouncements
                && (string) ($payload['status'] ?? '') !== 'published') {
                continue;
            }

            $changes[] = [
                'seq' => (int) $row['seq'],
                'entity_type' => $row['entity_type'],
                'entity_id' => (int) $row['entity_id'],
                'op' => $row['op'],
                'payload' => $payload,
                'at' => $row['created_at'],
            ];
        }

        return [
            'sequence' => $sequence,
            'changes' => $changes,
            'scanned_through' => $scannedThrough,
            'has_more' => $hasMore,
        ];
    }

    public function schoolSequence(?int $schoolId): int
    {
        if ($schoolId === null) {
            return 0;
        }
        $stmt = $this->db->prepare('SELECT COALESCE(MAX(seq), 0) FROM sync_changes WHERE school_id = :school');
        $stmt->execute(['school' => $schoolId]);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<string,int> */
    public function operationCounts(int $deviceId): array
    {
        $stmt = $this->db->prepare(
            'SELECT status, COUNT(*) AS n FROM sync_operations WHERE device_id = :device GROUP BY status'
        );
        $stmt->execute(['device' => $deviceId]);
        $counts = ['accepted' => 0, 'rejected' => 0, 'conflicted' => 0, 'pending_review' => 0];
        foreach ($stmt->fetchAll() as $row) {
            $counts[$row['status']] = (int) $row['n'];
        }
        return $counts;
    }
}