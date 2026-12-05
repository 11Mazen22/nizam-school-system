# Flutter Mission Center — implementation record (2026-12-05)

**Scope:** the mobile gap left by the web Mission Center work: the Flutter
Android app had authentication, workspace, attendance, notifications, sync and
security, but **no Mission Center and no missions API**. This pass closes that
one gap with the authoritative backend and runs the mobile gates. No schema
change, no migration, no deployment, no production access.

## 1. Why an API (and why not a second engine)

The mobile client must show the same missions the web shows. A mobile-only
generator would immediately drift from the school's records and priorities, so
the app reads the **same** `MissionService` through a bearer-authenticated
endpoint. No mission logic exists in Dart.

`MissionService::forUser()` now accepts an explicit permission list. Web
callers keep the session behaviour; the mobile API passes the account's grants
from `UserRepository::permissionCodesFor()`, so a bearer request never depends
on a PHP session it does not have. Every generator remains gated by the
permission its web destination enforces.

## 2. Backend

| File | Change |
|---|---|
| `app/services/MissionService.php` | `forUser(..., ?array $permissions)`, one `can()` gate, per-request reset in `finally` |
| `app/controllers/MobileApiController.php` | `GET /api/v1/missions[?locale=ar\|en]` — same projection, `no-store`, device bearer auth |
| `public/index.php` | route with `DeviceAuthMiddleware` + academic-year context |

Response contract (identical mission objects to the web):

```json
{"ok":true,"missions":[…],"summary":{"open":1,"overdue":0,"high":1,"upcoming":0,"partial":0},
 "by_role":{"administrator":1},"failed":[],"partial":false,
 "year":{"id":1,"label":"2026/2027"}}
```

Locale is resolved by the backend at projection time (`?locale=`), because
mission titles embed record data. The client sends the language the interface
is actually showing.

## 3. Flutter

| File | Change |
|---|---|
| `mobile/lib/src/data/models.dart` | `MissionItem`, `MissionSummary`, `MissionCollection` (sections and contract) |
| `mobile/lib/src/data/repositories.dart` | `missions({locale})` with language-keyed offline cache (`missions:<locale>`) |
| `mobile/lib/src/features/missions/missions_page.dart` | Mission Center: summary, overdue / due-soon / other sections, priority and due chips, details sheet, partial-failure banner, offline banner, empty and error states, pull-to-refresh |
| `mobile/lib/src/core/router.dart` | `/missions` shell branch |
| `mobile/lib/src/features/shell/home_shell.dart` | Missions destination (5-tab bar) |
| `mobile/lib/l10n/app_en.arb`, `app_ar.arb` | Full bilingual mission namespace, regenerated |

Design behaviour:

- **No fabricated data**: every field comes from the API; the app does not
  recompute priority, deadlines or counts.
- **Offline honesty**: a cached projection is labelled with its timestamp. A
  failed refresh never looks current, and the cache is per language.
- **Partial failure**: the backend's `partial`/`failed` flags surface as a
  warning; the app never turns a failed source into "nothing needs you".
- **Honest destinations**: only Attendance has a native workflow today, so an
  attendance mission opens `/attendance`; other missions state that the task is
  completed in the web portal instead of pushing an unrelated screen.
- **Bilingual**: RTL/LTR from the framework locale; Arabic strings are
  first-class, not a translation layer.

## 4. Verification (run in this tree)

| Check | Result |
|---|---|
| `flutter analyze lib test` | **No issues found** |
| `flutter test` | **52/52 passed** (47 existing + 5 mission tests) |
| `flutter test --tags integration` (live PHP server) | **2/2 passed**, now including login → me → workspace → **missions** → notifications → security → devices → sync → logout |
| Anonymous `GET /api/v1/missions` | **401** |
| Live token request, English | `ok:true`, `summary.open=1`, `recovery:queue` (critical), `/recovery-queue` |
| Same request, Arabic | `طلبات استعادة بانتظار المراجعة: 1` |
| `php tests/missions.php` | **118/118** |
| `php tests/route-integrity.php` | **7/7** |
| `php tests/architecture-contract.php` | **16/16** |
| `php tests/access-matrix.php` | **14/14** |
| `php tests/docs-consistency.php` | **26/26** (after `--write`) |
| `php tests/http/run.php` (full pipeline) | **2243/2243, 0 failed, 0 skipped** |
| `php tests/security-sweep.php` | **23/23** |

The live English/Arabic pair used a disposable recovery-request fixture in the
dev database, removed immediately afterwards.

Mission widget tests cover: authoritative list with sections; details sheet and
its honest web-only notice; offline cached projection labelled as cached;
genuine empty state; contract parsing (sections, priority, entity).

## 5. Release artifact

A release APK/AAB is produced by
`flutter build apk --release` / `flutter build appbundle --release`.

**Signing:** `mobile/android/app/build.gradle.kts` uses the real upload key only
when `android/key.properties` exists (gitignored); otherwise it falls back to
debug keys so local builds work. On this machine no upload keystore exists, so
the artifact is a **release-mode build signed with debug keys — not a Play
upload artifact**. Creating or supplying the authorised keystore remains an
external dependency and is not fabricated here.

Measured build:

| Artifact | Size | SHA-256 | Signer |
|---|---|---|---|
| `mobile/build/app/outputs/flutter-apk/app-release.apk` | 44,391,520 bytes (42.3 MB) | `4a5b68278e98174d2725edeecf41f0a68c333ccc3b7652577a37bb6c0eb3a348` | `CN=Android Debug` (SHA-256 `4f48fc48e6c6c656c6f6eba9f9e15d32d969298d358b537cf4cf25375889f9cc`) |
| `mobile/build/app/outputs/bundle/release/app-release.aab` | 42,457,068 bytes (40.5 MB) | `70b3109205acee77c6db8c473741eff3d735cbc426bccd67cfa62eb08f210b43` | same debug key |

`apksigner verify --print-certs` confirms the debug certificate, so the
artifact is installable for device acceptance but **cannot** be uploaded to
Google Play as-is.

## 6. Feature matrix for the mobile Mission Center

| Capability | Web | PWA | Flutter | Offline/local |
|---|---|---|---|---|
| Mission list, sections, counts | COMPLETE | COMPLETE | COMPLETE | COMPLETE (cached, labelled) |
| Priority / deadline / status | COMPLETE | COMPLETE | COMPLETE | COMPLETE |
| Details and action | COMPLETE | COMPLETE | PARTIAL (attendance opens natively; other workflows state they continue on web) | PARTIAL |
| Completion updates | COMPLETE | COMPLETE | COMPLETE (refresh + sync) | PARTIAL (next online refresh) |
| Partial-source warning | COMPLETE | COMPLETE | COMPLETE | COMPLETE |
| Bilingual AR/EN | COMPLETE | COMPLETE | COMPLETE | COMPLETE |

## 7. Not done in this pass

- No browser or emulator screenshot review of the Flutter page: the Flutter
  SDK has no configured device/emulator here, and the widget tests exercise the
  layout, not a real screen.
- No signed Play artifact (keystore absent), no Play upload, no FCM end-to-end
  test.
- Native mobile workflows for homework review, admissions, recovery queues and
  finance are not implemented; those missions honestly point to the web portal.
- Staging/production untouched.
