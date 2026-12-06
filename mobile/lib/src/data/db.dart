import 'dart:convert';

import 'package:drift/drift.dart';

import 'models.dart';

part 'db.g.dart';

/// Permission-scoped rows replicated by the sync pull. The payload is the
/// server's minimized JSON -- exactly what the change log carried.
class CachedEntities extends Table {
  TextColumn get entityType => text()();
  IntColumn get entityId => integer()();
  TextColumn get payload => text()();
  IntColumn get seq => integer().withDefault(const Constant(0))();
  TextColumn get updatedAt => text().withDefault(const Constant(''))();

  @override
  Set<Column> get primaryKey => {entityType, entityId};
}

/// The idempotent outbox. operation_id is minted once on the device and is
/// the server's deduplication key; a retry never creates a second effect.
class OutboxOps extends Table {
  TextColumn get operationId => text()();
  TextColumn get action => text()();
  TextColumn get payload => text()();
  TextColumn get baseVersion => text().nullable()();
  TextColumn get status => text().withDefault(const Constant('queued'))();
  TextColumn get result => text().nullable()();
  TextColumn get conflict => text().nullable()();
  TextColumn get createdAt => text()();

  @override
  Set<Column> get primaryKey => {operationId};
}

/// One row: the pull cursor, its origin installation, and last activity.
class SyncState extends Table {
  IntColumn get id => integer().withDefault(const Constant(1))();
  IntColumn get sequence => integer().withDefault(const Constant(0))();
  TextColumn get origin => text().nullable()();
  TextColumn get lastPullAt => text().nullable()();
  TextColumn get lastPushAt => text().nullable()();

  @override
  Set<Column> get primaryKey => {id};
}

/// Last successful API answers (workspaces, notifications, security, devices)
/// so the app stays readable offline. Never holds credentials.
class CachedJson extends Table {
  TextColumn get key => text()();
  TextColumn get payload => text()();
  TextColumn get fetchedAt => text()();

  @override
  Set<Column> get primaryKey => {key};
}

@DriftDatabase(tables: [CachedEntities, OutboxOps, SyncState, CachedJson])
class NizamDb extends _$NizamDb {
  NizamDb(super.e);

  @override
  int get schemaVersion => 1;

  @override
  MigrationStrategy get migration => MigrationStrategy(
        onCreate: (m) async {
          await m.createAll();
          await into(syncState).insert(const SyncStateCompanion());
        },
      );

  // --- replicated entities -------------------------------------------------

  Future<void> applyChange(SyncChange change) async {
    if (change.op == 'delete') {
      await (delete(cachedEntities)
            ..where((t) =>
                t.entityType.equals(change.entityType) &
                t.entityId.equals(change.entityId)))
          .go();
      return;
    }
    await into(cachedEntities).insertOnConflictUpdate(
      CachedEntitiesCompanion.insert(
        entityType: change.entityType,
        entityId: change.entityId,
        payload: jsonEncode(change.payload),
        seq: Value(change.seq),
        updatedAt: Value(change.at),
      ),
    );
  }

  Future<List<Map<String, dynamic>>> entitiesOfType(String type) async {
    final rows = await (select(cachedEntities)
          ..where((t) => t.entityType.equals(type))
          ..orderBy([(t) => OrderingTerm.asc(t.entityId)]))
        .get();
    return rows
        .map((r) => jsonDecode(r.payload) as Map<String, dynamic>)
        .toList();
  }

  // --- sync cursor ----------------------------------------------------------

  Future<SyncStateData> state() async {
    final row = await (select(syncState)..where((t) => t.id.equals(1)))
        .getSingleOrNull();
    if (row != null) return row;
    await into(syncState).insert(const SyncStateCompanion());
    return (select(syncState)..where((t) => t.id.equals(1))).getSingle();
  }

  Future<void> saveState({
    int? sequence,
    String? origin,
    String? lastPullAt,
    String? lastPushAt,
  }) async {
    await (update(syncState)..where((t) => t.id.equals(1))).write(
      SyncStateCompanion(
        sequence: sequence == null ? const Value.absent() : Value(sequence),
        origin: origin == null ? const Value.absent() : Value(origin),
        lastPullAt: lastPullAt == null ? const Value.absent() : Value(lastPullAt),
        lastPushAt: lastPushAt == null ? const Value.absent() : Value(lastPushAt),
      ),
    );
  }

  // --- outbox ----------------------------------------------------------------

  Future<void> queueOperation({
    required String operationId,
    required String action,
    required Map<String, dynamic> payload,
    String? baseVersion,
  }) async {
    await into(outboxOps).insert(
      OutboxOpsCompanion.insert(
        operationId: operationId,
        action: action,
        payload: jsonEncode(payload),
        baseVersion: Value(baseVersion),
        createdAt: DateTime.now().toUtc().toIso8601String(),
      ),
    );
  }

  Future<List<OutboxOp>> queuedOperations({int limit = 50}) =>
      (select(outboxOps)
            ..where((t) => t.status.equals('queued'))
            ..orderBy([(t) => OrderingTerm.asc(t.createdAt)])
            ..limit(limit))
          .get();

  Future<List<OutboxOp>> recentOperations({int limit = 100}) =>
      (select(outboxOps)
            ..orderBy([(t) => OrderingTerm.desc(t.createdAt)])
            ..limit(limit))
          .get();

  Future<OutboxOp?> operation(String operationId) =>
      (select(outboxOps)..where((t) => t.operationId.equals(operationId)))
          .getSingleOrNull();

  Future<void> recordResult(PushResult result) async {
    await (update(outboxOps)
          ..where((t) => t.operationId.equals(result.operationId)))
        .write(
      OutboxOpsCompanion(
        status: Value(result.status),
        result: Value(result.result == null ? null : jsonEncode(result.result)),
        conflict:
            Value(result.conflict == null ? null : jsonEncode(result.conflict)),
      ),
    );
  }

  // --- API answer cache --------------------------------------------------------

  Future<void> cacheJson(String key, Map<String, dynamic> payload) async {
    await into(cachedJson).insertOnConflictUpdate(
      CachedJsonCompanion.insert(
        key: key,
        payload: jsonEncode(payload),
        fetchedAt: DateTime.now().toUtc().toIso8601String(),
      ),
    );
  }

  Future<({Map<String, dynamic> payload, String fetchedAt})?> readJson(
      String key) async {
    final row =
        await (select(cachedJson)..where((t) => t.key.equals(key))).getSingleOrNull();
    if (row == null) return null;
    return (
      payload: jsonDecode(row.payload) as Map<String, dynamic>,
      fetchedAt: row.fetchedAt,
    );
  }

  /// Sign-out wipes every trace of school data on the device.
  Future<void> wipe() async {
    await delete(cachedEntities).go();
    await delete(outboxOps).go();
    await delete(cachedJson).go();
    await (update(syncState)..where((t) => t.id.equals(1))).write(
      const SyncStateCompanion(
        sequence: Value(0),
        origin: Value(null),
        lastPullAt: Value(null),
        lastPushAt: Value(null),
      ),
    );
  }
}