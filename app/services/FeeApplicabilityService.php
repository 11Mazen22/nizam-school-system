<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\FinanceRepository;
use RuntimeException;

/**
 * Nizam -- which fee applies to which child, and turning that into invoices.
 *
 * The rule is specificity: if a structure names this exact student, it applies;
 * otherwise a structure naming their class applies; otherwise the grade-wide
 * one. One structure per category wins, so a family is never charged twice for
 * the same fee by having both a class rate and a grade rate.
 *
 * The billing run is idempotent through student_invoices.fee_structure_id: a
 * second run skips families and structures already invoiced. Sending it twice
 * must never double a school's bills.
 */
final class FeeApplicabilityService
{
    public const ERR_STRUCTURE   = 'structure';
    public const ERR_SCOPE       = 'scope';
    public const ERR_AMOUNT      = 'amount';
    public const ERR_CATEGORY    = 'category';
    public const ERR_YEAR        = 'year';

    private FinanceRepository $finance;

    public function __construct(?FinanceRepository $finance = null)
    {
        $this->finance = $finance ?? new FinanceRepository();
    }

    /**
     * The fee that applies to one student in one year, resolved by specificity.
     * A student-scoped structure beats a class-scoped one, which beats the
     * grade-wide one, for the same category.
     *
     * @return list<array<string,mixed>> one row per applicable category
     */
    public function applicable(int $studentId, int $yearId): array
    {
        $all = $this->applicableForYear($yearId);

        return $all[$studentId] ?? [];
    }

    /**
     * The same resolution for every active student in the year, in a handful of
     * queries instead of one per child. A school with a thousand students should
     * preview its billing in a moment, not wait on a thousand round trips.
     *
     * @return array<int, list<array<string,mixed>>> student id => applicable rows
     */
    public function applicableForYear(int $yearId): array
    {
        $db = Database::connection();

        $stmt = $db->prepare(
            'SELECT fs.*, fc.name_en AS category_name_en, fc.name_ar AS category_name_ar
             FROM fee_structures fs
             JOIN fee_categories fc ON fc.id = fs.fee_category_id
             WHERE fs.academic_year_id = :year
               AND fs.amount > 0
             ORDER BY fs.fee_category_id ASC, fs.id ASC'
        );
        $stmt->execute(['year' => $yearId]);
        $structures = $stmt->fetchAll() ?: [];

        // Bucket the structures by the grade they were filed under, so a child
        // only ever considers their own grade's fees.
        $byGrade = [];
        foreach ($structures as $structure) {
            $byGrade[(int) $structure['grade_id']][] = $structure;
        }

        $stmt = $db->prepare(
            "SELECT e.student_id, e.grade_id, e.class_id
             FROM student_enrollments e
             JOIN students s ON s.id = e.student_id
             WHERE e.academic_year_id = :year AND e.status = 'active' AND s.status = 'active'
             ORDER BY e.id ASC"
        );
        $stmt->execute(['year' => $yearId]);

        // One enrollment per student: the latest row, because enrollments are
        // appended and the last one is where the child sits today.
        $enrollments = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $enrollments[(int) $row['student_id']] = $row;
        }

        $result = [];
        foreach ($enrollments as $studentId => $enrollment) {
            $gradeId = (int) $enrollment['grade_id'];
            $classId = $enrollment['class_id'] === null ? null : (int) $enrollment['class_id'];

            $best = [];
            foreach ($byGrade[$gradeId] ?? [] as $structure) {
                if ($structure['student_id'] !== null && (int) $structure['student_id'] !== $studentId) {
                    continue;
                }
                if ($structure['class_id'] !== null && (int) $structure['class_id'] !== $classId) {
                    continue;
                }

                $category = (int) $structure['fee_category_id'];
                $rank = $this->rank($structure);
                if (!isset($best[$category]) || $rank > $best[$category]['_rank']) {
                    $structure['_rank'] = $rank;
                    $best[$category] = $structure;
                }
            }

            usort($best, static fn (array $a, array $b): int => (int) $a['fee_category_id'] <=> (int) $b['fee_category_id']);
            foreach ($best as &$row) {
                unset($row['_rank']);
            }
            unset($row);

            if ($best !== []) {
                $result[$studentId] = $best;
            }
        }

        return $result;
    }

    /**
     * Apply the year's structures to every active student, producing one
     * invoice per student per structure that is not already billed.
     *
     * @return array{created:int,skipped:int,students:int,total:string,preview:list<array<string,mixed>>}
     */
    public function run(int $yearId, bool $dryRun, ?int $actorId): array
    {
        if ($dryRun) {
            return $this->plan($yearId, false);
        }

        // All or nothing: a run that stopped halfway would leave some families
        // billed and others not, with no record of where it stopped.
        $result = DbTransaction::run(fn (): array => $this->plan($yearId, true));

        if ($result['created'] > 0) {
            ActivityLogger::log('finance.billing_run', 'student_invoices', 0, 'Billing run created ' . $result['created'] . ' invoice(s)', [
                'year' => $yearId,
                'created' => $result['created'],
                'skipped' => $result['skipped'],
                'total' => $result['total'],
            ]);
        }

        return $result;
    }

    /**
     * Work out what billing would do, and optionally do it.
     *
     * @return array{created:int,skipped:int,students:int,total:string,preview:list<array<string,mixed>>}
     */
    private function plan(int $yearId, bool $write): array
    {
        $students = $this->activeStudents($yearId);
        $applicable = $this->applicableForYear($yearId);
        $db = Database::connection();

        // What is already billed, in one query rather than one per pair.
        $billed = [];
        $stmt = $db->prepare(
            "SELECT student_id, fee_structure_id FROM student_invoices
             WHERE academic_year_id = :year AND fee_structure_id IS NOT NULL AND status <> 'cancelled'"
        );
        $stmt->execute(['year' => $yearId]);
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $billed[(int) $row['student_id'] . ':' . (int) $row['fee_structure_id']] = true;
        }

        $created = 0;
        $skipped = 0;
        $total = 0.0;
        $preview = [];

        foreach ($students as $student) {
            $studentId = (int) $student['id'];
            foreach ($applicable[$studentId] ?? [] as $fee) {
                $structureId = (int) $fee['id'];

                // Already billed? The invoice points back at the structure.
                if (isset($billed[$studentId . ':' . $structureId])) {
                    $skipped++;
                    continue;
                }

                $amount = round((float) $fee['amount'], 2);
                $total += $amount;
                $created++;

                $row = [
                    'student_id' => $studentId,
                    'student_name' => (string) $student['full_name'],
                    'student_code' => (string) $student['student_code'],
                    'structure_id' => $structureId,
                    'title' => (string) (currentLocale() === 'ar' ? $fee['name_ar'] : $fee['name_en']),
                    'amount' => $amount,
                    'due_date' => $fee['due_date'] ?? null,
                ];
                $preview[] = $row;

                if (!$write) {
                    continue;
                }

                $this->finance->createInvoice([
                    'invoice_number' => $this->nextInvoiceNumber(),
                    'student_id' => $studentId,
                    'academic_year_id' => $yearId,
                    'fee_structure_id' => $structureId,
                    'title' => $row['title'],
                    'total_amount' => $amount,
                    'discount_amount' => 0.0,
                    'due_date' => $fee['due_date'] ?? date('Y-m-d', strtotime('+30 days')),
                    'notes' => null,
                ]);
                $billed[$studentId . ':' . $structureId] = true;
            }
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'students' => count($students),
            'total' => number_format($total, 2, '.', ''),
            'preview' => $preview,
        ];
    }

    /**
     * How many students each structure would reach, so the office can see the
     * weight of a fee before running it.
     *
     * @return list<array<string,mixed>>
     */
    public function reach(int $yearId): array
    {
        $structures = $this->finance->allStructures($yearId);
        $applicable = $this->applicableForYear($yearId);
        $counts = [];

        foreach ($applicable as $fees) {
            foreach ($fees as $fee) {
                $counts[(int) $fee['id']] = ($counts[(int) $fee['id']] ?? 0) + 1;
            }
        }

        $rows = [];
        foreach ($structures as $structure) {
            $structure['reach'] = $counts[(int) $structure['id']] ?? 0;
            $structure['scope'] = $this->scopeOf($structure);
            $structure['expected'] = number_format((float) $structure['amount'] * $structure['reach'], 2, '.', '');
            $rows[] = $structure;
        }

        return $rows;
    }

    /**
     * Create or correct a structure with an optional narrowing.
     *
     * @param array<string,mixed> $input
     * @throws RuntimeException 'year'|'category'|'amount'|'scope'
     */
    public function saveStructure(int $yearId, array $input, ?int $actorId): int
    {
        $categoryId = (int) ($input['fee_category_id'] ?? 0);
        if ($categoryId <= 0) {
            throw new RuntimeException(self::ERR_CATEGORY);
        }
        $amount = round((float) ($input['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new RuntimeException(self::ERR_AMOUNT);
        }

        $gradeId = (int) ($input['grade_id'] ?? 0);
        $classId = (int) ($input['class_id'] ?? 0) ?: null;
        $studentId = (int) ($input['student_id'] ?? 0) ?: null;

        $db = Database::connection();

        // A narrowing must belong to the grade and the year it is filed under,
        // or the structure would silently apply to somebody else's class.
        if ($classId !== null) {
            $stmt = $db->prepare('SELECT grade_id, academic_year_id FROM classes WHERE id = :id');
            $stmt->execute(['id' => $classId]);
            $class = $stmt->fetch();
            if ($class === false || (int) $class['grade_id'] !== $gradeId || (int) $class['academic_year_id'] !== $yearId) {
                throw new RuntimeException(self::ERR_SCOPE);
            }
        }
        if ($studentId !== null) {
            $enrollment = $this->enrollment($studentId, $yearId);
            if ($enrollment === null || (int) $enrollment['grade_id'] !== $gradeId) {
                throw new RuntimeException(self::ERR_SCOPE);
            }
            // A student-scoped fee supersedes the class narrowing: the student
            // is the narrowest scope, and keeping both would be ambiguous.
            if ($classId !== null && (int) $enrollment['class_id'] !== $classId) {
                throw new RuntimeException(self::ERR_SCOPE);
            }
        }

        $nameEn = trim((string) ($input['name_en'] ?? ''));
        $nameAr = trim((string) ($input['name_ar'] ?? ''));
        if ($nameEn === '' || $nameAr === '') {
            throw new RuntimeException(self::ERR_STRUCTURE);
        }

        $structureId = $this->finance->createStructure([
            'academic_year_id' => $yearId,
            'grade_id' => $gradeId,
            'class_id' => $classId,
            'student_id' => $studentId,
            'fee_category_id' => $categoryId,
            'name_en' => mb_substr($nameEn, 0, 150),
            'name_ar' => mb_substr($nameAr, 0, 150),
            'amount' => $amount,
            'due_date' => ($input['due_date'] ?? '') !== '' ? (string) $input['due_date'] : null,
        ]);

        ActivityLogger::log('finance.structure_created', 'fee_structures', $structureId, 'Fee structure added: ' . $nameEn, [
            'scope' => $studentId !== null ? 'student' : ($classId !== null ? 'class' : 'grade'),
            'amount' => number_format($amount, 2, '.', ''),
        ]);

        return $structureId;
    }

    /** @return array{grade_id:int,class_id:?int}|null */
    private function enrollment(int $studentId, int $yearId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT grade_id, class_id FROM student_enrollments
             WHERE student_id = :student AND academic_year_id = :year AND status = :status
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['student' => $studentId, 'year' => $yearId, 'status' => 'active']);
        $row = $stmt->fetch();

        return $row === false ? null : ['grade_id' => (int) $row['grade_id'], 'class_id' => $row['class_id'] === null ? null : (int) $row['class_id']];
    }

    /** @return list<array<string,mixed>> */
    private function activeStudents(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT DISTINCT s.id, s.student_code, s.full_name
             FROM student_enrollments e
             JOIN students s ON s.id = e.student_id
             WHERE e.academic_year_id = :year AND e.status = 'active' AND s.status = 'active'
             ORDER BY s.full_name ASC"
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @param array<string,mixed> $row */
    private function rank(array $row): int
    {
        if ($row['student_id'] !== null) {
            return 2;
        }
        if ($row['class_id'] !== null) {
            return 1;
        }

        return 0;
    }

    /** @param array<string,mixed> $structure */
    private function scopeOf(array $structure): string
    {
        if ($structure['student_id'] !== null) {
            return 'student';
        }
        if ($structure['class_id'] !== null) {
            return 'class';
        }

        return 'grade';
    }

    private function nextInvoiceNumber(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $number = 'INV-' . date('Y') . '-' . str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
            $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM student_invoices WHERE invoice_number = :n');
            $stmt->execute(['n' => $number]);
            if ((int) $stmt->fetchColumn() === 0) {
                return $number;
            }
        }

        throw new RuntimeException('invoice_number');
    }
}
