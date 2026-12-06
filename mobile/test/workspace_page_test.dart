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
import 'package:nizam_mobile/src/features/workspace/workspace_page.dart';

import 'helpers.dart';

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

  Map<String, dynamic> meBody({
    Map<String, dynamic>? student,
    Map<String, dynamic>? teacher,
    List<Map<String, dynamic>> guardians = const [],
  }) =>
      {
        'ok': true,
        'user': {'id': 4, 'username': 'm', 'full_name': 'Mona Kamal'},
        'permissions': ['attendance.view'],
        'school': {'id': 1, 'name': 'Nizam School', 'name_ar': 'مدرسة نظام'},
        'identities': {
          'student': student,
          'teacher': teacher,
          'guardians': guardians,
        },
      };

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
          home: const WorkspacePage(),
        ),
      );

  testWidgets('teacher workspace: stats, timetable and the attendance action',
      (tester) async {
    api.on('/api/v1/me', [
      meBody(teacher: {'id': 4, 'full_name': 'Mona Kamal'}),
    ]);
    api.on('/api/v1/workspace', [
      {
        'ok': true,
        'kind': 'teacher',
        'available': ['teacher'],
        'year': {'id': 7, 'label': '2026/2027'},
        'payload': {
          'workspace': {
            'class_ids': [10, 11],
            'summary': {
              'classes': '2',
              'learners': '30',
              'periods_per_week': '18',
              'reviews_pending': '3',
              'projects': '1',
              'support_plans': '2',
            },
            'today_timetable': [
              {
                'id': 1,
                'class_id': 10,
                'period_number': 1,
                'class_name': '1A',
                'subject_name_en': 'Mathematics',
                'subject_name_ar': 'الرياضيات',
              },
            ],
          },
        },
      },
    ]);

    await tester.pumpWidget(app());
    await tester.pumpAndSettle();

    expect(find.text('Nizam School'), findsOneWidget);
    expect(find.text('30'), findsOneWidget); // learners
    expect(find.text('18'), findsOneWidget); // periods per week
    expect(find.text(l10n.takeAttendance), findsOneWidget);
    expect(find.text('Mathematics'), findsOneWidget);
    expect(find.text('1A'), findsOneWidget);
  });

  testWidgets('staff fallback is offered next to the teacher workspace',
      (tester) async {
    api.on('/api/v1/me', [
      meBody(teacher: {'id': 4, 'full_name': 'Mona Kamal'}),
    ]);
    api.on('/api/v1/workspace', [
      {
        'ok': true,
        'kind': 'teacher',
        'available': ['teacher'],
        'year': null,
        'payload': {
          'workspace': {'summary': {}},
        },
      },
      {
        'ok': true,
        'kind': 'staff',
        'available': ['teacher', 'staff'],
        'year': null,
        'payload': {
          'stats': {
            'hasActiveYear': true,
            'students': '16',
            'teachers': '4',
            'classes': '9',
            'subjects': '11',
          },
        },
      },
    ]);

    await tester.pumpWidget(app());
    await tester.pumpAndSettle();

    expect(find.widgetWithText(ChoiceChip, l10n.kindTeacher), findsOneWidget);
    expect(find.widgetWithText(ChoiceChip, l10n.kindStaff), findsOneWidget);

    await tester.tap(find.widgetWithText(ChoiceChip, l10n.kindStaff));
    await tester.pumpAndSettle();

    expect(find.text('16'), findsOneWidget); // students
    expect(find.text('11'), findsOneWidget); // subjects
    expect(find.text(l10n.noActiveYear), findsNothing);
  });

  testWidgets('network loss falls back to the cached workspace answer',
      (tester) async {
    api.on('/api/v1/me', [
      meBody(teacher: {'id': 4, 'full_name': 'Mona Kamal'}),
    ]);
    api.on('/api/v1/workspace', [
      {
        'ok': true,
        'kind': 'teacher',
        'available': ['teacher'],
        'year': null,
        'payload': {
          'workspace': {'summary': {'classes': '2'}},
        },
      },
      ApiFailure('network', 0),
    ]);

    await tester.pumpWidget(app());
    await tester.pumpAndSettle();

    // Force a reload while the transport is down: cache must answer.
    final container = ProviderScope.containerOf(
        tester.element(find.byType(WorkspacePage)));
    container.invalidate(workspaceProvider);
    await tester.pumpAndSettle();

    expect(find.textContaining(l10n.workspaceCached('')), findsOneWidget);
    expect(find.text('2'), findsOneWidget);
  });
}