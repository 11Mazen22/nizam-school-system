<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\GuardianRepository;
use App\Repositories\PersonAccountLinkRepository;
use App\Repositories\StudentRepository;
use App\Repositories\TeacherRepository;
use RuntimeException;

/**
 * REQ-3.2 -- one person, many responsibilities, one account.
 *
 * The link is explicit and auditable. This service owns the rules:
 *
 *   * only a real, active person can be linked;
 *   * an account holds at most one link of each type (a teacher who is also a
 *     parent therefore has two links, not two logins);
 *   * a person is linked to at most one account at a time;
 *   * revoking a link needs a written reason and takes effect immediately;
 *   * neither the link nor its history is ever deleted.
 *
 * Portal resolution asks this service first. The old username convention is
 * still readable (so an existing install is not locked out) but it is
 * reported as `inferred` and can be replaced by a real link on the identity
 * screen at any time.
 */
final class IdentityLinkService
{
    public const TYPES = ['teacher', 'guardian', 'student'];

    public function __construct(
        private readonly PersonAccountLinkRepository $repo = new PersonAccountLinkRepository(),
        private readonly TeacherRepository $teachers = new TeacherRepository(),
        private readonly StudentRepository $students = new StudentRepository(),
        private readonly GuardianRepository $guardians = new GuardianRepository(),
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function links(): array
    {
        return $this->repo->activeLinks();
    }

    /** @return array<string,int> */
    public function summary(): array
    {
        return $this->repo->summary();
    }

    /** @return list<array<string,mixed>> */
    public function history(int $linkId): array
    {
        return $this->repo->events($linkId);
    }

    /** @return list<array<string,mixed>> */
    public function unlinked(string $personType): array
    {
        return $this->repo->unlinkedPeople($personType);
    }

    /** Active person row behind an account, from the explicit link only. */
    public function resolve(int $userId, string $personType): ?array
    {
        $link = $this->repo->activeLink($userId, $personType);
        if ($link === null) {
            return null;
        }

        return $this->repo->person($personType, (int) $link['person_id']);
    }

    /**
     * How this account currently reaches a person.
     *
     * `linked`   -- an explicit, auditable link exists;
     * `inferred` -- no link, but the legacy username/e-mail convention matches;
     * `none`     -- no access at all.
     */
    public function mode(int $userId, string $personType): string
    {
        if ($this->repo->activeLink($userId, $personType) !== null) {
            return 'linked';
        }

        return $this->legacyMatch($userId, $personType) ? 'inferred' : 'none';
    }

    /** Whether the legacy convention still finds a person for this account. */
    public function legacyMatch(int $userId, string $personType): bool
    {
        return match ($personType) {
            'teacher' => $this->teachers->findForPortalUser($userId) !== null,
            'student' => $this->students->findForPortalUser($userId) !== null,
            'guardian' => $this->guardians->forUserLegacy($userId) !== [],
            default => false,
        };
    }

    /**
     * @throws RuntimeException invalid_person_type|user_not_found|person_not_found
     *                          |person_inactive|account_already_linked|person_already_linked
     */
    public function link(int $userId, string $personType, int $personId, int $actorId): int
    {
        if (!in_array($personType, self::TYPES, true)) {
            throw new RuntimeException('invalid_person_type');
        }
        if ($this->repo->activeUser($userId) === null) {
            throw new RuntimeException('user_not_found');
        }
        $person = $this->repo->person($personType, $personId);
        if ($person === null) {
            throw new RuntimeException('person_not_found');
        }
        if (isset($person['status']) && (string) $person['status'] !== 'active') {
            throw new RuntimeException('person_inactive');
        }
        if ($this->repo->activeLink($userId, $personType) !== null) {
            throw new RuntimeException('account_already_linked');
        }
        if ($this->repo->activeForPerson($personType, $personId) !== null) {
            throw new RuntimeException('person_already_linked');
        }

        return DbTransaction::run(function () use ($userId, $personType, $personId, $actorId): int {
            $at = date('Y-m-d H:i:s');
            $linkId = $this->repo->create($userId, $personType, $personId, $actorId, $at);
            $this->repo->appendEvent($linkId, 'linked', $actorId, null, $at);

            return $linkId;
        });
    }

    /**
     * @throws RuntimeException link_not_found|already_unlinked|reason_required
     */
    public function unlink(int $linkId, string $reason, int $actorId): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('reason_required');
        }
        $link = $this->repo->find($linkId);
        if ($link === null) {
            throw new RuntimeException('link_not_found');
        }
        if ($link['unlinked_at'] !== null) {
            throw new RuntimeException('already_unlinked');
        }

        DbTransaction::run(function () use ($linkId, $reason, $actorId): void {
            $at = date('Y-m-d H:i:s');
            $this->repo->deactivate($linkId, $actorId, $reason, $at);
            $this->repo->appendEvent($linkId, 'unlinked', $actorId, $reason, $at);
        });
    }
}
