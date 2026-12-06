import 'package:flutter_test/flutter_test.dart';
import 'package:nizam_mobile/src/core/api_client.dart';
import 'package:nizam_mobile/src/data/db.dart';
import 'package:nizam_mobile/src/data/models.dart';
import 'package:nizam_mobile/src/data/sync_engine.dart';

import 'helpers.dart';

void main() {
  late NizamDb db;
  late FakeApi api;

  setUp(() async {
    db = openTestDb();
    api = FakeApi();
  });

  tearDown(() async {
    await db.close();
  });

  Future<SyncEngine> engine({String? leaseExpiresAt}) async {
    final session = await signedInSession(leaseExpiresAt: leaseExpiresAt);
    return SyncEngine(db: db, api: api, session: session);
  }

  group('pull cursor', () {
    test('advances by scanned_through, not by the school sequence', () async {
      api.on('/api/v1/sync/pull', [
        pullBody(
          sequence: 100,
          scannedThrough: 7,
          changes: [change(7, 'classes', 1, payload: {'name': '1A'})],
        ),
      ]);
      final report = await (await engine()).pullAll();
      expect(report.pulled, 1);
      expect(report.sequence, 100);
      final state = await db.state();
      expect(state.sequence, 7);
      expect(state.origin, 'cloud');
      expect((await db.entitiesOfType('classes')).single['name'], '1A');
    });

    test('drains pages while has_more and persists the cursor', () async {
      api.on('/api/v1/sync/pull', [
        pullBody(
            sequence: 400,
            scannedThrough: 200,
            hasMore: true,
            changes: [change(200, 'students', 5)]),
        pullBody(
            sequence: 400,
            scannedThrough: 400,
            changes: [change(400, 'students', 6)]),
      ]);
      final report = await (await engine()).pullAll();
      expect(report.pulled, 2);
      expect((await db.state()).sequence, 400);
      final sinces = api.calls
          .where((c) => c.path == '/api/v1/sync/pull')
          .map((c) => c.query!['since'])
          .toList();
      expect(sinces, ['0', '200']);
    });

    test('re-baselines to since=0 when the answering origin changes',
        () async {
      await db.saveState(sequence: 50, origin: 'cloud');
      api.on('/api/v1/sync/pull', [
        pullBody(sequence: 10, scannedThrough: 0, origin: 'gateway'),
        pullBody(
            sequence: 10,
            scannedThrough: 10,
            origin: 'gateway',
            changes: [change(10, 'classes', 2)]),
      ]);
      final report = await (await engine()).pullAll();
      expect(report.rebaselined, isTrue);
      final sinces = api.calls.map((c) => c.query!['since']).toList();
      expect(sinces, ['50', '0']);
      final state = await db.state();
      expect(state.sequence, 10);
      expect(state.origin, 'gateway');
    });

    test('re-baselines when the log regressed below the cursor', () async {
      await db.saveState(sequence: 50, origin: 'cloud');
      api.on('/api/v1/sync/pull', [
        pullBody(sequence: 10, scannedThrough: 0),
        pullBody(sequence: 10, scannedThrough: 10),
      ]);
      final report = await (await engine()).pullAll();
      expect(report.rebaselined, isTrue);
      expect((await db.state()).sequence, 10);
    });

    test('delete changes remove the cached row', () async {
      api.on('/api/v1/sync/pull', [
        pullBody(sequence: 1, scannedThrough: 1, changes: [
          change(1, 'students', 5),
        ]),
        pullBody(sequence: 2, scannedThrough: 2, changes: [
          change(2, 'students', 5, op: 'delete'),
        ]),
      ]);
      final e = await engine();
      await e.pullAll();
      expect(await db.entitiesOfType('students'), hasLength(1));
      await e.pullAll();
      expect(await db.entitiesOfType('students'), isEmpty);
    });
  });

  group('idempotent outbox', () {
    test('queued operations are never locally accepted', () async {
      final e = await engine();
      final id = await e.queue('attendance.record', {'student_id': 5});
      final op = await db.operation(id);
      expect(op!.status, 'queued');
      expect(op.result, isNull);
    });

    test('server verdicts update statuses; retries reuse operation_id',
        () async {
      final e = await engine();
      final id = await e.queue('attendance.record', {'student_id': 5});
      api.on('/api/v1/sync/push', [
        {
          'ok': true,
          'results': [
            {
              'operation_id': id,
              'status': 'conflicted',
              'conflict': {'reason': 'already_recorded'},
            }
          ],
        },
      ]);
      final report = await e.pushOutbox();
      expect(report.conflicted, 1);
      final op = await db.operation(id);
      expect(op!.status, 'conflicted');
      expect(op.conflict, contains('already_recorded'));
      expect(await db.queuedOperations(), isEmpty);

      final sent = api.calls.single.body as Map<String, dynamic>;
      final ops = sent['operations'] as List;
      expect((ops.single as Map)['operation_id'], id);
      expect((ops.single as Map)['payload'], {'student_id': 5});
    });

    test('unanswered operations stay queued and the loop stops', () async {
      final e = await engine();
      final a = await e.queue('attendance.record', {'student_id': 1});
      final b = await e.queue('attendance.record', {'student_id': 2});
      api.on('/api/v1/sync/push', [
        {
          'ok': true,
          'results': [
            {'operation_id': a, 'status': 'accepted'},
          ],
        },
      ]);
      final report = await e.pushOutbox();
      expect(report.accepted, 1);
      expect(api.calls, hasLength(1));
      expect((await db.operation(a))!.status, 'accepted');
      expect((await db.operation(b))!.status, 'queued');
    });

    test('network failure leaves the outbox queued', () async {
      final e = await engine();
      final id = await e.queue('attendance.record', {'student_id': 5});
      api.on('/api/v1/sync/push', [ApiFailure('network', 0)]);
      final report = await e.syncNow();
      expect(report.ok, isFalse);
      expect(report.error, 'network');
      expect((await db.operation(id))!.status, 'queued');
    });

    test('resolve records the server decision on the operation', () async {
      final e = await engine();
      final id = await e.queue('attendance.record', {'student_id': 5});
      await db.recordResult(
          PushResult(operationId: id, status: 'pending_review'));
      api.on('/api/v1/sync/resolve', [
        {
          'ok': true,
          'operation_id': id,
          'status': 'accepted',
          'result': {'attendance_id': 42},
        },
      ]);
      final result = await e.resolve(id, 'accept_local');
      expect(result.status, 'accepted');
      final op = await db.operation(id);
      expect(op!.status, 'accepted');
      expect(op.result, contains('42'));
    });
  });

  group('sync pass', () {
    test('signed-out sessions do not sync', () async {
      final session = await signedInSession();
      await session.clearAuth();
      final e = SyncEngine(db: db, api: api, session: session);
      final report = await e.syncNow();
      expect(report.error, 'signed_out');
      expect(api.calls, isEmpty);
    });

    test('renews the lease within 24h of expiry', () async {
      final session = await signedInSession(
        leaseExpiresAt: DateTime.now()
            .add(const Duration(hours: 5))
            .toUtc()
            .toIso8601String(),
      );
      final e = SyncEngine(db: db, api: api, session: session);
      final renewed = DateTime.now()
          .add(const Duration(days: 7))
          .toUtc()
          .toIso8601String();
      api.on('/api/v1/devices', [
        {
          'ok': true,
          'lease': {
            'expires_at': renewed,
            'roles': ['school_admin'],
            'permissions': ['attendance.view'],
            'operations': ['attendance.record'],
          },
        },
      ]);
      api.on('/api/v1/sync/pull', [pullBody(sequence: 0, scannedThrough: 0)]);
      final report = await e.syncNow();
      expect(report.ok, isTrue);
      expect(api.calls.where((c) => c.path == '/api/v1/devices'), hasLength(1));
      expect(session.lease!.expiresAt, renewed);
    });

    test('does not renew a healthy lease', () async {
      api.on('/api/v1/sync/pull', [pullBody(sequence: 0, scannedThrough: 0)]);
      final report = await (await engine()).syncNow();
      expect(report.ok, isTrue);
      expect(api.calls.where((c) => c.path == '/api/v1/devices'), isEmpty);
    });

    test('push runs before pull in one pass', () async {
      final e = await engine();
      final id = await e.queue('attendance.record', {'student_id': 5});
      api.on('/api/v1/sync/push', [
        {
          'ok': true,
          'results': [
            {'operation_id': id, 'status': 'accepted'},
          ],
        },
      ]);
      api.on('/api/v1/sync/pull', [pullBody(sequence: 3, scannedThrough: 3)]);
      final report = await e.syncNow();
      expect(report.accepted, 1);
      expect(report.sequence, 3);
      expect(api.calls.map((c) => c.path).toList(),
          ['/api/v1/sync/push', '/api/v1/sync/pull']);
    });
  });
}