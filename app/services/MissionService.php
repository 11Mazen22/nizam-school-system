<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AdmissionsRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\FinanceRepository;
use App\Repositories\GuardianRepository;
use App\Repositories\HomeworkRepository;
use App\Repositories\HrRepository;
use App\Repositories\RecoveryRequestRepository;
use App\Repositories\StudentRepository;
use App\Repositories\TeacherRepository;
use DateTimeImmutable;

/**
 * NIZAM -- the unified mission center.
 *
 * A mission is not a stored to-do row: it is a projection of the work the
 * school's own modules say is still open for this account. Completing the
 * underlying work (submitting homework, reviewing submissions, recording
 * attendance, approving a recovery request) removes the mission on the next
 * load, so the list can never drift from the record it came from.
 *
 * Every generator is scoped twice:
 *  - the section only runs when the account holds the permission the
 *    destination route enforces, so a mission never advertises a refused
 *    screen;
 *  - the query itself is scoped to this person's linked identity (their own
 *    student record, their own teaching assignments, their own verified
 *    children), never to "the first row".
 *
 * The service returns already-localised strings because a mission's title and
 * description embed record data (a homework title, a class name) that the view
 * must not have to reconstruct. Nothing here writes: the mission center is
 * read-only.
 *
 * Contract of one mission (stable for web, and for any future mobile client
 * that reads the same backend service):
 *   id          deterministic, collision-resistant string
 *   role        student|teacher|guardian|administrator|finance
 *   source      homework|attendance|recovery|admissions|hr|finance
 *   type        the concrete record family (homework, class_attendance, ...)
 *   status      overdue|due_soon|upcoming|action_required
 *   priority    critical|high|normal|low (see priorityFor())
 *   title, description, action   localised, record-aware strings
 *   url         a local destination the account may actually open
 *   icon        the design-system icon name
 *   due         YYYY-MM-DD or null when the record has no deadline
 *   overdue     bool, derived from due and the supplied reference date
 *   entity      {kind, id, ...} the authoritative record this came from
 */
final class MissionService
{
    /** Lower rank sorts first. */
    private const PRIORITY_RANK = ['critical' => 0, 'high' => 1, 'normal' => 2, 'low' => 3];

    /** Submission states that no longer need the learner to act. */
    private const CLOSED_SUBMISSION_STATES = ['submitted', 'late', 'excused'];

    /**
     * Explicit grants for one projection. Null keeps the web behaviour
     * (session permissions); the mobile API passes the account's grants so the
     * service never depends on a PHP session that a bearer request lacks.
     *
     * @var list<string>|null
     */
    private ?array $permissions = null;

    public function __construct(
        private readonly PortalService $portals = new PortalService(),
        private readonly StudentRepository $students = new StudentRepository(),
        private readonly TeacherRepository $teachers = new TeacherRepository(),
        private readonly GuardianRepository $guardians = new GuardianRepository(),
        private readonly HomeworkRepository $homework = new HomeworkRepository(),
        private readonly DashboardRepository $dashboard = new DashboardRepository(),
        private readonly AdmissionsRepository $admissions = new AdmissionsRepository(),
        private readonly HrRepository $hr = new HrRepository(),
        private readonly RecoveryRequestRepository $recovery = new RecoveryRequestRepository(),
        private readonly FinanceRepository $finance = new FinanceRepository(),
        private readonly ModuleManager $modules = new ModuleManager(),
        private readonly AttendancePolicyEngine $attendancePolicy = new AttendancePolicyEngine(),
    ) {
    }

    /**
     * Everything that needs this account right now.
     *
     * $asOf lets a test (or an auditor) pin the reference date so the answer
     * never depends on the wall clock; production callers omit it.
     *
     * @return array{
     *   missions:list<array<string,mixed>>,
     *   summary:array{open:int,overdue:int,high:int,upcoming:int,partial:int},
     *   byRole:array<string,int>,
     *   failed:list<string>,
     *   partial:bool
     * }
     */
    public function forUser(
        int $userId,
        ?int $yearId,
        ?string $asOf = null,
        ?array $permissions = null,
    ): array {
        $today = $this->referenceDate($asOf);
        $missions = [];
        $failed = [];
        $this->permissions = $permissions;

        try {
            return $this->project($userId, $yearId, $today, $missions, $failed);
        } finally {
            $this->permissions = null;
        }
    }

    /**
     * @param list<array<string,mixed>> $missions
     * @param list<string> $failed
     * @return array{missions:list<array<string,mixed>>,summary:array<string,int>,byRole:array<string,int>,failed:list<string>,partial:bool}
     */
    private function project(int $userId, ?int $yearId, string $today, array $missions, array $failed): array
    {
        if ($userId > 0 && $yearId !== null) {
            // Each section is isolated: a broken module must not turn the whole
            // center into a blank "nothing needs you" claim. The failure is
            // reported explicitly instead (see summary.partial / failed).
            $this->section('student', fn (array &$into) => $this->studentMissions($userId, $yearId, $today, $into), $missions, $failed);
            $this->section('teacher', fn (array &$into) => $this->teacherMissions($userId, $yearId, $today, $into), $missions, $failed);
            $this->section('guardian', fn (array &$into) => $this->guardianMissions($userId, $yearId, $today, $into), $missions, $failed);
            $this->section('office', fn (array &$into) => $this->officeMissions($userId, $yearId, $today, $into), $missions, $failed);
        }

        $missions = $this->dedupe($missions);
        usort($missions, static function (array $a, array $b): int {
            // Overdue work first, then priority, then the nearest deadline,
            // then the id so two loads cannot reorder equal rows.
            if ($a['overdue'] !== $b['overdue']) {
                return $a['overdue'] ? -1 : 1;
            }
            $rank = (self::PRIORITY_RANK[$a['priority']] ?? 9) <=> (self::PRIORITY_RANK[$b['priority']] ?? 9);
            if ($rank !== 0) {
                return $rank;
            }
            $aDue = (string) ($a['due'] ?? '9999-12-31');
            $bDue = (string) ($b['due'] ?? '9999-12-31');
            $byDue = strcmp($aDue, $bDue);
            if ($byDue !== 0) {
                return $byDue;
            }

            return strcmp((string) $a['id'], (string) $b['id']);
        });

        $summary = [
            'open' => count($missions),
            'overdue' => count(array_filter($missions, static fn (array $m): bool => $m['overdue'])),
            'high' => count(array_filter(
                $missions,
                static fn (array $m): bool => in_array($m['priority'], ['critical', 'high'], true)
            )),
            'upcoming' => count(array_filter(
                $missions,
                static fn (array $m): bool => in_array($m['status'], ['due_soon', 'upcoming'], true)
            )),
            'partial' => count($failed),
        ];

        $byRole = [];
        foreach ($missions as $mission) {
            $byRole[$mission['role']] = ($byRole[$mission['role']] ?? 0) + 1;
        }

        return [
            'missions' => $missions,
            'summary' => $summary,
            'byRole' => $byRole,
            'failed' => $failed,
            'partial' => $failed !== [],
        ];
    }

    /**
     * The priority model, in one place so web, tests and any mobile client
     * cannot disagree:
     *  - critical: an account-recovery request awaiting an identity check;
     *  - high:     the record is past its deadline (or due today/tomorrow);
     *  - normal:   everything else.
     * "Low" exists in the contract for future informational items and is never
     * assigned to actionable school work.
     */
    public static function priorityFor(string $source, bool $overdue, ?int $daysUntilDue = null): string
    {
        if ($source === 'recovery') {
            return 'critical';
        }
        if ($overdue) {
            return 'high';
        }
        if ($daysUntilDue !== null && $daysUntilDue <= 1) {
            return 'high';
        }

        return 'normal';
    }

    /** @param list<array<string,mixed>> $missions */
    private function studentMissions(int $userId, int $yearId, string $today, array &$missions): void
    {
        if (!$this->can('portal.student')) {
            return;
        }
        $student = $this->students->findForUser($userId);
        if ($student === null) {
            return;
        }
        $studentId = (int) $student['id'];
        $workspace = $this->portals->studentWorkspace($studentId, $yearId);
        $arabic = LocaleService::current() === 'ar';

        foreach ($workspace['homework']['rows'] ?? [] as $row) {
            $status = (string) ($row['homework_status'] ?? '');
            // A closed assignment can no longer be handed in: it is history,
            // not a mission. Draft rows never reach a learner in the first
            // place, but the guard keeps the projection honest if one does.
            if (in_array($status, ['draft', 'closed'], true)) {
                continue;
            }

            $review = $row['review_status'] ?? null;
            if ($review !== null && $review !== '' && in_array((string) $review, self::CLOSED_SUBMISSION_STATES, true)) {
                continue; // already handed in (or resolved by the teacher)
            }

            $assigned = (string) ($row['assigned_on'] ?? '');
            if ($assigned !== '' && $assigned > $today) {
                continue; // set for a later day: not actionable yet
            }

            $due = $row['due_on'] !== null && $row['due_on'] !== '' ? (string) $row['due_on'] : null;
            $overdue = $due !== null && $due < $today;
            $days = $this->daysUntil($today, $due);
            $subject = $arabic
                ? (string) ($row['subject_ar'] ?? $row['subject_en'] ?? '')
                : (string) ($row['subject_en'] ?? $row['subject_ar'] ?? '');

            $missions[] = $this->mission(
                'homework:student:' . $studentId . ':' . (int) $row['id'],
                'student',
                'homework',
                'homework',
                __('missions.hw_title', ['title' => (string) $row['title']]),
                $overdue
                    ? __('missions.hw_overdue_desc', ['date' => (string) $due, 'subject' => $subject, 'class' => (string) ($row['class_name'] ?? '')])
                    : __('missions.hw_desc', ['subject' => $subject, 'class' => (string) ($row['class_name'] ?? '')]),
                '/portal/student#homework',
                __('missions.hw_action'),
                'clipboard-list',
                self::priorityFor('homework', $overdue, $days),
                $due,
                $overdue,
                $today,
                ['kind' => 'homework', 'id' => (int) $row['id'], 'student' => $studentId]
            );
        }

        // Attendance follow-up uses the school's own resolved rule (migration
        // 108). There is deliberately no default percentage here: when the
        // school has not recorded a rule, the engine reports "not configured"
        // and no warning is invented.
        $policy = $this->attendancePolicy->evaluate($studentId, $yearId, $today);
        if ($policy['configured'] === true
            && $policy['below'] === true
            && $policy['percent'] !== null
            && $policy['threshold'] !== null
        ) {
            $description = $policy['enforcement'] === 'enforced'
                ? __('missions.attendance_student_desc_policy', [
                    'rate' => (string) $policy['percent'],
                    'threshold' => (string) $policy['threshold'],
                    'attended' => (string) $policy['attended_days'],
                    'counted' => (string) $policy['counted_days'],
                ])
                : __('missions.attendance_student_desc_advisory', [
                    'rate' => (string) $policy['percent'],
                    'threshold' => (string) $policy['threshold'],
                ]);

            $missions[] = $this->mission(
                'attendance:student:' . $studentId,
                'student',
                'attendance',
                'student_attendance',
                __('missions.attendance_student_title'),
                $description,
                '/portal/student#attendance',
                __('missions.attendance_student_action'),
                'check-circle',
                'normal',
                null,
                false,
                $today,
                ['kind' => 'student_attendance', 'id' => $studentId]
            );
        }
    }

    /** @param list<array<string,mixed>> $missions */
    private function teacherMissions(int $userId, int $yearId, string $today, array &$missions): void
    {
        if (!$this->can('portal.teacher')) {
            return;
        }
        $teacher = $this->teachers->findForUser($userId);
        if ($teacher === null) {
            return;
        }

        $workspace = $this->portals->teacherWorkspace((int) $teacher['id'], $yearId);
        $classIds = array_map(static fn (array $row): int => (int) $row['class_id'], $workspace['assignments'] ?? []);

        // Reviewing submissions is a management action on /homework/{id};
        // that route enforces homework.view and the review endpoint enforces
        // homework.manage. Both are required before the mission is advertised.
        if ($this->can('homework.view') && $this->can('homework.manage')) {
            foreach ($workspace['review_queue'] ?? [] as $row) {
                $due = $row['due_on'] !== null && $row['due_on'] !== '' ? (string) $row['due_on'] : null;
                $overdue = $due !== null && $due < $today;
                $missions[] = $this->mission(
                    'homework:review:' . (int) $row['id'],
                    'teacher',
                    'homework',
                    'homework_review',
                    __('missions.review_title', ['title' => (string) $row['title']]),
                    __('missions.review_desc', [
                        'count' => (string) (int) ($row['unreviewed'] ?? 0),
                        'class' => (string) ($row['class_name'] ?? ''),
                    ]),
                    '/homework/' . (int) $row['id'],
                    __('missions.review_action'),
                    'clipboard-check',
                    self::priorityFor('homework', $overdue, $this->daysUntil($today, $due)),
                    $due,
                    $overdue,
                    $today,
                    ['kind' => 'homework', 'id' => (int) $row['id'], 'class_id' => (int) ($row['class_id'] ?? 0)]
                );
            }
        }

        if ($classIds !== []
            && $this->modules->isEnabled('attendance')
            && $this->can('attendance.view')
            && $this->can('attendance.manage')
            && AttendancePolicyService::isSchoolDay($today)
        ) {
            foreach ($this->dashboard->classesWithoutAttendance($yearId, $today) as $row) {
                $classId = (int) $row['class_id'];
                if (!in_array($classId, $classIds, true)) {
                    continue;
                }
                $missions[] = $this->mission(
                    'attendance:class:' . $classId . ':' . $today,
                    'teacher',
                    'attendance',
                    'class_attendance',
                    __('missions.attendance_class_title', ['class' => (string) $row['class_name']]),
                    __('missions.attendance_class_desc'),
                    '/attendance?class_id=' . $classId,
                    __('missions.attendance_class_action'),
                    'check-circle',
                    'normal',
                    $today,
                    false,
                    $today,
                    ['kind' => 'class_attendance', 'id' => $classId, 'date' => $today]
                );
            }
        }
    }

    /** @param list<array<string,mixed>> $missions */
    private function guardianMissions(int $userId, int $yearId, string $today, array &$missions): void
    {
        if (!$this->can('portal.family') || !$this->modules->isEnabled('guardian_portal')) {
            return;
        }

        // Only verified, unrevoked relationships are exposed by the repository.
        $children = [];
        foreach ($this->guardians->forUser($userId) as $guardian) {
            foreach ($this->guardians->getStudentsForGuardian((int) $guardian['id'], true) as $child) {
                $children[(int) $child['id']] = $child;
            }
        }
        if ($children === []) {
            return;
        }

        // One statement for every child: the family projection must not become
        // N+1 as a guardian adds children.
        $pending = $this->homework->pendingForStudents(array_keys($children), $yearId, $today);

        foreach ($children as $studentId => $child) {
            $count = (int) ($pending[$studentId]['pending'] ?? 0);
            if ($count === 0) {
                continue;
            }
            $earliest = $pending[$studentId]['earliest_due'] ?? null;
            $earliest = $earliest === null || $earliest === '' ? null : (string) $earliest;
            $overdue = $earliest !== null && $earliest < $today;

            $missions[] = $this->mission(
                'homework:guardian:' . $studentId,
                'guardian',
                'homework',
                'guardian_homework',
                __('missions.guardian_title', ['name' => (string) $child['full_name']]),
                __('missions.guardian_desc', ['count' => (string) $count]),
                '/portal/family?student_id=' . $studentId,
                __('missions.guardian_action'),
                'home',
                self::priorityFor('homework', $overdue, $this->daysUntil($today, $earliest)),
                $earliest,
                $overdue,
                $today,
                ['kind' => 'homework', 'id' => $studentId, 'student' => $studentId]
            );
        }
    }

    /** @param list<array<string,mixed>> $missions */
    private function officeMissions(int $userId, int $yearId, string $today, array &$missions): void
    {
        if ($this->can('users.manage')) {
            $counts = $this->recovery->counts();
            $waiting = (int) ($counts['pending'] ?? 0) + (int) ($counts['verified'] ?? 0);
            if ($waiting > 0) {
                $missions[] = $this->mission(
                    'recovery:queue',
                    'administrator',
                    'recovery',
                    'recovery_request',
                    __('missions.recovery_title', ['count' => (string) $waiting]),
                    __('missions.recovery_desc'),
                    '/recovery-queue',
                    __('missions.recovery_action'),
                    'shield-check',
                    self::priorityFor('recovery', false),
                    null,
                    false,
                    $today,
                    ['kind' => 'recovery_queue', 'id' => null]
                );
            }
        }

        if ($this->modules->isEnabled('admissions') && $this->can('admissions.view')) {
            $counts = $this->admissions->countByStatus();
            $waiting = (int) ($counts['application'] ?? 0) + (int) ($counts['review'] ?? 0);
            if ($waiting > 0) {
                $missions[] = $this->mission(
                    'admissions:pending',
                    'administrator',
                    'admissions',
                    'admission_application',
                    __('missions.admissions_title', ['count' => (string) $waiting]),
                    __('missions.admissions_desc'),
                    '/admissions?status=application',
                    __('missions.admissions_action'),
                    'inbox',
                    'normal',
                    null,
                    false,
                    $today,
                    ['kind' => 'admissions_queue', 'id' => null]
                );
            }
        }

        // The queue page needs hr.view; deciding on it needs hr.manage. A
        // read-only viewer is not told a decision is waiting for them.
        if ($this->modules->isEnabled('hr')
            && $this->can('hr.view')
            && $this->can('hr.manage')
        ) {
            $pending = count($this->hr->allLeaves('pending'));
            if ($pending > 0) {
                $missions[] = $this->mission(
                    'hr:pending',
                    'administrator',
                    'hr',
                    'staff_leave',
                    __('missions.hr_title', ['count' => (string) $pending]),
                    __('missions.hr_desc'),
                    '/hr/leaves?status=pending',
                    __('missions.hr_action'),
                    'briefcase',
                    'normal',
                    null,
                    false,
                    $today,
                    ['kind' => 'staff_leave_queue', 'id' => null]
                );
            }
        }

        if ($this->modules->isEnabled('attendance')
            && $this->can('attendance.view')
            && $this->can('attendance.manage')
            && AttendancePolicyService::isSchoolDay($today)
        ) {
            $missing = $this->dashboard->classesWithoutAttendance($yearId, $today);
            if ($missing !== []) {
                $missions[] = $this->mission(
                    'attendance:school:' . $today,
                    'administrator',
                    'attendance',
                    'school_attendance',
                    __('missions.attendance_school_title', ['count' => (string) count($missing)]),
                    __('missions.attendance_school_desc'),
                    '/attendance',
                    __('missions.attendance_school_action'),
                    'check-circle',
                    'normal',
                    $today,
                    false,
                    $today,
                    ['kind' => 'school_attendance', 'id' => null, 'date' => $today]
                );
            }
        }

        if ($this->modules->isEnabled('finance') && $this->can('finance.view')) {
            $summary = $this->finance->getSummary($yearId);
            // The authoritative balance decides, not the status label: an
            // invoice whose remaining balance is zero is never "outstanding".
            $outstanding = (float) ($summary['total_outstanding'] ?? 0);
            $unpaid = (int) ($summary['pending_count'] ?? 0) + (int) ($summary['partial_count'] ?? 0);
            if ($outstanding > 0 && $unpaid > 0) {
                $missions[] = $this->mission(
                    'finance:unpaid',
                    'finance',
                    'finance',
                    'invoice_balance',
                    __('missions.finance_title', ['count' => (string) $unpaid]),
                    __('missions.finance_desc'),
                    '/finance/invoices',
                    __('missions.finance_action'),
                    'wallet',
                    'normal',
                    null,
                    false,
                    $today,
                    ['kind' => 'invoice_book', 'id' => null]
                );
            }
        }
    }

    /**
     * @param callable(list<array<string,mixed>>&):void $generator
     * @param list<array<string,mixed>> $missions
     * @param list<string> $failed
     */
    /** True when this projection holds the grant. */
    private function can(string $code): bool
    {
        if ($this->permissions === null) {
            return \hasPermission($code);
        }

        return in_array($code, $this->permissions, true);
    }

    private function section(string $key, callable $generator, array &$missions, array &$failed): void
    {
        try {
            $generator($missions);
        } catch (\Throwable $error) {
            $failed[] = $key;
            // Message only: never the stack, the SQL or any record data.
            \error_log('[missions] ' . $key . ' section unavailable: ' . $error->getMessage());
        }
    }

    /**
     * @param list<array<string,mixed>> $missions
     * @return list<array<string,mixed>>
     */
    private function dedupe(array $missions): array
    {
        $unique = [];
        foreach ($missions as $mission) {
            $id = (string) $mission['id'];
            if (!isset($unique[$id])
                || (self::PRIORITY_RANK[$mission['priority']] ?? 9) < (self::PRIORITY_RANK[$unique[$id]['priority']] ?? 9)
            ) {
                $unique[$id] = $mission;
            }
        }

        return array_values($unique);
    }

    /**
     * @param array<string,mixed> $entity
     * @return array<string,mixed>
     */
    private function mission(
        string $id,
        string $role,
        string $source,
        string $type,
        string $title,
        string $description,
        string $url,
        string $action,
        string $icon,
        string $priority,
        ?string $due = null,
        bool $overdue = false,
        ?string $today = null,
        array $entity = [],
    ): array {
        $today ??= date('Y-m-d');

        return [
            'id' => $id,
            'role' => $role,
            'source' => $source,
            'type' => $type,
            'status' => self::statusFor($overdue, $due, $today),
            'title' => $title,
            'description' => $description,
            'url' => $url,
            'action' => $action,
            'icon' => $icon,
            'priority' => $priority,
            'due' => $due,
            'overdue' => $overdue,
            'entity' => $entity,
        ];
    }

    private static function statusFor(bool $overdue, ?string $due, string $today): string
    {
        if ($overdue) {
            return 'overdue';
        }
        if ($due === null) {
            return 'action_required';
        }
        $days = self::daysUntil($today, $due);

        return $days !== null && $days <= 3 ? 'due_soon' : 'upcoming';
    }

    private static function daysUntil(string $today, ?string $due): ?int
    {
        if ($due === null || $due === '') {
            return null;
        }
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $today);
        $to = DateTimeImmutable::createFromFormat('!Y-m-d', $due);
        if ($from === false || $to === false) {
            return null;
        }

        return (int) $from->diff($to)->format('%r%a');
    }

    private function referenceDate(?string $asOf): string
    {
        $asOf = $asOf === null ? '' : trim($asOf);
        if ($asOf !== '' && DateTimeImmutable::createFromFormat('!Y-m-d', $asOf) !== false) {
            return $asOf;
        }

        return date('Y-m-d');
    }
}
