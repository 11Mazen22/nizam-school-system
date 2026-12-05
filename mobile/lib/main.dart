import 'dart:io';

import 'package:drift_flutter/drift_flutter.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:workmanager/workmanager.dart';

import 'src/app.dart';
import 'src/core/api_client.dart';
import 'src/core/notifications.dart';
import 'src/core/providers.dart';
import 'src/core/session.dart';
import 'src/data/db.dart';
import 'src/data/sync_engine.dart';

const String kSyncTask = 'nizam.sync';

/// Background sync (Android WorkManager). Runs the SAME engine with the same
/// rules as the foreground -- no parallel write path, no privileged shortcut.
@pragma('vm:entry-point')
void callbackDispatcher() {
  Workmanager().executeTask((task, input) async {
    WidgetsFlutterBinding.ensureInitialized();
    final db = NizamDb(driftDatabase(name: 'nizam_mobile'));
    final session = SessionStore(SecureKeyValueStore());
    await session.load();
    if (!session.isSignedIn) {
      await db.close();
      return true;
    }
    final engine = SyncEngine(
      db: db,
      api: DioApiClient(
        baseUrl: () async => session.baseUrl,
        token: () async => session.token,
      ),
      session: session,
    );
    final report = await engine.syncNow();
    if (report.conflicted > 0 || report.rejected > 0) {
      await NotificationService.instance.init();
      await NotificationService.instance.show(
        'Nizam',
        'Sync: ${report.accepted} accepted, ${report.rejected} rejected, '
        '${report.conflicted} need review',
      );
    }
    engine.dispose();
    await db.close();
    return report.ok;
  });
}

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final db = NizamDb(driftDatabase(name: 'nizam_mobile'));
  final session = SessionStore(SecureKeyValueStore());
  await session.load();

  if (Platform.isAndroid) {
    await NotificationService.instance.init();
    await Workmanager().initialize(callbackDispatcher);
    await Workmanager().registerPeriodicTask(
      'nizam-periodic-sync',
      kSyncTask,
      frequency: const Duration(minutes: 15),
      constraints: Constraints(networkType: NetworkType.connected),
      existingWorkPolicy: ExistingPeriodicWorkPolicy.keep,
    );
  }

  runApp(
    ProviderScope(
      overrides: [
        dbProvider.overrideWithValue(db),
        sessionStoreProvider.overrideWithValue(session),
      ],
      child: const NizamApp(),
    ),
  );
}