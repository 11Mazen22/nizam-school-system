<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Flash;
use App\Repositories\ExecutiveRepository;
use App\Request;
use App\Services\ExecutiveDelegationService;
use RuntimeException;

final class ExecutiveDelegationController extends ExecutiveBaseController
{
    public function __construct(
        private readonly ExecutiveRepository $org = new ExecutiveRepository(),
        private readonly ExecutiveDelegationService $service = new ExecutiveDelegationService(),
    ) {
    }

    public function index(Request $request): void
    {
        $this->view('executive/delegations/index', [
            'delegations' => $this->service->visible(),
            'active' => $this->service->active(),
            'members' => $this->service->canManage() ? $this->org->assignableMemberships() : [],
            'canManage' => $this->service->canManage(),
            'scopes' => ExecutiveDelegationService::SCOPES,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $this->service->create([
                'delegator_membership_id' => $request->post('delegator_membership_id'),
                'delegate_membership_id' => $request->post('delegate_membership_id'),
                'scope' => (string) $request->post('scope', 'tasks'),
                'starts_on' => (string) $request->post('starts_on', ''),
                'ends_on' => (string) $request->post('ends_on', ''),
                'reason' => (string) $request->post('reason', ''),
            ]);
            Flash::success(__('executive.delegations.created'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/delegations');
        }
        $this->redirect('/executive/delegations');
    }

    public function revoke(Request $request): void
    {
        try {
            $this->service->revoke((int) $request->paramInt('id'), (string) $request->post('reason', ''));
            Flash::success(__('executive.delegations.revoked'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/delegations');
        }
        $this->redirect('/executive/delegations');
    }
}
