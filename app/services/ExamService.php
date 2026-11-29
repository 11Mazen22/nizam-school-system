<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Middleware\AcademicYearContext;
use App\Repositories\ExamRepository;
use RuntimeException;

/**
 * Nizam -- examination service.
 *
 * All score -> percentage -> grade resolution is delegated to
 * AcademicCalculationService. This class no longer carries a formula of its
 * own: it fetches rows, asks the calculator what they mean, and hands the
 * decorated rows to the view.
 */
final class ExamService
{
    public function __construct(
        private readonly ExamRepository $repo = new ExamRepository(),
        private readonly AcademicCalculationService $calculator = new AcademicCalculationService(),
        private readonly ExamRetakeService $retakes = new ExamRetakeService(),
    ) {
    }

    // ── Exam CRUD ────────────────────────────────────────────────────────────

    /** @throws RuntimeException 'no_active_year'|'validation_error' */
    public function createExam(string $nameEn, string $nameAr, int $term, float $maxScore, float $weight): int
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            throw new RuntimeException('no_active_year');
        }
        if ($nameEn === '' || $nameAr === '' || $term < 1 || $maxScore <= 0) {
            throw new RuntimeException('validation_error');
        }
        $id = $this->repo->create($yearId, $nameEn, $nameAr, $term, $maxScore, $weight);
        ActivityLogger::log('exam.create', 'exams', $id, "Exam '{$nameEn}' created");
        return $id;
    }

    public function updateExam(int $id, string $nameEn, string $nameAr, int $term, float $maxScore, float $weight): void
    {
        if ($nameEn === '' || $nameAr === '' || $term < 1 || $maxScore <= 0) {
            throw new RuntimeException('validation_error');
        }
        $this->repo->update($id, $nameEn, $nameAr, $term, $maxScore, $weight);
        ActivityLogger::log('exam.update', 'exams', $id, "Exam '{$nameEn}' updated");
    }

    /**
     * REQ-32.8: an exam that already carries marks or retake attempts is part of
     * the record. Deleting it would take the learners' results with it, so it is
     * refused; the exam is deactivated instead and stops being offered.
     */
    public function deleteExam(int $id): void
    {
        if ($this->repo->hasRecordedResults($id)) {
            throw new RuntimeException('has_results');
        }
        $this->repo->delete($id);
        ActivityLogger::log('exam.delete', 'exams', $id, null);
    }

    // ── Scores ───────────────────────────────────────────────────────────────

    /**
     * Bulk-save scores for an exam+class from the grade-entry form.
     * $scores = [ studentId => ['subject_id' => int, 'score' => float|null, 'notes' => string|null] ]
     */
    public function saveScores(int $examId, int $classId, array $scores, ?int $userId, ?string $reason = null): void
    {
        $exam = $this->repo->find($examId);
        if ($exam === null) {
            throw new RuntimeException('exam_not_found');
        }

        $yearId = (int) $exam['academic_year_id'];
        if ($yearId !== AcademicYearContext::activeYearId() || AcademicYearContext::isClosed()) {
            throw new RuntimeException('validation_error');
        }
        $class = (new \App\Repositories\ClassRepository())->find($classId);
        if ($class === null || (int) $class['academic_year_id'] !== $yearId) {
            throw new RuntimeException('validation_error');
        }
        $subjects = $this->repo->subjectsForClass($classId, $yearId);
        $subjectIds = array_map('intval', array_column($subjects, 'id'));
        $roster = $this->repo->scoresForExamClass($examId, $classId);
        $validated = [];

        foreach ($scores as $studentId => $entry) {
            if (!is_array($entry) || !isset($roster[$studentId])) {
                throw new RuntimeException('validation_error');
            }
            $subjectId = filter_var($entry['subject_id'] ?? null, FILTER_VALIDATE_INT);
            if (!in_array($subjectId, $subjectIds, true)) {
                throw new RuntimeException('validation_error');
            }
            $rawScore = $entry['score'] ?? '';
            if ($rawScore !== '' && $rawScore !== null &&
                (!is_scalar($rawScore) || !is_numeric($rawScore) || !is_finite((float) $rawScore)
                 || (float) $rawScore < 0 || (float) $rawScore > (float) $exam['max_score'])) {
                throw new RuntimeException('validation_error');
            }
            if (isset($entry['notes']) && !is_string($entry['notes'])) {
                throw new RuntimeException('validation_error');
            }
            $score = $rawScore !== '' && $rawScore !== null ? (float) $rawScore : null;
            $notes = isset($entry['notes']) && trim((string) $entry['notes']) !== ''
                ? trim((string) $entry['notes']) : null;
            $validated[] = [(int) $studentId, $subjectId, $score, $notes];
        }

        // A change to an already recorded sitting is a correction: it needs a
        // reason and leaves its own record. The comparison is against the first
        // sitting (base_score), never against a retake-selected result, so a
        // retake can never make the sheet's own mark look changed.
        $existing = $this->repo->currentBaseScores($examId);
        $changes = [];
        foreach ($validated as [$studentId, $subjectId, $score, $notes]) {
            $key = $studentId . ':' . $subjectId;
            if (!array_key_exists($key, $existing)) {
                continue;
            }
            $old = $existing[$key];
            $changed = $old === null
                ? $score !== null
                : ($score === null || abs($old - $score) > 0.001);
            if ($changed) {
                $changes[] = [$studentId, $subjectId, $old, $score];
            }
        }

        $reason = $reason === null ? '' : trim($reason);
        if ($changes !== [] && mb_strlen($reason) < 5) {
            throw new RuntimeException('correction_reason_required');
        }
        if (mb_strlen($reason) > 500) {
            throw new RuntimeException('correction_reason_required');
        }

        DbTransaction::run(function () use ($validated, $changes, $examId, $classId, $userId, $reason): void {
            foreach ($validated as [$studentId, $subjectId, $score, $notes]) {
                $this->repo->upsertScore($examId, $studentId, $subjectId, $score, $notes, $userId);
                // The sheet records the first sitting. A retake selected a
                // different effective result, so recompute it from the evidence
                // rather than letting the typed value overwrite it.
                $this->repo->setBaseScore($examId, $studentId, $subjectId, $score);
                $this->retakes->recompute($examId, $studentId, $subjectId, $userId);
            }
            foreach ($changes as [$studentId, $subjectId, $old, $score]) {
                $this->repo->logCorrection($examId, $studentId, $subjectId, $old, $score, $reason, $userId);
            }
            ActivityLogger::log('exam.scores_saved', 'exams', $examId,
                sprintf('Scores saved for exam #%d, class #%d', $examId, $classId));
        });
    }

    /** @return list<array<string,mixed>> */
    public function corrections(int $examId, ?int $studentId = null): array
    {
        return $this->repo->correctionsFor($examId, $studentId);
    }

    // ── Reporting ────────────────────────────────────────────────────────────

    public function getExamsForYear(int $yearId): array
    {
        return $this->repo->allForYear($yearId);
    }

    /** The grading scale currently in force, for the score-entry legend. */
    public function activeScale(): ?array
    {
        return $this->calculator->scale();
    }

    /**
     * Score-entry sheet with percentage and band resolved per student, so the
     * person entering marks can see what the mark they just typed means.
     * A student with no mark keeps a null percentage -- never a zero.
     */
    public function getScoreSheet(int $examId, int $classId, ?int $subjectId = null): array
    {
        $exam = $this->repo->find($examId);
        $sheet = $this->repo->scoresForExamClass($examId, $classId, $subjectId);
        if ($exam === null) {
            return $sheet;
        }

        $scale = $this->calculator->scale();
        foreach ($sheet as $studentId => $row) {
            $description = $this->calculator->describe($row['score'] ?? null, $exam['max_score'], $scale);
            $sheet[$studentId]['max_score'] = $exam['max_score'];
            $sheet[$studentId]['percentage'] = $description['percentage'];
            $sheet[$studentId]['band_label'] = $description['band_label'];
            $sheet[$studentId]['is_passing'] = $description['is_passing'];
        }

        return $sheet;
    }

    /**
     * Class ranking over the full enrolled roster.
     *
     * Every active enrollment is a row. Students with marked assessments are
     * ranked by the shared weighted-average calculator; students with no
     * recorded mark are kept in a separate, clearly labelled section and are
     * never ranked or averaged as zero. A student who has never been marked
     * is a real member of the class, not a missing join.
     */
    public function getClassRanking(int $classId, int $yearId): array
    {
        $scale = $this->calculator->scale();

        $grouped = [];
        foreach ($this->repo->rankingRows($classId, $yearId) as $row) {
            $grouped[(int) $row['student_id']][] = $row;
        }

        $ranking = [];
        foreach ($this->repo->rosterForClass($classId, $yearId) as $student) {
            $studentId = (int) $student['student_id'];
            $entries = $grouped[$studentId] ?? [];
            $percentage = $entries !== [] ? $this->calculator->weightedPercentage($entries) : null;

            if ($percentage === null) {
                $ranking[] = [
                    'student_id' => $studentId,
                    'full_name' => (string) $student['full_name'],
                    'student_code' => (string) $student['student_code'],
                    'weighted_avg' => null,
                    'band_label' => null,
                    'gpa_point' => null,
                    'is_passing' => null,
                    'scored' => false,
                    'rank' => null,
                ];
                continue;
            }

            $description = $this->calculator->describePercentage($percentage, $scale);
            $ranking[] = [
                'student_id' => $studentId,
                'full_name' => (string) $student['full_name'],
                'student_code' => (string) $student['student_code'],
                'weighted_avg' => $percentage,
                'band_label' => $description['band_label'],
                'gpa_point' => $description['gpa_point'],
                'is_passing' => $description['is_passing'],
                'scored' => true,
                'rank' => null,
            ];
        }

        usort($ranking, static function (array $a, array $b): int {
            if ($a['scored'] !== $b['scored']) {
                return $a['scored'] ? -1 : 1;
            }
            if ($a['scored']) {
                return (float) $b['weighted_avg'] <=> (float) $a['weighted_avg'];
            }

            return strcmp((string) $a['full_name'], (string) $b['full_name']);
        });

        // Competition ranking: equal averages share a rank, and the next
        // distinct average takes the position after the tie (1, 2, 2, 4).
        $position = 0;
        $rank = 0;
        $previous = null;
        foreach ($ranking as &$row) {
            $position++;
            if (!$row['scored']) {
                $row['rank'] = null;
                continue;
            }
            if ($previous === null || (float) $row['weighted_avg'] !== (float) $previous) {
                $rank = $position;
                $previous = $row['weighted_avg'];
            }
            $row['rank'] = $rank;
        }
        unset($row);

        return $ranking;
    }

    public function getStudentScoreGrid(int $studentId, int $yearId): array
    {
        return $this->repo->scoreGridForStudent($studentId, $yearId);
    }

    /**
     * Everything a report card or transcript prints, in one place:
     * per-exam rows, per-subject weighted results, and the overall result.
     * Both the PDF and any future transcript view read this shape, so the
     * printed grade and the stored configuration are always the same answer.
     *
     * @return array{
     *   grid: array<int, array<int, array<string,mixed>>>,
     *   subjects: array<int, array<string,mixed>>,
     *   overall: array<string,mixed>,
     *   scale: ?array
     * }
     */
    public function getStudentReport(int $studentId, int $yearId): array
    {
        $grid = $this->repo->scoreGridForStudent($studentId, $yearId);
        $scale = $this->calculator->scale();

        $subjects = [];
        $allEntries = [];

        foreach ($grid as $subjectId => $examRows) {
            $entries = [];
            $first = null;

            foreach ($examRows as $examId => $row) {
                $first ??= $row;
                $description = $this->calculator->describe(
                    $row['score'] ?? null,
                    $row['max_score'] ?? null,
                    $scale
                );
                $grid[$subjectId][$examId]['percentage'] = $description['percentage'];
                $grid[$subjectId][$examId]['band_label'] = $description['band_label'];
                $grid[$subjectId][$examId]['is_passing'] = $description['is_passing'];

                $entries[] = $row;
                $allEntries[] = $row;
            }

            $subjectPercentage = $this->calculator->weightedPercentage($entries);
            $subjectDescription = $this->calculator->describePercentage($subjectPercentage, $scale);

            $subjects[] = [
                'subject_id' => (int) $subjectId,
                'subject_en' => $first['subject_en'] ?? '',
                'subject_ar' => $first['subject_ar'] ?? '',
                'exam_count' => count($examRows),
                'percentage' => $subjectPercentage,
                'band_label' => $subjectDescription['band_label'],
                'gpa_point'  => $subjectDescription['gpa_point'],
                'is_passing' => $subjectDescription['is_passing'],
            ];
        }

        return [
            'grid'     => $grid,
            'subjects' => $subjects,
            'overall'  => $this->calculator->describePercentage(
                $this->calculator->weightedPercentage($allEntries),
                $scale
            ),
            'scale'    => $scale,
        ];
    }
}
