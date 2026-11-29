<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Repositories\SafetyRepository;
use App\Request;
use App\Services\SafetyService;
use RuntimeException;

/**
 * Safety inspections. Reading needs safety.view; checklist and findings need
 * safety.manage; correction verification and closure need safety.verify.
 */
final class SafetyController extends Controller
{
    public function __construct(
        private readonly SafetyService $service = new SafetyService(),
        private readonly SafetyRepository $repo = new SafetyRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'q' => trim((string) ($request->query('q') ?? '')),
            'status' => $this->oneOf($request->query('status'), ['open', 'closed']),
            'area' => $this->oneOf($request->query('area'), SafetyService::AREAS),
        ];
        $result = $this->repo->paginateInspections($filters, max(1, (int) ($request->query('page') ?? 1)));

        $this->view('safety/index', [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'summary' => $this->repo->summary(),
            'areas' => SafetyService::AREAS,
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('safety/form', [
            'areas' => SafetyService::AREAS,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $created = $this->service->createInspection(
                (string) ($request->post('area') ?? ''),
                (string) ($request->post('inspected_on') ?? ''),
                $request->post('summary'),
                $this->actorId()
            );
            Flash::success(__('safety.flash_created', ['reference' => $created['reference']]));
            $this->redirect('/safety/' . $created['id']);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/safety/create');
        }
    }

    public function show(Request $request): void
    {
        $inspection = $this->load($request);

        $this->view('safety/show', [
            'inspection' => $inspection,
            'checks' => $this->repo->checkItems((int) $inspection['id']),
            'findings' => $this->repo->findings((int) $inspection['id']),
            'results' => SafetyService::RESULTS,
            'severities' => SafetyService::SEVERITIES,
            'canManage' => hasPermission('safety.manage'),
            'canVerify' => hasPermission('safety.verify'),
        ]);
    }

    public function addCheck(Request $request): void
    {
        $inspection = $this->load($request);
        try {
            $this->service->addCheckItem(
                $inspection,
                (string) ($request->post('label') ?? ''),
                (string) ($request->post('result') ?? ''),
                $request->post('note'),
                $this->actorId()
            );
            Flash::success(__('safety.flash_check_added'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/safety/' . (int) $inspection['id']);
    }

    public function addFinding(Request $request): void
    {
        $inspection = $this->load($request);
        try {
            $this->service->addFinding(
                $inspection,
                (string) ($request->post('severity') ?? ''),
                (string) ($request->post('description') ?? ''),
                $request->post('corrective_action'),
                $request->post('due_on'),
                $this->intOrNull($request->post('check_item_id')),
                $this->actorId()
            );
            Flash::success(__('safety.flash_finding_added'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/safety/' . (int) $inspection['id']);
    }

    public function correctFinding(Request $request): void
    {
        $inspection = $this->load($request);
        $finding = $this->loadFinding($request, (int) $inspection['id']);
        try {
            $this->service->correct($finding, (string) ($request->post('note') ?? ''), $this->actorId());
            Flash::success(__('safety.flash_corrected'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/safety/' . (int) $inspection['id']);
    }

    public function verifyFinding(Request $request): void
    {
        $inspection = $this->load($request);
        $finding = $this->loadFinding($request, (int) $inspection['id']);
        try {
            $this->service->verify($finding, (string) ($request->post('note') ?? ''), $this->actorId());
            Flash::success(__('safety.flash_verified'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/safety/' . (int) $inspection['id']);
    }

    public function close(Request $request): void
    {
        $inspection = $this->load($request);
        try {
            $this->service->close($inspection, $this->actorId());
            Flash::success(__('safety.flash_closed'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/safety/' . (int) $inspection['id']);
    }

    private function load(Request $request): array
    {
        $inspection = $this->repo->findInspection((int) $request->paramInt('id'));
        if ($inspection === null) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $inspection;
    }

    private function loadFinding(Request $request, int $inspectionId): array
    {
        $finding = $this->repo->findFinding((int) $request->paramInt('findingId'));
        if ($finding === null || (int) $finding['inspection_id'] !== $inspectionId) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $finding;
    }

    private function oneOf(?string $value, array $allowed): string
    {
        return in_array((string) $value, $allowed, true) ? (string) $value : '';
    }

    private function intOrNull(mixed $value): ?int
    {
        $value = trim((string) $value);

        return $value === '' ? null : (int) $value;
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function message(RuntimeException $e): string
    {
        $key = match ($e->getMessage()) {
            'invalid_area' => 'safety.error_area',
            'invalid_date' => 'safety.error_date',
            'future_inspection' => 'safety.error_future',
            'label_required' => 'safety.error_label',
            'invalid_result' => 'safety.error_result',
            'invalid_severity' => 'safety.error_severity',
            'description_required' => 'safety.error_description',
            'unknown_check_item' => 'safety.error_check_item',
            'correction_note_required' => 'safety.error_correction_note',
            'verification_note_required' => 'safety.error_verification_note',
            'verifier_must_differ' => 'safety.error_verifier',
            'checklist_required' => 'safety.error_checklist',
            'findings_open' => 'safety.error_findings_open',
            'findings_unverified' => 'safety.error_findings_unverified',
            'inspection_closed' => 'safety.error_closed',
            'invalid_transition' => 'safety.error_transition',
            'field_too_long' => 'safety.error_too_long',
            'inspection_not_found', 'finding_not_found' => 'safety.error_not_found',
            default => 'safety.error_generic',
        };

        return __($key);
    }
}
