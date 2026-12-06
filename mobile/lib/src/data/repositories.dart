import '../core/api_client.dart';
import '../core/session.dart';
import 'db.dart';
import 'models.dart';
import 'office_models.dart';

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

  /// The teacher's own review queue, from the same service the web portal
  /// uses. Cached so a disconnected device can still read the last known
  /// queue; saving a review is never cached as if it had reached the school.
  Future<({List<HomeworkQueueItem> items, String? cachedAt})> homeworkQueue(
      {String? locale}) async {
    final key = 'homework_queue:${locale ?? 'default'}';
    final query = <String, String>{
      if (locale != null && locale.isNotEmpty) 'locale': locale,
    };
    try {
      final body = await _api.get('/api/v1/homework/queue',
          query: query.isEmpty ? null : query);
      await _db.cacheJson(key, body);
      return (
        items: asList(body['assignments'])
            .map((row) => HomeworkQueueItem.fromJson(asMap(row)))
            .toList(),
        cachedAt: null,
      );
    } on ApiFailure catch (e) {
      if (!e.isNetwork) rethrow;
      final cached = await _db.readJson(key);
      if (cached == null) rethrow;
      return (
        items: asList(cached.payload['assignments'])
            .map((row) => HomeworkQueueItem.fromJson(asMap(row)))
            .toList(),
        cachedAt: cached.fetchedAt,
      );
    }
  }

  Future<({HomeworkReviewSheet sheet, String? cachedAt})> homeworkSheet(
      int assignmentId) async {
    final key = 'homework_sheet:$assignmentId';
    try {
      final body = await _api.get('/api/v1/homework/$assignmentId/review');
      await _db.cacheJson(key, body);
      return (sheet: HomeworkReviewSheet.fromJson(body), cachedAt: null);
    } on ApiFailure catch (e) {
      if (!e.isNetwork) rethrow;
      final cached = await _db.readJson(key);
      if (cached == null) rethrow;
      return (
        sheet: HomeworkReviewSheet.fromJson(cached.payload),
        cachedAt: cached.fetchedAt,
      );
    }
  }

  /// Records the review. Online-only: a queued write could be read as a saved
  /// review, so an unreachable school fails loudly instead.
  Future<HomeworkReviewSheet> saveHomeworkReview(
      int assignmentId, List<Map<String, dynamic>> rows) async {
    final body = await _api.post(
      '/api/v1/homework/$assignmentId/review',
      {'rows': rows},
    );
    await _db.cacheJson('homework_sheet:$assignmentId', body);
    return HomeworkReviewSheet.fromJson(body);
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

  // -------------------------------------------------------------------
  // Admissions office (web: /admissions). Reads cache like every other
  // office projection; writes are online-only and never fabricated.
  // -------------------------------------------------------------------

  Future<({AdmissionQueue queue, String? cachedAt})> admissionsQueue(
      {String? locale}) async {
    final query = <String, String>{
      if (locale != null && locale.isNotEmpty) 'locale': locale,
    };
    final key = 'admissions_queue:${locale ?? 'default'}';
    try {
      final body = await _api.get('/api/v1/admissions',
          query: query.isEmpty ? null : query);
      await _db.cacheJson(key, body);
      return (queue: AdmissionQueue.fromJson(body), cachedAt: null);
    } on ApiFailure catch (e) {
      if (!e.isNetwork) rethrow;
      final cached = await _db.readJson(key);
      if (cached == null) rethrow;
      return (
        queue: AdmissionQueue.fromJson(cached.payload),
        cachedAt: cached.fetchedAt,
      );
    }
  }

  Future<({AdmissionSheet sheet, String? cachedAt})> admissionSheet(
      int id,
      {String? locale}) async {
    final query = <String, String>{
      if (locale != null && locale.isNotEmpty) 'locale': locale,
    };
    final key = 'admission_sheet:$id:${locale ?? 'default'}';
    try {
      final body = await _api.get('/api/v1/admissions/$id',
          query: query.isEmpty ? null : query);
      await _db.cacheJson(key, body);
      return (sheet: AdmissionSheet.fromJson(body), cachedAt: null);
    } on ApiFailure catch (e) {
      if (!e.isNetwork) rethrow;
      final cached = await _db.readJson(key);
      if (cached == null) rethrow;
      return (
        sheet: AdmissionSheet.fromJson(cached.payload),
        cachedAt: cached.fetchedAt,
      );
    }
  }

  Future<AdmissionSheet> moveAdmissionStage(
    int id, {
    required String status,
    String? note,
  }) async {
    final body = await _api.post('/api/v1/admissions/$id/stage', {
      'status': status,
      if (note != null && note.isNotEmpty) 'note': note,
    });
    final sheet = AdmissionSheet.fromJson(body);
    await _db.cacheJson('admission_sheet:$id:default', body);
    return sheet;
  }

  Future<AdmissionSheet> recordAdmissionDecision(
    int id, {
    required String decision,
    String? note,
  }) async {
    final body = await _api.post('/api/v1/admissions/$id/decision', {
      'decision': decision,
      if (note != null && note.isNotEmpty) 'note': note,
    });
    final sheet = AdmissionSheet.fromJson(body);
    await _db.cacheJson('admission_sheet:$id:default', body);
    return sheet;
  }

  // -------------------------------------------------------------------
  // Recovery officer queue (web: /recovery-queue). Deliberately NOT
  // cached: the rows carry another member's identity-recovery evidence,
  // and an officer acting on a stale snapshot could verify or approve the
  // wrong request. Offline means the queue is unavailable, not old.
  // -------------------------------------------------------------------

  Future<RecoveryQueue> recoveryQueue() async {
    final body = await _api.get('/api/v1/recovery-queue');
    return RecoveryQueue.fromJson(body);
  }

  Future<void> verifyRecovery(int id, {String username = '', String note = ''}) =>
      _api.post('/api/v1/recovery-queue/$id/verify', {
        'username': username,
        'note': note,
      });

  Future<RecoveryApproval> approveRecovery(int id) async {
    final body = await _api.post('/api/v1/recovery-queue/$id/approve', {});
    return RecoveryApproval.fromJson(body);
  }

  Future<void> rejectRecovery(int id, String reason) =>
      _api.post('/api/v1/recovery-queue/$id/reject', {'reason': reason});

  // -------------------------------------------------------------------
  // Finance (web: /finance). Balances are already cached as part of the
  // portal workspaces; these reads follow the same protected local cache
  // (app-private database, wiped on logout and on device revoke).
  // -------------------------------------------------------------------

  Future<({FinanceOverview overview, String? cachedAt})> finance() async {
    try {
      final body = await _api.get('/api/v1/finance');
      await _db.cacheJson('finance', body);
      return (overview: FinanceOverview.fromJson(body), cachedAt: null);
    } on ApiFailure catch (e) {
      if (!e.isNetwork) rethrow;
      final cached = await _db.readJson('finance');
      if (cached == null) rethrow;
      return (
        overview: FinanceOverview.fromJson(cached.payload),
        cachedAt: cached.fetchedAt,
      );
    }
  }

  Future<({List<InvoiceSummary> invoices, String? cachedAt})> financeInvoices(
      {String? status}) async {
    final query = <String, String>{
      if (status != null && status.isNotEmpty) 'status': status,
    };
    final key = 'finance_invoices:${status ?? 'all'}';
    try {
      final body = await _api.get('/api/v1/finance/invoices',
          query: query.isEmpty ? null : query);
      await _db.cacheJson(key, body);
      return (
        invoices: asList(body['invoices'])
            .map((row) => InvoiceSummary.fromJson(asMap(row)))
            .toList(),
        cachedAt: null,
      );
    } on ApiFailure catch (e) {
      if (!e.isNetwork) rethrow;
      final cached = await _db.readJson(key);
      if (cached == null) rethrow;
      return (
        invoices: asList(cached.payload['invoices'])
            .map((row) => InvoiceSummary.fromJson(asMap(row)))
            .toList(),
        cachedAt: cached.fetchedAt,
      );
    }
  }

  Future<({InvoiceSheet sheet, String? cachedAt})> financeInvoice(
      int id) async {
    final key = 'finance_invoice:$id';
    try {
      final body = await _api.get('/api/v1/finance/invoices/$id');
      await _db.cacheJson(key, body);
      return (sheet: InvoiceSheet.fromJson(body), cachedAt: null);
    } on ApiFailure catch (e) {
      if (!e.isNetwork) rethrow;
      final cached = await _db.readJson(key);
      if (cached == null) rethrow;
      return (
        sheet: InvoiceSheet.fromJson(cached.payload),
        cachedAt: cached.fetchedAt,
      );
    }
  }

  /// Records a receipt through the transactional books. Online-only: a
  /// queued payment was never taken at the desk, so it must never look
  /// saved. Returns the receipt number the school stored.
  Future<String> recordPayment(
    int invoiceId, {
    required double amount,
    required String method,
    required String date,
    String? reference,
    String? notes,
  }) async {
    final body = await _api.post('/api/v1/finance/invoices/$invoiceId/payments', {
      'amount': amount.toStringAsFixed(2),
      'payment_method': method,
      'payment_date': date,
      if (reference != null && reference.isNotEmpty) 'reference_number': reference,
      if (notes != null && notes.isNotEmpty) 'notes': notes,
    });
    // Refresh the cached invoice the school just changed; a failed refresh
    // leaves the older timestamped copy, never a fabricated one.
    try {
      await financeInvoice(invoiceId);
    } on ApiFailure {
      // The payment itself already succeeded; cache refresh is best effort.
    }
    return asString(body['receipt_number']);
  }
}