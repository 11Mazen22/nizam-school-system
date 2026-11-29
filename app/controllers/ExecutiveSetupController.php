<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Flash;
use App\Repositories\ExecutiveRepository;
use App\Request;
use App\Services\ExecutiveSetupService;
use RuntimeException;

/**
 * Guided activation of the Executive Office.
 *
 * Every stage is reachable at any time, so an administrator can go back and
 * correct the organisation after adding members; the readiness gate on the
 * review stage is what actually blocks activation.
 */
final class ExecutiveSetupController extends ExecutiveBaseController
{
    public function __construct(
        private readonly ExecutiveRepository $org = new ExecutiveRepository(),
        private readonly ExecutiveSetupService $setup = new ExecutiveSetupService(),
    ) {
    }

    public function index(Request $request): void
    {
        $this->forbidUnless(hasPermission('executive.configure'));
        $steps = $this->setup->steps();
        $step = (string) ($request->query('step') ?? 'organisation');
        if (!isset($steps[$step])) {
            $step = 'organisation';
        }

        $data = [
            'steps' => $steps,
            'step' => $step,
            'state' => $this->setup->state(),
            'workflow' => $this->setup->workflow(),
        ];

        if ($step === 'organisation') {
            $data['positions'] = $this->org->positions(false);
            $data['departments'] = $this->org->departments(false);
        }
        if ($step === 'members') {
            $data += [
                'positions' => $this->org->positions(false),
                'departments' => $this->org->departments(false),
                'memberships' => $this->org->memberships('all'),
                'users' => $this->org->selectableUsers(),
                'teachers' => $this->org->selectableTeachers(),
            ];
        }

        $this->view('executive/setup', $data);
    }

    public function saveSettings(Request $request): void
    {
        $this->forbidUnless(hasPermission('executive.configure'));
        try {
            $this->setup->saveOperationalSettings((int) $request->post('reminder_days', '3'));
            Flash::success(__('executive.setup.settings_saved'));
        } catch (RuntimeException $e) {
            Flash::error(__('executive.setup.settings_invalid'));
        }
        $this->redirect('/executive/setup?step=settings');
    }

    public function complete(Request $request): void
    {
        $this->forbidUnless(hasPermission('executive.configure'));
        try {
            $this->setup->activate((int) ($_SESSION['user_id'] ?? 0));
            Flash::success(__('executive.setup.activated'));
        } catch (RuntimeException $e) {
            Flash::error(__('executive.setup.not_ready_error'));
        }
        $this->redirect('/executive/setup?step=review');
    }
}
