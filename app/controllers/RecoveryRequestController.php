<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Request;
use App\Response;
use App\Services\RecoveryRequestService;
use App\Services\RecoverySettingsService;

/**
 * School-assisted recovery: the public request form and the restricted
 * officer queue.
 *
 * The form is public by design (the person cannot sign in) but discloses
 * nothing: an unknown identifier and a known one produce the same page. The
 * queue is gated on `users.manage`, requires a recorded identity verification
 * before approval, and refuses approval by the same officer who verified.
 */
final class RecoveryRequestController extends Controller
{
    public function __construct(
        private readonly RecoveryRequestService $service = new RecoveryRequestService(),
    ) {
    }

    public function showRequest(Request $request): void
    {
        Response::noStore();
        $this->renderRequest();
    }

    public function submit(Request $request): void
    {
        Response::noStore();

        // A hidden field no person fills. A bot that fills it gets the same
        // confirmation page as everyone else, without a request being filed.
        if (trim((string) ($request->post('website', '') ?? '')) !== '') {
            $this->renderRequest(['received' => ['reference' => null, 'existing' => false]]);
            return;
        }

        $identifier = (string) ($request->post('identifier', '') ?? '');
        $name = (string) ($request->post('requester_name', '') ?? '');
        $contact = (string) ($request->post('contact_note', '') ?? '');
        $reason = (string) ($request->post('reason', '') ?? '');

        $result = $this->service->submit($identifier, $name, $contact, $reason, $request->ip());
        if ($result['status'] !== 'ok') {
            $this->renderRequest([
                'error' => $this->errorFor($result['status']),
                'identifier' => $identifier,
                'fullName' => $name,
                'contact' => $contact,
                'reason' => $reason,
            ]);
            return;
        }

        $this->renderRequest([
            'received' => [
                'reference' => $result['reference'],
                'existing' => $result['existing'],
            ],
            'identifier' => $identifier,
        ]);
    }

    public function queue(Request $request): void
    {
        Response::noStore();
        $this->renderQueue();
    }

    public function verify(Request $request): void
    {
        $id = (int) $request->paramInt('id');
        $result = $this->service->verify(
            $id,
            (int) ($_SESSION['user_id'] ?? 0),
            (string) ($request->post('username', '') ?? ''),
            (string) ($request->post('note', '') ?? '')
        );

        if ($result['status'] !== 'ok') {
            Flash::set('danger', $this->errorFor($result['status']));
        } else {
            Flash::set('success', __('recovery_request.flash.verified', ['username' => $result['username']]));
        }
        $this->redirect('/recovery-queue');
    }

    public function approve(Request $request): void
    {
        $id = (int) $request->paramInt('id');
        $result = $this->service->approve($id, (int) ($_SESSION['user_id'] ?? 0));

        if ($result['status'] !== 'ok') {
            Flash::set('danger', $this->errorFor($result['status']));
            $this->redirect('/recovery-queue');
            return;
        }

        // The code is shown exactly once, in this response. It is never put in
        // the session, a redirect Location, a log or an e-mail.
        $this->renderQueue([
            'issuedCode' => $result['code'],
            'issuedPrefix' => $result['code_prefix'],
            'issuedUser' => $result['full_name'] . ' (' . $result['username'] . ')',
            'issuedExpires' => $result['expires_at'],
        ]);
    }

    public function reject(Request $request): void
    {
        $id = (int) $request->paramInt('id');
        $result = $this->service->reject(
            $id,
            (int) ($_SESSION['user_id'] ?? 0),
            (string) ($request->post('reason', '') ?? '')
        );

        if ($result['status'] !== 'ok') {
            Flash::set('danger', $this->errorFor($result['status']));
        } else {
            Flash::set('success', __('recovery_request.flash.rejected'));
        }
        $this->redirect('/recovery-queue');
    }

    /** @param array<string,mixed> $overrides */
    private function renderRequest(array $overrides = []): void
    {
        $this->view('recovery/request', $overrides + [
            'error' => null,
            'received' => null,
            'identifier' => '',
            'fullName' => '',
            'contact' => '',
            'reason' => '',
            'siteCode' => RecoverySettingsService::siteCode(),
            'supportPhone' => RecoverySettingsService::supportPhone(),
            'supportEmail' => RecoverySettingsService::supportEmail(),
            'requestsAvailable' => RecoveryRequestService::available(),
        ]);
    }

    /** @param array<string,mixed> $overrides */
    private function renderQueue(array $overrides = []): void
    {
        $this->view('recovery/queue', $overrides + [
            'requests' => $this->service->queue(),
            'counts' => $this->service->counts(),
            'viewerId' => (int) ($_SESSION['user_id'] ?? 0),
            'issuedCode' => null,
            'issuedPrefix' => null,
            'issuedUser' => null,
            'issuedExpires' => null,
            'requestsAvailable' => RecoveryRequestService::available(),
        ]);
    }

    private function errorFor(string $status): string
    {
        return match ($status) {
            'invalid_identifier' => __('recovery_request.error.identifier'),
            'throttled' => __('recovery_request.error.throttled'),
            'unavailable' => __('recovery_request.error.unavailable'),
            'not_found' => __('recovery_request.error.not_found'),
            'not_pending', 'not_verified', 'conflict' => __('recovery_request.error.state'),
            'unknown_user' => __('recovery_request.error.unknown_user'),
            'unresolved' => __('recovery_request.error.unresolved'),
            'inactive' => __('recovery_request.error.inactive'),
            'needs_independent_approver' => __('recovery_request.error.independent'),
            'reason_required' => __('recovery_request.error.reason_required'),
            'issue_failed' => __('recovery_request.error.issue_failed'),
            default => __('recovery_request.error.state'),
        };
    }
}
