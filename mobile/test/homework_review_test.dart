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
import 'package:nizam_mobile/src/features/homework/homework_review_page.dart';
import 'package:nizam_mobile/src/features/homework/homework_review_sheet_page.dart';

import 'helpers.dart';

Map<String, dynamic> queueBody({bool empty = false}) => {
      'ok': true,
      'assignments': empty
          ? []
          : [
              {
                'id': 9,
                'title': 'Algebra set 4',
                'status': 'published',
                'class_id': 2,
                'class_name': '1A',
                'due_on': '2026-12-04',
                'expected': 24,
                'entered': 10,
                'unreviewed': 14,
                'days_overdue': 1,
              },
            ],
      'teacher': {'id': 3, 'full_name': 'Test Teacher'},
      'year': {'id': 1, 'label': '2026/2027'},
    };

Map<String, dynamic> sheetBody({String status = 'pending'}) => {
      'ok': true,
      'assignment': {
        'id': 9,
        'title': 'Algebra set 4',
        'status': 'published',
        'class_id': 2,
        'class_name': '1A',
        'subject': 'Mathematics',
        'due_on': '2026-12-04',
        'max_score': 20,
      },
      'rows': [
        {
          'student_id': 3,
          'full_name': 'Yara Hassan',
          'student_code': 'S-003',
          'status': status,
          'recorded': status != 'pending',
          'score': status == 'pending' ? null : 18,
          'feedback': status == 'pending' ? '' : 'Well done',
          'percent': status == 'pending' ? null : 90,
        },
      ],
      'summary': {
        'roster': 1,
        'pending': status == 'pending' ? 1 : 0,
        'submitted': status == 'pending' ? 0 : 1,
        'late': 0,
        'missing': 0,
        'excused': 0,
        'reviewed': status == 'pending' ? 0 : 1,
        'completion': status == 'pending' ? 0 : 100,
      },
      'recording': true,
    };

void main() {
  late NizamDb db;
  late FakeApi api;
  late SessionStore session;
  final l10n = AppLocalizationsEn();

  setUp(() async {
    db = openTestDb();
    api = FakeApi();
    session = await signedInSession(
      permissions: const [
        'attendance.view',
        'homework.view',
        'homework.manage',
        'settings.manage',
      ],
    );
  });

  tearDown(() async {
    await db.close();
  });

  Widget wrap(Widget child) => ProviderScope(
        overrides: [
          sessionStoreProvider.overrideWithValue(session),
          dbProvider.overrideWithValue(db),
          apiProvider.overrideWithValue(api),
        ],
        child: MaterialApp(
          theme: NizamTheme.light(),
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          supportedLocales: AppLocalizations.supportedLocales,
          home: child,
        ),
      );

  testWidgets('queue renders the authoritative unreviewed count',
      (tester) async {
    api.on('/api/v1/homework/queue', [queueBody()]);
    await tester.pumpWidget(wrap(const HomeworkReviewPage()));
    await tester.pumpAndSettle();

    expect(find.text('Algebra set 4'), findsOneWidget);
    expect(find.text(l10n.reviewUnreviewed(14)), findsOneWidget);
    expect(find.text(l10n.reviewProgress(10, 24)), findsOneWidget);
    expect(api.calls.single.query?['locale'], 'en');
  });

  testWidgets('an empty queue says so instead of showing a blank page',
      (tester) async {
    api.on('/api/v1/homework/queue', [queueBody(empty: true)]);
    await tester.pumpWidget(wrap(const HomeworkReviewPage()));
    await tester.pumpAndSettle();

    expect(find.text(l10n.reviewQueueEmpty), findsOneWidget);
    expect(find.text(l10n.reviewQueueEmptyHint), findsOneWidget);
  });

  testWidgets('the sheet saves every roster row through the API',
      (tester) async {
    api.on('/api/v1/homework/9/review', [
      sheetBody(),
      sheetBody(status: 'submitted'),
    ]);
    await tester.pumpWidget(wrap(const HomeworkReviewSheetPage(assignmentId: 9)));
    await tester.pumpAndSettle();

    expect(find.text('Yara Hassan'), findsOneWidget);
    expect(find.text(l10n.reviewReviewedProgress(0, 1)), findsOneWidget);

    // Choose "Submitted" for the learner, then save.
    await tester.tap(find.byType(DropdownButtonFormField<String>));
    await tester.pumpAndSettle();
    await tester.tap(find.text(l10n.reviewStatusSubmitted).last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).first, '18');
    await tester.tap(find.text(l10n.reviewSave));
    await tester.pumpAndSettle();

    final post = api.calls.where((c) => c.method == 'POST').single;
    expect(post.path, '/api/v1/homework/9/review');
    final rows = (post.body as Map)['rows'] as List;
    expect(rows.single['student_id'], 3);
    expect(rows.single['status'], 'submitted');
    expect(rows.single['score'], '18');
  });

  testWidgets('offline shows the last saved sheet, clearly labelled',
      (tester) async {
    await db.cacheJson('homework_sheet:9', sheetBody());
    api.on('/api/v1/homework/9/review', [ApiFailure('network', 0)]);
    await tester.pumpWidget(wrap(const HomeworkReviewSheetPage(assignmentId: 9)));
    await tester.pumpAndSettle();

    expect(find.text('Yara Hassan'), findsOneWidget);
    expect(find.textContaining('Showing the last saved queue'), findsOneWidget);
  });

  test('the sheet contract keeps the server rules', () {
    final sheet = HomeworkReviewSheet.fromJson(sheetBody());
    expect(sheet.canReview, isTrue);
    expect(sheet.maxScore, 20);
    expect(sheet.rows.single.status, 'pending');
    final item = HomeworkQueueItem.fromJson(
        (queueBody()['assignments'] as List).single as Map<String, dynamic>);
    expect(item.overdue, isTrue);
    expect(item.unreviewed, 14);
  });
}
