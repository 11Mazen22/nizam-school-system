# Mobile release runbook — Nizam for Android

**Status (2026-12-05):** the Flutter app in `mobile/` is implemented and its
test suite is green on this machine (`flutter analyze` clean, `flutter test`
65 unit/widget tests plus 2 live contract tests against the local dev
server — 67 total). Everything below that needs an institutional credential — the upload
keystore, a Play Console account, Firebase/FCM keys — is **prepared, not
executed**. No Play upload, listing, or publication has happened. This page is
the exact procedure so the release can be completed the moment those
credentials exist.

Two build-environment facts are baked into the Android project: notifications
need core-library desugaring (`isCoreLibraryDesugaringEnabled` +
`desugar_jdk_libs`), and when the pub cache and the checkout sit on different
Windows drives Kotlin's incremental cache cannot relativize plugin sources
across drive roots — `kotlin.incremental=false` in
`mobile/android/gradle.properties` makes those builds correct (slower, full
recompiles). Both are build settings only; they do not change app behaviour.

Companion pages: `docs/deployment-railway.md` (the server the app talks to),
`docs/privacy-pdpl-mapping.md` (the data inventory the Data Safety form mirrors),
`docs/gateway-architecture.md` (the LAN installation the same app can sync with).

## 1. What ships

| Item | Value | Where |
|---|---|---|
| Application id | `school.nizam.app` | `mobile/android/app/build.gradle.kts` |
| Target / compile SDK | 36 (Android 16) | same |
| Minimum SDK | 24 (Android 7.0) | same |
| Version | 1.0.0+1 | `mobile/pubspec.yaml` |
| Framework | Flutter 3.41 / Dart 3.11 — native rendering, no WebView | `mobile/` |
| Locales | Arabic + English, in-app switch (system default) | `mobile/lib/l10n/` |
| Transport | HTTPS only in release; cleartext allowed in debug/profile manifests only | `mobile/android/app/src/*/AndroidManifest.xml` |

The app never judges permissions itself: the server issues a 7-day lease and
re-judges every pushed operation against *current* permissions. Queued offline
work is displayed as queued, never as officially recorded.

## 2. Upload key and signed AAB (blocked: keystore must be created)

Play App Signing holds the app signing key; the institution holds only an
**upload key**. Generate it once on the build machine, outside the repository:

```sh
keytool -genkeypair -v -keystore nizam-upload.jks -alias nizam-upload \
  -keyalg RSA -keysize 4096 -validity 10000
```

Create `mobile/android/key.properties` (git-ignored, never committed):

```properties
storeFile=C:/secure/nizam-upload.jks
storePassword=...
keyAlias=nizam-upload
keyPassword=...
```

`build.gradle.kts` picks this file up automatically; without it, release builds
fall back to debug signing **for local verification only** — such an AAB must
never be uploaded.

```sh
cd mobile
flutter build appbundle --release \
  --dart-define=NIZAM_API=https://<school-domain>
# artifact: build/app/outputs/bundle/release/app-release.aab
```

Store the keystore and its passwords in the institution's secret vault
alongside the Railway credentials; losing the upload key means a Play support
reset, and it is deliberately not in this repository or its history.

## 3. Play Console listing (blocked: Play account)

Bilingual listing draft (Arabic is the primary store language):

- **App name (EN):** Nizam — School Platform
- **App name (AR):** نظام — المنصة المدرسية
- **Short (EN):** One school app: classes, attendance, homework, grades and
  announcements — online and offline.
- **Short (AR):** تطبيق مدرسي واحد: الصفوف والحضور والواجبات والدرجات
  والإعلانات — متصل وغير متصل.
- **Full description** should state the three honest offline levels (read
  cache, queued writes pending server acceptance, full LAN gateway) and that
  final grades, finance and role changes are online-only.
- **Category:** Education. **Content rating:** Everyone (no user-generated
  public content; announcements are school-authored).
- **Privacy policy URL:** required before submission; publish
  `docs/privacy-pdpl-mapping.md` content at a public HTTPS URL on the school
  domain (the server already serves static pages).

Screenshots: capture from the emulator/real device runs recorded in the test
matrix — do not fabricate UI mockups.

## 4. Data Safety form (answers derived from the implemented code)

| Question | Answer | Evidence |
|---|---|---|
| Data collected | Account info (username, full name), app activity (attendance/grades the member is entitled to), device identifiers (a random device UUID, not hardware IDs) | `SyncDeviceService`, `MobileApiController` |
| Data shared with third parties | None | no analytics/ads SDKs in `mobile/pubspec.yaml` |
| Encryption in transit | Yes — HTTPS in release | release manifest has no cleartext flag |
| Local credential storage | Android Keystore-backed encrypted storage; bearer token never in the SQLite database | `mobile/lib/src/core/session.dart` |
| Server credential storage | Device tokens stored as SHA-256 digests only | migration `121_sync_engine.sql` |
| Deletion | Sign-out revokes the device server-side and wipes all local school data; account deletion is handled by the school admin | `AuthRepository.logout`, `NizamDb.wipe` |
| Background location / contacts / SMS | Not requested | `AndroidManifest.xml` permissions: INTERNET, ACCESS_NETWORK_STATE, POST_NOTIFICATIONS only |

## 5. Reviewer access (blocked: staging deployment + demo account)

Google reviewers must reach a working server. Procedure:

1. Deploy the current release to the staging Railway service
   (`docs/deployment-railway.md`), with migrations applied.
2. Create a **synthetic** demo school/member through the normal admin UI —
   never reuse real learner or guardian records, and never invent placements
   for the 16 unplaced learners.
3. The demo member must have: a known password, no MFA (or provide the TOTP
   secret in the review notes), `must_change_password = false`, and an
   activated account.
4. Put the credentials, the server URL (pre-filled via `NIZAM_API` in the
   review build), and a short scripted tour (sign in → workspace → queue
   attendance offline → sync) in the Play review notes.

## 6. FCM push (blocked: Firebase project credentials)

Implemented today: in-app notification center (server-backed), local
notifications for sync conflicts/rejections, and a 15-minute workmanager
background sync. FCM is the prepared next step, not a shipped feature:

1. Create the Firebase project, add the Android app `school.nizam.app`,
   download `google-services.json` into `mobile/android/app/` (contains no
   secret keys, but keep it out of public mirrors by policy).
2. Add `firebase_core` + `firebase_messaging`, the Gradle Google-services
   plugin, and a messaging service that stores the FCM token via a new
   `POST /api/v1/devices/push-token` endpoint (to be added server-side).
3. Server: send via FCM HTTP v1 with a service-account key held in Railway
   secrets; notification payloads must carry no learner data — only a title
   and a deep link, since push content transits Google.
4. Until then the app is fully functional without Play services (important
   for AOSP devices and the LAN gateway scenario).

## 7. Pre-upload checklist

- [x] `flutter analyze lib test` clean, `flutter test` green (2026-12-05, 67/67 + 2 live)
- [x] Debug APK builds (command in `mobile/README.md`; artifact
      `build/app/outputs/flutter-apk/app-debug.apk`, 190,695,975 bytes,
      SHA-256 `b8cfb75f360f4f057686ba69aed81b13f75d3a198971f141aa30555292d72077`;
      debug-signed — **not** a Play artifact)
- [ ] Emulator/real-device pass of the test matrix (`docs/` test matrix page)
- [ ] Release AAB signed with the upload key, `NIZAM_API` pointing at HTTPS
- [ ] `versionName`/`versionCode` bumped per release in `pubspec.yaml`
- [ ] Privacy policy published; Data Safety form matches section 4
- [ ] Reviewer demo account verified against staging
- [ ] Keystore + passwords in the institutional vault, absent from git history