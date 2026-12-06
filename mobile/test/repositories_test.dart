import 'package:flutter_test/flutter_test.dart';
import 'package:nizam_mobile/src/core/api_client.dart';
import 'package:nizam_mobile/src/data/db.dart';
import 'package:nizam_mobile/src/data/models.dart';
import 'package:nizam_mobile/src/data/repositories.dart';

import 'helpers.dart';

void main() {
  late NizamDb db;
  late FakeApi api;

  setUp(() {
    db = openTestDb();
    api = FakeApi();
  });

  tearDown(() async {
    await db.close();
  });

  group('offline read cache', () {
    test('me() serves the last good answer when the network is gone',
        () async {
      final repo = MobileRepository(api, db);
      api.on('/api/v1/me', [
        {
          'ok': true,
          'user': {'id': 2, 'username': 'admin'},
          'permissions': ['attendance.view'],
          'identities': {},
        },
        ApiFailure('network', 0),
      ]);
      final live = await repo.me();
      expect(live.user.username, 'admin');
      final offline = await repo.me();
      expect(offline.user.username, 'admin');
      expect(offline.hasPermission('attendance.view'), isTrue);
    });

    test('me() without a cache rethrows the network failure', () async {
      final repo = MobileRepository(api, db);
      api.on('/api/v1/me', [ApiFailure('network', 0)]);
      expect(() => repo.me(), throwsA(isA<ApiFailure>()));
    });

    test('server rejections are never masked by the cache', () async {
      final repo = MobileRepository(api, db);
      api.on('/api/v1/me', [
        {
          'ok': true,
          'user': {'id': 2},
          'permissions': [],
          'identities': {},
        },
        ApiFailure('unauthorized', 401),
      ]);
      await repo.me();
      expect(() => repo.me(),
          throwsA(isA<ApiFailure>().having((e) => e.code, 'code', 'unauthorized')));
    });

    test('workspace fallback reports its cache timestamp', () async {
      final repo = MobileRepository(api, db);
      api.on('/api/v1/workspace', [
        {
          'ok': true,
          'kind': 'staff',
          'available': ['staff'],
          'year': null,
          'payload': {'stats': {'students': '16'}},
        },
        ApiFailure('network', 0),
      ]);
      final live = await repo.workspace('staff');
      expect(live.cachedAt, isNull);
      final offline = await repo.workspace('staff');
      expect(offline.cachedAt, isNotNull);
      expect(asInt(offline.data.payload['stats']['students']), 16);
    });

    test('notifications fallback keeps unread count', () async {
      final repo = MobileRepository(api, db);
      api.on('/api/v1/notifications', [
        {
          'ok': true,
          'unread': '2',
          'notifications': [
            {'id': 1, 'title': 't', 'body': 'b', 'created_at': '2026-12-05'},
          ],
        },
        ApiFailure('network', 0),
      ]);
      await repo.notifications();
      final offline = await repo.notifications();
      expect(offline.unread, 2);
      expect(offline.items.single.title, 't');
      expect(offline.cachedAt, isNotNull);
    });
  });

  group('sign-out', () {
    test('wipes credentials and school data even when revoke fails offline',
        () async {
      final session = await signedInSession();
      final repo = AuthRepository(api, session);
      await db.cacheJson('me', {'user': {'id': 2}});
      await db.queueOperation(
          operationId: 'op-1', action: 'attendance.record', payload: {});
      await db.saveState(sequence: 42, origin: 'cloud');
      api.on('/api/v1/auth/logout', [ApiFailure('network', 0)]);

      await repo.logout(db);

      expect(session.isSignedIn, isFalse);
      expect(session.token, isNull);
      expect(await db.readJson('me'), isNull);
      expect(await db.recentOperations(), isEmpty);
      final state = await db.state();
      expect(state.sequence, 0);
      expect(state.origin, isNull);
    });

    test('revokes the device server-side when reachable', () async {
      final session = await signedInSession();
      final repo = AuthRepository(api, session);
      api.on('/api/v1/auth/logout', [
        {'ok': true, 'revoked': true},
      ]);
      await repo.logout(db);
      expect(api.calls.single.path, '/api/v1/auth/logout');
      expect(session.isSignedIn, isFalse);
    });
  });
}