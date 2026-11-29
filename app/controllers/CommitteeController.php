<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\CommitteeRepository;
use App\Request;
use App\Response;
use App\Services\CommitteeService;
use RuntimeException;

/**
 * Committees, their members, meetings and actions.
 * Viewing needs committees.view; every write needs committees.manage.
 */
final class CommitteeController extends Controller
{
    public function __construct(
        private readonly CommitteeRepository $repo = new CommitteeRepository(),
        private readonly CommitteeService $service = new CommitteeService(),
    ) {
    }

    public function index(Request $request): void
    {
        $committees = $this->repo->committees();
        $this->view('committees/index', [
            'committees' => $committees,
            'active_count' => count(array_filter($committees, static fn (array $c): bool => (int) $c['is_active'] === 1)),
            'open_actions' => array_sum(array_map(static fn (array $c): int => (int) $c['open_actions'], $committees)),
        ]);
    }

    public function show(Request $request): void
    {
        $committee = $this->repo->findCommittee((int) $request->paramInt('id'));
        if ($committee === null) {
            Flash::error(__('committees.not_found'));
            Response::redirect('/committees');
            return;
        }

        $this->view('committees/show', [
            'committee' => $committee,
            'members' => $this->repo->members((int) $committee['id']),
            'meetings' => $this->repo->meetings((int) $committee['id']),
            'actions' => $this->repo->actions((int) $committee['id']),
            'users' => $this->repo->activeUsers(),
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $id = $this->service->createCommittee(
                (string) ($request->post('code') ?? ''),
                (string) ($request->post('name_en') ?? ''),
                (string) ($request->post('name_ar') ?? ''),
                (string) ($request->post('purpose') ?? ''),
                (string) ($request->post('kind') ?? 'standing'),
                $this->actorId()
            );
            Flash::success(__('committees.created'));
            Response::redirect('/committees/' . $id);
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
    }

    public function update(Request $request): void
    {
        $committee = $this->repo->findCommittee((int) $request->paramInt('id'));
        if ($committee === null) {
            Flash::error(__('committees.not_found'));
            Response::redirect('/committees');
            return;
        }

        try {
            $this->service->updateCommittee(
                $committee,
                (string) ($request->post('code') ?? ''),
                (string) ($request->post('name_en') ?? ''),
                (string) ($request->post('name_ar') ?? ''),
                (string) ($request->post('purpose') ?? ''),
                (string) ($request->post('kind') ?? 'standing'),
                $this->actorId()
            );
            Flash::success(__('committees.updated'));
            Response::redirect('/committees/' . (int) $committee['id']);
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
    }

    public function toggle(Request $request): void
    {
        $committee = $this->repo->findCommittee((int) $request->paramInt('id'));
        if ($committee === null) {
            Flash::error(__('committees.not_found'));
            Response::redirect('/committees');
            return;
        }

        try {
            $this->service->setCommitteeActive($committee, (int) $committee['is_active'] !== 1, $this->actorId());
            Flash::success(__('committees.status_changed'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/committees/' . (int) $committee['id']);
        }
        Response::redirect('/committees/' . (int) $committee['id']);
    }

    public function addMember(Request $request): void
    {
        $committee = $this->repo->findCommittee((int) $request->paramInt('id'));
        if ($committee === null) {
            Flash::error(__('committees.not_found'));
            Response::redirect('/committees');
            return;
        }

        try {
            $this->service->addMember(
                $committee,
                (int) ($request->post('user_id') ?? 0),
                (string) ($request->post('seat') ?? 'member'),
                $this->actorId()
            );
            Flash::success(__('committees.member_added'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/committees/' . (int) $committee['id']);
        }
        Response::redirect('/committees/' . (int) $committee['id']);
    }

    public function endMember(Request $request): void
    {
        $committee = $this->repo->findCommittee((int) $request->paramInt('id'));
        $member = $this->repo->findMembership((int) $request->paramInt('memberId'));
        if ($committee === null || $member === null) {
            Flash::error(__('committees.member_not_found'));
            Response::redirect('/committees');
            return;
        }

        try {
            $this->service->endMember($committee, $member, $this->actorId());
            Flash::success(__('committees.member_ended'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/committees/' . (int) $committee['id']);
        }
        Response::redirect('/committees/' . (int) $committee['id']);
    }

    public function setChair(Request $request): void
    {
        $committee = $this->repo->findCommittee((int) $request->paramInt('id'));
        if ($committee === null) {
            Flash::error(__('committees.not_found'));
            Response::redirect('/committees');
            return;
        }

        try {
            $this->service->setChair($committee, (int) ($request->post('user_id') ?? 0), $this->actorId());
            Flash::success(__('committees.chair_set'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/committees/' . (int) $committee['id']);
        }
        Response::redirect('/committees/' . (int) $committee['id']);
    }

    public function storeMeeting(Request $request): void
    {
        $committee = $this->repo->findCommittee((int) $request->paramInt('id'));
        if ($committee === null) {
            Flash::error(__('committees.not_found'));
            Response::redirect('/committees');
            return;
        }

        try {
            $this->service->addMeeting(
                $committee,
                (string) ($request->post('scheduled_at') ?? ''),
                (string) ($request->post('location') ?? ''),
                (string) ($request->post('agenda') ?? ''),
                $this->actorId()
            );
            Flash::success(__('committees.meeting_scheduled'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/committees/' . (int) $committee['id']);
        }
        Response::redirect('/committees/' . (int) $committee['id']);
    }

    public function holdMeeting(Request $request): void
    {
        $committee = $this->repo->findCommittee((int) $request->paramInt('id'));
        $meeting = $this->repo->findMeeting((int) $request->paramInt('meetingId'));
        if ($committee === null || $meeting === null) {
            Flash::error(__('committees.meeting_not_found'));
            Response::redirect('/committees');
            return;
        }

        try {
            $this->service->holdMeeting($committee, $meeting, (string) ($request->post('minutes') ?? ''), $this->actorId());
            Flash::success(__('committees.meeting_held'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/committees/' . (int) $committee['id']);
        }
        Response::redirect('/committees/' . (int) $committee['id']);
    }

    public function cancelMeeting(Request $request): void
    {
        $committee = $this->repo->findCommittee((int) $request->paramInt('id'));
        $meeting = $this->repo->findMeeting((int) $request->paramInt('meetingId'));
        if ($committee === null || $meeting === null) {
            Flash::error(__('committees.meeting_not_found'));
            Response::redirect('/committees');
            return;
        }

        try {
            $this->service->cancelMeeting($committee, $meeting, $this->actorId());
            Flash::success(__('committees.meeting_cancelled'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/committees/' . (int) $committee['id']);
        }
        Response::redirect('/committees/' . (int) $committee['id']);
    }

    public function storeAction(Request $request): void
    {
        $committee = $this->repo->findCommittee((int) $request->paramInt('id'));
        if ($committee === null) {
            Flash::error(__('committees.not_found'));
            Response::redirect('/committees');
            return;
        }

        $meetingId = (int) ($request->post('meeting_id') ?? 0);

        try {
            $this->service->addAction(
                $committee,
                $meetingId > 0 ? $meetingId : null,
                (string) ($request->post('title') ?? ''),
                (int) ($request->post('owner_user_id') ?? 0),
                (string) ($request->post('due_date') ?? ''),
                $this->actorId()
            );
            Flash::success(__('committees.action_opened'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/committees/' . (int) $committee['id']);
        }
        Response::redirect('/committees/' . (int) $committee['id']);
    }

    public function completeAction(Request $request): void
    {
        $committee = $this->repo->findCommittee((int) $request->paramInt('id'));
        $action = $this->repo->findAction((int) $request->paramInt('actionId'));
        if ($committee === null || $action === null) {
            Flash::error(__('committees.action_not_found'));
            Response::redirect('/committees');
            return;
        }

        try {
            $this->service->completeAction($committee, $action, (string) ($request->post('outcome') ?? ''), $this->actorId());
            Flash::success(__('committees.action_completed'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/committees/' . (int) $committee['id']);
        }
        Response::redirect('/committees/' . (int) $committee['id']);
    }

    public function cancelAction(Request $request): void
    {
        $committee = $this->repo->findCommittee((int) $request->paramInt('id'));
        $action = $this->repo->findAction((int) $request->paramInt('actionId'));
        if ($committee === null || $action === null) {
            Flash::error(__('committees.action_not_found'));
            Response::redirect('/committees');
            return;
        }

        try {
            $this->service->cancelAction($committee, $action, $this->actorId());
            Flash::success(__('committees.action_cancelled'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/committees/' . (int) $committee['id']);
        }
        Response::redirect('/committees/' . (int) $committee['id']);
    }

    private function actorId(): ?int
    {
        $id = (int) ($_SESSION['user_id'] ?? 0);

        return $id > 0 ? $id : null;
    }

    private function fail(RuntimeException $e, string $redirect = '/committees'): void
    {
        $key = 'committees.error.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('committees.error.generic') : $message);
        Response::redirect($redirect);
    }
}
