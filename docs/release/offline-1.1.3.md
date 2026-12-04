# Offline Windows package — 1.1.3 (built 2026-12-04)

Built from merged `master` at **`c1b7082`** — the same tree running on Railway
production (`7283696e`) — so the offline and online editions carry identical
application code, including batch account onboarding.

| Item | Value |
|---|---|
| Source commit | `c1b7082` (merge of PR #16) |
| Version | 1.1.3 |
| File | `dist/Hadaba-Al-Ahram-School-Setup-1.1.3.exe` |
| Size | **122,060,666 bytes** (116.4 MB) |
| SHA-256 | **`bd3b75550664734626f20b84f946d65223e6c564e50074b1b580b7fd09010c9a`** |
| Build | `packaging/build.ps1` (staged app + XAMPP Apache/PHP/MariaDB + Inno Setup 6) |
| Build log | `storage/tmp/installer-build-113.log` — `Linted 694 files, 0 errors.`, `=== Build complete ===` |
| Superseded | `…-1.1.2-SUPERSEDED-32261da.exe` (122,066,789 bytes, `c270d8e1…`) |

## Contents verified in the staged tree

| Check | Result |
|---|---|
| `app/services/BulkAccountProvisioningService.php` | present |
| `app/controllers/BulkOnboardingController.php` | present |
| `views/users/onboarding.php` | present |
| `/users/onboarding` routes in `public/index.php` | 2 (GET + POST) |
| `database/migrations/119_*` and `migrations-pg/119_*` | present (unchanged by this release) |
| Bundled `config/config.php` | absent — created by the installer |
| `storage/preview` or fixture data | absent |
| Visual-database fixture password (`Ci-Only…`) | absent from the staged tree |

`tests/` is not shipped in the package, by design.

## Gate 1

**Still open.** No isolated, disconnected Windows host was available in this
session. The package must be installed and exercised on a clean machine
(prerequisites, database creation, migrations, setup, activation, sign-in,
onboarding, backup/restore, restart, disconnected operation) before offline
acceptance is claimed.
