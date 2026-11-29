<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\GuardianRepository;
use App\Repositories\PrivacyRepository;
use App\Repositories\StudentRepository;
use App\Repositories\UserRepository;
use App\Request;
use App\Response;
use App\Services\PrivacyService;
use RuntimeException;

/**
 * Privacy register (REQ-18.6).
 *
 * The screen records facts the school is given; it never decides lawfulness.
 * Every write is gated by privacy.manage on the route *and* re-checked in the
 * service, so a controller mistake cannot widen authority.
 */
final class PrivacyController extends Controller
{
    public function __construct(
        private readonly PrivacyRepository $repo = new PrivacyRepository(),
        private readonly PrivacyService $service = new PrivacyService(),
    ) {
    }

    public function index(Request $request): void
    {
        $this->view('privacy/index', [
            'counts' => $this->repo->counts(),
            'consents' => $this->repo->consents(null, null, 100),
            'requests' => $this->repo->requests(null, 100),
            'incidents' => $this->repo->incidents(100),
            'kinds' => PrivacyService::REQUEST_KINDS,
            'subjectTypes' => PrivacyService::SUBJECT_TYPES,
        ]);
    }

    public function consentForm(Request $request): void
    {
        $this->view('privacy/consent_form', [
            'students' => (new StudentRepository())->all('active'),
            'guardians' => (new GuardianRepository())->all(),
            'staff' => (new UserRepository())->all(),
            'lawfulBases' => PrivacyService::LAWFUL_BASES,
            'forms' => PrivacyService::FORMS,
        ]);
    }

    public function storeConsent(Request $request): void
    {
        [$subjectType, $subjectId] = $this->subject($request);
        try {
            $this->service->registerConsent(
                $subjectType,
                $subjectId,
                (string) ($request->post('purpose') ?? ''),
                (string) ($request->post('lawful_basis') ?? ''),
                (string) ($request->post('scope') ?? ''),
                (string) ($request->post('form') ?? ''),
                (string) ($request->post('reference') ?? ''),
                $request->post('guardian_reference'),
                (string) ($request->post('granted_on') ?? ''),
                $request->post('expires_on'),
                $this->actorId()
            );
            Flash::success(__('privacy.consent_saved'));
            Response::redirect('/privacy');
        } catch (RuntimeException $e) {
            $this->fail($e, '/privacy/consents/new');
        }
    }

    public function withdrawConsent(Request $request): void
    {
        $consent = $this->repo->findConsent((int) $request->paramInt('id'));
        if ($consent === null) {
            Flash::error(__('privacy.consent_not_found'));
            Response::redirect('/privacy');
            return;
        }
        try {
            $this->service->withdrawConsent(
                $consent,
                (string) ($request->post('withdrawn_on') ?? date('Y-m-d')),
                (string) ($request->post('reason') ?? ''),
                $this->actorId()
            );
            Flash::success(__('privacy.consent_withdrawn'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/privacy');
            return;
        }
        Response::redirect('/privacy');
    }

    public function requestForm(Request $request): void
    {
        $activeConsents = array_values(array_filter(
            $this->repo->consents(null, null, 200),
            static fn (array $consent): bool => (string) ($consent['withdrawn_on'] ?? '') === ''
        ));
        $this->view('privacy/request_form', [
            'students' => (new StudentRepository())->all('active'),
            'guardians' => (new GuardianRepository())->all(),
            'staff' => (new UserRepository())->all(),
            'consents' => $activeConsents,
            'kinds' => PrivacyService::REQUEST_KINDS,
        ]);
    }

    public function storeRequest(Request $request): void
    {
        [$subjectType, $subjectId] = $this->subject($request);
        try {
            $this->service->recordRequest(
                $subjectType,
                $subjectId,
                (string) ($request->post('kind') ?? ''),
                (int) ($request->post('consent_id') ?? 0),
                (string) ($request->post('details') ?? ''),
                (string) ($request->post('received_on') ?? ''),
                $this->actorId()
            );
            Flash::success(__('privacy.request_saved'));
            Response::redirect('/privacy');
        } catch (RuntimeException $e) {
            $this->fail($e, '/privacy/requests/new');
        }
    }

    public function verifyRequest(Request $request): void
    {
        $entry = $this->repo->findRequest((int) $request->paramInt('id'));
        if ($entry === null) {
            Flash::error(__('privacy.request_not_found'));
            Response::redirect('/privacy');
            return;
        }
        try {
            $this->service->verifyRequest($entry, (string) ($request->post('note') ?? ''), $this->actorId());
            Flash::success(__('privacy.request_verified'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/privacy');
            return;
        }
        Response::redirect('/privacy');
    }

    public function decideRequest(Request $request): void
    {
        $entry = $this->repo->findRequest((int) $request->paramInt('id'));
        if ($entry === null) {
            Flash::error(__('privacy.request_not_found'));
            Response::redirect('/privacy');
            return;
        }
        try {
            $this->service->decideRequest(
                $entry,
                (string) ($request->post('decision') ?? ''),
                (string) ($request->post('note') ?? ''),
                $this->actorId()
            );
            Flash::success(__('privacy.request_decided'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/privacy');
            return;
        }
        Response::redirect('/privacy');
    }

    public function storeIncident(Request $request): void
    {
        $estimated = $request->post('estimated_records');
        try {
            $this->service->recordIncident(
                (string) ($request->post('discovered_at') ?? ''),
                (string) ($request->post('description') ?? ''),
                (string) ($request->post('categories_affected') ?? ''),
                $estimated === null || trim($estimated) === '' ? null : (int) $estimated,
                $this->actorId()
            );
            Flash::success(__('privacy.incident_saved'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/privacy#incidents');
            return;
        }
        Response::redirect('/privacy#incidents');
    }

    public function containIncident(Request $request): void
    {
        $incident = $this->repo->findIncident((int) $request->paramInt('id'));
        if ($incident === null) {
            Flash::error(__('privacy.incident_not_found'));
            Response::redirect('/privacy');
            return;
        }
        try {
            $this->service->containIncident($incident, (string) ($request->post('containment') ?? ''), $this->actorId());
            Flash::success(__('privacy.incident_contained'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/privacy');
            return;
        }
        Response::redirect('/privacy#incidents');
    }

    public function closeIncident(Request $request): void
    {
        $incident = $this->repo->findIncident((int) $request->paramInt('id'));
        if ($incident === null) {
            Flash::error(__('privacy.incident_not_found'));
            Response::redirect('/privacy');
            return;
        }
        try {
            $this->service->closeIncident($incident, $this->actorId());
            Flash::success(__('privacy.incident_closed'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/privacy');
            return;
        }
        Response::redirect('/privacy#incidents');
    }

    public function notifyIncident(Request $request): void
    {
        $incident = $this->repo->findIncident((int) $request->paramInt('id'));
        if ($incident === null) {
            Flash::error(__('privacy.incident_not_found'));
            Response::redirect('/privacy');
            return;
        }
        try {
            $this->service->notifyIncident($incident, (string) ($request->post('side') ?? ''), $this->actorId());
            Flash::success(__('privacy.incident_notified'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/privacy');
            return;
        }
        Response::redirect('/privacy#incidents');
    }

    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'privacy.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('privacy.generic') : $message);
        Response::redirect($back);
    }

    /**
     * One select carries the subject as "type:id". Splitting it here keeps the
     * type and the id from drifting apart in two independent fields, which is
     * the way a guardian id can end up recorded as a learner.
     *
     * @return array{0:string,1:int}
     */
    private function subject(Request $request): array
    {
        $raw = (string) ($request->post('subject') ?? '');
        if (preg_match('/^(student|guardian|staff):(\d+)$/', $raw, $matches) === 1) {
            return [$matches[1], (int) $matches[2]];
        }

        return ['', 0];
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }
}

