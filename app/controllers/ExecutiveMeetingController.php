<?php

declare(strict_types=1);

namespace App\Controllers;

use App\ErrorHandler;
use App\Flash;
use App\Repositories\ExecutiveDocumentRepository;
use App\Repositories\ExecutiveMeetingRepository;
use App\Repositories\ExecutiveRepository;
use App\Request;
use App\Services\ExecutiveMeetingService;
use App\Services\ExecutiveService;
use RuntimeException;

final class ExecutiveMeetingController extends ExecutiveBaseController
{
    public function __construct(
        private readonly ExecutiveMeetingRepository $repo = new ExecutiveMeetingRepository(),
        private readonly ExecutiveRepository $org = new ExecutiveRepository(),
        private readonly ExecutiveDocumentRepository $documents = new ExecutiveDocumentRepository(),
        private readonly ExecutiveService $executive = new ExecutiveService(),
        private readonly ExecutiveMeetingService $service = new ExecutiveMeetingService(),
    ) {
    }

    public function index(Request $request): void
    {
        $scope = (string) ($request->query('scope') ?? 'upcoming');
        if (!in_array($scope, ['upcoming', 'past', 'cancelled'], true)) {
            $scope = 'upcoming';
        }
        $this->view('executive/meetings/index', [
            'meetings' => $this->repo->all($scope),
            'scope' => $scope,
            'isManager' => $this->executive->isManager(),
        ]);
    }

    public function create(Request $request): void
    {
        $this->forbidUnless($this->executive->isManager());
        $this->view('executive/meetings/form', [
            'members' => $this->org->assignableMemberships(),
        ]);
    }

    public function store(Request $request): void
    {
        $this->forbidUnless($this->executive->isManager());
        try {
            $id = $this->service->create([
                'title' => (string) $request->post('title', ''),
                'purpose' => (string) $request->post('purpose', ''),
                'scheduled_at' => (string) $request->post('scheduled_at', ''),
                'location' => (string) $request->post('location', ''),
                'type' => (string) $request->post('type', 'executive'),
                'attendees' => $request->postArray('attendees'),
            ]);
            Flash::success(__('executive.meetings.created'));
            $this->redirect('/executive/meetings/' . $id);
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/meetings/create');
        }
    }

    public function show(Request $request): void
    {
        $meeting = $this->load($request);
        $isManager = $this->executive->isManager();
        $membershipId = $this->executive->membershipId();
        if (!$isManager && ($membershipId === null || !$this->repo->isAttendee((int) $meeting['id'], $membershipId))) {
            $this->forbidUnless(false);
        }
        $this->view('executive/meetings/show', [
            'meeting' => $meeting,
            'attendees' => $this->repo->attendees((int) $meeting['id']),
            'actionItems' => $this->repo->actionItems((int) $meeting['id']),
            'decisions' => $this->repo->decisions((int) $meeting['id']),
            'members' => $isManager ? $this->org->assignableMemberships() : [],
            'isManager' => $isManager,
            'documents' => $this->executive->can('executive.documents.view') ? $this->documents->forEntity('meeting', (int) $meeting['id']) : [],
        ]);
    }

    public function attendance(Request $request): void
    {
        $meeting = $this->load($request);
        try {
            $this->service->setAttendance($meeting, (int) $request->post('membership_id', '0'), (string) $request->post('status', 'invited'));
            Flash::success(__('executive.meetings.attendance_updated'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/meetings/' . (int) $meeting['id']);
            return;
        }
        $this->redirect('/executive/meetings/' . (int) $meeting['id'] . '#attendance');
    }

    public function held(Request $request): void
    {
        $meeting = $this->load($request);
        try {
            $this->service->markHeld($meeting);
            Flash::success(__('executive.meetings.held'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/meetings/' . (int) $meeting['id']);
            return;
        }
        $this->redirect('/executive/meetings/' . (int) $meeting['id']);
    }

    public function minutes(Request $request): void
    {
        $meeting = $this->load($request);
        try {
            $this->service->saveMinutes($meeting, (string) $request->post('minutes', ''));
            Flash::success(__('executive.meetings.minutes_saved'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/meetings/' . (int) $meeting['id']);
            return;
        }
        $this->redirect('/executive/meetings/' . (int) $meeting['id'] . '#minutes');
    }

    public function approveMinutes(Request $request): void
    {
        $meeting = $this->load($request);
        try {
            $this->service->approveMinutes($meeting);
            Flash::success(__('executive.meetings.minutes_approved'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/meetings/' . (int) $meeting['id']);
            return;
        }
        $this->redirect('/executive/meetings/' . (int) $meeting['id'] . '#minutes');
    }

    public function decision(Request $request): void
    {
        $meeting = $this->load($request);
        try {
            $id = $this->service->createDecision($meeting, [
                'subject' => (string) $request->post('subject', ''),
                'body' => (string) $request->post('body', ''),
                'department_id' => $request->post('department_id'),
                'owner_membership_id' => $request->post('owner_membership_id'),
            ]);
            Flash::success(__('executive.meetings.decision_created'));
            $this->redirect('/executive/decisions/' . $id);
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/meetings/' . (int) $meeting['id']);
        }
    }

    public function action(Request $request): void
    {
        $meeting = $this->load($request);
        try {
            $id = $this->service->createActionItem($meeting, [
                'title' => (string) $request->post('title', ''),
                'description' => (string) $request->post('description', ''),
                'assignee_membership_id' => $request->post('assignee_membership_id'),
                'due_on' => $request->post('due_on'),
                'priority' => $request->post('priority', 'normal'),
            ]);
            Flash::success(__('executive.meetings.action_created'));
            $this->redirect('/executive/tasks/' . $id);
        } catch (RuntimeException $e) {
            $this->fail($e, '/executive/meetings/' . (int) $meeting['id']);
        }
    }

    private function load(Request $request): array
    {
        $meeting = $this->repo->find((int) $request->paramInt('id'));
        if ($meeting === null) {
            ErrorHandler::renderNotFound();
            exit;
        }
        return $meeting;
    }
}
