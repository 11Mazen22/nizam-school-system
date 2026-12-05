@Tags(['integration'])
library;

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:nizam_mobile/src/core/api_client.dart';
import 'package:nizam_mobile/src/core/session.dart';
import 'package:nizam_mobile/src/data/models.dart';
import 'package:nizam_mobile/src/data/repositories.dart';
import 'package:nizam_mobile/src/data/sync_engine.dart';

import 'helpers.dart';

/// Live contract tests against the local dev server (php -S 127.0.0.1:8093).
/// Read-only plus a self-cleaning device: login registers a throwaway sync
/// device, logout revokes it. No passwords, recovery codes, school records
/// or permissions are mutated. Skipped when the dev server is not running.
void main() {
  const base = 'http://127.0.0.1:8093';
  var serverUp = false;

  setUpAll(() async {
    try {
      final res = await Dio().get<dynamic>('$base/healthz',
          options: Options(
              receiveTimeout: const Duration(seconds: 3),
              validateStatus: (_) => true));
      serverUp = res.statusCode == 200;
    } on DioException {
      serverUp = false;
    }
  });

  void requireServer() {
    if (!serverUp) markTestSkipped('dev server not running at $base');
  }

  test('full mobile session: login, me, workspace, notifications, security, '
      'devices, pull, status, logout', () async {
    requireServer();
    final db = openTestDb();
    addTearDown(db.close);
    final session = SessionStore(InMemoryKeyValueStore());
    await session.load();
    await session.setBaseUrl(base);
    final api = DioApiClient(
      baseUrl: () async => session.baseUrl,
      token: () async => session.token,
    );
    final auth = AuthRepository(api, session);
    final mobile = MobileRepository(api, db);

    final result = await auth.login(
      username: 'admin',
      password: r'HttpSuite!2026',
    );
    expect(result.token, isNotEmpty);
    expect(result.user.username, 'admin');
    expect(result.lease.expiresAt, isNotEmpty);
    expect(session.isSignedIn, isTrue);

    final me = await mobile.me();
    expect(me.user.username, 'admin');
    expect(me.permissions, isNotEmpty);

    final workspace = await mobile.workspace('');
    expect(workspace.data.available, isNotEmpty);
    expect(workspace.data.kind, workspace.data.available.first);

    final notifications = await mobile.notifications();
    expect(notifications.unread, greaterThanOrEqualTo(0));

    final security = await mobile.security();
    expect(security.setSize, greaterThan(0));

    final devices = await mobile.devices();
    expect(devices.any((d) => d.current), isTrue);

    // The mission center is the SAME server projection the web renders; the
    // mobile contract must stay complete and internally consistent.
    final missions = await mobile.missions(locale: 'en');
    expect(missions.cachedAt, isNull);
    expect(missions.data.summary.open, missions.data.items.length);
    expect(
      missions.data.overdue.length +
          missions.data.dueSoon.length +
          missions.data.other.length,
      missions.data.items.length,
    );
    for (final mission in missions.data.items) {
      expect(mission.id, isNotEmpty);
      expect(mission.title, isNotEmpty);
      expect(mission.url.startsWith('/'), isTrue);
      expect(mission.entityKind, isNotNull);
      expect(
        ['critical', 'high', 'normal', 'low'],
        contains(mission.priority),
      );
      expect(
        ['overdue', 'due_soon', 'upcoming', 'action_required'],
        contains(mission.status),
      );
    }
    final again = await mobile.missions(locale: 'en');
    expect(
      again.data.items.map((m) => m.id).toList(),
      missions.data.items.map((m) => m.id).toList(),
      reason: 'mission ids must be stable across loads',
    );

    final engine = SyncEngine(db: db, api: api, session: session);
    final report = await engine.syncNow();
    expect(report.ok, isTrue, reason: 'sync error: ${report.error}');
    expect(report.origin, 'cloud');
    final state = await db.state();
    expect(state.sequence, lessThanOrEqualTo(report.sequence));

    final status = await engine.status();
    expect(asInt(asMap(status['device'])['id']), result.device.id);

    await auth.logout(db);
    expect(session.isSignedIn, isFalse);
    expect(await db.recentOperations(), isEmpty);

    // The revoked token must be dead.
    final deadApi = DioApiClient(
      baseUrl: () async => base,
      token: () async => result.token,
    );
    await expectLater(
      deadApi.get('/api/v1/sync/status'),
      throwsA(isA<ApiFailure>()
          .having((e) => e.status, 'status', 401)),
    );
  });

  test('wrong credentials get the generic invalid answer', () async {
    requireServer();
    final session = SessionStore(InMemoryKeyValueStore());
    await session.load();
    await session.setBaseUrl(base);
    final api = DioApiClient(
      baseUrl: () async => session.baseUrl,
      token: () async => session.token,
    );
    await expectLater(
      AuthRepository(api, session)
          .login(username: 'admin', password: 'definitely-wrong'),
      throwsA(isA<ApiFailure>().having((e) => e.code, 'code', 'invalid')),
    );
    expect(session.isSignedIn, isFalse);
  });
}