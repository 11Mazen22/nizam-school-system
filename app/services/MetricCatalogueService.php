<?php

declare(strict_types=1);

namespace App\Services;

use App\Middleware\AcademicYearContext;
use App\Repositories\AdmissionsRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\FinanceRepository;

/**
 * REQ-21.1 / REQ-21.2 / REQ-21.3 -- one catalogue for every headline number.
 *
 * A figure on a dashboard or report is only trustworthy when the school can
 * say what it counts, where it comes from, who owns it and what to do about
 * it. This service is that single declaration: each metric names its source
 * tables, its formula, the permission that may see it, the role that owns it
 * and the screen that acts on it -- and `snapshot()` computes the value from
 * the same repository or service the screen itself uses, never from a second
 * copy of the query.
 *
 * Metrics whose underlying permission the viewer does not hold are omitted,
 * not zeroed: a zero would be a claim, and a teacher has no business reading
 * the school's fee collection figure.
 */
final class MetricCatalogueService
{
    public function __construct(
        private readonly DashboardRepository $dashboard = new DashboardRepository(),
        private readonly FinanceRepository $finance = new FinanceRepository(),
        private readonly AdmissionsRepository $admissions = new AdmissionsRepository(),
    ) {
    }

    /**
     * The declared catalogue.
     *
     * @return list<array{key:string,label_key:string,definition_key:string,source:string,formula_key:string,owner_key:string,permission:string,action_url:string,action_key:string}>
     */
    public function definitions(): array
    {
        return [
            [
                'key' => 'active_learners',
                'label_key' => 'metrics.active_learners',
                'definition_key' => 'metrics.definition.active_learners',
                'source' => 'student_enrollments',
                'formula_key' => 'metrics.formula.active_learners',
                'owner_key' => 'metrics.owner.registrar',
                'permission' => 'students.view',
                'action_url' => '/students',
                'action_key' => 'metrics.action.active_learners',
            ],
            [
                'key' => 'active_teachers',
                'label_key' => 'metrics.active_teachers',
                'definition_key' => 'metrics.definition.active_teachers',
                'source' => 'teachers',
                'formula_key' => 'metrics.formula.active_teachers',
                'owner_key' => 'metrics.owner.hr',
                'permission' => 'teachers.view',
                'action_url' => '/teachers',
                'action_key' => 'metrics.action.active_teachers',
            ],
            [
                'key' => 'active_classes',
                'label_key' => 'metrics.active_classes',
                'definition_key' => 'metrics.definition.active_classes',
                'source' => 'classes',
                'formula_key' => 'metrics.formula.active_classes',
                'owner_key' => 'metrics.owner.academic',
                'permission' => 'classes.view',
                'action_url' => '/classes',
                'action_key' => 'metrics.action.active_classes',
            ],
            [
                'key' => 'attendance_today',
                'label_key' => 'metrics.attendance_today',
                'definition_key' => 'metrics.definition.attendance_today',
                'source' => 'attendance_records',
                'formula_key' => 'metrics.formula.attendance_today',
                'owner_key' => 'metrics.owner.academic',
                'permission' => 'attendance.view',
                'action_url' => '/attendance',
                'action_key' => 'metrics.action.attendance_today',
            ],
            [
                'key' => 'fees_collected',
                'label_key' => 'metrics.fees_collected',
                'definition_key' => 'metrics.definition.fees_collected',
                'source' => 'student_invoices',
                'formula_key' => 'metrics.formula.fees_collected',
                'owner_key' => 'metrics.owner.finance',
                'permission' => 'finance.view',
                'action_url' => '/finance',
                'action_key' => 'metrics.action.fees_collected',
            ],
            [
                'key' => 'fees_outstanding',
                'label_key' => 'metrics.fees_outstanding',
                'definition_key' => 'metrics.definition.fees_outstanding',
                'source' => 'student_invoices',
                'formula_key' => 'metrics.formula.fees_outstanding',
                'owner_key' => 'metrics.owner.finance',
                'permission' => 'finance.view',
                'action_url' => '/finance',
                'action_key' => 'metrics.action.fees_outstanding',
            ],
            [
                'key' => 'admissions_pending',
                'label_key' => 'metrics.admissions_pending',
                'definition_key' => 'metrics.definition.admissions_pending',
                'source' => 'admissions_applications',
                'formula_key' => 'metrics.formula.admissions_pending',
                'owner_key' => 'metrics.owner.admissions',
                'permission' => 'admissions.view',
                'action_url' => '/admissions',
                'action_key' => 'metrics.action.admissions_pending',
            ],
            [
                'key' => 'assessment_gaps',
                'label_key' => 'metrics.assessment_gaps',
                'definition_key' => 'metrics.definition.assessment_gaps',
                'source' => 'assessments',
                'formula_key' => 'metrics.formula.assessment_gaps',
                'owner_key' => 'metrics.owner.academic',
                'permission' => 'exams.view',
                'action_url' => '/assessments',
                'action_key' => 'metrics.action.assessment_gaps',
            ],
            [
                'key' => 'duplicate_people',
                'label_key' => 'metrics.duplicate_people',
                'definition_key' => 'metrics.definition.duplicate_people',
                'source' => 'students/guardians/teachers/users',
                'formula_key' => 'metrics.formula.duplicate_people',
                'owner_key' => 'metrics.owner.administration',
                'permission' => 'reports.view',
                'action_url' => '/data-quality',
                'action_key' => 'metrics.action.duplicate_people',
            ],
            [
                'key' => 'quality_issues',
                'label_key' => 'metrics.quality_issues',
                'definition_key' => 'metrics.definition.quality_issues',
                'source' => 'cross-module audit',
                'formula_key' => 'metrics.formula.quality_issues',
                'owner_key' => 'metrics.owner.administration',
                'permission' => 'reports.view',
                'action_url' => '/data-quality',
                'action_key' => 'metrics.action.quality_issues',
            ],
        ];
    }

    /** The metric a definition key names, or null. */
    public function definition(string $key): ?array
    {
        foreach ($this->definitions() as $definition) {
            if ($definition['key'] === $key) {
                return $definition;
            }
        }

        return null;
    }

    /**
     * Measured values for the metrics the signed-in user may see.
     *
     * @return array<string,int|float>
     */
    public function snapshot(): array
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            return [];
        }

        $values = [];
        foreach ($this->definitions() as $definition) {
            if (!hasPermission($definition['permission'])) {
                continue;
            }
            $values[$definition['key']] = $this->value($definition['key'], $yearId);
        }

        return $values;
    }

    /** One metric, computed from the same source its screen uses. */
    public function value(string $key, int $yearId): int|float
    {
        if ($key === 'admissions_pending') {
            $counts = $this->admissions->countByStatus();

            return (int) ($counts['application'] ?? 0) + (int) ($counts['review'] ?? 0);
        }

        return match ($key) {
            'active_learners' => $this->dashboard->totalActiveStudents($yearId),
            'active_teachers' => $this->dashboard->totalActiveTeachers(),
            'active_classes' => $this->dashboard->totalActiveClasses($yearId),
            'attendance_today' => $this->dashboard->attendanceForDate($yearId, date('Y-m-d'))['total'],
            'fees_collected' => round((float) ($this->finance->getSummary($yearId)['total_collected'] ?? 0), 2),
            'fees_outstanding' => round((float) ($this->finance->getSummary($yearId)['total_outstanding'] ?? 0), 2),
            'assessment_gaps' => count((new AssessmentGapService())->gaps($yearId)),
            'duplicate_people' => (new DuplicatePersonService())->report()['total'],
            'quality_issues' => count((new DataQualityService())->audit()),
            default => throw new \InvalidArgumentException('unknown_metric'),
        };
    }

    /**
     * Declarations plus values, in catalogue order, for the metrics page.
     *
     * @return list<array<string,mixed>>
     */
    public function rows(): array
    {
        $values = $this->snapshot();
        $rows = [];
        foreach ($this->definitions() as $definition) {
            if (!array_key_exists($definition['key'], $values)) {
                continue;
            }
            $definition['value'] = $values[$definition['key']];
            $rows[] = $definition;
        }

        return $rows;
    }
}
