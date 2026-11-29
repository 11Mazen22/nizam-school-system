<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Request;
use App\Services\DataQualityService;
use App\Services\DuplicatePersonService;

/**
 * REQ-6.4 -- the school-wide duplicate-person report.
 *
 * Read-only by design: the screen shows identifier evidence and links to the
 * real records, and the officer decides. Nothing here merges or deletes a
 * person.
 */
final class DataQualityController extends Controller
{
    public function __construct(
        private readonly DataQualityService $quality = new DataQualityService(),
        private readonly DuplicatePersonService $duplicates = new DuplicatePersonService(),
    ) {
    }

    public function index(Request $request): void
    {
        $this->view('data-quality/index', [
            'issues' => $this->quality->audit(),
            'duplicates' => $this->duplicates->report(),
        ]);
    }
}
