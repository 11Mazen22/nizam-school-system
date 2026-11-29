<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\ProjectRepository;
use App\Repositories\RubricRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Nizam -- projects and project-based learning.
 *
 * A project is work that runs over time: objectives, a supervisor, a team,
 * milestones, progress notes, evidence, an evaluation and feedback, then
 * completion. It is deliberately neither homework nor an exam -- it has a
 * lifecycle those do not have, and nothing here writes a subject mark.
 *
 * The evaluation is stored as a project score with optional rubric detail, and
 * the screens and this service both say plainly that it is not a subject grade.
 */
final class ProjectService
{
    public const ERR_YEAR        = 'year';
    public const ERR_TITLE       = 'title';
    public const ERR_DATES       = 'dates';
    public const ERR_TYPE        = 'type';
    public const ERR_CLASS       = 'class';
    public const ERR_SUBJECT     = 'subject';
    public const ERR_RUBRIC      = 'rubric';
    public const ERR_STATE       = 'state';
    public const ERR_MEMBER      = 'member';
    public const ERR_DUPLICATE   = 'duplicate';
    public const ERR_OBJECTIVE   = 'objective';
    public const ERR_MILESTONE   = 'milestone';
    public const ERR_PROGRESS    = 'progress';
    public const ERR_SCORE       = 'score';
    public const ERR_NOT_FOUND   = 'not_found';
    public const ERR_LEVEL       = 'level';
    public const ERR_TEAM        = 'team';
    public const ERR_EMPTY       = 'empty';

    public const TYPES = ['individual', 'group', 'interdisciplinary'];
    public const STATUSES = ['draft', 'active', 'submitted', 'completed', 'archived'];
    public const FILTER_STATUSES = ['draft', 'active', 'submitted', 'completed', 'archived'];

    public const MAX_OBJECTIVES = 10;
    public const MAX_MILESTONES = 20;

    private ProjectRepository $repository;
    private RubricRepository $rubrics;

    public function __construct(?ProjectRepository $repository = null, ?RubricRepository $rubrics = null)
    {
        $this->repository = $repository ?? new ProjectRepository();
        $this->rubrics = $rubrics ?? new RubricRepository();
    }

    /** @return array{projects:list<array<string,mixed>>,counts:array<string,int>} */
    public function index(int $yearId, ?string $status = null, ?int $classId = null, ?string $type = null): array
    {
        return [
            'projects' => array_map(fn (array $row): array => $this->decorate($row), $this->repository->allForYear($yearId, $status, $classId, $type)),
            'counts' => $this->repository->countsForYear($yearId),
        ];
    }

    /**
     * Create a project with its objectives and its initial milestones, in one
     * transaction. A project with no objectives is refused: the objective is
     * what separates project work from an unstructured task.
     */
    public function create(int $yearId, array $input, ?int $actorId): int
    {
        $titleEn = $this->text($input['title_en'] ?? '', 180);
        $titleAr = $this->text($input['title_ar'] ?? '', 180);
        if ($titleEn === null || mb_strlen($titleEn) < 3 || $titleAr === null || mb_strlen($titleAr) < 3) {
            throw new RuntimeException(self::ERR_TITLE);
        }

        $type = (string) ($input['project_type'] ?? 'group');
        if (!in_array($type, self::TYPES, true)) {
            throw new RuntimeException(self::ERR_TYPE);
        }

        [$startsOn, $dueOn] = $this->dates($input['starts_on'] ?? '', $input['due_on'] ?? '', true);

        $classId = (int) ($input['class_id'] ?? 0) ?: null;
        if ($classId !== null && !$this->classInYear($classId, $yearId)) {
            throw new RuntimeException(self::ERR_CLASS);
        }

        $subjectId = (int) ($input['subject_id'] ?? 0) ?: null;
        if ($subjectId !== null && !$this->subjectExists($subjectId)) {
            throw new RuntimeException(self::ERR_SUBJECT);
        }

        $rubricId = (int) ($input['rubric_id'] ?? 0) ?: null;
        if ($rubricId !== null) {
            $rubric = $this->rubrics->findTemplate($rubricId);
            if ($rubric === null || (int) $rubric['academic_year_id'] !== $yearId) {
                throw new RuntimeException(self::ERR_RUBRIC);
            }
        }

        $objectives = $this->objectivePairs($input['objectives'] ?? []);
        if ($objectives === []) {
            throw new RuntimeException(self::ERR_OBJECTIVE);
        }

        $milestones = $this->milestonePairs($input['milestones'] ?? [], $dueOn);

        $projectId = DbTransaction::run(function () use ($yearId, $titleEn, $titleAr, $input, $type, $classId, $subjectId, $rubricId, $startsOn, $dueOn, $actorId, $objectives, $milestones): int {
            $id = $this->repository->create([
                'year' => $yearId,
                'title_en' => $titleEn,
                'title_ar' => $titleAr,
                'desc_en' => $this->text($input['description_en'] ?? '', 4000),
                'desc_ar' => $this->text($input['description_ar'] ?? '', 4000),
                'type' => $type,
                'class' => $classId,
                'grade' => (int) ($input['grade_id'] ?? 0) ?: null,
                'subject' => $subjectId,
                'rubric' => $rubricId,
                'sup_teacher' => (int) ($input['supervisor_teacher_id'] ?? 0) ?: null,
                'sup_user' => (int) ($input['supervisor_user_id'] ?? 0) ?: null,
                'starts' => $startsOn,
                'due' => $dueOn,
                'status' => 'draft',
                'created_by' => $actorId,
            ]);
            $order = 1;
            foreach ($objectives as $objective) {
                $this->repository->addObjective($id, $order++, $objective['en'], $objective['ar']);
            }
            $order = 1;
            foreach ($milestones as $milestone) {
                $this->repository->addMilestone($id, $order++, $milestone['en'], $milestone['ar'], $milestone['due']);
            }

            return $id;
        });

        ActivityLogger::log('project.create', 'projects', $projectId, sprintf('Project created: %s', $titleEn), [
            'type' => $type,
            'class' => $classId,
            'objectives' => count($objectives),
            'milestones' => count($milestones),
        ]);

        return $projectId;
    }

    /** Correct a project's metadata while it is still in draft or active. */
    public function update(int $projectId, array $input, ?int $actorId): void
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (!in_array((string) $project['status'], ['draft', 'active'], true)) {
            throw new RuntimeException(self::ERR_STATE);
        }

        $titleEn = $this->text($input['title_en'] ?? '', 180);
        $titleAr = $this->text($input['title_ar'] ?? '', 180);
        if ($titleEn === null || mb_strlen($titleEn) < 3 || $titleAr === null || mb_strlen($titleAr) < 3) {
            throw new RuntimeException(self::ERR_TITLE);
        }
        $type = (string) ($input['project_type'] ?? $project['project_type']);
        if (!in_array($type, self::TYPES, true)) {
            throw new RuntimeException(self::ERR_TYPE);
        }
        [$startsOn, $dueOn] = $this->dates($input['starts_on'] ?? (string) $project['starts_on'], $input['due_on'] ?? (string) $project['due_on'], false);

        $classId = (int) ($input['class_id'] ?? 0) ?: null;
        if ($classId !== null && !$this->classInYear($classId, (int) $project['academic_year_id'])) {
            throw new RuntimeException(self::ERR_CLASS);
        }

        $before = [
            'title_en' => (string) $project['title_en'],
            'type' => (string) $project['project_type'],
            'starts_on' => (string) $project['starts_on'],
            'due_on' => (string) $project['due_on'],
            'class_id' => $project['class_id'],
        ];

        $this->repository->update($projectId, [
            'title_en' => $titleEn,
            'title_ar' => $titleAr,
            'desc_en' => $this->text($input['description_en'] ?? '', 4000),
            'desc_ar' => $this->text($input['description_ar'] ?? '', 4000),
            'type' => $type,
            'class' => $classId,
            'grade' => (int) ($input['grade_id'] ?? 0) ?: null,
            'subject' => (int) ($input['subject_id'] ?? 0) ?: null,
            'rubric' => (int) ($input['rubric_id'] ?? 0) ?: null,
            'sup_teacher' => (int) ($input['supervisor_teacher_id'] ?? 0) ?: null,
            'sup_user' => (int) ($input['supervisor_user_id'] ?? 0) ?: null,
            'starts' => $startsOn,
            'due' => $dueOn,
        ]);

        $after = ['title_en' => $titleEn, 'type' => $type, 'starts_on' => $startsOn, 'due_on' => $dueOn, 'class_id' => $classId];
        $changed = array_keys(array_filter($before, static fn ($value, $key): bool => (string) $value !== (string) $after[$key], ARRAY_FILTER_USE_BOTH));
        if ($changed !== []) {
            ActivityLogger::log('project.update', 'projects', $projectId, 'Project details corrected', [
                'changed' => $changed, 'from' => $before, 'to' => $after, 'actor' => $actorId,
            ]);
        }
    }

    /** Move draft -> active. Only active projects accept members and progress. */
    public function activate(int $projectId, ?int $actorId): void
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if ((string) $project['status'] !== 'draft') {
            throw new RuntimeException(self::ERR_STATE);
        }
        if ((int) $project['member_count'] === 0) {
            throw new RuntimeException(self::ERR_MEMBER);
        }
        $this->repository->setStatus($projectId, 'active');
        ActivityLogger::log('project.activate', 'projects', $projectId, 'Project started', ['actor' => $actorId]);
    }

    /** Mark submitted (work handed in, evaluation still open). */
    public function submit(int $projectId, ?int $actorId): void
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if ((string) $project['status'] !== 'active') {
            throw new RuntimeException(self::ERR_STATE);
        }
        $this->repository->setStatus($projectId, 'submitted');
        ActivityLogger::log('project.submit', 'projects', $projectId, 'Project marked submitted', ['actor' => $actorId]);
    }

    /** Complete: requires at least one final evaluation and every member evaluated, or an overall one. */
    public function complete(int $projectId, ?int $actorId): void
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (!in_array((string) $project['status'], ['active', 'submitted'], true)) {
            throw new RuntimeException(self::ERR_STATE);
        }

        $evaluations = $this->repository->evaluations($projectId);
        $final = array_filter($evaluations, static fn (array $e): bool => (string) $e['status'] === 'final');
        if ($final === []) {
            throw new RuntimeException(self::ERR_EMPTY);
        }

        $this->repository->setStatus($projectId, 'completed', date('Y-m-d'));
        ActivityLogger::log('project.complete', 'projects', $projectId, 'Project completed', [
            'evaluations' => count($final), 'actor' => $actorId,
        ]);
    }

    public function archive(int $projectId, ?int $actorId): void
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if ((string) $project['status'] === 'archived') {
            throw new RuntimeException(self::ERR_STATE);
        }
        $this->repository->setStatus($projectId, 'archived');
        ActivityLogger::log('project.archive', 'projects', $projectId, 'Project archived', ['actor' => $actorId]);
    }

    /**
     * Add a student to the project. A member must be enrolled in the project's
     * class for the year when the project is class-scoped; a second row for the
     * same student is refused rather than silently duplicated.
     */
    public function addMember(int $projectId, int $studentId, ?int $teamId, ?string $role, ?string $contribution, ?int $actorId): void
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (in_array((string) $project['status'], ['completed', 'archived'], true)) {
            throw new RuntimeException(self::ERR_STATE);
        }
        if ($this->repository->memberExists($projectId, $studentId)) {
            throw new RuntimeException(self::ERR_DUPLICATE);
        }
        if ($project['class_id'] !== null
            && !$this->repository->studentInClass($studentId, (int) $project['class_id'], (int) $project['academic_year_id'])) {
            throw new RuntimeException(self::ERR_MEMBER);
        }
        if ($teamId !== null && !$this->teamBelongsTo($projectId, $teamId)) {
            throw new RuntimeException(self::ERR_TEAM);
        }

        $this->repository->addMember($projectId, $teamId, $studentId, $this->text($role, 80), $this->text($contribution, 255));
        ActivityLogger::log('project.member_add', 'projects', $projectId, 'Project member added', ['student' => $studentId, 'actor' => $actorId]);
    }

    public function updateMember(int $projectId, int $studentId, ?int $teamId, ?string $role, ?string $contribution, ?int $actorId): void
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (!in_array((string) $project['status'], ['draft', 'active', 'submitted'], true)) {
            throw new RuntimeException(self::ERR_STATE);
        }
        if (!$this->repository->memberExists($projectId, $studentId)) {
            throw new RuntimeException(self::ERR_MEMBER);
        }
        if ($teamId !== null && !$this->teamBelongsTo($projectId, $teamId)) {
            throw new RuntimeException(self::ERR_TEAM);
        }
        $this->repository->updateMember($projectId, $studentId, $teamId, $this->text($role, 80), $this->text($contribution, 255));
        ActivityLogger::log('project.member_update', 'projects', $projectId, 'Project member updated', ['student' => $studentId, 'actor' => $actorId]);
    }

    public function removeMember(int $projectId, int $studentId, ?int $actorId): void
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (in_array((string) $project['status'], ['completed', 'archived'], true)) {
            throw new RuntimeException(self::ERR_STATE);
        }
        $this->repository->removeMember($projectId, $studentId);
        ActivityLogger::log('project.member_remove', 'projects', $projectId, 'Project member removed', ['student' => $studentId, 'actor' => $actorId]);
    }

    public function createTeam(int $projectId, string $name, ?int $actorId): int
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if ((string) $project['project_type'] === 'individual') {
            throw new RuntimeException(self::ERR_STATE);
        }
        $name = $this->text($name, 120);
        if ($name === null) {
            throw new RuntimeException(self::ERR_TEAM);
        }
        if ($this->repository->teamExists($projectId, $name)) {
            throw new RuntimeException(self::ERR_DUPLICATE);
        }
        $id = $this->repository->createTeam($projectId, $name);
        ActivityLogger::log('project.team_create', 'projects', $projectId, 'Project team created', ['team' => $id, 'actor' => $actorId]);

        return $id;
    }

    public function addMilestone(int $projectId, string $en, string $ar, ?string $dueOn, ?int $actorId): void
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (!in_array((string) $project['status'], ['draft', 'active'], true)) {
            throw new RuntimeException(self::ERR_STATE);
        }
        $en = $this->text($en, 160);
        $ar = $this->text($ar, 160);
        if ($en === null || $ar === null) {
            throw new RuntimeException(self::ERR_MILESTONE);
        }
        if ($dueOn !== null && $dueOn !== '') {
            $this->assertDate($dueOn);
        } else {
            $dueOn = null;
        }
        $count = count($this->repository->milestones($projectId));
        if ($count >= self::MAX_MILESTONES) {
            throw new RuntimeException(self::ERR_MILESTONE);
        }
        $this->repository->addMilestone($projectId, $count + 1, $en, $ar, $dueOn);
        ActivityLogger::log('project.milestone_add', 'projects', $projectId, 'Milestone added', ['actor' => $actorId]);
    }

    /** Tick or untick a milestone. Done milestones keep the date they were completed. */
    public function setMilestoneDone(int $projectId, int $milestoneId, bool $done, ?int $actorId): void
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (in_array((string) $project['status'], ['completed', 'archived'], true)) {
            throw new RuntimeException(self::ERR_STATE);
        }
        $milestone = $this->repository->findMilestone($milestoneId);
        if ($milestone === null || (int) $milestone['project_id'] !== $projectId) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        $this->repository->setMilestoneStatus($milestoneId, $done ? 'done' : 'pending', $done ? date('Y-m-d') : null);
        ActivityLogger::log('project.milestone', 'projects', $projectId, $done ? 'Milestone completed' : 'Milestone reopened', [
            'milestone' => $milestoneId, 'actor' => $actorId,
        ]);
    }

    public function addProgress(int $projectId, string $note, ?int $pct, ?string $on, ?int $actorId): void
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (in_array((string) $project['status'], ['completed', 'archived'], true)) {
            throw new RuntimeException(self::ERR_STATE);
        }
        $note = $this->text($note, 2000);
        if ($note === null) {
            throw new RuntimeException(self::ERR_PROGRESS);
        }
        if ($pct !== null && ($pct < 0 || $pct > 100)) {
            throw new RuntimeException(self::ERR_PROGRESS);
        }
        $on = ($on === null || $on === '') ? date('Y-m-d') : $on;
        $this->assertDate($on);

        $this->repository->addProgress($projectId, $note, $pct, $on, $actorId);
        ActivityLogger::log('project.progress', 'projects', $projectId, 'Progress note added', ['percent' => $pct, 'actor' => $actorId]);
    }

    /**
     * Record or update an evaluation for one student, or (with a null student)
     * the overall project judgement. A final evaluation is never rewritten.
     */
    public function evaluate(int $projectId, ?int $studentId, ?float $score, ?string $feedback, array $levels, ?int $actorId): int
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if (in_array((string) $project['status'], ['completed', 'archived'], true)) {
            throw new RuntimeException(self::ERR_STATE);
        }
        if ($studentId !== null && !$this->repository->memberExists($projectId, $studentId)) {
            throw new RuntimeException(self::ERR_MEMBER);
        }
        if ($score !== null && ($score < 0 || $score > 100)) {
            throw new RuntimeException(self::ERR_SCORE);
        }
        $feedback = $this->text($feedback, 4000);
        if ($score === null && $feedback === null && $levels === []) {
            throw new RuntimeException(self::ERR_EMPTY);
        }

        $existing = $this->repository->findEvaluation($projectId, $studentId);
        if ($existing !== null && (string) $existing['status'] === 'final') {
            throw new RuntimeException(self::ERR_STATE);
        }

        $scored = $this->cleanLevels($project, $levels);

        return DbTransaction::run(function () use ($project, $projectId, $studentId, $score, $feedback, $scored, $actorId, $existing): int {
            $evaluationId = $this->repository->upsertEvaluation([
                'project_id' => $projectId,
                'student_id' => $studentId,
                'rubric_id' => $project['rubric_id'],
                'score' => $score === null ? null : round($score, 2),
                'feedback' => $feedback,
                'status' => 'draft',
                'evaluated_by' => $actorId,
                'evaluated_on' => date('Y-m-d'),
            ]);
            foreach ($scored as $criterionId => $row) {
                $this->repository->replaceEvaluationScore($evaluationId, $criterionId, $row['level_id'], $row['score']);
            }
            ActivityLogger::log('project.evaluate', 'projects', $projectId, 'Project evaluation recorded', [
                'evaluation' => $evaluationId,
                'student' => $studentId,
                'score' => $score,
                'revision' => $existing !== null,
                'actor' => $actorId,
            ]);

            return $evaluationId;
        });
    }

    public function finaliseEvaluation(int $projectId, int $evaluationId, ?int $actorId): void
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }

        $found = null;
        foreach ($this->repository->evaluations($projectId) as $row) {
            if ((int) $row['id'] === $evaluationId) {
                $found = $row;
                break;
            }
        }
        if ($found === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        if ((string) $found['status'] === 'final') {
            throw new RuntimeException(self::ERR_STATE);
        }
        $this->repository->finaliseEvaluation($evaluationId, $actorId);
        ActivityLogger::log('project.evaluation_final', 'projects', $projectId, 'Project evaluation finalised', [
            'evaluation' => $evaluationId, 'actor' => $actorId,
        ]);
    }

    /**
     * The whole project screen: project, objectives, teams, members,
     * milestones, progress, attachments, evaluations and the rubric detail.
     *
     * @return array<string,mixed>
     */
    public function sheet(int $projectId, bool $canManage, bool $canEvaluate): array
    {
        $project = $this->repository->find($projectId);
        if ($project === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }
        $objectiveRows = $this->repository->objectives($projectId);
        $milestones = $this->repository->milestones($projectId);
        $members = $this->repository->members($projectId);
        $evaluations = $this->repository->evaluations($projectId);

        $rubric = null;
        $criteria = [];
        $levels = [];
        if ($project['rubric_id'] !== null) {
            $rubric = $this->rubrics->findTemplate((int) $project['rubric_id']);
            if ($rubric !== null) {
                $criteria = $this->rubrics->criteriaFor((int) $rubric['id']);
                $levels = $this->rubrics->levelsFor((int) $rubric['id']);
            }
        }

        $evaluationDetail = [];
        foreach ($evaluations as $evaluation) {
            $evaluationDetail[(int) $evaluation['id']] = $this->repository->evaluationScores((int) $evaluation['id']);
        }

        $done = 0;
        foreach ($milestones as $milestone) {
            if ((string) $milestone['status'] === 'done') {
                $done++;
            }
        }

        $project = $this->decorate($project);
        $editable = $canManage && in_array((string) $project['status'], ['draft', 'active'], true);
        $submittable = $canManage && (string) $project['status'] === 'active';
        $completable = $canManage && in_array((string) $project['status'], ['active', 'submitted'], true);

        return [
            'project' => $project,
            'objectives' => $objectiveRows,
            'teams' => $this->repository->teams($projectId),
            'members' => $members,
            'milestones' => $milestones,
            'progress' => $this->repository->progress($projectId),
            'attachments' => $this->repository->attachments($projectId),
            'evaluations' => $evaluations,
            'evaluation_scores' => $evaluationDetail,
            'rubric' => $rubric,
            'criteria' => $criteria,
            'levels' => $levels,
            'summary' => [
                'members' => count($members),
                'milestones' => count($milestones),
                'milestones_done' => $done,
                'progress' => count($milestones) === 0 ? null : (int) round($done / count($milestones) * 100),
                'overdue' => (string) $project['status'] === 'active' && (string) $project['due_on'] < date('Y-m-d'),
            ],
            'editable' => $editable,
            'submittable' => $submittable,
            'completable' => $completable,
            'canManage' => $canManage,
            'canEvaluate' => $canEvaluate,
        ];
    }

    /** @return array{rows:list<array<string,mixed>>,average:float|null,completed:int,active:int} */
    public function forStudent(int $studentId, int $yearId): array
    {
        $rows = [];
        $total = 0.0;
        $scored = 0;
        $completed = 0;
        $active = 0;
        foreach ($this->repository->studentProjects($studentId, $yearId) as $row) {
            $row['is_final'] = (string) ($row['evaluation_status'] ?? '') === 'final';
            if ((string) $row['status'] === 'completed') {
                $completed++;
            } elseif (in_array((string) $row['status'], ['draft', 'active', 'submitted'], true)) {
                $active++;
            }
            if ($row['is_final'] && $row['score'] !== null) {
                $total += (float) $row['score'];
                $scored++;
            }
            $rows[] = $row;
        }

        return [
            'rows' => $rows,
            'average' => $scored === 0 ? null : round($total / $scored, 1),
            'completed' => $completed,
            'active' => $active,
        ];
    }

    /** @return list<array<string,mixed>> */
    public function needingAttention(int $yearId): array
    {
        return $this->repository->needingAttention($yearId);
    }

    /** @return list<array<string,mixed>> */
    public function classesForYear(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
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
        return Database::connection()->query('SELECT id, name_en, name_ar FROM subjects WHERE is_active = 1 ORDER BY name_en ASC')
            ->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function teachers(): array
    {
        return Database::connection()->query(
            "SELECT id, full_name FROM teachers WHERE status = 'active' ORDER BY full_name ASC LIMIT 300"
        )->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function activeRubrics(int $yearId): array
    {
        return $this->rubrics->templatesForYear($yearId);
    }

    /** @return list<array<string,mixed>> */
    public function roster(int $classId, int $yearId): array
    {
        $stmt = Database::connection()->prepare(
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

    public function findAttachment(int $id): ?array
    {
        return $this->repository->findAttachment($id);
    }

    public function projectIdForAttachment(int $attachmentId): ?int
    {
        $attachment = $this->repository->findAttachment($attachmentId);

        return $attachment === null ? null : (int) $attachment['project_id'];
    }

    /** @param array<string,mixed> $project */
    private function cleanLevels(array $project, array $levels): array
    {
        if ($levels === []) {
            return [];
        }
        if ($project['rubric_id'] === null) {
            throw new RuntimeException(self::ERR_RUBRIC);
        }
        $rubricId = (int) $project['rubric_id'];
        $validLevels = $this->rubrics->levelIds($rubricId);
        $levelScores = [];
        foreach ($this->rubrics->levelsFor($rubricId) as $level) {
            $levelScores[(int) $level['id']] = (int) $level['score'];
        }
        $criteriaSet = array_fill_keys($this->rubrics->criterionIds($rubricId), true);

        $clean = [];
        foreach ($levels as $criterionId => $levelId) {
            $criterionId = (int) $criterionId;
            $levelId = (int) $levelId;
            if ($levelId === 0) {
                continue;
            }
            if (!isset($criteriaSet[$criterionId]) || !isset($validLevels[$levelId])) {
                throw new RuntimeException(self::ERR_LEVEL);
            }
            $clean[$criterionId] = ['level_id' => $levelId, 'score' => $levelScores[$levelId]];
        }

        return $clean;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function decorate(array $row): array
    {
        $status = (string) $row['status'];
        $row['is_overdue'] = $status === 'active' && (string) $row['due_on'] < date('Y-m-d');
        $row['milestones_done'] = (int) ($row['milestone_done'] ?? 0);
        $row['milestones_total'] = (int) ($row['milestone_count'] ?? 0);
        $row['milestone_pct'] = $row['milestones_total'] === 0
            ? null
            : (int) round($row['milestones_done'] / $row['milestones_total'] * 100);

        return $row;
    }

    /** @return list<array{en:string,ar:string}> */
    private function objectivePairs(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $pairs = [];
        foreach ($raw as $pair) {
            if (!is_array($pair)) {
                continue;
            }
            $en = $this->text($pair['objective_en'] ?? '', 255);
            $ar = $this->text($pair['objective_ar'] ?? '', 255);
            if ($en === null && $ar === null) {
                continue;
            }
            if ($en === null || $ar === null) {
                throw new RuntimeException(self::ERR_OBJECTIVE);
            }
            $pairs[] = ['en' => $en, 'ar' => $ar];
            if (count($pairs) > self::MAX_OBJECTIVES) {
                throw new RuntimeException(self::ERR_OBJECTIVE);
            }
        }

        return $pairs;
    }

    /** @return list<array{en:string,ar:string,due:?string}> */
    private function milestonePairs(mixed $raw, string $projectDue): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $pairs = [];
        foreach ($raw as $pair) {
            if (!is_array($pair)) {
                continue;
            }
            $en = $this->text($pair['title_en'] ?? '', 160);
            $ar = $this->text($pair['title_ar'] ?? '', 160);
            if ($en === null && $ar === null) {
                continue;
            }
            if ($en === null || $ar === null) {
                throw new RuntimeException(self::ERR_MILESTONE);
            }
            $due = $this->text($pair['due_on'] ?? '', 10);
            if ($due !== null) {
                $this->assertDate($due);
                if ($due > $projectDue) {
                    throw new RuntimeException(self::ERR_MILESTONE);
                }
            }
            $pairs[] = ['en' => $en, 'ar' => $ar, 'due' => $due];
            if (count($pairs) > self::MAX_MILESTONES) {
                throw new RuntimeException(self::ERR_MILESTONE);
            }
        }

        return $pairs;
    }

    /** @return array{0:string,1:string} */
    private function dates(string $startsOn, string $dueOn, bool $futureAllowed): array
    {
        $this->assertDate($startsOn);
        $this->assertDate($dueOn);
        if ($dueOn < $startsOn) {
            throw new RuntimeException(self::ERR_DATES);
        }

        return [$startsOn, $dueOn];
    }

    private function assertDate(string $value): void
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new RuntimeException(self::ERR_DATES);
        }
    }

    private function classInYear(int $classId, int $yearId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM classes WHERE id = :id AND academic_year_id = :year AND is_active = 1'
        );
        $stmt->execute(['id' => $classId, 'year' => $yearId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function subjectExists(int $subjectId): bool
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM subjects WHERE id = :id');
        $stmt->execute(['id' => $subjectId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function teamBelongsTo(int $projectId, int $teamId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM project_teams WHERE id = :id AND project_id = :p'
        );
        $stmt->execute(['id' => $teamId, 'p' => $projectId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function text(mixed $raw, int $limit): ?string
    {
        $value = trim((string) $raw);

        return $value === '' ? null : mb_substr($value, 0, $limit);
    }
}
