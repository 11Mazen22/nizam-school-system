<?php

declare(strict_types=1);

namespace App\Services;

use App\Middleware\AcademicYearContext;
use RuntimeException;

/**
 * Egyptian secondary-education rules, loaded from database/official/academic-rules.json.
 *
 * Everything that used to be scattered as constants (absence thresholds, year-work
 * completion, which track is allowed in which grade/year) is resolved here. A
 * small set of global overrides is read from the typed settings table so an
 * administrator can tune numbers without editing the committed config; the
 * year/grade/track matrix itself stays in the versioned JSON package.
 */
final class AcademicRulesService
{
    private const CONFIG_PATH = __DIR__ . '/../../database/official/academic-rules.json';
    private const CONFIG_VERSION = 2;

    /**
     * The separated education frameworks. A learner belongs to exactly one of
     * them, and a rule that belongs to one framework is never applied to a
     * learner in another (REQ-5.1 / REQ-32.7).
     */
    public const FRAMEWORKS = ['PRIMARY', 'PREPARATORY', 'GENERAL_SECONDARY', 'BACCALAUREATE'];

    private static ?array $config = null;

    /** @return array<string,mixed> */
    public static function config(): array
    {
        if (self::$config === null) {
            if (!is_file(self::CONFIG_PATH)) {
                throw new RuntimeException('academic_rules_missing');
            }
            $config = json_decode((string) file_get_contents(self::CONFIG_PATH), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($config) || (int) ($config['version'] ?? 0) !== self::CONFIG_VERSION) {
                throw new RuntimeException('academic_rules_version');
            }
            self::$config = $config;
        }
        return self::$config;
    }

    /** Discard the in-process cache (used by tests after editing settings). */
    public static function reload(): void
    {
        self::$config = null;
    }

    /**
     * The committed policy package's identity and effective window.
     *
     * The version is what calculations record; the window is when that version
     * governs. A policy that is not effective on a date is never applied to
     * that date: the caller sees `null` from the version registry rather than a
     * silent fallback.
     *
     * @return array{version:int,effective_from:string,effective_to:?string,checksum:string}
     */
    public static function policyVersion(): array
    {
        $config = self::config();
        $from = trim((string) ($config['effective_from'] ?? ''));
        $to = trim((string) ($config['effective_to'] ?? ''));
        $bytes = (string) file_get_contents(self::CONFIG_PATH);

        return [
            'version' => self::CONFIG_VERSION,
            'effective_from' => $from,
            'effective_to' => $to === '' ? null : $to,
            'checksum' => hash('sha256', $bytes),
        ];
    }

    /** True when the committed policy governs this calendar date (Y-m-d). */
    public static function isEffectiveOn(string $date): bool
    {
        $day = substr($date, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            return false;
        }
        $version = self::policyVersion();
        if ($version['effective_from'] !== '' && $day < $version['effective_from']) {
            return false;
        }
        if ($version['effective_to'] !== null && $day > $version['effective_to']) {
            return false;
        }

        return true;
    }

    public static function activeYearLabel(): string
    {
        return (string) (AcademicYearContext::label() ?? '');
    }

    /** @return array<string,array{name_ar:string,name_en:string}> */
    public static function tracks(): array
    {
        return (array) (self::config()['tracks'] ?? []);
    }

    public static function trackName(string $track, string $locale = 'ar'): string
    {
        $key = $locale === 'ar' ? 'name_ar' : 'name_en';
        return (string) (self::tracks()[$track][$key] ?? $track);
    }

    /** Grade level follows grades.sort_order: 1, 2 or 3. */
    public static function gradeLevelFromClass(string $className): int
    {
        $prefix = strtoupper(substr(trim($className), 0, 1));
        return (int) ((self::config()['class_prefixes'] ?? [])[$prefix] ?? 1);
    }

    /** The framework a track belongs to (identity for the four frameworks). */
    public static function frameworkForTrack(string $track): string
    {
        return match ($track) {
            'PRIMARY' => 'PRIMARY',
            'PREPARATORY' => 'PREPARATORY',
            'BACCALAUREATE' => 'BACCALAUREATE',
            default => 'GENERAL_SECONDARY',
        };
    }

    public static function isBaccalaureateFramework(string $framework): bool
    {
        return $framework === 'BACCALAUREATE';
    }

    /** The learner's framework, resolved from the same enrolment as the track. */
    public static function frameworkForEnrollment(int $studentId, int $yearId, int $gradeLevel, ?string $yearLabel = null): string
    {
        return self::frameworkForTrack(self::trackForEnrollment($studentId, $yearId, $gradeLevel, $yearLabel));
    }

    /** Localised framework name for the portals and headers. */
    public static function frameworkName(string $framework, string $locale = 'ar'): string
    {
        $track = in_array($framework, self::FRAMEWORKS, true) ? $framework : 'GENERAL_SECONDARY';
        return self::trackName($track, $locale);
    }

    /** @return list<string> tracks enabled for this grade in this year */
    public static function tracksForGrade(int $gradeLevel, ?string $yearLabel = null): array
    {
        $year = $yearLabel ?? self::activeYearLabel();
        $matrix = (array) (self::config()['grade_tracks'] ?? []);
        $tracks = (array) ($matrix[$year][(string) $gradeLevel] ?? (self::config()['default_grade_tracks'] ?? []));
        return array_values(array_filter($tracks, static fn ($track): bool => is_string($track) && $track !== ''));
    }

    public static function isTrackEnabled(string $track, int $gradeLevel, ?string $yearLabel = null): bool
    {
        return in_array($track, self::tracksForGrade($gradeLevel, $yearLabel), true);
    }

    /** Deterministic default when a student has no track recorded yet. */
    public static function defaultTrackForGrade(int $gradeLevel, ?string $yearLabel = null): string
    {
        $tracks = self::tracksForGrade($gradeLevel, $yearLabel);
        if (in_array('GENERAL_SECONDARY', $tracks, true)) {
            return 'GENERAL_SECONDARY';
        }
        return $tracks[0] ?? 'GENERAL_SECONDARY';
    }

    /** Resolve a student's track from their enrollment, falling back to the year/grade default. */
    public static function trackForEnrollment(int $studentId, int $yearId, int $gradeLevel, ?string $yearLabel = null): string
    {
        static $cache = [];
        $key = $studentId . '|' . $yearId;
        if (!array_key_exists($key, $cache)) {
            $stmt = \App\Database::connection()->prepare(
                'SELECT e.academic_track, c.pathway_ar, es.code AS stage_code
                   FROM student_enrollments e
                   LEFT JOIN classes c ON c.id = e.class_id
                   LEFT JOIN grades g ON g.id = c.grade_id
                   LEFT JOIN educational_stages es ON es.id = g.stage_id
                  WHERE e.student_id = :s AND e.academic_year_id = :y
                  ORDER BY e.id DESC LIMIT 1'
            );
            $stmt->execute(['s' => $studentId, 'y' => $yearId]);
            $cache[$key] = $stmt->fetch() ?: [];
        }
        $row = (array) $cache[$key];

        // The stage is the strongest evidence and cannot be crossed: a learner
        // in a preparatory class is never given a secondary or Baccalaureate
        // track, whatever a stale enrollment column says.
        $stageTrack = match (strtolower(trim((string) ($row['stage_code'] ?? '')))) {
            'primary' => 'PRIMARY',
            'preparatory' => 'PREPARATORY',
            default => null,
        };
        if ($stageTrack !== null) {
            return $stageTrack;
        }

        // An explicitly recorded track always wins. Otherwise the class pathway
        // label is the school's own evidence: a class grouped as "مسار الطب"
        // is a Baccalaureate pathway even when the enrollment column is blank.
        $stored = trim((string) ($row['academic_track'] ?? ''));
        if ($stored !== '' && self::isTrackEnabled($stored, $gradeLevel, $yearLabel)) {
            return $stored;
        }
        $fromPathway = self::trackForPathwayLabel((string) ($row['pathway_ar'] ?? ''), $gradeLevel, $yearLabel);
        if ($fromPathway !== null) {
            return $fromPathway;
        }

        return self::defaultTrackForGrade($gradeLevel, $yearLabel);
    }

    /** @return list<array<string,mixed>> Baccalaureate pathways configured for one grade level. */
    public static function pathways(int $gradeLevel): array
    {
        $map = (array) (self::config()['pathways'] ?? []);
        return array_values(array_filter(
            (array) ($map[(string) $gradeLevel] ?? []),
            static fn ($row): bool => is_array($row) && (string) ($row['code'] ?? '') !== ''
        ));
    }

    /**
     * The pathway a class belongs to, resolved by matching its label against the
     * configured pathway list. Matching is a prefix/substring test on purpose:
     * the school names its classes in its own words ("مسار الطب - فيزياء"), and
     * a new class in an existing pathway must resolve without a code change.
     *
     * @return array<string,mixed>|null
     */
    public static function pathwayForLabel(?string $label, int $gradeLevel): ?array
    {
        $label = trim((string) $label);
        if ($label === '') {
            return null;
        }
        foreach (self::pathways($gradeLevel) as $pathway) {
            foreach ((array) ($pathway['match'] ?? []) as $needle) {
                $needle = trim((string) $needle);
                if ($needle !== '' && mb_strpos($label, $needle, 0, 'UTF-8') !== false) {
                    return $pathway;
                }
            }
        }
        return null;
    }

    /** The track a class pathway label implies, or null when it is not a configured pathway. */
    public static function trackForPathwayLabel(?string $label, int $gradeLevel, ?string $yearLabel = null): ?string
    {
        $pathway = self::pathwayForLabel($label, $gradeLevel);
        if ($pathway === null) {
            return null;
        }
        $track = (string) ($pathway['track'] ?? '');
        if ($track === '' || !self::isTrackEnabled($track, $gradeLevel, $yearLabel)) {
            return null;
        }
        return $track;
    }

    /** Localised pathway name, falling back to the school's own class label. */
    public static function pathwayName(array $pathway, string $locale = 'ar', ?string $fallbackLabel = null): string
    {
        $key = $locale === 'ar' ? 'name_ar' : 'name_en';
        $name = trim((string) ($pathway[$key] ?? ''));
        if ($name !== '') {
            return $name;
        }
        return trim((string) ($fallbackLabel ?? '')) ?: (string) ($pathway['code'] ?? '');
    }

    /** @return array{min_percent:int,warning_consecutive:int,warning_separate:int,critical_consecutive:int,critical_separate:int,truancy_statuses:list<string>,attended_statuses:list<string>} */
    public static function attendanceRules(?string $yearLabel = null): array
    {
        $rules = (array) (self::config()['attendance'] ?? []);
        $warning = (array) ($rules['warning'] ?? []);
        $critical = (array) ($rules['critical'] ?? []);
        return [
            'min_percent' => (int) SettingsService::get('academic.attendance_min_percent', $rules['min_attendance_percent'] ?? 85),
            'warning_consecutive' => (int) SettingsService::get('academic.attendance_warning_consecutive', $warning['consecutive_absences'] ?? 10),
            'warning_separate' => (int) SettingsService::get('academic.attendance_warning_separate', $warning['separate_absences'] ?? 20),
            'critical_consecutive' => (int) SettingsService::get('academic.attendance_critical_consecutive', $critical['consecutive_absences'] ?? 15),
            'critical_separate' => (int) SettingsService::get('academic.attendance_critical_separate', $critical['separate_absences'] ?? 30),
            'truancy_statuses' => array_values((array) ($rules['truancy_statuses'] ?? ['absent'])),
            'attended_statuses' => array_values((array) ($rules['attended_statuses'] ?? ['present', 'late', 'excused'])),
        ];
    }

    /**
     * The canonical `eligibility.gate_scope` identifier.
     *
     * `weekly_monthly` was the identifier shipped before the register and the
     * policy package were aligned. It is still accepted so a stored policy is
     * not broken by the rename, but it normalises to the canonical name and an
     * unrecognised value falls back to the default instead of being silently
     * treated as one of the two readings.
     */
    public static function gateScope(string $raw): string
    {
        return trim($raw) === 'all_year_work' ? 'all_year_work' : 'weekly_monthly_per_subject';
    }

    /**
     * The first-sitting condition's operational detail.
     *
     * Article 8 of Decision 150/2026 names "the weekly and monthly
     * performances and assessments" and then distributes 100 marks across six
     * components. The wording does not say whether the 60% is measured on the
     * two named kinds only or on all six, so both readings are supported and
     * the school chooses. The default follows the literal sentence.
     *
     * `counted_statuses` is the same kind of decision: an absent or missing
     * row is a record, but it is not performance. Only statuses listed here
     * count toward completion; the rest remain visible evidence.
     *
     * @return array{gate_scope:string,counted_statuses:list<string>,scope_note_ar:string,scope_note_en:string}
     */
    public static function eligibilityPolicy(): array
    {
        $rules = (array) (self::config()['eligibility'] ?? []);
        $scope = self::gateScope((string) ($rules['gate_scope'] ?? 'weekly_monthly_per_subject'));
        $counted = [];
        foreach ((array) ($rules['counted_statuses'] ?? ['scored']) as $status) {
            $status = trim((string) $status);
            if ($status !== '') {
                $counted[] = $status;
            }
        }

        return [
            'gate_scope' => $scope,
            'counted_statuses' => $counted === [] ? ['scored'] : array_values(array_unique($counted)),
            'scope_note_ar' => (string) ($rules['scope_note_ar'] ?? ''),
            'scope_note_en' => (string) ($rules['scope_note_en'] ?? ''),
        ];
    }

    /**
     * Year-work (أعمال السنة) is a Baccalaureate-track feature. It is a
     * completion policy, not a mark. The committed package follows the
     * Egyptian Ministerial Decree No. 150 of 2026, Article 8: project 15%,
     * weekly assessment 20%, homework and classwork 15%, behaviour and
     * attendance 10%, first monthly assessment 20%, second monthly assessment
     * 20%. The final examination is deliberately not one of these components.
     * Grade 12 General Secondary in 2026/2027 is explicitly excluded by the
     * committed matrix.
     *
     * @return array{enabled:bool,completion_percent:int,weights:array<string,int>,track:string,policy_source:string,monthly_grouping:string}
     */
    public static function yearWorkRules(string $track, int $gradeLevel, ?string $yearLabel = null): array
    {
        $year = $yearLabel ?? self::activeYearLabel();
        $rules = (array) (self::config()['year_work'] ?? []);
        $enabledTracks = array_values((array) ($rules['enabled_tracks'] ?? []));
        $disabled = (array) ($rules['disabled_grade_levels_by_year'] ?? []);
        $disabledForYear = array_map('intval', (array) ($disabled[$year] ?? []));

        return [
            'enabled' => in_array($track, $enabledTracks, true)
                && !in_array($gradeLevel, $disabledForYear, true)
                && self::isTrackEnabled($track, $gradeLevel, $year),
            'completion_percent' => (int) SettingsService::get('academic.year_work_completion_percent', $rules['completion_requirement_percent'] ?? 60),
            'weights' => array_map('intval', (array) ($rules['weights'] ?? [])),
            'track' => $track,
            'policy_source' => (string) ($rules['policy_source'] ?? ''),
            'monthly_grouping' => (string) ($rules['monthly_grouping'] ?? 'calendar_month'),
        ];
    }
}
