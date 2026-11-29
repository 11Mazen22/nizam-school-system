<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Request;
use App\Services\ApprovalService;
use RuntimeException;

/**
 * REQ-15.5 -- the one approval inbox.
 *
 * The screen never decides anything itself: it hands the decision to
 * ApprovalService, which validates the permission, the required written reason
 * and the self-decision rule, then lets the domain service take the transition.
 */
final class ApprovalController extends Controller
{
    public function index(Request $request): void
    {
        $service = new ApprovalService();

        $this->view('approvals/index', [
            'groups' => $service->pending(),
            'pendingCounts' => $service->pendingCounts(),
            'pendingTotal' => $service->pendingTotal(),
            'definitions' => $service->definitions(),
            'history' => $service->history(50),
            'decidedCounts' => $service->decidedCounts(),
        ]);
    }

    public function decide(Request $request): void
    {
        $source = (string) ($request->post('source') ?? '');
        $subjectId = (int) ($request->post('subject_id') ?? 0);
        $action = (string) ($request->post('action') ?? '');

        try {
            (new ApprovalService())->decide(
                $source,
                $subjectId,
                $action,
                $request->post('note'),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
            Flash::success(__('approvals.decided'));
        } catch (RuntimeException $e) {
            $key = 'approvals.err_' . $e->getMessage();
            $message = __($key);
            Flash::error($message === $key ? __('approvals.err_generic') : $message);
        }

        $this->redirect('/approvals');
    }
}
