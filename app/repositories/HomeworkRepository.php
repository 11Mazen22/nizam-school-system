<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Nizam -- homework persistence.
 *
 * Only homework tables are touched here. Reference data (classes, subjects,
 * rosters) comes from the repositories that already own it, so this class
 * cannot become a second, subtly different source of truth.
 */
final class HomeworkRepository
{
    private const SELECT = "SELECT h.*, s.code AS subject_code, s.name_en AS subject_en, s.name_ar AS subject_ar,
                c.name AS class_name, g.name_en AS grade_name_en, g.name_ar AS grade_name_ar,
                g.id AS grade_id, t.full_name AS teacher_name,
                (SELECT COUNT(*) FROM homework_submissions hs
                  WHERE hs.assignment_id = h.id AND hs.status <> 'pending') AS entered_count,
                (SELECT COUNT(*) FROM student_enrollments e
                  WHERE e.class_id = h.class_id AND e.academic_year_id = h.academic_year_id
                    AND e.status IN ('active', 'repeated')) AS expected_count
         FROM homework_assignments h
         JOIN subjects s ON s.id = h.subject_id
         JOIN classes c ON c.id = h.class_id
         JOIN grades g ON g.id = c.grade_id
         LEFT JOIN teachers t ON t.id = h.teacher_id";

    /**
     * @return list<array<string,mixed>>
     */
    public function allForYear(int $yearId, ?int $classId = null, ?int $subjectId = null, ?string $status = null): array
    {
        $sql = self::SELECT . ' WHERE h.academic_year_id = :year';
        $params = ['year' => $yearId];

        if ($classId !== null) {
            $sql .= ' AND h.class_id = :class';
            $params['class'] = $classId;
        }
        if ($subjectId !== null) {
            $sql .= ' AND h.subject_id = :subject';
            $params['subject'] = $subjectId;
        }
        if ($status !== null) {
            $sql .= ' AND h.status = :status';
            $params['status'] = $status;
        }

        $sql .= ' ORDER BY h.due_on DESC, h.id DESC LIMIT 300';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT h.*, s.code AS subject_code, s.name_en AS subject_en, s.name_ar AS subject_ar,
                    c.name AS class_name, g.name_en AS grade_name_en, g.name_ar AS grade_name_ar,
                    g.id AS grade_id, t.full_name AS teacher_name, ay.label AS year_label,
                    at.name_en AS term_en, at.name_ar AS term_ar,
                    (SELECT COUNT(*) FROM homework_submissions hs
                      WHERE hs.assignment_id = h.id AND hs.status <> 'pending') AS entered_count,
                    (SELECT COUNT(*) FROM student_enrollments e
                      WHERE e.class_id = h.class_id AND e.academic_year_id = h.academic_year_id
                        AND e.status IN ('active', 'repeated')) AS expected_count
             FROM homework_assignments h
             JOIN subjects s ON s.id = h.subject_id
             JOIN classes c ON c.id = h.class_id
             JOIN grades g ON g.id = c.grade_id
             JOIN academic_years ay ON ay.id = h.academic_year_id
             LEFT JOIN academic_terms at ON at.id = h.term_id
             LEFT JOIN teachers t ON t.id = h.teacher_id
             WHERE h.id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function create(int $yearId, ?int $termId, int $classId, int $subjectId, ?int $teacherId, array $data, ?int $userId): int
    {
        // Database::insert, not lastInsertId(): the PostgreSQL sync_capture
        // trigger on homework_assignments corrupts the session's lastval().
        return Database::insert(
            Database::connection(),
            "INSERT INTO homework_assignments
                (academic_year_id, term_id, class_id, subject_id, teacher_id, title, instructions,
                 learning_outcomes, homework_type, assigned_on, due_on, status, max_score, created_by)
             VALUES
                (:year, :term, :class, :subject, :teacher, :title, :instructions,
                 :outcomes, :type, :assigned, :due, 'draft', :max_score, :created_by)",
            [
                'year' => $yearId,
                'term' => $termId,
                'class' => $classId,
                'subject' => $subjectId,
                'teacher' => $teacherId,
                'title' => $data['title'],
                'instructions' => $data['instructions'],
                'outcomes' => $data['learning_outcomes'],
                'type' => $data['homework_type'],
                'assigned' => $data['assigned_on'],
                'due' => $data['due_on'],
                'max_score' => $data['max_score'],
                'created_by' => $userId,
            ]
        );
    }

    public function setStatus(int $id, string $status): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE homework_assignments SET status = :status WHERE id = :id'
        );
        $stmt->execute(['status' => $status, 'id' => $id]);
    }

    /** @return array<int, array<string,mixed>> keyed by student id */
    public function submissionsFor(int $assignmentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT hs.*, s.full_name AS student_name
             FROM homework_submissions hs
             JOIN students s ON s.id = hs.student_id
             WHERE hs.assignment_id = :id'
        );
        $stmt->execute(['id' => $assignmentId]);

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[(int) $row['student_id']] = $row;
        }

        return $rows;
    }

    public function upsertSubmission(int $assignmentId, int $studentId, string $status, ?float $score, ?string $feedback): void
    {
        $pdo = Database::connection();
        $isPgsql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';

        // MySQL ON DUPLICATE KEY, Postgres ON CONFLICT -- same contract.
        $stmt = $pdo->prepare(
            $isPgsql
                ? "INSERT INTO homework_submissions (assignment_id, student_id, status, score, feedback)
                   VALUES (:assignment, :student, :status, :score, :feedback)
                   ON CONFLICT (assignment_id, student_id) DO UPDATE
                     SET status = EXCLUDED.status, score = EXCLUDED.score, feedback = EXCLUDED.feedback"
                : "INSERT INTO homework_submissions (assignment_id, student_id, status, score, feedback)
                   VALUES (:assignment, :student, :status, :score, :feedback)
                   ON DUPLICATE KEY UPDATE
                     status = VALUES(status), score = VALUES(score), feedback = VALUES(feedback)"
        );
        $stmt->execute([
            'assignment' => $assignmentId,
            'student' => $studentId,
            'status' => $status,
            'score' => $score,
            'feedback' => $feedback,
        ]);
    }

    /**
     * One learner's outcome row, or null when the teacher has not recorded one.
     *
     * @return array<string,mixed>|null
     */
    public function submissionFor(int $assignmentId, int $studentId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, assignment_id, student_id, status, score, feedback, submitted_on
               FROM homework_submissions
              WHERE assignment_id = :assignment AND student_id = :student
              LIMIT 1'
        );
        $stmt->execute(['assignment' => $assignmentId, 'student' => $studentId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Record that the learner handed work in. Deliberately narrower than
     * upsertSubmission(): a learner may change only the status and the
     * submission date, never a score or a teacher's feedback.
     */
    public function markSubmitted(int $assignmentId, int $studentId, string $status, string $submittedOn): void
    {
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
                ? "INSERT INTO homework_submissions (assignment_id, student_id, status, submitted_on)
                   VALUES (:assignment, :student, :status, :submitted)
                   ON CONFLICT (assignment_id, student_id) DO UPDATE
                     SET status = EXCLUDED.status,
                         submitted_on = EXCLUDED.submitted_on,
                         updated_at = CURRENT_TIMESTAMP"
                : "INSERT INTO homework_submissions (assignment_id, student_id, status, submitted_on)
                   VALUES (:assignment, :student, :status, :submitted)
                   ON DUPLICATE KEY UPDATE
                     status = VALUES(status),
                     submitted_on = VALUES(submitted_on)"
        );
        $stmt->execute([
            'assignment' => $assignmentId,
            'student' => $studentId,
            'status' => $status,
            'submitted' => $submittedOn,
        ]);
    }

    public function deleteSubmission(int $assignmentId, int $studentId): void
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM homework_submissions WHERE assignment_id = :assignment AND student_id = :student'
        );
        $stmt->execute(['assignment' => $assignmentId, 'student' => $studentId]);
    }

    /**
     * Everything set for one student's class this year, with that student's own
     * review merged in. A homework the class was given appears even when this
     * student has no row yet, because "not reviewed" is the honest state.
     *
     * @return list<array<string,mixed>>
     */
    public function forStudent(int $studentId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT h.id, h.title, h.homework_type, h.assigned_on, h.due_on, h.max_score,
                    h.status AS homework_status,
                    s.name_en AS subject_en, s.name_ar AS subject_ar,
                    c.name AS class_name,
                    hs.status AS review_status, hs.score, hs.feedback
             FROM homework_assignments h
             JOIN subjects s ON s.id = h.subject_id
             JOIN classes c ON c.id = h.class_id
             JOIN student_enrollments e
               ON e.class_id = h.class_id AND e.academic_year_id = h.academic_year_id
              AND e.student_id = :student AND e.status IN ('active', 'repeated')
             LEFT JOIN homework_submissions hs
               ON hs.assignment_id = h.id AND hs.student_id = :studentReview
             WHERE h.academic_year_id = :year AND h.status <> 'draft'
             ORDER BY h.due_on DESC, h.id DESC
             LIMIT 20"
        );
        $stmt->execute(['student' => $studentId, 'studentReview' => $studentId, 'year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Pending work per learner in one statement, for the guardian projection.
     *
     * Pending means no submission row yet, or the teacher's 'pending' / 'missing'
     * verdict. A submitted, late or excused row is no longer the family's task.
     * Only published homework already set counts; a draft or a future
     * assignment is not something a family can act on.
     *
     * @param list<int> $studentIds
     * @return array<int, array{pending:int, earliest_due:?string}>
     */
    public function pendingForStudents(array $studentIds, int $yearId, ?string $asOf = null): array
    {
        $studentIds = array_values(array_unique(array_filter(
            array_map('intval', $studentIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($studentIds === []) {
            return [];
        }

        $placeholders = implode(',', array_map(
            static fn (int $i): string => ':sid' . $i,
            array_keys($studentIds)
        ));
        $sql = "SELECT e.student_id, COUNT(*) AS pending, MIN(h.due_on) AS earliest_due
                  FROM homework_assignments h
                  JOIN student_enrollments e
                    ON e.class_id = h.class_id
                   AND e.academic_year_id = h.academic_year_id
                   AND e.status IN ('active', 'repeated')
                   AND e.student_id IN ({$placeholders})
                  LEFT JOIN homework_submissions hs
                    ON hs.assignment_id = h.id AND hs.student_id = e.student_id
                 WHERE h.academic_year_id = :year
                   AND h.status = 'published'
                   AND h.assigned_on <= :asof
                   AND (hs.id IS NULL OR hs.status IN ('pending', 'missing'))
                 GROUP BY e.student_id";

        $params = ['year' => $yearId, 'asof' => $asOf ?? date('Y-m-d')];
        foreach ($studentIds as $i => $id) {
            $params['sid' . $i] = $id;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(int) $row['student_id']] = [
                'pending' => (int) $row['pending'],
                'earliest_due' => $row['earliest_due'] === null ? null : (string) $row['earliest_due'],
            ];
        }

        return $counts;
    }

    /** Alias kept for the controller's flash counts. */
    public function countForYear(int $yearId, ?int $classId = null): int
    {
        $sql = 'SELECT COUNT(*) FROM homework_assignments WHERE academic_year_id = :year';
        $params = ['year' => $yearId];
        if ($classId !== null) {
            $sql .= ' AND class_id = :class';
            $params['class'] = $classId;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Evidence files for one assignment, optionally narrowed to one student.
     * Unmatched files (student_id NULL) are included when no student is asked
     * for, because the office needs to see the pile it has not sorted yet.
     *
     * @return list<array<string,mixed>>
     */
    public function attachmentsFor(int $assignmentId, ?int $studentId = null): array
    {
        $sql = 'SELECT a.*, s.full_name AS student_name, u.full_name AS uploaded_by_name
                FROM homework_attachments a
                LEFT JOIN students s ON s.id = a.student_id
                LEFT JOIN users u ON u.id = a.uploaded_by
                WHERE a.assignment_id = :assignment';
        $params = ['assignment' => $assignmentId];

        if ($studentId !== null) {
            $sql .= ' AND a.student_id = :student';
            $params['student'] = $studentId;
        }

        $sql .= ' ORDER BY a.created_at DESC, a.id DESC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findAttachment(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM homework_attachments WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Store one evidence file. Returns the new id, or null when the same bytes
     * were already recorded for this assignment and student -- an honest no-op
     * rather than a duplicate row.
     *
     * @param array{assignment:int,student:?int,original:string,stored:string,mime:string,size:int,checksum:string,note:?string,user:?int} $row
     */
    public function addAttachment(array $row): ?int
    {
        $pdo = Database::connection();

        $existing = $pdo->prepare(
            'SELECT id FROM homework_attachments
              WHERE assignment_id = :assignment
                AND checksum_sha256 = :checksum
                AND ((student_id IS NULL AND :studentA IS NULL) OR student_id = :studentB)'
        );
        $existing->execute([
            'assignment' => $row['assignment'],
            'checksum' => $row['checksum'],
            'studentA' => $row['student'],
            'studentB' => $row['student'],
        ]);
        if ($existing->fetchColumn() !== false) {
            return null;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO homework_attachments
                (assignment_id, student_id, original_name, stored_name, mime_type, size_bytes,
                 checksum_sha256, note, uploaded_by)
             VALUES
                (:assignment, :student, :original, :stored, :mime, :size,
                 :checksum, :note, :user)'
        );
        $stmt->execute([
            'assignment' => $row['assignment'],
            'student' => $row['student'],
            'original' => $row['original'],
            'stored' => $row['stored'],
            'mime' => $row['mime'],
            'size' => $row['size'],
            'checksum' => $row['checksum'],
            'note' => $row['note'],
            'user' => $row['user'],
        ]);

        return (int) $pdo->lastInsertId();
    }

    public function deleteAttachment(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM homework_attachments WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }
}
