# NIZAM UNIVERSAL SCHOOL PLATFORM -- MODULE REGISTRY & DEPENDENCIES
**Product:** Nizam Universal School Platform  
**System:** Module Manager & Feature Registry Architecture  
**Document Version:** 1.1.0 (2026-12-03)

> **Implementation correction.** The catalog is global, but activation is now
> **per school** through `school_modules (school_id, module_key, is_enabled)`.
> `ModuleManager::isEnabled()` resolves the active school from
> `TenantContext`; `ModuleManager::forSchool($id)` is the platform-console
> override. The actual dependency map lives in `ModuleManager::DEPENDENCIES`
> and now also includes `analytics` and `health_records`. The service is
> request-scoped (a static per-school cache), not a singleton, and it does not
> expose `canEnable()` or `getActiveNavItems()`; navigation is filtered where
> it is built. When a school has no row for a module, the catalog default
> applies.

---

## 1. Architectural Principles

Nizam enforces **Modular School Operations**:
1. **No Bloat:** Schools activate only the operational modules they genuinely need.
2. **Safe Deactivation:** Disabling a module immediately removes its navigation links, denies its web routes, and hides its dashboard widgets while strictly preserving underlying database tables and records.
3. **Dependency Integrity:** A module cannot be enabled if its prerequisites are missing or disabled.
4. **No Fake Modules:** Every registered module possesses full MVC implementations (routes, controller, service, repository, views, and translations).

---

## 2. Universal Module Catalog

| Module Key | Category | Core? | Dependencies | Default State | Description |
|---|---|---|---|---|---|
| `core` | Foundation | Yes | None | Enabled | Institution identity, settings, academic years, roles, permissions, audit logs. |
| `people` | SIS | Yes | `core` | Enabled | Student directory, guardian relationships, teacher directory, user management. |
| `academics` | SIS | Yes | `core`, `people` | Enabled | Educational stages, grade levels, classes, subjects, teacher assignments, timetables. |
| `attendance` | Operations | Yes | `academics` | Enabled | Daily & period attendance, attendance codes, absence tracking, notifications. |
| `exams` | Assessment | Yes | `academics` | Enabled | Exam sessions, grading scales, score recording, rankings, report cards. |
| `welfare` | Wellbeing | Yes | `people` | Enabled | Student discipline records, rewards, medical/health records with restricted access. |
| `reports` | Intelligence | Yes | `core` | Enabled | Central reporting center, data exports, school intelligence dashboard. |
| `admissions` | Admissions | No | `people`, `academics` | Enabled | Inquiry management, applications pipeline, entrance assessment, enrollment conversion. |
| `finance` | ERP | No | `people`, `academics` | Optional | Fee categories, fee structures, student invoices, receipts, payment recording. |
| `hr` | ERP | No | `people` | Optional | Staff departments, designations, leave management, staff directory. |
| `transport` | Operations | No | `people` | Optional | Bus routes, vehicle fleet, drivers, student transport allocations. |
| `library` | Operations | No | `people` | Optional | Book catalog, ISBN management, borrowing/return checkout, overdue fine tracking. |
| `communication` | Community | Yes | `core`, `people` | Enabled | School circulars, targeted announcements, notice boards. |

---

## 3. Module Dependency Graph

```mermaid
graph TD
    CORE["core (Institution, Settings, Security)"]
    PEOPLE["people (Students, Guardians, Teachers)"]
    ACAD["academics (Stages, Grades, Classes, Subjects)"]
    ATT["attendance (Daily / Period Attendance)"]
    EXAMS["exams (Assessments, Grading Scales)"]
    WELFARE["welfare (Health & Discipline)"]
    REPORTS["reports (Analytics & Data Quality)"]
    COMM["communication (Announcements)"]
    
    ADM["admissions (Inquiries & Pipeline)"]
    FIN["finance (Billing, Invoices, Fees)"]
    HR["hr (Departments, Leave Tracking)"]
    TRANS["transport (Routes, Vehicles, Bus Lists)"]
    LIB["library (Catalog, Lending)"]

    CORE --> PEOPLE
    CORE --> COMM
    CORE --> REPORTS
    PEOPLE --> ACAD
    PEOPLE --> WELFARE
    PEOPLE --> HR
    PEOPLE --> TRANS
    PEOPLE --> LIB
    ACAD --> ATT
    ACAD --> EXAMS
    ACAD --> ADM
    PEOPLE --> ADM
    ACAD --> FIN
    PEOPLE --> FIN
```

---

## 4. Module Registry Service Design (`App\Services\ModuleManager`)

The `ModuleManager` is a singleton service that queries the `installed_modules` table and provides fast, cached lookups during request lifecycle:

```php
namespace App\Services;

final class ModuleManager
{
    /** The school whose entitlements this instance reads (platform override). */
    public static function forSchool(int $schoolId): self;

    /** Returns true if the active school may use the module. */
    public function isEnabled(string $moduleKey): bool;

    /** All catalog modules with this school's effective activation state. */
    public function all(): array;

    /** Enable/disable with core and dependency guards; returns success/error. */
    public function setEnabled(string $moduleKey, bool $enabled): array;

    /** Modules that declare $moduleKey as a prerequisite and are enabled. */
    public function activeDependents(string $moduleKey): array;

    /** Prerequisites for a module, for UI display. */
    public function dependenciesFor(string $moduleKey): array;

    /** Clear the per-request cache after a toggle (tests and console). */
    public static function resetCache(): void;
}
```

---

## 5. Route Protection & Enforcement Strategy

When a user attempts to access a route belonging to a disabled module:
1. `ModuleGateMiddleware::requiresModule('finance')` checks `ModuleManager::isEnabled('finance')`.
2. If disabled, the middleware terminates the request:
   - For web GET requests: redirects to `/dashboard` with a localized flash warning: `"The requested module (:module) is not activated for this school."`
   - For API / POST requests: returns HTTP 403 Forbidden with `{ "error": "MODULE_DISABLED", "module": "finance" }`.
3. The application layout dynamically excludes disabled modules from the sidebar, preventing dead links.
