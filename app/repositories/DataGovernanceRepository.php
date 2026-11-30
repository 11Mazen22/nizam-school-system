<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Data ownership domains and the field-level data dictionary.
 *
 * The dictionary only records physical columns that really exist, and the
 * uniqueness rule keeps one meaning per column. Nothing is pre-filled.
 */
final class DataGovernanceRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    // ------------------------------------------------------------- domains

    /** @return list<array<string,mixed>> */
    public function domains(): array
    {
        return $this->db->query(
            'SELECT d.*, o.full_name AS owner_name, o.username AS owner_username,
                    c.full_name AS custodian_name, r.full_name AS retired_by_name,
                    (SELECT COUNT(*) FROM data_dictionary_fields f WHERE f.domain_id = d.id) AS field_count
             FROM data_domains d
             JOIN users o ON o.id = d.owner_user_id
             LEFT JOIN users c ON c.id = d.custodian_user_id
             LEFT JOIN users r ON r.id = d.retired_by
             ORDER BY d.status ASC, d.code ASC'
        )->fetchAll() ?: [];
    }

    public function findDomain(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM data_domains WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function findDomainByCode(string $code): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM data_domains WHERE code = :code');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function createDomain(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO data_domains
                (code, name_en, name_ar, purpose, owner_user_id, custodian_user_id,
                 sensitivity, status, last_reviewed_on, next_review_on, created_by, created_at, updated_at)
             VALUES
                (:code, :name_en, :name_ar, :purpose, :owner, :custodian,
                 :sensitivity, :status, :reviewed, :next_review, :created_by, :created_at, :updated_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function retireDomain(int $id, int $actorId, string $reason, string $at): void
    {
        $this->db->prepare(
            "UPDATE data_domains
                SET status = 'retired', retired_by = :actor, retired_at = :retired_at,
                    retire_reason = :reason, updated_at = :updated_at
              WHERE id = :id AND status = 'active'"
        )->execute([
            'actor' => $actorId,
            'retired_at' => $at,
            'reason' => $reason,
            'updated_at' => $at,
            'id' => $id,
        ]);
    }

    // -------------------------------------------------------------- fields

    /** @return list<array<string,mixed>> */
    public function fields(?int $domainId = null): array
    {
        $sql = 'SELECT f.*, d.code AS domain_code, d.name_en AS domain_name_en, d.name_ar AS domain_name_ar,
                       uf.full_name AS field_owner_name, ud.full_name AS domain_owner_name,
                       COALESCE(uf.id, ud.id) AS effective_owner_id,
                       COALESCE(uf.full_name, ud.full_name) AS effective_owner_name
                FROM data_dictionary_fields f
                JOIN data_domains d ON d.id = f.domain_id
                LEFT JOIN users uf ON uf.id = f.owner_user_id
                JOIN users ud ON ud.id = d.owner_user_id';
        if ($domainId === null) {
            $sql .= ' ORDER BY d.code ASC, f.table_name ASC, f.column_name ASC';
            return $this->db->query($sql)->fetchAll() ?: [];
        }
        $sql .= ' WHERE f.domain_id = :domain ORDER BY f.table_name ASC, f.column_name ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['domain' => $domainId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findField(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT f.*, d.code AS domain_code, d.name_en AS domain_name_en, d.name_ar AS domain_name_ar,
                    COALESCE(uf.full_name, ud.full_name) AS effective_owner_name
             FROM data_dictionary_fields f
             JOIN data_domains d ON d.id = f.domain_id
             LEFT JOIN users uf ON uf.id = f.owner_user_id
             JOIN users ud ON ud.id = d.owner_user_id
             WHERE f.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function findFieldByColumn(string $table, string $column): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM data_dictionary_fields WHERE table_name = :tbl AND column_name = :col'
        );
        $stmt->execute(['tbl' => $table, 'col' => $column]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public function createField(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO data_dictionary_fields
                (domain_id, table_name, column_name, meaning_en, meaning_ar, sensitivity,
                 owner_user_id, notes, created_by, updated_by, created_at, updated_at)
             VALUES
                (:domain, :tbl, :col, :meaning_en, :meaning_ar, :sensitivity,
                 :owner, :notes, :created_by, :updated_by, :created_at, :updated_at)'
        );
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function updateField(
        int $id,
        string $meaningEn,
        string $meaningAr,
        string $sensitivity,
        ?int $ownerId,
        ?string $notes,
        int $actorId,
        string $at
    ): void {
        $this->db->prepare(
            'UPDATE data_dictionary_fields
                SET meaning_en = :meaning_en, meaning_ar = :meaning_ar, sensitivity = :sensitivity,
                    owner_user_id = :owner, notes = :notes, updated_by = :actor, updated_at = :at
              WHERE id = :id'
        )->execute([
            'meaning_en' => $meaningEn,
            'meaning_ar' => $meaningAr,
            'sensitivity' => $sensitivity,
            'owner' => $ownerId,
            'notes' => $notes,
            'actor' => $actorId,
            'at' => $at,
            'id' => $id,
        ]);
    }

    /** Does this physical column exist in the current schema? */
    public function columnExists(string $table, string $column): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = ' . $this->schemaExpression() . ' AND TABLE_NAME = :tbl AND COLUMN_NAME = :col'
        );
        $stmt->execute(['tbl' => $table, 'col' => $column]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function isActiveUser(int $userId): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM users WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $userId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /** @return list<array<string,mixed>> */
    public function activeUsers(): array
    {
        return $this->db->query(
            'SELECT id, username, full_name FROM users WHERE is_active = 1 ORDER BY full_name ASC'
        )->fetchAll() ?: [];
    }

    /**
     * How many documented fields sit at each sensitivity level (REQ-18.4).
     *
     * @return array<string,int>
     */
    public function sensitivityCounts(): array
    {
        $rows = $this->db->query(
            'SELECT sensitivity, COUNT(*) AS n FROM data_dictionary_fields GROUP BY sensitivity'
        )->fetchAll() ?: [];
        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['sensitivity']] = (int) $row['n'];
        }

        return $counts;
    }

    /**
     * Measured dictionary coverage of the live schema (the migrations table is
     * bookkeeping, not school data).
     *
     * @return array{tables:int, columns:int, documented_columns:int}
     */
    public function coverage(): array
    {
        // DATABASE() is MySQL-only; PostgreSQL scopes the same metadata by
        // the public schema. The rest of the query is identical on both.
        $schema = $this->schemaExpression();
        $tables = (int) $this->db->query(
            "SELECT COUNT(*) FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = {$schema} AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME <> 'migrations'"
        )->fetchColumn();
        $columns = (int) $this->db->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = {$schema} AND TABLE_NAME <> 'migrations'"
        )->fetchColumn();
        $documented = (int) $this->db->query(
            "SELECT COUNT(*) FROM data_dictionary_fields f
              JOIN information_schema.COLUMNS c
                ON c.TABLE_SCHEMA = {$schema} AND c.TABLE_NAME = f.table_name AND c.COLUMN_NAME = f.column_name"
        )->fetchColumn();

        return ['tables' => $tables, 'columns' => $columns, 'documented_columns' => $documented];
    }

    /** SQL expression for the current schema name, portable across engines. */
    private function schemaExpression(): string
    {
        return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? "'public'"
            : 'DATABASE()';
    }
}
