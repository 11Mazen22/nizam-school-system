<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Request;
use App\Response;
use App\Services\BulkAccountProvisioningService;

/**
 * Batch onboarding for the roster the school already holds.
 *
 * Restricted to users.manage, like every other account screen. The codes this
 * screen returns are shown once, are never stored in plaintext, and are meant
 * to be printed and handed to each person in person -- the school's approved
 * offline channel. Nothing here sets or reveals a password.
 */
final class BulkOnboardingController extends Controller
{
    public function index(Request $request): void
    {
        Response::noStore();

        $service = new BulkAccountProvisioningService();
        $this->view('users/onboarding', [
            'coverage' => $service->coverage(),
            'types' => BulkAccountProvisioningService::TYPES,
            'results' => null,
            'requested' => null,
        ]);
    }

    public function run(Request $request): void
    {
        Response::noStore();

        $type = (string) ($request->post('person_type', '') ?: '');
        $role = (string) ($request->post('role_code', '') ?: '');
        $limit = (int) ($request->post('limit', '25') ?: 25);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);

        $service = new BulkAccountProvisioningService();
        $result = $service->run($type, $role, $limit, $actorId);

        if ($result['status'] !== 'ok') {
            Flash::set('danger', __('users.onboarding.invalid_request'));
            $this->redirect('/users/onboarding');
            return;
        }

        $this->view('users/onboarding', [
            'coverage' => $service->coverage(),
            'types' => BulkAccountProvisioningService::TYPES,
            'results' => $result,
            'requested' => ['type' => $type, 'role' => $role, 'limit' => $limit],
        ]);
    }
}
