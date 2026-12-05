import '../core/api_client.dart';
import '../core/session.dart';
import 'db.dart';
import 'models.dart';

/// Credential doors: sign-in and activation. Both end in a registered
/// android device with a one-time bearer token; nothing here creates a PHP
/// session or trusts a client-supplied identity.
class AuthRepository {
  AuthRepository(this._api, this._session);

  final ApiTransport _api;
  final SessionStore _session;

  Future<AuthResult> login({
    required String username,
    required String password,
    String mfaCode = '',
  }) async {
    final body = await _api.post('/api/v1/auth/login', {
      'username': username,
      'password': password,
      'device_uid': _session.deviceUid,
      'device_name': 'Android app',
      'platform': 'android',
      if (mfaCode.isNotEmpty) 'mfa_code': mfaCode,
    });
    final result = AuthResult.fromJson(body);
    await _session.saveAuth(result);
    return result;
  }

  Future<AuthResult> activate({
    required String code,
    required String password,
    required String confirm,
  }) async {
    final body = await _api.post('/api/v1/auth/activate', {
      'code': code,
      'password': password,
      'password_confirm': confirm,
      'device_uid': _session.deviceUid,
      'device_name': 'Android app',
    });
    final result = AuthResult.fromJson(body);
    await _session.saveAuth(result);
    return result;
  }

  /// Revokes this device server-side, then wipes local credentials AND all
  /// cached school data. A failed revoke (offline) still clears the device.
  Future<void> logout(NizamDb db) async {
    try {
      await _api.post('/api/v1/auth/logout');
    } on ApiFailure {
      // Best effort: the lease expires on its own; local wipe is mandatory.
    }
    await _session.clearAuth();
    await db.wipe();
  }
}

/// The mobile product API. Reads cache their last successful answer so the
/// app stays readable offline; writes never fabricate success.
class MobileRepository {
  MobileRepository(this._api, this._db);

  final ApiTransport _api;
  final NizamDb _db;

  Future<MeData> me() async {
    try {
      final body = await _api.get('/api/v1/me');
      await _db.cacheJson('me', body);
      return MeData.fromJson(body);
    } on ApiFailure catch (e) {
      if (!e.isNetwork) rethrow;
      final cached = await _db.readJson('me');
      if (cached == null) rethrow;
      return MeData.fromJson(cached.payload);
    }
  }

  Future<({WorkspaceData data, String? cachedAt})> workspace(String kind) async {
    final key = 'workspace:$kind';
    try {
      final body = await _api.get('/api/v1/workspace',
          query: kind.isEmpty ? null : {'kind': kind});
      await _db.cacheJson(key, body);
      return (data: WorkspaceData.fromJson(body), cachedAt: null);
    } on ApiFailure catch (e) {
      if (!e.isNetwork) rethrow;
      final cached = await _db.readJson(key);
      if (cached == null) rethrow;
      return (
        data: WorkspaceData.fromJson(cached.payload),
        cachedAt: cached.fetchedAt,
      );
    }
  }

  Future<({List<NotificationItem> items, int unread, String? cachedAt})>
      notifications() async {
    try {
      final body = await _api.get('/api/v1/notifications', query: {'limit': '50'});
      await _db.cacheJson('notifications', body);
      return (
        items: asList(body['notifications'])
            .map((n) => NotificationItem.fromJson(asMap(n)))
            .toList(),
        unread: asInt(body['unread']),
        cachedAt: null,
      );
    } on ApiFailure catch (e) {
      if (!e.isNetwork) rethrow;
      final cached = await _db.readJson('notifications');
      if (cached == null) rethrow;
      return (
        items: asList(cached.payload['notifications'])
            .map((n) => NotificationItem.fromJson(asMap(n)))
            .toList(),
        unread: asInt(cached.payload['unread']),
        cachedAt: cached.fetchedAt,
      );
    }
  }

  Future<int> markRead({int? id, bool all = false}) async {
    final body = await _api.post(
      '/api/v1/notifications/read',
      all ? {'all': true} : {'id': id},
    );
    return asInt(body['unread']);
  }

  /// The authoritative personal mission center. Reads are cached so the last
  /// successful projection stays readable offline; a failed refresh never
  /// pretends the list is current.
  Future<({MissionCollection data, String? cachedAt})> missions(
      {String? locale}) async {
    final query = <String, String>{
      if (locale != null && locale.isNotEmpty) 'locale': locale,
    };
    // Language-specific cache: an offline list must read in the UI language
    // the member is actually using, never a leftover translation.
    final key = 'missions:${locale ?? 'default'}';
    try {
      final body = await _api.get('/api/v1/missions',
          query: query.isEmpty ? null : query);
      await _db.cacheJson(key, body);
      return (data: MissionCollection.fromJson(body), cachedAt: null);
    } on ApiFailure catch (e) {
      if (!e.isNetwork) rethrow;
      final cached = await _db.readJson(key);
      if (cached == null) rethrow;
      return (
        data: MissionCollection.fromJson(cached.payload),
        cachedAt: cached.fetchedAt,
      );
    }
  }

  Future<SecurityInfo> security() async {
    final body = await _api.get('/api/v1/security');
    await _db.cacheJson('security', body);
    return SecurityInfo.fromJson(body);
  }

  Future<List<String>> generateRecoveryCodes(String currentPassword) async {
    final body = await _api.post('/api/v1/security/recovery-codes', {
      'current_password': currentPassword,
    });
    return asList(body['codes']).map(asString).toList();
  }

  Future<PasswordChangeResult> changePassword({
    required String current,
    required String password,
    required String confirm,
  }) async {
    final body = await _api.post('/api/v1/security/password', {
      'current_password': current,
      'password': password,
      'password_confirm': confirm,
    });
    return PasswordChangeResult.fromJson(body);
  }

  Future<List<DeviceInfo>> devices() async {
    final body = await _api.get('/api/v1/devices');
    await _db.cacheJson('devices', body);
    return asList(body['devices'])
        .map((d) => DeviceInfo.fromJson(asMap(d)))
        .toList();
  }

  Future<void> revokeDevice(int deviceId) =>
      _api.post('/api/v1/devices/revoke', {'device_id': deviceId});
}