<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Repositories\AccessGovernanceRepository;
use App\Request;
use App\Services\AccessReviewService;
use RuntimeException;

/**
 * The access review worksheet: every live account, the facts behind it, and a
 * named decision with a reason.
 */
final class AccessReviewController extends Controller
{
    public function __construct(
        private readonly AccessReviewService $service = new AccessReviewService(),
        private readonly AccessGovernanceRepository $repo = new AccessGovernanceRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $filters = [
            'q' => trim((string) ($request->query('q') ?? '')),
            'status' => $this->oneOf($request->query('status'), AccessReviewService::STATUSES),
        ];
        $result = $this->repo->paginateReviews($filters, max(1, (int) ($request->query('page') ?? 1)));

        $this->view('access-reviews/index', [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'summary' => $this->repo->reviewSummary(),
            'statuses' => AccessReviewService::STATUSES,
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('access-reviews/form', [
            'scopes' => AccessReviewService::SCOPES,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $created = $this->service->start(
                (string) ($request->post('title') ?? ''),
                (string) ($request->post('scope') ?? 'all'),
                $this->actorId(),
                $request->post('notes')
            );
            Flash::success(__('access_reviews.flash_started', ['reference' => $created['reference'], 'count' => $created['accounts']]));
            $this->redirect('/access-reviews/' . $created['id']);
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
            $this->redirect('/access-reviews/create');
        }
    }

    public function show(Request $request): void
    {
        $review = $this->load($request);
        $this->view('access-reviews/show', [
            'review' => $review,
            'decisions' => $this->repo->decisions((int) $review['id']),
            'decisionsList' => AccessReviewService::DECISIONS,
            'canDecide' => (string) $review['status'] === 'draft',
        ]);
    }

    public function decide(Request $request): void
    {
        $review = $this->load($request);
        try {
            $this->service->decide(
                $review,
                (int) $request->paramInt('userId'),
                (string) ($request->post('decision') ?? ''),
                (string) ($request->post('reason') ?? ''),
                $this->actorId()
            );
            Flash::success(__('access_reviews.flash_decided'));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/access-reviews/' . (int) $review['id']);
    }

    public function complete(Request $request): void
    {
        $review = $this->load($request);
        try {
            $result = $this->service->complete($review, $this->actorId());
            Flash::success(__('access_reviews.flash_completed', ['count' => $result['offboarding']]));
        } catch (RuntimeException $e) {
            Flash::set('danger', $this->message($e));
        }
        $this->redirect('/access-reviews/' . (int) $review['id']);
    }

    private function load(Request $request): array
    {
        $review = $this->repo->findReview((int) $request->paramInt('id'));
        if ($review === null) {
            ErrorHandler::renderNotFound();
            exit;
        }

        return $review;
    }

    private function oneOf(?string $value, array $allowed): string
    {
        return in_array((string) $value, $allowed, true) ? (string) $value : '';
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function message(RuntimeException $e): string
    {
        $key = match ($e->getMessage()) {
            'title_required' => 'access_reviews.error_title',
            'title_too_long', 'field_too_long' => 'access_reviews.error_too_long',
            'invalid_scope' => 'access_reviews.error_scope',
            'no_accounts' => 'access_reviews.error_no_accounts',
            'invalid_decision' => 'access_reviews.error_decision',
            'reason_required' => 'access_reviews.error_reason',
            'unknown_account' => 'access_reviews.error_account',
            'decisions_pending' => 'access_reviews.error_pending',
            'invalid_transition' => 'access_reviews.error_transition',
            'review_not_found' => 'access_reviews.error_not_found',
            default => 'access_reviews.error_generic',
        };

        return __($key);
    }
}
