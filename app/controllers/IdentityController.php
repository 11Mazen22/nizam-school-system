<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\PersonAccountLinkRepository;
use App\Request;
use App\Response;
use App\Services\IdentityLinkService;
use RuntimeException;

/**
 * REQ-3.2 -- the identity screen.
 *
 * One account, one person, many responsibilities. Everything here needs
 * users.manage: an explicit link grants a named person access to their own
 * portal, and revoking it takes that access away immediately.
 */
final class IdentityController extends Controller
{
    public function __construct(
        private readonly PersonAccountLinkRepository $repo = new PersonAccountLinkRepository(),
        private readonly IdentityLinkService $service = new IdentityLinkService(),
    ) {
    }

    public function index(Request $request): void
    {
        $users = $this->repo->activeUsers();
        $identities = [];
        foreach ($users as $user) {
            $userId = (int) $user['id'];
            $row = $user;
            foreach (IdentityLinkService::TYPES as $type) {
                $row['modes'][$type] = $this->service->mode($userId, $type);
                $row['persons'][$type] = $this->service->resolve($userId, $type);
            }
            $identities[] = $row;
        }

        $revoked = $this->repo->revokedLinks();

        $withPersonName = function (array $links): array {
            foreach ($links as $index => $link) {
                $person = $this->repo->person((string) $link['person_type'], (int) $link['person_id']);
                $links[$index]['person_name'] = $person === null
                    ? __('identity.deleted_person')
                    : (string) $person['full_name'];
            }

            return $links;
        };

        $this->view('identity/index', [
            'identities' => $identities,
            'links' => $withPersonName($this->service->links()),
            'revoked' => $withPersonName($revoked),
            'teachers' => $this->service->unlinked('teacher'),
            'guardians' => $this->service->unlinked('guardian'),
            'students' => $this->service->unlinked('student'),
            'summary' => $this->service->summary(),
            'types' => IdentityLinkService::TYPES,
        ]);
    }

    public function link(Request $request): void
    {
        try {
            $this->service->link(
                (int) ($request->post('user_id') ?? 0),
                (string) ($request->post('person_type') ?? ''),
                (int) ($request->post('person_id') ?? 0),
                $this->actorId()
            );
            Flash::success(__('identity.linked'));
        } catch (RuntimeException $e) {
            $this->fail($e);
            return;
        }

        Response::redirect('/settings/identity#links');
    }

    public function unlink(Request $request): void
    {
        try {
            $this->service->unlink(
                (int) ($request->post('link_id') ?? 0),
                (string) ($request->post('reason') ?? ''),
                $this->actorId()
            );
            Flash::success(__('identity.unlinked'));
        } catch (RuntimeException $e) {
            $this->fail($e);
            return;
        }

        Response::redirect('/settings/identity#links');
    }

    private function fail(RuntimeException $e): void
    {
        $key = 'identity.error.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('identity.error.generic') : $message);
        Response::redirect('/settings/identity');
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }
}
