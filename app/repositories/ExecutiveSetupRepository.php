<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Read-only queries behind the guided setup wizard.
 *
 * The wizard never invents a structure: it reports what is configured, which
 * roles carry which executive authority, and which responsibilities have no
 * accountable holder yet. Writes stay in the existing configuration services.
 */
final class ExecutiveSetupRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /**
     * Executive permissions granted to each role.
     *
     * @return array<int, array{role_id:int, role_code:string, role_name_en:string, role_name_ar:string, permissions:list<string>}>
     */
    public function roleMatrix(): array
    {
        $stmt = $this->db->query(
            "SELECT r.id AS role_id, r.code AS role_code, r.name_en AS role_name_en, r.name_ar AS role_name_ar,
                    p.code AS permission_code
             FROM roles r
             JOIN role_permissions rp ON rp.role_id = r.id
             JOIN permissions p ON p.id = rp.permission_id
             WHERE p.code LIKE 'executive.%'
             ORDER BY r.id, p.code"
        );
        $roles = [];
        foreach ($stmt->fetchAll() as $row) {
            $id = (int) $row['role_id'];
            $roles[$id] ??= [
                'role_id' => $id,
                'role_code' => (string) $row['role_code'],
                'role_name_en' => (string) $row['role_name_en'],
                'role_name_ar' => (string) $row['role_name_ar'],
                'permissions' => [],
            ];
            $roles[$id]['permissions'][] = (string) $row['permission_code'];
        }
        return array_values($roles);
    }

    /** @return array<int, array{name:string, role_en:string, role_ar:string, department_en:?string, department_ar:?string}> */
    public function membersHolding(string $permission): array
    {
        $stmt = $this->db->prepare(
            "SELECT u.full_name AS name, r.name_en AS role_en, r.name_ar AS role_ar,
                    d.name_en AS department_en, d.name_ar AS department_ar
             FROM executive_memberships m
             JOIN users u ON u.id = m.user_id
             JOIN roles r ON r.id = u.role_id
             JOIN role_permissions rp ON rp.role_id = r.id
             JOIN permissions p ON p.id = rp.permission_id
             LEFT JOIN executive_departments d ON d.id = m.department_id
             WHERE m.status = 'active' AND u.is_active = 1 AND p.code = :code
             ORDER BY u.full_name"
        );
        $stmt->execute(['code' => $permission]);
        return $stmt->fetchAll();
    }

    /** Active executive members that exist only as teacher records and therefore cannot sign in. */
    public function membersWithoutAccount(): int
    {
        return (int) $this->db->query(
            "SELECT COUNT(*) FROM executive_memberships WHERE status = 'active' AND user_id IS NULL"
        )->fetchColumn();
    }

    /** @return array<string,int> */
    public function statusCounts(string $table, string $column = 'status'): array
    {
        $allowed = [
            'executive_decisions' => true,
            'executive_requests' => true,
            'executive_tasks' => true,
            'executive_meetings' => true,
            'executive_correspondence' => true,
        ];
        $allowedColumns = ['status' => true, 'minutes_status' => true];
        if (!isset($allowed[$table], $allowedColumns[$column])) {
            throw new \InvalidArgumentException('unsupported status count');
        }
        $rows = $this->db->query("SELECT {$column} AS s, COUNT(*) AS c FROM {$table} GROUP BY {$column}")->fetchAll();
        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['s']] = (int) $row['c'];
        }
        return $counts;
    }

    public function executivePermissionCount(): int
    {
        return (int) $this->db->query(
            "SELECT COUNT(*) FROM permissions WHERE code LIKE 'executive.%'"
        )->fetchColumn();
    }

    /** Active delegation rows, so the wizard can show acting authority in place. */
    public function activeDelegations(): int
    {
        return (int) $this->db->query(
            "SELECT COUNT(*) FROM executive_delegations
             WHERE status = 'active' AND starts_on <= CURRENT_DATE AND ends_on >= CURRENT_DATE"
        )->fetchColumn();
    }
}
