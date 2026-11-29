<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ExecutiveRequestRepository;
use App\Repositories\FrontOfficeRepository;

/**
 * The unified request desk (REQ-J.2).
 *
 * The two registers stay separate rows because they are different authority
 * channels: a front-office request is a public/desk case with an SLA clock,
 * while an executive request is an internal administrative request with an
 * approval decision. The desk is the single read model over both, so a manager
 * sees every open request in one list, ordered by the promise that is closest
 * to breaking, with the source and the owning desk preserved.
 *
 * Executive rows are only read when the caller may see them; the controller
 * passes that decision, and the front-office rows remain scoped by the same
 * permission that guards `/front-office`.
 */
final class RequestDeskService
{
    public function __construct(
        private readonly FrontOfficeRepository $front = new FrontOfficeRepository(),
        private readonly ExecutiveRequestRepository $executive = new ExecutiveRequestRepository(),
    ) {
    }

    /**
     * @return array{rows:list<array<string,mixed>>,front_total:int,executive_total:int}
     */
    public function unified(string $q, int $userId, bool $includeExecutive, bool $executiveAll, int $perSource = 50): array
    {
        $rows = [];
        $front = $this->front->paginateRequests(['q' => $q], 1, $perSource);
        foreach ($front['rows'] as $row) {
            $rows[] = [
                'source' => 'front_office',
                'id' => (int) $row['id'],
                'reference' => (string) $row['reference'],
                'subject' => (string) $row['subject'],
                'status' => (string) $row['status'],
                'priority' => (string) $row['priority'],
                'due' => $row['due_at'] !== null ? (string) $row['due_at'] : null,
                'requester' => (string) $row['requester_name'],
                'owner' => (string) ($row['assignee_name'] ?? ''),
                'overdue' => (int) $row['is_overdue'] === 1,
                'escalated_to' => $row['escalated_to'] !== null ? (int) $row['escalated_to'] : null,
                'link' => '/front-office/requests/' . (int) $row['id'],
            ];
        }

        $executiveTotal = 0;
        if ($includeExecutive) {
            $executive = $this->executive->paginate(['q' => $q], $userId, $executiveAll, 1, $perSource);
            $executiveTotal = (int) $executive['total'];
            foreach ($executive['rows'] as $row) {
                $rows[] = [
                    'source' => 'executive',
                    'id' => (int) $row['id'],
                    'reference' => (string) $row['reference'],
                    'subject' => (string) $row['subject'],
                    'status' => (string) $row['status'],
                    'priority' => (string) ($row['priority'] ?? 'normal'),
                    'due' => $row['due_on'] !== null ? (string) $row['due_on'] . ' 23:59:59' : null,
                    'requester' => (string) ($row['requester_name'] ?? ''),
                    'owner' => (string) ($row['assignee_name'] ?? ''),
                    'overdue' => $row['due_on'] !== null && (string) $row['due_on'] < date('Y-m-d') && !in_array((string) $row['status'], ['completed', 'closed', 'rejected', 'cancelled'], true),
                    'escalated_to' => null,
                    'link' => '/executive/requests/' . (int) $row['id'],
                ];
            }
        }

        usort($rows, static function (array $a, array $b): int {
            if ($a['overdue'] !== $b['overdue']) {
                return $a['overdue'] ? -1 : 1;
            }
            $ad = $a['due'] ?? '9999-12-31 23:59:59';
            $bd = $b['due'] ?? '9999-12-31 23:59:59';
            return $ad <=> $bd ?: ($a['source'] <=> $b['source']) ?: ($b['id'] <=> $a['id']);
        });

        return ['rows' => $rows, 'front_total' => (int) $front['total'], 'executive_total' => $executiveTotal];
    }
}
