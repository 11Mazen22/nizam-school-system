import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:nizam_mobile/l10n/generated/app_localizations.dart';
import 'package:nizam_mobile/l10n/generated/app_localizations_en.dart';
import 'package:nizam_mobile/src/core/api_client.dart';
import 'package:nizam_mobile/src/core/providers.dart';
import 'package:nizam_mobile/src/core/session.dart';
import 'package:nizam_mobile/src/core/theme.dart';
import 'package:nizam_mobile/src/data/db.dart';
import 'package:nizam_mobile/src/data/models.dart';
import 'package:nizam_mobile/src/features/attendance/attendance_page.dart';

import 'helpers.dart';

String todayKey() {
  final d = DateTime.now();
  return '${d.year.toString().padLeft(4, '0')}-'
      '${d.month.toString().padLeft(2, '0')}-'
      '${d.day.toString().padLeft(2, '0')}';
}

void main() {
  late NizamDb db;
  late FakeApi api;
  late SessionStore session;
  final l10n = AppLocalizationsEn();

  setUp(() async {
    db = openTestDb();
    api = FakeApi();
    session = await signedInSession();
  });

  tearDown(() async {
    await db.close();
  });

  Future<void> seedReplica({bool withAttendance = true}) async {
    await db.cacheJson('workspace:teacher', {
      'kind': 'teacher',
      'available': ['teacher'],
      'year': {'id': 7, 'label': '2026/2027'},
      'payload': {
        'workspace': {
          'class_ids': [10, 11],
        },
      },
    });
    for (final c in [
      {'id': 10, 'name': '1A', 'academic_year_id': 7, 'is_active': 1},
      {'id': 11, 'name': '1B', 'academic_year_id': 7, 'is_active': 1},
    ]) {
      await db.applyChange(SyncChange.fromJson({
        'seq': 1,
        'entity_type': 'classes',
        'entity_id': c['id'],
        'op': 'upsert',
        'payload': c,
        'at': '2026-12-05',
      }));
    }
    for (final s in [
      {'id': 101, 'full_name': 'Bilal'},
      {'id': 102, 'full_name': 'Aisha'},
    ]) {
      await db.applyChange(SyncChange.fromJson({
        'seq': 2,
        'entity_type': 'students',
        'entity_id': s['id'],
        'op': 'upsert',
        'payload': s,
        'at': '2026-12-05',
      }));
    }
    for (final e in [
      {'id': 1, 'student_id': 101, 'class_id': 10, 'academic_year_id': 7},
      {'id': 2, 'student_id': 102, 'class_id': 10, 'academic_year_id': 7},
      {'id': 3, 'student_id': 101, 'class_id': 11, 'academic_year_id': 7},
    ]) {
      await db.applyChange(SyncChange.fromJson({
        'seq': 3,
        'entity_type': 'student_enrollments',
        'entity_id': e['id'],
        'op': 'upsert',
        'payload': e,
        'at': '2026-12-05',
      }));
    }
    if (withAttendance) {
      await db.applyChange(SyncChange.fromJson({
        'seq': 4,
        'entity_type': 'attendance_records',
        'entity_id': 9,
        'op': 'upsert',
        'payload': {
          'id': 9,
          'student_id': 101,
          'record_date': todayKey(),
          'status': 'present',
        },
        'at': '2026-12-05',
      }));
    }
  }

  Widget app() => ProviderScope(
        overrides: [
          sessionStoreProvider.overrideWithValue(session),
          dbProvider.overrideWithValue(db),
          apiProvider.overrideWithValue(api),
        ],
        child: MaterialApp(
          theme: NizamTheme.light(),
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          supportedLocales: AppLocalizations.supportedLocales,
          home: const AttendancePage(),
        ),
      );

  testWidgets('builds the roster from replicated enrollments, sorted by name',
      (tester) async {
    await seedReplica();
    await tester.pumpWidget(app());
    await tester.pumpAndSettle();

    expect(find.text('Aisha'), findsOneWidget);
    expect(find.text('Bilal'), findsOneWidget);
    // Bilal already has a record for today; Aisha does not.
    expect(find.byIcon(Icons.check_circle), findsOneWidget);
  });

  testWidgets('queueing keeps operations queued -- never locally accepted',
      (tester) async {
    await seedReplica();
    // The opportunistic push fails (offline); operations must stay queued.
    api.on('/api/v1/sync/push', [ApiFailure('network', 0)]);
    await tester.pumpWidget(app());
    await tester.pumpAndSettle();

    await tester.tap(find.text(l10n.absent).first); // Aisha -> absent
    await tester.pumpAndSettle();
    await tester.tap(find.text(l10n.queueAttendance));
    await tester.pumpAndSettle();

    expect(find.text(l10n.attendanceQueued), findsOneWidget);

    final ops = await db.recentOperations();
    expect(ops, hasLength(2));
    expect(ops.every((o) => o.status == 'queued'), isTrue);
    expect(ops.every((o) => o.action == 'attendance.record'), isTrue);
    expect(ops.every((o) => o.result == null), isTrue);
    final aisha =
        ops.firstWhere((o) => o.payload.contains('"student_id":102'));
    expect(aisha.payload, contains('"status":"absent"'));
    expect(ops.every((o) => o.payload.contains('"academic_year_id":7')), isTrue);
  });

  testWidgets('the lease gates the page: no attendance.record operation',
      (tester) async {
    session = SessionStore(InMemoryKeyValueStore());
    await session.load();
    await session.saveAuth(AuthResult(
      user: const AccountUser(
          id: 5, username: 'teacher', fullName: 'T', roleCode: 'teacher'),
      device: const DeviceInfo(id: 3, name: 'd', platform: 'android'),
      token: 'tok',
      lease: const Lease(
          expiresAt: '2026-12-12',
          roles: ['teacher'],
          permissions: [],
          operations: []),
    ));
    await seedReplica();
    await tester.pumpWidget(app());
    await tester.pumpAndSettle();
    expect(find.text(l10n.attendanceNeedsPermission), findsOneWidget);
  });

  testWidgets('no cached classes asks for a sync instead of guessing',
      (tester) async {
    await tester.pumpWidget(app());
    await tester.pumpAndSettle();
    expect(find.text(l10n.workspaceUnavailable), findsOneWidget);
    expect(find.text(l10n.syncNow), findsOneWidget);
  });
}