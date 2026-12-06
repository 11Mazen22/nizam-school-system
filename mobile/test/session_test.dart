import 'package:flutter_test/flutter_test.dart';
import 'package:nizam_mobile/src/core/session.dart';
import 'package:nizam_mobile/src/data/models.dart';

void main() {
  test('load mints a device uid once and keeps it across reloads', () async {
    final kv = InMemoryKeyValueStore();
    final a = SessionStore(kv);
    await a.load();
    expect(a.deviceUid, isNotNull);
    expect(a.isSignedIn, isFalse);

    final b = SessionStore(kv);
    await b.load();
    expect(b.deviceUid, a.deviceUid);
  });

  test('saveAuth signs in; clearAuth wipes and mints a NEW device uid',
      () async {
    final kv = InMemoryKeyValueStore();
    final session = SessionStore(kv);
    await session.load();
    final originalUid = session.deviceUid;

    await session.saveAuth(AuthResult(
      user: const AccountUser(
          id: 2, username: 'admin', fullName: 'A', roleCode: 'school_admin'),
      device: const DeviceInfo(id: 9, name: 'd', platform: 'android'),
      token: 'secret-token',
      lease: const Lease(
          expiresAt: '2026-12-12', roles: [], permissions: [], operations: []),
    ));
    expect(session.isSignedIn, isTrue);

    final reloaded = SessionStore(kv);
    await reloaded.load();
    expect(reloaded.token, 'secret-token');
    expect(reloaded.user!.username, 'admin');

    await session.clearAuth();
    expect(session.isSignedIn, isFalse);
    expect(session.token, isNull);
    // A revoked device_uid can never be revived: the next sign-in must
    // register a fresh device identity.
    expect(session.deviceUid, isNot(originalUid));

    final after = SessionStore(kv);
    await after.load();
    expect(after.isSignedIn, isFalse);
    expect(after.deviceUid, session.deviceUid);
  });

  test('device uids are unique RFC 4122 v4 strings', () {
    final seen = <String>{};
    for (var i = 0; i < 200; i++) {
      final uid = newDeviceUid();
      expect(uid, matches(RegExp(r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$')));
      expect(seen.add(uid), isTrue);
    }
  });

  test('base url and locale persist', () async {
    final kv = InMemoryKeyValueStore();
    final session = SessionStore(kv);
    await session.load();
    expect(session.baseUrl, kDefaultApiBase);
    await session.setBaseUrl('https://school.example');
    await session.setLocale('ar');

    final reloaded = SessionStore(kv);
    await reloaded.load();
    expect(reloaded.baseUrl, 'https://school.example');
    expect(reloaded.locale, 'ar');
  });
}