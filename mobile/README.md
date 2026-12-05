# Nizam mobile (Flutter)

The native Android app for the Nizam school platform. Flutter + Dart only —
no WebView, no duplicated backend: every rule (permissions, leases, conflict
resolution) is judged by the PHP server; the app replicates only what the
member is allowed to see and queues work honestly until the server accepts it.

## Architecture

- `lib/src/core/` — API client (Dio, bearer device token), session (Keystore-backed
  secure storage), theme, router (GoRouter), Riverpod providers, error mapping.
- `lib/src/data/` — typed API models, Drift/SQLite local database (replicated
  entities, idempotent outbox, cursor), the sync engine, repositories with
  offline read caches.
- `lib/src/features/` — feature-first MVVM pages: auth/activation, role
  workspaces (student / teacher / guardian / staff), notifications, sync center
  with conflict resolution, security center (recovery codes, password change,
  devices), offline attendance, settings (server URL, AR/EN/system language).
- `lib/l10n/` — ARB translations (English + Arabic); `flutter gen-l10n`
  regenerates `lib/l10n/generated/`.
- Background sync: workmanager periodic task (15 min) runs the same sync engine
  headless; flutter_local_notifications surfaces conflicts/rejections.

## Develop

```sh
flutter pub get
dart run build_runner build --delete-conflicting-outputs   # Drift codegen
flutter gen-l10n
flutter analyze lib test   # scope to sources; the Android build tree is not Dart
flutter test          # unit + widget + live-server contract tests
```

The live contract tests (`test/integration_server_test.dart`) talk to the local
dev server at `http://127.0.0.1:8093` and skip themselves when it is down.

Run against the dev server (the Android emulator reaches the host at 10.0.2.2):

```sh
flutter run --dart-define=NIZAM_API=http://10.0.2.2:8093
```

The server address can also be changed in-app under Settings. Release builds
must point at the school's HTTPS domain; cleartext HTTP is enabled only in
debug/profile manifests.

## Build

```sh
flutter build apk --debug
flutter build appbundle --release   # requires android/key.properties (upload key)
```

Two Android build settings are required on this kind of machine and are
committed: notifications desugar `java.time` (`isCoreLibraryDesugaringEnabled`
+ `desugar_jdk_libs`), and Kotlin incremental compilation is off
(`kotlin.incremental=false` in `android/gradle.properties`) because the pub
cache and this checkout live on different Windows drives, which crashes
Kotlin's incremental cache. Builds are correct, just fully recompiled.

### Installing on a physical phone

The debug APK is `build/app/outputs/flutter-apk/app-debug.apk`. The phone and
the PC must share a network, and the dev server must listen on all interfaces
(`php -S 0.0.0.0:8093 -t public public/index.php`). On first launch, open
Settings on the sign-in screen and set the server to
`http://<PC-LAN-IP>:8093` (e.g. `http://192.168.1.7:8093`), then sign in. If
the PC's address changes, update it there; a release build bakes the school's
HTTPS domain in via `--dart-define=NIZAM_API=...` instead.

Signing material is never committed: `android/key.properties` and `*.jks` are
git-ignored. See `docs/mobile-release.md` in the repository root for the Play
release procedure.