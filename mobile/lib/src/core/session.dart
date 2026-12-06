import 'dart:convert';
import 'dart:math';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../data/models.dart';

/// Persistence boundary so tests can run the session without platform plugins.
abstract class KeyValueStore {
  Future<String?> read(String key);
  Future<void> write(String key, String value);
  Future<void> delete(String key);
}

class SecureKeyValueStore implements KeyValueStore {
  SecureKeyValueStore([FlutterSecureStorage? storage])
      : _storage = storage ??
            const FlutterSecureStorage(aOptions: AndroidOptions());

  final FlutterSecureStorage _storage;

  @override
  Future<String?> read(String key) => _storage.read(key: key);

  @override
  Future<void> write(String key, String value) =>
      _storage.write(key: key, value: value);

  @override
  Future<void> delete(String key) => _storage.delete(key: key);
}

class InMemoryKeyValueStore implements KeyValueStore {
  final Map<String, String> _values = {};

  @override
  Future<String?> read(String key) async => _values[key];

  @override
  Future<void> write(String key, String value) async => _values[key] = value;

  @override
  Future<void> delete(String key) async => _values.remove(key);
}

/// The default server address. Release builds point at the school's HTTPS
/// domain; development overrides it with --dart-define=NIZAM_API=... or the
/// in-app Settings screen (the emulator reaches the host at 10.0.2.2).
const String kDefaultApiBase = String.fromEnvironment(
  'NIZAM_API',
  defaultValue: 'http://10.0.2.2:8093',
);

/// Device credentials and preferences. The bearer token exists only here
/// (Android Keystore-backed secure storage) -- never in the Drift database,
/// never in logs.
class SessionStore {
  SessionStore(this._store);

  static const _kToken = 'nizam.token';
  static const _kDeviceUid = 'nizam.device_uid';
  static const _kUser = 'nizam.user';
  static const _kLease = 'nizam.lease';
  static const _kBaseUrl = 'nizam.base_url';
  static const _kLocale = 'nizam.locale';

  final KeyValueStore _store;

  String? _token;
  String? _deviceUid;
  AccountUser? _user;
  Lease? _lease;
  String? _baseUrl;
  String? _locale;

  String? get token => _token;
  String? get deviceUid => _deviceUid;
  AccountUser? get user => _user;
  Lease? get lease => _lease;
  bool get isSignedIn => _token != null && _token!.isNotEmpty && _user != null;
  String get baseUrl => _baseUrl ?? kDefaultApiBase;
  String? get locale => _locale;

  Future<void> load() async {
    _token = await _store.read(_kToken);
    _deviceUid = await _store.read(_kDeviceUid);
    _baseUrl = await _store.read(_kBaseUrl);
    _locale = await _store.read(_kLocale);
    final userJson = await _store.read(_kUser);
    if (userJson != null) {
      try {
        _user = AccountUser.fromJson(jsonDecode(userJson) as Map<String, dynamic>);
      } on FormatException {
        _user = null;
      }
    }
    final leaseJson = await _store.read(_kLease);
    if (leaseJson != null) {
      try {
        _lease = Lease.fromJson(jsonDecode(leaseJson) as Map<String, dynamic>);
      } on FormatException {
        _lease = null;
      }
    }
    _deviceUid ??= await _mintDeviceUid();
  }

  Future<String> _mintDeviceUid() async {
    final uid = newDeviceUid();
    await _store.write(_kDeviceUid, uid);
    return uid;
  }

  /// A revoked device_uid can never be revived server-side, so signing out
  /// mints a fresh one for the next registration.
  Future<void> saveAuth(AuthResult auth) async {
    _token = auth.token;
    _user = auth.user;
    _lease = auth.lease;
    await _store.write(_kToken, auth.token);
    await _store.write(_kUser, jsonEncode(auth.user.toJson()));
    await _store.write(_kLease, jsonEncode(auth.lease.toJson()));
  }

  Future<void> saveTokenRotation(PasswordChangeResult result) async {
    _token = result.token;
    _lease = result.lease;
    await _store.write(_kToken, result.token);
    await _store.write(_kLease, jsonEncode(result.lease.toJson()));
  }

  Future<void> saveLease(Lease lease) async {
    _lease = lease;
    await _store.write(_kLease, jsonEncode(lease.toJson()));
  }

  Future<void> clearAuth() async {
    _token = null;
    _user = null;
    _lease = null;
    await _store.delete(_kToken);
    await _store.delete(_kUser);
    await _store.delete(_kLease);
    _deviceUid = await _mintDeviceUid();
  }

  Future<void> setBaseUrl(String value) async {
    _baseUrl = value;
    await _store.write(_kBaseUrl, value);
  }

  Future<void> setLocale(String value) async {
    _locale = value;
    await _store.write(_kLocale, value);
  }
}

/// RFC 4122 v4 from the secure RNG -- no plugin, no native identifier.
String newDeviceUid() {
  final random = Random.secure();
  final bytes = List<int>.generate(16, (_) => random.nextInt(256));
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  String hex(int i) => bytes[i].toRadixString(16).padLeft(2, '0');
  final all = List.generate(16, hex).join();
  return '${all.substring(0, 8)}-${all.substring(8, 12)}-'
      '${all.substring(12, 16)}-${all.substring(16, 20)}-${all.substring(20)}';
}