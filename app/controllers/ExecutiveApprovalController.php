<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Request;
use App\Services\ExecutiveApprovalService;

/**
 * Executive Office approval centre.
 *
 * One queue for every matter that is waiting for a decision the current member
 * is authorised to make, with a direct link to the record that owns the action.
 */
final class ExecutiveApprovalController extends ExecutiveBaseController
{
    public function __construct(
        private readonly ExecutiveApprovalService $approvals = new ExecutiveApprovalService(),
    ) {
    }

    public function index(Request $request): void
    {
        $queue = $this->approvals->queue();
        $this->view('executive/approvals', [
            'decisions' => $queue['decisions'],
            'requests' => $queue['requests'],
            'tasks' => $queue['tasks'],
            'minutes' => $queue['minutes'],
            'total' => $queue['total'],
            'can' => $queue['can'],
        ]);
    }
}
