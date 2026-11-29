<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Repositories\ClassRepository;
use App\Services\PortalService;

/**
 * Student Affairs workspace.
 *
 * Gated by `welfare.view` / `welfare.manage` on the route and by the welfare
 * module gate. The office sees the confidential support-plan concern because
 * that is the record it owns; the same data reaches a learner or guardian only
 * through the privacy projection in PortalService.
 *
 * Nothing is edited here: logging a discipline record still belongs to
 * WelfareController, opening a support plan to InterventionController. This is
 * the office's daily overview of those modules.
 */
final class StudentAffairsController extends Controller
{
    public function __construct(
        private readonly PortalService $portals = new PortalService(),
    ) {
    }

    /** GET /student-affairs?class_id=N */
    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $classId = (int) ($request->query('class_id') ?? 0);
        $classes = $yearId !== null ? (new ClassRepository())->allForYear($yearId) : [];

        if ($classId > 0 && !in_array($classId, array_map('intval', array_column($classes, 'id')), true)) {
            $classId = 0;
        }

        $workspace = $yearId !== null
            ? $this->portals->studentAffairsWorkspace($yearId, $classId > 0 ? $classId : null)
            : null;

        $this->view('welfare/student-affairs', [
            'workspace' => $workspace,
            'classes' => $classes,
            'classId' => $classId,
            'yearId' => $yearId,
        ]);
    }
}
