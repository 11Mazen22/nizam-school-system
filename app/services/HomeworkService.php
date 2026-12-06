<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\ClassRepository;
use App\Repositories\EnrollmentRepository;
use App\Repositories\HomeworkRepository;
use App\Repositories\SubjectRepository;
use App\Repositories\TeacherAssignmentRepository;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

/**
 * Nizam -- homework service.
 *
 * The single authority on what a valid homework is, when it may be reviewed,
 * and what a per-student result may contain. The controller translates the
 * ERR_* codes; no view computes a completion percentage or an average.
 *
 * Homework is deliberately not an assessment: completion is not a mark, and a
 * homework result never feeds a subject grade. That separation is the point.
 */
final class HomeworkService
{
    public const TYPES = ['written', 'worksheet', 'reading', 'research', 'practice', 'practical', 'project'];
    public const REVIEW_STATUSES = ['pending', 'submitted', 'late', 'missing', 'excused'];
    public const FILTER_STATUSES = ['draft', 'published', 'closed'];

    /** Two or more pieces due the same day for one class is a collision. */
    public const WORKLOAD_CLUSTER_DAY = 2;

    /** Five or more pieces due in one ISO week for one class is a heavy week. */
    public const WORKLOAD_HEAVY_WEEK = 5;

    public const ERR_CLASS = 'class';
    public const ERR_SUBJECT = 'subject';
    public const ERR_TITLE = 'title';
    public const ERR_TYPE = 'type';
    public const ERR_DATE = 'date';
    public const ERR_ORDER = 'order';
    public const ERR_MAX_SCORE = 'max_score';
    public const ERR_DUPLICATE = 'duplicate';
    public const ERR_NOT_FOUND = 'not_found';
    public const ERR_STATE = 'state';
    public const ERR_STUDENT = 'student';
    public const ERR_STATUS = 'status';
    public const ERR_SCORE_RANGE = 'score_range';
    public const ERR_SUBMISSION_CLOSED = 'submission_closed';
    public const ERR_SUBMISSION_LOCKED = 'submission_locked';
    public const ERR_SUBMISSION_EMPTY = 'submission_empty';

    private HomeworkRepository $repository;
    private ClassRepository $classes;
    private SubjectRepository $subjects;
    private EnrollmentRepository $enrollments;
    private TeacherAssignmentRepository $assignments;

    public function __construct(
        ?HomeworkRepository $repository = null,
        ?ClassRepository $classes = null,
        ?SubjectRepository $subjects = null,
        ?EnrollmentRepository $enrollments = null,
        ?TeacherAssignmentRepository $assignments = null
    ) {
        $this->repository = $repository ?? new HomeworkRepository();
        $this->classes = $classes ?? new ClassRepository();
        $this->subjects = $subjects ?? new SubjectRepository();
        $this->enrollments = $enrollments ?? new EnrollmentRepository();
        $this->assignments = $assignments ?? new TeacherAssignmentRepository();
    }

    /** @return list<array<string,mixed>> */
    public function listForYear(int $yearId, ?int $classId = null, ?int $subjectId = null, ?string $status = null): array
    {
        return $this->repository->allForYear($yearId, $classId, $subjectId, $status);
    }

    /** @return list<array<string,mixed>> */
    public function classesForYear(int $yearId): array
    {
        return array_values(array_filter(
            $this->classes->allForYear($yearId),
            static fn (array $class): bool => (int) ($class['is_active'] ?? 1) === 1
        ));
    }

    /** @return array<int, array<string,mixed>> */
    public function subjects(bool $activeOnly = true): array
    {
        return $this->subjects->all($activeOnly);
    }

    /**
     * Create a homework as a draft. Publishing is a separate, explicit act so
     * a half-written assignment is never visible to a class.
     */
    public function create(int $yearId, array $input, ?int $userId): int
    {
        $classId = (int) ($input['class_id'] ?? 0);
        $class = $classId > 0 ? $this->classes->find($classId) : null;
        if ($class === null || (int) $class['academic_year_id'] !== $yearId) {
            throw new RuntimeException(self::ERR_CLASS);
        }

        $subjectId = (int) ($input['subject_id'] ?? 0);
        if ($subjectId <= 0 || $this->subjects->find($subjectId) === null) {
            throw new RuntimeException(self::ERR_SUBJECT);
        }

        $title = trim((string) ($input['title'] ?? ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 160) {
            throw new RuntimeException(self::ERR_TITLE);
        }

        $type = (string) ($input['homework_type'] ?? 'written');
        if (!in_array($type, self::TYPES, true)) {
            throw new RuntimeException(self::ERR_TYPE);
        }

        $assignedOn = $this->date($input['assigned_on'] ?? '');
        $dueOn = $this->date($input['due_on'] ?? '');
        if ($assignedOn === null || $dueOn === null) {
            throw new RuntimeException(self::ERR_DATE);
        }
        if ($dueOn < $assignedOn) {
            throw new RuntimeException(self::ERR_ORDER);
        }

        $maxScore = null;
        $rawMax = trim((string) ($input['max_score'] ?? ''));
        if ($rawMax !== '') {
            if (!is_numeric($rawMax)) {
                throw new RuntimeException(self::ERR_MAX_SCORE);
            }
            $value = round((float) $rawMax, 2);
            if ($value <= 0 || $value > 1000) {
                throw new RuntimeException(self::ERR_MAX_SCORE);
            }
            $maxScore = $value;
        }

        $termId = (int) ($input['term_id'] ?? 0) ?: null;
        $data = [
            'title' => $title,
            'instructions' => $this->text($input['instructions'] ?? '', 4000),
            'learning_outcomes' => $this->text($input['learning_outcomes'] ?? '', 2000),
            'homework_type' => $type,
            'assigned_on' => $assignedOn,
            'due_on' => $dueOn,
            'max_score' => $maxScore,
        ];

        try {
            $id = $this->repository->create(
                $yearId,
                $termId,
                $classId,
                $subjectId,
                $this->teacherFor($classId, $subjectId, $yearId),
                $data,
                $userId
            );
        } catch (PDOException $e) {
            // Duplicate slot: same class, subject, due date and title.
            if (str_contains($e->getMessage(), 'uq_homework_slot')) {
                throw new RuntimeException(self::ERR_DUPLICATE);
            }
            throw $e;
        }

        ActivityLogger::log('homework.create', 'homework_assignments', $id, sprintf(
            'Homework created for %s / %s, due %s',
            (string) $class['name'],
            $title,
            $dueOn
        ), [
            'class' => $classId,
            'subject' => $subjectId,
            'type' => $type,
            'due_on' => $dueOn,
            'max_score' => $maxScore,
        ]);

        return $id;
    }

    /** Draft -> published. An already published or closed homework is refused. */
    public function publish(int $id): void
    {
        $homework = $this->require($id);
        if ((string) $homework['status'] !== 'draft') {
            throw new RuntimeException(self::ERR_STATE);
        }

        $this->repository->setStatus($id, 'published');
        ActivityLogger::log('homework.publish', 'homework_assignments', $id, sprintf(
            'Homework published for %s: %s',
            (string) $homework['class_name'],
            (string) $homework['title']
        ), ['from' => 'draft', 'to' => 'published']);
    }

    /** Published or draft -> closed. Closing keeps every recorded review. */
    public function close(int $id): void
    {
        $homework = $this->require($id);
        $from = (string) $homework['status'];
        if ($from === 'closed') {
            throw new RuntimeException(self::ERR_STATE);
        }

        $this->repository->setStatus($id, 'closed');
        ActivityLogger::log('homework.close', 'homework_assignments', $id, sprintf(
            'Homework closed for %s: %s',
            (string) $homework['class_name'],
            (string) $homework['title']
        ), ['from' => $from, 'to' => 'closed']);
    }

    /**
     * The review sheet: the real class roster, each student's recorded state
     * merged in, plus service-computed totals. A student who was enrolled when
     * the homework was set and left afterwards is still shown, because their
     * recorded work must not silently disappear.
     *
     * @return array{assignment:array<string,mixed>,rows:list<array<string,mixed>>,summary:array<string,mixed>,recording:bool}
     */
    public function sheet(int $id): array
    {
        $homework = $this->require($id);
        $yearId = (int) $homework['academic_year_id'];
        $classId = (int) $homework['class_id'];
        $maxScore = $homework['max_score'] === null ? null : (float) $homework['max_score'];

        $roster = $this->enrollments->studentsForClass($classId, $yearId);
        $recorded = $this->repository->submissionsFor($id);

        $seen = [];
        $rows = [];
        foreach ($roster as $student) {
            $studentId = (int) $student['id'];
            $seen[$studentId] = true;
            $rows[] = $this->row($studentId, (string) $student['full_name'], (string) $student['student_code'], $recorded[$studentId] ?? null, $maxScore);
        }

        // Recorded reviews for students no longer on the active roster.
        foreach ($recorded as $studentId => $existing) {
            if (isset($seen[$studentId])) {
                continue;
            }
            $rows[] = $this->row($studentId, (string) ($existing['student_name'] ?? '#' . $studentId), '', $existing, $maxScore);
        }

        usort($rows, static fn (array $a, array $b): int => strcmp((string) $a['full_name'], (string) $b['full_name']));

        return [
            'assignment' => $homework,
            'rows' => $rows,
            'summary' => $this->summarise($rows),
            'recording' => (string) $homework['status'] !== 'draft',
            'attachments' => $this->repository->attachmentsFor($id),
        ];
    }

    /**
     * Attach one evidence file to a homework.
     *
     * The file's metadata is produced by UploadService, so this method never
     * sees -- and never trusts -- a browser-supplied name or MIME type. A
     * student id, when given, must be on the class roster: evidence filed
     * against a child who is not in the class would attach to the wrong paper.
     *
     * @param array{original_name:string,stored_name:string,mime_type:string,size_bytes:int,checksum_sha256:string} $stored
     * @return bool true when a new file was stored, false when it was already there
     * @throws RuntimeException 'not_found'|'student'
     */
    public function attach(int $id, array $stored, ?int $studentId, ?string $note, ?int $userId): bool
    {
        $homework = $this->require($id);
        $yearId = (int) $homework['academic_year_id'];

        if ($studentId !== null) {
            $roster = $this->enrollments->studentsForClass((int) $homework['class_id'], $yearId);
            $member = false;
            foreach ($roster as $student) {
                if ((int) $student['id'] === $studentId) {
                    $member = true;
                    break;
                }
            }
            if (!$member) {
                throw new RuntimeException(self::ERR_STUDENT);
            }
        }

        $created = $this->repository->addAttachment([
            'assignment' => $id,
            'student' => $studentId,
            'original' => mb_substr($stored['original_name'], 0, 200),
            'stored' => $stored['stored_name'],
            'mime' => $stored['mime_type'],
            'size' => $stored['size_bytes'],
            'checksum' => $stored['checksum_sha256'],
            'note' => $note === null || $note === '' ? null : mb_substr($note, 0, 255),
            'user' => $userId,
        ]);

        if ($created !== null) {
            ActivityLogger::log('homework.attachment', 'homework_assignments', $id, 'Homework evidence uploaded', [
                'file' => $stored['original_name'],
                'student' => $studentId,
            ]);
        }

        return $created !== null;
    }

    /** @return array<string,mixed>|null */
    public function findAttachment(int $attachmentId): ?array
    {
        return $this->repository->findAttachment($attachmentId);
    }

    /**
     * Evidence files for an assignment, optionally only one learner's own.
     *
     * @return list<array<string,mixed>>
     */
    public function attachmentsFor(int $assignmentId, ?int $studentId = null): array
    {
        return $this->repository->attachmentsFor($assignmentId, $studentId);
    }

    /**
     * A learner hands in their own work: an optional file and/or note, plus the
     * submission status the school's own dates imply.
     *
     * Authorisation is membership of the assignment's class roster, checked
     * here rather than trusted from the caller. The learner may not overwrite a
     * teacher's decision ('missing'/'excused') and may not write a score or
     * feedback: those belong to saveReview(). A submission with neither a file
     * nor a note is refused instead of recording an empty hand-in.
     *
     * @param array{stored_name:string,original_name:string,mime_type:string,size_bytes:int,checksum_sha256:string}|null $stored
     * @return array{status:string,late:bool,attachment:bool}
     */
    public function submitByStudent(int $assignmentId, int $studentId, ?array $stored, ?string $note, ?int $userId): array
    {
        $homework = $this->require($assignmentId);
        if ($studentId <= 0) {
            throw new RuntimeException(self::ERR_STUDENT);
        }
        if ((string) $homework['status'] !== 'published') {
            throw new RuntimeException(self::ERR_SUBMISSION_CLOSED);
        }

        $yearId = (int) $homework['academic_year_id'];
        $member = false;
        foreach ($this->enrollments->studentsForClass((int) $homework['class_id'], $yearId) as $student) {
            if ((int) $student['id'] === $studentId) {
                $member = true;
                break;
            }
        }
        if (!$member) {
            throw new RuntimeException(self::ERR_STUDENT);
        }

        $note = $note === null ? null : trim($note);
        $note = $note === '' ? null : mb_substr($note, 0, 255);
        if ($stored === null && $note === null) {
            throw new RuntimeException(self::ERR_SUBMISSION_EMPTY);
        }

        $existing = $this->repository->submissionFor($assignmentId, $studentId);
        if ($existing !== null && in_array((string) $existing['status'], ['missing', 'excused'], true)) {
            throw new RuntimeException(self::ERR_SUBMISSION_LOCKED);
        }

        $today = date('Y-m-d');
        $late = (string) $homework['due_on'] < $today;
        $status = $late ? 'late' : 'submitted';

        DbTransaction::run(function () use ($assignmentId, $studentId, $stored, $note, $userId, $status, $today): void {
            $this->repository->markSubmitted($assignmentId, $studentId, $status, $today);
            if ($stored !== null) {
                // attach() re-checks the roster and audits the file itself.
                $this->attach($assignmentId, $stored, $studentId, $note, $userId);
            }
        });

        ActivityLogger::log('homework.submitted', 'homework_assignments', $assignmentId, 'Learner submitted homework', [
            'student' => $studentId,
            'status' => $status,
            'file' => $stored['original_name'] ?? null,
        ]);

        return ['status' => $status, 'late' => $late, 'attachment' => $stored !== null];
    }

    public function removeAttachment(int $info, ?int $removedBy = null): void
    {
        $attachment = $this->repository->findAttachment($info);
        if ($attachment === null) {
            return;
        }
        $this->repository->deleteAttachment($info);
        ActivityLogger::log('homework.attachment_removed', 'homework_assignments', (int) $attachment['assignment_id'], 'Homework evidence removed', [
            'file' => $attachment['original_name'],
            'actor' => $removedBy,
        ]);
    }

    /**
     * Record or correct the class review. Only the active roster may be
     * written; a stale browser row for a removed student is refused loudly
     * rather than silently dropped.
     *
     * @param array<string,string> $statuses keyed by student id
     * @param array<string,string> $scores
     * @param array<string,string> $feedback
     * @return array{assignment:array<string,mixed>,rows:list<array<string,mixed>>,summary:array<string,mixed>,recording:bool}
     */
    public function saveReview(int $id, array $statuses, array $scores, array $feedback): array
    {
        $homework = $this->require($id);
        if ((string) $homework['status'] === 'draft') {
            throw new RuntimeException(self::ERR_STATE);
        }

        $yearId = (int) $homework['academic_year_id'];
        $classId = (int) $homework['class_id'];
        $maxScore = $homework['max_score'] === null ? null : (float) $homework['max_score'];

        $allowed = [];
        foreach ($this->enrollments->studentsForClass($classId, $yearId) as $student) {
            $allowed[(int) $student['id']] = (string) $student['full_name'];
        }
        $existing = $this->repository->submissionsFor($id);

        $writes = [];
        $changes = [];
        foreach ($statuses as $studentKey => $rawStatus) {
            $studentId = (int) $studentKey;
            if ($studentId <= 0 || !isset($allowed[$studentId])) {
                throw new RuntimeException(self::ERR_STUDENT);
            }

            $status = trim((string) $rawStatus);
            $score = null;
            $note = null;

            if ($status === '') {
                // Clear the review: back to "not reviewed yet".
            } elseif (!in_array($status, self::REVIEW_STATUSES, true)) {
                throw new RuntimeException(self::ERR_STATUS);
            } else {
                if (in_array($status, ['submitted', 'late'], true) && $maxScore !== null) {
                    $rawScore = trim((string) ($scores[$studentKey] ?? ''));
                    if ($rawScore !== '') {
                        if (!is_numeric($rawScore)) {
                            throw new RuntimeException(self::ERR_SCORE_RANGE);
                        }
                        $value = round((float) $rawScore, 2);
                        if ($value < 0 || $value > $maxScore) {
                            throw new RuntimeException(self::ERR_SCORE_RANGE);
                        }
                        $score = $value;
                    }
                }
                $note = $this->text($feedback[$studentKey] ?? '', 255);
            }

            $writes[] = ['student' => $studentId, 'status' => $status, 'score' => $score, 'feedback' => $note];

            $before = $existing[$studentId] ?? null;
            $from = $before === null ? ['status' => '', 'score' => null, 'feedback' => null] : [
                'status' => (string) $before['status'],
                'score' => $before['score'] === null ? null : (float) $before['score'],
                'feedback' => $before['feedback'] === null ? null : (string) $before['feedback'],
            ];
            $to = ['status' => $status, 'score' => $score, 'feedback' => $note];
            if ($from !== $to) {
                $changes[] = [
                    'student_id' => $studentId,
                    'student' => $allowed[$studentId],
                    'from' => $from,
                    'to' => $to,
                ];
            }
        }

        DbTransaction::run(function () use ($id, $writes): void {
            foreach ($writes as $write) {
                if ($write['status'] === '') {
                    $this->repository->deleteSubmission($id, $write['student']);
                    continue;
                }
                $this->repository->upsertSubmission($id, $write['student'], $write['status'], $write['score'], $write['feedback']);
            }
        });

        if ($changes !== []) {
            ActivityLogger::log('homework.review', 'homework_assignments', $id, sprintf(
                'Homework review changed for %s: %s (%d students)',
                (string) $homework['class_name'],
                (string) $homework['title'],
                count($changes)
            ), ['changes' => $changes]);
        }

        return $this->sheet($id);
    }

    /**
     * Totals for a review sheet. One definition, used by the screen, the list
     * and the tests: completion counts reviewed rows, never calendar days.
     *
     * @param list<array<string,mixed>> $rows
     * @return array<string,mixed>
     */
    public function summarise(array $rows): array
    {
        $summary = [
            'roster' => count($rows),
            'pending' => 0,
            'submitted' => 0,
            'late' => 0,
            'missing' => 0,
            'excused' => 0,
            'reviewed' => 0,
            'scored' => 0,
            'completion' => null,
            'average_percent' => null,
        ];

        $percentTotal = 0.0;
        foreach ($rows as $row) {
            $status = (string) $row['status'];
            if ($status !== '' && isset($summary[$status])) {
                $summary[$status]++;
            }
            if ($status !== '' && $status !== 'pending') {
                $summary['reviewed']++;
            }
            if ($row['percent'] !== null) {
                $summary['scored']++;
                $percentTotal += (float) $row['percent'];
            }
        }

        if ($summary['roster'] > 0) {
            $summary['completion'] = (int) round(($summary['reviewed'] / $summary['roster']) * 100);
        }
        if ($summary['scored'] > 0) {
            $summary['average_percent'] = round($percentTotal / $summary['scored'], 1);
        }

        return $summary;
    }

    /**
     * One student's homework picture for a year: what their class was set, and
     * what they themselves submitted. Counts are computed here, never in the
     * profile template.
     *
     * @return array{rows:list<array<string,mixed>>,summary:array<string,mixed>}
     */
    public function forStudent(int $studentId, int $yearId): array
    {
        $rows = $this->repository->forStudent($studentId, $yearId);
        $summary = [
            'assigned' => count($rows),
            'submitted' => 0,
            'late' => 0,
            'missing' => 0,
            'excused' => 0,
            'pending' => 0,
            'reviewed' => 0,
            'completion' => null,
        ];

        foreach ($rows as $row) {
            $status = (string) ($row['review_status'] ?? 'pending');
            if ($status === '') {
                $status = 'pending';
            }
            if (!isset($summary[$status])) {
                continue;
            }
            $summary[$status]++;
            if ($status !== 'pending') {
                $summary['reviewed']++;
            }
        }

        if ($summary['assigned'] > 0) {
            $summary['completion'] = (int) round(($summary['reviewed'] / $summary['assigned']) * 100);
        }

        return ['rows' => $rows, 'summary' => $summary];
    }

    /**
     * Homework that is past its due date, published, and still not fully
     * reviewed. This is the one condition that genuinely needs a teacher's
     * attention: the work was set, the date has passed, and somebody's outcome
     * is still unrecorded. Overdue-and-complete is not an alert.
     *
     * @return list<array<string,mixed>>
     */
    public function attention(int $yearId, int $limit = 5): array
    {
        $today = date('Y-m-d');
        $rows = [];
        foreach ($this->repository->allForYear($yearId) as $record) {
            if ((string) $record['status'] !== 'published' || (string) $record['due_on'] >= $today) {
                continue;
            }
            $expected = (int) $record['expected_count'];
            $entered = (int) $record['entered_count'];
            if ($expected === 0 || $entered >= $expected) {
                continue;
            }
            $record['unreviewed'] = $expected - $entered;
            $record['days_overdue'] = (int) (new DateTimeImmutable((string) $record['due_on']))
                ->diff(new DateTimeImmutable('today'))->days;
            $rows[] = $record;
        }

        usort($rows, static fn (array $a, array $b): int => $b['days_overdue'] <=> $a['days_overdue']);

        return array_slice($rows, 0, max(1, $limit));
    }

    /**
     * One teacher's review queue: homework this teacher owns, already set to
     * the class, whose outcome is still incomplete. The web portal shows only
     * the overdue slice (`$overdueOnly`), while the mobile product needs the
     * whole queue a teacher is expected to work through; both read this one
     * query so the counts cannot disagree.
     *
     * @return list<array<string,mixed>>
     */
    public function reviewQueue(int $teacherId, int $yearId, bool $overdueOnly = false, ?string $today = null): array
    {
        $today = $today ?? date('Y-m-d');
        $overdue = $overdueOnly ? ' AND ha.due_on < :today' : '';

        // PostgreSQL resolves aliases in ORDER BY, not in HAVING, so the
        // computed counts are filtered by an outer query. MySQL accepts the
        // HAVING form and would hide this from the MySQL suite.
        $stmt = Database::connection()->prepare(
            "SELECT * FROM (
                 SELECT ha.id, ha.title, ha.due_on, ha.status, ha.class_id, ha.teacher_id, c.name AS class_name,
                        (SELECT COUNT(*) FROM student_enrollments se
                          WHERE se.class_id = ha.class_id AND se.academic_year_id = ha.academic_year_id
                            AND se.status IN ('active', 'repeated')) AS expected,
                        (SELECT COUNT(*) FROM homework_submissions hs
                          WHERE hs.assignment_id = ha.id AND hs.status <> 'pending') AS entered
                 FROM homework_assignments ha
                 JOIN classes c ON c.id = ha.class_id
                 WHERE ha.academic_year_id = :year AND ha.teacher_id = :teacher
                   AND ha.status = 'published'{$overdue}
             ) AS queue
             WHERE queue.expected > 0 AND queue.entered < queue.expected
             ORDER BY queue.due_on ASC
             LIMIT 25"
        );
        $params = ['year' => $yearId, 'teacher' => $teacherId];
        if ($overdueOnly) {
            $params['today'] = $today;
        }
        $stmt->execute($params);

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $row['unreviewed'] = max(0, (int) $row['expected'] - (int) $row['entered']);
            $row['days_overdue'] = (int) (new DateTimeImmutable((string) $row['due_on']))
                ->diff(new DateTimeImmutable($today))->days;
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Measurable workload: where homework piles up, not an opinion about it.
     *
     * Window: homework of this academic year whose due date falls in the last
     * `$weeks` weeks. Drafts are excluded -- unpublished work is not the class's
     * workload. Two thresholds, deliberately simple and stated on screen:
     *
     *  - a COLLISION is two or more pieces due the same day for the same class;
     *  - a HEAVY WEEK is WORKLOAD_HEAVY_WEEK or more pieces due in one ISO week
     *    for the same class.
     *
     * Both are counts of the school's own records, so a teacher or coordinator
     * can check them by hand against the timetable.
     *
     * @return list<array<string,mixed>>
     */
    public function workload(int $yearId, int $weeks = 6): array
    {
        $weeks = max(1, min(26, $weeks));
        $from = date('Y-m-d', strtotime('-' . $weeks . ' weeks'));
        $until = date('Y-m-d');

        $classes = [];
        foreach ($this->repository->allForYear($yearId) as $record) {
            $due = (string) $record['due_on'];
            if ((string) $record['status'] === 'draft' || $due < $from || $due > $until) {
                continue;
            }
            $classId = (int) $record['class_id'];
            if (!isset($classes[$classId])) {
                $classes[$classId] = [
                    'class_id' => $classId,
                    'class_name' => (string) $record['class_name'],
                    'grade_name_en' => (string) ($record['grade_name_en'] ?? ''),
                    'grade_name_ar' => (string) ($record['grade_name_ar'] ?? ''),
                    'total' => 0,
                    'days' => [],
                    'weeks' => [],
                ];
            }
            $classes[$classId]['total']++;
            $classes[$classId]['days'][$due] = ($classes[$classId]['days'][$due] ?? 0) + 1;
            $isoWeek = date('o-\\WW', strtotime($due));
            $classes[$classId]['weeks'][$isoWeek] = ($classes[$classId]['weeks'][$isoWeek] ?? 0) + 1;
        }

        $rows = [];
        foreach ($classes as $row) {
            $collisions = [];
            foreach ($row['days'] as $day => $count) {
                if ($count >= self::WORKLOAD_CLUSTER_DAY) {
                    $collisions[$day] = $count;
                }
            }
            ksort($collisions);

            $heavy = [];
            foreach ($row['weeks'] as $week => $count) {
                if ($count >= self::WORKLOAD_HEAVY_WEEK) {
                    $heavy[$week] = $count;
                }
            }

            $flags = [];
            if ($collisions !== []) {
                $flags[] = 'collision';
            }
            if ($heavy !== []) {
                $flags[] = 'heavy_week';
            }

            $rows[] = [
                'class_id' => $row['class_id'],
                'class_name' => $row['class_name'],
                'grade_name_en' => $row['grade_name_en'],
                'grade_name_ar' => $row['grade_name_ar'],
                'total' => $row['total'],
                'per_week' => round($row['total'] / $weeks, 1),
                'collision_days' => $collisions,
                'heavy_weeks' => $heavy,
                'worst_day' => $collisions === [] ? null : array_key_first($collisions),
                'worst_day_count' => $collisions === [] ? 0 : (int) reset($collisions),
                'flags' => $flags,
                'needs_attention' => $flags !== [],
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            return [$b['needs_attention'], $b['total']] <=> [$a['needs_attention'], $a['total']];
        });

        return $rows;
    }

    /** Only the classes that cross a threshold, for the attention panel. */
    public function workloadConcerns(int $yearId, int $weeks = 6): array
    {
        return array_values(array_filter($this->workload($yearId, $weeks), static fn (array $row): bool => $row['needs_attention']));
    }

    public function find(int $id): ?array
    {
        return $this->repository->find($id);
    }

    /** @return array<string,mixed> */
    private function require(int $id): array
    {
        $homework = $this->repository->find($id);
        if ($homework === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }

        return $homework;
    }

    /** @return array<string,mixed> */
    private function row(int $studentId, string $name, string $code, ?array $existing, ?float $maxScore): array
    {
        $status = $existing === null ? 'pending' : (string) $existing['status'];
        $score = $existing === null || $existing['score'] === null ? null : (float) $existing['score'];

        return [
            'student_id' => $studentId,
            'full_name' => $name,
            'student_code' => $code,
            'status' => $status,
            'recorded' => $existing !== null,
            'score' => $score,
            'feedback' => $existing === null || $existing['feedback'] === null ? '' : (string) $existing['feedback'],
            'percent' => ($score !== null && $maxScore !== null && $maxScore > 0)
                ? round(($score / $maxScore) * 100, 1)
                : null,
        ];
    }

    private function teacherFor(int $classId, int $subjectId, int $yearId): ?int
    {
        foreach ($this->assignments->forClass($classId, $yearId) as $assignment) {
            if ((int) $assignment['subject_id'] === $subjectId) {
                return (int) $assignment['teacher_id'];
            }
        }

        return null;
    }

    private function date(mixed $raw): ?string
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return ($date !== false && $date->format('Y-m-d') === $value) ? $value : null;
    }

    private function text(mixed $raw, int $limit): ?string
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $limit);
    }
}
