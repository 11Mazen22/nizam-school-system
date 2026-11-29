<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Executive Office: the unified approval queue.
 *
 * One place that answers "what is waiting for a decision from someone with
 * authority", across the three registers that have an approval stage and the
 * minutes that are still waiting for approval. Each query returns the same
 * shape so the approval centre can render one consistent list.
 */
final class ExecutiveApprovalRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** Decisions submitted for review and not yet approved or rejected. */
    public function decisionsAwaitingApproval(int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            "SELECT d.id, d.reference, d.subject AS title, d.status, d.due_on, d.created_at,
                    dep.name_en AS department_name_en, dep.name_ar AS department_name_ar,
                    COALESCE(u.full_name, te.full_name) AS owner_name,
                    creator.full_name AS raised_by,
                    'decision' AS kind
             FROM executive_decisions d
             LEFT JOIN executive_departments dep ON dep.id = d.department_id
             LEFT JOIN executive_memberships m ON m.id = d.owner_membership_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers te ON te.id = m.teacher_id
             LEFT JOIN users creator ON creator.id = d.created_by
             WHERE d.status = 'review'
             ORDER BY CASE WHEN d.due_on IS NULL THEN 1 ELSE 0 END, d.due_on ASC, d.id ASC
             LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** Administrative requests submitted or in review, awaiting a decision. */
    public function requestsAwaitingAction(int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            "SELECT r.id, r.reference, r.subject AS title, r.status, r.due_on, r.created_at,
                    dep.name_en AS department_name_en, dep.name_ar AS department_name_ar,
                    requester.full_name AS owner_name,
                    requester.full_name AS raised_by,
                    'request' AS kind
             FROM executive_requests r
             LEFT JOIN executive_departments dep ON dep.id = r.department_id
             LEFT JOIN users requester ON requester.id = r.requester_id
             WHERE r.status IN ('submitted','review')
             ORDER BY CASE r.status WHEN 'submitted' THEN 0 ELSE 1 END,
                      CASE WHEN r.due_on IS NULL THEN 1 ELSE 0 END, r.due_on ASC, r.id ASC
             LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** Tasks whose owner has submitted completion and is waiting for review. */
    public function tasksAwaitingVerification(int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            "SELECT t.id, t.reference, t.title, t.status, t.due_on, t.created_at,
                    dep.name_en AS department_name_en, dep.name_ar AS department_name_ar,
                    COALESCE(u.full_name, te.full_name) AS owner_name,
                    creator.full_name AS raised_by,
                    'task' AS kind
             FROM executive_tasks t
             LEFT JOIN executive_departments dep ON dep.id = t.department_id
             LEFT JOIN executive_memberships m ON m.id = t.assignee_membership_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN teachers te ON te.id = m.teacher_id
             LEFT JOIN users creator ON creator.id = t.created_by
             WHERE t.status = 'awaiting_review'
             ORDER BY CASE WHEN t.due_on IS NULL THEN 1 ELSE 0 END, t.due_on ASC, t.id ASC
             LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** Held meetings whose minutes are drafted but not yet approved. */
    public function minutesAwaitingApproval(int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            "SELECT mt.id, CONCAT('MT-', LPAD(mt.id, 4, '0')) AS reference, mt.title, mt.status,
                    mt.scheduled_at AS due_on, mt.created_at,
                    NULL AS department_name_en, NULL AS department_name_ar,
                    organizer.full_name AS owner_name,
                    organizer.full_name AS raised_by,
                    'minutes' AS kind
             FROM executive_meetings mt
             LEFT JOIN users organizer ON organizer.id = mt.organizer_id
             WHERE mt.status = 'held' AND mt.minutes_status = 'draft'
             ORDER BY mt.scheduled_at ASC, mt.id ASC
             LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
