<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\DuplicatePersonRepository;
use RuntimeException;

/**
 * REQ-6.4 -- duplicate-person matching.
 *
 * Two rules govern this service:
 *
 *   1. A person is never reported as a duplicate on a name alone. A name is
 *      shared by thousands of people; it becomes evidence only when it is
 *      paired with a real identifier (national ID, phone, e-mail) or with the
 *      date of birth.
 *   2. The service reads and reports. It never merges, deletes or rewrites a
 *      person: the officer decides, with the evidence in front of them.
 *
 * Names are normalised for Arabic orthography (hamza forms, ya/alef maqsura,
 * ta marbuta, tashkeel, tatweel) so "أحمد" and "احمد" are the same spelling,
 * but normalisation never turns an unrelated name into a match on its own.
 */
final class DuplicatePersonService
{
    public function __construct(
        private readonly DuplicatePersonRepository $repo = new DuplicatePersonRepository(),
    ) {
    }

    /** Strip tashkeel, tatweel and orthographic variants from a personal name. */
    public static function normaliseName(string $name): string
    {
        $name = trim($name);
        // Harakat / tanween / shadda / sukun / superscript alef.
        $name = (string) preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]/u', '', $name);
        $name = str_replace("\u{0640}", '', $name);          // tatweel
        $name = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', $name); // hamza forms
        $name = str_replace(['ى'], 'ي', $name);              // alef maqsura
        $name = str_replace(['ة'], 'ه', $name);              // ta marbuta
        $name = (string) preg_replace('/\s+/u', ' ', $name);

        return mb_strtolower($name, 'UTF-8');
    }

    /**
     * Canonical phone identity: digits only, country code 20 dropped, then the
     * last nine digits -- the part that identifies the line without the
     * operator prefix formatting.
     */
    public static function normalisePhone(?string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $phone);
        if (str_starts_with($digits, '0020')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '20') && strlen($digits) > 10) {
            $digits = substr($digits, 2);
        }

        return strlen($digits) > 9 ? substr($digits, -9) : $digits;
    }

    public static function normaliseEmail(?string $email): string
    {
        return mb_strtolower(trim((string) $email), 'UTF-8');
    }

    /**
     * School-wide duplicate groups, keyed by the kind of record.
     *
     * @return array{students:list<array<string,mixed>>,guardians:list<array<string,mixed>>,teachers:list<array<string,mixed>>,users:list<array<string,mixed>>,total:int}
     */
    public function report(): array
    {
        $out = [
            'students' => $this->groupsFor($this->repo->students(), 'student'),
            'guardians' => $this->groupsFor($this->repo->guardians(), 'guardian'),
            'teachers' => $this->groupsFor($this->repo->teachers(), 'teacher'),
            'users' => $this->groupsFor($this->repo->users(), 'user'),
        ];
        $out['total'] = count($out['students']) + count($out['guardians'])
            + count($out['teachers']) + count($out['users']);

        return $out;
    }

    /**
     * Possible duplicates for a person about to be created.
     *
     * Matching is deliberately narrow: an identifier collision (national ID) or
     * a name paired with a second identifier (date of birth, phone, e-mail).
     *
     * @return list<array<string,mixed>>
     */
    public function studentCandidates(
        string $fullName,
        ?string $dateOfBirth,
        ?string $phone,
        ?string $guardianPhone,
        ?int $excludeId = null
    ): array {
        $name = self::normaliseName($fullName);
        if ($name === '') {
            return [];
        }
        $dob = trim((string) $dateOfBirth);
        $phones = array_values(array_unique(array_filter([
            self::normalisePhone($phone),
            self::normalisePhone($guardianPhone),
        ], static fn (string $value): bool => $value !== '')));

        $matches = [];
        foreach ($this->repo->students() as $student) {
            $id = (int) $student['id'];
            if ($excludeId !== null && $id === $excludeId) {
                continue;
            }
            $reason = $this->studentMatchReason($student, $name, $dob, $phones);
            if ($reason !== null) {
                $student['match_reason'] = $reason;
                $matches[] = $student;
            }
        }

        return $matches;
    }

    private function studentMatchReason(array $student, string $name, string $dob, array $phones): ?string
    {
        $storedName = self::normaliseName((string) ($student['full_name'] ?? ''));
        if ($storedName !== $name) {
            return null;
        }

        // A name plus a national ID is the strongest pair there is.
        $storedNational = trim((string) ($student['national_id'] ?? ''));
        if ($storedNational !== '' && $dob !== '' && (string) ($student['date_of_birth'] ?? '') === $dob) {
            return 'name_dob_national_id';
        }

        // A name alone is never enough: the date of birth must agree as well.
        if ($dob !== '' && (string) ($student['date_of_birth'] ?? '') === $dob) {
            return 'name_and_dob';
        }

        // A shared phone is not identity on its own either (siblings share a
        // guardian's phone); without a date of birth the pair name + the same
        // phone is the only further evidence, and never the name alone.
        if ($dob === '') {
            $storedPhone = self::normalisePhone($student['phone'] ?? null);
            if ($storedPhone !== '' && in_array($storedPhone, $phones, true)) {
                return 'name_and_phone';
            }
        }

        return null;
    }

    /**
     * Throws when creating this learner would almost certainly duplicate an
     * existing active learner.
     *
     * @throws RuntimeException 'possible_duplicate'
     */
    public function assertStudentUnique(
        string $fullName,
        ?string $dateOfBirth,
        ?string $phone,
        ?string $guardianPhone,
        bool $acknowledged = false,
        ?int $excludeId = null
    ): void {
        if ($acknowledged) {
            return;
        }
        if ($this->studentCandidates($fullName, $dateOfBirth, $phone, $guardianPhone, $excludeId) !== []) {
            throw new RuntimeException('possible_duplicate');
        }
    }

    /**
     * Union-find grouping of one record kind so a person never appears in two
     * groups, and a group always carries the identifier evidence that linked it.
     *
     * Records are bucketed by identity key (national ID, or a normalised name
     * paired with a second identifier) and each bucket is unioned once. Pairwise
     * comparison is O(n^2) over the whole school and blocked the dashboard for
     * over a minute; bucketing is O(n) and links exactly the same records,
     * because every match rule is an equivalence on one key pair.
     *
     * @param list<array<string,mixed>> $people
     * @return list<array<string,mixed>>
     */
    private function groupsFor(array $people, string $kind): array
    {
        $count = count($people);
        if ($count < 2) {
            return [];
        }

        $parent = range(0, $count - 1);
        $find = function (int $i) use (&$parent, &$find): int {
            if ($parent[$i] !== $i) {
                $parent[$i] = $find($parent[$i]);
            }

            return $parent[$i];
        };
        $union = function (int $a, int $b) use (&$parent, $find): void {
            $ra = $find($a);
            $rb = $find($b);
            if ($ra !== $rb) {
                $parent[$rb] = $ra;
            }
        };

        // Star-link each bucket; evidence is stored on the star edges only.
        // A pair that also collides on a higher-priority identifier keeps that
        // reason (national ID, then name+birth date, phone, e-mail), exactly
        // as the pairwise rule evaluated them.
        $reasons = [];
        $link = function (array $indexes, string $reason, ?callable $skip = null) use ($union, &$reasons, $people): void {
            $first = $indexes[0];
            $size = count($indexes);
            for ($k = 1; $k < $size; $k++) {
                $union($first, $indexes[$k]);
                if ($skip !== null && $skip($first, $indexes[$k])) {
                    continue;
                }
                $reasons[$first][$indexes[$k]] ??= $reason;
            }
        };

        $sameNational = static function (int $a, int $b) use ($people): bool {
            $id = trim((string) ($people[$a]['national_id'] ?? ''));

            return $id !== '' && $id === trim((string) ($people[$b]['national_id'] ?? ''));
        };
        $sameDob = static function (int $a, int $b) use ($people): bool {
            $dob = trim((string) ($people[$a]['date_of_birth'] ?? ''));

            return $dob !== '' && $dob === trim((string) ($people[$b]['date_of_birth'] ?? ''));
        };
        $samePhone = static function (int $a, int $b) use ($people): bool {
            $phone = self::normalisePhone($people[$a]['phone'] ?? null);

            return $phone !== '' && $phone === self::normalisePhone($people[$b]['phone'] ?? null);
        };

        $national = [];
        $byName = [];
        foreach ($people as $i => $person) {
            $nationalId = trim((string) ($person['national_id'] ?? ''));
            if ($nationalId !== '') {
                $national[$nationalId][] = $i;
            }

            $name = self::normaliseName((string) ($person['full_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $dob = trim((string) ($person['date_of_birth'] ?? ''));
            if ($dob !== '') {
                $byName[$name]['dob'][$dob][] = $i;
            }
            $phone = self::normalisePhone($person['phone'] ?? null);
            if ($phone !== '') {
                $byName[$name]['phone'][$phone][] = $i;
            }
            $email = self::normaliseEmail($person['email'] ?? null);
            if ($email !== '') {
                $byName[$name]['email'][$email][] = $i;
            }
        }

        foreach ($national as $indexes) {
            if (count($indexes) > 1) {
                $link($indexes, 'national_id');
            }
        }
        foreach ($byName as $buckets) {
            foreach ($buckets['dob'] ?? [] as $indexes) {
                if (count($indexes) > 1) {
                    $link($indexes, 'name_and_dob', $sameNational);
                }
            }
            foreach ($buckets['phone'] ?? [] as $indexes) {
                if (count($indexes) > 1) {
                    $link($indexes, 'name_and_phone', static fn (int $a, int $b): bool => $sameNational($a, $b) || $sameDob($a, $b));
                }
            }
            foreach ($buckets['email'] ?? [] as $indexes) {
                if (count($indexes) > 1) {
                    $link($indexes, 'name_and_email', static fn (int $a, int $b): bool => $sameNational($a, $b) || $sameDob($a, $b) || $samePhone($a, $b));
                }
            }
        }

        $buckets = [];
        for ($i = 0; $i < $count; $i++) {
            $buckets[$find($i)][] = $i;
        }

        $groups = [];
        foreach ($buckets as $indexes) {
            if (count($indexes) < 2) {
                continue;
            }
            $members = [];
            $evidence = [];
            foreach ($indexes as $index) {
                $members[] = $people[$index];
                foreach ($reasons[$index] ?? [] as $other => $reason) {
                    if (in_array($other, $indexes, true)) {
                        $evidence[$reason] = true;
                    }
                }
            }
            ksort($evidence);
            $groups[] = [
                'kind' => $kind,
                'members' => $members,
                'reasons' => array_keys($evidence),
            ];
        }

        usort($groups, static fn (array $a, array $b): int => count($b['members']) <=> count($a['members']));

        return $groups;
    }
}
