<?php
/**
 * Nizam -- plain-function helpers. §C names these explicitly: e() for output
 * escaping (used in every view, no exceptions -- §Q "Frontend"/"Security"
 * rules), __() for translation (§C's lang/ar.php + lang/en.php arrays).
 * Deliberately not classes/autoloaded -- these are called from every view
 * far too often for a class-method call to be worth it.
 */

declare(strict_types=1);

/**
 * Escapes a value for safe HTML output. The single approved way to print a
 * variable in any view or report template (§C, §S-13) -- never echo raw.
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Normalize database flags across both supported PDO drivers.
 *
 * MySQL SMALLINT flags arrive as 0/1 strings; PostgreSQL native BOOLEAN may
 * arrive as bools or as t/f strings depending on PHP/libpq versions. Plain
 * `(bool) 'f'` is true and `(int) 't'` is zero, so either ordinary cast gives
 * the wrong answer on one driver. All native-boolean UI/domain reads use this
 * one explicit conversion.
 */
function dbBool(mixed $value): bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value) || is_float($value)) {
        return (int) $value === 1;
    }
    if (is_string($value)) {
        return in_array(strtolower(trim($value)), ['1', 't', 'true', 'yes', 'on'], true);
    }
    return false;
}

/**
 * Appends a cache-busting ?v=<mtime> to a public/ asset path, e.g.
 * assetUrl('/assets/css/app.css') -> '/assets/css/app.css?v=1234567890'.
 *
 * Found live: production was serving a byte-for-byte stale app.css (dated
 * three days old) on the plain, un-parameterized URL even under a hard
 * fetch({cache:'no-store'}) that bypasses the browser's own HTTP cache
 * entirely -- something in front of or inside the production
 * infrastructure caches static-looking file extensions by URL alone, no
 * Cache-Control header we set here would have changed that. Real symptom:
 * a CSS class renamed weeks ago was simply never defined as far as that
 * stale copy was concerned, so an <img> with no matching size rule
 * rendered at its raw 1254x1254 natural size and blew out the whole login
 * page. Changing the URL itself whenever the file's content changes is
 * the one fix that bypasses every caching layer, not just the browser's,
 * because a cache keyed by URL cannot serve an old response for a URL it
 * has never seen before.
 */
function assetUrl(string $path): string
{
    $absolute = dirname(__DIR__, 2) . '/public/' . ltrim($path, '/');
    $version = is_file($absolute) ? (string) filemtime($absolute) : '0';
    return $path . '?v=' . $version;
}

/**
 * Translates a key using the active language's array, set on the session by
 * LocaleMiddleware-equivalent logic in the front controller. Falls back to
 * the key itself if missing, so a missing translation is visible/obvious
 * rather than silently blank.
 */
function __(string $key, array $replace = []): string
{
    static $lang = null;
    static $loadedLocale = null;

    // One locale source of truth: LocaleService always returns a supported
    // 'ar'/'en' value from the session, defaulting safely before setup.
    $locale = \App\Services\LocaleService::current();
    if ($lang === null || $loadedLocale !== $locale) {
        $path = dirname(__DIR__, 2) . "/lang/{$locale}.php";
        $lang = is_file($path) ? require $path : [];
        $loadedLocale = $locale;
    }

    $text = $lang[$key] ?? $key;
    // Both placeholder styles are used in the language files: ":name" and
    // "{name}". Supporting both means a view can pass its values once and a
    // key never reaches the page with a literal "{count}" in it.
    foreach ($replace as $search => $value) {
        $text = str_replace([':' . $search, '{' . $search . '}'], (string) $value, $text);
    }
    return $text;
}

/** Current UI direction, driven by the active language -- §C "RTL is designed, not mirrored." */
function currentDirection(): string
{
    return \App\Services\LocaleService::current() === 'ar' ? 'rtl' : 'ltr';
}

function currentLocale(): string
{
    return \App\Services\LocaleService::current();
}

/**
 * Format an amount with this school's configured base currency. Every finance
 * amount and printable financial total goes through this helper, so changing
 * currencies in Settings -> Profile is reflected immediately with no redeploy.
 */
function money(float|int|string $amount, ?string $locale = null): string
{
    return \App\Services\SchoolSettingsService::money($amount, $locale);
}

/** Configured PHP weekday numbers (0=Sunday .. 6=Saturday). */
function schoolWeekDays(): array
{
    return \App\Services\SchoolSettingsService::workingWeekdays();
}

/** True when a date is one of the configured weekly working days. */
function isSchoolDay(string $date): bool
{
    return \App\Services\SchoolSettingsService::isWorkingDate($date);
}

/** Timetable day numbers (1=Saturday .. 6=Thursday) that are enabled. */
function schoolTimetableDays(): array
{
    return \App\Services\SchoolSettingsService::timetableDays();
}

/**
 * Base directory for mutable, per-installation data: config/, storage/logs,
 * storage/uploads, database/backups. Every existing dev/XAMPP/test
 * deployment leaves NIZAM_DATA_PATH unset, so this returns exactly the same
 * project root every one of those call sites already resolved on its own --
 * a pure no-op there. The packaged Windows product is the one deployment
 * that sets this (via the bundled Apache's SetEnv), redirecting mutable
 * school data into %ProgramData%\Nizam so it survives an app-files update or
 * reinstall untouched. Application assets that ship with the program itself
 * (vendor-assets/fonts, public/assets, views/, lang/) are never mutable data
 * and must keep resolving relative to the app's own installation directory --
 * this helper is deliberately not used for those.
 */
function dataPath(): string
{
    // Checked in both places deliberately: the PHP built-in server (every
    // dev/test deployment) only ever populates getenv(); Apache's SetEnv,
    // under mod_php, is delivered to PHP through $_SERVER, not reliably
    // through getenv() (it sets Apache's own internal subprocess_env table,
    // not the httpd.exe process's actual OS environment). Checking both
    // covers every deployment this app actually runs under without needing
    // to know which one is active.
    $env = $_SERVER['NIZAM_DATA_PATH'] ?? getenv('NIZAM_DATA_PATH');
    return is_string($env) && $env !== '' ? rtrim($env, '/\\') : dirname(__DIR__, 2);
}

/**
 * §O-32: a report cell that's a plain number, percentage, or signed
 * difference (e.g. the Phase 7 workload report's "-11") is left-to-right
 * data even inside an RTL page -- rendered as ordinary text in an RTL
 * paragraph, the Unicode bidi algorithm reorders a leading "-" to visually
 * trail the digits instead ("11-"), which reads as wrong/confusing rather
 * than as negative eleven. Found live testing Phase 7's workload report.
 * Call from a view/export builder to decide whether a cell needs an
 * explicit dir="ltr" isolation; text cells (names, subject lists) never
 * match this and render normally.
 */
function isRtlSafeNumericCell(string $value): bool
{
    return (bool) preg_match('/^-?\d+(\.\d+)?%?$/', trim($value));
}

/**
 * True if the logged-in user's session carries this permission code (§C:
 * permissions cached in $_SESSION['permissions'] at login). Phase 6's
 * sidebar/nav use this to not render a link to a screen the user can't
 * open -- navigation visibility is never the actual authorization boundary
 * (RoleGuardMiddleware on the route is), just a UX nicety on top of it.
 */
function hasPermission(string $code): bool
{
    return in_array($code, $_SESSION['permissions'] ?? [], true);
}

/** Stable human-readable label for a module key in the active locale. */
function moduleLabel(string $key): string
{
    $translated = __('module.label.' . $key);
    if ($translated !== 'module.label.' . $key) {
        return $translated;
    }
    $row = (new \App\Repositories\ModuleRepository())->find($key);
    if ($row === null) {
        return $key;
    }
    return currentLocale() === 'ar' ? (string) $row['name_ar'] : (string) $row['name_en'];
}

/**
 * Label for a PERMISSION module group (roles governance matrix). Permission
 * modules are their own taxonomy (students, timetable, welfare, ...) and do
 * not always match the installable-module registry keys that moduleLabel()
 * resolves, so permission groups get their own translation namespace and fall
 * back to the registry label when a key overlaps.
 */
function permissionGroupLabel(string $key): string
{
    $translated = __('permission.module.' . $key);
    if ($translated !== 'permission.module.' . $key) {
        return $translated;
    }
    return moduleLabel($key);
}

/**
 * Translated label for an activity-log action key (e.g. 'backup.created').
 * Found live: activity_logs.description is a free-text string baked in
 * English at the moment each ActivityLogger::log() call happens (§C's own
 * convention -- an audit trail row is a historical fact, not something
 * re-translated after it happened, so the raw column is deliberately left
 * as-is rather than restructured). The gap was purely on the DISPLAY side:
 * both the dashboard and the Activity Log screen printed that raw
 * English description directly, so an Arabic-locale session saw untranslated
 * English text where a proper label belongs. This maps the action KEY
 * (always a stable, non-free-text identifier) to a translated label via
 * lang/{locale}.php, exactly like every other UI string -- the stored
 * description, when present, is still shown too, as a secondary supporting
 * detail (a filename, a byte count, an entity name), never as the primary
 * label. Falls back to the raw key (matching __()'s own convention) for any
 * action not in the map, so a future action type not yet translated is
 * still visible rather than silently blank.
 */
function activityLabel(string $action): string
{
    $key = 'activity.action.' . $action;
    $translated = __($key);
    return $translated !== $key ? $translated : $action;
}

/**
 * The sidebar/offcanvas nav's item list, in one place so the two menus
 * (desktop sidebar, mobile offcanvas) render from the same source instead
 * of two copies drifting apart (§L "never copy-pasted per module", applied
 * to navigation itself). Each item's permission is the same §J code its
 * route is gated behind -- a link never appears for something its own
 * route would 403.
 *
 * A null permission means "every authenticated role" (Dashboard has no §J
 * code of its own -- its route is gated by requiresAuth() only), not "no
 * check": hasPermission() is never called for that item, matching what the
 * route itself actually requires.
 *
 * `group` is presentation metadata only. Authorization still lives on the
 * route and is repeated here solely so inaccessible destinations are not
 * advertised in either the sidebar or the command palette.
 *
 * @return array<int, array{key:string, href:string, label:string, permission:?string,icon:string,group:string}>
 */
function navItems(): array
{
    $moduleManager = new \App\Services\ModuleManager();

    $catalog = [
        ['key' => 'dashboard', 'href' => '/dashboard', 'label' => 'nav.dashboard', 'permission' => null, 'icon' => 'dashboard', 'group' => 'main', 'module' => 'core'],
        ['key' => 'missions', 'href' => '/missions', 'label' => 'nav.missions', 'permission' => null, 'icon' => 'target', 'group' => 'main', 'module' => 'core'],
        ['key' => 'notifications', 'href' => '/notifications', 'label' => 'nav.notifications', 'permission' => null, 'icon' => 'bell', 'group' => 'main', 'module' => 'communication'],
        ['key' => 'help', 'href' => '/help', 'label' => 'nav.help', 'permission' => null, 'icon' => 'info', 'group' => 'main', 'module' => 'core'],

        // One stable destination in the platform sidebar. The twelve module
        // screens live in the Executive Office subnav, which keeps this
        // already-dense sidebar from growing one link per screen.
        ['key' => 'executive', 'href' => '/executive', 'label' => 'nav.executive_overview', 'permission' => 'executive.view', 'icon' => 'briefcase', 'group' => 'main', 'module' => 'executive_office'],

        ['key' => 'academic-years', 'href' => '/academic-years', 'label' => 'nav.academic_years', 'permission' => 'academic_years.view', 'icon' => 'calendar', 'group' => 'academic', 'module' => 'academics'],
        ['key' => 'grades', 'href' => '/grades', 'label' => 'nav.grades', 'permission' => 'grades.view', 'icon' => 'layers', 'group' => 'academic', 'module' => 'academics'],
        ['key' => 'subjects', 'href' => '/subjects', 'label' => 'nav.subjects', 'permission' => 'subjects.view', 'icon' => 'book', 'group' => 'academic', 'module' => 'academics'],
        ['key' => 'classes', 'href' => '/classes', 'label' => 'nav.classes', 'permission' => 'classes.view', 'icon' => 'chalkboard', 'group' => 'academic', 'module' => 'academics'],
        ['key' => 'curriculum', 'href' => '/curriculum', 'label' => 'nav.curriculum', 'permission' => 'curriculum.view', 'icon' => 'book-open', 'group' => 'academic', 'module' => 'academics'],
        ['key' => 'timetable', 'href' => '/timetable', 'label' => 'nav.timetable', 'permission' => 'timetable.view', 'icon' => 'grid', 'group' => 'academic', 'module' => 'academics'],
        ['key' => 'assessments', 'href' => '/assessments', 'label' => 'nav.assessments', 'permission' => 'exams.view', 'icon' => 'clipboard-check', 'group' => 'academic', 'module' => 'exams'],
        ['key' => 'baccalaureate', 'href' => '/baccalaureate', 'label' => 'nav.baccalaureate', 'permission' => 'exams.view', 'icon' => 'graduation-cap', 'group' => 'academic', 'module' => 'exams'],
        ['key' => 'homework', 'href' => '/homework', 'label' => 'nav.homework', 'permission' => 'homework.view', 'icon' => 'clipboard-list', 'group' => 'academic', 'module' => 'academics'],
        ['key' => 'rubrics', 'href' => '/rubrics', 'label' => 'nav.rubrics', 'permission' => 'rubrics.view', 'icon' => 'clipboard-check', 'group' => 'academic', 'module' => 'academics'],
        ['key' => 'projects', 'href' => '/projects', 'label' => 'nav.projects', 'permission' => 'projects.view', 'icon' => 'briefcase', 'group' => 'academic', 'module' => 'academics'],
        ['key' => 'calendar', 'href' => '/calendar', 'label' => 'nav.calendar', 'permission' => 'calendar.view', 'icon' => 'calendar', 'group' => 'academic', 'module' => 'academics'],

        ['key' => 'students', 'href' => '/students', 'label' => 'nav.students', 'permission' => 'students.view', 'icon' => 'users', 'group' => 'people', 'module' => 'people'],
        ['key' => 'roster-verification', 'href' => '/students/verification', 'label' => 'nav.roster_verification', 'permission' => 'students.view', 'icon' => 'clipboard-check', 'group' => 'people', 'module' => 'people'],
        ['key' => 'guardians', 'href' => '/guardians', 'label' => 'nav.guardians', 'permission' => 'guardians.view', 'icon' => 'users-group', 'group' => 'people', 'module' => 'people'],
        ['key' => 'teachers', 'href' => '/teachers', 'label' => 'nav.teachers', 'permission' => 'teachers.view', 'icon' => 'graduation-cap', 'group' => 'people', 'module' => 'people'],
        ['key' => 'users', 'href' => '/users', 'label' => 'nav.users', 'permission' => 'users.manage', 'icon' => 'users-cog', 'group' => 'people', 'module' => 'core'],
        ['key' => 'recovery-queue', 'href' => '/recovery-queue', 'label' => 'nav.recovery_queue', 'permission' => 'users.manage', 'icon' => 'shield-check', 'group' => 'people', 'module' => 'core'],
        ['key' => 'committees', 'href' => '/committees', 'label' => 'nav.committees', 'permission' => 'committees.view', 'icon' => 'users', 'group' => 'people', 'module' => 'core'],

        ['key' => 'admissions', 'href' => '/admissions', 'label' => 'nav.admissions', 'permission' => 'admissions.view', 'icon' => 'sparkle', 'group' => 'operations', 'module' => 'admissions'],
        ['key' => 'front-office', 'href' => '/front-office', 'label' => 'nav.front_office', 'permission' => 'front_office.view', 'icon' => 'inbox', 'group' => 'operations', 'module' => 'core'],
        ['key' => 'request-desk', 'href' => '/requests', 'label' => 'nav.request_desk', 'permission' => 'front_office.view', 'icon' => 'clipboard-list', 'group' => 'operations', 'module' => 'core'],
        ['key' => 'approvals', 'href' => '/approvals', 'label' => 'nav.approvals', 'permission' => ['executive.decisions.approve', 'finance.approve', 'improvement.review', 'hr.manage'], 'icon' => 'clipboard-check', 'group' => 'operations', 'module' => 'core'],
        ['key' => 'assets', 'href' => '/assets', 'label' => 'nav.assets', 'permission' => 'assets.view', 'icon' => 'archive', 'group' => 'operations', 'module' => 'core'],
        ['key' => 'facilities', 'href' => '/facilities', 'label' => 'nav.facilities', 'permission' => 'facilities.view', 'icon' => 'building', 'group' => 'operations', 'module' => 'core'],
        ['key' => 'maintenance', 'href' => '/maintenance', 'label' => 'nav.maintenance', 'permission' => 'maintenance.view', 'icon' => 'settings', 'group' => 'operations', 'module' => 'core'],
        ['key' => 'announcements', 'href' => '/announcements', 'label' => 'nav.announcements', 'permission' => 'announcements.view', 'icon' => 'bell', 'group' => 'operations', 'module' => 'core'],
        ['key' => 'access-reviews', 'href' => '/access-reviews', 'label' => 'nav.access_reviews', 'permission' => 'access.review', 'icon' => 'shield-check', 'group' => 'people', 'module' => 'core'],
        ['key' => 'offboarding', 'href' => '/offboarding', 'label' => 'nav.offboarding', 'permission' => 'offboarding.manage', 'icon' => 'user-x', 'group' => 'people', 'module' => 'core'],
        ['key' => 'improvement', 'href' => '/improvement', 'label' => 'nav.improvement', 'permission' => 'improvement.view', 'icon' => 'target', 'group' => 'reports', 'module' => 'core'],
        ['key' => 'collaboration', 'href' => '/collaboration', 'label' => 'nav.collaboration', 'permission' => 'collaboration.view', 'icon' => 'book-open', 'group' => 'academic', 'module' => 'academics'],
        ['key' => 'emergency', 'href' => '/emergency', 'label' => 'nav.emergency', 'permission' => 'emergency.view', 'icon' => 'shield-alert', 'group' => 'operations', 'module' => 'safety'],
        ['key' => 'safety', 'href' => '/safety', 'label' => 'nav.safety', 'permission' => 'safety.view', 'icon' => 'clipboard-check', 'group' => 'operations', 'module' => 'safety'],
        ['key' => 'trips', 'href' => '/trips', 'label' => 'nav.trips', 'permission' => 'trips.view', 'icon' => 'bus', 'group' => 'operations', 'module' => 'trips'],
        ['key' => 'gate', 'href' => '/gate', 'label' => 'nav.gate', 'permission' => 'gate.view', 'icon' => 'shield-check', 'group' => 'operations', 'module' => 'core'],
        ['key' => 'attendance', 'href' => '/attendance', 'label' => 'nav.attendance', 'permission' => 'attendance.view', 'icon' => 'check-circle', 'group' => 'operations', 'module' => 'attendance'],
        ['key' => 'attendance-policy', 'href' => '/attendance/policy', 'label' => 'nav.attendance_policy', 'permission' => 'attendance.view', 'icon' => 'shield-check', 'group' => 'operations', 'module' => 'attendance'],
        ['key' => 'assignments', 'href' => '/assignments', 'label' => 'nav.assignments', 'permission' => 'assignments.view', 'icon' => 'clipboard-list', 'group' => 'people', 'module' => 'academics'],
        ['key' => 'exams', 'href' => '/exams', 'label' => 'nav.exams', 'permission' => 'exams.view', 'icon' => 'star', 'group' => 'operations', 'module' => 'exams'],
        ['key' => 'exams-administration', 'href' => '/exams/administration', 'label' => 'nav.exams_administration', 'permission' => 'exams.view', 'icon' => 'clipboard-check', 'group' => 'operations', 'module' => 'exams'],
        ['key' => 'promotion', 'href' => '/students/promotion', 'label' => 'nav.promotion', 'permission' => 'students.promote', 'icon' => 'trending-up', 'group' => 'people', 'module' => 'academics'],
        ['key' => 'transport', 'href' => '/transport', 'label' => 'nav.transport', 'permission' => 'transport.view', 'icon' => 'bus', 'group' => 'operations', 'module' => 'transport'],
        ['key' => 'library', 'href' => '/library', 'label' => 'nav.library', 'permission' => 'library.view', 'icon' => 'book-open', 'group' => 'operations', 'module' => 'library'],

        ['key' => 'welfare-discipline', 'href' => '/welfare/discipline', 'label' => 'nav.discipline', 'permission' => 'welfare.view', 'icon' => 'alert-triangle', 'group' => 'welfare', 'module' => 'welfare'],
        ['key' => 'student-affairs', 'href' => '/student-affairs', 'label' => 'nav.student_affairs', 'permission' => 'affairs.view', 'icon' => 'users', 'group' => 'welfare', 'module' => 'welfare'],
        ['key' => 'interventions', 'href' => '/interventions', 'label' => 'nav.interventions', 'permission' => 'welfare.view', 'icon' => 'shield', 'group' => 'welfare', 'module' => 'welfare'],
        ['key' => 'welfare-health', 'href' => '/welfare/health', 'label' => 'nav.health', 'permission' => 'health.view', 'icon' => 'heart-pulse', 'group' => 'welfare', 'module' => 'health_records'],
        ['key' => 'reflections', 'href' => '/reflections/shared', 'label' => 'nav.reflections', 'permission' => 'reflections.view', 'icon' => 'book-open', 'group' => 'welfare', 'module' => 'welfare'],

        ['key' => 'finance', 'href' => '/finance', 'label' => 'nav.finance', 'permission' => 'finance.view', 'icon' => 'wallet', 'group' => 'business', 'module' => 'finance'],
        ['key' => 'finance-governance', 'href' => '/finance/governance', 'label' => 'nav.finance_governance', 'permission' => 'finance.manage', 'icon' => 'lock', 'group' => 'business', 'module' => 'finance'],
        ['key' => 'records-retention', 'href' => '/records/retention', 'label' => 'nav.retention', 'permission' => 'records.manage', 'icon' => 'archive', 'group' => 'system', 'module' => 'core'],
        ['key' => 'data-governance', 'href' => '/data-governance', 'label' => 'nav.data_governance', 'permission' => 'data.manage', 'icon' => 'database', 'group' => 'system', 'module' => 'core'],
        ['key' => 'privacy', 'href' => '/privacy', 'label' => 'nav.privacy', 'permission' => 'privacy.view', 'icon' => 'shield-check', 'group' => 'system', 'module' => 'core'],
        ['key' => 'sources', 'href' => '/sources', 'label' => 'nav.sources', 'permission' => 'sources.view', 'icon' => 'clipboard-list', 'group' => 'system', 'module' => 'core'],
        ['key' => 'identity', 'href' => '/settings/identity', 'label' => 'nav.identity', 'permission' => 'users.manage', 'icon' => 'link', 'group' => 'system', 'module' => 'core'],
        ['key' => 'hr', 'href' => '/hr', 'label' => 'nav.hr', 'permission' => 'hr.view', 'icon' => 'briefcase', 'group' => 'business', 'module' => 'hr'],

        ['key' => 'workspaces', 'href' => '/portal', 'label' => 'nav.workspaces', 'permission' => ['portal.teacher', 'portal.family', 'portal.student', 'affairs.view'], 'icon' => 'grid', 'group' => 'portals', 'module' => 'core'],
        ['key' => 'portal-teacher', 'href' => '/portal/teacher', 'label' => 'nav.portal_teacher', 'permission' => 'portal.teacher', 'icon' => 'chalkboard-teacher', 'group' => 'portals', 'module' => 'core'],
        ['key' => 'portal-student', 'href' => '/portal/student', 'label' => 'nav.portal_student', 'permission' => 'portal.student', 'icon' => 'graduation-cap', 'group' => 'portals', 'module' => 'core'],
        ['key' => 'portal-family', 'href' => '/portal/family', 'label' => 'nav.portal_family', 'permission' => 'portal.family', 'icon' => 'home', 'group' => 'portals', 'module' => 'guardian_portal'],

        ['key' => 'reports', 'href' => '/reports', 'label' => 'nav.reports', 'permission' => 'reports.view', 'icon' => 'chart', 'group' => 'reports', 'module' => 'reports'],
        ['key' => 'data-quality', 'href' => '/data-quality', 'label' => 'nav.data_quality', 'permission' => 'reports.view', 'icon' => 'users', 'group' => 'reports', 'module' => 'core'],
        ['key' => 'metrics', 'href' => '/metrics', 'label' => 'nav.metrics', 'permission' => 'reports.view', 'icon' => 'chart', 'group' => 'reports', 'module' => 'core'],
        ['key' => 'activity-log', 'href' => '/activity-log', 'label' => 'nav.activity_log', 'permission' => 'activity_log.view', 'icon' => 'activity', 'group' => 'reports', 'module' => 'core'],

        ['key' => 'settings', 'href' => '/settings/profile', 'label' => 'nav.settings', 'permission' => 'settings.manage', 'icon' => 'settings', 'group' => 'system', 'module' => 'core'],
        ['key' => 'modules', 'href' => '/settings/modules', 'label' => 'nav.modules', 'permission' => 'modules.manage', 'icon' => 'puzzle', 'group' => 'system', 'module' => 'core'],
        ['key' => 'upgrade', 'href' => '/settings/upgrade', 'label' => 'nav.upgrade', 'permission' => 'settings.manage', 'icon' => 'shield-check', 'group' => 'system', 'module' => 'core'],
        ['key' => 'backups', 'href' => '/backups', 'label' => 'nav.backups', 'permission' => 'backups.run', 'icon' => 'shield-check', 'group' => 'system', 'module' => 'core'],
        ['key' => 'platform', 'href' => '/platform', 'label' => 'nav.platform', 'permission' => 'platform.schools.view', 'icon' => 'grid', 'group' => 'system', 'module' => 'core'],
    ];

    $items = [];
    foreach ($catalog as $item) {
        if ($moduleManager->isEnabled($item['module'])) {
            $items[] = $item;
        }
    }
    return $items;
}

/**
 * Nizam design system -- inline SVG icon set (Phase 9 UI transformation).
 * Deliberately hand-authored, not an icon font or a vendored library: a
 * webfont icon set means either a CDN (explicitly ruled out) or bundling a
 * few hundred KB of glyphs this app uses maybe 40 of. Every icon here is a
 * plain 24x24 stroke-based glyph (Feather/Lucide-style proportions,
 * stroke-width 1.75, round caps/joins) so it inherits color via
 * `currentColor` and scales crisply at any size with zero extra requests --
 * it's already part of the HTML response, never a separate file.
 *
 * @param string $name one of the keys in the icon map below
 * @param string $class optional extra class(es), e.g. 'n-icon-lg'
 * @return string inline <svg>, or '' for an unknown name (fails visibly
 *     empty rather than throwing -- a missing icon is a small cosmetic gap,
 *     never worth a fatal error on a real screen)
 */
/**
 * Normalizes a search term the same way the browser-side list filter does:
 * case-insensitive, Arabic alef/yaa/taa-marbuta variants unified, diacritics
 * and tatweel removed, and Arabic-Indic digits folded to ASCII.
 */
function searchText(?string $value): string
{
    $value = mb_strtolower(trim((string) $value), 'UTF-8');
    $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $value) ?? $value;
    $value = strtr($value, [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        'ى' => 'ي', 'ة' => 'ه', 'ؤ' => 'و', 'ئ' => 'ي',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ]);

    return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
}

/**
 * Filters an already-loaded list for the non-JavaScript GET fallback. The
 * browser path is instant and does the same matching client-side; this keeps
 * a submitted ?q= honest when scripts are unavailable.
 *
 * @param array<int, array<string, mixed>> $rows
 * @param array<int, string> $fields
 * @return array<int, array<string, mixed>>
 */
function filterRowsBySearch(array $rows, string $term, array $fields): array
{
    $needle = searchText($term);
    if ($needle === '') {
        return $rows;
    }

    return array_values(array_filter($rows, static function (array $row) use ($needle, $fields): bool {
        $haystack = '';
        foreach ($fields as $field) {
            $haystack .= ' ' . (string) ($row[$field] ?? '');
        }

        return str_contains(searchText($haystack), $needle);
    }));
}

function icon(string $name, string $class = ''): string
{
    static $paths = [
        // Navigation / modules
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'calendar' => '<rect x="3" y="4.5" width="18" height="16" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/>',
        'layers' => '<path d="M12 3 2.5 8 12 13l9.5-5L12 3Z"/><path d="M2.5 13 12 18l9.5-5M2.5 10.5 12 15.5l9.5-5"/>',
        'building' => '<rect x="4" y="3" width="16" height="18" rx="1.5"/><path d="M9 7h.01M15 7h.01M9 11h.01M15 11h.01M9 15h.01M15 15h.01M10.5 21v-3h3v3"/>',
        'grid' => '<rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="8" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><rect x="13" y="13" width="8" height="8" rx="1.5"/>',
        'book' => '<path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20v17H6.5A2.5 2.5 0 0 0 4 21.5V4.5Z"/><path d="M4 19a2.5 2.5 0 0 1 2.5-2.5H20"/>',
        'chalkboard' => '<rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M9 20h6M12 16v4M7 9l2.5 2.5L14 7"/>',
        'graduation-cap' => '<path d="M2 9.5 12 4l10 5.5-10 5.5L2 9.5Z"/><path d="M6.5 12v5c0 1.4 2.5 3 5.5 3s5.5-1.6 5.5-3v-5M21 9.5v6.5"/>',
        'clipboard-list' => '<rect x="5.5" y="4" width="13" height="17" rx="2"/><path d="M9 4V3a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v1"/><path d="M9 11h6M9 15h6M9 7h.01"/>',
        'chart' => '<path d="M4 20V10M12 20V4M20 20v-7"/><path d="M2.5 20h19"/>',
        'shield-check' => '<path d="M12 2.5 4.5 5.5v6c0 5 3.2 8.4 7.5 10 4.3-1.6 7.5-5 7.5-10v-6L12 2.5Z"/><path d="m9 12 2 2 4-4.5"/>',
        'activity' => '<path d="M3 12h4l2.5-7 4 14L16 12h5"/>',
        'users-cog' => '<circle cx="9" cy="7" r="3.2"/><path d="M2.5 20c0-3.5 2.9-6 6.5-6 1 0 1.9.2 2.7.55"/><circle cx="18" cy="16.5" r="2.4"/><path d="M18 12.8v.9M18 19.3v.9M14.9 16.5h.9M20.2 16.5h.9M15.4 14l.65.65M20 18.85l.65.65M15.4 19l.65-.65M20 14.15l.65-.65"/>',
        'users' => '<circle cx="8.5" cy="7.5" r="3.3"/><path d="M2 20c0-3.6 2.9-6.2 6.5-6.2s6.5 2.6 6.5 6.2"/><path d="M15.5 5a3.3 3.3 0 0 1 0 6.5M17.5 13.8c2.4.5 4.5 2.6 4.5 6.2"/>',
        'settings' => '<circle cx="12" cy="12" r="3.2"/><path d="M12 3v2.2M12 18.8V21M4.9 4.9l1.55 1.55M17.55 17.55 19.1 19.1M3 12h2.2M18.8 12H21M4.9 19.1l1.55-1.55M17.55 6.45 19.1 4.9"/>',
        // Actions
        'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m20 20-4.5-4.5"/>',
        'plus' => '<path d="M12 4.5v15M4.5 12h15"/>',
        'edit' => '<path d="M14.5 4.5 19 9l-10 10H4.5v-4.5l10-10Z"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'archive' => '<rect x="3" y="3.5" width="18" height="4.5" rx="1"/><path d="M4.5 8v10a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2V8"/><path d="M10 13h4"/>',
        'unarchive' => '<rect x="3" y="3.5" width="18" height="4.5" rx="1"/><path d="M4.5 8v10a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2V8"/><path d="m10 14 2-2 2 2M12 12v5"/>',
        'trash' => '<path d="M4 6.5h16M9 6.5V4.2c0-.66.54-1.2 1.2-1.2h3.6c.66 0 1.2.54 1.2 1.2v2.3"/><path d="M6.5 6.5 7.3 20a2 2 0 0 0 2 1.8h5.4a2 2 0 0 0 2-1.8l.8-13.5"/>',
        'download' => '<path d="M12 3v13"/><path d="m6.5 11 5.5 5.5L17.5 11"/><path d="M4 20.5h16"/>',
        'upload' => '<path d="M12 20V7"/><path d="m6.5 12.5 5.5-5.5 5.5 5.5"/><path d="M4 20.5h16"/>',
        'close' => '<path d="m5 5 14 14M19 5 5 19"/>',
        'check' => '<path d="m4.5 12.5 5 5 10-11"/>',
        'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.6 2.6L16.5 9"/>',
        'x-circle' => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
        'chevron-left' => '<path d="M15 5.5 8.5 12l6.5 6.5"/>',
        'chevron-right' => '<path d="M9 5.5 15.5 12 9 18.5"/>',
        'chevron-down' => '<path d="m5.5 8.5 6.5 6.5 6.5-6.5"/>',
        'menu' => '<path d="M3.5 6.5h17M3.5 12h17M3.5 17.5h17"/>',
        'list' => '<circle cx="4" cy="6" r="1"/><path d="M8 6h12"/><circle cx="4" cy="12" r="1"/><path d="M8 12h12"/><circle cx="4" cy="18" r="1"/><path d="M8 18h12"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.5 3.8 5.7 3.8 9s-1.3 6.5-3.8 9c-2.5-2.5-3.8-5.7-3.8-9S9.5 5.5 12 3Z"/>',
        'table' => '<rect x="3" y="4" width="18" height="16" rx="1.5"/><path d="M3 9h18M9 4v16M15 4v16M3 14.5h18"/>',
        'code' => '<path d="m8.5 8-4 4 4 4M15.5 8l4 4-4 4M13.5 5.5l-3 13"/>',
        'logout' => '<path d="M9 20.5H6a2 2 0 0 1-2-2v-13a2 2 0 0 1 2-2h3"/><path d="M15.5 16.5 20 12l-4.5-4.5M20 12H8.5"/>',
        'alert-triangle' => '<path d="M12 3.5 2 20.5h20L12 3.5Z"/><path d="M12 10v4.2M12 17.5h.01"/>',
        'alert-circle' => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.2M12 16.5h.01"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.6h.01"/>',
        'file-text' => '<path d="M6.5 2.5h8l4.5 4.5V21a1 1 0 0 1-1 1h-11.5a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1Z"/><path d="M14 2.5V7h4.5M8.5 12h7M8.5 16h7"/>',
        'file-earmark-text' => '<path d="M6.5 2.5h8l4.5 4.5V21a1 1 0 0 1-1 1h-11.5a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1Z"/><path d="M14 2.5V7h4.5M8.5 12h7M8.5 16h7"/>',
        'printer' => '<path d="M6.5 8.5V3h11v5.5"/><rect x="3.5" y="8.5" width="17" height="8" rx="1.5"/><path d="M6.5 15.5H17.5V21h-11v-5.5Z"/>',
        'filter' => '<path d="M3.5 4.5h17L14 13v6l-4 2v-8L3.5 4.5Z"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.75"/><path d="m5 18 5.5-5.5a1.8 1.8 0 0 1 2.5 0L19 18"/>',
        'lock' => '<rect x="4.5" y="10.5" width="15" height="10" rx="2"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/>',
        'play' => '<path d="M7.5 4.8v14.4L19.5 12Z"/>',
        'paperclip' => '<path d="M20 11.5 11.6 20a5.2 5.2 0 0 1-7.4-7.4l9-9a3.5 3.5 0 0 1 4.9 4.9l-8.8 8.8a1.8 1.8 0 0 1-2.5-2.5l8-8"/>',
        'circle' => '<circle cx="12" cy="12" r="8.5"/>',
        'target' => '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r="1"/>',
        'folder' => '<path d="M3.5 7.5a2 2 0 0 1 2-2h3.4l2 2.5h7.6a2 2 0 0 1 2 2v8.5a2 2 0 0 1-2 2H5.5a2 2 0 0 1-2-2Z"/>',
        'mail' => '<rect x="2.5" y="4.5" width="19" height="15" rx="2"/><path d="m3.5 6 8.5 7 8.5-7"/>',
        'phone' => '<path d="M6 3.5h3l1.3 4.5-2.2 1.7a12.5 12.5 0 0 0 5.7 5.7l1.7-2.2 4.5 1.3v3a2 2 0 0 1-2.2 2A17.5 17.5 0 0 1 4 5.7 2 2 0 0 1 6 3.5Z"/>',
        'map-pin' => '<path d="M12 21.5S5 15 5 10a7 7 0 0 1 14 0c0 5-7 11.5-7 11.5Z"/><circle cx="12" cy="10" r="2.5"/>',
        'inbox' => '<path d="M4 12.5h4.2l1.6 2.5h4.4l1.6-2.5H20"/><path d="m5.5 4.5 11 0 3.5 8v6.5a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 2 19V12.5l3.5-8Z"/>',
        'database' => '<ellipse cx="12" cy="5.5" rx="8" ry="3"/><path d="M4 5.5V18c0 1.66 3.6 3 8 3s8-1.34 8-3V5.5"/><path d="M4 12c0 1.66 3.6 3 8 3s8-1.34 8-3"/>',
        'link' => '<path d="M10 14a4 4 0 0 0 5.66 0l3-3a4 4 0 0 0-5.66-5.66l-1.5 1.5"/><path d="M14 10a4 4 0 0 0-5.66 0l-3 3a4 4 0 0 0 5.66 5.66l1.5-1.5"/>',
        'unlink' => '<path d="m3 3 18 18"/><path d="M10 14a4 4 0 0 0 5.66 0l3-3a4 4 0 0 0-1.8-6.6"/><path d="M14 10a4 4 0 0 0-5.66 0l-3 3a4 4 0 0 0 1.8 6.6"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.3l3.5 2"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/><path d="M12 8v4.3l3 1.7"/>',
        'arrow-right-left' => '<path d="M7 4 3 8l4 4"/><path d="M3 8h13"/><path d="M17 20l4-4-4-4"/><path d="M21 16H8"/>',
        'star' => '<path d="m12 3 2.7 5.9 6.3.7-4.7 4.4 1.2 6.3L12 17.2 6.5 20.3l1.2-6.3-4.7-4.4 6.3-.7L12 3Z"/>',
        'home' => '<path d="m3.5 11 8.5-8 8.5 8"/><path d="M5.5 9.5V20a1 1 0 0 0 1 1h11a1 1 0 0 0 1-1V9.5"/><path d="M9.5 21v-6h5v6"/>',
        'arrow-forward' => '<path d="M4.5 12h15M13 5.5 19.5 12 13 18.5"/>',
        // A proper closed 4-point star/twinkle outline, not 8 disconnected
        // radiating lines -- the previous path read as a stuck loading
        // spinner rather than a sparkle, especially animated (found live,
        // flagged directly: "the spinning circle... looks like a stuck
        // loading spinner just sitting there on a page that already
        // loaded"). A closed star silhouette can't be mistaken for a
        // spinner regardless of animation, since a spinner has no
        // continuous outline to begin with.
        'sparkle' => '<path d="M12 2.5 14 9.5 21 12 14 14.5 12 21.5 10 14.5 3 12 10 9.5Z"/>',
        'building' => '<rect x="4" y="3" width="16" height="18" rx="1.5"/><path d="M8 7.5h1.5M8 11h1.5M8 14.5h1.5M14.5 7.5H16M14.5 11H16M14.5 14.5H16M10 21v-4h4v4"/>',
        'trending-up' => '<path d="M3 17 9 11 13 15 21 7"/><path d="M15 7h6v6"/>',
        // Semantically correct additions (previously missing, causing empty SVG)
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'bell-off' => '<path d="m8.56 2.9A6 6 0 0 1 18 8c0 4.33 1.56 6.58 2.56 7.57"/><path d="M6.73 6.73C6.26 7.41 6 8.18 6 9c0 7-3 9-3 9h14M13.73 21a2 2 0 0 1-3.46 0M1 1l22 22"/>',
        'unlock' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/>',
        'heart' => '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78Z"/>',
        'heart-pulse' => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/><path d="M3.22 12H9.5l1.5-3 2 4.5 1.5-2.5H21"/>',
        'user-x' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="17" y1="8" x2="23" y2="14"/><line x1="23" y1="8" x2="17" y2="14"/>',
        'user-check' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><polyline points="16 11 18 13 22 9"/>',
        'refresh' => '<path d="M21 2v6h-6"/><path d="M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M3 22v-6h6"/><path d="M21 12a9 9 0 0 1-15 6.7L3 16"/>',
        'external-link' => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/>',
        'tag' => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
        'award' => '<circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/>',
        'clipboard-check' => '<rect x="5.5" y="4" width="13" height="17" rx="2"/><path d="M9 4V3a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v1"/><path d="m9 12 2 2 4-4"/>',
        'percent' => '<line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
        'bar-chart' => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/><line x1="2" y1="20" x2="22" y2="20"/>',
        'pie-chart' => '<path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/>',
        'flag' => '<path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/>',
        'copy' => '<rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4.5 21c0-4.2 3.35-7 7.5-7s7.5 2.8 7.5 7"/>',
        'plus-circle' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
        'info-circle' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.6h.01"/>',
        'x' => '<path d="m5 5 14 14M19 5 5 19"/>',
        'shield' => '<path d="M12 2.5 4.5 5.5v6c0 5 3.2 8.4 7.5 10 4.3-1.6 7.5-5 7.5-10v-6L12 2.5Z"/>',
        'shield-alert' => '<path d="M12 2.5 4.5 5.5v6c0 5 3.2 8.4 7.5 10 4.3-1.6 7.5-5 7.5-10v-6L12 2.5Z"/><path d="M12 8v4.5M12 16h.01"/>',
        // Universal Platform additions
        'wallet' => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'bus' => '<path d="M4 6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6Z"/><path d="M4 11h16M8 4v7M16 4v7M6 18v2M18 18v2M8 15h.01M16 15h.01"/>',
        'book-open' => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
        'briefcase' => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/><path d="M12 12v.01M2 12h20"/>',
        'puzzle' => '<path d="M19 14v1a2 2 0 0 1-2 2h-1a2 2 0 0 0-2 2v1a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-1a2 2 0 0 0-2-2H6a2 2 0 0 1-2-2v-1a2 2 0 0 0-2-2H1a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h1a2 2 0 0 0 2-2V3a2 2 0 0 1 2-2h1a2 2 0 0 1 2 2v1a2 2 0 0 0 2 2h1a2 2 0 0 1 2-2h1a2 2 0 0 1 2 2v1a2 2 0 0 0 2 2h1a2 2 0 0 1 2 2v1a2 2 0 0 0 2 2h1a2 2 0 0 1 2 2z"/>',
        'users-group' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'chalkboard-teacher' => '<path d="M2 3h20v14H2z"/><path d="M8 21h8M12 17v4M6 8h4M6 12h2"/>',
    ];

    if (!isset($paths[$name])) {
        return '';
    }
    $cls = 'n-icon' . ($class !== '' ? ' ' . $class : '');
    return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
        . 'stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . $paths[$name] . '</svg>';
}

/**
 * A teacher attention status as reader-facing text.
 *
 * The status codes are stable API values; the label is always translated, so
 * "needs_attention" never reaches a teacher's screen as an underscore string.
 */
function teacherStatusLabel(string $status): string
{
    $key = 'teacher.status_' . $status;

    return __($key) === $key ? $status : __($key);
}

/** A Bootstrap text/badge tone for an attention status. */
function teacherStatusTone(string $status): string
{
    return match ($status) {
        'needs_attention' => 'danger',
        'monitor' => 'warning',
        'improving' => 'info',
        'excellent' => 'success',
        default => 'secondary',
    };
}

/**
 * The evidence sentence behind one attention signal.
 *
 * Every number in the sentence came from the database row that produced the
 * signal; the translation only arranges the words, so a teacher can always
 * check the claim against the record.
 *
 * @param array<string,mixed> $reason
 */
function teacherReasonText(array $reason): string
{
    $params = (array) ($reason['params'] ?? []);

    return match ((string) ($reason['code'] ?? '')) {
        'reason_low_recent' => __('teacher.reason_low_recent', [
            'avg' => $params['avg'] ?? '—',
            'count' => $params['count'] ?? 0,
            'floor' => $params['floor'] ?? '—',
        ]),
        'reason_below_target' => __('teacher.reason_below_target', [
            'avg' => $params['avg'] ?? '—',
            'target' => $params['target'] ?? '—',
        ]),
        'reason_declining' => __('teacher.reason_declining', [
            'change' => $params['change'] ?? '—',
            'recent' => $params['recent'] ?? '—',
            'previous' => $params['previous'] ?? '—',
        ]),
        'reason_soft_decline' => __('teacher.reason_soft_decline', ['change' => $params['change'] ?? '—']),
        'reason_subject_low' => __('teacher.reason_subject_low', [
            'subject' => $params['subject'] ?? '—',
            'avg' => $params['avg'] ?? '—',
        ]),
        'reason_attendance' => __('teacher.reason_attendance', [
            'rate' => $params['rate'] ?? '—',
            'absent' => $params['absent'] ?? 0,
            'floor' => $params['floor'] ?? '—',
        ]),
        'reason_attendance_soft' => __('teacher.reason_attendance_soft', ['rate' => $params['rate'] ?? '—']),
        'reason_missing_work' => __('teacher.reason_missing_work', ['count' => $params['count'] ?? 0]),
        'reason_missing_work_soft' => __('teacher.reason_missing_work_soft', ['count' => $params['count'] ?? 0]),
        'reason_improving' => __('teacher.reason_improving', [
            'change' => $params['change'] ?? '—',
            'avg' => $params['avg'] ?? '—',
        ]),
        'reason_excellent' => __('teacher.reason_excellent', ['avg' => $params['avg'] ?? '—']),
        default => '',
    };
}

/** A practical next step for one suggested action key. */
function teacherActionText(string $action): string
{
    $key = 'teacher.' . $action;

    return __($key) === $key ? '' : __($key);
}