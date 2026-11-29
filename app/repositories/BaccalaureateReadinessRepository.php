<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;

/**
 * Nizam -- read model for Baccalaureate readiness.
 *
 * Everything here is evidence the school already recorded: assessment sheets,
 * homework submissions, project evaluations and attendance rows. Nothing is
 * invented, and a student with no record is reported as "not recorded" rather
 * than as a zero.
 *
 * The class-level expectations (how many weekly assessments exist for a class)
 * are counted once and shared by every student in that class, because the
 * answer cannot differ between classmates.
 */
final class BaccalaureateReadinessRepository
{
    /** @return list<array<string,mixed>> */
    public function classesForYear(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.name, c.pathway_ar, c.grade_id,
                    g.name_ar AS grade_ar, g.name_en AS grade_en, g.sort_order,
                    es.code AS stage_code
               FROM classes c
               JOIN grades g ON g.id = c.grade_id
               LEFT JOIN educational_stages es ON es.id = g.stage_id
              WHERE c.academic_year_id = :year AND c.is_active = 1
              ORDER BY g.sort_order ASC, c.name ASC'
        );
        $stmt->execute(['year' => $yearId]);
        return $stmt->fetchAll();
    }

    /**
     * Active enrollments in the given classes.
     *
     * @param list<int> $classIds
     * @return list<array<string,mixed>>
     */
    public function enrolledStudents(int $yearId, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }
        [$in, $params] = $this->inList('class', $classIds);
        $stmt = Database::connection()->prepare(
            "SELECT e.student_id, e.class_id, s.full_name, s.student_code
               FROM student_enrollments e
               JOIN students s ON s.id = e.student_id
              WHERE e.academic_year_id = :year
                AND e.status = 'active'
                AND e.class_id IN ({$in})
              ORDER BY s.full_name ASC"
        );
        $stmt->execute(['year' => $yearId] + $params);
        return $stmt->fetchAll();
    }

    /**
     * How many assessments of each type exist per class.
     *
     * @param list<int> $classIds
     * @return array<int,array<string,int>> class_id => type => count
     */
    public function assessmentExpectations(int $yearId, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }
        [$in, $params] = $this->inList('class', $classIds);
        $stmt = Database::connection()->prepare(
            "SELECT class_id, assessment_type, COUNT(*) AS total
               FROM assessments
              WHERE academic_year_id = :year AND class_id IN ({$in})
                AND status = 'scheduled'
              GROUP BY class_id, assessment_type"
        );
        $stmt->execute(['year' => $yearId] + $params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['class_id']][(string) $row['assessment_type']] = (int) $row['total'];
        }
        return $out;
    }

    /**
     * How many assessments of each type each student already has a record for.
     *
     * A row exists as soon as the teacher recorded an outcome -- scored,
     * absent, excused, missing or exempt. Those are all real records; the
     * absence of a row is the only "not recorded" state.
     *
     * Outcomes are grouped by status so completion can be decided by policy:
     * a scored paper is performance, an absence or a missing paper is not.
     *
     * @param list<int> $studentIds
     * @return array<int,array<string,array<string,int>>> student_id => type => status => count
     */
    public function assessmentRecords(int $yearId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }
        [$in, $params] = $this->inList('student', $studentIds);
        $stmt = Database::connection()->prepare(
            "SELECT sc.student_id, a.assessment_type, sc.status, COUNT(*) AS total
               FROM assessment_scores sc
               JOIN assessments a ON a.id = sc.assessment_id
              WHERE a.academic_year_id = :year AND sc.student_id IN ({$in})
                AND a.status = 'scheduled'
              GROUP BY sc.student_id, a.assessment_type, sc.status"
        );
        $stmt->execute(['year' => $yearId] + $params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['student_id']][(string) $row['assessment_type']][(string) $row['status']] = (int) $row['total'];
        }
        return $out;
    }

    /**
     * Monthly assessment months per class, in chronological order.
     *
     * The policy defines two separate monthly components ("first" and
     * "second"). A monthly round is identified by the assessment calendar
     * month: several subjects assessed in the same month form one round. Only
     * the first two distinct months are required components; later monthly
     * work stays recorded evidence but is not invented as an extra
     * requirement.
     *
     * @param list<int> $classIds
     * @return array<int,array<string,int>> class_id => month (Y-m) => expected count
     */
    public function monthlyWaves(int $yearId, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }
        [$in, $params] = $this->inList('class', $classIds);
        $stmt = Database::connection()->prepare(
            "SELECT class_id, assessment_date, COUNT(*) AS total
               FROM assessments
              WHERE academic_year_id = :year
                AND assessment_type = 'monthly'
                AND status = 'scheduled'
                AND class_id IN ({$in})
              GROUP BY class_id, assessment_date
              ORDER BY class_id ASC, assessment_date ASC"
        );
        $stmt->execute(['year' => $yearId] + $params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $classId = (int) $row['class_id'];
            $month = substr((string) $row['assessment_date'], 0, 7);
            if ($month === '') {
                continue;
            }
            $out[$classId] ??= [];
            if (!isset($out[$classId][$month]) && count($out[$classId]) >= 2) {
                continue;
            }
            $out[$classId][$month] = ($out[$classId][$month] ?? 0) + (int) $row['total'];
        }
        foreach ($out as $classId => $months) {
            ksort($out[$classId]);
        }
        return $out;
    }

    /**
     * Monthly assessment records per student, grouped by the same calendar
     * month used by monthlyWaves().
     *
     * @param list<int> $studentIds
     * @return array<int,array<string,array<string,int>>> student_id => month => status => count
     */
    public function monthlyRecords(int $yearId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }
        [$in, $params] = $this->inList('student', $studentIds);
        $stmt = Database::connection()->prepare(
            "SELECT sc.student_id, a.assessment_date, sc.status, COUNT(*) AS total
               FROM assessment_scores sc
               JOIN assessments a ON a.id = sc.assessment_id
              WHERE a.academic_year_id = :year
                AND a.assessment_type = 'monthly'
                AND a.status = 'scheduled'
                AND sc.student_id IN ({$in})
              GROUP BY sc.student_id, a.assessment_date, sc.status
              ORDER BY sc.student_id ASC, a.assessment_date ASC"
        );
        $stmt->execute(['year' => $yearId] + $params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $studentId = (int) $row['student_id'];
            $month = substr((string) $row['assessment_date'], 0, 7);
            if ($month === '') {
                continue;
            }
            $out[$studentId][$month][(string) $row['status']]
                = ($out[$studentId][$month][(string) $row['status']] ?? 0) + (int) $row['total'];
        }
        return $out;
    }

    /**
     * Attendance days the class actually recorded: the denominator for the
     * behaviour-and-attendance component. A class with no attendance rows has
     * no measurable attendance requirement and is reported as unscheduled.
     *
     * @param list<int> $classIds
     * @return array<int,int> class_id => distinct recorded days
     */
    public function attendanceExpectations(int $yearId, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }
        [$in, $params] = $this->inList('class', $classIds);
        $stmt = Database::connection()->prepare(
            "SELECT class_id, COUNT(DISTINCT record_date) AS total
               FROM attendance_records
              WHERE academic_year_id = :year AND class_id IN ({$in})
              GROUP BY class_id"
        );
        $stmt->execute(['year' => $yearId] + $params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['class_id']] = (int) $row['total'];
        }
        return $out;
    }

    /**
     * Attended days per student. Only the policy's attended statuses count
     * toward the share; a recorded absence lowers the share (that is what the
     * component measures), while a day with no row is simply not recorded.
     * The status policy is passed in so the rule stays in academic-rules.json
     * instead of being hard-coded here.
     *
     * @param list<int>    $studentIds
     * @param list<string> $attendedStatuses
     * @return array<int,int> student_id => attended days
     */
    public function attendanceRecords(int $yearId, array $studentIds, array $attendedStatuses): array
    {
        if ($studentIds === [] || $attendedStatuses === []) {
            return [];
        }
        [$in, $params] = $this->inList('student', $studentIds);
        $stmt = Database::connection()->prepare(
            "SELECT student_id, status, COUNT(*) AS total
               FROM attendance_records
              WHERE academic_year_id = :year AND student_id IN ({$in})
              GROUP BY student_id, status"
        );
        $stmt->execute(['year' => $yearId] + $params);

        $accepted = array_fill_keys(array_map('strval', $attendedStatuses), true);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            if (!isset($accepted[(string) $row['status']])) {
                continue;
            }
            $out[(int) $row['student_id']] = ($out[(int) $row['student_id']] ?? 0) + (int) $row['total'];
        }
        return $out;
    }

    /**
     * Published/closed homework per class: the denominator for completion.
     *
     * @param list<int> $classIds
     * @return array<int,int>
     */
    public function homeworkExpectations(int $yearId, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }
        [$in, $params] = $this->inList('class', $classIds);
        $stmt = Database::connection()->prepare(
            "SELECT class_id, COUNT(*) AS total
               FROM homework_assignments
              WHERE academic_year_id = :year
                AND status IN ('published', 'closed')
                AND class_id IN ({$in})
              GROUP BY class_id"
        );
        $stmt->execute(['year' => $yearId] + $params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['class_id']] = (int) $row['total'];
        }
        return $out;
    }

    /**
     * Homework each student has a submission row for.
     *
     * @param list<int> $studentIds
     * @return array<int,int>
     */
    public function homeworkRecords(int $yearId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }
        [$in, $params] = $this->inList('student', $studentIds);
        $stmt = Database::connection()->prepare(
            "SELECT hs.student_id, COUNT(*) AS total
               FROM homework_submissions hs
               JOIN homework_assignments h ON h.id = hs.assignment_id
              WHERE h.academic_year_id = :year
                AND h.status IN ('published', 'closed')
                AND hs.student_id IN ({$in})
              GROUP BY hs.student_id"
        );
        $stmt->execute(['year' => $yearId] + $params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['student_id']] = (int) $row['total'];
        }
        return $out;
    }

    /**
     * Projects the class is expected to deliver.
     *
     * @param list<int> $classIds
     * @return array<int,int>
     */
    public function projectExpectations(int $yearId, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }
        [$in, $params] = $this->inList('class', $classIds);
        $stmt = Database::connection()->prepare(
            "SELECT class_id, COUNT(*) AS total
               FROM projects
              WHERE academic_year_id = :year
                AND status IN ('active', 'submitted', 'completed')
                AND class_id IN ({$in})
              GROUP BY class_id"
        );
        $stmt->execute(['year' => $yearId] + $params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['class_id']] = (int) $row['total'];
        }
        return $out;
    }

    /**
     * Projects a student has a finalised evaluation for.
     *
     * @param list<int> $studentIds
     * @return array<int,int>
     */
    public function projectRecords(int $yearId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }
        [$in, $params] = $this->inList('student', $studentIds);
        $stmt = Database::connection()->prepare(
            "SELECT pe.student_id, COUNT(*) AS total
               FROM project_evaluations pe
               JOIN projects p ON p.id = pe.project_id
              WHERE p.academic_year_id = :year
                AND p.status IN ('active', 'submitted', 'completed')
                AND pe.status = 'final'
                AND pe.student_id IN ({$in})
              GROUP BY pe.student_id"
        );
        $stmt->execute(['year' => $yearId] + $params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['student_id']] = (int) $row['total'];
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function studentAssessments(int $studentId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT a.id, a.assessment_type, a.status AS assessment_status, a.assessment_date, a.title,
                    a.max_score, a.week_number, a.subject_id,
                    s.name_ar AS subject_ar, s.name_en AS subject_en,
                    sc.status, sc.score, sc.feedback
               FROM assessment_scores sc
               JOIN assessments a ON a.id = sc.assessment_id
               JOIN subjects s ON s.id = a.subject_id
              WHERE sc.student_id = :student AND a.academic_year_id = :year
              ORDER BY a.assessment_date DESC, a.id DESC'
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);
        return $stmt->fetchAll();
    }

    /**
     * Expected assessments per subject for one class.
     *
     * @return array<int,array<string,mixed>> subject_id => row with counts
     */
    public function subjectExpectations(int $classId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT a.subject_id, s.name_ar, s.name_en, a.assessment_type, COUNT(*) AS total
               FROM assessments a
               JOIN subjects s ON s.id = a.subject_id
              WHERE a.class_id = :class AND a.academic_year_id = :year
                AND a.status = 'scheduled'
              GROUP BY a.subject_id, s.name_ar, s.name_en, a.assessment_type"
        );
        $stmt->execute(['class' => $classId, 'year' => $yearId]);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $subjectId = (int) $row['subject_id'];
            $out[$subjectId] ??= [
                'subject_id' => $subjectId,
                'name_ar' => (string) $row['name_ar'],
                'name_en' => (string) $row['name_en'],
                'counts' => [],
            ];
            $out[$subjectId]['counts'][(string) $row['assessment_type']] = (int) $row['total'];
        }
        return $out;
    }

    /**
     * Weekly and monthly assessments the class is scheduled to sit, per subject.
     *
     * The statutory condition for the first examination is measured per subject
     * (Decision 150/2026: 60% of the weekly and monthly assessments of each
     * subject), so the denominator has to stay per subject. A class-wide total
     * would let a learner who completed Arabic cover for Chemistry.
     *
     * @param list<int> $classIds
     * @return array<int,array<int,array{name_ar:string,name_en:string,weekly:int,monthly:int,total:int}>>
     */
    public function weeklyMonthlyExpectations(int $yearId, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }
        [$in, $params] = $this->inList('class', $classIds);
        $stmt = Database::connection()->prepare(
            "SELECT a.class_id, a.subject_id, s.name_ar, s.name_en, a.assessment_type, COUNT(*) AS total
               FROM assessments a
               JOIN subjects s ON s.id = a.subject_id
              WHERE a.academic_year_id = :year
                AND a.assessment_type IN ('weekly', 'monthly')
                AND a.status = 'scheduled'
                AND a.class_id IN ({$in})
              GROUP BY a.class_id, a.subject_id, s.name_ar, s.name_en, a.assessment_type"
        );
        $stmt->execute(['year' => $yearId] + $params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $classId = (int) $row['class_id'];
            $subjectId = (int) $row['subject_id'];
            $out[$classId][$subjectId] ??= [
                'name_ar' => (string) $row['name_ar'],
                'name_en' => (string) $row['name_en'],
                'weekly' => 0,
                'monthly' => 0,
                'total' => 0,
            ];
            $type = (string) $row['assessment_type'];
            $out[$classId][$subjectId][$type] = (int) $row['total'];
            $out[$classId][$subjectId]['total'] += (int) $row['total'];
        }
        return $out;
    }

    /**
     * Weekly and monthly outcomes each student already has, per subject.
     * Any recorded outcome (scored, absent, excused, missing, exempt) is
     * evidence that the assessment was sat and therefore counts toward the
     * completion condition.
     *
     * Outcomes are grouped by status so the service can apply the policy's
     * `counted_statuses` (an absence is evidence, not performance) instead of
     * assuming every database row means the work was done.
     *
     * @param list<int> $studentIds
     * @return array<int,array<int,array<string,int>>> student_id => subject_id => status => count
     */
    public function weeklyMonthlyRecords(int $yearId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }
        [$in, $params] = $this->inList('student', $studentIds);
        $stmt = Database::connection()->prepare(
            "SELECT sc.student_id, a.subject_id, sc.status, COUNT(*) AS total
               FROM assessment_scores sc
               JOIN assessments a ON a.id = sc.assessment_id
              WHERE a.academic_year_id = :year
                AND a.assessment_type IN ('weekly', 'monthly')
                AND a.status = 'scheduled'
                AND sc.student_id IN ({$in})
              GROUP BY sc.student_id, a.subject_id, sc.status"
        );
        $stmt->execute(['year' => $yearId] + $params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['student_id']][(int) $row['subject_id']][(string) $row['status']] = (int) $row['total'];
        }
        return $out;
    }

    /**
     * The highest recorded certificate mark per subject for one learner.
     *
     * Article 7: every attempt is preserved and the highest mark per subject
     * is the one that counts.
     *
     * Both places an attempt can live are read: the exam scorebook
     * (`exam_scores`, one row per exam) and the retake ledger
     * (`exam_attempts`, one row per attempt). The configured retake rule is
     * applied **within each exam** (first sitting plus its attempts), and the
     * best result across a subject's exams is the certificate mark, because
     * Article 7 counts the highest mark per subject. Reading the effective
     * score alone would hide a ledger retake that has not been folded in yet;
     * reading every attempt globally would overrule `first`/`latest`. Attempts
     * are compared by percentage so exams with different maxima are
     * comparable, and a tie keeps the higher raw mark. `$scope` is the policy
     * switch: `same_year` counts only attempts whose exam belongs to the
     * current year, `all_years` keeps earlier years' best mark. `$rule` is
     * passed in by the service from the school's configured setting; the
     * repository never reads configuration itself.
     *
     * @return list<array<string,mixed>>
     */
    public function highestSubjectMarks(int $studentId, int $yearId, string $scope = 'same_year', string $rule = 'highest'): array
    {
        if (!in_array($rule, ['first', 'latest', 'highest'], true)) {
            $rule = 'highest';
        }

        $union = 'SELECT sc.subject_id, s.name_ar, s.name_en, sc.score, sc.base_score, e.max_score, e.id AS exam_id,
                         e.academic_year_id, y.label AS exam_year, 1 AS attempt_number,
                         \'score\' AS source
                    FROM exam_scores sc
                    JOIN exams e ON e.id = sc.exam_id
                    JOIN subjects s ON s.id = sc.subject_id
                    JOIN academic_years y ON y.id = e.academic_year_id
                   WHERE sc.student_id = :student_score
                     AND sc.score IS NOT NULL
                     AND e.max_score > 0
                  UNION ALL
                  SELECT a.subject_id, s.name_ar, s.name_en, a.score, NULL AS base_score, e.max_score, e.id AS exam_id,
                         e.academic_year_id, y.label AS exam_year, a.attempt_number,
                         \'attempt\' AS source
                    FROM exam_attempts a
                    JOIN exams e ON e.id = a.exam_id
                    JOIN subjects s ON s.id = a.subject_id
                    JOIN academic_years y ON y.id = e.academic_year_id
                   WHERE a.student_id = :student_attempt
                     AND a.score IS NOT NULL
                     AND e.max_score > 0';

        $sql = 'SELECT x.* FROM (' . $union . ') x';
        $params = ['student_score' => $studentId, 'student_attempt' => $studentId];
        if ($scope !== 'all_years') {
            $sql .= ' WHERE x.academic_year_id = :year';
            $params['year'] = $yearId;
        }
        $sql .= ' ORDER BY x.subject_id ASC, (x.score / x.max_score) DESC, x.score DESC, x.attempt_number DESC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        // Group by subject and exam: a scorebook row is the first sitting (its
        // frozen base), and ledger rows are that exam's retakes. The rule picks
        // one result per exam; Article 7 then keeps the best exam per subject.
        $exams = [];
        $rowCount = [];
        foreach ($stmt->fetchAll() as $row) {
            $subjectId = (int) $row['subject_id'];
            $examId = (int) $row['exam_id'];
            $rowCount[$subjectId] = ($rowCount[$subjectId] ?? 0) + 1;
            $exams[$subjectId][$examId] ??= [
                'subject_id' => $subjectId,
                'name_ar' => (string) $row['name_ar'],
                'name_en' => (string) $row['name_en'],
                'max_score' => (float) $row['max_score'],
                'exam_id' => $examId,
                'academic_year_id' => (int) $row['academic_year_id'],
                'exam_year' => (string) $row['exam_year'],
                'base' => null,
                'attempts' => [],
            ];
            if ((string) $row['source'] === 'score') {
                $exams[$subjectId][$examId]['base'] = $row['base_score'] !== null
                    ? (float) $row['base_score']
                    : (float) $row['score'];
            } else {
                $exams[$subjectId][$examId]['attempts'][] = [
                    'number' => (int) $row['attempt_number'],
                    'score' => (float) $row['score'],
                ];
            }
        }

        $chosen = [];
        foreach ($exams as $subjectId => $byExam) {
            foreach ($byExam as $exam) {
                $all = [];
                if ($exam['base'] !== null) {
                    $all[] = $exam['base'];
                }
                $attempts = $exam['attempts'];
                usort($attempts, static fn (array $a, array $b): int => $a['number'] <=> $b['number']);
                foreach ($attempts as $attempt) {
                    $all[] = $attempt['score'];
                }
                if ($all === []) {
                    continue;
                }
                $picked = match ($rule) {
                    'first' => $all[0],
                    'latest' => $all[count($all) - 1],
                    default => max($all),
                };
                $max = $exam['max_score'];
                $candidate = [
                    'subject_id' => $subjectId,
                    'name_ar' => $exam['name_ar'],
                    'name_en' => $exam['name_en'],
                    'score' => $picked,
                    'max_score' => $max,
                    'exam_id' => $exam['exam_id'],
                    'academic_year_id' => $exam['academic_year_id'],
                    'exam_year' => $exam['exam_year'],
                    'percentage' => $max > 0 ? $picked / $max : 0.0,
                ];
                $current = $chosen[$subjectId] ?? null;
                if ($current === null
                    || $candidate['percentage'] > $current['percentage']
                    || ($candidate['percentage'] === $current['percentage'] && $candidate['score'] > $current['score'])) {
                    $chosen[$subjectId] = $candidate;
                }
            }
        }
        ksort($chosen);
        $out = [];
        foreach ($chosen as $subjectId => $candidate) {
            unset($candidate['percentage']);
            $candidate['attempts'] = $rowCount[$subjectId] ?? 1;
            $out[] = $candidate;
        }

        return $out;
    }

    /** @return array<string,mixed>|null */
    public function enrollmentContext(int $studentId, int $yearId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT e.class_id, e.academic_track, c.name AS class_name, c.pathway_ar, c.grade_id,
                    g.name_ar AS grade_ar, g.name_en AS grade_en, g.sort_order
               FROM student_enrollments e
               JOIN classes c ON c.id = e.class_id
               JOIN grades g ON g.id = c.grade_id
              WHERE e.student_id = :student AND e.academic_year_id = :year
              ORDER BY e.id DESC LIMIT 1'
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @param list<int> $ids
     * @return array{0:string,1:array<string,int>}
     */
    private function inList(string $prefix, array $ids): array
    {
        $placeholders = [];
        $params = [];
        foreach (array_values($ids) as $index => $id) {
            $name = $prefix . $index;
            $placeholders[] = ':' . $name;
            $params[$name] = (int) $id;
        }
        return [implode(', ', $placeholders), $params];
    }
}
