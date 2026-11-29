<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\DataGovernanceRepository;
use App\Services\Documents\DocumentRegistry;

/**
 * REQ-18.4 / REQ-O.1 -- the classification matrix.
 *
 * A sensitivity label is only a real control when the school can say, for
 * every level, who may read it, whether it may leave the building, and what
 * has to happen before it is destroyed. This service is that declaration and
 * the single enforcement point for printable output: a document inherits the
 * level of the data it contains, and a `restricted` document additionally
 * requires `data.manage` on top of its own module permission.
 *
 * Levels are ordered: `public < internal < confidential < restricted`. No
 * level is invented beyond the four the data dictionary already accepts.
 */
final class DataClassificationService
{
    /** Ordered from least to most sensitive. */
    public const LEVELS = ['public', 'internal', 'confidential', 'restricted'];

    /** Level that additionally requires `data.manage` to read or export. */
    public const ELEVATED = 'restricted';

    /** The permission a level requires beyond the owning module's own. */
    public function requiredPermission(string $level): ?string
    {
        return $level === self::ELEVATED ? 'data.manage' : null;
    }

    public function isValid(string $level): bool
    {
        return in_array($level, self::LEVELS, true);
    }

    /** True when the observed sensitivity is at least the declared threshold. */
    public function atLeast(string $level, string $threshold): bool
    {
        $rank = array_flip(self::LEVELS);

        return ($rank[$level] ?? -1) >= ($rank[$threshold] ?? PHP_INT_MAX);
    }

    /**
     * The matrix itself: one row per level with its handling rules.
     *
     * @return list<array{level:string,label_key:string,definition_key:string,who_key:string,export_key:string,retention_key:string,examples_key:string}>
     */
    public function matrix(): array
    {
        return array_map(static fn (string $level): array => [
            'level' => $level,
            'label_key' => 'data.class.level.' . $level,
            'definition_key' => 'data.class.definition.' . $level,
            'who_key' => 'data.class.who.' . $level,
            'export_key' => 'data.class.export.' . $level,
            'retention_key' => 'data.class.retention.' . $level,
            'examples_key' => 'data.class.examples.' . $level,
        ], self::LEVELS);
    }

    /**
     * The matrix with the live count of documented fields at each level.
     *
     * @return list<array{level:string,label_key:string,definition_key:string,who_key:string,export_key:string,retention_key:string,examples_key:string,fields:int}>
     */
    public function matrixWithCounts(DataGovernanceRepository $repository = new DataGovernanceRepository()): array
    {
        $counts = $repository->sensitivityCounts();
        $rows = $this->matrix();
        foreach ($rows as $index => $row) {
            $rows[$index]['fields'] = (int) ($counts[$row['level']] ?? 0);
        }

        return $rows;
    }

    /**
     * Every registered printable document and the level of data it carries.
     *
     * @return array<string,string>
     */
    public function documentLevels(DocumentRegistry $registry = new DocumentRegistry()): array
    {
        $levels = [];
        foreach ($registry->keys() as $key) {
            $levels[$key] = $registry->make($key)->classification();
        }

        return $levels;
    }

    /** Whether the signed-in user may read or export a document at this level. */
    public function allows(string $level, ?array $permissions = null): bool
    {
        if (!$this->isValid($level)) {
            return false;
        }
        $required = $this->requiredPermission($level);
        if ($required === null) {
            return true;
        }
        $permissions ??= $_SESSION['permissions'] ?? [];

        return in_array($required, $permissions, true);
    }
}
