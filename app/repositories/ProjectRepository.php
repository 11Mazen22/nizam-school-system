<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Nizam -- project persistence.
 *
 * Reads only from the project tables. Nothing here touches assessments or exam
 * scores: a project score is its own number and stays its own number.
 */
final class ProjectRepository
{
    private const SELECT = "SELECT p.*,
                c.name AS class_name, g.name_en AS grade_name_en, g.name_ar AS grade_name_ar,
                sub.name_en AS subject_en, sub.name_ar AS subject_ar,
                t.full_name AS supervisor_teacher_name,
                u.full_name AS supervisor_user_name,
                r.name_en AS rubric_en, r.name_ar AS rubric_ar,
                (SELECT COUNT(*) FROM project_members m WHERE m.project_id = p.id) AS member_count,
                (SELECT COUNT(*) FROM project_milestones ms WHERE ms.project_id = p.id) AS milestone_count,
                (SELECT COUNT(*) FROM project_milestones ms WHERE ms.project_id = p.id AND ms.status = 'done') AS milestone_done,
                (SELECT COUNT(*) FROM project_attachments a WHERE a.project_id = p.id) AS attachment_count
         FROM projects p
         LEFT JOIN classes c ON c.id = p.class_id
         LEFT JOIN grades g ON g.id = COALESCE(p.grade_id, c.grade_id)
         LEFT JOIN subjects sub ON sub.id = p.subject_id
         LEFT JOIN teachers t ON t.id = p.supervisor_teacher_id
         LEFT JOIN users u ON u.id = p.supervisor_user_id
         LEFT JOIN rubric_templates r ON r.id = p.rubric_id";

    /** @return list<array<string,mixed>> */
    public function allForYear(int $yearId, ?string $status = null, ?int $classId = null, ?string $type = null): array
    {
        $sql = self::SELECT . ' WHERE p.academic_year_id = :year';
        $params = ['year' => $yearId];
        if ($status !== null) {
            $sql .= ' AND p.status = :status';
            $params['status'] = $status;
        }
        if ($classId !== null) {
            $sql .= ' AND p.class_id = :class';
            $params['class'] = $classId;
        }
        if ($type !== null) {
            $sql .= ' AND p.project_type = :type';
            $params['type'] = $type;
        }
        $sql .= ' ORDER BY p.due_on ASC, p.id DESC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(self::SELECT . ' WHERE p.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function objectives(int $projectId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM project_objectives WHERE project_id = :id ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute(['id' => $projectId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function teams(int $projectId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM project_teams WHERE project_id = :id ORDER BY name ASC'
        );
        $stmt->execute(['id' => $projectId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function members(int $projectId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT m.*, s.full_name, s.student_code, t.name AS team_name
             FROM project_members m
             JOIN students s ON s.id = m.student_id
             LEFT JOIN project_teams t ON t.id = m.team_id
             WHERE m.project_id = :id
             ORDER BY t.name ASC, s.full_name ASC"
        );
        $stmt->execute(['id' => $projectId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function milestones(int $projectId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM project_milestones WHERE project_id = :id ORDER BY sort_order ASC, due_on ASC, id ASC'
        );
        $stmt->execute(['id' => $projectId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function progress(int $projectId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT pp.*, u.full_name AS recorded_by_name
             FROM project_progress pp
             LEFT JOIN users u ON u.id = pp.recorded_by
             WHERE pp.project_id = :id
             ORDER BY pp.recorded_on ASC, pp.id ASC"
        );
        $stmt->execute(['id' => $projectId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function attachments(int $projectId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT a.*, u.full_name AS uploaded_by_name
             FROM project_attachments a
             LEFT JOIN users u ON u.id = a.uploaded_by
             WHERE a.project_id = :id
             ORDER BY a.created_at DESC, a.id DESC"
        );
        $stmt->execute(['id' => $projectId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findAttachment(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM project_attachments WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function evaluations(int $projectId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT e.*, s.full_name, s.student_code, u.full_name AS evaluated_by_name
             FROM project_evaluations e
             LEFT JOIN students s ON s.id = e.student_id
             LEFT JOIN users u ON u.id = e.evaluated_by
             WHERE e.project_id = :id
             ORDER BY e.student_id IS NULL DESC, s.full_name ASC"
        );
        $stmt->execute(['id' => $projectId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findEvaluation(int $projectId, ?int $studentId): ?array
    {
        if ($studentId === null) {
            $stmt = Database::connection()->prepare(
                'SELECT * FROM project_evaluations WHERE project_id = :p AND student_id IS NULL LIMIT 1'
            );
            $stmt->execute(['p' => $projectId]);
        } else {
            $stmt = Database::connection()->prepare(
                'SELECT * FROM project_evaluations WHERE project_id = :p AND student_id = :s LIMIT 1'
            );
            $stmt->execute(['p' => $projectId, 's' => $studentId]);
        }
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function evaluationScores(int $evaluationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT es.*, rc.name_en AS criterion_en, rc.name_ar AS criterion_ar, rl.name_en AS level_en, rl.name_ar AS level_ar
             FROM project_evaluation_scores es
             JOIN rubric_criteria rc ON rc.id = es.criterion_id
             JOIN rubric_levels rl ON rl.id = es.level_id
             WHERE es.evaluation_id = :id
             ORDER BY rc.sort_order ASC, rc.id ASC'
        );
        $stmt->execute(['id' => $evaluationId]);

        return $stmt->fetchAll() ?: [];
    }

    // ------------------------------------------------------------------ writes

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO projects (academic_year_id, title_en, title_ar, description_en, description_ar,
                project_type, class_id, grade_id, subject_id, rubric_id, supervisor_teacher_id,
                supervisor_user_id, starts_on, due_on, status, created_by)
             VALUES (:year, :title_en, :title_ar, :desc_en, :desc_ar, :type, :class, :grade, :subject,
                :rubric, :sup_teacher, :sup_user, :starts, :due, :status, :created_by)'
        );
        $stmt->execute($data);

        return (int) Database::connection()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE projects SET title_en = :title_en, title_ar = :title_ar,
                description_en = :desc_en, description_ar = :desc_ar, project_type = :type,
                class_id = :class, grade_id = :grade, subject_id = :subject, rubric_id = :rubric,
                supervisor_teacher_id = :sup_teacher, supervisor_user_id = :sup_user,
                starts_on = :starts, due_on = :due
             WHERE id = :id'
        );
        $stmt->execute($data + ['id' => $id]);
    }

    public function setStatus(int $id, string $status, ?string $completedOn = null): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE projects SET status = :status, completed_on = :done WHERE id = :id'
        );
        $stmt->execute(['status' => $status, 'done' => $completedOn, 'id' => $id]);
    }

    public function addObjective(int $projectId, int $order, string $en, string $ar): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO project_objectives (project_id, sort_order, objective_en, objective_ar)
             VALUES (:p, :o, :en, :ar)'
        );
        $stmt->execute(['p' => $projectId, 'o' => $order, 'en' => $en, 'ar' => $ar]);
    }

    public function clearObjectives(int $projectId): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM project_objectives WHERE project_id = :p');
        $stmt->execute(['p' => $projectId]);
    }

    public function createTeam(int $projectId, string $name): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO project_teams (project_id, name) VALUES (:p, :name)'
        );
        $stmt->execute(['p' => $projectId, 'name' => $name]);

        return (int) Database::connection()->lastInsertId();
    }

    public function teamExists(int $projectId, string $name): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM project_teams WHERE project_id = :p AND name = :name'
        );
        $stmt->execute(['p' => $projectId, 'name' => $name]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function addMember(int $projectId, ?int $teamId, int $studentId, ?string $role, ?string $contribution): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO project_members (project_id, team_id, student_id, role, contribution)
             VALUES (:p, :team, :student, :role, :contribution)'
        );
        $stmt->execute([
            'p' => $projectId, 'team' => $teamId, 'student' => $studentId,
            'role' => $role, 'contribution' => $contribution,
        ]);
    }

    public function memberExists(int $projectId, int $studentId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM project_members WHERE project_id = :p AND student_id = :s'
        );
        $stmt->execute(['p' => $projectId, 's' => $studentId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function removeMember(int $projectId, int $studentId): void
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM project_members WHERE project_id = :p AND student_id = :s'
        );
        $stmt->execute(['p' => $projectId, 's' => $studentId]);
    }

    public function updateMember(int $projectId, int $studentId, ?int $teamId, ?string $role, ?string $contribution): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE project_members SET team_id = :team, role = :role, contribution = :contribution
             WHERE project_id = :p AND student_id = :s'
        );
        $stmt->execute([
            'team' => $teamId, 'role' => $role, 'contribution' => $contribution,
            'p' => $projectId, 's' => $studentId,
        ]);
    }

    public function addMilestone(int $projectId, int $order, string $en, string $ar, ?string $dueOn): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO project_milestones (project_id, sort_order, title_en, title_ar, due_on)
             VALUES (:p, :o, :en, :ar, :due)'
        );
        $stmt->execute(['p' => $projectId, 'o' => $order, 'en' => $en, 'ar' => $ar, 'due' => $dueOn]);
    }

    public function findMilestone(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM project_milestones WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function setMilestoneStatus(int $id, string $status, ?string $doneOn): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE project_milestones SET status = :status, done_on = :done WHERE id = :id'
        );
        $stmt->execute(['status' => $status, 'done' => $doneOn, 'id' => $id]);
    }

    public function addProgress(int $projectId, string $note, ?int $pct, string $on, ?int $userId): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO project_progress (project_id, note, progress_pct, recorded_on, recorded_by)
             VALUES (:p, :note, :pct, :on, :user)'
        );
        $stmt->execute(['p' => $projectId, 'note' => $note, 'pct' => $pct, 'on' => $on, 'user' => $userId]);
    }

    /** @param array<string,mixed> $row */
    public function addAttachment(array $row): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO project_attachments (project_id, original_name, stored_name, mime_type, size_bytes, checksum_sha256, uploaded_by)
             VALUES (:project, :original, :stored, :mime, :size, :checksum, :user)'
        );
        $stmt->execute($row);

        return (int) Database::connection()->lastInsertId();
    }

    public function deleteAttachment(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM project_attachments WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /** @param array<string,mixed> $data */
    public function upsertEvaluation(array $data): int
    {
        $existing = $this->findEvaluation((int) $data['project_id'], $data['student_id'] === null ? null : (int) $data['student_id']);
        if ($existing === null) {
            $stmt = Database::connection()->prepare(
                'INSERT INTO project_evaluations (project_id, student_id, rubric_id, score, feedback, status, evaluated_by, evaluated_on)
                 VALUES (:project_id, :student_id, :rubric_id, :score, :feedback, :status, :evaluated_by, :evaluated_on)'
            );
            $stmt->execute($data);

            return (int) Database::connection()->lastInsertId();
        }

        $stmt = Database::connection()->prepare(
            'UPDATE project_evaluations SET rubric_id = :rubric_id, score = :score, feedback = :feedback,
                evaluated_by = :evaluated_by, evaluated_on = :evaluated_on
             WHERE id = :id'
        );
        $stmt->execute([
            'rubric_id' => $data['rubric_id'], 'score' => $data['score'], 'feedback' => $data['feedback'],
            'evaluated_by' => $data['evaluated_by'], 'evaluated_on' => $data['evaluated_on'],
            'id' => (int) $existing['id'],
        ]);

        return (int) $existing['id'];
    }

    public function finaliseEvaluation(int $id, ?int $userId): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE project_evaluations SET status = 'final', finalised_at = NOW(), evaluated_by = :user WHERE id = :id"
        );
        $stmt->execute(['user' => $userId, 'id' => $id]);
    }

    public function replaceEvaluationScore(int $evaluationId, int $criterionId, int $levelId, int $score): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
                ? 'INSERT INTO project_evaluation_scores (evaluation_id, criterion_id, level_id, score)
                   VALUES (:e, :c, :l, :s)
                   ON CONFLICT (evaluation_id, criterion_id) DO UPDATE
                     SET level_id = EXCLUDED.level_id, score = EXCLUDED.score'
                : 'INSERT INTO project_evaluation_scores (evaluation_id, criterion_id, level_id, score)
                   VALUES (:e, :c, :l, :s)
                   ON DUPLICATE KEY UPDATE level_id = VALUES(level_id), score = VALUES(score)'
        );
        $stmt->execute(['e' => $evaluationId, 'c' => $criterionId, 'l' => $levelId, 's' => $score]);
    }

    /** @return list<array<string,mixed>> */
    public function studentProjects(int $studentId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.id, p.title_en, p.title_ar, p.project_type, p.status, p.starts_on, p.due_on,
                    c.name AS class_name, t.name AS team_name, m.role, m.contribution,
                    e.score, e.feedback, e.status AS evaluation_status
             FROM project_members m
             JOIN projects p ON p.id = m.project_id
             LEFT JOIN classes c ON c.id = p.class_id
             LEFT JOIN project_teams t ON t.id = m.team_id
             LEFT JOIN project_evaluations e ON e.project_id = p.id AND e.student_id = m.student_id
             WHERE m.student_id = :student AND p.academic_year_id = :year
             ORDER BY p.due_on DESC, p.id DESC"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Projects needing attention: active work whose due date has passed, or
     * active work with no progress note in the last fortnight.
     *
     * @return list<array<string,mixed>>
     */
    public function needingAttention(int $yearId): array
    {
        $stale = $this->pgsql()
            ? "(CURRENT_DATE - 14)"
            : 'DATE_SUB(CURDATE(), INTERVAL 14 DAY)';
        $stmt = Database::connection()->prepare(
            "SELECT p.id, p.title_en, p.title_ar, p.due_on, p.status, c.name AS class_name,
                    (SELECT MAX(recorded_on) FROM project_progress pp WHERE pp.project_id = p.id) AS last_progress
             FROM projects p
             LEFT JOIN classes c ON c.id = p.class_id
             WHERE p.academic_year_id = :year AND p.status = 'active'
               AND (p.due_on < CURRENT_DATE
                    OR (SELECT MAX(recorded_on) FROM project_progress pp WHERE pp.project_id = p.id) < {$stale}
                    OR (SELECT COUNT(*) FROM project_progress pp WHERE pp.project_id = p.id) = 0)
             ORDER BY p.due_on ASC"
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    private function pgsql(): bool
    {
        return Database::connection()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
    }

    /** @return array<string,int> */
    public function countsForYear(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT status, COUNT(*) AS n FROM projects WHERE academic_year_id = :year GROUP BY status'
        );
        $stmt->execute(['year' => $yearId]);
        $counts = ['draft' => 0, 'active' => 0, 'submitted' => 0, 'completed' => 0, 'archived' => 0];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $counts[(string) $row['status']] = (int) $row['n'];
        }

        return $counts;
    }

    /** Is this student enrolled in the class for that year? */
    public function studentInClass(int $studentId, int $classId, int $yearId): bool
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM student_enrollments
             WHERE student_id = :s AND class_id = :c AND academic_year_id = :y
               AND status IN ('active', 'repeated')"
        );
        $stmt->execute(['s' => $studentId, 'c' => $classId, 'y' => $yearId]);

        return (int) $stmt->fetchColumn() > 0;
    }
}
