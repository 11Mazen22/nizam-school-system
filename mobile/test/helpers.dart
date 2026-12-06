import 'package:drift/native.dart';
import 'package:nizam_mobile/src/core/session.dart';
import 'package:nizam_mobile/src/data/db.dart';
import 'package:nizam_mobile/src/data/models.dart';

import 'package:nizam_mobile/src/core/api_client.dart';

/// package:sqlite3 3.x bundles its native library through Dart build hooks,
/// so an in-memory database works in plain `flutter test` on the host.
NizamDb openTestDb() => NizamDb(NativeDatabase.memory());

Future<SessionStore> signedInSession({
  String? leaseExpiresAt,
  List<String>? permissions,
}) async {
  final session = SessionStore(InMemoryKeyValueStore());
  await session.load();
  await session.saveAuth(AuthResult(
    user: const AccountUser(
      id: 2,
      username: 'tester',
      fullName: 'Test Member',
      roleCode: 'school_admin',
      schoolId: 1,
    ),
    device: const DeviceInfo(id: 9, name: 'Test device', platform: 'android'),
    token: 'test-token',
    lease: Lease(
      expiresAt: leaseExpiresAt ??
          DateTime.now()
              .add(const Duration(days: 6))
              .toUtc()
              .toIso8601String(),
      roles: const ['school_admin'],
      permissions:
          permissions ?? const ['attendance.view', 'settings.manage'],
      operations: const ['attendance.record'],
    ),
  ));
  return session;
}

/// Scripted transport: each path maps to a queue of answers (a Map is a
/// success envelope, an ApiFailure is thrown). The last answer repeats.
class FakeApi implements ApiTransport {
  final Map<String, List<Object>> scripts = {};
  final List<({String method, String path, Map<String, String>? query, Object? body})>
      calls = [];

  void on(String path, List<Object> answers) => scripts[path] = answers;

  Map<String, dynamic> _answer(String method, String path,
      {Map<String, String>? query, Object? body}) {
    calls.add((method: method, path: path, query: query, body: body));
    final queue = scripts[path];
    if (queue == null || queue.isEmpty) {
      throw ApiFailure('not_scripted:$path', 500);
    }
    final next = queue.length > 1 ? queue.removeAt(0) : queue.first;
    if (next is ApiFailure) throw next;
    return Map<String, dynamic>.from(next as Map);
  }

  @override
  Future<Map<String, dynamic>> get(String path,
          {Map<String, String>? query}) async =>
      _answer('GET', path, query: query);

  @override
  Future<Map<String, dynamic>> post(String path,
          [Map<String, dynamic>? body]) async =>
      _answer('POST', path, body: body);
}

Map<String, dynamic> pullBody({
  required int sequence,
  required int scannedThrough,
  List<Map<String, dynamic>> changes = const [],
  bool hasMore = false,
  String origin = 'cloud',
}) =>
    {
      'ok': true,
      'sequence': sequence,
      'scanned_through': scannedThrough,
      'changes': changes,
      'has_more': hasMore,
      'origin': origin,
    };

Map<String, dynamic> change(int seq, String type, int id,
        {String op = 'upsert', Map<String, dynamic> payload = const {}}) =>
    {
      'seq': seq,
      'entity_type': type,
      'entity_id': id,
      'op': op,
      'payload': {'id': id, ...payload},
      'at': '2026-12-05 10:00:00',
    };