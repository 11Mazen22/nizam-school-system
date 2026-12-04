<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\PersonAccountLinkRepository;
use PDO;
use RuntimeException;

/**
 * Institutional onboarding in batches.
 *
 * A school with 1,318 learners cannot create 1,318 accounts one dialog at a
 * time, and an account created without a code cannot be activated. This
 * service provisions the next eligible people from the authoritative roster
 * and returns their one-time activation codes exactly once, for printing and
 * handing over in person. It never sets a password and never re-provisions a
 * person who already has a linked account.
 *
 * Eligibility is deliberately strict: an active person record with a
 * non-empty institutional code and no current account link. The roster's own
 * unique (school, code) constraint already guarantees one person per code.
 */
final class BulkAccountProvisioningService
{
    public const MAX_BATCH = 100;

    /** Which role each person type may receive through this screen. */
    public const TYPES = [
        'student' => ['roles' => ['student'], 'default' => 'student'],
        'teacher' => ['roles' => ['teacher', 'class_teacher', 'staff'], 'default' => 'teacher'],
    ];

    private PDO $db;

    public function __construct(
        private readonly PersonAccountLinkRepository $links = new PersonAccountLinkRepository(),
        private readonly AccountProvisioningService $provisioner = new AccountProvisioningService(),
    ) {
        $this->db = Database::connection();
    }

    /**
     * Coverage for the onboarding screen: how many people the roster holds,
     * how many can be provisioned now, and how many need reconciliation first.
     *
     * @return array<string, array{total:int, with_code:int, linked:int, eligible:int, missing_code:int, remaining:int}>
     */
    public function coverage(): array
    {
        $coverage = [];
        foreach (array_keys(self::TYPES) as $type) {
            $table = $type === 'student' ? 'students' : 'teachers';
            $codeColumn = $type === 'student' ? 'student_code' : 'teacher_code';

            $scope = '';
            $params = [];
            $schoolId = TenantContext::schoolId();
            if ($schoolId !== null) {
                $scope = ' AND p.school_id = :school';
                $params['school'] = $schoolId;
            }

            $stmt = $this->db->prepare(
                "SELECT COUNT(*) AS total,
                        SUM(CASE WHEN TRIM(p.{$codeColumn}) <> '' THEN 1 ELSE 0 END) AS with_code,
                        SUM(CASE WHEN l.id IS NOT NULL THEN 1 ELSE 0 END) AS linked
                   FROM {$table} p
                   LEFT JOIN person_account_links l
                          ON l.person_type = :type AND l.person_id = p.id AND l.unlinked_at IS NULL
                  WHERE p.status = 'active'" . $scope
            );
            $stmt->execute($params + ['type' => $type]);
            $row = $stmt->fetch() ?: [];

            $total = (int) ($row['total'] ?? 0);
            $withCode = (int) ($row['with_code'] ?? 0);
            $linked = (int) ($row['linked'] ?? 0);

            $stmt = $this->db->prepare(
                "SELECT COUNT(*)
                   FROM {$table} p
                   LEFT JOIN person_account_links l
                          ON l.person_type = :type AND l.person_id = p.id AND l.unlinked_at IS NULL
                  WHERE l.id IS NULL
                    AND p.status = 'active'
                    AND TRIM(p.{$codeColumn}) <> ''" . $scope
            );
            $stmt->execute($params + ['type' => $type]);
            $eligible = (int) $stmt->fetchColumn();

            $coverage[$type] = [
                'total' => $total,
                'with_code' => $withCode,
                'linked' => $linked,
                'eligible' => $eligible,
                'missing_code' => max(0, $total - $withCode),
                'remaining' => $eligible,
            ];
        }

        return $coverage;
    }

    /**
     * Provision the next batch of eligible people of one type.
     *
     * @return array{status:'ok'|'invalid_type'|'invalid_role',
     *               provisioned:list<array<string,mixed>>,
     *               failed:list<array{person_id:int, code:string, reason:string}>,
     *               remaining:int, attempted:int}
     */
    public function run(string $personType, string $roleCode, int $limit, int $actorId): array
    {
        if (!isset(self::TYPES[$personType])) {
            return ['status' => 'invalid_type', 'provisioned' => [], 'failed' => [], 'remaining' => 0, 'attempted' => 0];
        }
        if (!in_array($roleCode, self::TYPES[$personType]['roles'], true)) {
            return ['status' => 'invalid_role', 'provisioned' => [], 'failed' => [], 'remaining' => 0, 'attempted' => 0];
        }
        if ($actorId <= 0) {
            return ['status' => 'invalid_role', 'provisioned' => [], 'failed' => [], 'remaining' => 0, 'attempted' => 0];
        }

        $limit = max(1, min(self::MAX_BATCH, $limit));
        $candidates = $this->candidates($personType, $limit);

        $provisioned = [];
        $failed = [];
        foreach ($candidates as $candidate) {
            try {
                $result = $this->provisioner->provision(
                    $personType,
                    (int) $candidate['id'],
                    $roleCode,
                    null,
                    null,
                    $actorId
                );
                if ($result['code'] === '') {
                    $failed[] = [
                        'person_id' => (int) $candidate['id'],
                        'code' => (string) $candidate['login_code'],
                        'reason' => 'code_unavailable',
                    ];
                    continue;
                }
                $provisioned[] = [
                    'person_id' => (int) $candidate['id'],
                    'full_name' => (string) $candidate['full_name'],
                    'username' => (string) $result['username'],
                    'code' => (string) $result['code'],
                    'expires_at' => (string) $result['expires_at'],
                ];
            } catch (RuntimeException $e) {
                $failed[] = [
                    'person_id' => (int) $candidate['id'],
                    'code' => (string) $candidate['login_code'],
                    'reason' => $e->getMessage(),
                ];
            }
        }

        ActivityLogger::log(
            'accounts.bulk_provisioned',
            'users',
            null,
            'Bulk onboarding provisioned ' . count($provisioned) . " {$personType} account(s); "
                . count($failed) . ' held for reconciliation'
        );

        $coverage = $this->coverage();

        return [
            'status' => 'ok',
            'provisioned' => $provisioned,
            'failed' => $failed,
            'attempted' => count($candidates),
            'remaining' => $coverage[$personType]['eligible'] ?? 0,
        ];
    }

    /** @return list<array{id:int, login_code:string, full_name:string}> */
    private function candidates(string $personType, int $limit): array
    {
        $table = $personType === 'student' ? 'students' : 'teachers';
        $codeColumn = $personType === 'student' ? 'student_code' : 'teacher_code';

        $scope = '';
        $params = ['type' => $personType];
        $schoolId = TenantContext::schoolId();
        if ($schoolId !== null) {
            $scope = ' AND p.school_id = :school';
            $params['school'] = $schoolId;
        }

        $sql = "SELECT p.id, TRIM(p.{$codeColumn}) AS login_code, p.full_name
                  FROM {$table} p
                  LEFT JOIN person_account_links l
                         ON l.person_type = :type AND l.person_id = p.id AND l.unlinked_at IS NULL
                 WHERE l.id IS NULL
                   AND p.status = 'active'
                   AND TRIM(p.{$codeColumn}) <> ''" . $scope . "
                 ORDER BY p.id ASC
                 LIMIT {$limit}";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'login_code' => (string) $row['login_code'],
                'full_name' => (string) $row['full_name'],
            ],
            $stmt->fetchAll() ?: []
        );
    }
}
