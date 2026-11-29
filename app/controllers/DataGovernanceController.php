<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\DataGovernanceRepository;
use App\Request;
use App\Response;
use App\Services\DataClassificationService;
use App\Services\DataGovernanceService;
use RuntimeException;

/**
 * Data ownership and the data dictionary. Everything needs data.manage.
 */
final class DataGovernanceController extends Controller
{
    public function __construct(
        private readonly DataGovernanceRepository $repo = new DataGovernanceRepository(),
        private readonly DataGovernanceService $service = new DataGovernanceService(),
        private readonly DataClassificationService $classification = new DataClassificationService(),
    ) {
    }

    public function index(Request $request): void
    {
        $filter = (int) ($request->query('domain') ?? 0);
        $this->view('data/governance', [
            'domains' => $this->repo->domains(),
            'fields' => $this->repo->fields($filter > 0 ? $filter : null),
            'users' => $this->repo->activeUsers(),
            'coverage' => $this->repo->coverage(),
            'sensitivities' => DataGovernanceService::SENSITIVITIES,
            'classification' => $this->classification->matrixWithCounts($this->repo),
            'documentsByLevel' => $this->classification->documentLevels(),
            'filter' => $filter,
        ]);
    }

    public function storeDomain(Request $request): void
    {
        try {
            $custodian = (int) ($request->post('custodian_user_id') ?? 0);
            $this->service->createDomain(
                (string) ($request->post('code') ?? ''),
                (string) ($request->post('name_en') ?? ''),
                (string) ($request->post('name_ar') ?? ''),
                (string) ($request->post('purpose') ?? ''),
                (int) ($request->post('owner_user_id') ?? 0),
                $custodian > 0 ? $custodian : null,
                (string) ($request->post('sensitivity') ?? ''),
                $request->post('last_reviewed_on'),
                $request->post('next_review_on'),
                $this->actorId()
            );
            Flash::success(__('data.gov.domain_saved'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/data-governance#domains');
            return;
        }
        Response::redirect('/data-governance#domains');
    }

    public function retireDomain(Request $request): void
    {
        $domain = $this->repo->findDomain((int) $request->paramInt('id'));
        if ($domain === null) {
            Flash::error(__('data.gov.domain_not_found'));
            Response::redirect('/data-governance#domains');
            return;
        }
        try {
            $this->service->retireDomain($domain, (string) ($request->post('reason') ?? ''), $this->actorId());
            Flash::success(__('data.gov.domain_retired'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/data-governance#domains');
            return;
        }
        Response::redirect('/data-governance#domains');
    }

    public function storeField(Request $request): void
    {
        $domain = $this->repo->findDomain((int) ($request->post('domain_id') ?? 0));
        if ($domain === null) {
            Flash::error(__('data.gov.domain_not_found'));
            Response::redirect('/data-governance#fields');
            return;
        }
        try {
            $this->service->createField(
                $domain,
                (string) ($request->post('table_name') ?? ''),
                (string) ($request->post('column_name') ?? ''),
                (string) ($request->post('meaning_en') ?? ''),
                (string) ($request->post('meaning_ar') ?? ''),
                (string) ($request->post('sensitivity') ?? ''),
                (int) ($request->post('owner_user_id') ?? 0) > 0 ? (int) $request->post('owner_user_id') : null,
                $request->post('notes'),
                $this->actorId()
            );
            Flash::success(__('data.gov.field_saved'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/data-governance#fields');
            return;
        }
        Response::redirect('/data-governance#fields');
    }

    public function updateField(Request $request): void
    {
        $field = $this->repo->findField((int) $request->paramInt('id'));
        if ($field === null) {
            Flash::error(__('data.gov.field_not_found'));
            Response::redirect('/data-governance#fields');
            return;
        }
        try {
            $this->service->updateField(
                $field,
                (string) ($request->post('meaning_en') ?? ''),
                (string) ($request->post('meaning_ar') ?? ''),
                (string) ($request->post('sensitivity') ?? ''),
                (int) ($request->post('owner_user_id') ?? 0) > 0 ? (int) $request->post('owner_user_id') : null,
                $request->post('notes'),
                $this->actorId()
            );
            Flash::success(__('data.gov.field_updated'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/data-governance#fields');
            return;
        }
        Response::redirect('/data-governance#fields');
    }

    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'data.gov.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('data.gov.generic') : $message);
        Response::redirect($back);
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }
}
