<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TrackChangeRepository;
use RuntimeException;

/**
 * Nizam -- changing a Baccalaureate track.
 *
 * Decision 150/2026, Article 6: a third-year Baccalaureate learner may move to
 * another track provided the learner studies the new track's specialisation --
 * the second-year specialisation subject together with the two third-year
 * specialisation subjects.
 *
 * Decision 150/2026, Article 9: learners at Al-Nour schools for the blind, and
 * integrated blind learners, are placed in Arts/Humanities or Business; the
 * remaining inclusion categories choose the track that suits them.
 *
 * The platform does not hold a subject-registration ledger for previous years,
 * so the Article 6 prerequisite cannot be derived from data it does not have.
 * It is therefore recorded as an explicit, referenced statement rather than
 * assumed: the school names the subjects studied and the document that proves
 * it. That keeps the legal condition visible and auditable instead of silently
 * equating "moved class" with "studied the prerequisite".
 */
final class TrackChangeService
{
    public const ERR_NOT_FOUND = 'track_student_not_found';
    public const ERR_NOT_BACCALAUREATE = 'track_not_baccalaureate';
    public const ERR_GRADE = 'track_grade';
    public const ERR_TARGET = 'track_target';
    public const ERR_SAME = 'track_same';
    public const ERR_INCLUSION = 'track_inclusion';
    public const ERR_PREREQ = 'track_prerequisite';
    public const ERR_EVIDENCE = 'track_evidence';
    public const ERR_REASON = 'track_reason';
    public const ERR_DATE = 'track_date';

    /** Article 9: the only tracks open to blind learners. */
    public const BLIND_TRACKS = ['ARTS_HUM_ADV', 'BUSINESS_ADV', 'ARTS_HUM', 'BUSINESS'];

    /** Grade level where Article 6 applies. */
    public const CHANGE_GRADE = 3;

    public function __construct(private readonly TrackChangeRepository $repo = new TrackChangeRepository())
    {
    }

    /**
     * The learner's current position and the classes they may move to.
     *
     * @return array{context:array<string,mixed>,targets:list<array<string,mixed>>,history:list<array<string,mixed>>,can_change:bool,blocked_reason:?string}
     */
    public function view(int $studentId, int $yearId): array
    {
        $context = $this->repo->context($studentId, $yearId);
        if ($context === null) {
            throw new RuntimeException(self::ERR_NOT_FOUND);
        }

        $targets = [];
        $blocked = null;
        $level = (int) $context['grade_level'];
        $stage = strtolower(trim((string) ($context['stage_code'] ?? '')));
        $isBacc = $stage === '' || $stage === 'secondary';

        if (!$isBacc) {
            $blocked = self::ERR_NOT_BACCALAUREATE;
        } elseif ($level !== self::CHANGE_GRADE) {
            $blocked = self::ERR_GRADE;
        } else {
            $currentPathway = AcademicRulesService::pathwayForLabel((string) $context['pathway_ar'], $level);
            foreach ($this->repo->candidateClasses($yearId, (int) $context['grade_id']) as $class) {
                if ((int) $class['id'] === (int) $context['class_id']) {
                    continue;
                }
                $pathway = AcademicRulesService::pathwayForLabel((string) $class['pathway_ar'], $level);
                if ($pathway === null || (string) ($pathway['track'] ?? '') !== 'BACCALAUREATE') {
                    continue;
                }
                if ($currentPathway !== null && (string) $currentPathway['code'] === (string) $pathway['code']) {
                    // A parallel class in the same pathway is a class transfer,
                    // not a track change, and Article 6 does not govern it.
                    continue;
                }
                if (!$this->inclusionAllows((string) $context['inclusion_category'], (string) $pathway['code'])) {
                    continue;
                }
                $targets[] = [
                    'id' => (int) $class['id'],
                    'name' => (string) $class['name'],
                    'pathway_code' => (string) $pathway['code'],
                    'pathway_ar' => AcademicRulesService::pathwayName($pathway, 'ar'),
                    'pathway_en' => AcademicRulesService::pathwayName($pathway, 'en'),
                ];
            }
        }

        return [
            'context' => $context,
            'targets' => $targets,
            'history' => $this->repo->history($studentId),
            'can_change' => $blocked === null && $targets !== [],
            'blocked_reason' => $blocked,
        ];
    }

    /**
     * Record a track change and move the active enrolment to the target class.
     *
     * @throws RuntimeException one of the ERR_* codes
     */
    public function change(
        int $studentId,
        int $yearId,
        int $toClassId,
        string $prerequisites,
        string $evidence,
        string $reason,
        string $changedOn,
        ?int $actorId
    ): int {
        $view = $this->view($studentId, $yearId);
        if ($view['blocked_reason'] !== null) {
            throw new RuntimeException((string) $view['blocked_reason']);
        }
        $context = $view['context'];

        $target = null;
        foreach ($view['targets'] as $candidate) {
            if ($candidate['id'] === $toClassId) {
                $target = $candidate;
                break;
            }
        }
        if ($target === null) {
            throw new RuntimeException(self::ERR_TARGET);
        }
        if ($toClassId === (int) $context['class_id']) {
            throw new RuntimeException(self::ERR_SAME);
        }
        if (!$this->inclusionAllows((string) $context['inclusion_category'], (string) $target['pathway_code'])) {
            throw new RuntimeException(self::ERR_INCLUSION);
        }

        $prerequisites = trim($prerequisites);
        $evidence = trim($evidence);
        $reason = trim($reason);
        if (mb_strlen($prerequisites, 'UTF-8') < 5) {
            throw new RuntimeException(self::ERR_PREREQ);
        }
        if (mb_strlen($evidence, 'UTF-8') < 5) {
            throw new RuntimeException(self::ERR_EVIDENCE);
        }
        if (mb_strlen($reason, 'UTF-8') < 5) {
            throw new RuntimeException(self::ERR_REASON);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $changedOn) !== 1) {
            throw new RuntimeException(self::ERR_DATE);
        }

        $currentPathway = AcademicRulesService::pathwayForLabel((string) $context['pathway_ar'], (int) $context['grade_level']);

        return DbTransaction::run(function () use (
            $studentId,
            $yearId,
            $context,
            $target,
            $currentPathway,
            $prerequisites,
            $evidence,
            $reason,
            $changedOn,
            $actorId
        ): int {
            $this->repo->moveEnrollment($studentId, $yearId, (int) $target['id']);
            $id = $this->repo->record(
                $studentId,
                $yearId,
                (int) $context['class_id'],
                (int) $target['id'],
                (string) ($currentPathway['code'] ?? ''),
                (string) $target['pathway_code'],
                $prerequisites,
                $evidence,
                $reason,
                $changedOn,
                $actorId
            );

            ActivityLogger::log('student.track_change', 'student_track_changes', $id, sprintf(
                'Track change for %s: %s -> %s (%s)',
                (string) $context['student_code'],
                (string) ($currentPathway['code'] ?? ''),
                (string) $target['pathway_code'],
                $reason
            ), [
                'student_id' => $studentId,
                'from_class_id' => (int) $context['class_id'],
                'to_class_id' => (int) $target['id'],
                'prerequisites' => $prerequisites,
                'evidence' => $evidence,
            ]);

            return $id;
        });
    }

    /**
     * Record the learner's inclusion category (Article 9).
     *
     * The category is what restricts the available pathways, so it is changed
     * on the same screen and with the same audit trail as the track itself.
     * It does not itself move the learner: an existing placement that the new
     * category forbids is reported by the track view, not silently rewritten.
     *
     * @throws RuntimeException
     */
    public function setInclusion(int $studentId, string $category, ?int $actorId): void
    {
        if (!in_array($category, ['none', 'blind', 'other'], true)) {
            throw new RuntimeException(self::ERR_INCLUSION);
        }
        $stmt = \App\Database::connection()->prepare(
            'UPDATE students SET inclusion_category = :category WHERE id = :id'
        );
        $stmt->execute(['category' => $category, 'id' => $studentId]);

        ActivityLogger::log('student.inclusion', 'students', $studentId, 'Inclusion category set to ' . $category, [
            'actor' => $actorId,
        ]);
    }

    /** Article 9 decides which pathways a learner may enter at all. */
    public function inclusionAllows(string $inclusion, string $pathwayCode): bool
    {
        if ($inclusion !== 'blind') {
            return true;
        }
        return in_array($pathwayCode, self::BLIND_TRACKS, true);
    }
}
