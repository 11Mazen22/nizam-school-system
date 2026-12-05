import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/db.dart';
import '../data/models.dart';
import '../data/repositories.dart';
import '../data/sync_engine.dart';
import 'api_client.dart';
import 'session.dart';

/// Overridden in main() (and in tests) with the loaded instances.
final sessionStoreProvider = Provider<SessionStore>(
  (ref) => throw StateError('sessionStoreProvider must be overridden'),
);
final dbProvider = Provider<NizamDb>(
  (ref) => throw StateError('dbProvider must be overridden'),
);

class SessionSnapshot {
  const SessionSnapshot({this.user, this.lease, this.expired = false});

  final AccountUser? user;
  final Lease? lease;
  final bool expired;

  bool get signedIn => user != null;
}

class SessionController extends Notifier<SessionSnapshot> {
  @override
  SessionSnapshot build() {
    final store = ref.watch(sessionStoreProvider);
    return SessionSnapshot(user: store.user, lease: store.lease);
  }

  void refresh() {
    final store = ref.read(sessionStoreProvider);
    state = SessionSnapshot(user: store.user, lease: store.lease);
  }

  void signedIn() => refresh();

  void rotated() => refresh();

  void expired() {
    state = SessionSnapshot(user: state.user, lease: state.lease, expired: true);
  }

  Future<void> signOut() async {
    final auth = ref.read(authRepositoryProvider);
    final db = ref.read(dbProvider);
    await auth.logout(db);
    state = const SessionSnapshot();
  }
}

final sessionControllerProvider =
    NotifierProvider<SessionController, SessionSnapshot>(SessionController.new);

final apiProvider = Provider<ApiTransport>((ref) {
  final session = ref.watch(sessionStoreProvider);
  return DioApiClient(
    baseUrl: () async => session.baseUrl,
    token: () async => session.token,
    onUnauthorized: () => ref.read(sessionControllerProvider.notifier).expired(),
  );
});

final authRepositoryProvider = Provider<AuthRepository>(
  (ref) => AuthRepository(ref.watch(apiProvider), ref.watch(sessionStoreProvider)),
);

final mobileRepositoryProvider = Provider<MobileRepository>(
  (ref) => MobileRepository(ref.watch(apiProvider), ref.watch(dbProvider)),
);

final syncEngineProvider = Provider<SyncEngine>((ref) {
  final engine = SyncEngine(
    db: ref.watch(dbProvider),
    api: ref.watch(apiProvider),
    session: ref.watch(sessionStoreProvider),
  );
  ref.onDispose(engine.dispose);
  return engine;
});

final meProvider = FutureProvider<MeData>((ref) async {
  final session = ref.watch(sessionControllerProvider);
  if (!session.signedIn) throw StateError('signed_out');
  return ref.watch(mobileRepositoryProvider).me();
});

/// Locale override: null follows the device. Persisted in the session store.
class LocaleController extends Notifier<Locale?> {
  @override
  Locale? build() {
    final code = ref.watch(sessionStoreProvider).locale;
    return (code == null || code.isEmpty) ? null : Locale(code);
  }

  Future<void> set(String? code) async {
    final store = ref.read(sessionStoreProvider);
    if (code == null) {
      await store.setLocale('');
    } else {
      await store.setLocale(code);
    }
    state = code == null || code.isEmpty ? null : Locale(code);
  }
}

final localeControllerProvider =
    NotifierProvider<LocaleController, Locale?>(LocaleController.new);