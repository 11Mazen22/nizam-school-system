<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CurriculumRepository;
use App\Repositories\RubricRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Nizam -- classroom-performance rubrics.
 *
 * A rubric is a named set of criteria and named levels. An observation records
 * what a teacher saw, on a date, for a class, against one rubric. It produces a
 * description of performance, not a mark: nothing here writes to assessments,
 * computes a subject grade or feeds a term result. The distinction is enforced
 * by the tables (this service cannot reach `assessments`) and stated on screen.
 *
 * Observations move draft -> final once. A final observation is history: it
 * cannot be reopened or rewritten, so a later observation is a new record.
 */
final class RubricService
{
    public const ERR_YEAR = 'year';
    public const ERR_NAME = 'name';
    public const ERR_CRITERIA = 'criteria';
    public const ERR_CRITERION_NAME = 'criterion_name';
    public const ERR_SUBJECT = 'subject';
    public const ERR_GRADE = 'grade';
    public const ERR_NOT_FOUND = 'not_found';
    public const ERR_INACTIVE = 'inactive';
    public const ERR_CLASS = 'class';
    public const ERR_OBSERVED_ON = 'observed_on';
    public const ERR_NOTES = 'notes';
    public const ERR_STATE = 'state';
    public const ERR_LEVEL = 'level';
    public const ERR_STUDENT = 'student';
    public const ERR_EMPTY = 'empty';
    public const ERR_LESSON = 'curriculum_lesson';

    /** The default four-point scale, stored per rubric so a school can rename it. */
    public const LEVELS = [
        ['code' => 'emerging', 'en' => 'Emerging', 'ar' => 'مبتدئ', 'score' => 1],
        ['code' => 'developing', 'en' => 'Developing', 'ar' => 'نامٍ', 'score' => 2],
        ['code' => 'secure', 'en' => 'Secure', 'ar' => 'متمكن', 'score' => 3],
        ['code' => 'exemplary', 'en' => 'Exemplary', 'ar' => 'متميز', 'score' => 4],
    ];

    public const MAX_CRITERIA = 8;

    private RubricRepository $repository;
    private CurriculumRepository $curriculum;

    public function __construct(?RubricRepository $repository = null, ?CurriculumRepository $curriculum = null)
    {
        $this->repository = $repository ?? new RubricRepository();
        $this->curriculum = $curriculum ?? new CurriculumRepository();
    }

    /** @return array{templates:list<array<string,mixed>>,observations:list<array<string,mixed>>} */
    public function index(int $yearId, ?int $classId = null, ?int $rubricId = null): array
    {
        return [
            'templates' => $this->repository->templatesForYear($yearId),
            'observations' => array_map(
                fn (array $row): array => $this->decorateObservation($row),
                $this->repository->observationsForYear($yearId, $classId, $rubricId)
            ),
        ];
    }

    /**
     * Create a rubric with its criteria and its scale.
     *
     * @return int the rubric id
     */
    public function createTemplate(int $yearId, array $input, ?int $actorId): int
    {
        $nameEn = $this->text($input['name_en'] ?? '', 150);
        $nameAr = $this->text($input['name_ar'] ?? '', 150);
        if ($nameEn === null || mb_strlen($nameEn) < 3 || $nameAr === null || mb_strlen($nameAr) < 3) {
            throw new RuntimeException(self::ERR_NAME);
        }

        $criteria = [];
        $rawCriteria = $input['criteria'] ?? [];
        if (!is_array($rawCriteria)) {
            throw new RuntimeException(self::ERR_CRITERIA);
        }
        foreach ($rawCriteria as $pair) {
            if (!is_array($pair)) {
                continue;
            }
            $en = $this->text($pair['name_en'] ?? '', 160);
            $ar = $this->text($pair['name_ar'] ?? '', 160);
            if ($en === null && $ar === null) {
                continue;
            }
            if ($en === null || $ar === null) {
                throw new RuntimeException(self::ERR_CRITERION_NAME);
            }
            $criteria[] = ['en' => $en, 'ar' => $ar];
        }
        if (count($criteria) < 2 || count($criteria) > self::MAX_CRITERIA) {
            throw new RuntimeException(self::ERR_CRITERIA);
        }

        $subjectId = (int) ($input['subject_id'] ?? 0) ?: null;

        if ($subjectId !== null && (new \App\Repositories\SubjectRepository())->find($subjectId) === null) {
            throw new RuntimeException(self::ERR_SUBJECT);
        }

        $gradeId = (int) ($input['grade_id'] ?? 0) ?: null;
        if ($gradeId !== null) {
            $stmt = \App\Database::connection()->prepare('SELECT COUNT(*) FROM grades WHERE id = :id');
            $stmt->execute(['id' => $gradeId]);
            if ((int) $stmt->fetchColumn() === 0) {
                throw new RuntimeException(self::ERR_GRADE);
            }
        }

        $rubricId = DbTransaction::run(function () use ($yearId, $nameEn, $nameAr, $input, $subjectId, $gradeId, $criteria, $actorId): int {
            $id = $this->repository->createTemplate([
                'year' => $yearId,
                'name_en' => $nameEn,
                'name_ar' => $nameAr,
                'desc_en' => $this->text($input['description_en'] ?? '', 2000),
                'desc_ar' => $this->text($input['description_ar'] ?? '', 2000),
                'subject' => $subjectId,
                'grade' => $gradeId,
                'created_by' => $actorId,
            ]);
            $order = 1;
            foreach ($criteria as $criterion) {
                $this->repository->addCriterion($id, $order++, $criterion['en'], $criterion['ar']);
            }
            foreach (self::LEVELS as $level) {
                $this->repository->addLevel($id, $level['code'], $level['en'], $level['ar'], $level['score']);
            }

            return $id;
        });

        ActivityLogger::log('rubric.create', 'rubric_templates', $rubricId, sprintf(
            'Rubric created with %d criteria',
            count($criteria)
        ), [
            'criteria' => array_map(static fn (array $c): string => $c['en'], $criteria),
            'subject' => $subjectId,
            'grade' => $gradeId,
        ]);

        return $rubricId;
    }

    public function archive(int $rubricId, ?int $actorId): void
    {
        $rubric = $this->repository->findTemplate($rubricId);
        if ($rubric === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (!(int) $rubric['is_active']) {
            throw new RuntimeException(self::ERR_STATE);
        }

        $this->repository->setTemplateActive($rubricId, false);

        ActivityLogger::log('rubric.archive', 'rubric_templates', $rubricId, 'Rubric archived', ['actor' => $actorId]);
    }

    /**
     * Record one observation. The rubric must be active for the year and the
     * class must belong to it; the date cannot be in the future.
     */
    public function createObservation(int $yearId, array $input, ?int $actorId): int
    {
        $rubricId = (int) ($input['rubric_id'] ?? 0);
        $rubric = $this->repository->findTemplate($rubricId);
        if ($rubric === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (!(int) $rubric['is_active'] || (int) $rubric['academic_year_id'] !== $yearId) {
            throw new RuntimeException(self::ERR_INACTIVE);
        }

        $classId = (int) ($input['class_id'] ?? 0);
        $class = $this->classInYear($classId, $yearId);
        if ($class === null) {
            throw new RuntimeException(self::ERR_CLASS);
        }

        $observedOn = trim((string) ($input['observed_on'] ?? ''));
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $observedOn);
        if ($date === false || $date->format('Y-m-d') !== $observedOn) {
            throw new RuntimeException(self::ERR_OBSERVED_ON);
        }
        if ($observedOn > date('Y-m-d')) {
            throw new RuntimeException(self::ERR_OBSERVED_ON);
        }

        $notes = $this->text($input['notes'] ?? '', 2000);

        $subjectId = (int) ($input['subject_id'] ?? 0) ?: null;

        // A lesson can only be attached when the observation names the subject
        // and the lesson belongs to an approved plan for the class's own grade
        // in this year. Anything else is refused, never silently dropped.
        $lessonId = (int) ($input['curriculum_lesson_id'] ?? 0) ?: null;
        if ($lessonId !== null) {
            $lesson = $this->curriculum->lessonContext($lessonId);
            if ($subjectId === null
                || $lesson === null
                || (int) $lesson['academic_year_id'] !== $yearId
                || (int) $lesson['subject_id'] !== $subjectId
                || (int) $lesson['grade_id'] !== (int) ($class['grade_id'] ?? 0)
                || $lesson['status'] !== 'approved') {
                throw new RuntimeException(self::ERR_LESSON);
            }
        }

        $id = $this->repository->createObservation([
            'year' => $yearId,
            'rubric' => $rubricId,
            'class' => $classId,
            'subject' => $subjectId,
            'lesson' => $lessonId,
            'teacher' => (int) ($input['teacher_id'] ?? 0) ?: null,
            'observed' => $observedOn,
            'notes' => $notes,
            'created_by' => $actorId,
        ]);

        ActivityLogger::log('rubric.observe', 'rubric_observations', $id, sprintf(
            'Classroom observation %s recorded for class %s',
            $rubricId,
            $classId
        ), ['rubric' => $rubricId, 'class' => $classId, 'observed_on' => $observedOn]);

        return $id;
    }

    /**
     * The observation sheet: rubric, roster, levels and what has been recorded.
     *
     * @return array<string,mixed>
     */
    public function sheet(int $id, bool $canManage): array
    {
        $observation = $this->repository->findObservation($id);
        if ($observation === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        $rubric = $this->repository->findTemplate((int) $observation['rubric_id']);
        if ($rubric === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }

        $criteria = $this->repository->criteriaFor((int) $rubric['id']);
        $levels = $this->repository->levelsFor((int) $rubric['id']);
        $scores = $this->repository->scoresFor($id);

        $byStudent = [];
        foreach ($scores as $score) {
            $byStudent[(int) $score['student_id']][(int) $score['criterion_id']] = $score;
        }

        $maxScore = 0;
        foreach ($levels as $level) {
            $maxScore = max($maxScore, (int) $level['score']);
        }

        $roster = $this->roster((int) $observation['class_id'], (int) $observation['academic_year_id']);
        $students = [];
        $levelCounts = array_fill_keys(array_map(static fn (array $l): int => (int) $l['score'], $levels), 0);
        $sum = 0.0;
        $count = 0;

        foreach ($roster as $student) {
            $sid = (int) $student['id'];
            $studentScores = $byStudent[$sid] ?? [];
            $studentSum = 0;
            $scored = 0;
            foreach ($criteria as $criterion) {
                $row = $studentScores[(int) $criterion['id']] ?? null;
                if ($row !== null) {
                    $studentSum += (int) $row['score'];
                    $scored++;
                    $bucket = (int) $row['score'];
                    if (isset($levelCounts[$bucket])) {
                        $levelCounts[$bucket]++;
                    } else {
                        $levelCounts[$bucket] = 1;
                    }
                }
            }
            $students[] = [
                'id' => $sid,
                'full_name' => (string) $student['full_name'],
                'student_code' => (string) $student['student_code'],
                'scores' => $studentScores,
                'scored' => $scored,
                'average' => $scored === 0 ? null : round($studentSum / $scored, 2),
            ];
            $sum += $studentSum;
            $count += $scored;
        }
        ksort($levelCounts);

        return [
            'observation' => $this->decorateObservation($observation),
            'rubric' => $rubric,
            'criteria' => $criteria,
            'levels' => $levels,
            'students' => $students,
            'max_score' => $maxScore,
            'summary' => [
                'scored_students' => count(array_filter($students, static fn (array $s): bool => $s['scored'] > 0)),
                'roster' => count($students),
                'average' => $count === 0 ? null : round($sum / $count, 2),
                'level_counts' => $levelCounts,
            ],
            'editable' => $canManage && (string) $observation['status'] === 'draft',
            'canManage' => $canManage,
        ];
    }

    /**
     * Save one observation's scores. A student's row is replaced atomically; the
     * observation keeps its identity and its recorded date.
     *
     * @param array<int|string, array<int|string, string>> $levels student id => criterion id => level id
     */
    public function saveScores(int $id, array $levels, ?int $actorId): int
    {
        $observation = $this->repository->findObservation($id);
        if ($observation === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if ((string) $observation['status'] !== 'draft') {
            throw new RuntimeException(self::ERR_STATE);
        }

        $rubricId = (int) $observation['rubric_id'];
        $validLevels = $this->repository->levelIds($rubricId);
        if ($validLevels === []) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        $levelScores = [];
        foreach ($this->repository->levelsFor($rubricId) as $level) {
            $levelScores[(int) $level['id']] = (int) $level['score'];
        }

        $criteria = $this->repository->criterionIds($rubricId);
        $criteriaSet = array_fill_keys($criteria, true);

        $clean = [];
        foreach ($levels as $studentId => $criterionLevels) {
            $studentId = (int) $studentId;
            if (!is_array($criterionLevels)) {
                continue;
            }
            $row = [];
            foreach ($criterionLevels as $criterionId => $levelId) {
                $criterionId = (int) $criterionId;
                $levelId = (int) $levelId;
                if ($levelId === 0) {
                    continue;
                }
                if (!isset($criteriaSet[$criterionId]) || !isset($validLevels[$levelId])) {
                    throw new RuntimeException(self::ERR_LEVEL);
                }
                $row[$criterionId] = ['level_id' => $levelId, 'score' => $levelScores[$levelId]];
            }
            if ($row === []) {
                continue;
            }
            if (!$this->repository->studentInClass($studentId, (int) $observation['class_id'], (int) $observation['academic_year_id'])) {
                throw new RuntimeException(self::ERR_STUDENT);
            }
            $clean[$studentId] = $row;
        }

        if ($clean === []) {
            throw new RuntimeException(self::ERR_EMPTY);
        }

        DbTransaction::run(function () use ($id, $clean): void {
            foreach ($clean as $studentId => $row) {
                $this->repository->replaceStudentScores($id, $studentId, $row);
            }
        });

        ActivityLogger::log('rubric.score', 'rubric_observations', $id, sprintf(
            'Observation scores saved for %d students',
            count($clean)
        ), ['students' => count($clean), 'actor' => $actorId]);

        return count($clean);
    }

    public function finalise(int $id, ?int $actorId): void
    {
        $observation = $this->repository->findObservation($id);
        if ($observation === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if ((string) $observation['status'] !== 'draft') {
            throw new RuntimeException(self::ERR_STATE);
        }
        if ((int) $observation['scored_students'] === 0) {
            throw new RuntimeException(self::ERR_EMPTY);
        }

        $this->repository->finalise($id, $actorId);

        ActivityLogger::log('rubric.finalise', 'rubric_observations', $id, 'Classroom observation finalised', [
            'scored_students' => (int) $observation['scored_students'],
            'actor' => $actorId,
        ]);
    }

    /**
     * A student's observed history, with each observation expressed as a
     * percentage of the rubric's own maximum so different scales stay readable.
     *
     * @return array{rows:list<array<string,mixed>>,average:float|null,observations:int}
     */
    public function forStudent(int $studentId, int $yearId): array
    {
        $rows = [];
        $total = 0.0;
        $n = 0;
        foreach ($this->repository->forStudent($studentId, $yearId) as $row) {
            $max = (int) ($row['max_score'] ?? 0);
            $avg = (float) $row['avg_score'];
            $percent = $max > 0 ? round($avg / $max * 100, 1) : null;
            if ($percent !== null) {
                $total += $percent;
                $n++;
            }
            $rows[] = $row + ['percent' => $percent, 'is_final' => (string) $row['status'] === 'final'];
        }

        return [
            'rows' => $rows,
            'average' => $n === 0 ? null : round($total / $n, 1),
            'observations' => count($rows),
        ];
    }

    /** @return list<array<string,mixed>> */
    public function classesForYear(int $yearId): array
    {
        $stmt = \App\Database::connection()->prepare(
            'SELECT c.id, c.name, g.name_en AS grade_name_en, g.name_ar AS grade_name_ar
             FROM classes c JOIN grades g ON g.id = c.grade_id
             WHERE c.academic_year_id = :year AND c.is_active = 1
             ORDER BY g.sort_order ASC, c.name ASC'
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function subjects(): array
    {
        $stmt = \App\Database::connection()->query('SELECT id, name_en, name_ar FROM subjects WHERE is_active = 1 ORDER BY name_en ASC');

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function grades(): array
    {
        $stmt = \App\Database::connection()->query('SELECT id, name_en, name_ar FROM grades ORDER BY sort_order ASC, id ASC');

        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function teachers(): array
    {
        $stmt = \App\Database::connection()->query(
            "SELECT id, full_name FROM teachers WHERE status = 'active' ORDER BY full_name ASC LIMIT 300"
        );

        return $stmt->fetchAll() ?: [];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function decorateObservation(array $row): array
    {
        $row['is_final'] = (string) $row['status'] === 'final';
        $row['avg_score'] = $row['avg_score'] === null ? null : round((float) $row['avg_score'], 2);

        return $row;
    }

    /** @return list<array<string,mixed>> */
    private function roster(int $classId, int $yearId): array
    {
        $stmt = \App\Database::connection()->prepare(
            "SELECT s.id, s.student_code, s.full_name
             FROM students s
             JOIN student_enrollments e ON e.student_id = s.id
             WHERE e.class_id = :class AND e.academic_year_id = :year
               AND e.status IN ('active', 'repeated')
             ORDER BY s.full_name ASC"
        );
        $stmt->execute(['class' => $classId, 'year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    private function classInYear(int $classId, int $yearId): ?array
    {
        if ($classId <= 0) {
            return null;
        }
        $stmt = \App\Database::connection()->prepare(
            'SELECT id, name, grade_id FROM classes WHERE id = :id AND academic_year_id = :year AND is_active = 1'
        );
        $stmt->execute(['id' => $classId, 'year' => $yearId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    private function text(mixed $raw, int $limit): ?string
    {
        $value = trim((string) $raw);

        return $value === '' ? null : mb_substr($value, 0, $limit);
    }
}
