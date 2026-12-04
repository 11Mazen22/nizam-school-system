# Offline Windows package — 1.1.2 (built 2026-12-04)

> **Superseded by 1.1.3** (`docs/release/offline-1.1.3.md`), built from
> `c1b7082` after batch onboarding shipped. This build is kept as history and
> preserved as `…-1.1.2-SUPERSEDED-32261da.exe`.

Built from merged `master` at **`32261da`** — the same tree that runs on
Railway production (`7a09125b`) — so the offline edition and the online edition
carry identical application code.

| Item | Value |
|---|---|
| Source commit | `32261da` (merge of PR #15) |
| Version | 1.1.2 (`packaging/installer.iss`, bumped from 1.1.1) |
| File | `dist/Hadaba-Al-Ahram-School-Setup-1.1.2.exe` |
| Size | **122,066,789 bytes** (116.4 MB) |
| SHA-256 | **`c270d8e12462f2282a1bb5dd2e0f48fc8a3bf3dacb108ebf82ae18b01fcda7ff`** |
| Build | `powershell.exe -NoProfile -ExecutionPolicy Bypass -File packaging/build.ps1` (staged app + XAMPP Apache/PHP/MariaDB runtime + Inno Setup 6) |
| Build log | `storage/tmp/installer-build-112.log` — `=== Build complete ===`, no errors |

## Contents verified in the staged tree that the installer packs

| Check | Result |
|---|---|
| `database/migrations/119_account_recovery_requests.sql` | present |
| `database/migrations-pg/119_account_recovery_requests.sql` | present |
| `database/migrations-pg/manifest.json` | includes 119 |
| `app/Services/RecoveryRequestService.php` | present |
| `app/controllers/RecoveryRequestController.php` | present |
| `views/recovery/request.php`, `views/recovery/queue.php`, `card-ready.php` | present |
| `/recover/request` and `/recovery-queue` routes in `public/index.php` | 6 references (route, guards, redirects) |
| Sidebar entry in `app/helpers/functions.php` | present (`users.manage`) |
| Application config file | **absent** — the installer creates it, so no build-time secret or database credential is packaged |
| `storage/` | only empty runtime directories (`logs`, `sessions`, `tmp`, `uploads`); no `storage/preview`, no fixture data |
| Fixture password from the visual database (`Ci-Only…`) | not present anywhere in the staged tree |

## Historical packages (kept, clearly labelled)

| File | Bytes | Source |
|---|---|---|
| `Hadaba-Al-Ahram-School-Setup-1.1.1-SUPERSEDED-DO-NOT-DISTRIBUTE-0bb7e77.exe` | 121,928,528 | `0bb7e77` (previous production merge) |
| `Hadaba-Al-Ahram-School-Setup-1.1.1-SUPERSEDED-DO-NOT-DISTRIBUTE-ee00d71.exe` | 122,047,580 | `ee00d71` |
| `Hadaba-Al-Ahram-School-Setup-1.1.0-SUPERSEDED-DO-NOT-DISTRIBUTE.exe` | — | earlier 1.1.0 build |

## Gate 1 status

**Still open.** The package has been built and inspected structurally, but this
session had no isolated, disconnected Windows host (no VM, and installing on the
school's live machine would disturb the running HadabaApache/HadabaMariaDB
service the school uses). A clean-host run must still verify: integrity check,
prerequisite checks, install, Apache/PHP/MariaDB start, database creation,
migrations (including 119), initial setup, activation, login, role navigation,
student and teacher operations, recovery request and officer queue, backup,
restore, service restart and disconnected operation.

Structural inspection is not acceptance and is not reported as such.
