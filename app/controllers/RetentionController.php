<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\RetentionRepository;
use App\Request;
use App\Response;
use App\Services\RetentionService;
use RuntimeException;

/**
 * Retention policy, legal hold and disposal screens.
 *
 * Reading and policy/hold work need records.manage; deciding a disposal needs
 * records.approve, and the service refuses a decision by the officer who
 * prepared it.
 */
final class RetentionController extends Controller
{
    public function __construct(
        private readonly RetentionRepository $repo = new RetentionRepository(),
        private readonly RetentionService $service = new RetentionService(),
    ) {
    }

    public function index(Request $request): void
    {
        $this->view('records/retention', [
            'policies' => $this->repo->policies(),
            'holds' => $this->repo->holds(),
            'dispositions' => $this->repo->dispositions(),
            'domains' => array_keys(RetentionService::domains()),
            'units' => RetentionService::UNITS,
        ]);
    }

    public function storePolicy(Request $request): void
    {
        try {
            $this->service->createPolicy(
                (string) ($request->post('domain') ?? ''),
                (string) ($request->post('label') ?? ''),
                (string) ($request->post('retention_value') ?? ''),
                (string) ($request->post('retention_unit') ?? ''),
                (string) ($request->post('basis') ?? ''),
                $this->actorId()
            );
            Flash::success(__('records.retention.policy_saved'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/records/retention#policies');
            return;
        }
        Response::redirect('/records/retention#policies');
    }

    public function retirePolicy(Request $request): void
    {
        $policy = $this->repo->findPolicy((int) $request->paramInt('id'));
        if ($policy === null) {
            Flash::error(__('records.retention.policy_not_found'));
            Response::redirect('/records/retention#policies');
            return;
        }
        try {
            $this->service->retirePolicy($policy, (string) ($request->post('reason') ?? ''), $this->actorId());
            Flash::success(__('records.retention.policy_retired'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/records/retention#policies');
            return;
        }
        Response::redirect('/records/retention#policies');
    }

    public function storeHold(Request $request): void
    {
        try {
            $this->service->placeHold(
                $request->post('domain'),
                (string) ($request->post('reason') ?? ''),
                (string) ($request->post('authority_reference') ?? ''),
                $this->actorId()
            );
            Flash::success(__('records.retention.hold_placed'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/records/retention#holds');
            return;
        }
        Response::redirect('/records/retention#holds');
    }

    public function releaseHold(Request $request): void
    {
        $hold = $this->repo->findHold((int) $request->paramInt('id'));
        if ($hold === null) {
            Flash::error(__('records.retention.hold_not_found'));
            Response::redirect('/records/retention#holds');
            return;
        }
        try {
            $this->service->releaseHold($hold, (string) ($request->post('reason') ?? ''), $this->actorId());
            Flash::success(__('records.retention.hold_released'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/records/retention#holds');
            return;
        }
        Response::redirect('/records/retention#holds');
    }

    public function prepareDisposition(Request $request): void
    {
        $policy = $this->repo->findPolicy((int) $request->paramInt('id'));
        if ($policy === null) {
            Flash::error(__('records.retention.policy_not_found'));
            Response::redirect('/records/retention#policies');
            return;
        }
        try {
            $this->service->prepareDisposition($policy, $this->actorId());
            Flash::success(__('records.retention.disposal_prepared'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/records/retention#disposals');
            return;
        }
        Response::redirect('/records/retention#disposals');
    }

    public function approveDisposition(Request $request): void
    {
        $this->decideDisposition($request, true);
    }

    public function rejectDisposition(Request $request): void
    {
        $this->decideDisposition($request, false);
    }

    private function decideDisposition(Request $request, bool $approve): void
    {
        $disposition = $this->repo->findDisposition((int) $request->paramInt('id'));
        if ($disposition === null) {
            Flash::error(__('records.retention.disposition_not_found'));
            Response::redirect('/records/retention#disposals');
            return;
        }
        try {
            if ($approve) {
                $this->service->approveDisposition($disposition, $request->post('note'), $this->actorId());
                Flash::success(__('records.retention.disposal_completed'));
            } else {
                $this->service->rejectDisposition($disposition, (string) ($request->post('note') ?? ''), $this->actorId());
                Flash::success(__('records.retention.disposal_rejected'));
            }
        } catch (RuntimeException $e) {
            $this->fail($e, '/records/retention#disposals');
            return;
        }
        Response::redirect('/records/retention#disposals');
    }

    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'records.retention.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('records.retention.generic') : $message);
        Response::redirect($back);
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }
}
