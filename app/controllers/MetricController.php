<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Request;
use App\Services\MetricCatalogueService;

/**
 * REQ-21.1 / REQ-21.2 / REQ-21.3 -- every headline figure, its definition,
 * its source, its owner and the screen that acts on it.
 */
final class MetricController extends Controller
{
    public function __construct(
        private readonly MetricCatalogueService $metrics = new MetricCatalogueService(),
    ) {
    }

    public function index(Request $request): void
    {
        $this->view('metrics/index', [
            'rows' => $this->metrics->rows(),
            'definitions' => $this->metrics->definitions(),
        ]);
    }
}
