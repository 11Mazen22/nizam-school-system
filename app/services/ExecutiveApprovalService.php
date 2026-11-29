<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ExecutiveApprovalRepository;

/**
 * The Executive Office approval queue, scoped by real authority.
 *
 * A queue is only shown to a member who can actually act on it: decisions need
 * `executive.decisions.approve`, requests need `executive.requests.process`,
 * task completion needs `executive.tasks.review`, minutes need
 * `executive.meetings.manage`. Delegated acting authority counts, because the
 * check goes through ExecutiveAuthorityService rather than the raw session.
 * The page therefore never asks someone to review something they cannot decide.
 */
final class ExecutiveApprovalService
{
    public function __construct(
        private readonly ExecutiveApprovalRepository $repo = new ExecutiveApprovalRepository(),
        private readonly ExecutiveAuthorityService $authority = new ExecutiveAuthorityService(),
    ) {
    }

    /**
     * @return array{
     *   decisions:list<array<string,mixed>>,
     *   requests:list<array<string,mixed>>,
     *   tasks:list<array<string,mixed>>,
     *   minutes:list<array<string,mixed>>,
     *   total:int,
     *   can:array{decisions:bool,requests:bool,tasks:bool,minutes:bool}
     * }
     */
    public function queue(): array
    {
        $can = [
            'decisions' => $this->authority->can('executive.decisions.approve'),
            'requests' => $this->authority->can('executive.requests.process'),
            'tasks' => $this->authority->can('executive.tasks.review'),
            'minutes' => $this->authority->can('executive.meetings.manage'),
        ];

        $decisions = $can['decisions'] ? $this->repo->decisionsAwaitingApproval() : [];
        $requests = $can['requests'] ? $this->repo->requestsAwaitingAction() : [];
        $tasks = $can['tasks'] ? $this->repo->tasksAwaitingVerification() : [];
        $minutes = $can['minutes'] ? $this->repo->minutesAwaitingApproval() : [];

        return [
            'decisions' => $decisions,
            'requests' => $requests,
            'tasks' => $tasks,
            'minutes' => $minutes,
            'total' => count($decisions) + count($requests) + count($tasks) + count($minutes),
            'can' => $can,
        ];
    }
}
