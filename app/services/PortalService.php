<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\AttendanceRepository;
use App\Repositories\CalendarRepository;
use App\Repositories\NotificationRepository;

/**
 * Portal aggregation.
 *
 * A portal is not a second application: it is one student's (or one teacher's,
 * or one office's) view over the records the academic modules already own.
 * Every number here is produced by the owning service -- homework completion
 * by HomeworkService, classroom feedback by RubricService, support goals by
 * InterventionService -- so a portal can never disagree with the screen it
 * came from.
 *
 * Privacy is decided here, not in a view: a learner or guardian sees the
 * support goal and its target, never the internal concern, owner or follow-up
 * notes. Staff offices that are authorised to hold the confidential record
 * read it from the office that owns it (`InterventionService`), not from the
 * portal projection.
 *
 * Query shape: each section is one aggregate statement, not a query per row.
 * Lists are capped where a full list would be unbounded, and every count is
 * computed by the database -- a workspace must not turn a class roster into a
 * hundred round trips.
 */
final class PortalService
{
    public function __construct(
        private readonly HomeworkService $homework = new HomeworkService(),
        private readonly WeeklyAssessmentService $weekly = new WeeklyAssessmentService(),
        private readonly ProjectService $projects = new ProjectService(),
        private readonly RubricService $rubrics = new RubricService(),
        private readonly InterventionService $interventions = new InterventionService(),
        private readonly AttendanceRepository $attendance = new AttendanceRepository(),
        private readonly AcademicCalculationService $calculator = new AcademicCalculationService(),
        private readonly BaccalaureateReadinessService $readiness = new BaccalaureateReadinessService(),
    ) {
    }

    /**
     * One learner's academic year, as their own portal shows it.
     *
     * @return array<string,mixed>
     */
    public function studentWorkspace(int $studentId, int $yearId): array
    {
        $enrollment = $this->enrollment($studentId, $yearId);
        $attendance = $this->attendance->summaryForStudent($studentId, $yearId);
        $homework = $this->homework->forStudent($studentId, $yearId);
        $weekly = $this->weekly->forStudent($studentId, $yearId);
        $projects = $this->projects->forStudent($studentId, $yearId);
        $rubrics = $this->rubrics->forStudent($studentId, $yearId);
        $exams = $this->publishedExamsForStudent($studentId, $yearId);
        $timetable = $enrollment !== null && $enrollment['class_id'] !== null
            ? $this->timetableForClass((int) $enrollment['class_id'], $yearId)
            : [];

        $support = $this->supportProjection($this->interventions->forStudent($studentId, $yearId)['rows'] ?? []);

        $attendanceTotal = $attendance === null ? 0 : (int) $attendance['total_records'];
        $present = $attendance === null ? 0 : (int) $attendance['present_count'];
        $late = $attendance === null ? 0 : (int) $attendance['late_count'];

        $rate = $attendanceTotal === 0
            ? null
            : round((($present + $late) / $attendanceTotal) * 100, 1);

        return [
            'enrollment' => $enrollment,
            'attendance' => $attendance,
            'attendance_events' => $this->recentAttendanceEvents($studentId, $yearId),
            'attendance_rate' => $rate,
            'homework' => $homework,
            'weekly' => $weekly,
            'projects' => $projects,
            'rubrics' => $rubrics,
            'exams' => $exams,
            'timetable' => $timetable,
            'assessment_schedule' => $enrollment !== null && $enrollment['class_id'] !== null
                ? $this->assessmentSchedule([(int) $enrollment['class_id']], $yearId)
                : [],
            'support_goals' => $support,
            'calendar' => $this->upcomingFor($yearId, $enrollment, $homework['rows'] ?? [], $projects['rows'] ?? [], 'students'),
            'summary' => [
                'attendance_rate' => $rate,
                'homework_completion' => $homework['summary']['completion'] ?? null,
                'homework_pending' => (int) ($homework['summary']['pending'] ?? 0),
                'projects_active' => (int) ($projects['active'] ?? 0),
                'assessments_average' => $weekly['summary']['average_percent'] ?? null,
                'classroom_observations' => (int) ($rubrics['observations'] ?? 0),
                'exam_average' => $this->averagePercentage($exams),
                'exams_published' => count($exams),
            ],
        ];
    }

    /**
     * The learner's own academic life: framework, subject coverage, assessment
     * attempts and eligibility, straight from the Baccalaureate readiness
     * engine rather than recomputed in the portal.
     *
     * Returns null when the learner has no enrollment in the year: the readiness
     * engine requires a class, and "not enrolled" is a fact, not an error.
     *
     * @return array<string,mixed>|null
     */
    public function studentAcademicLife(int $studentId, int $yearId): ?array
    {
        try {
            return $this->readiness->student($studentId, $yearId);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'enrollment_not_found') {
                return null;
            }
            throw $e;
        }
    }

    /**
     * The same workspace for each child of a guardian, keyed by student id.
     * Callers pass only the children the relationship check already approved.
     *
     * @param list<int> $studentIds
     * @return array<int,array<string,mixed>>
     */
    public function childrenWorkspaces(array $studentIds, int $yearId): array
    {
        $result = [];
        foreach ($studentIds as $studentId) {
            $result[(int) $studentId] = $this->studentWorkspace((int) $studentId, $yearId);
        }

        return $result;
    }

    /**
     * A complete child profile for the family portal: the learner's own
     * workspace plus the sections only a guardian relationship can add --
     * billing, recent attendance events, published results, school dates and
     * the messages the school sent to this guardian's account.
     *
     * The guardian projection of a support plan carries the target, status and
     * review date. It deliberately omits the staff concern, the owner and the
     * outcome notes: those belong to the welfare office, not to a portal.
     *
     * @return array<string,mixed>
     */
    public function childProfile(int $studentId, int $yearId, ?int $guardianUserId = null): array
    {
        $workspace = $this->studentWorkspace($studentId, $yearId);
        $invoices = $this->invoicesForStudent($studentId, $yearId);
        $balance = 0.0;
        foreach ($invoices as $invoice) {
            if ((string) $invoice['status'] === 'cancelled') {
                continue;
            }
            $balance += (float) $invoice['total_amount']
                - (float) $invoice['discount_amount']
                - (float) $invoice['paid_amount'];
        }

        $messages = [];
        if ($guardianUserId !== null && $guardianUserId > 0) {
            $messages = (new NotificationRepository())->recent($guardianUserId, 8);
        }

        $enrollment = $workspace['enrollment'];

        return [
            'workspace' => $workspace,
            'summary' => $workspace['summary'],
            'invoices' => $invoices,
            'balance' => round($balance, 2),
            'attendance_events' => $this->recentAttendanceEvents($studentId, $yearId),
            'attendance_history' => $this->attendanceHistory($studentId, $yearId),
            'subject_performance' => $this->subjectPerformance($workspace),
            'announcements' => $this->announcementsForStudent(
                $enrollment !== null && $enrollment['class_id'] !== null ? (int) $enrollment['class_id'] : null
            ),
            'messages' => $messages,
            'calendar' => $this->upcomingFor(
                $yearId,
                $workspace['enrollment'],
                $workspace['homework']['rows'] ?? [],
                $workspace['projects']['rows'] ?? [],
                'families'
            ),
        ];
    }

    /**
     * A teacher's day and open work, limited to their own assignments.
     *
     * Authorisation is the caller's: this method scopes every statement to the
     * teacher id it is given, and the controller proves that id belongs to the
     * signed-in account before calling it.
     *
     * @return array<string,mixed>
     */
    public function teacherWorkspace(int $teacherId, int $yearId): array
    {
        $assignments = $this->teacherAssignments($teacherId, $yearId);
        $classIds = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['class_id'],
            $assignments
        )));

        $learners = $this->learnersByClass($classIds, $yearId);
        $reviewQueue = $this->reviewQueue($teacherId, $yearId);
        $projects = $this->supervisedProjects($teacherId, $yearId);
        $homework = $this->publishedHomeworkForTeacher($teacherId, $yearId);
        $plans = $this->supportProjection($this->interventions->index($yearId, null, null, null));
        if ($classIds !== []) {
            $plans = array_values(array_filter(
                $plans,
                static fn (array $plan): bool => in_array((int) ($plan['class_id'] ?? 0), $classIds, true)
            ));
        } else {
            $plans = [];
        }

        $periods = 0;
        foreach ($assignments as $assignment) {
            $periods += (int) $assignment['weekly_periods'];
        }
        $learnersCount = 0;
        foreach ($learners as $count) {
            $learnersCount += $count;
        }

        return [
            'assignments' => $assignments,
            'class_ids' => $classIds,
            'learners_by_class' => $learners,
            'today_timetable' => $this->todayTimetable($teacherId, $yearId),
            'review_queue' => $reviewQueue,
            'assessments' => $this->assessmentSchedule($classIds, $yearId),
            'homework' => $homework,
            'projects' => $projects,
            'support_plans' => $plans,
            'summary' => [
                'classes' => count($assignments),
                'learners' => $learnersCount,
                'periods_per_week' => $periods,
                'reviews_pending' => count($reviewQueue),
                'projects' => count($projects),
                'support_plans' => count($plans),
            ],
        ];
    }

    /**
     * The last 30 recorded attendance days, present or not, for a chronological
     * strip. The summary counts are the module's; this is only the history the
     * family reads.
     *
     * @return list<array<string,mixed>>
     */
    private function attendanceHistory(int $studentId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT record_date, status
             FROM attendance_records
             WHERE student_id = :student AND academic_year_id = :year
             ORDER BY record_date DESC
             LIMIT 30"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Per-subject performance for the family view, composed from the two
     * records the school already owns: weekly assessment results and published
     * examination scores. Missing data stays missing -- a subject with no
     * recorded result is listed with a null average, never with zero.
     *
     * @param array<string,mixed> $workspace
     * @return list<array<string,mixed>>
     */
    private function subjectPerformance(array $workspace): array
    {
        $subjects = [];

        foreach (($workspace['weekly']['rows'] ?? []) as $row) {
            if ((string) ($row['status'] ?? '') !== 'scored' || ($row['score'] ?? null) === null) {
                continue;
            }
            $max = (float) ($row['max_score'] ?? 0);
            if ($max <= 0) {
                continue;
            }
            $key = (string) ($row['subject_en'] ?? $row['subject_ar'] ?? '');
            if ($key === '') {
                continue;
            }
            $subjects[$key]['name_en'] = (string) ($row['subject_en'] ?? $key);
            $subjects[$key]['name_ar'] = (string) ($row['subject_ar'] ?? $key);
            $subjects[$key]['values'][] = ((float) $row['score'] / $max) * 100;
        }

        foreach (($workspace['exams'] ?? []) as $row) {
            if (($row['percentage'] ?? null) === null) {
                continue;
            }
            $key = (string) ($row['subject_name_en'] ?? $row['subject_name_ar'] ?? '');
            if ($key === '') {
                continue;
            }
            $subjects[$key]['name_en'] = (string) ($row['subject_name_en'] ?? $key);
            $subjects[$key]['name_ar'] = (string) ($row['subject_name_ar'] ?? $key);
            $subjects[$key]['values'][] = (float) $row['percentage'];
        }

        $result = [];
        foreach ($subjects as $subject) {
            $values = $subject['values'];
            $result[] = [
                'name_en' => $subject['name_en'],
                'name_ar' => $subject['name_ar'],
                'average' => round(array_sum($values) / count($values), 1),
                'assessments' => count($values),
                'best' => round(max($values), 1),
                'lowest' => round(min($values), 1),
            ];
        }
        usort($result, static fn (array $a, array $b): int => $a['average'] <=> $b['average']);

        return $result;
    }

    /**
     * Published announcements this family may read: school-wide, guardian
     * audience, or the child's own class. Expired notices are excluded by the
     * database, not by the view.
     *
     * @return list<array<string,mixed>>
     */
    private function announcementsForStudent(?int $classId): array
    {
        $schoolId = \App\Services\TenantContext::schoolId() ?? 1;
        $sql = "SELECT id, title_en, title_ar, body_en, body_ar, priority, publish_at
                FROM announcements
                WHERE school_id = :school AND status = 'published'
                  AND (expires_at IS NULL OR expires_at >= :today)
                  AND (audience IN ('all', 'guardians')";
        $params = ['school' => $schoolId, 'today' => date('Y-m-d')];
        if ($classId !== null) {
            $sql .= ' OR (audience = \'classes\' AND audience_class_id = :class)';
            $params['class'] = $classId;
        }
        $sql .= ")
                ORDER BY CASE priority WHEN 'urgent' THEN 0 WHEN 'important' THEN 1 ELSE 2 END,
                         publish_at DESC, id DESC
                LIMIT 6";

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * The Student Affairs office: the school-wide picture the office acts on.
     *
     * Attendance is reported as bands and raw counts, never as a pass/fail
     * verdict: the school has not adopted an authoritative attendance threshold
     * in this system, so the workspace shows what was recorded and lets the
     * office apply its own policy.
     *
     * Confidential support-plan concerns are included here because this
     * workspace is gated by `welfare.view`/`welfare.manage`; the same rows are
     * never exposed through a learner or guardian portal.
     *
     * @return array<string,mixed>
     */
    public function studentAffairsWorkspace(int $yearId, ?int $classId = null): array
    {
        $classes = $this->classesWithLearners($yearId);
        $attendance = $this->attendanceByClass($yearId);
        $discipline = $this->disciplineRows($yearId, $classId);
        $counts = $this->disciplineCounts($yearId);
        $plans = $this->interventions->index($yearId, null, null, $classId);
        $homework = $this->homeworkCompletionByClass($yearId);

        $openPlans = array_values(array_filter($plans, static fn (array $row): bool => (bool) $row['is_open']));
        $overduePlans = array_values(array_filter($plans, static fn (array $row): bool => (bool) $row['review_overdue']));

        $learnersAtRisk = $this->attendanceBands($yearId, $classId);

        return [
            'classes' => $classes,
            'attendance_by_class' => $attendance,
            'homework_by_class' => $homework,
            'discipline' => $discipline,
            'discipline_counts' => $counts,
            'plans' => $plans,
            'open_plans' => $openPlans,
            'overdue_plans' => $overduePlans,
            'attendance_bands' => $learnersAtRisk,
            'summary' => [
                'learners' => array_sum(array_map(static fn (array $c): int => (int) $c['learners'], $classes)),
                'classes' => count($classes),
                'open_plans' => count($openPlans),
                'overdue_plans' => count($overduePlans),
                'infractions' => (int) ($counts['infraction'] ?? 0),
                'rewards' => (int) ($counts['reward'] ?? 0),
                'high_severity' => (int) ($counts['high'] ?? 0),
                'attendance_concerns' => count(array_filter(
                    $learnersAtRisk,
                    static fn (array $row): bool => (int) $row['absences'] >= 3
                )),
            ],
        ];
    }

    /**
     * Examination Administration: every exam's completeness, its coverage by
     * class and whether its results are currently published to portals.
     *
     * Publication is a real control, not a label: the learner and guardian
     * portals read only exams whose `is_active` flag is on, so an exam in
     * preparation cannot leak a half-entered mark.
     *
     * @return array<string,mixed>
     */
    public function examinationWorkspace(int $yearId): array
    {
        $classes = $this->classesWithLearners($yearId);
        $classIds = array_map(static fn (array $row): int => (int) $row['id'], $classes);

        $expected = 0;
        $subjectsByClass = [];
        foreach ($this->subjectsPerClass($classIds, $yearId) as $row) {
            $subjectsByClass[(int) $row['class_id']] = (int) $row['subjects'];
        }
        foreach ($classes as $class) {
            $expected += (int) $class['learners'] * ($subjectsByClass[(int) $class['id']] ?? 0);
        }

        $exams = $this->examRows($yearId);
        $coverage = $this->examClassCoverage($yearId, array_map(
            static fn (array $row): int => (int) $row['id'],
            $exams
        ));

        $classNames = [];
        foreach ($classes as $class) {
            $classNames[(int) $class['id']] = (string) $class['name'];
        }

        $rows = [];
        $entered = 0;
        $published = 0;
        $complete = 0;
        foreach ($exams as $exam) {
            $examId = (int) $exam['id'];
            $scoredClasses = [];
            foreach ($coverage[$examId] ?? [] as $classId => $learners) {
                $scoredClasses[(int) $classId] = (int) $learners;
            }
            $missing = [];
            foreach ($classIds as $classId) {
                if (($scoredClasses[$classId] ?? 0) === 0) {
                    $missing[] = ['id' => $classId, 'name' => $classNames[$classId] ?? ('#' . $classId)];
                }
            }
            $examEntered = (int) $exam['score_rows'];
            $entered += $examEntered;
            $coveragePercent = $expected === 0 ? null : round(($examEntered / $expected) * 100, 1);
            if ($examEntered > 0) {
                $published += (int) $exam['is_active'] === 1 ? 1 : 0;
            }
            if ($coveragePercent !== null && $coveragePercent >= 100.0) {
                $complete++;
            }
            $rows[] = $exam + [
                'entered' => $examEntered,
                'expected' => $expected,
                'coverage_percent' => $coveragePercent,
                'missing_classes' => $missing,
                'is_published' => (int) $exam['is_active'] === 1,
                'is_complete' => $coveragePercent !== null && $coveragePercent >= 100.0,
            ];
        }

        return [
            'exams' => $rows,
            'classes' => $classes,
            'subjects_by_class' => $subjectsByClass,
            'summary' => [
                'exams' => count($rows),
                'published' => $published,
                'complete' => $complete,
                'expected_rows' => $expected,
                'entered_rows' => $entered,
                'coverage_percent' => $expected === 0 ? null : round(($entered / $expected) * 100, 1),
                'without_scores' => count(array_filter($rows, static fn (array $row): bool => (int) $row['entered'] === 0)),
            ],
        ];
    }

    // ── learner sections ────────────────────────────────────────────────────

    /** @return list<array<string,mixed>> */
    private function publishedExamsForStudent(int $studentId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT es.*, e.name_en AS exam_name_en, e.name_ar AS exam_name_ar, e.max_score, e.term,
                    s.name_en AS subject_name_en, s.name_ar AS subject_name_ar
             FROM exam_scores es
             JOIN exams e ON e.id = es.exam_id
             JOIN subjects s ON s.id = es.subject_id
             WHERE es.student_id = :student AND e.academic_year_id = :year
               AND e.is_active = 1
               AND es.score IS NOT NULL
             ORDER BY e.term ASC, e.created_at DESC"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);

        return $this->calculator->decorateRows($stmt->fetchAll() ?: []);
    }

    /** @param list<array<string,mixed>> $rows */
    private function averagePercentage(array $rows): ?float
    {
        $values = [];
        foreach ($rows as $row) {
            if (isset($row['percentage']) && $row['percentage'] !== null) {
                $values[] = (float) $row['percentage'];
            }
        }

        return $values === [] ? null : round(array_sum($values) / count($values), 1);
    }

    /** @return list<array<string,mixed>> */
    private function timetableForClass(int $classId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT tt.day_of_week, tt.period_number, tt.printed_teacher,
                    s.name_en AS subject_name_en, s.name_ar AS subject_name_ar,
                    t.full_name AS teacher_name
             FROM timetables tt
             JOIN subjects s ON s.id = tt.subject_id
             LEFT JOIN teachers t ON t.id = tt.teacher_id
             WHERE tt.academic_year_id = :year AND tt.class_id = :class
             ORDER BY tt.day_of_week ASC, tt.period_number ASC"
        );
        $stmt->execute(['year' => $yearId, 'class' => $classId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Staff-confidential fields are dropped here, once, for every portal that
     * shows a support plan.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function supportProjection(array $rows): array
    {
        $projected = [];
        foreach ($rows as $plan) {
            $projected[] = [
                'id' => (int) $plan['id'],
                'class_id' => isset($plan['class_id']) ? (int) $plan['class_id'] : null,
                'student_id' => isset($plan['student_id']) ? (int) $plan['student_id'] : null,
                // InterventionRepository returns the learner as `full_name`;
                // the projection gives it one name every portal can use.
                'student_name' => isset($plan['student_name'])
                    ? (string) $plan['student_name']
                    : (isset($plan['full_name']) ? (string) $plan['full_name'] : null),
                'student_code' => isset($plan['student_code']) ? (string) $plan['student_code'] : null,
                'target' => (string) ($plan['target'] ?? ''),
                'status' => (string) ($plan['status'] ?? ''),
                'review_on' => $plan['review_on'] === null ? null : (string) $plan['review_on'],
                'is_open' => (bool) ($plan['is_open'] ?? false),
                'review_overdue' => (bool) ($plan['review_overdue'] ?? false),
            ];
        }

        return $projected;
    }

    /** @return list<array<string,mixed>> */
    private function invoicesForStudent(int $studentId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT id, invoice_number, title, total_amount, discount_amount, paid_amount,
                    status, due_date
             FROM student_invoices
             WHERE student_id = :student AND academic_year_id = :year
             ORDER BY due_date ASC"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    private function recentAttendanceEvents(int $studentId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT record_date, status
             FROM attendance_records
             WHERE student_id = :student AND academic_year_id = :year AND status <> 'present'
             ORDER BY record_date DESC
             LIMIT 8"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    // ── teacher sections ────────────────────────────────────────────────────

    /** @return list<array<string,mixed>> */
    private function teacherAssignments(int $teacherId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT ta.id, ta.class_id, ta.subject_id, ta.weekly_periods,
                    c.name AS class_name, g.name_en AS grade_name_en, g.name_ar AS grade_name_ar,
                    s.name_en AS subject_name_en, s.name_ar AS subject_name_ar
             FROM teacher_assignments ta
             JOIN classes c ON c.id = ta.class_id
             JOIN grades g ON g.id = c.grade_id
             JOIN subjects s ON s.id = ta.subject_id
             WHERE ta.teacher_id = :teacher AND ta.academic_year_id = :year AND ta.status = 'active'
             ORDER BY g.sort_order ASC, c.name ASC, s.name_en ASC"
        );
        $stmt->execute(['teacher' => $teacherId, 'year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * @param list<int> $classIds
     * @return array<int,int> learners keyed by class id
     */
    private function learnersByClass(array $classIds, int $yearId): array
    {
        if ($classIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($classIds), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT class_id, COUNT(*) AS learners
             FROM student_enrollments
             WHERE academic_year_id = ? AND status IN ('active', 'repeated')
               AND class_id IN ({$placeholders})
             GROUP BY class_id"
        );
        $stmt->execute([$yearId, ...$classIds]);

        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(int) $row['class_id']] = (int) $row['learners'];
        }

        return $counts;
    }

    /** @return list<array<string,mixed>> */
    private function todayTimetable(int $teacherId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT tt.id, tt.class_id, tt.period_number, c.name AS class_name,
                    s.name_en AS subject_name_en, s.name_ar AS subject_name_ar
             FROM timetables tt
             JOIN classes c ON c.id = tt.class_id
             JOIN subjects s ON s.id = tt.subject_id
             WHERE tt.teacher_id = :teacher AND tt.academic_year_id = :year AND tt.day_of_week = :dow
             ORDER BY tt.period_number ASC"
        );
        $stmt->execute(['teacher' => $teacherId, 'year' => $yearId, 'dow' => (int) date('w')]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Homework whose due date has passed and whose class still has unreviewed
     * submissions -- computed by the database in one statement rather than by
     * loading the year's homework and filtering it in PHP.
     *
     * @return list<array<string,mixed>>
     */
    private function reviewQueue(int $teacherId, int $yearId): array
    {
        // PostgreSQL resolves aliases in ORDER BY, not in HAVING, so the
        // computed counts are filtered by an outer query. MySQL accepts the
        // HAVING form and silently hid this from the MySQL suite.
        $stmt = Database::connection()->prepare(
            "SELECT * FROM (
                 SELECT ha.id, ha.title, ha.due_on, ha.class_id, ha.teacher_id, c.name AS class_name,
                        (SELECT COUNT(*) FROM student_enrollments se
                          WHERE se.class_id = ha.class_id AND se.academic_year_id = ha.academic_year_id
                            AND se.status IN ('active', 'repeated')) AS expected,
                        (SELECT COUNT(*) FROM homework_submissions hs
                          WHERE hs.assignment_id = ha.id AND hs.status <> 'pending') AS entered
                 FROM homework_assignments ha
                 JOIN classes c ON c.id = ha.class_id
                 WHERE ha.academic_year_id = :year AND ha.teacher_id = :teacher
                   AND ha.status = 'published' AND ha.due_on < :today
             ) AS queue
             WHERE queue.expected > 0 AND queue.entered < queue.expected
             ORDER BY queue.due_on ASC
             LIMIT 25"
        );
        $stmt->execute(['year' => $yearId, 'teacher' => $teacherId, 'today' => date('Y-m-d')]);

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $row['unreviewed'] = max(0, (int) $row['expected'] - (int) $row['entered']);
            $row['days_overdue'] = (int) (new \DateTimeImmutable((string) $row['due_on']))
                ->diff(new \DateTimeImmutable('today'))->days;
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return list<array<string,mixed>> */
    private function publishedHomeworkForTeacher(int $teacherId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT ha.id, ha.title, ha.due_on, ha.status, c.name AS class_name,
                    (SELECT COUNT(*) FROM homework_submissions hs WHERE hs.assignment_id = ha.id) AS submissions
             FROM homework_assignments ha
             JOIN classes c ON c.id = ha.class_id
             WHERE ha.academic_year_id = :year AND ha.teacher_id = :teacher AND ha.status <> 'draft'
             ORDER BY ha.due_on DESC
             LIMIT 20"
        );
        $stmt->execute(['year' => $yearId, 'teacher' => $teacherId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    private function supervisedProjects(int $teacherId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.id, p.title_en, p.title_ar, p.status, p.due_on, c.name AS class_name,
                    (SELECT COUNT(*) FROM project_members pm WHERE pm.project_id = p.id) AS members
             FROM projects p
             LEFT JOIN classes c ON c.id = p.class_id
             WHERE p.academic_year_id = :year AND p.supervisor_teacher_id = :teacher
               AND p.status NOT IN ('draft', 'archived')
             ORDER BY p.due_on ASC"
        );
        $stmt->execute(['year' => $yearId, 'teacher' => $teacherId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * The weekly assessment plan for a set of classes. It is not a timetable:
     * a subject can be assessed on a day it is not taught.
     *
     * @param list<int> $classIds
     * @return list<array<string,mixed>>
     */
    private function assessmentSchedule(array $classIds, int $yearId): array
    {
        $classIds = array_values(array_unique(array_filter(array_map('intval', $classIds))));
        if ($classIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($classIds), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT a.*, c.name AS class_name
             FROM assessment_schedules a
             JOIN classes c ON c.id = a.class_id
             WHERE a.academic_year_id = ? AND a.class_id IN ({$placeholders})
             ORDER BY a.day_of_week ASC, a.sequence ASC, c.name ASC"
        );
        $stmt->execute([$yearId, ...$classIds]);

        return $stmt->fetchAll() ?: [];
    }

    // ── Student Affairs sections ────────────────────────────────────────────

    /** @return list<array<string,mixed>> */
    private function classesWithLearners(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT c.id, c.name, g.name_en AS grade_name_en, g.name_ar AS grade_name_ar,
                    COALESCE(SUM(CASE WHEN se.id IS NOT NULL THEN 1 ELSE 0 END), 0) AS learners
             FROM classes c
             JOIN grades g ON g.id = c.grade_id
             LEFT JOIN student_enrollments se
                    ON se.class_id = c.id AND se.academic_year_id = c.academic_year_id
                   AND se.status IN ('active', 'repeated')
             WHERE c.academic_year_id = :year AND c.is_active = 1
             GROUP BY c.id, c.name, g.name_en, g.name_ar, g.sort_order
             ORDER BY g.sort_order ASC, c.name ASC"
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    private function attendanceByClass(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT se.class_id,
                    SUM(CASE WHEN ar.status = 'absent' THEN 1 ELSE 0 END) AS absent_count,
                    SUM(CASE WHEN ar.status = 'late' THEN 1 ELSE 0 END) AS late_count,
                    COUNT(ar.id) AS records
             FROM student_enrollments se
             LEFT JOIN attendance_records ar
                    ON ar.student_id = se.student_id AND ar.academic_year_id = se.academic_year_id
             WHERE se.academic_year_id = :year AND se.status IN ('active', 'repeated')
             GROUP BY se.class_id"
        );
        $stmt->execute(['year' => $yearId]);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['class_id']] = [
                'absent' => (int) $row['absent_count'],
                'late' => (int) $row['late_count'],
                'records' => (int) $row['records'],
            ];
        }

        return $map;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function attendanceBands(int $yearId, ?int $classId): array
    {
        $sql = "SELECT s.id, s.student_code, s.full_name, c.name AS class_name,
                       SUM(CASE WHEN ar.status = 'absent' THEN 1 ELSE 0 END) AS absences,
                       SUM(CASE WHEN ar.status = 'late' THEN 1 ELSE 0 END) AS lates
                FROM student_enrollments se
                JOIN students s ON s.id = se.student_id
                LEFT JOIN classes c ON c.id = se.class_id
                LEFT JOIN attendance_records ar
                       ON ar.student_id = se.student_id AND ar.academic_year_id = se.academic_year_id
                WHERE se.academic_year_id = :year AND se.status IN ('active', 'repeated')";
        $params = ['year' => $yearId];
        if ($classId !== null && $classId > 0) {
            $sql .= ' AND se.class_id = :class';
            $params['class'] = $classId;
        }
        $sql .= ' GROUP BY s.id, s.student_code, s.full_name, c.name
                  HAVING SUM(CASE WHEN ar.status = \'absent\' THEN 1 ELSE 0 END) > 0
                  ORDER BY absences DESC, lates DESC
                  LIMIT 25';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $absences = (int) $row['absences'];
            $row['absences'] = $absences;
            $row['lates'] = (int) $row['lates'];
            $row['band'] = $absences >= 6 ? '6+' : ($absences >= 3 ? '3-5' : ($absences >= 1 ? '1-2' : '0'));
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return list<array<string,mixed>> */
    private function disciplineRows(int $yearId, ?int $classId): array
    {
        $sql = "SELECT dr.id, dr.student_id, dr.incident_date, dr.type, dr.severity, dr.title, dr.action_taken,
                       s.full_name, s.student_code, c.name AS class_name
                FROM disciplinary_records dr
                JOIN students s ON s.id = dr.student_id
                LEFT JOIN (
                    SELECT student_id, MAX(class_id) AS class_id
                    FROM student_enrollments
                    WHERE academic_year_id = :enrol_year AND status IN ('active', 'repeated')
                    GROUP BY student_id
                ) e ON e.student_id = s.id
                LEFT JOIN classes c ON c.id = e.class_id
                WHERE dr.academic_year_id = :year";
        $params = ['year' => $yearId, 'enrol_year' => $yearId];
        if ($classId !== null && $classId > 0) {
            $sql .= ' AND e.class_id = :class';
            $params['class'] = $classId;
        }
        $sql .= ' ORDER BY dr.incident_date DESC, dr.id DESC LIMIT 40';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,int> */
    private function disciplineCounts(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT type, severity, COUNT(*) AS total
             FROM disciplinary_records
             WHERE academic_year_id = :year
             GROUP BY type, severity"
        );
        $stmt->execute(['year' => $yearId]);

        $counts = ['infraction' => 0, 'reward' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(string) $row['type']] = ($counts[(string) $row['type']] ?? 0) + (int) $row['total'];
            if ((string) $row['type'] === 'infraction') {
                $counts[(string) $row['severity']] = ($counts[(string) $row['severity']] ?? 0) + (int) $row['total'];
            }
        }

        return $counts;
    }

    /** @return array<int,array<string,mixed>> */
    private function homeworkCompletionByClass(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT ha.class_id,
                    COUNT(DISTINCT ha.id) AS assignments,
                    COUNT(hs.id) AS submissions,
                    SUM(CASE WHEN hs.status <> 'pending' THEN 1 ELSE 0 END) AS reviewed
             FROM homework_assignments ha
             LEFT JOIN homework_submissions hs ON hs.assignment_id = ha.id
             WHERE ha.academic_year_id = :year AND ha.status = 'published'
             GROUP BY ha.class_id"
        );
        $stmt->execute(['year' => $yearId]);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['class_id']] = [
                'assignments' => (int) $row['assignments'],
                'submissions' => (int) $row['submissions'],
                'reviewed' => (int) $row['reviewed'],
            ];
        }

        return $map;
    }

    // ── Examination Administration sections ─────────────────────────────────

    /** @return list<array<string,mixed>> */
    private function examRows(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT e.id, e.name_en, e.name_ar, e.term, e.max_score, e.weight, e.is_active,
                    (SELECT COUNT(*) FROM exam_scores es WHERE es.exam_id = e.id) AS score_rows,
                    (SELECT COUNT(DISTINCT es.subject_id) FROM exam_scores es WHERE es.exam_id = e.id) AS subjects_scored,
                    (SELECT COUNT(DISTINCT es.student_id) FROM exam_scores es WHERE es.exam_id = e.id) AS learners_scored
             FROM exams e
             WHERE e.academic_year_id = :year
             ORDER BY e.term ASC, e.name_en ASC"
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * @param list<int> $classIds
     * @return array<int,int>
     */
    private function subjectsPerClass(array $classIds, int $yearId): array
    {
        if ($classIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($classIds), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT class_id, COUNT(DISTINCT subject_id) AS subjects
             FROM teacher_assignments
             WHERE academic_year_id = ? AND status = 'active' AND class_id IN ({$placeholders})
             GROUP BY class_id"
        );
        $stmt->execute([$yearId, ...$classIds]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * @param list<int> $examIds
     * @return array<int,array<int,int>> learners scored, keyed by exam then class
     */
    private function examClassCoverage(int $yearId, array $examIds): array
    {
        if ($examIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($examIds), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT es.exam_id, se.class_id, COUNT(DISTINCT es.student_id) AS learners
             FROM exam_scores es
             JOIN student_enrollments se
               ON se.student_id = es.student_id AND se.academic_year_id = ?
              AND se.status IN ('active', 'repeated')
             WHERE es.exam_id IN ({$placeholders})
             GROUP BY es.exam_id, se.class_id"
        );
        $stmt->execute([$yearId, ...$examIds]);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['exam_id']][(int) $row['class_id']] = (int) $row['learners'];
        }

        return $map;
    }

    // ── shared helpers ──────────────────────────────────────────────────────

    /**
     * School events plus the selected learner's own academic deadlines. Nothing
     * is copied: every row is read from the module that owns the date.
     *
     * @param array{class_id:?int,grade_id:int,class_name?:?string}|null $enrollment
     * @param list<array<string,mixed>> $homework
     * @param list<array<string,mixed>> $projects
     * @return list<array{date:string,title:string,kind:string,source:string}>
     */
    private function upcomingFor(int $yearId, ?array $enrollment, array $homework, array $projects, string $audience): array
    {
        $from = date('Y-m-d');
        $to = date('Y-m-d', strtotime('+90 days'));
        $rows = [];
        foreach ((new CalendarRepository())->events($yearId, $from, $to) as $event) {
            if (!in_array((string) $event['audience'], ['all', $audience], true)) {
                continue;
            }
            if ($event['class_id'] !== null && (int) $event['class_id'] !== (int) ($enrollment['class_id'] ?? 0)) {
                continue;
            }
            if ($event['grade_id'] !== null && (int) $event['grade_id'] !== (int) ($enrollment['grade_id'] ?? 0)) {
                continue;
            }
            $rows[] = [
                'date' => (string) $event['starts_on'],
                'title' => currentLocale() === 'ar' ? (string) $event['title_ar'] : (string) $event['title_en'],
                'kind' => (string) $event['event_type'],
                'source' => 'school',
            ];
        }
        foreach ($homework as $row) {
            $due = (string) ($row['due_on'] ?? '');
            if ($due >= $from && $due <= $to) {
                $rows[] = ['date' => $due, 'title' => (string) $row['title'], 'kind' => 'homework', 'source' => 'homework'];
            }
        }
        foreach ($projects as $row) {
            $due = (string) ($row['due_on'] ?? '');
            if ($due >= $from && $due <= $to) {
                $rows[] = [
                    'date' => $due,
                    'title' => currentLocale() === 'ar' ? (string) $row['title_ar'] : (string) $row['title_en'],
                    'kind' => 'project',
                    'source' => 'projects',
                ];
            }
        }
        usort($rows, static fn (array $a, array $b): int => [$a['date'], $a['title']] <=> [$b['date'], $b['title']]);

        return array_slice($rows, 0, 12);
    }

    /** @return array{class_id:?int,grade_id:int,class_name:?string}|null */
    private function enrollment(int $studentId, int $yearId): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT e.class_id, e.grade_id, c.name AS class_name
             FROM student_enrollments e
             LEFT JOIN classes c ON c.id = e.class_id
             WHERE e.student_id = :student AND e.academic_year_id = :year
               AND e.status IN ('active', 'repeated')
             LIMIT 1"
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        return [
            'class_id' => $row['class_id'] === null ? null : (int) $row['class_id'],
            'grade_id' => (int) $row['grade_id'],
            'class_name' => $row['class_name'] === null ? null : (string) $row['class_name'],
        ];
    }
}
