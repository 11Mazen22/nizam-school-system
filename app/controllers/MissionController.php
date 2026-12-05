<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Services\MissionService;

/**
 * NIZAM -- the unified mission center.
 *
 * Read-only: the controller resolves the signed-in account and the active
 * academic year, and the service projects the open work from the modules that
 * own each record. The route requires authentication; every generated mission
 * is additionally gated by the permission its destination enforces.
 */
final class MissionController extends Controller
{
    public function __construct(
        private readonly MissionService $missions = new MissionService(),
    ) {
    }

    /** GET /missions */
    public function index(Request $request): void
    {
        $result = $this->missions->forUser(
            (int) ($_SESSION['user_id'] ?? 0),
            AcademicYearContext::activeYearId()
        );

        $this->view('missions/index', [
            'missions' => $result['missions'],
            'summary' => $result['summary'],
            'byRole' => $result['byRole'],
            'failed' => $result['failed'],
            'partial' => $result['partial'],
            'yearId' => AcademicYearContext::activeYearId(),
        ]);
    }
}
