<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AttendancePolicyRepository;
use App\Repositories\AttendanceRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * The school's attendance requirement, as a rule rather than a constant
 * (REQ-5.4 / REQ-28.C).
 *
 * Four questions are answered separately, because conflating them is how a
 * school ends up failing a learner for the wrong reason:
 *
 *   1. Is an attendance requirement configured at all? Until a rule exists,
 *      the answer is no. There is no built-in 85%.
 *   2. Which rule applies? The most specific active rule for this learner's
 *      academic year, grade and track, on this date. A learner override, when
 *      one has been authorised with a written reason, takes precedence.
 *   3. How is attendance counted? Excused absence and lateness each have an
 *      explicit treatment, so a school can decide rather than inherit a
 *      developer's guess.
 *   4. Does the rule gate an examination? Only an approved rule does. An
 *      advisory rule is information; it never changes eligibility.
 *
 * The Egyptian Baccalaureate 60% assessment-completion condition is a
 * different rule (`BaccalaureateReadinessService`); nothing here feeds it.
 */
final class AttendancePolicyEngine
{
    public const EXCUSED_TREATMENTS = ['counts_attended', 'excluded', 'counts_absent'];
    public const LATE_TREATMENTS = ['counts_attended', 'counts_absent', 'excluded'];
    private const CODE_PATTERN = '/^[a-z0-9][a-z0-9._-]{1,39}$/';

    public function __construct(
        private readonly AttendancePolicyRepository $repo = new AttendancePolicyRepository(),
        private readonly AttendanceRepository $attendance = new AttendanceRepository(),
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function rules(): array
    {
        return $this->repo->rules();
    }

    /** @return list<array<string,mixed>> */
    public function overrides(): array
    {
        return $this->repo->overrides();
    }

    public function findOverride(int $id): ?array
    {
        return $this->repo->findOverride($id);
    }

    public function studentByCode(string $code): ?array
    {
        return $this->repo->studentByCode(trim($code));
    }

    /**
     * @throws RuntimeException 'code_invalid'|'name_invalid'|'threshold_invalid'|'excused_invalid'
     *                          |'late_invalid'|'date_invalid'|'date_order'|'year_not_found'
     *                          |'grade_not_found'|'track_too_long'|'notes_too_long'|'code_taken'
     */
    public function createRule(
        string $code,
        string $nameEn,
        string $nameAr,
        ?int $yearId,
        ?int $gradeId,
        string $track,
        float $threshold,
        string $excused,
        string $late,
        string $effectiveFrom,
        ?string $effectiveTo,
        string $notes,
        ?int $actorId,
    ): int {
        $code = strtolower(trim($code));
        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw new RuntimeException('code_invalid');
        }
        $nameEn = trim($nameEn);
        $nameAr = trim($nameAr);
        if (mb_strlen($nameEn) < 2 || mb_strlen($nameEn) > 150 || mb_strlen($nameAr) < 2 || mb_strlen($nameAr) > 150) {
            throw new RuntimeException('name_invalid');
        }
        if (!is_finite($threshold) || $threshold < 1 || $threshold > 100) {
            throw new RuntimeException('threshold_invalid');
        }
        if (!in_array($excused, self::EXCUSED_TREATMENTS, true)) {
            throw new RuntimeException('excused_invalid');
        }
        if (!in_array($late, self::LATE_TREATMENTS, true)) {
            throw new RuntimeException('late_invalid');
        }

        $from = DateTimeImmutable::createFromFormat('!Y-m-d', trim($effectiveFrom));
        if ($from === false || $from->format('Y-m-d') !== trim($effectiveFrom)) {
            throw new RuntimeException('date_invalid');
        }
        $to = null;
        if ($effectiveTo !== null && trim($effectiveTo) !== '') {
            $to = DateTimeImmutable::createFromFormat('!Y-m-d', trim($effectiveTo));
            if ($to === false || $to->format('Y-m-d') !== trim($effectiveTo)) {
                throw new RuntimeException('date_invalid');
            }
            if ($to->format('Y-m-d') < $from->format('Y-m-d')) {
                throw new RuntimeException('date_order');
            }
        }

        if ($yearId !== null && $yearId > 0) {
            if (!$this->repo->yearExists($yearId)) {
                throw new RuntimeException('year_not_found');
            }
        } else {
            $yearId = null;
        }
        if ($gradeId !== null && $gradeId > 0) {
            if (!$this->repo->gradeExists($gradeId)) {
                throw new RuntimeException('grade_not_found');
            }
        } else {
            $gradeId = null;
        }

        $track = trim($track);
        if (mb_strlen($track) > 40) {
            throw new RuntimeException('track_too_long');
        }
        $notes = trim($notes);
        if (mb_strlen($notes) > 500) {
            throw new RuntimeException('notes_too_long');
        }
        if ($this->repo->findRuleByCode($code) !== null) {
            throw new RuntimeException('code_taken');
        }

        $now = date('Y-m-d H:i:s');
        $id = $this->repo->createRule([
            'code' => $code,
            'name_en' => $nameEn,
            'name_ar' => $nameAr,
            'academic_year_id' => $yearId,
            'grade_id' => $gradeId,
            'track' => $track === '' ? null : $track,
            'threshold_percent' => $threshold,
            'excused_treatment' => $excused,
            'late_treatment' => $late,
            // A rule is information until a named person approves it.
            'enforcement' => 'advisory',
            'effective_from' => $from->format('Y-m-d'),
            'effective_to' => $to?->format('Y-m-d'),
            'is_active' => 1,
            'notes' => $notes === '' ? null : $notes,
            'created_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        ActivityLogger::log('attendance.policy_created', 'attendance_policy_rules', $id,
            "Attendance policy {$code} created (advisory)", ['threshold' => $threshold, 'actor_id' => $actorId]);

        return $id;
    }

    /**
     * @param array<string,mixed> $rule
     * @throws RuntimeException 'approver_required'|'already_enforced'
     */
    public function approveRule(array $rule, ?int $actorId): void
    {
        if ($actorId === null) {
            throw new RuntimeException('approver_required');
        }
        if ((string) $rule['enforcement'] === 'enforced' && $rule['approved_by'] !== null) {
            throw new RuntimeException('already_enforced');
        }

        $this->repo->approveRule((int) $rule['id'], $actorId);
        ActivityLogger::log('attendance.policy_enforced', 'attendance_policy_rules', (int) $rule['id'],
            'Attendance policy ' . (string) $rule['code'] . ' approved and enforced', ['actor_id' => $actorId]);
    }

    /**
     * @param array<string,mixed> $rule
     * @throws RuntimeException 'not_enforced'
     */
    public function revertRuleToAdvisory(array $rule, ?int $actorId): void
    {
        if ((string) $rule['enforcement'] !== 'enforced') {
            throw new RuntimeException('not_enforced');
        }

        $this->repo->revertRuleToAdvisory((int) $rule['id']);
        ActivityLogger::log('attendance.policy_advisory', 'attendance_policy_rules', (int) $rule['id'],
            'Attendance policy ' . (string) $rule['code'] . ' returned to advisory', ['actor_id' => $actorId]);
    }

    /** @param array<string,mixed> $rule */
    public function setRuleActive(array $rule, bool $active, ?int $actorId): void
    {
        $this->repo->setRuleActive((int) $rule['id'], $active);
        ActivityLogger::log(
            $active ? 'attendance.policy_activated' : 'attendance.policy_deactivated',
            'attendance_policy_rules',
            (int) $rule['id'],
            'Attendance policy ' . (string) $rule['code'] . ($active ? ' activated' : ' deactivated'),
            ['actor_id' => $actorId]
        );
    }

    /**
     * @throws RuntimeException 'student_not_enrolled'|'threshold_invalid'|'reason_required'
     *                          |'date_invalid'|'date_order'|'approver_required'
     */
    public function addOverride(
        int $studentId,
        int $yearId,
        float $threshold,
        string $reason,
        string $effectiveFrom,
        ?string $effectiveTo,
        ?int $actorId,
    ): int {
        if ($actorId === null) {
            throw new RuntimeException('approver_required');
        }
        if ($this->repo->studentContext($studentId, $yearId) === null) {
            throw new RuntimeException('student_not_enrolled');
        }
        if (!is_finite($threshold) || $threshold < 1 || $threshold > 100) {
            throw new RuntimeException('threshold_invalid');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            throw new RuntimeException('reason_required');
        }

        $from = DateTimeImmutable::createFromFormat('!Y-m-d', trim($effectiveFrom));
        if ($from === false || $from->format('Y-m-d') !== trim($effectiveFrom)) {
            throw new RuntimeException('date_invalid');
        }
        $to = null;
        if ($effectiveTo !== null && trim($effectiveTo) !== '') {
            $to = DateTimeImmutable::createFromFormat('!Y-m-d', trim($effectiveTo));
            if ($to === false || $to->format('Y-m-d') !== trim($effectiveTo)) {
                throw new RuntimeException('date_invalid');
            }
            if ($to->format('Y-m-d') < $from->format('Y-m-d')) {
                throw new RuntimeException('date_order');
            }
        }

        $now = date('Y-m-d H:i:s');
        $id = $this->repo->createOverride([
            'student_id' => $studentId,
            'academic_year_id' => $yearId,
            'threshold_percent' => $threshold,
            'reason' => $reason,
            'effective_from' => $from->format('Y-m-d'),
            'effective_to' => $to?->format('Y-m-d'),
            'approved_by' => $actorId,
            'approved_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        ActivityLogger::log('attendance.override_created', 'attendance_policy_overrides', $id,
            "Attendance override for student #{$studentId} at {$threshold}%", ['actor_id' => $actorId]);

        return $id;
    }

    /**
     * @param array<string,mixed> $override
     * @throws RuntimeException 'already_revoked'|'reason_required'
     */
    public function revokeOverride(array $override, string $reason, ?int $actorId): void
    {
        if ($override['revoked_at'] !== null) {
            throw new RuntimeException('already_revoked');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new RuntimeException('reason_required');
        }

        $this->repo->revokeOverride((int) $override['id'], $reason, $actorId);
        ActivityLogger::log('attendance.override_revoked', 'attendance_policy_overrides', (int) $override['id'],
            'Attendance override revoked: ' . $reason, ['actor_id' => $actorId]);
    }

    /**
     * The rule in force for this learner on this date, or an explicit "none".
     *
     * @return array<string,mixed>
     */
    public function resolve(int $studentId, int $yearId, ?string $date = null): array
    {
        $date = $date === null || trim($date) === '' ? date('Y-m-d') : trim($date);
        $context = $this->repo->studentContext($studentId, $yearId);
        $gradeId = $context['grade_id'] ?? null;
        $track = $context['track'] ?? null;

        $matching = [];
        foreach ($this->repo->applicableRules($date) as $rule) {
            if ($rule['academic_year_id'] !== null && (int) $rule['academic_year_id'] !== $yearId) {
                continue;
            }
            if ($rule['grade_id'] !== null && ($gradeId === null || (int) $rule['grade_id'] !== $gradeId)) {
                continue;
            }
            if ($rule['track'] !== null && $rule['track'] !== '' && ($track === null || (string) $rule['track'] !== $track)) {
                continue;
            }
            $rule['_specificity'] = ($rule['academic_year_id'] !== null ? 4 : 0)
                + ($rule['grade_id'] !== null ? 2 : 0)
                + ($rule['track'] !== null && $rule['track'] !== '' ? 1 : 0);
            $matching[] = $rule;
        }

        usort($matching, static function (array $a, array $b): int {
            return [$b['_specificity'], (string) $b['effective_from'], (int) $b['id']]
                <=> [$a['_specificity'], (string) $a['effective_from'], (int) $a['id']];
        });
        $rule = $matching[0] ?? null;

        $override = $this->repo->activeOverride($studentId, $yearId, $date);
        $base = [
            'configured' => false,
            'source' => 'none',
            'rule' => $rule,
            'override' => $override,
            'threshold' => null,
            'enforcement' => 'none',
            'gates_examination' => false,
            'excused_treatment' => 'counts_attended',
            'late_treatment' => 'counts_attended',
            'effective_from' => null,
            'effective_to' => null,
            'grade_id' => $gradeId,
            'track' => $track,
            'date' => $date,
        ];

        if ($rule !== null) {
            $enforced = (string) $rule['enforcement'] === 'enforced'
                && $rule['approved_by'] !== null
                && $rule['approved_at'] !== null;
            $base['configured'] = true;
            $base['source'] = 'rule';
            $base['threshold'] = (float) $rule['threshold_percent'];
            $base['enforcement'] = $enforced ? 'enforced' : 'advisory';
            $base['excused_treatment'] = (string) $rule['excused_treatment'];
            $base['late_treatment'] = (string) $rule['late_treatment'];
            $base['effective_from'] = (string) $rule['effective_from'];
            $base['effective_to'] = $rule['effective_to'] === null ? null : (string) $rule['effective_to'];
        }

        if ($override !== null) {
            $base['configured'] = true;
            $base['source'] = 'override';
            $base['threshold'] = (float) $override['threshold_percent'];
            $base['enforcement'] = 'enforced';
            $base['effective_from'] = (string) $override['effective_from'];
            $base['effective_to'] = $override['effective_to'] === null ? null : (string) $override['effective_to'];
        }

        $base['gates_examination'] = $base['enforcement'] === 'enforced';

        return $base;
    }

    /**
     * The learner's attendance against the resolved rule.
     *
     * @return array<string,mixed>
     */
    public function evaluate(int $studentId, int $yearId, ?string $date = null): array
    {
        $policy = $this->resolve($studentId, $yearId, $date);
        if (!$policy['configured']) {
            return $policy + [
                'counted_days' => 0,
                'attended_days' => 0,
                'excluded_days' => 0,
                'percent' => null,
                'meets' => null,
                'below' => null,
            ];
        }

        $statuses = $this->attendance->statusesForStudent($studentId, $yearId, (string) $policy['date']);
        $attended = 0;
        $counted = 0;
        $excluded = 0;
        foreach ($statuses as $status) {
            switch ($status) {
                case 'present':
                    $attended++;
                    $counted++;
                    break;
                case 'absent':
                    $counted++;
                    break;
                case 'excused':
                    if ($policy['excused_treatment'] === 'counts_attended') {
                        $attended++;
                        $counted++;
                    } elseif ($policy['excused_treatment'] === 'counts_absent') {
                        $counted++;
                    } else {
                        $excluded++;
                    }
                    break;
                case 'late':
                    if ($policy['late_treatment'] === 'counts_attended') {
                        $attended++;
                        $counted++;
                    } elseif ($policy['late_treatment'] === 'counts_absent') {
                        $counted++;
                    } else {
                        $excluded++;
                    }
                    break;
            }
        }

        $percent = $counted > 0 ? round($attended / $counted * 100, 1) : null;
        $meets = $percent === null ? null : $percent >= (float) $policy['threshold'];

        return $policy + [
            'counted_days' => $counted,
            'attended_days' => $attended,
            'excluded_days' => $excluded,
            'percent' => $percent,
            'meets' => $meets,
            'below' => $meets === null ? null : !$meets,
        ];
    }

    /**
     * Every actively enrolled learner, against the rule in force. Returns an
     * empty list when no rule is configured at all, so the report cannot
     * imply a requirement the school never made.
     *
     * @return array{configured:bool,enforced:bool,rows:list<array<string,mixed>>,below:int}
     */
    public function summary(int $yearId, ?string $asOf = null, ?int $classId = null): array
    {
        $asOf = $asOf ?? date('Y-m-d');
        $rows = [];
        $below = 0;
        $configured = false;
        $enforced = false;

        foreach ($this->repo->enrolledContexts($yearId) as $context) {
            if ($classId !== null && $context['class_id'] !== $classId) {
                continue;
            }
            $state = $this->evaluate($context['student_id'], $yearId, $asOf);
            if (!$state['configured']) {
                continue;
            }
            $configured = true;
            $enforced = $enforced || $state['gates_examination'];
            if ($state['below'] === true) {
                $below++;
            }
            $rows[] = $state + ['student_id' => $context['student_id']];
        }

        return ['configured' => $configured, 'enforced' => $enforced, 'rows' => $rows, 'below' => $below];
    }
}
