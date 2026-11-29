<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ExecutiveRepository;
use App\Repositories\ExecutiveSetupRepository;
use RuntimeException;

/**
 * The guided activation path for the Executive Office.
 *
 * Stages are ordered the way an office is actually established: structure
 * first, then the people who hold it, then who is accountable for what, then
 * roles and permissions, then the workflow the office will follow, and finally
 * the operational settings. A readiness gate blocks "activation" until the
 * mandatory stages are genuinely satisfied — the wizard cannot be clicked
 * through on an empty database.
 */
final class ExecutiveSetupService
{
    public const COMPLETED_AT = 'executive.setup.completed_at';
    public const COMPLETED_BY = 'executive.setup.completed_by';
    public const REMINDER_DAYS = 'executive.reminders.window_days';
    public const DEFAULT_REMINDER_DAYS = 3;

    public function __construct(
        private readonly ExecutiveRepository $repo = new ExecutiveRepository(),
        private readonly ExecutiveSetupRepository $setup = new ExecutiveSetupRepository(),
    ) {
    }

    /**
     * Stage catalogue. `gate` marks the stages that must pass before the
     * readiness gate opens.
     *
     * @return array<string, array{label:string, title:string, description:string, icon:string, gate:bool}>
     */
    public function steps(): array
    {
        return [
            'organisation' => [
                'label' => __('executive.setup.step_organisation'),
                'title' => __('executive.setup.organisation_title'),
                'description' => __('executive.setup.organisation_description'),
                'icon' => 'building', 'gate' => true,
            ],
            'members' => [
                'label' => __('executive.setup.step_members'),
                'title' => __('executive.setup.members_title'),
                'description' => __('executive.setup.members_description'),
                'icon' => 'users', 'gate' => true,
            ],
            'responsibilities' => [
                'label' => __('executive.setup.step_responsibilities'),
                'title' => __('executive.setup.responsibilities_title'),
                'description' => __('executive.setup.responsibilities_description'),
                'icon' => 'user-check', 'gate' => true,
            ],
            'permissions' => [
                'label' => __('executive.setup.step_permissions'),
                'title' => __('executive.setup.permissions_title'),
                'description' => __('executive.setup.permissions_description'),
                'icon' => 'shield-check', 'gate' => true,
            ],
            'workflow' => [
                'label' => __('executive.setup.step_workflow'),
                'title' => __('executive.setup.workflow_title'),
                'description' => __('executive.setup.workflow_description'),
                'icon' => 'activity', 'gate' => false,
            ],
            'settings' => [
                'label' => __('executive.setup.step_settings'),
                'title' => __('executive.setup.settings_title'),
                'description' => __('executive.setup.settings_description'),
                'icon' => 'settings', 'gate' => false,
            ],
            'review' => [
                'label' => __('executive.setup.step_review'),
                'title' => __('executive.setup.review_title'),
                'description' => __('executive.setup.review_description'),
                'icon' => 'check-circle', 'gate' => false,
            ],
        ];
    }

    /** @return array<string,mixed> */
    public function state(): array
    {
        $positions = $this->repo->positions(true);
        $departments = $this->repo->departments(true);
        $memberships = $this->repo->memberships('all');
        $active = array_values(array_filter($memberships, static fn (array $m): bool => $m['status'] === 'active'));
        $roles = $this->setup->roleMatrix();
        $covered = $this->responsibilities();

        $viewRoles = array_values(array_filter(
            $roles,
            static fn (array $role): bool => in_array('executive.view', $role['permissions'], true)
        ));
        $accountable = array_values(array_filter(
            $covered,
            static fn (array $domain): bool => $domain['holders'] !== []
        ));

        $reminderDays = (int) SettingsService::get(self::REMINDER_DAYS, self::DEFAULT_REMINDER_DAYS);
        $completedAt = SettingsService::get(self::COMPLETED_AT);
        $membersWithoutAccount = $this->setup->membersWithoutAccount();

        $gates = [
            [
                'key' => 'organisation',
                'label' => __('executive.setup.gate_organisation'),
                'passed' => $positions !== [] && $departments !== [],
                'detail' => __('executive.setup.gate_organisation_detail', [
                    'positions' => (string) count($positions),
                    'departments' => (string) count($departments),
                ]),
                'step' => 'organisation',
            ],
            [
                'key' => 'members',
                'label' => __('executive.setup.gate_members'),
                'passed' => $active !== [],
                'detail' => __('executive.setup.gate_members_detail', [
                    'count' => (string) count($active),
                    'teachers' => (string) $membersWithoutAccount,
                ]),
                'step' => 'members',
            ],
            [
                'key' => 'responsibilities',
                'label' => __('executive.setup.gate_responsibilities'),
                'passed' => $accountable !== [],
                'detail' => __('executive.setup.gate_responsibilities_detail', [
                    'covered' => (string) count($accountable),
                    'total' => (string) count($covered),
                ]),
                'step' => 'responsibilities',
            ],
            [
                'key' => 'permissions',
                'label' => __('executive.setup.gate_permissions'),
                'passed' => $viewRoles !== [],
                'detail' => __('executive.setup.gate_permissions_detail', [
                    'roles' => (string) count($viewRoles),
                    'permissions' => (string) $this->setup->executivePermissionCount(),
                ]),
                'step' => 'permissions',
            ],
        ];

        $blocking = array_values(array_filter($gates, static fn (array $gate): bool => !$gate['passed']));

        return [
            'positions' => count($positions),
            'departments' => count($departments),
            'members' => count($active),
            'members_all' => count($memberships),
            'members_without_account' => $membersWithoutAccount,
            'roles' => $roles,
            'responsibilities' => $covered,
            'gates' => $gates,
            'ready' => $blocking === [],
            'blocking' => $blocking,
            'completed_at' => $completedAt === null ? null : (string) $completedAt,
            'reminder_days' => $reminderDays >= 1 && $reminderDays <= 30 ? $reminderDays : self::DEFAULT_REMINDER_DAYS,
            'delegations' => $this->setup->activeDelegations(),
        ];
    }

    /**
     * Who is accountable for each executive area, derived from the permissions
     * their role actually grants. A member without a sign-in account cannot
     * hold accountability and is reported separately.
     *
     * @return list<array{key:string, label:string, permission:string, icon:string, href:string, holders:list<array<string,string>>}>
     */
    public function responsibilities(): array
    {
        $domains = [
            ['decisions', 'executive.decisions.title', 'executive.decisions.approve', 'check-circle', '/executive/decisions'],
            ['requests', 'executive.requests.title', 'executive.requests.process', 'inbox', '/executive/requests'],
            ['tasks', 'executive.tasks.title', 'executive.tasks.review', 'clipboard-list', '/executive/tasks'],
            ['meetings', 'executive.meetings.title', 'executive.meetings.manage', 'calendar', '/executive/meetings'],
            ['correspondence', 'executive.correspondence.title', 'executive.correspondence.manage', 'mail', '/executive/correspondence'],
            ['documents', 'executive.documents.title', 'executive.documents.manage', 'file-text', '/executive/documents'],
            ['delegations', 'executive.delegations.title', 'executive.delegations.manage', 'users', '/executive/delegations'],
        ];

        $result = [];
        foreach ($domains as [$key, $label, $permission, $icon, $href]) {
            $holders = [];
            foreach ($this->setup->membersHolding($permission) as $member) {
                $holders[] = [
                    'name' => (string) $member['name'],
                    'role_ar' => (string) $member['role_ar'],
                    'role_en' => (string) $member['role_en'],
                    'department_ar' => (string) ($member['department_ar'] ?? ''),
                    'department_en' => (string) ($member['department_en'] ?? ''),
                ];
            }
            $result[] = [
                'key' => $key,
                'label' => __($label),
                'permission' => $permission,
                'icon' => $icon,
                'href' => $href,
                'holders' => $holders,
            ];
        }
        return $result;
    }

    /**
     * Live workflow counts, so the wizard shows the actual chains the office
     * will work with rather than a diagram with no relationship to the system.
     *
     * @return array<string, array<string,int>>
     */
    public function workflow(): array
    {
        return [
            'decisions' => $this->setup->statusCounts('executive_decisions'),
            'requests' => $this->setup->statusCounts('executive_requests'),
            'tasks' => $this->setup->statusCounts('executive_tasks'),
            'meetings' => $this->setup->statusCounts('executive_meetings'),
            'minutes' => $this->setup->statusCounts('executive_meetings', 'minutes_status'),
        ];
    }

    public function saveOperationalSettings(int $reminderDays): void
    {
        if ($reminderDays < 1 || $reminderDays > 30) {
            throw new RuntimeException('validation');
        }
        SettingsService::set(self::REMINDER_DAYS, $reminderDays, 'int');
    }

    /** Persist activation, but only when every mandatory gate is satisfied. */
    public function activate(int $userId): string
    {
        $state = $this->state();
        if (!$state['ready']) {
            throw new RuntimeException('not_ready');
        }
        $at = date('Y-m-d H:i:s');
        SettingsService::set(self::COMPLETED_AT, $at, 'string');
        SettingsService::set(self::COMPLETED_BY, $userId, 'int');
        return $at;
    }
}
