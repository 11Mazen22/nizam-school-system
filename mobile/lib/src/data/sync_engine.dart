import 'dart:async';
import 'dart:convert';

import '../core/api_client.dart';
import '../core/session.dart';
import 'db.dart';
import 'models.dart';

/// What one sync pass did -- surfaced by the sync center.
class SyncReport {
  const SyncReport({
    this.pushed = 0,
    this.accepted = 0,
    this.rejected = 0,
    this.conflicted = 0,
    this.pulled = 0,
    this.sequence = 0,
    this.origin,
    this.rebaselined = false,
    this.error,
    this.at,
  });

  final int pushed;
  final int accepted;
  final int rejected;
  final int conflicted;
  final int pulled;
  final int sequence;
  final String? origin;
  final bool rebaselined;
  final String? error;
  final DateTime? at;

  bool get ok => error == null;
}

/// The device-side sync engine: one implementation of the platform rules.
///
///  * The pull cursor advances by `scanned_through`, never by the school
///    sequence (rows the member may not see still consume sequence).
///  * Cloud and gateway keep separate sequence spaces. When the answering
///    installation changes -- or its log regressed -- the cursor re-baselines
///    to 0 and rescans, exactly like the PWA client.
///  * Push is an idempotent outbox: operation_id is minted once, retries are
///    safe, and a queued operation is NEVER locally marked accepted. Only
///    the server's verdict changes its status.
///  * Lease renewal rides POST /api/v1/devices (bearer), which refreshes the
///    lease and the permission snapshot server-side.
class SyncEngine {
  SyncEngine({
    required NizamDb db,
    required ApiTransport api,
    required SessionStore session,
  })  : _db = db,
        _api = api,
        _session = session;

  final NizamDb _db;
  final ApiTransport _api;
  final SessionStore _session;

  static const pullLimit = 200;
  static const pushBatch = 50;
  static const maxPullBatches = 500;

  final _reports = StreamController<SyncReport>.broadcast();
  Stream<SyncReport> get reports => _reports.stream;

  bool _running = false;
  bool get isRunning => _running;

  void dispose() => _reports.close();

  /// Push queued work, renew the lease when it is close to expiry, then pull
  /// until the log is drained. Network failures leave the outbox queued.
  Future<SyncReport> syncNow() async {
    if (_running) {
      return const SyncReport(error: 'busy');
    }
    if (!_session.isSignedIn) {
      return const SyncReport(error: 'signed_out');
    }
    _running = true;
    try {
      final push = await pushOutbox();
      await _renewLeaseIfNeeded();
      final pull = await pullAll();
      final report = SyncReport(
        pushed: push.pushed,
        accepted: push.accepted,
        rejected: push.rejected,
        conflicted: push.conflicted,
        pulled: pull.pulled,
        sequence: pull.sequence,
        origin: pull.origin,
        rebaselined: pull.rebaselined,
        at: DateTime.now(),
      );
      _reports.add(report);
      return report;
    } on ApiFailure catch (e) {
      final report = SyncReport(error: e.code, at: DateTime.now());
      _reports.add(report);
      return report;
    } finally {
      _running = false;
    }
  }

  Future<SyncReport> pushOutbox() async {
    var pushed = 0, accepted = 0, rejected = 0, conflicted = 0;
    while (true) {
      final queued = await _db.queuedOperations(limit: pushBatch);
      if (queued.isEmpty) break;
      final operations = queued
          .map((op) => {
                'operation_id': op.operationId,
                'action': op.action,
                'base_version': op.baseVersion,
                'payload': _decodeMap(op.payload),
              })
          .toList();
      final body =
          await _api.post('/api/v1/sync/push', {'operations': operations});
      final results = asList(body['results'])
          .map((r) => PushResult.fromJson(asMap(r)))
          .toList();
      final answered = <String>{};
      for (final result in results) {
        await _db.recordResult(result);
        answered.add(result.operationId);
        pushed++;
        switch (result.status) {
          case 'accepted':
            accepted++;
          case 'rejected':
            rejected++;
          case 'conflicted':
          case 'pending_review':
            conflicted++;
        }
      }
      await _db.saveState(
          lastPushAt: DateTime.now().toUtc().toIso8601String());
      // Anything the server did not answer stays queued for the next pass;
      // stop instead of spinning on it.
      if (queued.any((op) => !answered.contains(op.operationId))) break;
    }
    return SyncReport(
      pushed: pushed,
      accepted: accepted,
      rejected: rejected,
      conflicted: conflicted,
    );
  }

  Future<SyncReport> pullAll() async {
    final state = await _db.state();
    var since = state.sequence;
    var origin = state.origin;
    var pulled = 0;
    var rebaselined = false;

    for (var batch = 0; batch < maxPullBatches; batch++) {
      final body = await _api.get('/api/v1/sync/pull', query: {
        'since': '$since',
        'limit': '$pullLimit',
      });
      final bodyOrigin =
          body['origin'] == null ? null : asString(body['origin']);
      final sequence = asInt(body['sequence']);

      if (since > 0 &&
          bodyOrigin != null &&
          origin != null &&
          bodyOrigin != origin) {
        since = 0;
        rebaselined = true;
        continue;
      }
      if (sequence < since) {
        since = 0;
        rebaselined = true;
        continue;
      }
      origin = bodyOrigin ?? origin;

      final changes = asList(body['changes'])
          .map((c) => SyncChange.fromJson(asMap(c)))
          .toList();
      for (final change in changes) {
        await _db.applyChange(change);
        pulled++;
      }
      final scanned = asInt(body['scanned_through']);
      if (scanned > since) since = scanned;
      await _db.saveState(
        sequence: since,
        origin: origin,
        lastPullAt: DateTime.now().toUtc().toIso8601String(),
      );
      if (!asBool(body['has_more'])) {
        return SyncReport(
          pulled: pulled,
          sequence: sequence,
          origin: origin,
          rebaselined: rebaselined,
        );
      }
    }
    return SyncReport(
      pulled: pulled,
      sequence: since,
      origin: origin,
      rebaselined: rebaselined,
      error: 'pull_limit',
    );
  }

  /// Queue one operation. The id is minted here once; the caller may persist
  /// it to correlate UI rows with the eventual server verdict.
  Future<String> queue(
    String action,
    Map<String, dynamic> payload, {
    String? baseVersion,
  }) async {
    final operationId = newDeviceUid();
    await _db.queueOperation(
      operationId: operationId,
      action: action,
      payload: payload,
      baseVersion: baseVersion,
    );
    return operationId;
  }

  Future<PushResult> resolve(String operationId, String resolution) async {
    final body = await _api.post('/api/v1/sync/resolve', {
      'operation_id': operationId,
      'resolution': resolution,
    });
    final result = PushResult.fromJson(body);
    await _db.recordResult(result);
    return result;
  }

  Future<Map<String, dynamic>> status() => _api.get('/api/v1/sync/status');

  Future<void> _renewLeaseIfNeeded() async {
    final lease = _session.lease;
    if (lease == null) return;
    final expires = DateTime.tryParse(lease.expiresAt);
    if (expires == null) return;
    // Renew within 24h of expiry (the lease lasts 7 days).
    if (expires.isAfter(DateTime.now().add(const Duration(hours: 24)))) return;
    final body = await _api.post('/api/v1/devices');
    if (body['lease'] != null) {
      await _session.saveLease(Lease.fromJson(asMap(body['lease'])));
    }
  }

  Map<String, dynamic> _decodeMap(String raw) {
    if (raw.isEmpty) return {};
    try {
      return asMap(jsonDecode(raw));
    } on FormatException {
      return {};
    }
  }
}