<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SafetyRepository;
use RuntimeException;

/**
 * Safety inspections: the checklist the school uses, what failed, and proof
 * that it was fixed.
 *
 * No checklist is seeded and no inspection schedule is invented. The rules:
 *
 *  - an inspection names an area, a real date that is not in the future, and
 *    starts open;
 *  - a checklist line is a short label with a result of pass / fail / not
 *    applicable; a failed line is normally the source of a finding;
 *  - a finding names a severity and a real description; its check item, when
 *    given, must belong to the same inspection;
 *  - correction needs a written note; verification needs a different named
 *    person and its own note;
 *  - closure needs at least one checklist line and no open or merely
 *    corrected finding; closure is one-way.
 */
final class SafetyService
{
    /** @var list<string> */
    public const AREAS = ['buildings', 'classrooms', 'laboratories', 'playground', 'transport', 'kitchen', 'electrical', 'fire_safety', 'water', 'other'];

    /** @var list<string> */
    public const RESULTS = ['pass', 'fail', 'na'];

    /** @var list<string> */
    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    public function __construct(
        private readonly SafetyRepository $repo = new SafetyRepository(),
    ) {
    }

    /** @return array{id:int,reference:string} */
    public function createInspection(
        string $area,
        string $inspectedOn,
        ?string $summary,
        ?int $actorId
    ): array {
        if (!in_array($area, self::AREAS, true)) {
            throw new RuntimeException('invalid_area');
        }
        $date = $this->dateOrNull($inspectedOn);
        if ($date === null) {
            throw new RuntimeException('invalid_date');
        }
        if ($date > date('Y-m-d')) {
            throw new RuntimeException('future_inspection');
        }
        $summary = $summary === null ? null : trim($summary);
        if ($summary !== null && mb_strlen($summary) > 2000) {
            throw new RuntimeException('field_too_long');
        }

        $reference = '';
        $id = DbTransaction::run(function () use ($area, $date, $summary, $actorId, &$reference): int {
            $id = $this->repo->createInspection([
                'reference' => 'TMP-' . bin2hex(random_bytes(8)),
                'area' => $area,
                'inspected_on' => $date,
                'inspector_id' => $actorId,
                'summary' => $summary === '' ? null : $summary,
                'status' => 'open',
                'created_by' => $actorId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $reference = sprintf('SI-%s-%05d', date('Y'), $id);
            $this->repo->setReference($id, $reference);

            return $id;
        });

        ActivityLogger::log('safety.inspection_created', 'safety_inspection', $id, 'Safety inspection recorded', [
            'reference' => $reference,
            'area' => $area,
        ]);

        return ['id' => $id, 'reference' => $reference];
    }

    /** @param array<string,mixed> $inspection */
    public function addCheckItem(array $inspection, string $label, string $result, ?string $note, ?int $actorId): int
    {
        $inspection = $this->repo->findInspection((int) ($inspection['id'] ?? 0)) ?? throw new RuntimeException('inspection_not_found');
        if ((string) $inspection['status'] !== 'open') {
            throw new RuntimeException('inspection_closed');
        }
        $label = trim($label);
        if (mb_strlen($label) < 3) {
            throw new RuntimeException('label_required');
        }
        if (mb_strlen($label) > 190) {
            throw new RuntimeException('field_too_long');
        }
        if (!in_array($result, self::RESULTS, true)) {
            throw new RuntimeException('invalid_result');
        }
        $note = $note === null ? null : trim($note);
        if ($note !== null && mb_strlen($note) > 500) {
            throw new RuntimeException('field_too_long');
        }

        $count = count($this->repo->checkItems((int) $inspection['id']));
        $id = $this->repo->addCheckItem((int) $inspection['id'], [
            'label' => $label,
            'result' => $result,
            'note' => $note === '' ? null : $note,
            'sort_order' => $count + 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log('safety.check_item_added', 'safety_check_item', $id, 'Checklist line recorded', [
            'inspection_id' => (int) $inspection['id'],
            'result' => $result,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $inspection */
    public function addFinding(
        array $inspection,
        string $severity,
        string $description,
        ?string $correctiveAction,
        ?string $dueOn,
        ?int $checkItemId,
        ?int $actorId
    ): int {
        $inspection = $this->repo->findInspection((int) ($inspection['id'] ?? 0)) ?? throw new RuntimeException('inspection_not_found');
        if ((string) $inspection['status'] !== 'open') {
            throw new RuntimeException('inspection_closed');
        }
        if (!in_array($severity, self::SEVERITIES, true)) {
            throw new RuntimeException('invalid_severity');
        }
        $description = trim($description);
        if (mb_strlen($description) < 5) {
            throw new RuntimeException('description_required');
        }
        if (mb_strlen($description) > 4000) {
            throw new RuntimeException('field_too_long');
        }
        $correctiveAction = $correctiveAction === null ? null : trim($correctiveAction);
        if ($correctiveAction !== null && mb_strlen($correctiveAction) > 4000) {
            throw new RuntimeException('field_too_long');
        }
        $due = $this->dateOrNull($dueOn);
        if ($checkItemId !== null) {
            $item = $this->repo->findCheckItem($checkItemId);
            if ($item === null || (int) $item['inspection_id'] !== (int) $inspection['id']) {
                throw new RuntimeException('unknown_check_item');
            }
        }

        $id = $this->repo->addFinding((int) $inspection['id'], [
            'check_item_id' => $checkItemId,
            'severity' => $severity,
            'description' => $description,
            'corrective_action' => $correctiveAction === '' ? null : $correctiveAction,
            'due_on' => $due,
            'status' => 'open',
            'created_by' => $actorId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log('safety.finding_raised', 'safety_finding', $id, 'Safety finding raised', [
            'inspection_id' => (int) $inspection['id'],
            'severity' => $severity,
        ]);

        return $id;
    }

    /** @param array<string,mixed> $finding */
    public function correct(array $finding, string $note, ?int $actorId): void
    {
        $finding = $this->repo->findFinding((int) ($finding['id'] ?? 0)) ?? throw new RuntimeException('finding_not_found');
        if ((string) $finding['inspection_status'] !== 'open') {
            throw new RuntimeException('inspection_closed');
        }
        if ((string) $finding['status'] !== 'open') {
            throw new RuntimeException('invalid_transition');
        }
        $note = trim($note);
        if (mb_strlen($note) < 5) {
            throw new RuntimeException('correction_note_required');
        }
        if (mb_strlen($note) > 4000) {
            throw new RuntimeException('field_too_long');
        }

        $this->repo->correctFinding((int) $finding['id'], (int) $actorId, $note, date('Y-m-d H:i:s'));
        ActivityLogger::log('safety.finding_corrected', 'safety_finding', (int) $finding['id'], 'Safety finding corrected');
    }

    /** @param array<string,mixed> $finding */
    public function verify(array $finding, string $note, ?int $actorId): void
    {
        $finding = $this->repo->findFinding((int) ($finding['id'] ?? 0)) ?? throw new RuntimeException('finding_not_found');
        if ((string) $finding['inspection_status'] !== 'open') {
            throw new RuntimeException('inspection_closed');
        }
        if ((string) $finding['status'] !== 'corrected') {
            throw new RuntimeException('invalid_transition');
        }
        if ($actorId === null || (int) $finding['corrected_by'] === $actorId) {
            throw new RuntimeException('verifier_must_differ');
        }
        $note = trim($note);
        if (mb_strlen($note) < 5) {
            throw new RuntimeException('verification_note_required');
        }
        if (mb_strlen($note) > 4000) {
            throw new RuntimeException('field_too_long');
        }

        $this->repo->verifyFinding((int) $finding['id'], $actorId, $note, date('Y-m-d H:i:s'));
        ActivityLogger::log('safety.finding_verified', 'safety_finding', (int) $finding['id'], 'Safety finding verified');
    }

    /** @param array<string,mixed> $inspection */
    public function close(array $inspection, ?int $actorId): void
    {
        if ($actorId === null) {
            throw new RuntimeException('closer_required');
        }
        $inspection = $this->repo->findInspection((int) ($inspection['id'] ?? 0)) ?? throw new RuntimeException('inspection_not_found');
        if ((string) $inspection['status'] !== 'open') {
            throw new RuntimeException('invalid_transition');
        }
        if ((int) $inspection['check_count'] < 1) {
            throw new RuntimeException('checklist_required');
        }
        if ((int) $inspection['open_count'] > 0) {
            throw new RuntimeException('findings_open');
        }
        if ((int) $inspection['corrected_count'] > 0) {
            throw new RuntimeException('findings_unverified');
        }

        $this->repo->closeInspection((int) $inspection['id'], $actorId, date('Y-m-d H:i:s'));
        ActivityLogger::log('safety.inspection_closed', 'safety_inspection', (int) $inspection['id'], 'Safety inspection closed', [
            'reference' => (string) $inspection['reference'],
        ]);
    }

    private function dateOrNull(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new RuntimeException('invalid_date');
        }

        return $value;
    }
}
