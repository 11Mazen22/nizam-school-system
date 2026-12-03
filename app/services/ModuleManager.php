<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ModuleRepository;

/**
 * Module activation, now per school.
 *
 * The catalog (`installed_modules`) says which modules exist and what each one
 * needs. `school_modules` says which of them THIS school may use. A school that
 * has never made a choice inherits the catalog default; a school that disables
 * a module loses the route (ModuleGateMiddleware consults this class, not the
 * navigation), the API and the portal entry in the same decision.
 *
 * The dependency rules are evaluated inside the same school, so enabling
 * "attendance" for school B cannot be satisfied by school A's "academics" row.
 */
final class ModuleManager
{
    /** @var array<string,array<string,bool>> */
    private static array $enabledCache = [];
    private ModuleRepository $repository;

    /**
     * @var array<string,list<string>>
     */
    public const DEPENDENCIES = [
        'people'         => ['core'],
        'academics'      => ['core', 'people'],
        'attendance'     => ['core', 'people', 'academics'],
        'exams'          => ['core', 'people', 'academics'],
        'welfare'        => ['core', 'people'],
        'health_records' => ['core', 'people', 'welfare'],
        'reports'        => ['core'],
        'communication'  => ['core', 'people'],
        'guardian_portal'=> ['core', 'people', 'communication'],
        'admissions'     => ['people', 'academics'],
        'finance'        => ['people', 'academics'],
        'hr'             => ['people'],
        'transport'      => ['people'],
        'library'        => ['people'],
        'analytics'      => ['core', 'people', 'academics'],
    ];

    /**
     * A platform operator manages another school's modules. The override is
     * explicit and only ever set by the platform console; ordinary requests
     * always resolve the school from the signed-in account.
     */
    private ?int $schoolOverride;

    public function __construct(?ModuleRepository $repository = null, ?int $schoolOverride = null)
    {
        $this->repository = $repository ?? new ModuleRepository();
        $this->schoolOverride = $schoolOverride !== null && $schoolOverride > 0 ? $schoolOverride : null;
    }

    public static function forSchool(int $schoolId): self
    {
        return new self(null, $schoolId);
    }

    private function activeSchoolId(): ?int
    {
        return $this->schoolOverride ?? TenantContext::schoolId();
    }

    public static function resetCache(): void
    {
        self::$enabledCache = [];
    }

    public function isEnabled(string $moduleKey): bool
    {
        $schoolId = $this->activeSchoolId();
        $cacheKey = $schoolId === null ? 'platform' : (string) $schoolId;

        if (!isset(self::$enabledCache[$cacheKey])) {
            self::$enabledCache[$cacheKey] = $schoolId === null
                ? $this->globalMap()
                : $this->repository->enabledMapForSchool($schoolId);
        }

        // Unknown keys stay enabled: the catalog is the source of truth and a
        // module that predates the registry must not disappear on upgrade.
        return self::$enabledCache[$cacheKey][$moduleKey] ?? true;
    }

    public function all(): array
    {
        $schoolId = $this->activeSchoolId();

        return $schoolId === null ? $this->repository->all() : $this->repository->allForSchool($schoolId);
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public function setEnabled(string $moduleKey, bool $enabled): array
    {
        $module = $this->repository->find($moduleKey);
        if ($module === null) {
            return ['success' => false, 'error' => 'Module not found'];
        }

        if ($module['is_core'] && !$enabled) {
            return ['success' => false, 'error' => 'core_module'];
        }

        if ($enabled && isset(self::DEPENDENCIES[$moduleKey])) {
            foreach (self::DEPENDENCIES[$moduleKey] as $dep) {
                if (!$this->isEnabled($dep)) {
                    return [
                        'success' => false,
                        'error'   => 'missing_dependency:' . $dep,
                    ];
                }
            }
        }

        if (!$enabled) {
            $activeDependents = $this->activeDependents($moduleKey);
            if ($activeDependents !== []) {
                return [
                    'success' => false,
                    'error'   => 'active_dependents:' . implode(',', $activeDependents),
                ];
            }
        }

        $schoolId = $this->activeSchoolId();
        $actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
        if ($schoolId === null) {
            $this->repository->setEnabled($moduleKey, $enabled);
        } else {
            $this->repository->setEnabledForSchool($schoolId, $moduleKey, $enabled, $actorId);
        }
        self::resetCache();

        ActivityLogger::log(
            'module.toggle', 'modules', (int) $module['id'],
            ($enabled ? 'Enabled' : 'Disabled') . ' module ' . $moduleKey
                . ($schoolId === null ? '' : ' for school ' . $schoolId),
            [
                'module' => $moduleKey,
                'school_id' => $schoolId,
                'old' => !$enabled,
                'new' => $enabled,
                'time' => date('Y-m-d H:i:s'),
            ]
        );

        return ['success' => true];
    }

    public function toggle(string $moduleKey, ?bool $enabled = null): bool
    {
        $target = $enabled ?? !$this->isEnabled($moduleKey);
        $res = $this->setEnabled($moduleKey, $target);

        return $res['success'];
    }

    /** @return list<string> modules that declare $moduleKey as a prerequisite and are currently enabled */
    public function activeDependents(string $moduleKey): array
    {
        $dependents = [];
        foreach (self::DEPENDENCIES as $child => $parents) {
            if (in_array($moduleKey, $parents, true) && $this->isEnabled($child)) {
                $dependents[] = $child;
            }
        }

        return $dependents;
    }

    /** @return list<string> prerequisites for a module (for UI tooltips). */
    public function dependenciesFor(string $moduleKey): array
    {
        return self::DEPENDENCIES[$moduleKey] ?? [];
    }

    /** @return array<string,bool> */
    private function globalMap(): array
    {
        $map = [];
        foreach ($this->repository->all() as $module) {
            $map[(string) $module['module_key']] = dbBool($module['is_enabled']);
        }

        return $map;
    }
}
