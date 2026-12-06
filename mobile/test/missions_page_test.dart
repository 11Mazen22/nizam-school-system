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
import 'package:nizam_mobile/src/features/missions/missions_page.dart';

import 'helpers.dart';

Map<String, dynamic> missionBody({bool empty = false}) => {
      'ok': true,
      'missions': empty
          ? []
          : [
              {
                'id': 'homework:student:3:9',
                'role': 'student',
                'source': 'homework',
                'type': 'homework',
                'status': 'overdue',
                'title': 'Complete “Algebra set 4”',
                'description': 'Mathematics · 1A',
                'url': '/portal/student#homework',
                'action': 'Open homework',
                'icon': 'clipboard-list',
                'priority': 'high',
                'due': '2026-12-04',
                'overdue': true,
                'entity': {'kind': 'homework', 'id': 9, 'student': 3},
              },
              {
                'id': 'recovery:queue',
                'role': 'administrator',
                'source': 'recovery',
                'type': 'recovery_request',
                'status': 'action_required',
                'title': 'Recovery requests waiting: 1',
                'description': 'Members waiting for an authorised identity check.',
                'url': '/recovery-queue',
                'action': 'Open recovery queue',
                'icon': 'shield-check',
                'priority': 'critical',
                'due': null,
                'overdue': false,
                'entity': {'kind': 'recovery_queue', 'id': null},
              },
            ],
      'summary': {
        'open': empty ? 0 : 2,
        'overdue': empty ? 0 : 1,
        'high': empty ? 0 : 2,
        'upcoming': 0,
        'partial': 0,
      },
      'by_role': {'student': 1, 'administrator': 1},
      'failed': <String>[],
      'partial': false,
      'year': {'id': 1, 'label': '2026/2027'},
    };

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
          home: const MissionsPage(),
        ),
      );

  testWidgets('renders the authoritative list with sections and summary',
      (tester) async {
    api.on('/api/v1/missions', [missionBody()]);
    await tester.pumpWidget(app());
    await tester.pumpAndSettle();

    expect(find.text(l10n.missionsSectionOverdue), findsOneWidget);
    expect(find.text('Complete “Algebra set 4”'), findsOneWidget);
    expect(find.text('Recovery requests waiting: 1'), findsOneWidget);
    expect(find.text(l10n.missionsSectionOther), findsOneWidget);
    // The locale is sent with the request so the backend localizes titles.
    expect(api.calls.single.query?['locale'], 'en');
  });

  testWidgets('a mission opens its details with an honest destination',
      (tester) async {
    api.on('/api/v1/missions', [missionBody()]);
    await tester.pumpWidget(app());
    await tester.pumpAndSettle();

    await tester.tap(find.text('Complete “Algebra set 4”'));
    await tester.pumpAndSettle();

    expect(find.text('Mathematics · 1A'), findsWidgets);
    // Homework has no native mobile workflow yet: the sheet says so instead of
    // pushing an unrelated screen.
    expect(find.text(l10n.missionsOnWebOnly), findsOneWidget);
    expect(find.text(l10n.missionsPriorityHigh), findsWidgets);
  });

  testWidgets('offline shows the last saved projection, clearly labelled',
      (tester) async {
    await db.cacheJson('missions:en', missionBody());
    api.on('/api/v1/missions', [ApiFailure('network', 0)]);
    await tester.pumpWidget(app());
    await tester.pumpAndSettle();

    expect(find.text(l10n.missionsSectionOverdue), findsOneWidget);
    expect(find.textContaining('Showing the last saved list'),
        findsOneWidget);
  });

  testWidgets('a genuinely empty projection explains itself', (tester) async {
    api.on('/api/v1/missions', [missionBody(empty: true)]);
    await tester.pumpWidget(app());
    await tester.pumpAndSettle();

    expect(find.text(l10n.missionsEmpty), findsOneWidget);
    expect(find.text(l10n.missionsEmptyHint), findsOneWidget);
  });

  test('the contract preserves sections, priority and entity', () {
    final collection = MissionCollection.fromJson(missionBody());
    expect(collection.items, hasLength(2));
    expect(collection.overdue.single.id, 'homework:student:3:9');
    expect(collection.other.single.isCritical, isTrue);
    expect(collection.overdue.single.entityKind, 'homework');
    expect(collection.summary.high, 2);
    expect(collection.yearLabel, '2026/2027');
  });
}
