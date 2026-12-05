import 'package:flutter_test/flutter_test.dart';
import 'package:nizam_mobile/src/data/models.dart';

void main() {
  group('coercion (PHP drivers emit ints or numeric strings)', () {
    test('asInt', () {
      expect(asInt(5), 5);
      expect(asInt('5'), 5);
      expect(asInt(5.0), 5);
      expect(asInt(null), 0);
      expect(asInt('x', 9), 9);
    });

    test('asBool', () {
      expect(asBool(true), isTrue);
      expect(asBool(1), isTrue);
      expect(asBool('1'), isTrue);
      expect(asBool('true'), isTrue);
      expect(asBool(0), isFalse);
      expect(asBool(null), isFalse);
    });

    test('asDoubleOrNull', () {
      expect(asDoubleOrNull('12.5'), 12.5);
      expect(asDoubleOrNull(3), 3.0);
      expect(asDoubleOrNull(null), isNull);
      expect(asDoubleOrNull('x'), isNull);
    });
  });

  test('Lease.isExpired', () {
    final past = Lease(
      expiresAt: DateTime.now()
          .subtract(const Duration(hours: 1))
          .toUtc()
          .toIso8601String(),
      roles: const [],
      permissions: const [],
      operations: const [],
    );
    final future = Lease(
      expiresAt: DateTime.now()
          .add(const Duration(days: 1))
          .toUtc()
          .toIso8601String(),
      roles: const [],
      permissions: const [],
      operations: const [],
    );
    expect(past.isExpired, isTrue);
    expect(future.isExpired, isFalse);
    expect(
      const Lease(
              expiresAt: '', roles: [], permissions: [], operations: [])
          .isExpired,
      isTrue,
    );
  });

  test('MeData reads identities and permissions from the server shape', () {
    final me = MeData.fromJson({
      'user': {'id': '2', 'username': 'admin', 'role_code': 'school_admin'},
      'permissions': ['settings.manage', 'attendance.view'],
      'school': {'id': 1, 'name': 'Nizam', 'name_ar': 'نظام'},
      'identities': {
        'student': null,
        'teacher': {'id': '4', 'full_name': 'T'},
        'guardians': [
          {'id': 7, 'full_name': 'G'},
        ],
      },
    });
    expect(me.user.id, 2);
    expect(me.hasPermission('settings.manage'), isTrue);
    expect(me.hasPermission('finance.manage'), isFalse);
    expect(me.student, isNull);
    expect(me.teacher!.id, 4);
    expect(me.guardians.single.fullName, 'G');
    expect(me.school!.defaultLocale, 'ar');
  });

  test('NotificationItem.isRead only when read_at is set', () {
    NotificationItem parse(dynamic readAt) => NotificationItem.fromJson({
          'id': 1,
          'title': 't',
          'body': 'b',
          'created_at': '2026-12-05',
          'read_at': readAt,
        });
    expect(parse(null).isRead, isFalse);
    expect(parse('').isRead, isFalse);
    expect(parse('2026-12-05 10:00:00').isRead, isTrue);
  });

  test('AuthResult round-trips through JSON', () {
    final auth = AuthResult.fromJson({
      'user': {'id': 2, 'username': 'admin', 'school_id': '1'},
      'device': {'id': '9', 'name': 'Pixel', 'platform': 'android'},
      'token': 'abc',
      'lease': {
        'expires_at': '2026-12-12 10:00:00',
        'roles': ['school_admin'],
        'permissions': ['attendance.view'],
        'operations': ['attendance.record'],
      },
      'recovery_codes': ['CODE1', 'CODE2'],
    });
    expect(auth.device.id, 9);
    expect(auth.user.schoolId, 1);
    expect(auth.lease.operations, ['attendance.record']);
    expect(auth.recoveryCodes, ['CODE1', 'CODE2']);
    final again = AccountUser.fromJson(auth.user.toJson());
    expect(again.username, 'admin');
  });

  test('SyncChange and PushResult parse the sync envelopes', () {
    final change = SyncChange.fromJson({
      'seq': '7',
      'entity_type': 'attendance_records',
      'entity_id': 5,
      'op': 'upsert',
      'payload': {'student_id': 3, 'status': 'present'},
      'at': '2026-12-05 10:00:00',
    });
    expect(change.seq, 7);
    expect(change.payload['status'], 'present');

    final result = PushResult.fromJson({
      'operation_id': 'op-1',
      'status': 'rejected',
      'result': {'error': 'not_enrolled'},
    });
    expect(result.status, 'rejected');
    expect(result.result!['error'], 'not_enrolled');
    expect(result.conflict, isNull);
  });

  test('WorkspaceData tolerates a missing year (no active year)', () {
    final ws = WorkspaceData.fromJson({
      'kind': 'staff',
      'available': ['staff'],
      'year': null,
      'payload': {'stats': {}},
    });
    expect(ws.year, isNull);
    expect(ws.available, ['staff']);
  });
}